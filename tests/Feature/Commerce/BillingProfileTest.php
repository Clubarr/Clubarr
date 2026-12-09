<?php

namespace Tests\Feature\Commerce;

use App\Commerce\Orders\BillingProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class BillingProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_billing_data_is_encrypted_and_hidden_from_default_serialization(): void
    {
        $member = User::factory()->create();
        $profile = BillingProfile::query()->create([
            'user_id' => $member->id, 'name' => 'Private Buyer', 'company' => 'Private Company',
            'address' => ['line1' => 'Secret address', 'postal_code' => '1234', 'city' => 'Test city'],
            'country' => 'DK', 'vat_id' => 'Secret VAT',
        ]);
        $raw = DB::table('commerce_billing_profiles')->where('id', $profile->id)->first();
        $this->assertNotSame('Private Buyer', $raw->name);
        $this->assertNotSame('Private Company', $raw->company);
        $this->assertStringNotContainsString('Secret address', $raw->address);
        $this->assertNotSame('Secret VAT', $raw->vat_id);
        $fresh = $profile->fresh();
        $this->assertSame('Private Buyer', $fresh->name);
        $this->assertSame('Secret address', $fresh->address['line1']);
        foreach (['name', 'company', 'address', 'country', 'vat_id'] as $key) {
            $this->assertArrayNotHasKey($key, $fresh->toArray());
        }
    }

    public function test_snapshot_is_a_copy_and_later_profile_edits_do_not_change_it(): void
    {
        $profile = BillingProfile::query()->create([
            'user_id' => User::factory()->create()->id, 'name' => 'First Name', 'country' => 'DK',
            'address' => ['line1' => 'Old address'],
        ]);
        $snapshot = $profile->snapshot();
        $profile->update(['name' => 'New Name', 'address' => ['line1' => 'New address']]);
        $this->assertSame('First Name', $snapshot['name']);
        $this->assertSame('Old address', $snapshot['address']['line1']);
        $this->assertSame('New Name', $profile->fresh()->snapshot()['name']);
    }

    public function test_deleting_a_user_removes_the_editable_profile(): void
    {
        $member = User::factory()->create();
        BillingProfile::query()->create(['user_id' => $member->id, 'name' => 'Buyer', 'country' => 'DK']);
        $member->delete();
        $this->assertDatabaseMissing('commerce_billing_profiles', ['user_id' => $member->id]);
    }
}
