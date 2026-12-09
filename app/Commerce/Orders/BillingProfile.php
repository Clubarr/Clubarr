<?php

namespace App\Commerce\Orders;

use App\Commerce\Tax\TaxRates;
use Illuminate\Database\Eloquent\Model;

/**
 * An editable buyer profile. Checkout takes a copy, never a reference to live billing details.
 * Access to snapshot() is limited to the authorised order creation service.
 *
 * @property int $id
 * @property int $user_id
 * @property string $name
 * @property ?string $company
 * @property ?array<string, mixed> $address
 * @property string $country
 * @property ?string $vat_id
 */
final class BillingProfile extends Model
{
    protected $table = 'commerce_billing_profiles';

    protected $guarded = ['id'];

    protected $hidden = ['name', 'company', 'address', 'country', 'vat_id'];

    protected function casts(): array
    {
        return [
            'name' => 'encrypted',
            'company' => 'encrypted',
            'address' => 'encrypted:array',
            'vat_id' => 'encrypted',
        ];
    }

    protected static function booted(): void
    {
        self::saving(function (self $profile): void {
            $profile->country = TaxRates::country($profile->country);
        });
    }

    /** @return array{name: string, company: ?string, address: ?array<string, mixed>, country: string, vat_id: ?string} */
    public function snapshot(): array
    {
        return ['name' => $this->name, 'company' => $this->company, 'address' => $this->address,
            'country' => $this->country, 'vat_id' => $this->vat_id];
    }
}
