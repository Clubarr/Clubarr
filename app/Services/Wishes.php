<?php

namespace App\Services;

use App\Models\User;
use App\Models\Wish;
use Illuminate\Support\Facades\DB;

/** Wishes: members wish for titles and vote; admins add them or not, and the voters hear about it. */
class Wishes
{
    public static function enabled(): bool
    {
        return app(SiteSettings::class)->get('wishes_enabled') !== '0';
    }

    public function wish(User $member, string $title, ?string $note, ?array $catalog = null): Wish
    {
        $title = trim(preg_replace('/\s+/', ' ', $title) ?? '');
        // The same open wish twice is one wish with one more vote.
        $open = Wish::where('status', 'open');
        $same = $catalog === null
            ? $open->whereNull('catalog')->whereRaw('lower(title) = ?', [mb_strtolower($title)])->first()
            : $open->where('catalog->provider', $catalog['provider'])->where('catalog->id', $catalog['id'])->first();
        if ($same !== null) {
            $this->vote($same, $member, true);

            return $same;
        }
        $wish = Wish::create(['status' => 'open', 'user_id' => $member->id, 'title' => mb_substr($title, 0, 150), 'catalog' => $catalog, 'note' => filled($note) ? mb_substr(trim($note), 0, 500) : null]);
        $this->vote($wish, $member, true);
        Audit::log('wish.made', $wish, ['title' => $wish->title], $member->id);

        return $wish;
    }

    /** Votes (or takes the vote back); only on open wishes. */
    public function vote(Wish $wish, User $member, bool $on): void
    {
        if ($wish->status !== 'open') {
            return;
        }
        DB::transaction(function () use ($wish, $member, $on) {
            $on ? $wish->voters()->syncWithoutDetaching([$member->id]) : $wish->voters()->detach($member->id);
            $wish->forceFill(['votes' => $wish->voters()->count()])->save();
        });
    }

    public function decide(Wish $wish, string $status, ?string $answer): void
    {
        $wish->forceFill(['status' => $status, 'answer' => filled($answer) ? mb_substr(trim($answer), 0, 500) : null, 'decided_at' => now()])->save();
        Audit::log('wish.'.$status, $wish, ['title' => $wish->title]);
        $text = $status === 'added'
            ? __(':title is on the server now. Enjoy!', ['title' => $wish->title])
            : __(':title will not be added this time.', ['title' => $wish->title]);
        if (filled($wish->answer)) {
            $text .= "\n\n".$wish->answer;
        }
        foreach ($wish->voters()->whereNull('disabled_at')->get() as $voter) {
            MemberRequests::tell($voter, $status === 'added' ? __('Your wish came true') : __('About your wish'), $text);
        }
    }
}
