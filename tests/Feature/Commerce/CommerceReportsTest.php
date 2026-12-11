<?php

namespace Tests\Feature\Commerce;

use App\Commerce\Catalogue\Price;
use App\Commerce\Catalogue\Product;
use App\Commerce\Gateways\GatewayAccount;
use App\Commerce\Orders\Order;
use App\Commerce\Promotions\Promotion;
use App\Commerce\Promotions\PromotionRedemption;
use App\Commerce\Reports\CommerceReports;
use App\Commerce\Subscriptions\Subscription;
use App\Commerce\Subscriptions\SubscriptionEvents;
use App\Commerce\Support\Outbox;
use App\Models\AuditLog;
use App\Models\StaffRole;
use App\Models\User;
use App\Services\SiteSettings;
use App\Support\Permission;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** F9-R: per-currency figures that do not need the payment ledger; never summed across currencies. */
class CommerceReportsTest extends TestCase
{
    use RefreshDatabase;

    private GatewayAccount $account;

    protected function setUp(): void
    {
        parent::setUp();
        app(SiteSettings::class)->set(['admin_2fa_required' => '0', 'commerce_enabled' => '1', 'commerce_currency' => 'DKK']);
        User::factory()->create(['is_admin' => true]);
        $this->account = GatewayAccount::query()->create(['gateway' => 'fake', 'environment' => 'sandbox', 'label' => 'T', 'enabled' => true, 'credentials' => [], 'webhook_secret' => 'x']);
    }

    private function order(int $total, string $currency = 'DKK', string $source = 'gateway', string $status = 'paid', ?string $paidAt = null, int $discount = 0): Order
    {
        $product = new Product(['name' => 'P', 'visible' => 'members']);
        $product->kind = 'access';
        $product->save();
        $price = $product->prices()->create(['currency' => $currency, 'amount_minor' => $total, 'tax_mode' => 'inclusive']);

        return Order::query()->create(['user_id' => User::factory()->create()->id, 'status' => $status, 'paid_at' => $paidAt ?? now()->subDays(2), 'payment_source' => $source,
            'currency' => $currency, 'subtotal_minor' => $total + $discount, 'discount_minor' => $discount, 'total_minor' => $total, 'gateway_account_id' => $source === 'gateway' ? $this->account->id : null,
            'idempotency_key' => hash('sha256', uniqid('', true)), 'snapshot' => $price->load('product')->snapshot(), 'billing_snapshot' => ['name' => 'X', 'country' => 'DK'], 'tax_snapshot' => []]);
    }

    private function subscription(string $interval, int $count, int $amount, string $status, array $extra = []): Subscription
    {
        $order = $this->order($amount);
        $price = Price::query()->latest('id')->firstOrFail();
        DB::table('commerce_prices')->where('id', $price->id)->update(['interval' => $interval, 'interval_count' => $count]); // test data only; prices are immutable

        return Subscription::query()->create($extra + ['user_id' => $order->user_id, 'order_id' => $order->id, 'price_id' => $price->id,
            'gateway_account_id' => $this->account->id, 'provider_subscription_ref' => 'fake_sub_'.uniqid(), 'status' => $status]);
    }

    public function test_figures_are_per_currency_and_split_provider_from_manual_money(): void
    {
        $this->order(10_000);
        $this->order(5_000, source: 'manual');
        $this->order(2_000, 'EUR');
        $this->order(9_999, status: 'pending');
        $this->order(7_000, paidAt: now()->subDays(60)->toDateTimeString()); // outside the period
        app(Outbox::class)->add(SubscriptionEvents::PERIOD_PAID, 'k1', ['subscription' => 'x', 'payment_ref' => 'in_1', 'amount_minor' => 4_900, 'currency' => 'DKK',
            'period_start' => now()->subDay()->toIso8601String(), 'period_end' => now()->addMonth()->toIso8601String(), 'trial' => false, 'price' => 'p']);
        app(Outbox::class)->add(SubscriptionEvents::PERIOD_PAID, 'k2', ['subscription' => 'y', 'payment_ref' => 'in_2', 'amount_minor' => 0, 'currency' => 'DKK',
            'period_start' => now()->subDay()->toIso8601String(), 'period_end' => now()->addWeek()->toIso8601String(), 'trial' => true, 'price' => 'p']);

        $r = app(CommerceReports::class)->summary(now()->subDays(30), now());
        $this->assertSame(['DKK', 'EUR'], array_keys($r['currencies']));
        $dkk = $r['currencies']['DKK'];
        $this->assertSame([10_000, 5_000, 4_900, 19_900, 3], [$dkk['provider_orders'], $dkk['manual_orders'], $dkk['subscription_periods'], $dkk['gross'], $dkk['payments']]);
        $this->assertSame(2_000, $r['currencies']['EUR']['gross']);
        $this->assertNull($dkk['refunds'], 'ledger figures are not invented');
    }

