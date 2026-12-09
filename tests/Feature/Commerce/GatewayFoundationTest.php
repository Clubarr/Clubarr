<?php

namespace Tests\Feature\Commerce;

use App\Commerce\Gateways\Data\CheckoutRequest;
use App\Commerce\Gateways\FakeGateway;
use App\Commerce\Gateways\GatewayAccount;
use App\Commerce\Gateways\GatewayCurrencies;
use App\Commerce\Gateways\GatewayRegistry;
use App\Commerce\Gateways\WebhookEvent;
use App\Commerce\Gateways\WebhookHandlers;
use App\Commerce\Support\DomainEvents;
use App\Commerce\Support\Money;
use App\Commerce\Support\Outbox;
use App\Commerce\Support\OutboxItem;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\SiteSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use InvalidArgumentException;
use RuntimeException;
use Tests\TestCase;

class GatewayFoundationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        config(['clubarr.commerce_fake_gateway' => true]);
        app(SiteSettings::class)->set(['admin_2fa_required' => '0', 'commerce_enabled' => '1', 'commerce_currency' => 'DKK']);
        $this->admin = User::factory()->create(['is_admin' => true]);
    }

    private function fakeAccount(): GatewayAccount
    {
        $this->actingAs($this->admin)->withSession(['clubarr.reauthenticated_at' => now()->getTimestamp()])
            ->post('/admin/commerce/gateways', ['gateway' => 'fake', 'label' => 'Test payments'])->assertSessionHasNoErrors();

        return GatewayAccount::query()->firstOrFail();
    }

    private function webhook(GatewayAccount $account, array $body, ?int $time = null, ?string $secret = null): TestResponse
    {
        $json = json_encode($body);
        $signature = FakeGateway::sign($secret ?? $account->webhook_secret, $json, $time ?? now()->getTimestamp());

        return $this->call('POST', "/api/commerce/webhooks/fake/{$account->public_id}", [], [], [], ['HTTP_FAKE_SIGNATURE' => $signature, 'CONTENT_TYPE' => 'application/json'], $json);
    }

    public function test_the_fake_gateway_exists_only_when_the_environment_enables_it(): void
    {
        $this->assertContains('fake', app(GatewayRegistry::class)->available());
        config(['clubarr.commerce_fake_gateway' => false]);
        $this->assertNotContains('fake', app(GatewayRegistry::class)->available());
        $this->actingAs($this->admin)->withSession(['clubarr.reauthenticated_at' => now()->getTimestamp()])
            ->post('/admin/commerce/gateways', ['gateway' => 'fake', 'label' => 'X'])->assertSessionHasErrors('gateway');
    }

    public function test_adding_an_account_needs_reauthentication_and_stores_secrets_encrypted(): void
    {
        $this->actingAs($this->admin)->post('/admin/commerce/gateways', ['gateway' => 'fake', 'label' => 'X'])->assertStatus(423);
        $account = $this->fakeAccount();

        $this->assertSame(['fake', 'sandbox', true], [$account->gateway, $account->environment, $account->enabled]);
        $this->assertSame(26, strlen($account->public_id));
        $raw = DB::table('commerce_gateway_accounts')->where('id', $account->id)->first();
        $this->assertStringNotContainsString($account->webhook_secret, (string) $raw->webhook_secret);
        $this->assertTrue(GatewayCurrencies::supports($account, Money::of(100, 'DKK'), oneTime: true));
        $this->assertFalse(GatewayCurrencies::supports($account, Money::of(1, 'DKK'), oneTime: true), 'below the minimum');
        $this->assertTrue(AuditLog::query()->where('action', 'commerce.gateway.added')->exists());

        $this->post('/admin/commerce/gateways', ['gateway' => 'fake', 'label' => 'Again'])->assertSessionHasErrors('gateway');
        $this->get('/admin/commerce/settings')->assertInertia(fn ($page) => $page->where('gateways.0.id', $account->public_id)
            ->where('gateways.0.webhookUrl', url("/api/commerce/webhooks/fake/{$account->public_id}"))->missing('gateways.0.webhook_secret'));
    }

    public function test_connection_test_is_recorded(): void
    {
        $account = $this->fakeAccount();
        $this->post("/admin/commerce/gateways/{$account->public_id}/test")->assertSessionHasNoErrors();
        $fresh = $account->fresh();
        $this->assertTrue($fresh->last_test_ok);
        $this->assertSame('fake-merchant', $fresh->merchant_ref);
        $this->assertNotNull($fresh->last_test_at);
    }

    public function test_a_verified_webhook_is_stored_once_and_processed(): void
    {
        $account = $this->fakeAccount();
        $handled = [];
        app(WebhookHandlers::class)->register('payment.succeeded', function (WebhookEvent $event) use (&$handled) {
            $handled[] = $event->provider_event_id;
        });

        $this->webhook($account, ['id' => 'evt_1', 'type' => 'payment.succeeded', 'data' => ['ref' => 'fake_x']])->assertOk();
        $this->webhook($account, ['id' => 'evt_1', 'type' => 'payment.succeeded', 'data' => ['ref' => 'fake_x']])->assertOk();
        $this->webhook($account, ['id' => 'evt_2', 'type' => 'something.else', 'data' => []])->assertOk();

        $this->assertSame(2, WebhookEvent::query()->count());
        $this->assertSame(['evt_1'], $handled);
        $this->assertSame('processed', WebhookEvent::query()->where('provider_event_id', 'evt_1')->value('status'));
        $this->assertSame('ignored', WebhookEvent::query()->where('provider_event_id', 'evt_2')->value('status'));
        $this->assertSame(['ref' => 'fake_x'], WebhookEvent::query()->where('provider_event_id', 'evt_1')->first()->payload['data']);
    }

    public function test_bad_or_stale_signatures_are_rejected_and_nothing_is_stored(): void
    {
        $account = $this->fakeAccount();
        $this->webhook($account, ['id' => 'evt_1', 'type' => 'x'], secret: 'wrong-secret')->assertStatus(400);
        $this->webhook($account, ['id' => 'evt_2', 'type' => 'x'], time: now()->subMinutes(10)->getTimestamp())->assertStatus(400);
        $this->call('POST', "/api/commerce/webhooks/fake/{$account->public_id}", [], [], [], ['CONTENT_TYPE' => 'application/json'], '{"id":"evt_3"}')->assertStatus(400);
        $this->assertSame(0, WebhookEvent::query()->count());
    }

    public function test_webhooks_are_refused_when_commerce_is_off_the_account_is_disabled_or_the_body_is_too_large(): void
    {
        $account = $this->fakeAccount();
        $this->webhook($account, ['id' => 'evt_big', 'type' => 'x', 'pad' => str_repeat('a', 1_100_000)])->assertStatus(413);

        $account->forceFill(['enabled' => false])->save();
        $this->webhook($account, ['id' => 'evt_1', 'type' => 'x'])->assertNotFound();
        $account->forceFill(['enabled' => true])->save();

        app(SiteSettings::class)->set(['commerce_enabled' => '0']);
        $this->webhook($account, ['id' => 'evt_1', 'type' => 'x'])->assertNotFound();
        $this->assertSame(0, WebhookEvent::query()->count());
    }

    public function test_fake_gateway_checkout_payment_and_refund(): void
    {
        $account = $this->fakeAccount();
        $gateway = app(GatewayRegistry::class)->get('fake');
        $request = new CheckoutRequest('01JORDERREFERENCE000000000', Money::of(12_500, 'DKK'), 'Access pass', 'https://club.test/return', 'https://club.test/cancel', 'idem-1');

        $start = $gateway->createCheckout($account, $request);
        $this->assertSame($start->providerRef, $gateway->createCheckout($account, $request)->providerRef, 'idempotent');
        $this->assertSame('pending', $gateway->fetchPayment($account, $start->providerRef)->status);

        FakeGateway::complete($start->providerRef, 'succeeded');
        $payment = $gateway->fetchPayment($account, $start->providerRef);
        $this->assertSame(['succeeded', '01JORDERREFERENCE000000000', 'fake-merchant', 'sandbox'], [$payment->status, $payment->orderReference, $payment->merchantRef, $payment->environment]);
        $this->assertTrue(Money::of(12_500, 'DKK')->equals($payment->amount));

        $refund = $gateway->refund($account, $start->providerRef, Money::of(2_500, 'DKK'), 'refund-1');
        $this->assertSame('succeeded', $refund->status);
        $this->assertSame('partially_refunded', $gateway->fetchPayment($account, $start->providerRef)->status);

        $this->expectException(RuntimeException::class);
        $gateway->fetchPayment($account, 'fake_unknown');
    }

    public function test_outbox_runs_each_key_once_with_backoff_on_failure(): void
    {
        $runs = 0;
        $fail = true;
        app(Outbox::class)->handle('notify', function (array $payload) use (&$runs, &$fail) {
            $runs++;
            if ($fail) {
                throw new RuntimeException('provider down');
            }
        });
        $this->assertTrue(app(Outbox::class)->add('notify', 'order:1:paid', ['order' => '1']));
        $this->assertFalse(app(Outbox::class)->add('notify', 'order:1:paid', ['order' => '1']));

        $this->artisan('clubarr:commerce-outbox')->assertSuccessful();
        $item = OutboxItem::query()->firstOrFail();
        $this->assertSame(['pending', 1, 'provider down'], [$item->status, $item->attempts, $item->last_error]);
        $this->assertTrue($item->next_attempt_at->isFuture());

        $this->artisan('clubarr:commerce-outbox');
        $this->assertSame(1, $runs, 'not due yet');

        $fail = false;
        $this->travel(5)->minutes();
        $this->artisan('clubarr:commerce-outbox');
        $this->assertSame(['done', 2], [$item->fresh()->status, $runs]);

        app(Outbox::class)->add('unknown-kind', 'k2', []);
        foreach (range(1, 12) as $i) {
            $this->travel(2)->hours();
            $this->artisan('clubarr:commerce-outbox');
        }
        $this->assertSame('failed', OutboxItem::query()->where('key', 'k2')->value('status'));
    }

    public function test_domain_events_are_audited_with_a_minimal_payload(): void
    {
        app(DomainEvents::class)->record('commerce.order_paid', null, ['order' => '01J', 'amount_minor' => 100, 'currency' => 'DKK', 'email' => 'x@example.com']);
        $entry = AuditLog::query()->where('action', 'commerce.order_paid')->firstOrFail();
        $this->assertSame(['order' => '01J', 'amount_minor' => 100, 'currency' => 'DKK'], $entry->meta);

        $this->expectException(InvalidArgumentException::class);
        app(DomainEvents::class)->record('commerce.made_up', null, []);
    }
}
