<?php

namespace App\Filament\Admin\Resources\Tickets\Pages;

use App\Filament\Admin\Resources\AccessRequests\AccessRequestResource;
use App\Filament\Admin\Resources\Tickets\TicketResource;
use App\Filament\Admin\Resources\Users\UserResource;
use App\Models\Ticket;
use App\Models\User;
use App\Services\Audit;
use App\Services\Tickets;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Filament\Support\Components\Attributes\Unexposed;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\Auth;

/** One ticket: the conversation, answering, and who handles it. */
class ViewTicket extends Page
{
    use InteractsWithRecord;

    protected static string $resource = TicketResource::class;

    protected string $view = 'filament.admin.ticket';

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);
    }

    #[Unexposed]
    public function getTitle(): string|Htmlable
    {
        return $this->ticket()->subject;
    }

    #[Unexposed]
    public function ticket(): Ticket
    {
        /** @var Ticket $ticket */
        $ticket = $this->getRecord();

        return $ticket->load(['messages.author', 'user', 'mediaServer', 'assignee', 'accessRequest']);
    }

    protected function getHeaderActions(): array
    {
        $ticket = $this->ticket();

        return [
            Action::make('answer')->label(__('Answer'))->icon('heroicon-m-arrow-uturn-left')
                ->schema([
                    Textarea::make('body')->label(__('Your answer'))->required()->rows(6)->maxLength(8000)
                        ->helperText($ticket->user ? __('They get it by mail and Discord, and see it on their Help page.') : __('They get it by mail with a private link to answer.')),
                    Toggle::make('close')->label(__('Close the ticket')),
                ])
                ->action(function (array $data) {
                    $ticket = $this->ticket();
                    $me = Auth::user() instanceof User ? Auth::user() : null;
                    app(Tickets::class)->reply($ticket, $me, (string) $data['body'], true);
                    if (! empty($data['close'])) {
                        app(Tickets::class)->close($ticket, $me);
                    }
                    if ($ticket->assigned_to === null && $me !== null) {
                        $ticket->forceFill(['assigned_to' => $me->id])->save();
                    }
                    Notification::make()->title(__('Sent.'))->success()->send();
                }),
            Action::make('handle')->label(__('Category, priority, who'))->icon('heroicon-m-adjustments-horizontal')->color('gray')
                ->fillForm(fn () => ['category' => $ticket->category, 'priority' => $ticket->priority, 'assigned_to' => $ticket->assigned_to])
                ->schema([
                    Select::make('category')->label(__('Category'))->options(Ticket::categories())->required(),
                    Select::make('priority')->label(__('Priority'))->options(Ticket::priorities())->required(),
                    Select::make('assigned_to')->label(__('Handled by'))->placeholder(__('Nobody yet'))
                        ->options(fn () => User::where('is_admin', true)->orderBy('name')->pluck('name', 'id')->all()),
                ])
                ->action(function (array $data) {
                    $ticket = $this->ticket();
                    $ticket->category = (string) $data['category'];
                    $ticket->priority = in_array($data['priority'], Ticket::PRIORITIES, true) ? (string) $data['priority'] : 'normal';
                    $ticket->assigned_to = filled($data['assigned_to'] ?? null) && User::where('is_admin', true)->whereKey((int) $data['assigned_to'])->exists() ? (int) $data['assigned_to'] : null;
                    $ticket->save();
                    Audit::log('ticket.updated', $ticket, ['category' => $ticket->category, 'priority' => $ticket->priority]);
                }),
            Action::make('close')->label(__('Close'))->icon('heroicon-m-check')->color('gray')
                ->visible(fn () => $this->ticket()->status !== 'closed')
                ->action(fn () => app(Tickets::class)->close($this->ticket(), Auth::user() instanceof User ? Auth::user() : null)),
            Action::make('reopen')->label(__('Open again'))->icon('heroicon-m-arrow-path')->color('gray')
                ->visible(fn () => $this->ticket()->status === 'closed')
                ->action(fn () => app(Tickets::class)->reopen($this->ticket(), Auth::user() instanceof User ? Auth::user() : null)),
            Action::make('who')->label(fn () => $ticket->user ? __('The member') : __('The application'))->icon('heroicon-m-user')->color('gray')->link()
                ->visible(fn () => $ticket->user !== null || $ticket->access_request_id !== null)
                ->url(fn () => $ticket->user ? UserResource::getUrl('view', ['record' => $ticket->user]) : AccessRequestResource::getUrl()),
        ];
    }
}
