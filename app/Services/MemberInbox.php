<?php

namespace App\Services;

use App\Models\MemberNotice;
use App\Models\User;
use App\Support\MemberNotifications;
use Throwable;

/** In-account notes, independent of external delivery and never security mail. */
final class MemberInbox
{
    public static function record(User $user, string $kind, string $title, string $body): void
    {
        if (! in_array($kind, MemberNotifications::EVENTS, true) || ! MemberNotifications::wants($user, $kind, 'in_app')) {
            return;
        }
        try {
            MemberNotice::create(['user_id' => $user->id, 'kind' => $kind, 'title' => mb_substr($title, 0, 200), 'body' => mb_substr($body, 0, 2000)]);
        } catch (Throwable $e) {
            // An inbox storage problem must not block existing mail/push/Discord.
            report($e);
        }
    }

    /** @return array{inbox: list<array<string, mixed>>, unread: int} */
    public static function forMember(User $user): array
    {
        $query = MemberNotice::query()->where('user_id', $user->id)->where('created_at', '>=', now()->subDays(30));

        return [
            'inbox' => (clone $query)->latest('id')->limit(30)->get()->map(fn (MemberNotice $notice) => [
                'id' => $notice->id, 'kind' => $notice->kind, 'title' => $notice->title, 'body' => $notice->body,
                'at' => $notice->created_at?->toIso8601String(), 'read' => $notice->read_at !== null,
            ])->values()->all(),
            'unread' => (clone $query)->whereNull('read_at')->count(),
        ];
    }

    public static function markRead(User $user, ?int $id): void
    {
        $query = MemberNotice::query()->where('user_id', $user->id)->where('created_at', '>=', now()->subDays(30));
        if ($id !== null) {
            $query->whereKey($id);
            abort_unless((clone $query)->exists(), 404);
        }
        $query->whereNull('read_at')->update(['read_at' => now()]);
    }
}
