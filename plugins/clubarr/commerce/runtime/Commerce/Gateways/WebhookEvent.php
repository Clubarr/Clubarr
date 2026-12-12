<?php

namespace App\Commerce\Gateways;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A verified gateway webhook (§4.2, §6.2). Unique per account and provider event id; the payload is encrypted.
 *
 * @property int $id
 * @property int $gateway_account_id
 * @property string $provider_event_id
 * @property string $type
 * @property array<string, mixed> $payload
 * @property string $status received|processed|ignored|failed
 * @property int $attempts
 * @property ?string $error
 * @property Carbon $received_at
 * @property ?Carbon $processed_at
 * @property-read GatewayAccount $account
 */
final class WebhookEvent extends Model
{
    public $timestamps = false;

    protected $table = 'commerce_webhook_events';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['payload' => 'encrypted:array', 'signature_ok' => 'boolean', 'attempts' => 'integer', 'received_at' => 'datetime', 'processed_at' => 'datetime'];
    }

    /** @return BelongsTo<GatewayAccount, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(GatewayAccount::class, 'gateway_account_id');
    }
}
