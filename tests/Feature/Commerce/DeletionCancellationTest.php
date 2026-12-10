<?php

namespace Tests\Feature\Commerce;

use App\Commerce\Catalogue\Product;
use App\Commerce\Catalogue\ProductLine;
use App\Commerce\Gateways\FakeGateway;
use App\Commerce\Gateways\GatewayAccount;
use App\Commerce\Orders\DeletionHold;
use App\Commerce\Orders\DeletionReadiness;
use App\Commerce\Orders\FinancialDeletion;
use App\Commerce\Orders\Order;
use App\Commerce\Reconciliation\ReconciliationItem;
use App\Commerce\Subscriptions\DeletionCancellations;
use App\Commerce\Subscriptions\Subscription;
use App\Commerce\Subscriptions\SubscriptionLifecycle;
use App\Commerce\Support\OutboxItem;
use App\Enums\AccountStatus;
use App\Enums\ServerType;
use App\MediaServers\MediaServerException;
use App\Models\MediaServer;
use App\Models\User;
use App\Services\AccessManager;
use App\Services\MemberAdmin;
use App\Services\SiteSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Tests\TestCase;

/** R8 (§4.17), gateway side: cancel every open subscription of a member being deleted and verify it with a fresh fetch. */
class DeletionCancellationTest extends TestCase
{
    use RefreshDatabase;

    private User $member;

    private GatewayAccount $account;

    protected function setUp(): void
    {
        parent::setUp();
        config(['clubarr.commerce_fake_gateway' => true]);
        app(SiteSettings::class)->set(['admin_2fa_required' => '0', 'commerce_enabled' => '1', 'commerce_currency' => 'DKK']);
        $this->member = User::factory()->create(['email_verified_at' => now()]);
        $this->account = GatewayAccount::query()->create(['gateway' => 'fake', 'environment' => 'sandbox', 'label' => 'Test', 'enabled' => true, 'credentials' => [], 'webhook_secret' => 'x']);
    }

    private function subscription(bool $activate = true): Subscription
    {
        $line = ProductLine::query()->create(['name' => 'L'.uniqid()]);
        $product = new Product(['name' => 'Monthly', 'visible' => 'members', 'product_line_id' => $line->id, 'rank' => 1]);
        $product->kind = 'subscription';
        $product->save();
        $price = $product->prices()->create(['currency' => 'DKK', 'amount_minor' => 4_900, 'tax_mode' => 'inclusive', 'interval' => 'month', 'interval_count' => 1]);
        $order = Order::query()->create(['user_id' => $this->member->id, 'status' => 'paid', 'paid_at' => now(), 'payment_source' => 'gateway', 'currency' => 'DKK',
            'subtotal_minor' => 4_900, 'discount_minor' => 0, 'total_minor' => 4_900, 'gateway_account_id' => $this->account->id, 'idempotency_key' => hash('sha256', uniqid('', true)),
            'snapshot' => $price->load('product')->snapshot(), 'billing_snapshot' => ['name' => 'A', 'country' => 'DK'], 'tax_snapshot' => []]);
        [$sub] = app(SubscriptionLifecycle::class)->start($order, 'https://x/r', 'https://x/c');
        if ($activate) {
            FakeGateway::activateSubscription((string) $sub->provider_subscription_ref);
            app(SubscriptionLifecycle::class)->apply($sub->fresh());
        }

        return $sub->fresh();
    }

    public function test_every_open_subscription_is_cancelled_now_and_verified_before_deletion_may_proceed(): void
    {
        $a = $this->subscription();
        $b = $this->subscription();
        $cancellations = app(DeletionCancellations::class);
        $this->assertTrue($cancellations->settled(User::factory()->create()), 'nothing to cancel');
        $this->assertSame(2, $cancellations->request($this->member));
        $this->assertSame(2, $cancellations->request($this->member) + 2, 'queued once per subscription');
        $this->assertFalse($cancellations->settled($this->member), 'held until verified');

        $this->artisan('clubarr:commerce-outbox');
        $this->assertSame(['canceled', 'canceled'], [$a->fresh()->status, $b->fresh()->status]);
        $this->assertTrue($cancellations->settled($this->member));
    }

