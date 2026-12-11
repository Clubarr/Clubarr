<?php

namespace Tests\Feature\Commerce;

use App\Commerce\Catalogue\Product;
use App\Commerce\Fulfilment\FulfilmentHandler;
use App\Commerce\Fulfilment\FulfilmentRegistry;
use App\Commerce\Gateways\GatewayAccount;
use App\Commerce\Invitations\GiftInvitationFulfilment;
use App\Commerce\Invitations\InvitationFulfilment;
use App\Commerce\Invitations\PaidInvitations;
use App\Commerce\Orders\Order;
use App\Commerce\Orders\OrderItem;
use App\Commerce\Support\OutboxItem;
use App\Models\Invitation;
use App\Models\User;
use App\Notifications\GiftClaimLink;
use App\Services\InvitationMaker;
use App\Services\InvitationProblem;
use App\Services\Redeemer;
use App\Services\SiteSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class InvitationFulfilmentTest extends TestCase
{
    use RefreshDatabase;

    private User $buyer;

    private Invitation $template;

    protected function setUp(): void
    {
        parent::setUp();
        app(SiteSettings::class)->set(['admin_2fa_required' => '0', 'mail_enabled' => '1', 'mail_host' => 'smtp.test', 'mail_from_address' => 'club@example.com']);
        $admin = User::factory()->create(['is_admin' => true]);
        [$this->template] = app(InvitationMaker::class)->create(['label' => 'Gift template', 'access_days' => 30, 'max_streams' => 2], [], $admin, template: true);
        $this->buyer = User::factory()->create(['email_verified_at' => now(), 'email' => 'buyer@example.com']);
    }

    private function item(string $kind, ?string $recipient = null): OrderItem
    {
        $product = new Product(['name' => 'Invite', 'visible' => 'members', 'invitation_template_id' => $this->template->id]);
        $product->kind = $kind;
        $product->save();
        $price = $product->prices()->create(['currency' => 'DKK', 'amount_minor' => 5_000, 'tax_mode' => 'inclusive']);
        $account = GatewayAccount::query()->firstOrCreate(['gateway' => 'fake', 'environment' => 'sandbox'], ['label' => 'Test', 'enabled' => true, 'credentials' => [], 'webhook_secret' => 'x']);
        $order = Order::query()->create(['user_id' => $this->buyer->id, 'status' => 'paid', 'paid_at' => now(), 'payment_source' => 'gateway', 'currency' => 'DKK',
            'subtotal_minor' => 5_000, 'discount_minor' => 0, 'total_minor' => 5_000, 'gateway_account_id' => $account->id, 'checkout_ref' => 'fake_x'.uniqid(),
            'idempotency_key' => hash('sha256', uniqid('', true)), 'snapshot' => $price->load('product')->snapshot(), 'billing_snapshot' => ['name' => 'B', 'country' => 'DK'], 'tax_snapshot' => []]);

        return $order->items()->create(['product_id' => $product->id, 'price_id' => $price->id, 'quantity' => 1, 'unit_minor' => 5_000, 'kind' => $kind, 'recipient_email' => $recipient]);
    }

    public function test_handlers_follow_the_agreed_contract_and_stay_off_by_default(): void
    {
        $self = app(InvitationFulfilment::class);
        $gift = app(GiftInvitationFulfilment::class);
        $this->assertSame(['invitation', 'gift_invitation'], [$self->kind(), $gift->kind()]);
        $this->assertFalse($self->capable());
        $this->assertFalse($gift->capable());
        config(['clubarr.commerce_invitation_fulfilment' => true]);
        $this->assertTrue($self->capable());
    }

    public function test_own_purchase_creates_one_single_use_invitation_bound_to_the_buyer(): void
    {
        $item = $this->item('invitation');
        app(InvitationFulfilment::class)->fulfil($item);
        app(InvitationFulfilment::class)->fulfil($item->fresh());

        $invitations = Invitation::query()->where('order_item_id', $item->id)->get();
        $this->assertCount(1, $invitations, 'idempotent per order item');
        $invite = $invitations->first();
        $this->assertSame([1, 30, 2, 'paid', $this->buyer->id, 'in_app', false], [$invite->max_uses, $invite->access_days, $invite->max_streams,
            $invite->source, $invite->bound_user_id, $invite->delivery, $invite->is_template]);
        $this->assertTrue($invite->expires_at->isFuture());
        $this->assertNotNull($invite->code());
    }

    public function test_gift_is_bound_to_the_recipient_email_and_mailed_only_to_them(): void
    {
        Notification::fake();
        $item = $this->item('gift_invitation', ' Friend@Example.com ');
        app(GiftInvitationFulfilment::class)->fulfil($item);
        Notification::assertNothingSent(); // durable: the mail waits in the outbox
        $this->artisan('clubarr:commerce-outbox');

        $invite = Invitation::query()->where('order_item_id', $item->id)->firstOrFail();
        $this->assertSame(['gift', hash('sha256', 'friend@example.com'), null, 'email'], [$invite->source, $invite->recipient_email_hash, $invite->bound_user_id, $invite->delivery]);
        Notification::assertSentOnDemand(GiftClaimLink::class, fn ($n, $channels, $notifiable) => ($notifiable->routes['mail'] ?? null) === 'Friend@Example.com');
        Notification::assertSentOnDemandTimes(GiftClaimLink::class, 1);
        Notification::assertNothingSentTo(User::query()->where('email', 'buyer@example.com')->first());
    }

    public function test_a_gift_without_a_recipient_fails_rather_than_guessing(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        app(GiftInvitationFulfilment::class)->fulfil($this->item('gift_invitation'));
    }

    public function test_an_own_invitation_can_only_be_redeemed_by_the_buyer(): void
    {
        $item = $this->item('invitation');
        app(InvitationFulfilment::class)->fulfil($item);
        $invite = Invitation::query()->where('order_item_id', $item->id)->firstOrFail();

        $other = User::factory()->create();
        try {
            app(Redeemer::class)->redeem($invite, $other, null, 'other', null, null);
            $this->fail('another member redeemed a bound invitation');
        } catch (InvitationProblem) {
        }
        try {
            app(Redeemer::class)->redeem($invite, null, ['name' => 'New', 'email' => 'new@example.com', 'password' => 'New-pass-12345'], 'newbie', 'New-pass-12345', null);
            $this->fail('a new account redeemed a bound invitation');
        } catch (InvitationProblem) {
        }
        PaidInvitations::assertMayRedeem($invite, $this->buyer, null); // the buyer passes (provisioning itself is covered by the join tests)
        $this->assertSame(0, $invite->fresh()->uses, 'refused attempts use nothing');
    }

    public function test_a_gift_can_only_be_redeemed_with_the_recipient_email(): void
    {
        Notification::fake();
        $item = $this->item('gift_invitation', 'friend@example.com');
        app(GiftInvitationFulfilment::class)->fulfil($item);
        $invite = Invitation::query()->where('order_item_id', $item->id)->firstOrFail();

        try {
            app(Redeemer::class)->redeem($invite, null, ['name' => 'Thief', 'email' => 'thief@example.com', 'password' => 'Thief-pass-1234'], 'thief', 'Thief-pass-1234', null);
            $this->fail('a stolen gift link was redeemed');
        } catch (InvitationProblem) {
        }
        // Typing the recipient's address on a new account is not proof of the mailbox.
        try {
            app(Redeemer::class)->redeem($invite, null, ['name' => 'Friend', 'email' => 'friend@example.com', 'password' => 'Friend-pass-1234'], 'friend', 'Friend-pass-1234', null);
            $this->fail('a new account claimed a gift by typing the address');
        } catch (InvitationProblem) {
        }
        $unverified = User::factory()->create(['email' => 'friend@example.com', 'email_verified_at' => null]);
        try {
            PaidInvitations::assertMayRedeem($invite, $unverified, null);
            $this->fail('an unverified account claimed a gift');
        } catch (InvitationProblem) {
        }
        $unverified->forceFill(['email' => 'FRIEND@example.com', 'email_verified_at' => now()])->save();
        PaidInvitations::assertMayRedeem($invite, $unverified, null);
        $this->assertSame(0, $invite->fresh()->uses);
    }

    public function test_ordinary_invitations_are_unaffected(): void
    {
        [$plain] = app(InvitationMaker::class)->create(['max_uses' => 1], [], null);
        $this->assertSame('manual', $plain->fresh()->source);
        PaidInvitations::assertMayRedeem($plain->fresh(), null, ['email' => 'any@example.com']);
        PaidInvitations::assertMayRedeem($plain->fresh(), User::factory()->create(), null);
        $this->addToAssertionCount(1);
    }

    public function test_the_order_page_shows_the_buyer_their_link_but_never_a_gift_code(): void
    {
        Notification::fake();
        app(SiteSettings::class)->set(['commerce_enabled' => '1', 'commerce_currency' => 'DKK']);
        $own = $this->item('invitation');
        app(InvitationFulfilment::class)->fulfil($own);
        $this->actingAs($this->buyer)->get("/store/return/{$own->order->public_id}")->assertOk()
            ->assertInertia(fn ($page) => $page->where('invitations.0.kind', 'own')->where('invitations.0.link', fn ($link) => str_contains((string) $link, '/join')));

        $gift = $this->item('gift_invitation', 'friend@example.com');
        app(GiftInvitationFulfilment::class)->fulfil($gift);
        $this->get("/store/return/{$gift->order->public_id}")->assertInertia(fn ($page) => $page->where('invitations.0.kind', 'gift')
            ->where('invitations.0.link', null)->where('invitations.0.recipient', 'f*****@example.com'));
    }

    public function test_handlers_implement_the_shared_interface_and_stay_unregistered(): void
    {
        $this->assertInstanceOf(FulfilmentHandler::class, app(InvitationFulfilment::class));
        $this->assertInstanceOf(FulfilmentHandler::class, app(GiftInvitationFulfilment::class));
        // Activation (registry allowlist, checkout kinds) is ChatGPT's integration step; until then nothing is sold.
        $this->assertNull(app(FulfilmentRegistry::class)->handler('invitation'));
        $this->assertNull(app(FulfilmentRegistry::class)->handler('gift_invitation'));
    }

    public function test_gift_mail_is_durable_retried_and_sent_once(): void
    {
        Notification::fake();
        $item = $this->item('gift_invitation', 'friend@example.com');
        app(GiftInvitationFulfilment::class)->fulfil($item);
        app(GiftInvitationFulfilment::class)->fulfil($item->fresh()); // a retried delivery adds nothing
        $this->assertSame(1, OutboxItem::query()->where('kind', 'commerce.gift_claim_mail')->count());

        app(SiteSettings::class)->set(['mail_enabled' => '0']); // mail not configured: the item waits and retries
        $this->artisan('clubarr:commerce-outbox');
        Notification::assertNothingSent();
        $outbox = OutboxItem::query()->where('kind', 'commerce.gift_claim_mail')->firstOrFail();
        $this->assertSame(['pending', 1], [$outbox->status, $outbox->attempts]);
        $this->assertStringNotContainsString('@', json_encode($outbox->payload), 'no address or token in the outbox');

        app(SiteSettings::class)->set(['mail_enabled' => '1']);
        $this->travel(5)->minutes();
        $this->artisan('clubarr:commerce-outbox');
        $this->artisan('clubarr:commerce-outbox');
        Notification::assertSentOnDemandTimes(GiftClaimLink::class, 1);
        $invite = Invitation::query()->where('order_item_id', $item->id)->firstOrFail();
        $this->assertNotNull($invite->sent_at);
        $this->assertNotNull($invite->claim_token_hash);
    }

    public function test_refunded_or_held_paid_invitation_cannot_start_provisioning(): void
    {
        $item = $this->item('invitation');
        app(InvitationFulfilment::class)->fulfil($item);
        $invite = Invitation::query()->where('order_item_id', $item->id)->firstOrFail();
        $order = $item->order;
        $order->update(['status' => 'refunded']);

        try {
            PaidInvitations::assertMayRedeem($invite, $this->buyer, null);
            $this->fail('A refunded purchase must not provision access.');
        } catch (InvitationProblem) {
            $this->assertSame(0, $invite->fresh()->uses);
        }

        $order->update(['status' => 'paid', 'legal_hold' => true]);
        $this->expectException(InvitationProblem::class);
        PaidInvitations::assertMayRedeem($invite, $this->buyer, null);
    }
}
