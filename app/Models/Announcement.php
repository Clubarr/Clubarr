<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * @property int $id
 * @property string $title
 * @property string $body
 * @property int|null $media_server_id
 * @property bool $by_mail
 * @property bool $by_discord
 * @property bool $as_banner
 * @property string $banner_type
 * @property bool $banner_dismissible
 * @property Carbon|null $banner_starts_at
 * @property Carbon|null $banner_until
 * @property int $mailed
 * @property int $discorded
 * @property Carbon|null $sent_at when sending started
 * @property Carbon|null $finished_at when every member was sent to
 * @property int|null $send_cursor the last member sent to (SendLease)
 */
class Announcement extends Model
{
    public const BANNER_TYPES = ['info', 'news', 'warning', 'critical'];

    protected $attributes = ['banner_type' => 'info', 'banner_dismissible' => false];

    protected $fillable = ['title', 'body', 'media_server_id', 'by_mail', 'by_discord', 'as_banner', 'banner_until', 'banner_type', 'banner_dismissible', 'banner_starts_at'];

    protected function casts(): array
    {
        return ['by_mail' => 'boolean', 'by_discord' => 'boolean', 'as_banner' => 'boolean', 'banner_dismissible' => 'boolean', 'banner_starts_at' => 'datetime', 'banner_until' => 'datetime', 'sent_at' => 'datetime', 'finished_at' => 'datetime', 'send_lease_until' => 'datetime'];
    }

    /** @return BelongsTo<MediaServer, $this> */
    public function mediaServer(): BelongsTo
    {
        return $this->belongsTo(MediaServer::class);
    }

    /**
     * The members it is for: active members, of one server or all.
     *
     * @return Builder<User>
     */
    public function recipients(): Builder
    {
        return User::members()->whereNull('disabled_at')
            ->when($this->media_server_id !== null, fn (Builder $q) => $q->whereHas('serverAccounts', fn (Builder $a) => $a->where('media_server_id', $this->media_server_id)));
    }

    /**
     * Active banners for the member's audience, including already dismissed ones.
     *
     * @return Builder<Announcement>
     */
    public static function eligibleBanners(User $user): Builder
    {
        $servers = $user->serverAccounts()->pluck('media_server_id');

        return self::where('as_banner', true)
            ->where(fn (Builder $q) => $q->whereNull('banner_starts_at')->orWhere('banner_starts_at', '<=', now()))
            ->where(fn (Builder $q) => $q->whereNull('banner_until')->orWhere('banner_until', '>', now()))
            ->where(fn (Builder $q) => $q->whereNull('media_server_id')->orWhereIn('media_server_id', $servers));
    }

    /**
     * Banners a member sees now, highest severity first and newest first within each type.
     *
     * @return Collection<int, Announcement>
     */
    public static function bannersFor(User $user): Collection
    {
        return self::eligibleBanners($user)
            ->where(fn (Builder $q) => $q->where('banner_dismissible', false)
                ->orWhereNotIn('id', DB::table('announcement_dismissals')->where('user_id', $user->id)->select('announcement_id')))
            ->orderByRaw("case banner_type when 'critical' then 0 when 'warning' then 1 when 'news' then 2 else 3 end")
            ->latest()->orderByDesc('id')->limit(3)->get();
    }

    /** @return array{id: int, title: string, body: string, type: string, dismissUrl: string|null} */
    public function bannerData(): array
    {
        return [
            'id' => $this->id, 'title' => $this->title, 'body' => $this->body, 'type' => $this->banner_type,
            'dismissUrl' => $this->banner_dismissible ? route('filament.app.studio.announcements.dismiss', $this) : null,
        ];
    }
}
