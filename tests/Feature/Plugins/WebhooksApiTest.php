<?php

namespace Tests\Feature\Plugins;

use App\Automation\Registry;
use App\Models\ApiKey;
use App\Models\User;
use App\Models\WebhookDelivery;
use App\Models\WebhookEndpoint;
use App\Services\Audit;
use App\Services\SiteSettings;
use App\Services\Webhooks;
use App\Support\AdminRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WebhooksApiTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        app(SiteSettings::class)->set(['admin_2fa_required' => '0']);
        $this->admin = new User(['name' => 'Admin', 'email' => 'admin@example.com', 'password' => 'Admin-pass-1234']);
        $this->admin->is_admin = true;
        $this->admin->save();
    }

    private function endpoint(array $events = ['member.access_ended'], bool $enabled = true): WebhookEndpoint
    {
        return WebhookEndpoint::create(['name' => 'Home Assistant', 'url' => 'http://192.168.1.20:8123/api/webhook/x', 'secret' => 'whsec_test', 'events' => $events, 'enabled' => $enabled]);
    }

    public function test_an_event_is_delivered_signed_to_subscribed_enabled_endpoints_only(): void
    {
        Http::fake(['*' => Http::response('ok')]);
        $this->endpoint();
        $this->endpoint(['member.disabled']);
        $this->endpoint(['member.access_ended'], false);

        Audit::log('member.access_ended', $this->admin, ['reason' => 'expired']);
        Audit::log('settings.saved'); // not a webhook event

        Http::assertSentCount(1);
        Http::assertSent(function (Request $request) {
            $body = $request->body();
            $payload = json_decode($body, true);

            return $request->url() === 'http://192.168.1.20:8123/api/webhook/x'
                && $request->header('X-Clubarr-Event')[0] === 'member.access_ended'
                && hash_equals(Webhooks::signature('whsec_test', (int) $request->header('X-Clubarr-Timestamp')[0], $body), $request->header('X-Clubarr-Signature')[0])
                && $payload['data'] === ['reason' => 'expired'] && $payload['subject'] === ['type' => 'User', 'id' => $this->admin->id];
        });
        $this->assertSame(WebhookDelivery::DELIVERED, WebhookDelivery::sole()->status);
    }

    public function test_a_failing_delivery_is_retried_with_backoff_then_given_up(): void
    {
        Http::fake(['*' => Http::response('down', 503)]);
        $this->endpoint();
        Audit::log('member.access_ended');
        $delivery = WebhookDelivery::sole();
        $this->assertSame([WebhookDelivery::PENDING, 1, 503], [$delivery->status, $delivery->attempts, $delivery->response_code]);
        $this->assertEqualsWithDelta(now()->addMinute()->getTimestamp(), $delivery->next_attempt_at->getTimestamp(), 2);

        $this->artisan('clubarr:webhooks');
        $this->assertSame(1, $delivery->fresh()->attempts, 'not due yet');
        foreach (Webhooks::BACKOFF as $wait) {
            $this->travel($wait + 31)->seconds();
            $this->artisan('clubarr:webhooks');
        }
        $this->assertSame([WebhookDelivery::FAILED, 6], [$delivery->fresh()->status, $delivery->fresh()->attempts]);
    }

    public function test_admins_manage_webhooks_and_the_secret_never_reaches_the_page(): void
    {
        Http::fake(['*' => Http::response('ok')]);
        $this->actingAs($this->admin)->post('/admin/webhooks', ['name' => 'n8n', 'url' => 'https://n8n.example.com/hook', 'events' => ['member.disabled', 'nope']])->assertSessionHasErrors('events.1');
        $this->post('/admin/webhooks', ['name' => 'n8n', 'url' => 'ftp://x', 'events' => ['*']])->assertSessionHasErrors('url');
        $this->post('/admin/webhooks', ['name' => 'n8n', 'url' => 'https://n8n.example.com/hook', 'events' => ['*']])->assertSessionHasNoErrors();
        $endpoint = WebhookEndpoint::sole();
        $this->assertStringStartsWith('whsec_', $endpoint->secret);

        $this->assertStringContainsString($endpoint->secret, $this->studio('/admin/webhooks', 'AdminWebhooks')->getContent(), 'shown once, right after');
        $this->post('/admin/webhooks/'.$endpoint->id.'/test');
        $page = $this->studio('/admin/webhooks', 'AdminWebhooks');
        $this->assertStringNotContainsString($endpoint->secret, $page->getContent());
        $page->assertJsonPath('props.deliveries.0.event', 'webhook.test')->assertJsonPath('props.deliveries.0.status', 'delivered');

        $moderator = new User(['name' => 'Mod', 'email' => 'mod@example.com', 'password' => 'Staff-pass-1234']);
        $moderator->is_admin = true;
        $moderator->admin_role = AdminRole::MODERATOR;
        $moderator->save();
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->actingAs($moderator)->get('/admin/webhooks')->assertForbidden();
    }

    public function test_an_api_made_endpoint_is_never_delivered_to_a_private_address(): void
    {
        Http::fake(['*' => Http::response('ok')]);
        WebhookEndpoint::create(['name' => 'Moved', 'url' => 'https://10.0.0.9/hook', 'secret' => 's', 'events' => ['server.down'], 'enabled' => true, 'public_only' => true]);
        Audit::log('server.down');
        Http::assertNothingSent();
        $this->assertSame('Not a public https address.', WebhookDelivery::sole()->error);
    }

    public function test_a_delivery_is_sent_once_even_when_two_workers_reach_it_and_never_to_a_disabled_endpoint(): void
    {
        Http::fake(['*' => Http::response('down', 503)]);
        $endpoint = $this->endpoint();
        Audit::log('member.access_ended');
        $this->travel(61)->seconds();
        $first = WebhookDelivery::sole();
        $second = WebhookDelivery::sole(); // a second worker read the same row
        Webhooks::attempt($first);
        Webhooks::attempt($second);
        Http::assertSentCount(2); // the first try, and one retry, not two
        $endpoint->update(['enabled' => false]);
        $this->travel(301)->seconds();
        Webhooks::attempt(WebhookDelivery::sole());
        Http::assertSentCount(2);
        $this->assertSame([WebhookDelivery::FAILED, 'The webhook is turned off.'], [WebhookDelivery::sole()->status, WebhookDelivery::sole()->error]);
    }

    public function test_the_workflow_step_is_available_with_the_webhooks_as_choices(): void
    {
        $endpoint = $this->endpoint();
        $node = app(Registry::class)->get('action.send_webhook');
        $this->assertSame([(string) $endpoint->id => 'Home Assistant'], $node->settings()[0]['options']);
    }

    public function test_keys_get_scopes_and_their_own_limit_and_manage_webhooks(): void
    {
        $this->actingAs($this->admin)->post('/admin/api-keys', ['name' => 'Automation', 'can_invite' => false, 'scopes' => ['webhooks:manage', 'made:up']])->assertSessionHasErrors('scopes.1');
        $this->post('/admin/api-keys', ['name' => 'Automation', 'can_invite' => false, 'scopes' => ['webhooks:manage'], 'rate_limit' => 3])->assertSessionHasNoErrors();
        $key = ApiKey::sole();
        $this->assertSame([['webhooks:manage'], 3], [$key->scopes, $key->rate_limit]);

        [, $token] = ApiKey::issue('Scoped', false, $this->admin);
        ApiKey::where('name', 'Scoped')->update(['scopes' => json_encode(['webhooks:manage'])]);
        $auth = ['Authorization' => 'Bearer '.$token];
        $this->postJson('/api/v1/webhooks', ['name' => 'LAN', 'url' => 'https://192.168.1.2/hook', 'events' => ['server.down']], $auth)->assertStatus(422);
        $this->postJson('/api/v1/webhooks', ['name' => 'Plain', 'url' => 'http://93.184.216.34/hook', 'events' => ['server.down']], $auth)->assertStatus(422);
        $created = $this->postJson('/api/v1/webhooks', ['name' => 'Zap', 'url' => 'https://93.184.216.34/z', 'events' => ['server.down']], $auth)->assertCreated();
        $this->assertTrue(WebhookEndpoint::find($created->json('id'))->public_only);
        $this->assertStringStartsWith('whsec_', $created->json('secret'));
        $admins = $this->endpoint(); // added on the page, may be local: not the API's to see or remove
        $this->getJson('/api/v1/webhooks', $auth)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Zap')->assertJsonMissingPath('data.0.secret');
        $this->deleteJson('/api/v1/webhooks/'.$admins->id, [], $auth)->assertNotFound();
        $this->assertModelExists($admins);
        $this->getJson('/api/v1/members', $auth)->assertForbidden();
        $this->deleteJson('/api/v1/webhooks/'.$created->json('id'), [], $auth)->assertNoContent();

        [$limited, $limitedToken] = ApiKey::issue('Limited', false, $this->admin);
        $limited->forceFill(['rate_limit' => 2])->save();
        $this->getJson('/api/v1/status', ['Authorization' => 'Bearer '.$limitedToken])->assertOk();
        $this->getJson('/api/v1/status', ['Authorization' => 'Bearer '.$limitedToken])->assertOk();
        $this->getJson('/api/v1/status', ['Authorization' => 'Bearer '.$limitedToken])->assertStatus(429);
    }

    public function test_the_openapi_document_describes_core_and_scopes(): void
    {
        $doc = $this->getJson('/api/v1/openapi.json')->assertOk();
        $this->assertSame('3.1.0', $doc->json('openapi'));
        $this->assertSame('members:read', $doc->json('paths./members.get.x-scope'));
        $this->assertSame('webhooks:manage', $doc->json('paths./webhooks.post.x-scope'));
        $this->assertArrayHasKey('member.access_ended', $doc->json('x-webhook-events'));
    }
}
