<?php

namespace App\Models;

use App\Enums\AccountStatus;
use App\Services\Access\AccessCoordinator;
use App\Services\MemberAccountProtection;
use App\Support\Languages;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Translation\HasLocalePreference;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use SensitiveParameter;

/**
 * A member (or admin) of the club. Members are made only by redeeming an
 * invitation; admins in the setup or by another admin.
 *
 * @property int $id
 * @property string $name
 * @property string $email
 * @property bool $is_admin
 * @property string|null $admin_role null: a full admin; 'moderator' (see AdminRole)
 * @property Carbon|null $self_paused_at
 * @property bool $episode_alerts
 * @property bool $newsletter
 * @property Carbon|null $episodes_told_at
 * @property Carbon|null $self_pause_until
 * @property Carbon|null $access_expires_at
 * @property Carbon|null $disabled_at
 * @property Carbon|null $expiry_warned_at
 * @property Carbon|null $last_login_at
 * @property string|null $app_authentication_secret
 * @property array<string>|null $app_authentication_recovery_codes
 * @property int|null $max_streams
 * @property int|null $request_limit
 * @property list<string>|null $request_overrides
 * @property int|null $seerr_user_id
 * @property string|null $discord_id
 * @property string|null $discord_username
 * @property bool $digest
 * @property Carbon|null $digest_sent_at
 * @property Carbon|null $last_seen_at
 * @property Carbon|null $last_portal_activity_at
 * @property Carbon|null $inactive_paused_at
 * @property bool $inactivity_exempt
 * @property Carbon|null $inactivity_grace_until
 * @property Carbon|null $inactive_warned_at
 * @property string|null $oidc_sub
 * @property bool $seerr_access
 * @property string|null $admin_note
 * @property array{favorites: list<string>, closed: list<string>}|null $admin_navigation
 * @property list<array{id: string, size: string, hidden: bool}>|null $admin_dashboard_layout
 * @property bool $visual_effects
 * @property string|null $member_theme
 * @property string|null $admin_theme
 * @property string|null $locale the member's own language (one that is on, see Languages); null: the site's
 * @property array<string, array<string, bool>>|null $notification_preferences see MemberNotifications; null: everything on
 * @property array{device?: string|null, done?: list<string>, completed_at?: string|null}|null $onboarding see MemberOnboarding
 */
