<?php

namespace Tests\Feature\Commerce;

use App\Models\AuditLog;
use App\Models\SitePage;
use App\Models\StaffRole;
use App\Models\User;
use App\Services\SiteSettings;
use App\Support\Permission;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LegalStarterDraftsTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/admin/commerce/settings/legal/drafts';

    protected function setUp(): void
    {
        parent::setUp();
        app(SiteSettings::class)->set(['admin_2fa_required' => '0', 'commerce_enabled' => '1']);
        $this->actingAs(User::factory()->create(['is_admin' => true]));
    }

    public function test_creation_is_reauthenticated_unpublished_idempotent_and_does_not_change_selection(): void
    {
        $this->postJson(self::URL)->assertStatus(423);
        $this->assertDatabaseCount('site_pages', 0);
        $this->withSession(['clubarr.reauthenticated_at' => now()->getTimestamp()])
            ->post(self::URL)->assertSessionHasNoErrors();
        $this->assertDatabaseCount('site_pages', 3);
        $this->assertDatabaseHas('site_pages', ['slug' => 'commerce-terms', 'published' => false, 'in_menu' => false]);
        $this->assertDatabaseHas('site_pages', ['slug' => 'commerce-refund', 'published' => false, 'in_menu' => false]);
        $this->assertDatabaseHas('site_pages', ['slug' => 'commerce-privacy', 'published' => false, 'in_menu' => false]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'commerce.legal_drafts.created']);
        $this->assertFalse((bool) app(SiteSettings::class)->get('commerce_legal_terms_page'));
        $this->post(self::URL)->assertSessionHasNoErrors();
        $this->assertDatabaseCount('site_pages', 3);
        $this->get('/admin/commerce/settings/legal')->assertInertia(fn ($page) => $page->component('CommerceLegal')
            ->has('pages', 0)->has('starterPages', 3)->where('canCreateDrafts', true));
    }

    public function test_existing_pages_and_published_selection_are_never_overwritten(): void
    {
        $page = SitePage::query()->create(['slug' => 'commerce-terms', 'title' => 'Existing terms', 'body' => 'Existing content', 'published' => true]);
        app(SiteSettings::class)->set(['commerce_legal_terms_page' => (string) $page->id]);
        $this->withSession(['clubarr.reauthenticated_at' => now()->getTimestamp()])
            ->post(self::URL)->assertSessionHasNoErrors();
        $this->assertSame('Existing content', $page->fresh()->body);
        $this->assertTrue($page->fresh()->published);
        $this->assertSame((string) $page->id, app(SiteSettings::class)->get('commerce_legal_terms_page'));
        $this->assertDatabaseCount('site_pages', 3);
    }

    public function test_commerce_settings_permission_alone_cannot_create_website_pages(): void
    {
        StaffRole::query()->forceCreate(['key' => 'commerce-editor', 'name' => 'Commerce editor', 'permissions' => [Permission::COMMERCE_GATEWAYS]]);
        $this->actingAs(User::factory()->create(['is_admin' => true, 'admin_role' => 'commerce-editor']))
            ->withSession(['clubarr.reauthenticated_at' => now()->getTimestamp()])
            ->postJson(self::URL)->assertForbidden();
        $this->assertDatabaseCount('site_pages', 0);
    }
}
