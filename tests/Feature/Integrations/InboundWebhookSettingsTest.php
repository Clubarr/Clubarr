<?php

namespace Tests\Feature\Integrations;

use App\Http\Middleware\HandleInertiaRequests;
use App\Jobs\ProcessIntegrationWebhook;
use App\Models\AuditLog;
use App\Models\Setting;
use App\Models\StaffRole;
use App\Models\User;
use App\Services\SiteSettings;
use App\Support\Permission;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class InboundWebhookSettingsTest extends TestCase
{
    use RefreshDatabase;

    private const ENV_SECRET = 'environment-webhook-secret-123456789';

    private const TOKEN = 'managed-webhook-secret-123456789012';

    private function admin(?string $role = null): User
    {
        app(SiteSettings::class)->set(['admin_2fa_required' => '0']);

        return User::factory()->create(['is_admin' => true, 'admin_role' => $role]);
    }

    private function notifyWith(string $token)
    {
        return $this->postJson('/api/integrations/seerr/webhook', ['notification_type' => 'TEST_NOTIFICATION'], ['Authorization' => 'Bearer '.$token]);
    }

    public function test_environment_default_managed_rotation_disable_and_restore(): void
    {
        $admin = $this->admin();
        config(['clubarr.inbound_webhooks.seerr' => self::ENV_SECRET]);
        Queue::fake();
        $this->notifyWith(self::ENV_SECRET)->assertOk();
        $this->actingAs($admin)->post('/admin/connections/webhooks/seerr', ['mode' => 'managed', 'token' => self::TOKEN])->assertRedirect();
        $cipher = Setting::query()->where('key', 'inbound_seerr_secret')->value('value');
        $this->assertNotSame(self::TOKEN, $cipher);
        $this->assertSame(self::TOKEN, Crypt::decryptString($cipher));
        $this->notifyWith(self::ENV_SECRET)->assertUnauthorized();
        $this->notifyWith(self::TOKEN)->assertOk();

        $rotated = str_repeat('r', 64);
        $this->post('/admin/connections/webhooks/seerr', ['mode' => 'managed', 'token' => $rotated])->assertRedirect();
        $this->notifyWith(self::TOKEN)->assertUnauthorized();
        $this->notifyWith($rotated)->assertOk();
        $this->post('/admin/connections/webhooks/seerr', ['mode' => 'disabled'])->assertRedirect();
        $this->notifyWith($rotated)->assertNotFound();
        $this->notifyWith(self::ENV_SECRET)->assertNotFound();
        $this->post('/admin/connections/webhooks/seerr', ['mode' => 'environment'])->assertRedirect();
        $this->notifyWith(self::ENV_SECRET)->assertOk();
        Queue::assertNothingPushed();
    }

    public function test_invalid_secret_is_never_flashed_and_unknown_provider_is_rejected(): void
    {
        $this->actingAs($this->admin())->post('/admin/connections/webhooks/seerr', ['mode' => 'managed', 'token' => 'private invalid token'])
            ->assertSessionHasErrors(['token'])->assertSessionMissing('_old_input.token');
        $this->post('/admin/connections/webhooks/plex', ['mode' => 'managed', 'token' => self::TOKEN])->assertNotFound();
        $this->assertNull(Setting::query()->where('key', 'inbound_seerr_secret')->value('value'));
    }

    public function test_control_center_exposes_only_safe_processed_history_and_configuration_status(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->post('/admin/connections/webhooks/seerr', ['mode' => 'managed', 'token' => self::TOKEN])->assertRedirect();
        AuditLog::create(['action' => 'integration.webhook_received', 'meta' => ['provider' => 'seerr', 'event' => 'MEDIA_PENDING', 'title_id' => null, 'raw' => 'private raw data']]);
        $response = $this->withHeaders([
            'X-Inertia' => 'true',
            'X-Inertia-Version' => app(HandleInertiaRequests::class)->version(Request::create('/')) ?? '',
        ])->get('/admin/connections')->assertOk()
            ->assertJsonPath('props.webhookSettings.0.mode', 'managed')
            ->assertJsonPath('props.webhookSettings.0.enabled', true)
            ->assertJsonPath('props.webhookHistory.0.event', 'MEDIA_PENDING');
        $this->assertStringNotContainsString(self::TOKEN, (string) $response->getContent());
        $this->assertStringNotContainsString('private raw data', (string) $response->getContent());
    }

    public function test_integration_only_staff_and_members_cannot_manage_receivers(): void
    {
        $role = StaffRole::create(['name' => 'Connections only', 'permissions' => [Permission::INTEGRATIONS]]);
        $staff = $this->admin($role->key);
        $this->actingAs($staff)->withHeaders([
            'X-Inertia' => 'true',
            'X-Inertia-Version' => app(HandleInertiaRequests::class)->version(Request::create('/')) ?? '',
        ])->get('/admin/connections')->assertOk()->assertJsonPath('props.webhookSettings', null)->assertJsonPath('props.webhookHistory', []);
        $this->post('/admin/connections/webhooks/seerr', ['mode' => 'managed', 'token' => self::TOKEN])->assertForbidden();
        $this->actingAs(User::factory()->create())->post('/admin/connections/webhooks/seerr', ['mode' => 'managed', 'token' => self::TOKEN])->assertForbidden();
    }

    public function test_managed_secret_failure_does_not_fall_back_to_environment(): void
    {
        $this->admin();
        config(['clubarr.inbound_webhooks.seerr' => self::ENV_SECRET]);
        app(SiteSettings::class)->set(['inbound_seerr_mode' => 'managed', 'inbound_seerr_secret' => 'invalid']);
        Queue::fake();
        $this->notifyWith(self::ENV_SECRET)->assertNotFound();
        Queue::assertNotPushed(ProcessIntegrationWebhook::class);
    }
}
