<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use App\Services\Admin\Dashboard;
use App\Services\Checks;
use App\Services\SiteSettings;
use App\Support\AdminRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class DashboardAttentionTest extends TestCase
{
    use RefreshDatabase;

    public function test_expiring_member_attention_uses_directory_scope_and_permissions(): void
    {
        app(SiteSettings::class)->set(['admin_2fa_required' => '0']);
        Http::fake();
        $support = User::factory()->create(['is_admin' => true, 'admin_role' => AdminRole::SUPPORT]);
        User::factory()->create(['access_expires_at' => now()->addDays(3)]);
        User::factory()->create(['access_expires_at' => now()->subDay()]);
        User::factory()->create(['access_expires_at' => now()->addDays(15)]);
        User::factory()->create(['access_expires_at' => now()->addDays(2), 'disabled_at' => now()]);
        User::factory()->create(['is_admin' => true, 'access_expires_at' => now()->addDays(2)]);
        $page = $this->actingAs($support)->studio('/admin', 'AdminHome', 'attention');
        $item = collect($page->json('props.attention'))->firstWhere('url', url('/admin/users?lifecycle=expiring'));
        $this->assertNotNull($item);
        $this->assertSame('warning', $item['level']);
        $this->assertSame('1 member expires within 7 days', $item['title']);

        $operator = User::factory()->create(['is_admin' => true, 'admin_role' => AdminRole::OPERATOR]);
        $this->actingAs($operator);
        $page = $this->studio('/admin', 'AdminHome', 'attention');
        $this->assertNotContains(url('/admin/users?lifecycle=expiring'), array_column($page->json('props.attention'), 'url'));
        Http::assertNothingSent();
    }

    public function test_legacy_checks_do_not_expose_restricted_destinations_to_system_staff(): void
    {
        $operator = User::factory()->create(['is_admin' => true, 'admin_role' => AdminRole::OPERATOR]);
        $this->mock(Checks::class, function ($mock) {
            $mock->shouldReceive('all')->once()->andReturn([
                ['level' => 'bad', 'title' => 'Mail diagnostic', 'detail' => 'restricted detail', 'url' => route('filament.admin.studio.mail')],
                ['level' => 'bad', 'title' => 'System diagnostic', 'detail' => 'allowed detail', 'url' => route('filament.admin.studio.system')],
                ['level' => 'bad', 'title' => 'No destination', 'detail' => 'system detail', 'url' => null],
            ]);
        });
        $rows = (new Dashboard($operator))->attention(null);
        $titles = array_column($rows, 'title');
        $this->assertNotContains('Mail diagnostic', $titles);
        $this->assertContains('System diagnostic', $titles);
        $this->assertContains('No destination', $titles);
    }
}
