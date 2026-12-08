<?php

namespace Tests\Feature\Admin;

use App\Models\User;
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
}
