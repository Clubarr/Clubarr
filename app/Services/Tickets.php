<?php

namespace App\Services;

use App\Models\AccessRequest;
use App\Models\Ticket;
use App\Models\TicketMessage;
use App\Models\User;
use App\Notifications\TicketNote;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * Tickets: open, answer, close. An answer from an admin goes to the member
 * (mail, Discord) or the guest (mail with their private link); one from them
 * becomes an admin alert. Bodies are plain text everywhere.
 */
class Tickets
{
    public function open(User $member, string $category, string $subject, string $body, ?int $serverId = null): Ticket
    {
        if ($serverId !== null && ! $member->serverAccounts()->where('media_server_id', $serverId)->exists()) {
            $serverId = null; // only one of the member's own servers
        }
        $ticket = new Ticket(['category' => array_key_exists($category, Ticket::categories()) ? $category : 'other',
            'subject' => mb_substr(trim($subject), 0, 150), 'media_server_id' => $serverId]);
        $ticket->user_id = $member->id;
        $ticket->last_activity_at = now();
        $ticket->save();
        $this->addMessage($ticket, $member, $body, false);
        Audit::log('ticket.opened', $ticket, ['who' => $member->name, 'subject' => $ticket->subject], $member->id);

        return $ticket;
    }

    /** The conversation behind an application; the applicant gets a private link to follow and answer it. */
    public function forApplication(AccessRequest $request, string $body): Ticket
    {
        $ticket = new Ticket(['category' => 'application', 'subject' => mb_substr(__('Application from :name', ['name' => $request->name]), 0, 150)]);
        $ticket->access_request_id = $request->id;
        $ticket->guest_name = $request->name;
        $ticket->guest_email = $request->email;
        $token = $ticket->newGuestToken();
        $ticket->last_activity_at = now();
        $ticket->save();
        $this->addMessage($ticket, null, $body, false);
        $this->mailGuest($ticket, $token, __('We have your application'), __('Thanks! We will look at it. You can follow it, and write to us, here:'));

        return $ticket;
    }

    /** An answer. $from null with $staff false: the guest (by their link, or by mail). */
    public function reply(Ticket $ticket, ?User $from, string $body, bool $staff, string $via = 'web'): TicketMessage
    {
        $message = $this->addMessage($ticket, $from, $body, $staff, $via);
        $ticket->forceFill(['status' => $staff ? 'answered' : 'open', 'last_activity_at' => now()])->save();
        if ($staff) {
            Audit::log('ticket.answered', $ticket, ['subject' => $ticket->subject]);
            $this->tellThem($ticket, $message);
        } else {
            Audit::log('ticket.replied', $ticket, ['who' => $ticket->who(), 'subject' => $ticket->subject], $from?->id);
        }

        return $message;
    }

    public function close(Ticket $ticket, ?User $by): void
    {
        $ticket->forceFill(['status' => 'closed', 'last_activity_at' => now()])->save();
        Audit::log('ticket.closed', $ticket, ['subject' => $ticket->subject], $by?->id);
    }

    public function reopen(Ticket $ticket, ?User $by): void
    {
        $ticket->forceFill(['status' => 'open', 'last_activity_at' => now()])->save();
        Audit::log('ticket.reopened', $ticket, ['subject' => $ticket->subject], $by?->id);
    }

    private function addMessage(Ticket $ticket, ?User $from, string $body, bool $staff, string $via = 'web'): TicketMessage
    {
        $message = new TicketMessage(['body' => mb_substr(trim($body), 0, 8000), 'via' => $via]);
        $message->ticket_id = $ticket->id;
        $message->user_id = $from?->id;
        $message->from_staff = $staff;
        $message->save();

        return $message;
    }

    private function tellThem(Ticket $ticket, TicketMessage $message): void
    {
        $subject = __('Answer: :subject', ['subject' => $ticket->subject]).' '.$ticket->mailTag();
        if ($ticket->user !== null) {
            MemberRequests::tell($ticket->user, $subject, $message->body."\n\n".__('Answer on your Help page: :url', ['url' => route('filament.app.studio.help', ['ticket' => $ticket->id])]));

            return;
        }
        // A guest: a fresh private link with every answer (the old one stops working).
        $token = $ticket->newGuestToken();
        $ticket->save();
        $this->mailGuest($ticket, $token, $subject, $message->body);
    }

    private function mailGuest(Ticket $ticket, string $token, string $subject, string $text): void
    {
        if ($ticket->guest_email === null || app(SiteSettings::class)->get('mail_enabled') !== '1') {
            return;
        }
        try {
            Notification::route('mail', $ticket->guest_email)->notify(new TicketNote((string) $ticket->guest_name, str_contains($subject, $ticket->mailTag()) ? $subject : $subject.' '.$ticket->mailTag(), $text, route('filament.app.ticket.guest', ['token' => $token])));
        } catch (Throwable $e) {
            MailLog::deliveryFailed();
            report($e);
        }
    }
}
