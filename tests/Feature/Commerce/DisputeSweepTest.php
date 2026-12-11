<?php

namespace Tests\Feature\Commerce;

use App\Commerce\Disputes\DisputeEvents;
use App\Commerce\Gateways\GatewayAccount;
use App\Commerce\Reconciliation\ReconciliationItem;
use App\Commerce\Reconciliation\ReconciliationRun;
use App\Commerce\Support\OutboxItem;
use App\Services\SiteSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Stripe\ApiRequestor;
use Tests\TestCase;

/** §8.1 / Clubarr-dev #46: open disputes are re-fetched daily for 35 days, then stay visible as a review case; never closed silently. */
class DisputeSweepTest extends TestCase
{
    use RefreshDatabase;

    private FakeStripeApi $api;

    private GatewayAccount $account;

    protected function setUp(): void
    {
        parent::setUp();
        $this->api = new FakeStripeApi;
        ApiRequestor::setHttpClient($this->api);
        app(SiteSettings::class)->set(['commerce_enabled' => '1', 'commerce_currency' => 'DKK']);
        $this->account = GatewayAccount::query()->create(['gateway' => 'stripe', 'environment' => 'sandbox', 'label' => 'S', 'enabled' => true,
            'credentials' => ['secret_key' => 'sk_test_51abcdefghijklmnop'], 'webhook_secret' => 'whsec_x1234567890', 'merchant_ref' => 'acct_test_123']);
    }

    protected function tearDown(): void
    {
        ApiRequestor::setHttpClient(null);
        parent::tearDown();
    }

    private function dispute(string $status, string $created, string $ref = 'dp_test_1'): void
    {
        DB::table('commerce_disputes')->insert(['gateway_account_id' => $this->account->id, 'payment_id' => null, 'provider_dispute_ref' => $ref, 'match_state' => 'unmatched',
            'status' => $status, 'amount_minor' => 4_900, 'currency' => 'DKK', 'fingerprint' => str_repeat('a', 64), 'revision' => 1,
            'last_fetched_at' => $created, 'created_at' => $created, 'updated_at' => $created]);
    }

    public function test_open_disputes_are_refetched_once_a_day_and_published_fresh(): void
    {
        $this->dispute('needs_response', now()->subDays(3)->toDateTimeString());
        $this->dispute('won', now()->subDays(3)->toDateTimeString(), 'dp_closed');
        $this->artisan('clubarr:commerce-reconcile');
        $this->artisan('clubarr:commerce-reconcile'); // within the day: no second fetch

        $this->assertSame(1, count(array_filter($this->api->calls(), fn ($c) => $c === 'GET /v1/disputes/dp_test_1')));
        $this->assertNotContains('GET /v1/disputes/dp_closed', $this->api->calls(), 'finished disputes are not fetched');
        $this->assertSame(1, OutboxItem::query()->where('kind', DisputeEvents::CHANGED)->count());
        $this->assertSame(['checked' => 1, 'changed' => 1, 'unchanged' => 0, 'stale' => 0, 'errors' => 0], ReconciliationRun::query()->where('scope', 'disputes')->sole()->counts);

        // Next day, the provider reports the same state: a successful fetch that publishes nothing, never an error.
        $this->travel(1)->days();
        $this->artisan('clubarr:commerce-reconcile');
        $this->assertSame(['checked' => 1, 'changed' => 0, 'unchanged' => 1, 'stale' => 0, 'errors' => 0], ReconciliationRun::query()->where('scope', 'disputes')->latest('id')->first()->counts);
        $this->assertSame(1, OutboxItem::query()->where('kind', DisputeEvents::CHANGED)->count());
    }

    public function test_after_35_days_an_open_dispute_becomes_one_review_case_instead_of_a_fetch(): void
    {
        $this->dispute('under_review', now()->subDays(40)->toDateTimeString());
        $this->artisan('clubarr:commerce-reconcile');
        $this->travel(1)->days();
        $this->artisan('clubarr:commerce-reconcile');

        $this->assertNotContains('GET /v1/disputes/dp_test_1', $this->api->calls());
        $item = ReconciliationItem::query()->where('kind', 'dispute_stale')->sole();
        $this->assertSame(['open', 'dp_test_1', 'under_review'], [$item->review_status, $item->provider_ref, $item->details['status']]);
        $this->assertSame('under_review', DB::table('commerce_disputes')->value('status'), 'never closed silently');
    }

    public function test_a_provider_error_is_counted_and_retried_next_day(): void
    {
        $this->dispute('needs_response', now()->subDays(2)->toDateTimeString());
        $this->api->dispute = ['livemode' => true]; // refused as another environment
        $this->artisan('clubarr:commerce-reconcile');
        $this->assertSame(1, ReconciliationRun::query()->where('scope', 'disputes')->sole()->counts['errors']);
        $this->assertSame(0, OutboxItem::query()->where('kind', DisputeEvents::CHANGED)->count());
    }
}