    public function test_an_unverifiable_cancellation_is_retried_and_then_becomes_a_deletion_review_case(): void
    {
        $sub = $this->subscription();
        Cache::forget('commerce:fake:sub:'.$sub->provider_subscription_ref); // the provider no longer answers for it
        app(DeletionCancellations::class)->request($this->member);

        for ($i = 0; $i < 12; $i++) {
            $this->artisan('clubarr:commerce-outbox');
            $this->travel(2)->hours();
        }
        $this->assertSame('failed', OutboxItem::query()->where('kind', DeletionCancellations::KIND)->sole()->status);
        $this->assertFalse(app(DeletionCancellations::class)->settled($this->member));

        $this->artisan('clubarr:commerce-reconcile');
        $this->artisan('clubarr:commerce-reconcile');
        $item = ReconciliationItem::query()->where('kind', 'deletion_cancel')->sole();
        $this->assertSame(['open', $sub->public_id, $sub->provider_subscription_ref], [$item->review_status, $item->details['subscription'], $item->details['provider_subscription']]);
    }

    public function test_open_subscription_blocks_deletion_even_when_its_order_is_terminal(): void
    {
        $subscription = $this->subscription();
        Order::query()->whereKey($subscription->order_id)->update(['status' => 'fulfilled']);

        $this->assertNotNull(FinancialDeletion::reason($this->member));
        try {
            $this->member->delete();
            $this->fail('A member with an open subscription was deleted.');
        } catch (ValidationException) {
            $this->assertDatabaseHas('users', ['id' => $this->member->id]);
            $this->assertSame('active', $subscription->fresh()->status);
            $this->assertSame($this->member->id, $subscription->fresh()->user_id);
        }
    }

    public function test_terminal_subscription_does_not_add_a_deletion_blocker(): void
    {
        $subscription = $this->subscription();
        Order::query()->whereKey($subscription->order_id)->update(['status' => 'fulfilled']);
        Subscription::query()->whereKey($subscription->id)->update(['status' => 'expired']);

        $this->assertNull(FinancialDeletion::reason($this->member));
    }

    public function test_deletion_hold_disables_member_and_queues_cancellation_once(): void
    {
        $subscription = $this->subscription();
        $hold = app(DeletionHold::class);

        $this->assertTrue($hold->request($this->member));
        $this->assertNotNull($this->member->fresh()->disabled_at);
        $this->assertTrue($hold->pending($this->member));
        $this->assertFalse($hold->request($this->member));
        $this->assertDatabaseCount('commerce_deletion_holds', 1);
        $this->assertSame(1, OutboxItem::query()->where('kind', DeletionCancellations::KIND)->count());
        $this->assertDatabaseHas('users', ['id' => $this->member->id]);

        $this->artisan('clubarr:commerce-outbox');

        $this->assertSame('canceled', $subscription->fresh()->status);
        $this->assertTrue($hold->pending($this->member));
        $this->assertDatabaseHas('users', ['id' => $this->member->id]);
    }

    public function test_deletion_hold_preserves_existing_disable_timestamp(): void
    {
        $this->subscription();
        $this->member->forceFill(['disabled_at' => now()->subDay()])->save();
        $disabledAt = $this->member->fresh()->disabled_at;

        app(DeletionHold::class)->request($this->member);

        $this->assertTrue($disabledAt->equalTo($this->member->fresh()->disabled_at));
    }

    public function test_deletion_hold_rejects_an_account_without_open_subscriptions(): void
    {
        $this->expectException(InvalidArgumentException::class);
        try {
            app(DeletionHold::class)->request($this->member);
        } finally {
            $this->assertNull($this->member->fresh()->disabled_at);
            $this->assertDatabaseCount('commerce_deletion_holds', 0);
        }
    }

    public function test_deletion_hold_rejects_admin_even_with_an_open_subscription(): void
    {
        $this->subscription();
        $this->member->forceFill(['is_admin' => true])->save();

        $this->expectException(InvalidArgumentException::class);
        try {
            app(DeletionHold::class)->request($this->member);
        } finally {
            $this->assertNull($this->member->fresh()->disabled_at);
            $this->assertDatabaseCount('commerce_deletion_holds', 0);
            $this->assertSame(0, OutboxItem::query()->where('kind', DeletionCancellations::KIND)->count());
        }
    }

    public function test_deletion_hold_revokes_database_sessions_and_remember_token(): void
    {
        $this->subscription();
        config(['session.driver' => 'database']);
        $this->member->forceFill(['remember_token' => 'old-token'])->save();
        DB::table('sessions')->insert([
            'id' => 'deletion-hold-session', 'user_id' => $this->member->id,
            'payload' => '', 'last_activity' => now()->timestamp,
        ]);

        app(DeletionHold::class)->request($this->member);

        $this->assertDatabaseMissing('sessions', ['id' => 'deletion-hold-session']);
        $this->assertNotSame('old-token', $this->member->fresh()->getRememberToken());
    }

