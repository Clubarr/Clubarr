<?php

namespace Tests\Feature\Commerce;

use App\Commerce\Gateways\GatewayAccount;
use App\Commerce\Reconciliation\ReconciliationItem;
use App\Commerce\Reconciliation\ReconciliationRun;
use App\Models\User;
use App\Services\SiteSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AdminDisputeReviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_inspect_unmatched_dispute_without_member_attachment_or_credentials(): void
    {
        app(SiteSettings::class)->set(['admin_2fa_required' => '0', 'commerce_enabled' => '1']);
        $admin = User::factory()->create(['is_admin' => true]);
        $account = GatewayAccount::query()->create(['gateway' => 'stripe', 'environment' => 'sandbox',
            'label' => 'Stripe test', 'credentials' => ['secret_key' => 'secret-for-test']]);
        DB::table('commerce_disputes')->insert([
            'gateway_account_id' => $account->id, 'provider_dispute_ref' => 'dp_test',
            'payment_id' => null, 'match_state' => 'unmatched', 'status' => 'needs_response',
            'amount_minor' => 4900, 'currency' => 'DKK', 'fingerprint' => str_repeat('a', 64),
            'revision' => 1, 'last_fetched_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->actingAs($admin)->get('/admin/commerce/reconciliation')->assertOk()
            ->assertInertia(fn ($p) => $p->component('CommerceReconciliation')->where('disputes.0.reference', 'dp_test')
                ->where('disputes.0.amount', '49.00')->where('disputes.0.currency', 'DKK')
                ->where('disputes.0.matchState', 'unmatched')->where('disputes.0.status', 'needs_response')
                ->missing('disputes.0.credentials')->missing('disputes.0.paymentId'));
        $this->actingAs(User::factory()->create())->get('/admin/commerce/reconciliation')->assertForbidden();
    }

    public function test_dispute_review_cannot_be_closed_as_a_generic_payment_case(): void
    {
        app(SiteSettings::class)->set(['admin_2fa_required' => '0', 'commerce_enabled' => '1']);
        $admin = User::factory()->create(['is_admin' => true]);
        $account = GatewayAccount::query()->create(['gateway' => 'stripe', 'environment' => 'sandbox', 'label' => 'Test']);
        $run = ReconciliationRun::query()->create(['gateway_account_id' => $account->id, 'kind' => 'reference',
            'scope' => 'disputes', 'status' => 'completed', 'started_at' => now()]);
        $case = ReconciliationItem::query()->create(['run_id' => $run->id, 'provider_ref' => 'dp_test',
            'kind' => 'dispute_check', 'finding' => 'unmatched_external', 'review_status' => 'open']);
        $this->actingAs($admin)->withSession(['clubarr.reauthenticated_at' => now()->getTimestamp()])
            ->post("/admin/commerce/reconciliation/{$case->id}/resolve", ['status' => 'resolved', 'note' => 'ignore'])
            ->assertForbidden();
        $this->assertSame('open', $case->fresh()->review_status);
    }
}
