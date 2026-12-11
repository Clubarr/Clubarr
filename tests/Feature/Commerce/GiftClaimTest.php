<?php

namespace Tests\Feature\Commerce;

use App\Commerce\Catalogue\Product;
use App\Commerce\Gateways\GatewayAccount;
use App\Commerce\Invitations\GiftInvitationFulfilment;
use App\Commerce\Orders\Order;
use App\Models\Invitation;
use App\Models\User;
use App\Notifications\GiftClaimLink;
use App\Notifications\GiftEmailVerification;
use App\Services\InvitationMaker;
use App\Services\SiteSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

/** O6: a gift is claimed by a signed-in account with the verified recipient email, then set up through /join. */
class GiftClaimTest extends TestCase
{
    use RefreshDatabase;

    private User $buyer;

    private string $token = '';

    private Invitation $gift;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        app(SiteSettings::class)->set(['admin_2fa_required' => '0', 'mail_enabled' => '1', 'mail_host' => 'smtp.test', 'mail_from_address' => 'club@example.com', 'public_registration' => '0']);
        $admin = User::factory()->create(['is_admin' => true]);
        [$template] = app(InvitationMaker::class)->create(['label' => 'Gift template', 'access_days' => 30], [], $admin, template: true);
        $this->buyer = User::factory()->create(['email_verified_at' => now(), 'email' => 'buyer@example.com']);

        $product = new Product(['name' => 'Gift', 'visible' => 'members', 'invitation_template_id' => $template->id]);
        $product->kind = 'gift_invitation';
        $product->save();
        $price = $product->prices()->create(['currency' => 'DKK', 'amount_minor' => 5_000, 'tax_mode' => 'inclusive']);
        $account = GatewayAccount::query()->create(['gateway' => 'fake', 'environment' => 'sandbox', 'label' => 'Test', 'enabled' => true, 'credentials' => [], 'webhook_secret' => 'x']);
        $order = Order::query()->create(['user_id' => $this->buyer->id, 'status' => 'paid', 'paid_at' => now(), 'payment_source' => 'gateway', 'currency' => 'DKK',
            'subtotal_minor' => 5_000, 'discount_minor' => 0, 'total_minor' => 5_000, 'gateway_account_id' => $account->id, 'checkout_ref' => 'fake_x',
            'idempotency_key' => hash('sha256', 'g'), 'snapshot' => $price->load('product')->snapshot(), 'billing_snapshot' => ['name' => 'B', 'country' => 'DK'], 'tax_snapshot' => []]);
        $item = $order->items()->create(['product_id' => $product->id, 'price_id' => $price->id, 'quantity' => 1, 'unit_minor' => 5_000, 'kind' => 'gift_invitation', 'recipient_email' => 'Friend@Example.com']);

