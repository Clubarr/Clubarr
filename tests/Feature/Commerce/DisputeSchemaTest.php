<?php

namespace Tests\Feature\Commerce;

use App\Commerce\Gateways\GatewayAccount;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DisputeSchemaTest extends TestCase
{
    use RefreshDatabase;

    private function account(string $label, string $gateway = 'stripe'): GatewayAccount
    {
        return GatewayAccount::query()->create(['gateway' => $gateway, 'environment' => 'sandbox', 'label' => $label, 'enabled' => false]);
    }

    private function row(GatewayAccount $account): array
    {
        return [
            'gateway_account_id' => $account->id, 'provider_dispute_ref' => 'dp_test',
            'payment_id' => null, 'match_state' => 'unmatched', 'status' => 'needs_response',
            'amount_minor' => 1000, 'currency' => 'DKK', 'fingerprint' => str_repeat('a', 64),
            'revision' => 1, 'last_fetched_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ];
    }

    public function test_unmatched_disputes_are_retained_without_a_payment_or_member_and_scoped_to_account(): void
    {
        $first = $this->account('First');
        $second = $this->account('Second', 'paypal');
        DB::table('commerce_disputes')->insert($this->row($first));
        DB::table('commerce_disputes')->insert($this->row($second));
        $this->assertDatabaseCount('commerce_disputes', 2);
        $this->assertDatabaseHas('commerce_disputes', ['gateway_account_id' => $first->id, 'payment_id' => null, 'match_state' => 'unmatched']);
        $this->assertDatabaseCount('commerce_payments', 0);
        $this->assertDatabaseCount('member_entitlements', 0);
    }

    public function test_the_same_dispute_cannot_be_inserted_twice_on_one_account(): void
    {
        $row = $this->row($this->account('Test'));
        DB::table('commerce_disputes')->insert($row);
        $this->expectException(UniqueConstraintViolationException::class);
        DB::table('commerce_disputes')->insert($row);
    }
}
