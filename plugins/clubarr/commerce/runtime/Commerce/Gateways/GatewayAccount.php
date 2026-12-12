<?php

namespace App\Commerce\Gateways;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A gateway account per gateway and environment (§4.1). Credentials and the webhook secret are
 * encrypted at rest and never serialised to the browser.
 *
 * @property int $id
 * @property string $public_id
 * @property string $gateway
 * @property string $environment
 * @property bool $enabled
 * @property string $label
 * @property ?array<string, string> $credentials
 * @property ?string $webhook_secret
 * @property ?string $previous_webhook_secret the Stripe secret or PayPal webhook id before the last rotation (encrypted)
 * @property ?Carbon $previous_webhook_expires_at
 * @property ?string $merchant_ref
 * @property ?string $api_version
 * @property ?Carbon $last_test_at
 * @property ?bool $last_test_ok
 * @property ?int $created_by
 */
final class GatewayAccount extends Model
{
    use HasUlids;

    protected $table = 'commerce_gateway_accounts';

    protected $guarded = ['id', 'public_id'];

    protected $hidden = ['credentials', 'webhook_secret', 'previous_webhook_secret'];

    protected function casts(): array
    {
        return ['enabled' => 'boolean', 'credentials' => 'encrypted:array', 'webhook_secret' => 'encrypted', 'previous_webhook_secret' => 'encrypted', 'previous_webhook_expires_at' => 'datetime', 'last_test_at' => 'datetime', 'last_test_ok' => 'boolean'];
    }

    /** @return list<string> */
    public function uniqueIds(): array
    {
        return ['public_id'];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    /** The previous webhook secret (or PayPal webhook id) while its 24-hour rotation overlap lasts. */
    public function previousWebhookSecret(): ?string
    {
        return $this->previous_webhook_secret !== null && $this->previous_webhook_expires_at?->isFuture() ? $this->previous_webhook_secret : null;
    }

    /** @return HasMany<GatewayCurrency, $this> */
    public function currencies(): HasMany
    {
        return $this->hasMany(GatewayCurrency::class);
    }
}
