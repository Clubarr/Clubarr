<?php

namespace App\Http\Controllers;

use App\Models\Ticket;
use App\Models\TicketMessage;
use App\Models\User;
use App\Services\Audit;
use App\Services\TicketReads;
use App\Services\Tickets;
use App\Support\AdminRole;
use App\Support\StudioLayout;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

final class AdminTicketController
{
    public function index(Request $request, TicketReads $reads): Response
    {
        $admin = $this->admin($request);
        $statuses = Ticket::statuses();
        $categories = Ticket::categories();
        $priorities = Ticket::priorities();
        $data = $request->validate([
            'search' => ['nullable', 'string', 'max:150'],
            'status' => ['nullable', Rule::in(['all', 'unread', ...array_keys($statuses)])],
            'category' => ['nullable', Rule::in(array_keys($categories))],
            'priority' => ['nullable', Rule::in(array_keys($priorities))],
            'assignee' => ['nullable', 'integer', 'min:1'],
            'mine' => ['nullable', 'boolean'],
        ]);
        $search = trim($data['search'] ?? '');
        $status = $data['status'] ?? 'open';
        $tickets = Ticket::with(['user:id,name', 'assignee:id,name', 'mediaServer:id,name'])
            ->when($status === 'unread', fn ($query) => $query->whereIn('id', $reads->unreadTicketIds($admin, true)))
            ->when(! in_array($status, ['all', 'unread'], true), fn ($query) => $query->where('status', $status))
            ->when($search !== '', fn ($query) => $query->where('subject', 'like', '%'.$search.'%'))
            ->when(isset($data['category']), fn ($query) => $query->where('category', $data['category']))
            ->when(isset($data['priority']), fn ($query) => $query->where('priority', $data['priority']))
            ->when(($data['mine'] ?? false) || isset($data['assignee']), fn ($query) => $query->where('assigned_to', ($data['mine'] ?? false) ? $admin->id : $data['assignee']))
            ->orderByDesc('last_activity_at')->orderByDesc('id');

        $tickets = $tickets->paginate(20)->withQueryString();
        $unread = $reads->unreadByTicket($admin, true, $tickets->getCollection()->modelKeys());

        return Inertia::render('AdminTickets', StudioLayout::for($admin, 'admin-tickets') + [
            'statuses' => $statuses, 'categories' => $categories, 'priorities' => $priorities,
            'staff' => $this->staff(),
            'filters' => [
                'search' => $search, 'status' => $status, 'category' => $data['category'] ?? '',
                'priority' => $data['priority'] ?? '', 'assignee' => isset($data['assignee']) ? (int) $data['assignee'] : '',
                'mine' => (bool) ($data['mine'] ?? false),
            ],
            'tickets' => $tickets->through(fn (Ticket $ticket) => [
                'id' => $ticket->id, 'subject' => $ticket->subject, 'who' => $ticket->who(), 'server' => $ticket->mediaServer?->name,
                'status' => $ticket->status, 'category' => $ticket->category, 'priority' => $ticket->priority,
                'assignee' => $ticket->assignee?->name, 'activity' => $ticket->last_activity_at?->diffForHumans(),
                'url' => route('filament.admin.studio.tickets.show', $ticket),
                'unread' => $unread[$ticket->id] ?? 0,
            ]),
        ]);
    }

    public function show(Request $request, Ticket $ticket, TicketReads $reads): Response
    {
        $admin = $this->admin($request);
        $ticket->load(['user:id,name,email,is_admin', 'assignee:id,name', 'mediaServer:id,name']);
        $messages = $ticket->messages()->with('author:id,name')->reorder('id', 'desc')->paginate(30);
        if ($messages->currentPage() === 1) {
            $reads->readThrough($ticket, $admin, (int) $messages->getCollection()->max('id'));
        }

        return Inertia::render('AdminTicket', StudioLayout::for($admin, 'admin-tickets') + [
            'ticket' => [
                ...$ticket->only(['subject', 'status', 'category', 'priority', 'assigned_to']),
                'who' => $ticket->who(), 'email' => $ticket->email(), 'server' => $ticket->mediaServer?->name,
                'personUrl' => $ticket->user !== null
                    ? (AdminRole::full($admin) || ! $ticket->user->is_admin ? route('filament.admin.studio.members.detail', $ticket->user) : null)
                    : ($ticket->access_request_id !== null ? route('filament.admin.studio.applications', ['application_id' => $ticket->access_request_id]) : null),
                'personLabel' => $ticket->user !== null ? __('View member') : __('View application'),
            ],
            'messages' => $messages->through(fn (TicketMessage $message) => [
                'id' => $message->id, 'body' => $message->body, 'staff' => $message->from_staff, 'via' => $message->via,
                'author' => $message->author->name ?? ($message->from_staff ? __('Staff') : $ticket->who()),
                'time' => $message->created_at?->translatedFormat('j M Y, H:i'),
            ]),
            'staff' => $this->staff(),
            'categories' => Ticket::categories(), 'priorities' => Ticket::priorities(), 'statuses' => Ticket::statuses(),
            'updateUrl' => route('filament.admin.studio.tickets.update', $ticket),
            'replyUrl' => route('filament.admin.studio.tickets.reply', $ticket),
            'stateUrl' => route('filament.admin.studio.tickets.state', $ticket),
        ]);
    }

    public function update(Request $request, Ticket $ticket): RedirectResponse
    {
        $this->admin($request);
        $data = $request->validate([
            'category' => ['required', Rule::in(array_keys(Ticket::categories()))],
            'priority' => ['required', Rule::in(Ticket::PRIORITIES)],
            'assigned_to' => ['nullable', 'integer', Rule::exists('users', 'id')->where('is_admin', true)],
        ]);
        $ticket->forceFill($data + ['assigned_to' => null])->save();
        Audit::log('ticket.updated', $ticket, ['category' => $ticket->category, 'priority' => $ticket->priority]);

        return $this->done($ticket, __('Ticket settings saved.'));
    }

    public function reply(Request $request, Ticket $ticket, Tickets $tickets): RedirectResponse
    {
        $admin = $this->admin($request);
        $data = $request->validate(['body' => ['required', 'string', 'max:8000'], 'close' => ['sometimes', 'boolean']]);
        $tickets->reply($ticket, $admin, $data['body'], true);
        if ($data['close'] ?? false) {
            $tickets->close($ticket, $admin);
        }
        Ticket::whereKey($ticket->id)->whereNull('assigned_to')->update(['assigned_to' => $admin->id]);

        return $this->done($ticket, __('Reply sent.'));
    }

    public function state(Request $request, Ticket $ticket, Tickets $tickets): RedirectResponse
    {
        $admin = $this->admin($request);
        $data = $request->validate(['close' => ['required', 'boolean']]);
        if ($data['close']) {
            $tickets->close($ticket, $admin);
        } else {
            $tickets->reopen($ticket, $admin);
        }

        return $this->done($ticket, $data['close'] ? __('Ticket closed.') : __('Ticket reopened.'));
    }

    private function done(Ticket $ticket, string $notice): RedirectResponse
    {
        Inertia::flash('notice', $notice);

        return to_route('filament.admin.studio.tickets.show', $ticket);
    }

    private function admin(Request $request): User
    {
        $admin = $request->user();
        abort_unless($admin instanceof User && $admin->is_admin, 403);

        return $admin;
    }

    private function staff(): array
    {
        return User::where('is_admin', true)->orderBy('name')->get(['id', 'name'])->all();
    }
}
