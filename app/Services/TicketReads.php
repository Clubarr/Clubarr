<?php

namespace App\Services;

use App\Models\Ticket;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;

final class TicketReads
{
    private function incoming(User $viewer, bool $staff): Builder
    {
        return DB::table('ticket_messages as message')
            ->join('tickets as ticket', 'ticket.id', '=', 'message.ticket_id')
            ->leftJoin('ticket_reads as seen', fn (JoinClause $join) => $join
                ->on('seen.ticket_id', '=', 'ticket.id')->where('seen.user_id', $viewer->id))
            ->where('message.from_staff', ! $staff)
            ->when(! $staff, fn (Builder $query) => $query->where('ticket.user_id', $viewer->id))
            ->when($staff, fn (Builder $query) => $query->where('ticket.status', 'open'))
            ->where(fn (Builder $query) => $query->whereNull('message.user_id')->orWhere('message.user_id', '!=', $viewer->id))
            ->where(fn (Builder $query) => $query->whereNull('seen.message_id')->orWhereColumn('message.id', '>', 'seen.message_id'));
    }

    public function unreadTickets(User $viewer, bool $staff): int
    {
        return $this->incoming($viewer, $staff)->distinct()->count('message.ticket_id');
    }

    public function unreadTicketIds(User $viewer, bool $staff): Builder
    {
        return $this->incoming($viewer, $staff)->select('message.ticket_id');
    }

    /** @param  list<int>  $ids
     * @return array<int, int>
     */
    public function unreadByTicket(User $viewer, bool $staff, array $ids): array
    {
        return $this->incoming($viewer, $staff)->whereIn('ticket.id', $ids)->groupBy('ticket.id')
            ->selectRaw('ticket.id, COUNT(*) as unread')->pluck('unread', 'id')->all();
    }

    public function readThrough(Ticket $ticket, User $viewer, int $messageId): void
    {
        if ($messageId <= 0) {
            return;
        }
        $key = ['ticket_id' => $ticket->id, 'user_id' => $viewer->id];
        DB::table('ticket_reads')->insertOrIgnore($key + ['message_id' => $messageId]);
        DB::table('ticket_reads')->where($key)->where('message_id', '<', $messageId)->update(['message_id' => $messageId]);
    }
}
