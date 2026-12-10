<?php

namespace Tests\Feature\Commerce;

use App\Commerce\Gateways\GatewayAccount;
use App\Commerce\Gateways\WebhookEvent;
use App\Commerce\Gateways\WebhookHandlers;
use App\Models\AuditLog;
use App\Models\StaffRole;
use App\Models\User;
use App\Services\SiteSettings;
use App\Support\Permission;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

/** §8.3 inbox replay: staff with commerce.gateways re-process a failed webhook event; handlers are idempotent. */
class WebhookReplayTest extends TestCase
{
    use RefreshDatabase;

    private WebhookEvent $event;

    private int $calls = 0;

    protected function setUp(): void
    {
        parent::setUp();
        app(SiteSettings::class)->set(['admin_2fa_required' => '0', 'commerce_enabled' => '1', 'commerce_currency' => 'DKK']);
        $account = GatewayAccount::query()->create(['gateway' => 'fake', 'environment' => 'sandbox', 'label' => 'T', 'enabled' => true, 'credentials' => [], 'webhook_secret' => 'x']);
        $this->event = WebhookEvent::query()->forceCreate(['gateway_account_id' => $account->id, 'provider_event_id' => 'evt_1', 'type' => 'test.replay',
            'payload' => ['secret' => 'card-data-never-shown'], 'signature_ok' => true, 'status' => 'failed', 'attempts' => 1, 'error' => 'RuntimeException: database was down', 'received_at' => now()]);
        app(WebhookHandlers::class)->register('test.replay', function (): void {
            $this->calls++;
        });
    }

    public function test_the_inbox_lists_events_without_payloads_and_a_replay_processes_once(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $this->actingAs($admin)->get('/admin/commerce/webhooks')->assertOk()->assertInertia(fn ($p) => $p->component('CommerceWebhooks')
            ->where('events.data.0.type', 'test.replay')->where('events.data.0.status', 'failed')->where('events.data.0.error', 'RuntimeException: database was down')
            ->missing('events.data.0.payload'));
        $this->assertStringNotContainsString('card-data-never-shown', $this->get('/admin/commerce/webhooks')->getContent());

        $url = "/admin/commerce/webhooks/{$this->event->id}/replay";
        $this->post($url)->assertStatus(423);
        $this->withSession(['clubarr.reauthenticated_at' => now()->getTimestamp()])->post($url)->assertSessionHasNoErrors();
        $this->assertSame(['processed', 2, 1], [$this->event->fresh()->status, $this->event->fresh()->attempts, $this->calls]);
        $this->assertTrue(AuditLog::query()->where('action', 'commerce.webhook.replayed')->exists());

        $this->post($url)->assertSessionHasErrors('event'); // processed events are not replayed again
        $this->assertSame(1, $this->calls);
    }

    public function test_a_replay_that_fails_again_stays_failed_with_the_new_error(): void
    {
        app(WebhookHandlers::class)->register('test.replay', fn () => throw new RuntimeException('still broken'));
        $admin = User::factory()->create(['is_admin' => true]);
        $this->actingAs($admin)->withSession(['clubarr.reauthenticated_at' => now()->getTimestamp()])->post("/admin/commerce/webhooks/{$this->event->id}/replay");
        $this->assertSame(['failed', 2], [$this->event->fresh()->status, $this->event->fresh()->attempts]);
        $this->assertStringContainsString('still broken', (string) $this->event->fresh()->error);
    }

    public function test_only_commerce_gateways_may_see_or_replay(): void
    {
        StaffRole::query()->forceCreate(['key' => 'viewer', 'name' => 'V', 'permissions' => [Permission::COMMERCE_VIEW]]);
        $viewer = User::factory()->create(['is_admin' => true, 'admin_role' => 'viewer']);
        $this->actingAs($viewer)->get('/admin/commerce/webhooks')->assertForbidden();
        $this->withSession(['clubarr.reauthenticated_at' => now()->getTimestamp()])->post("/admin/commerce/webhooks/{$this->event->id}/replay")->assertForbidden();
        $this->assertSame(0, $this->calls);
    }
}
