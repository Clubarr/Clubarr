<?php

namespace Tests\Feature\Commerce;

use App\Commerce\Gateways\GatewayAccount;
use App\Commerce\Gateways\GatewayRegistry;
use App\Commerce\Gateways\InvalidWebhook;
use App\Models\AuditLog;
use App\Models\StaffRole;
use App\Models\User;
use App\Services\SiteSettings;
use App\Support\Permission;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Stripe\ApiRequestor;
use Tests\TestCase;

/**
 * Sandbox matrix "Webhooks: rotation" (§11): a new Stripe signing secret or PayPal webhook id is set behind
 * commerce.gateways and recent authentication; the previous one keeps verifying for 24 hours (Stripe's roll
 * overlap), then never again. Also: several v1 signatures, tampered bodies and stale timestamps.
 */
class WebhookRotationTest extends TestCase
{
    use RefreshDatabase;

    private const OLD = 'whsec_oldsecretvalue1234567890';

    private const NEW = 'whsec_newsecretvalue1234567890';

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        ApiRequestor::setHttpClient(new FakeStripeApi);
        app(SiteSettings::class)->set(['admin_2fa_required' => '0', 'commerce_enabled' => '1', 'commerce_currency' => 'DKK']);
        $this->admin = User::factory()->create(['is_admin' => true]);
    }

    protected function tearDown(): void
    {
        ApiRequestor::setHttpClient(null);
        parent::tearDown();
    }

    private function stripe(): GatewayAccount
    {
        return GatewayAccount::query()->create(['gateway' => 'stripe', 'environment' => 'sandbox', 'label' => 'S', 'enabled' => true,
            'credentials' => ['secret_key' => 'sk_test_51abcdefghijklmnop'], 'webhook_secret' => self::OLD, 'merchant_ref' => 'acct_test_123']);
    }

    /** @param list<string> $secrets */
    private function signed(array $secrets, ?int $at = null, ?string $body = null): Request
    {
        $body ??= json_encode(['id' => 'evt_r', 'object' => 'event', 'type' => 'checkout.session.completed', 'livemode' => false, 'data' => ['object' => ['id' => 'cs_test_1', 'object' => 'checkout.session']]]);
        $t = $at ?? time(); // the Stripe SDK checks the tolerance against the real clock
        $sigs = implode(',', array_map(fn ($s) => 'v1='.hash_hmac('sha256', $t.'.'.$body, $s), $secrets));
        $request = Request::create('/x', 'POST', [], [], [], ['CONTENT_TYPE' => 'application/json'], $body);
        $request->headers->set('Stripe-Signature', "t={$t},{$sigs}");

        return $request;
    }

    private function accepts(GatewayAccount $account, Request $request): bool
    {
        try {
            app(GatewayRegistry::class)->get($account->gateway)->verifyWebhook($account->fresh(), $request);

            return true;
        } catch (InvalidWebhook) {
            return false;
        }
    }

    private function rotate(GatewayAccount $account, string $value): TestResponse
    {
        return $this->actingAs($this->admin)->withSession(['clubarr.reauthenticated_at' => now()->getTimestamp()])
            ->post("/admin/commerce/gateways/{$account->public_id}/webhook-secret", ['value' => $value]);
    }

    public function test_a_rotated_stripe_secret_overlaps_for_24_hours_then_only_the_new_one_counts(): void
    {
        $account = $this->stripe();
        $this->rotate($account, self::NEW)->assertSessionHasNoErrors();
        $this->assertTrue($this->accepts($account, $this->signed([self::NEW])));
        $this->assertTrue($this->accepts($account, $this->signed([self::OLD])), 'a retry signed with the old secret still verifies');
        $this->assertTrue($this->accepts($account, $this->signed([self::OLD, self::NEW])), 'Stripe signs with both during a roll');
        $this->assertTrue(AuditLog::query()->where('action', 'commerce.gateway.webhook_secret_rotated')->exists());
        $this->assertStringNotContainsString('whsec_', json_encode(AuditLog::query()->latest('id')->first()->meta));

        $this->travel(25)->hours();
        $this->assertFalse($this->accepts($account, $this->signed([self::OLD])), 'the old secret expires');
        $this->assertTrue($this->accepts($account, $this->signed([self::NEW])));
    }

    public function test_stripe_rejects_tampering_staleness_and_unknown_secrets(): void
    {
        $account = $this->stripe();
        $good = $this->signed([self::OLD]);
        $tampered = Request::create('/x', 'POST', [], [], [], ['CONTENT_TYPE' => 'application/json'], str_replace('cs_test_1', 'cs_test_2', $good->getContent()));
        $tampered->headers->set('Stripe-Signature', (string) $good->headers->get('Stripe-Signature'));
        $this->assertFalse($this->accepts($account, $tampered));
        $this->assertFalse($this->accepts($account, $this->signed([self::OLD], time() - 360)), 'outside the 5 minute tolerance');
        $this->assertFalse($this->accepts($account, $this->signed(['whsec_attackersecret12345678'])));
        $this->assertFalse($this->accepts($account, Request::create('/x', 'POST', [], [], [], ['CONTENT_TYPE' => 'application/json'], '{}')), 'no signature header');
    }

    public function test_a_rotated_paypal_webhook_id_overlaps_and_verification_fails_closed(): void
    {
        $account = GatewayAccount::query()->create(['gateway' => 'paypal', 'environment' => 'sandbox', 'label' => 'P', 'enabled' => true,
            'credentials' => ['client_id' => 'AbCdEf123456_client', 'client_secret' => 'EFgh789_secret_value', 'webhook_id' => '8PT597110X687430LKGECATA'], 'webhook_secret' => null]);
        Http::preventStrayRequests();
        Http::fake(function (HttpRequest $r) {
            return match (true) {
                str_ends_with($r->url(), '/v1/oauth2/token') => Http::response(['access_token' => 'A21', 'expires_in' => 32400]),
                str_ends_with($r->url(), '/verify-webhook-signature') => Http::response(['verification_status' => $r['webhook_id'] === '8PT597110X687430LKGECATA' ? 'SUCCESS' : 'FAILURE']),
                default => Http::response([], 500),
            };
        });
        $request = Request::create('/x', 'POST', [], [], [], ['CONTENT_TYPE' => 'application/json'], json_encode(['id' => 'WH-1', 'event_type' => 'PAYMENT.SALE.COMPLETED', 'resource' => []]));
        foreach (['transmission-id' => 'T1', 'transmission-time' => now()->toIso8601String(), 'transmission-sig' => 'sig', 'cert-url' => 'https://api.sandbox.paypal.com/cert.pem', 'auth-algo' => 'SHA256withRSA'] as $h => $v) {
            $request->headers->set('PAYPAL-'.$h, $v);
        }
        $this->rotate($account, 'NEWWEBHOOKID0000000000AB')->assertSessionHasNoErrors();
        $this->assertSame('NEWWEBHOOKID0000000000AB', $account->fresh()->credentials['webhook_id']);
        $this->assertTrue($this->accepts($account, $request), 'an event registered under the previous webhook id still verifies');
        $this->travel(25)->hours();
        $this->assertFalse($this->accepts($account, $request));

        Http::fake(fn () => Http::response([], 503)); // PayPal unreachable: fail closed
        $this->assertFalse($this->accepts($account, $request));
    }

    public function test_rotation_needs_commerce_gateways_reauthentication_and_a_valid_value(): void
    {
        $account = $this->stripe();
        $this->actingAs($this->admin)->post("/admin/commerce/gateways/{$account->public_id}/webhook-secret", ['value' => self::NEW])->assertStatus(423);
        $this->rotate($account, 'not-a-secret')->assertSessionHasErrors('value');
        $this->rotate($account, self::OLD)->assertSessionHasErrors('value'); // unchanged
        StaffRole::query()->forceCreate(['key' => 'viewer', 'name' => 'V', 'permissions' => [Permission::COMMERCE_VIEW]]);
        $viewer = User::factory()->create(['is_admin' => true, 'admin_role' => 'viewer']);
        $this->actingAs($viewer)->withSession(['clubarr.reauthenticated_at' => now()->getTimestamp()])
            ->post("/admin/commerce/gateways/{$account->public_id}/webhook-secret", ['value' => self::NEW])->assertForbidden();
        $this->assertSame(self::OLD, $account->fresh()->webhook_secret);
    }
}
