<?php

namespace App\Commerce\Invoices;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * The seller identity printed on documents, versioned by active_from (revision 4 §4.9). A profile that a
 * document already used is never edited; a change is a new version.
 *
 * @property int $id
 * @property string $legal_name
 * @property string $address
 * @property string $country
 * @property ?string $tax_id
 * @property ?string $email
 * @property string $receipt_prefix
 * @property Carbon $active_from
 */
final class SellerProfile extends Model
{
    protected $table = 'commerce_seller_profiles';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['active_from' => 'datetime'];
    }

    protected static function booted(): void
    {
        self::updating(function (self $profile): void {
            if (Invoice::query()->where('seller_profile_id', $profile->id)->exists()) {
                throw new LogicException('A seller profile used by a document cannot change; add a new version.');
            }
        });
        self::deleting(fn () => throw new LogicException('Seller profiles are kept.'));
    }

    public static function current(?Carbon $at = null): ?self
    {
        return self::query()->where('active_from', '<=', $at ?? now())->orderByDesc('active_from')->orderByDesc('id')->first();
    }

    /** @return array<string, ?string> */
    public function printable(): array
    {
        return ['legal_name' => $this->legal_name, 'address' => $this->address, 'country' => $this->country, 'tax_id' => $this->tax_id, 'email' => $this->email];
    }
}
