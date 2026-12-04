<?php

namespace App\Http\Controllers;

use App\Models\MediaServer;
use App\Models\Ticket;
use App\Models\TicketMessage;
use App\Models\WaitlistEntry;
use App\Services\Applications;
use App\Services\SiteSettings;
use App\Services\Tickets;
use App\Services\Waitlist;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final class PublicAccessController
{
    private const CONTACT_RULES = [
        'name' => ['required', 'string', 'max:100'],
        'email' => ['required', 'email', 'max:190'],
        'website' => ['nullable', 'string', 'max:1000'],
    ];

    public function application(SiteSettings $settings): Response|RedirectResponse
    {
        if (Applications::acceptsApplications() && ! Applications::enabled()) {
            return redirect(url('/').'#opening-times');
        }
        abort_unless(Applications::enabled(), 404);
        $packages = Applications::packages();
        $serverDetails = static fn (MediaServer $server) => [
            'id' => $server->id, 'name' => $server->name, 'type' => $server->type->label(),
        ];

        return Inertia::render('PublicRegistration', [
            'kind' => 'application',
            'storeUrl' => route('filament.app.apply.store'),
            'signInUrl' => route('filament.app.auth.login'),
            'mailEnabled' => $settings->get('mail_enabled') === '1',
            'questions' => Applications::questions(),
            'packages' => array_map(static fn (array $package) => [
                'label' => $package['label'],
                'description' => $package['description'],
                'servers' => Applications::servers($package['template'])->map($serverDetails),
            ], $packages),
            'servers' => $packages === [] ? Applications::servers()->map($serverDetails) : [],
        ]);
    }

    public function apply(Request $request, Applications $applications): RedirectResponse
    {
        abort_unless(Applications::enabled(), 404);
        $questions = Applications::questions();
        $packages = Applications::packages();
        $answers = [];
        foreach ($questions as $index => $question) {
            $answers['answers.'.$index] = ['required', 'string', 'max:1000'];
        }
        $packageId = $request->input('package');
        $package = is_numeric($packageId) ? ($packages[(int) $packageId] ?? null) : null;
        $serverIds = $package !== null || $packages === []
            ? Applications::servers($package['template'] ?? null)->pluck('id')->all() : [];
        $data = $request->validate(self::CONTACT_RULES + $answers + [
            'answers' => ['nullable', 'array', 'max:5'],
            'message' => ['nullable', 'string', 'max:1000'],
            'package' => [$packages === [] ? 'nullable' : 'required', 'integer', Rule::in(array_keys($packages))],
            'servers' => [count($serverIds) > 1 ? 'required' : 'nullable', 'array', 'list'],
            'servers.*' => ['integer', 'distinct', Rule::in($serverIds)],
        ]);

        if (blank($data['website'] ?? null)) {
            $applications->apply($data['name'], $data['email'], $data['message'] ?? null, $data['answers'] ?? [],
                isset($data['package']) ? (int) $data['package'] : null, array_map('intval', $data['servers'] ?? []));
        }
        Inertia::flash('registrationComplete', true);

        return to_route('filament.app.apply');
    }

    public function waitlist(Request $request, SiteSettings $settings): Response
    {
        abort_unless(Waitlist::enabled(), 404);

        return Inertia::render('PublicRegistration', [
            'kind' => $request->boolean('return') ? 'return' : 'waitlist', 'storeUrl' => route('filament.app.waitlist.store'), 'hours' => Waitlist::hours(),
            'perServer' => Waitlist::perServer(),
            'servers' => Waitlist::offered()->map(fn (MediaServer $server) => ['id' => $server->id, 'name' => $server->name, 'type' => $server->type->label()]),
            'signInUrl' => route('filament.app.auth.login'), 'mailEnabled' => $settings->get('mail_enabled') === '1',
            'packages' => [], 'questions' => [],
        ]);
    }

    public function joinWaitlist(Request $request, Waitlist $waitlist): RedirectResponse
    {
        abort_unless(Waitlist::enabled(), 404);
        $returning = $request->boolean('returning');
        $perServer = Waitlist::perServer();
        $available = Waitlist::offered()->pluck('id')->all();
        $data = $request->validate(self::CONTACT_RULES + [
            'returning' => ['sometimes', 'boolean'],
            'servers' => [$perServer || $returning ? 'required' : 'nullable', 'array', 'list'],
            'servers.*' => ['integer', 'distinct', Rule::in($available)],
        ]);
        if (blank($data['website'] ?? null)) {
            $servers = array_map('intval', $data['servers'] ?? []);
            if ($returning) {
                $waitlist->requestReturn($data['email'], $servers);
            } else {
                foreach ($perServer ? $servers : [null] as $server) {
                    $waitlist->join($data['name'], $data['email'], $server);
                }
            }
        }
        Inertia::flash('registrationComplete', true);

        return to_route('filament.app.waitlist', $returning ? ['return' => 1] : []);
    }

    public function restorePage(Request $request, WaitlistEntry $entry): Response
    {
        abort_unless($entry->status === 'invited' && $entry->returning_user_id !== null
            && $entry->invitation_id === (int) $request->query('invitation'), 404);

        return Inertia::render('WaitlistReturn', ['storeUrl' => $request->fullUrl(), 'server' => $entry->mediaServer?->name]);
    }

    public function restore(Request $request, WaitlistEntry $entry, Waitlist $waitlist): RedirectResponse
    {
        try {
            $waitlist->restore($entry, (int) $request->query('invitation'));
        } catch (\Throwable $error) {
            report($error);
            throw ValidationException::withMessages([
                'restore' => __('Access could not be restored. If the link is still valid, try again shortly or contact the club.'),
            ]);
        }

        return to_route('filament.app.auth.login')->with('signInNotice', __('Your media access has been restored. Sign in to your existing account.'));
    }

    public function ticket(string $token): Response
    {
        $ticket = $this->guestTicket($token);

        return Inertia::render('GuestConversation', [
            'subject' => $ticket->subject,
            'closed' => $ticket->status === 'closed',
            'replyUrl' => route('filament.app.ticket.guest.reply', $token),
            'messages' => $ticket->messages->map(fn (TicketMessage $message) => [
                'id' => $message->id,
                'author' => $message->from_staff ? __('Support') : $ticket->who(),
                'staff' => $message->from_staff,
                'date' => $message->created_at?->translatedFormat('j M, H:i'),
                'body' => $message->body,
            ]),
        ]);
    }

    public function reply(Request $request, string $token, Tickets $tickets): RedirectResponse
    {
        $ticket = $this->guestTicket($token);
        abort_if($ticket->status === 'closed', 403);
        $data = $request->validate(['body' => ['required', 'string', 'max:4000']]);
        $tickets->reply($ticket, null, $data['body'], false);
        Inertia::flash('notice', __('Sent. You get a mail when we answer.'));

        return to_route('filament.app.ticket.guest', $token);
    }

    private function guestTicket(string $token): Ticket
    {
        $ticket = Ticket::findByGuestToken($token);
        abort_if($ticket === null || $ticket->user_id !== null, 404);

        return $ticket;
    }
}
