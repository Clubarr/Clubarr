<?php

namespace Tests\Feature\Commerce;

use App\Commerce\Orders\ConsentVersions;
use App\Models\AuditLog;
use App\Models\SitePage;
use App\Models\StaffRole;
use App\Models\User;
use App\Services\SiteSettings;
use App\Support\Permission;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CommerceLegalSettingsTest extends TestCase
{
    use RefreshDatabase;

    private array $selection;

    protected function setUp(): void
    {
        parent::setUp();
        app(SiteSettings::class)->set(['admin_2fa_required' => '0', 'commerce_enabled' => '1']);
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        foreach (ConsentVersions::DOCUMENTS as $document) {
            $page = SitePage::query()->create(['title' => $document, 'slug' => $document, 'body' => 'Version one', 'published' => true]);
            $this->selection[$document] = $page->id;
        }
    }

    public function test_admin_selects_published_documents_with_recent_authentication(): void
    {
        $url = '/admin/commerce/settings/legal';
        $this->get($url)->assertOk()->assertInertia(fn ($page) => $page->component('CommerceLegal')->has('pages', 3));
        $this->postJson($url, $this->selection)->assertStatus(423);
        $this->withSession(['clubarr.reauthenticated_at' => now()->getTimestamp()])
            ->post($url, $this->selection)->assertSessionHasNoErrors();
        $this->assertSame((string) $this->selection['terms'], app(SiteSettings::class)->get('commerce_legal_terms_page'));
        $this->assertCount(3, app(ConsentVersions::class)->current());
        $this->assertTrue(AuditLog::query()->where('action', 'commerce.legal_pages.changed')->exists());
    }

    public function test_unpublished_and_missing_documents_are_refused(): void
    {
        $url = '/admin/commerce/settings/legal';
        SitePage::query()->whereKey($this->selection['terms'])->update(['published' => false]);
        $this->withSession(['clubarr.reauthenticated_at' => now()->getTimestamp()])
            ->post($url, $this->selection)->assertSessionHasErrors('terms');
        $this->assertNull(app(SiteSettings::class)->get('commerce_legal_terms_page', null) ?: null);
        $this->post($url, [])->assertSessionHasErrors(['terms', 'refund', 'privacy']);
    }

    public function test_view_only_staff_cannot_read_or_change_legal_settings(): void
    {
        StaffRole::query()->forceCreate(['key' => 'commerce-reader', 'name' => 'Reader', 'permissions' => [Permission::COMMERCE_VIEW]]);
        $this->actingAs(User::factory()->create(['is_admin' => true, 'admin_role' => 'commerce-reader']));
        $this->get('/admin/commerce/settings/legal')->assertForbidden();
        $this->postJson('/admin/commerce/settings/legal', $this->selection)->assertForbidden();
    }
}
