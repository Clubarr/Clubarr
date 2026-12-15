<?php

namespace App\Models;

use App\Enums\AccountStatus;
use App\Enums\ServerType;
use App\MediaServers\Contracts\MediaServerDriver;
use App\MediaServers\DriverFactory;
use App\Services\Health\IntegrationHealth;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * @property int $id
 * @property array{days?: int|null, warning?: int|null, activity?: string|null}|null $inactivity_rules
 * @property ServerType $type
 * @property string $name
 * @property string $url
 * @property string|null $public_url
 * @property string $api_key
 * @property array<string, mixed>|null $settings
 * @property array<string, array<string, mixed>>|null $request_settings
 * @property string $monitoring_source
 * @property string|null $tracearr_server_id
 * @property Carbon|null $monitoring_since
 * @property bool $is_enabled
 * @property int|null $capacity
 * @property Carbon|null $last_checked_at
 * @property string|null $last_error
 */
class MediaServer extends Model
{
    protected $fillable = ['type', 'name', 'url', 'public_url', 'api_key', 'settings', 'request_settings', 'is_enabled', 'capacity', 'monitoring_source', 'tracearr_server_id', 'monitoring_since'];

    // Match the database default before a newly created model is reloaded.
    protected $attributes = ['is_enabled' => true, 'monitoring_source' => 'auto'];

    protected $hidden = ['api_key', 'request_settings'];

    protected static function booted(): void
    {
        $guard = static function (self $server): void {
            if ($server->accounts()->join('access_member_states as authority', 'authority.user_id', '=', 'server_accounts.user_id')
                ->where('authority.authority', '!=', 'legacy')->exists()) {
                throw ValidationException::withMessages(['access' => 'Return managed accounts to legacy before replacing this server.']);
            }
        };
        static::deleting($guard);
        static::updating(function (self $server) use ($guard): void {
            if ($server->isDirty(['url', 'type', 'is_enabled'])) {
                $guard($server);
            }
        });
        static::updated(function (self $server): void {
            if ($server->wasChanged(['name', 'url', 'is_enabled'])) {
                IntegrationHealth::forget((string) $server->getOriginal('name'), (string) $server->getOriginal('url'));
            }
            if ($server->wasChanged(['request_settings', 'is_enabled'])) {
                IntegrationHealth::forgetArrConnections($server->getOriginal('request_settings'));
            }
        });
        static::deleted(function (self $server): void {
            IntegrationHealth::forget($server->name, $server->url);
            IntegrationHealth::forgetArrConnections($server->request_settings);
        });
    }

    protected function casts(): array
    {
        return [
            'inactivity_rules' => 'array',
            'type' => ServerType::class,
            'api_key' => 'encrypted',
            'settings' => 'array',
            'request_settings' => 'encrypted:array',
            'is_enabled' => 'boolean',
            'capacity' => 'integer',
            'last_checked_at' => 'datetime',
            'monitoring_since' => 'datetime',
        ];
    }

    /** @return HasMany<Library, $this> */
    public function libraries(): HasMany
    {
        return $this->hasMany(Library::class)->orderBy('name');
    }

    /** @return BelongsToMany<Invitation, $this> */
    public function invitations(): BelongsToMany
    {
        return $this->belongsToMany(Invitation::class)->withPivot('library_ids');
    }

    /** @return HasMany<ServerAccount, $this> */
    public function accounts(): HasMany
    {
        return $this->hasMany(ServerAccount::class);
    }

    /** Members on it now (active, or still to finish a Silo link or Plex share). */
    public function seatsTaken(): int
    {
        return $this->accounts()->whereIn('status', [AccountStatus::Active, AccountStatus::Pending])->count();
    }

    public function isFull(): bool
    {
        return $this->capacity !== null && $this->seatsTaken() >= $this->capacity;
    }

    public function driver(): MediaServerDriver
    {
        return app(DriverFactory::class)->for($this);
    }

    /** Where members open the server. */
    public function openUrl(): string
    {
        return $this->public_url ?: $this->url;
    }

    /** Where members watch: Plex opens this server's libraries in app.plex.tv; the others their address. */
    public function watchUrl(): string
    {
        if ($this->type !== ServerType::Plex) {
            return $this->openUrl();
        }
        $machine = (string) $this->setting('machine_id', '');

        return preg_match('/^[A-Za-z0-9]{8,64}$/', $machine) ? 'https://app.plex.tv/desktop/#!/media/'.$machine.'/com.plexapp.plugins.library' : 'https://app.plex.tv';
    }

    public function setting(string $key, mixed $default = null): mixed
    {
        return $this->settings[$key] ?? $default;
    }
}
