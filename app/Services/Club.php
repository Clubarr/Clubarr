<?php

namespace App\Services;

use App\Models\Announcement;
use App\Models\ClubPost;
use App\Models\User;
use App\Models\Wish;
use Illuminate\Support\Facades\DB;

/**
 * The club: posts and comments by members (plain text), emoji reactions on
 * posts, messages and wishes (only how many are shown, never who), and
 * reports that hide a post until an admin looks at it.
 */
class Club
{
    public const EMOJIS = ['👍', '❤️', '😂', '🍿', '🎉'];

    /** What can be reacted to, and its model. */
    public const SUBJECTS = ['post' => ClubPost::class, 'message' => Announcement::class, 'wish' => Wish::class];

    public static function postsEnabled(): bool
    {
        return app(SiteSettings::class)->get('club_posts') !== '0';
    }

    /** Members with access (and admins) may write; paused or ended members only read. */
    public static function canWrite(User $user): bool
    {
        return self::postsEnabled() && $user->disabled_at === null && ($user->is_admin || $user->hasActiveAccess());
    }

    public function post(User $author, string $body, ?ClubPost $parent = null): ClubPost
    {
        $post = ClubPost::create(['user_id' => $author->id, 'parent_id' => $parent?->id, 'body' => mb_substr(trim($body), 0, $parent ? 500 : 1000)]);
        Audit::log($parent ? 'club.commented' : 'club.posted', $post, [], $author->id);

        return $post;
    }

    /** Their own, or anything for an admin. */
    public function delete(ClubPost $post, User $by): bool
    {
        if ($post->user_id !== $by->id && ! $by->is_admin) {
            return false;
        }
        Audit::log('club.deleted', null, ['post' => $post->id, 'by_author' => $post->user_id === $by->id], $by->id);
        $post->delete();

        return true;
    }

    /** One report per member; enough reports hide it until an admin looks. */
    public function report(ClubPost $post, User $by): void
    {
        DB::transaction(function () use ($post, $by): void {
            $current = ClubPost::query()->lockForUpdate()->find($post->id);
            if ($current === null || $current->hidden_at !== null || $current->user_id === $by->id) {
                return;
            }
            if (DB::table('club_reports')->insertOrIgnore(['club_post_id' => $current->id, 'user_id' => $by->id]) === 0) {
                return;
            }
            $reports = DB::table('club_reports')->where('club_post_id', $current->id)->count();
            $current->forceFill(['reports' => $reports, 'hidden_at' => $reports >= ClubPost::HIDE_AFTER_REPORTS ? now() : null])->save();
            Audit::log('club.reported', $current, ['reports' => $reports], $by->id);
        });
    }

    /** An admin's decision: keep it (shown again, reports cleared) or hide it. */
    public function moderate(ClubPost $post, bool $keep): void
    {
        DB::transaction(function () use ($post, $keep): void {
            $current = ClubPost::query()->lockForUpdate()->findOrFail($post->id);
            DB::table('club_reports')->where('club_post_id', $current->id)->delete();
            $current->forceFill(['reports' => 0, 'hidden_at' => $keep ? null : now()])->save();
        });
        Audit::log($keep ? 'club.kept' : 'club.hidden', $post);
    }

    /** Adds or takes back one reaction. */
    public function react(User $user, string $type, int $id, string $emoji): void
    {
        $model = self::SUBJECTS[$type] ?? null;
        if ($model === null || ! in_array($emoji, self::EMOJIS, true) || ! $model::whereKey($id)->exists()) {
            return;
        }
        $row = ['user_id' => $user->id, 'subject_type' => $type, 'subject_id' => $id, 'emoji' => $emoji];
        if (DB::table('reactions')->where($row)->delete() === 0) {
            DB::table('reactions')->insertOrIgnore($row);
        }
    }

    /**
     * How many of each emoji, and which this member gave.
     *
     * @param  list<int>  $ids
     * @return array<int, array<string, array{count: int, mine: bool}>>
     */
    public function reactions(string $type, array $ids, User $viewer): array
    {
        $out = [];
        if ($ids === []) {
            return $out;
        }
        foreach (DB::table('reactions')->where('subject_type', $type)->whereIn('subject_id', $ids)
            ->selectRaw('subject_id, emoji, count(*) as n, max(case when user_id = ? then 1 else 0 end) as mine', [$viewer->id])
            ->groupBy('subject_id', 'emoji')->get() as $row) {
            $out[(int) $row->subject_id][(string) $row->emoji] = ['count' => (int) $row->n, 'mine' => (bool) $row->mine];
        }

        return $out;
    }
}