class User extends Authenticatable implements HasLocalePreference
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /** Only what a person may set about themselves; is_admin etc. are set explicitly. */
    protected $fillable = ['name', 'email', 'password'];

    protected $hidden = ['password', 'remember_token', 'app_authentication_secret', 'app_authentication_recovery_codes', 'oidc_sub', 'admin_note', 'admin_dashboard_layout'];

    protected function casts(): array
    {
        return [
            'inactivity_exempt' => 'boolean',
            'inactivity_grace_until' => 'datetime',
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_admin' => 'boolean',
            'app_authentication_secret' => 'encrypted',
            'app_authentication_recovery_codes' => 'encrypted:array',
            'access_expires_at' => 'datetime',
            'self_paused_at' => 'datetime',
            'episode_alerts' => 'boolean',
            'newsletter' => 'boolean',
            'episodes_told_at' => 'datetime',
            'self_pause_until' => 'datetime',
            'expiry_warned_at' => 'datetime',
            'disabled_at' => 'datetime',
            'last_login_at' => 'datetime',
            'max_streams' => 'integer',
            'request_limit' => 'integer',
            'request_overrides' => 'array',
            'admin_navigation' => 'array',
            'admin_dashboard_layout' => 'array',
            'notification_preferences' => 'array',
            'visual_effects' => 'boolean',
            'onboarding' => 'array',
            'seerr_user_id' => 'integer',
            'digest' => 'boolean',
            'seerr_access' => 'boolean',
            'digest_sent_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'last_portal_activity_at' => 'datetime',
            'inactive_paused_at' => 'datetime',
            'inactive_warned_at' => 'datetime',
        ];
    }

    /** Personal display modes, independent of the installed site theme. */
    public function themePreference(string $scope): ?string
    {
        $mode = match ($scope) {
            'member' => $this->member_theme,
            'admin' => $this->is_admin ? $this->admin_theme : null,
            default => null,
        };

        return in_array($mode, ['light', 'dark'], true) ? $mode : null;
    }

    /** The language the member chose themselves, when it is one Clubarr has. */
    public function ownLocale(): ?string
    {
        return Languages::isEnabled($this->locale) ? $this->locale : null;
    }

    /**
     * The language of mails to them: their own, or else the site's. Never the language of
     * whoever's request happens to send the mail (Laravel falls back to the current locale).
     */
    public function preferredLocale(): ?string
    {
        return $this->ownLocale() ?? Languages::site();
    }

    /** @return HasMany<ServerAccount, $this> */
    public function serverAccounts(): HasMany
    {
        return $this->hasMany(ServerAccount::class);
    }

    /** @return HasMany<ExtraUser, $this> extra users for the member's family */
    public function extraUsers(): HasMany
    {
        return $this->hasMany(ExtraUser::class);
    }

    /** @return BelongsToMany<MovieNight, $this> movie nights they are coming to */
    public function movieNights(): BelongsToMany
    {
        return $this->belongsToMany(MovieNight::class);
    }

    /** @return HasMany<KnownDevice, $this> */
    public function knownDevices(): HasMany
    {
        return $this->hasMany(KnownDevice::class);
    }

    /** @return BelongsToMany<MemberGroup, $this> */
    public function groups(): BelongsToMany
    {
        return $this->belongsToMany(MemberGroup::class);
    }

    /** @return HasMany<MediaRequest, $this> */
    public function mediaRequests(): HasMany
    {
        return $this->hasMany(MediaRequest::class);
    }

    /** Has access now: not disabled, not ended, and at least one user on a server. */
    protected static function booted(): void
    {
        static::updating(function (User $member) {
            if ($member->isDirty(['access_expires_at', 'self_paused_at', 'is_admin'])
                || ($member->isDirty('disabled_at') && $member->disabled_at === null)) {
                AccessCoordinator::legacy($member->id);
            }
        });
        // Plays tied to the member only by their server user name go too (those with their id cascade).
        static::deleting(fn (User $user) => PlaySession::forget($user));
        // New members start in the language the admin chose for them (Settings → Languages), else the site's.
        static::creating(function (User $user) {
            if (! $user->is_admin && $user->locale === null) {
                $user->locale = Languages::forNewMembers();
            }
        });
    }

    /** @return bool|null */
    public function delete()
    {
        if (! $this->exists) {
            return parent::delete();
        }

        return $this->getConnection()->transaction(function () {
            self::query()->whereKey($this->id)->lockForUpdate()->firstOrFail();
            AccessCoordinator::legacy($this->id);
            app(MemberAccountProtection::class)->beforeDelete($this);

            return parent::delete();
        });
    }

    public function hasActiveAccess(): bool
    {
        if ($this->exists && AccessCoordinator::managed($this->id)) {
            return app(AccessCoordinator::class)->active($this);
        }

        return $this->disabled_at === null && ! $this->hasAccessExpired()
            && $this->serverAccounts()->where('status', AccountStatus::Active)->exists();
    }

    public function hasAccessExpired(): bool
    {
        return $this->access_expires_at !== null && $this->access_expires_at->isPast()
            && (! $this->exists || ! AccessCoordinator::managed($this->id) || ! app(AccessCoordinator::class)->active($this));
    }

    /** @param Builder<User> $query */
    public function scopeMembers(Builder $query): void
    {
        $query->where('is_admin', false);
    }

    public function saveAppAuthenticationSecret(#[SensitiveParameter] ?string $secret): void
    {
        $this->app_authentication_secret = $secret;
        $this->save();
    }

    public function saveAppAuthenticationRecoveryCodes(#[SensitiveParameter] ?array $codes): void
    {
        $this->app_authentication_recovery_codes = $codes;
        $this->save();
    }
}
