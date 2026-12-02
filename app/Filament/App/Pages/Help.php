<?php

namespace App\Filament\App\Pages;

use App\Models\Ticket;
use App\Models\User;
use App\Models\WizardStep;
use App\Services\Tickets;
use App\Services\WizardSteps;
use DanHarrin\LivewireRateLimiting\Exceptions\TooManyRequestsException;
use DanHarrin\LivewireRateLimiting\WithRateLimiting;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Components\Attributes\Unexposed;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Collection;

/** Help: guides, and conversations with the admins (tickets). */
class Help extends Page
{
    use WithRateLimiting;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-lifebuoy';

    protected static ?int $navigationSort = 40;

    protected string $view = 'filament.app.help';

    #[Unexposed]
    public static function getNavigationLabel(): string
    {
        return __('Help');
    }

    #[Unexposed]
    public function getTitle(): string|Htmlable
    {
        return __('Help');
    }

    #[Unexposed]
    public function member(): User
    {
        /** @var User $user */
        $user = Filament::auth()->user();

        return $user;
    }

    /** @return \Illuminate\Support\Collection<int, WizardStep> the guides (the wizard's steps for after joining) */
    #[Unexposed]
    public function guides(): \Illuminate\Support\Collection
    {
        return app(WizardSteps::class)->forMember($this->member());
    }

    /** @return Collection<int, Ticket> the member's tickets, newest activity first */
    #[Unexposed]
    public function tickets(): Collection
    {
        return Ticket::where('user_id', $this->member()->id)->with(['mediaServer', 'messages'])->orderByDesc('last_activity_at')->limit(30)->get();
    }

    public function reportAction(): Action
    {
        return Action::make('report')->label(__('Write to us'))->icon('heroicon-m-chat-bubble-left-right')->size('lg')
            ->schema([
                Select::make('category')->label(__('What is it about?'))->required()->default('playback')
                    ->options(collect(Ticket::categories())->except('application')->all()),
                Select::make('server')->label(__('Server'))->placeholder(__('Not about one server'))
                    ->options(fn () => $this->member()->serverAccounts()->with('mediaServer')->get()->mapWithKeys(fn ($a) => [$a->media_server_id => $a->mediaServer->name])->all()),
                TextInput::make('subject')->label(__('In a few words'))->required()->maxLength(150)->placeholder(__('e.g. "Dune won\'t play" or "No Danish subtitles on The Bear"')),
                Textarea::make('body')->label(__('What happens?'))->required()->rows(4)->maxLength(4000)
                    ->helperText(__('Which app or device, and what you see. The more, the easier to fix.')),
            ])
            ->action(function (array $data) {
                try {
                    $this->rateLimit(5, 3600, 'report');
                } catch (TooManyRequestsException) {
                    Notification::make()->title(__('You have written a lot this hour. Try again later.'))->danger()->send();

                    return;
                }
                app(Tickets::class)->open($this->member(), (string) $data['category'], (string) $data['subject'], (string) $data['body'], filled($data['server'] ?? null) ? (int) $data['server'] : null);
                Notification::make()->title(__('Thanks! We have got it and will answer here (and by mail).'))->success()->send();
            });
    }

    public function answerAction(): Action
    {
        return Action::make('answer')->label(__('Answer'))->icon('heroicon-m-arrow-uturn-left')->size('sm')
            ->schema([Textarea::make('body')->label(__('Your answer'))->required()->rows(4)->maxLength(4000)])
            ->action(function (array $data, array $arguments) {
                $ticket = $this->ownTicket($arguments);
                if ($ticket === null) {
                    return;
                }
                try {
                    $this->rateLimit(10, 3600, 'answer');
                } catch (TooManyRequestsException) {
                    Notification::make()->title(__('You have written a lot this hour. Try again later.'))->danger()->send();

                    return;
                }
                app(Tickets::class)->reply($ticket, $this->member(), (string) $data['body'], false);
                Notification::make()->title(__('Sent.'))->success()->send();
            });
    }

    public function closeTicketAction(): Action
    {
        return Action::make('closeTicket')->label(__('It is solved'))->icon('heroicon-m-check')->color('gray')->size('sm')->link()
            ->action(function (array $arguments) {
                $ticket = $this->ownTicket($arguments);
                if ($ticket !== null && $ticket->status !== 'closed') {
                    app(Tickets::class)->close($ticket, $this->member());
                }
            });
    }

    /** A ticket from the arguments, only if it is the member's own. */
    private function ownTicket(array $arguments): ?Ticket
    {
        return Ticket::where('user_id', $this->member()->id)->find((int) ($arguments['ticket'] ?? 0));
    }
}
