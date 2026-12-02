<?php

namespace App\Filament\App\Pages;

use App\Models\Ticket;
use App\Services\Tickets;
use DanHarrin\LivewireRateLimiting\Exceptions\TooManyRequestsException;
use DanHarrin\LivewireRateLimiting\WithRateLimiting;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Pages\SimplePage;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Components\Attributes\Unexposed;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Locked;

/**
 * /ticket/{token}: someone without an account (who applied) reads and
 * answers their ticket. The token is only stored as a hash, and every answer
 * from us mails a new one.
 *
 * @property-read Schema $form
 */
class GuestTicket extends SimplePage
{
    use WithRateLimiting;

    #[Locked]
    public ?int $ticketId = null;

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    #[Unexposed]
    public function mount(string $token): void
    {
        $key = 'ticket-lookup:'.request()->ip();
        abort_if(RateLimiter::tooManyAttempts($key, 20), 429);
        RateLimiter::hit($key, 60);
        $ticket = Ticket::findByGuestToken($token);
        abort_if($ticket === null || $ticket->user_id !== null, 404);
        $this->ticketId = $ticket->id;
        $this->form->fill();
    }

    #[Unexposed]
    public function ticket(): Ticket
    {
        return Ticket::with('messages')->findOrFail($this->ticketId);
    }

    #[Unexposed]
    public function getTitle(): string|Htmlable
    {
        return $this->ticket()->subject;
    }

    #[Unexposed]
    public function getMaxWidth(): string
    {
        return '2xl';
    }

    #[Unexposed]
    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            Textarea::make('body')->label(__('Your answer'))->required()->rows(4)->maxLength(4000),
        ]);
    }

    #[Unexposed]
    public function content(Schema $schema): Schema
    {
        $closed = $this->ticket()->status === 'closed';

        return $schema->components([
            View::make('filament.app.guest-ticket')->viewData(['ticket' => $this->ticket()]),
            $closed ? Text::make(__('This conversation is closed.')) : Form::make([EmbeddedSchema::make('form')])->id('form')->livewireSubmitHandler('answer')
                ->footer([Actions::make([Action::make('answer')->label(__('Send'))->submit('answer')])]),
        ]);
    }

    public function answer(): void
    {
        $ticket = $this->ticket();
        if ($ticket->status === 'closed') {
            return;
        }
        try {
            $this->rateLimit(10, 3600);
        } catch (TooManyRequestsException) {
            Notification::make()->title(__('You have written a lot this hour. Try again later.'))->danger()->send();

            return;
        }
        app(Tickets::class)->reply($ticket, null, (string) $this->form->getState()['body'], false);
        $this->form->fill();
        Notification::make()->title(__('Sent. You get a mail when we answer.'))->success()->send();
    }
}