        app(GiftInvitationFulfilment::class)->fulfil($item);
        $this->artisan('clubarr:commerce-outbox'); // the claim mail is delivered through the outbox
        $this->gift = Invitation::query()->where('order_item_id', $item->id)->firstOrFail();
        Notification::assertSentOnDemand(GiftClaimLink::class, function (GiftClaimLink $mail, $channels, $notifiable) {
            $this->token = $mail->token;

            return ($notifiable->routes['mail'] ?? null) === 'Friend@Example.com';
        });
    }

    public function test_only_a_hash_of_the_claim_token_is_stored_and_the_buyer_never_sees_it(): void
    {
        $this->assertSame(48, strlen($this->token));
        $this->assertSame(hash('sha256', $this->token), $this->gift->claim_token_hash);
        $page = $this->actingAs($this->buyer)->get("/store/return/{$this->gift->orderItem->order->public_id}");
        $this->assertStringNotContainsString($this->token, $page->getContent());
        $this->assertStringNotContainsString((string) $this->gift->code(), $page->getContent());
    }

    public function test_a_guest_is_asked_to_sign_in_or_create_an_account_and_the_claim_is_remembered(): void
    {
        $this->get("/claim/{$this->token}")->assertOk()->assertInertia(fn ($p) => $p->component('GiftClaim')->where('state', 'sign_in')
            ->where('recipient', 'F*****@Example.com'))->assertSessionHas('url.intended', url("/claim/{$this->token}"));
        $this->get('/claim/'.str_repeat('x', 48))->assertOk()->assertInertia(fn ($p) => $p->where('state', 'invalid'));
    }

    public function test_gift_registration_works_while_public_registration_is_closed_and_grants_nothing(): void
    {
        $this->post("/claim/{$this->token}/register", ['name' => 'Friend', 'email' => 'attacker@example.com', 'password' => 'Friend-pass-1234', 'password_confirmation' => 'Friend-pass-1234'])
            ->assertRedirect("/claim/{$this->token}");
        $user = User::query()->where('name', 'Friend')->firstOrFail();
        $this->assertSame('Friend@Example.com', $user->email, 'the server fixes the address to the recipient');
        $this->assertNull($user->email_verified_at);
        $this->assertFalse($user->serverAccounts()->exists());
        $this->assertAuthenticatedAs($user);
        Notification::assertSentTo($user, GiftEmailVerification::class);
        $this->get("/claim/{$this->token}")->assertInertia(fn ($p) => $p->where('state', 'verify'));
        $this->post("/claim/{$this->token}")->assertSessionHasErrors('claim');
    }

    public function test_an_existing_address_must_sign_in_instead_of_registering_again(): void
    {
        User::factory()->create(['email' => 'friend@example.com']);
        $this->post("/claim/{$this->token}/register", ['name' => 'Dup', 'password' => 'Friend-pass-1234', 'password_confirmation' => 'Friend-pass-1234'])
            ->assertSessionHasErrors('email');
        $this->assertSame(1, User::query()->whereRaw('lower(email) = ?', ['friend@example.com'])->count());
    }

    public function test_verification_link_verifies_then_the_claim_continues_to_join(): void
    {
        $this->post("/claim/{$this->token}/register", ['name' => 'Friend', 'password' => 'Friend-pass-1234', 'password_confirmation' => 'Friend-pass-1234']);
        $user = User::query()->where('name', 'Friend')->firstOrFail();
        $link = URL::temporarySignedRoute('filament.app.gift-claim.verify', now()->addHour(), ['token' => $this->token, 'user' => $user->id, 'hash' => sha1($user->email)]);
        $this->get('/claim/'.str_repeat('y', 48).'/verify/'.$user->id.'/'.sha1($user->email))->assertForbidden();
        $this->get($link)->assertRedirect("/claim/{$this->token}");
        $this->assertNotNull($user->fresh()->email_verified_at);

        // The test client keeps the guard's user object between requests; a real request loads it fresh.
        $this->actingAs($user->fresh())->get("/claim/{$this->token}")->assertInertia(fn ($p) => $p->where('state', 'ready'));
        $this->post("/claim/{$this->token}")->assertRedirect('/join/'.$this->gift->code());
    }

    public function test_a_verified_wrong_account_gets_a_recovery_path(): void
    {
        $other = User::factory()->create(['email' => 'other@example.com', 'email_verified_at' => now()]);
        $this->actingAs($other)->get("/claim/{$this->token}")->assertInertia(fn ($p) => $p->where('state', 'wrong_account'));
        $this->post("/claim/{$this->token}")->assertSessionHasErrors('claim');
    }

    public function test_expired_or_claimed_gifts_explain_what_to_do(): void
    {
        $this->gift->forceFill(['expires_at' => now()->subDay()])->save();
        $this->get("/claim/{$this->token}")->assertInertia(fn ($p) => $p->where('state', 'expired'));
        $this->gift->forceFill(['expires_at' => now()->addDay(), 'claimed_at' => now()])->save();
        $this->get("/claim/{$this->token}")->assertInertia(fn ($p) => $p->where('state', 'claimed'));
    }

    public function test_claim_pages_are_rate_limited(): void
    {
        for ($i = 0; $i < 30; $i++) {
            $this->get('/claim/'.str_repeat('z', 48));
        }
        $this->get('/claim/'.str_repeat('z', 48))->assertStatus(429);
    }

    public function test_refunded_gift_cannot_be_claimed_even_by_verified_recipient(): void
    {
        $recipient = User::factory()->create(['email' => 'friend@example.com', 'email_verified_at' => now()]);
        $this->gift->orderItem->order->update(['status' => 'refunded']);
        $this->actingAs($recipient)->get("/claim/{$this->token}")->assertInertia(fn ($p) => $p->where('state', 'unavailable'));
        $this->post("/claim/{$this->token}")->assertSessionHasErrors('claim');
        $this->assertFalse($recipient->serverAccounts()->exists());
        $this->assertSame(0, $this->gift->fresh()->uses);
    }
}