    public function test_admin_cannot_enable_a_member_with_a_pending_deletion(): void
    {
        $this->subscription();
        app(DeletionHold::class)->request($this->member);

        $this->assertNotEmpty(app(MemberAdmin::class)->enable($this->member));
        $this->assertNotNull($this->member->fresh()->disabled_at);
    }

    public function test_pending_deletion_blocks_media_enable_even_with_a_stale_member(): void
    {
        $this->subscription();
        $server = MediaServer::query()->create(['type' => ServerType::Jellyfin, 'name' => 'Home', 'url' => 'http://jf.local', 'api_key' => 'test']);
        $account = $this->member->serverAccounts()->create(['media_server_id' => $server->id, 'remote_id' => 'member', 'remote_username' => 'member', 'status' => AccountStatus::Disabled]);
        app(DeletionHold::class)->request($this->member);
        Http::fake();

        $this->assertNotEmpty(app(AccessManager::class)->enableAll($this->member));
        $this->assertSame(AccountStatus::Disabled, $account->fresh()->status);
        Http::assertNothingSent();

        $this->expectException(MediaServerException::class);
        try {
            app(AccessManager::class)->enableOne($account);
        } finally {
            $this->assertSame(AccountStatus::Disabled, $account->fresh()->status);
            Http::assertNothingSent();
        }
    }

    public function test_pending_deletion_blocks_waitlist_restore(): void
    {
        $this->subscription();
        $server = MediaServer::query()->create(['type' => ServerType::Jellyfin, 'name' => 'Home', 'url' => 'http://jf.local', 'api_key' => 'test', 'is_enabled' => true]);
        $this->member->forceFill(['disabled_at' => now(), 'inactive_paused_at' => now()])->save();
        $account = $this->member->serverAccounts()->create(['media_server_id' => $server->id, 'remote_id' => 'member', 'remote_username' => 'member', 'status' => AccountStatus::Disabled, 'inactive_paused_at' => now()]);
        app(DeletionHold::class)->request($this->member);
        Http::fake();

        $this->expectException(MediaServerException::class);
        try {
            app(AccessManager::class)->restoreFromWaitingList($account);
        } finally {
            $this->assertNotNull($this->member->fresh()->disabled_at);
            $this->assertSame(AccountStatus::Disabled, $account->fresh()->status);
            Http::assertNothingSent();
        }
    }

    public function test_deletion_readiness_requires_a_hold_and_successful_cancellation_outbox(): void
    {
        $subscription = $this->subscription();
        $readiness = app(DeletionReadiness::class);

        $this->assertFalse($readiness->cancellationsVerified($this->member));
        app(DeletionHold::class)->request($this->member);
        $this->assertFalse($readiness->cancellationsVerified($this->member));

        // A terminal local state alone is not proof that the provider cancellation completed.
        Subscription::query()->whereKey($subscription->id)->update(['status' => 'canceled']);
        $this->assertFalse($readiness->cancellationsVerified($this->member));

        // The real handler re-fetches the provider and completes the outbox.
        Subscription::query()->whereKey($subscription->id)->update(['status' => 'active']);
        $this->artisan('clubarr:commerce-outbox');

        $this->assertTrue($readiness->cancellationsVerified($this->member));
        $this->assertDatabaseHas('users', ['id' => $this->member->id]);
    }

    public function test_deletion_readiness_rejects_failed_cancellation_even_with_terminal_local_status(): void
    {
        $subscription = $this->subscription();
        app(DeletionHold::class)->request($this->member);
        Subscription::query()->whereKey($subscription->id)->update(['status' => 'canceled']);
        OutboxItem::query()->where('kind', DeletionCancellations::KIND)->update(['status' => 'failed']);

        $this->assertFalse(app(DeletionReadiness::class)->cancellationsVerified($this->member));
        $this->assertDatabaseHas('users', ['id' => $this->member->id]);
    }

    public function test_verified_cancellation_does_not_override_order_retention(): void
    {
        $subscription = $this->subscription();
        Order::query()->whereKey($subscription->order_id)->update(['status' => 'fulfilled', 'legal_hold' => true]);
        app(DeletionHold::class)->request($this->member);
        $this->artisan('clubarr:commerce-outbox');

        $readiness = app(DeletionReadiness::class);
        $this->assertTrue($readiness->cancellationsVerified($this->member));
        $this->assertFalse($readiness->financiallyCleared($this->member));
    }

    public function test_finished_subscriptions_need_nothing(): void
    {
        $sub = $this->subscription();
        Subscription::query()->whereKey($sub->id)->update(['status' => 'expired']);
        $this->assertSame(0, app(DeletionCancellations::class)->request($this->member));
        $this->assertTrue(app(DeletionCancellations::class)->settled($this->member));
    }
}