    public function test_subscription_figures_mrr_churn_and_reasons(): void
    {
        $this->subscription('month', 1, 4_900, 'active', ['created_at' => now()->subDays(3)]);
        $this->subscription('year', 1, 48_000, 'active', ['created_at' => now()->subDays(100)]);
        $this->subscription('month', 3, 12_000, 'past_due', ['created_at' => now()->subDays(100)]);
        $this->subscription('month', 1, 4_900, 'canceled', ['canceled_at' => now()->subDays(5), 'cancel_reason' => 'too_expensive', 'created_at' => now()->subDays(100)]);
        $this->subscription('month', 1, 4_900, 'canceled', ['canceled_at' => now()->subDays(6), 'cancel_reason' => 'too_expensive', 'created_at' => now()->subDays(100)]);
        $this->subscription('month', 1, 4_900, 'pending', ['created_at' => now()->subDay()]);

        $dkk = app(CommerceReports::class)->summary(now()->subDays(30), now())['currencies']['DKK'];
        $this->assertSame(4_900 + 4_000 + 4_000, $dkk['mrr'], 'monthly 49 + yearly 480/12 + quarterly 120/3');
        $this->assertSame([3, 1, 2], [$dkk['active_subscriptions'], $dkk['new_subscriptions'], $dkk['churned_subscriptions']]);
        $this->assertSame(['Too expensive' => 2], $dkk['churn_reasons']);
    }

    public function test_promotion_performance_counts_only_redeemed_uses(): void
    {
        $promotion = Promotion::query()->create(['name' => 'Ten', 'kind' => 'percent', 'value' => 10]);
        $code = $promotion->codes()->create(['code' => 'TEN']);
        foreach (['redeemed', 'redeemed', 'reserved', 'released'] as $status) {
            $order = $this->order(9_000, discount: 1_000);
            PromotionRedemption::query()->create(['promotion_id' => $promotion->id, 'code_id' => $code->id, 'user_id' => $order->user_id, 'order_id' => $order->id,
                'snapshot' => ['discount_minor' => 1_000], 'status' => $status]);
        }
        $this->assertSame([['name' => 'Ten', 'uses' => 2, 'discount' => 2_000, 'revenue' => 18_000]], app(CommerceReports::class)->summary(now()->subDays(30), now())['currencies']['DKK']['promotions']);
    }

    public function test_recorded_sandbox_ledger_is_separate_from_existing_order_totals(): void
    {
        $order = $this->order(10000);
        DB::table('commerce_payments')->insert([
            'order_id' => $order->id, 'gateway_account_id' => $this->account->id,
            'provider_payment_ref' => 'fake_report_capture', 'status' => 'succeeded',
            'amount_minor' => 10000, 'currency' => 'DKK', 'raw_status' => 'succeeded',
            'last_fetched_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $admin = User::query()->where('is_admin', true)->firstOrFail();
        $this->actingAs($admin)->get('/admin/commerce/reports')->assertOk()
            ->assertInertia(fn ($p) => $p->where('report.currencies.DKK.gross', 10000)
                ->where('report.currencies.DKK.refunds', null)
                ->where('ledger.scope', 'recorded_sandbox_captures')->where('ledger.complete', false)
                ->where('ledger.gateways.DKK.fake.captured', 10000)->where('ledger.currencies.DKK.captured', 10000)->where('ledger.currencies.DKK.net', null));
        $csv = $this->get('/admin/commerce/reports/export?currency=DKK')->assertOk()->streamedContent();
        $this->assertStringContainsString('sandbox_recorded_captured,100.00,DKK', $csv);
        $this->assertStringContainsString('sandbox_ledger_complete,false,', $csv);
        $this->assertStringContainsString('sandbox_fake_recorded_captured,100.00,DKK', $csv);
    }

    public function test_page_needs_commerce_reports_and_csv_needs_commerce_export(): void
    {
        $this->order(10_000);
        StaffRole::query()->forceCreate(['key' => 'reports', 'name' => 'R', 'permissions' => [Permission::COMMERCE_REPORTS]]);
        $staff = User::factory()->create(['is_admin' => true, 'admin_role' => 'reports']);
        $this->actingAs($staff)->get('/admin/commerce/reports?from=2026-01-01&to=2030-01-01')->assertOk()
            ->assertInertia(fn ($p) => $p->component('CommerceReports')->where('report.currencies.DKK.gross', 10_000)->where('canExport', false));
        $this->get('/admin/commerce/reports/export?currency=DKK')->assertForbidden();

        $admin = User::query()->where('is_admin', true)->whereNull('admin_role')->firstOrFail();
        $csv = $this->actingAs($admin)->get('/admin/commerce/reports/export?currency=DKK&from=2026-01-01&to=2030-01-01')->assertOk()->streamedContent();
        $this->assertStringContainsString("metric,value,currency\n", $csv);
        $this->assertStringContainsString('gross,100.00,DKK', $csv);
        $this->assertTrue(AuditLog::query()->where('action', 'commerce.report.exported')->exists());
        $this->get('/admin/commerce/reports/export?currency=XX')->assertSessionHasErrors('currency');
    }
}
