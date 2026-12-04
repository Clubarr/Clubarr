<?php

namespace App\Http\Controllers;

use App\Models\ServerAccount;
use App\Models\Ticket;
use App\Models\TicketMessage;
use App\Models\User;
use App\Services\TicketReads;
use App\Services\Tickets;
use App\Services\WizardSteps;
use App\Support\StudioLayout;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

final class MemberHelpController
{
    public function show(Request $request, WizardSteps $guides, TicketReads $reads): Response
    {
        /** @var User $member */
        $member = $request->user();

        $server = $request->integer('server');
        $focused = $request->integer('ticket');
        $onlyUnread = $focused < 1 && $request->boolean('unread');
        $servers = $member->serverAccounts()->with('mediaServer')->get()->map(fn (ServerAccount $account) => [
            'id' => $account->media_server_id, 'name' => $account->mediaServer->name,
        ]);
        $tickets = Ticket::where('user_id', $member->id)->with(['mediaServer', 'messages.author'])
            ->when($focused > 0, fn ($query) => $query->whereKey($focused))
            ->when($onlyUnread, fn ($query) => $query->whereIn('id', $reads->unreadTicketIds($member, false)))
            ->latest('last_activity_at')->latest('id')->paginate(30)->withQueryString();
        $unread = $reads->unreadByTicket($member, false, $tickets->getCollection()->modelKeys());

        return Inertia::render('MemberHelp', StudioLayout::for($member, 'help') + [
            'guides' => $guides->forDisplay($member),
            'focusedTicket' => $focused > 0 ? $focused : null,
            'onlyUnread' => $onlyUnread,
            'ticketPages' => [
                'prev_page_url' => $tickets->previousPageUrl(), 'next_page_url' => $tickets->nextPageUrl(),
                'current_page' => $tickets->currentPage(), 'last_page' => $tickets->lastPage(),
            ],
            'tickets' => $tickets->getCollection()->map(fn (Ticket $ticket) => [
                'id' => $ticket->id, 'subject' => $ticket->subject, 'status' => Ticket::statuses()[$ticket->status],
                'closed' => $ticket->status === 'closed', 'category' => Ticket::categories()[$ticket->category],
                'date' => $ticket->created_at?->translatedFormat('j M Y'), 'server' => $ticket->mediaServer?->name,
                'replyUrl' => route('filament.app.studio.help.reply', $ticket), 'closeUrl' => route('filament.app.studio.help.close', $ticket),
                'readUrl' => route('filament.app.studio.help.read', $ticket), 'unread' => $unread[$ticket->id] ?? 0,
                'url' => route('filament.app.studio.help', ['ticket' => $ticket->id]),
                'latestMessage' => (int) $ticket->messages->max('id'),
                'messages' => $ticket->messages->map(fn (TicketMessage $message) => [
                    'id' => $message->id, 'staff' => $message->from_staff, 'byMail' => $message->via === 'mail',
                    'author' => $message->from_staff ? ($message->author->name ?? __('Us')) : $member->name,
                    'date' => $message->created_at?->translatedFormat('j M, H:i'), 'body' => $message->body,
                ]),
            ]),
            'categories' => Arr::except(Ticket::categories(), 'application'),
            'servers' => $servers,
            'reportServer' => $servers->contains('id', $server) ? $server : null,
            'storeUrl' => route('filament.app.studio.help.store'),
        ]);
    }

    public function read(Request $request, Ticket $ticket, TicketReads $reads): RedirectResponse
    {
        /** @var User $member */
        $member = $request->user();
        abort_unless($ticket->user_id === $member->id, 404);
        $data = $request->validate(['through' => ['required', 'integer', 'min:1']]);
        abort_unless($ticket->messages()->whereKey($data['through'])->exists(), 404);
        $reads->readThrough($ticket, $member, (int) $data['through']);

        return back(303);
    }

    public function store(Request $request, Tickets $tickets): RedirectResponse
    {
        /** @var User $member */
        $member = $request->user();
        $data = $request->validate([
            'category' => ['required', Rule::in(array_keys(Arr::except(Ticket::categories(), 'application')))],
            'server' => ['nullable', 'integer', Rule::in($member->serverAccounts()->pluck('media_server_id')->all())],
            'subject' => ['required', 'string', 'max:150'],
            'body' => ['required', 'string', 'max:4000'],
        ]);

        $tickets->open($member, $data['category'], $data['subject'], $data['body'], isset($data['server']) ? (int) $data['server'] : null);
        Inertia::flash('notice', __('Thanks! We have got it and will answer here (and by mail).'));

        return to_route('filament.app.studio.help');
    }

    public function reply(Request $request, Ticket $ticket, Tickets $tickets): RedirectResponse
    {
        /** @var User $member */
        $member = $request->user();
        abort_unless($ticket->user_id === $member->id, 404);
        $data = $request->validate(['body' => ['required', 'string', 'max:4000']]);

        $tickets->reply($ticket, $member, $data['body'], false);
        Inertia::flash('notice', __('Sent.'));

        return to_route('filament.app.studio.help');
    }

    public function close(Request $request, Ticket $ticket, Tickets $tickets): RedirectResponse
    {
        /** @var User $member */
        $member = $request->user();
        abort_unless($ticket->user_id === $member->id, 404);
        if ($ticket->status !== 'closed') {
            $tickets->close($ticket, $member);
        }

        return to_route('filament.app.studio.help');
    }
}
