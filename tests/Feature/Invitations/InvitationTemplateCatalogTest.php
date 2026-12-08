<?php

namespace Tests\Feature\Invitations;

use App\Enums\ServerType;
use App\Models\ApiKey;
use App\Models\Invitation;
use App\Models\Library;
use App\Models\MediaServer;
use App\Models\User;
use App\Services\InvitationTemplateCatalog;
use App\Services\SiteSettings;
use App\Services\Waitlist;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class InvitationTemplateCatalogTest extends TestCase
{
    use RefreshDatabase;

    private MediaServer $server;

    protected function setUp(): void
    {
        parent::setUp();
        app(SiteSettings::class)->set(['admin_2fa_required' => '0']);
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $this->server = MediaServer::create(['type' => ServerType::Silo, 'name' => 'Silo', 'url' => 'http://silo.test', 'api_key' => 'private-server-key', 'is_enabled' => true]);
        Http::fake();
        Notification::fake();
    }

    private function template(string $name, ?array $libraries = null, bool $attach = true): Invitation
    {
        $template = new Invitation(['label' => $name, 'max_uses' => 3, 'access_days' => 90, 'max_streams' => 2, 'request_limit' => 0, 'seerr_access' => true]);
        $template->is_template = true;
        $template->assignCode();
        $template->save();
        if ($attach) {
            $template->mediaServers()->attach($this->server->id, ['library_ids' => $libraries === null ? null : json_encode($libraries)]);
        }

        return $template;
    }

    public function test_catalog_includes_ready_and_incomplete_templates_without_exposing_credentials(): void
    {
        $library = Library::create(['media_server_id' => $this->server->id, 'external_id' => 'films', 'name' => 'Films', 'kind' => 'movie']);
        $ready = $this->template('A ready', ['films']);
        $missing = $this->template('B missing library', ['removed']);
        $this->template('C empty', attach: false);
        $response = $this->studio('/admin/invitations?status=templates', 'Invitations')
            ->assertJsonCount(3, 'props.templates')
            ->assertJsonPath('props.templates.0.id', $ready->id)
            ->assertJsonPath('props.templates.0.ready', true)
            ->assertJsonPath('props.templates.0.defaults.servers.0.libraries.0', $library->id)
            ->assertJsonPath('props.templates.0.servers.0.libraries.0', 'Films')
            ->assertJsonPath('props.templates.0.rules.request_limit', 0)
            ->assertJsonPath('props.templates.1.id', $missing->id)
            ->assertJsonPath('props.templates.1.ready', false)
            ->assertJsonPath('props.templates.1.defaults', null)
            ->assertJsonPath('props.templates.1.servers.0.missing', 1)
            ->assertJsonPath('props.templates.2.ready', false)
            ->assertJsonPath('props.templates.2.defaults', null)
            ->assertJsonPath('props.templateTotals.ready', 1)
            ->assertJsonPath('props.templateTotals.attention', 2);
        $response->assertDontSee($ready->code())->assertDontSee('private-server-key');
        Http::assertNothingSent();
    }

    public function test_invalid_template_cannot_create_links_through_admin_direct_or_bulk_actions(): void
    {
        $template = $this->template('Broken', ['removed']);
        $this->studio('/admin/invitations/'.$template->id.'/details', 'AdminInvitation')->assertJsonPath('props.templateStatus.ready', false);
        $this->post('/admin/invitations/'.$template->id.'/actions', ['action' => 'use-template', 'label' => 'New'])->assertSessionHasErrors('template_id');
        $this->post('/admin/invitations/bulk', ['template_id' => $template->id, 'emails' => 'a@example.com', 'expires' => 7])->assertSessionHasErrors('template_id');
        $this->assertSame(0, Invitation::query()->where('is_template', false)->count());
        Notification::assertNothingSent();

        $this->server->update(['is_enabled' => false]);
        $all = $this->template('Disabled');
        $this->post('/admin/invitations/'.$all->id.'/actions', ['action' => 'use-template'])->assertSessionHasErrors('template_id');
        $this->assertSame(0, Invitation::query()->where('is_template', false)->count());
    }

    public function test_api_refuses_unavailable_templates_without_making_or_mailing_links(): void
    {
        $template = $this->template('Broken', ['removed']);
        /** @var User $admin */
        $admin = auth()->user();
        [, $key] = ApiKey::issue('Billing', true, $admin);
        $this->postJson('/api/v1/invitations', ['template_id' => $template->id, 'email' => 'a@example.com'], ['Authorization' => 'Bearer '.$key])
            ->assertUnprocessable();
        $this->assertSame(0, Invitation::query()->where('is_template', false)->count());
        Notification::assertNothingSent();
        Http::assertNothingSent();
    }

    public function test_waitlist_keeps_entries_waiting_when_selected_libraries_are_missing(): void
    {
        $template = $this->template('Broken', ['removed']);
        $waitlist = app(Waitlist::class);
        $entry = $waitlist->join('Sam', 'sam@example.com');

        $this->assertFalse($waitlist->invite($entry, $template));
        $this->assertSame('waiting', $entry->fresh()->status);
        $this->assertSame(0, Invitation::query()->where('is_template', false)->count());
        Notification::assertNothingSent();
    }

    public function test_subset_readiness_checks_only_the_selected_servers_and_never_accepts_an_empty_subset(): void
    {
        $template = $this->template('Broken', ['removed']);
        $other = MediaServer::create(['type' => ServerType::Emby, 'name' => 'Other', 'url' => 'http://emby.test', 'api_key' => 'k']);
        $template->mediaServers()->attach($other->id);
        $this->assertFalse(InvitationTemplateCatalog::ready($template));
        $this->assertTrue(InvitationTemplateCatalog::ready($template, [$other->id]));
        $this->assertFalse(InvitationTemplateCatalog::ready($template, []));
        $this->assertFalse(InvitationTemplateCatalog::ready($template, [$other->id, 999999]));
    }

    public function test_reuse_preserves_restricted_scope_and_bulk_remains_single_use(): void
    {
        Library::create(['media_server_id' => $this->server->id, 'external_id' => 'films', 'name' => 'Films', 'kind' => 'movie']);
        $template = $this->template('Ready', ['films']);
        $this->post('/admin/invitations/'.$template->id.'/actions', ['action' => 'use-template', 'label' => 'Shared'])->assertSessionHasNoErrors()->assertRedirect();
        $created = Invitation::query()->where('is_template', false)->sole();
        $this->assertSame(3, $created->max_uses);
        $this->assertSame(['films'], $created->libraryIdsFor($created->mediaServers->sole()));

        $this->post('/admin/invitations/bulk', ['template_id' => $template->id, 'emails' => 'a@example.com', 'expires' => 7])->assertSessionHasNoErrors()->assertRedirect();
        $bulk = Invitation::query()->where('label', 'a@example.com')->sole();
        $this->assertSame(1, $bulk->max_uses);
        $this->assertSame(['films'], $bulk->libraryIdsFor($bulk->mediaServers->sole()));
        $this->assertSame(3, $template->fresh()->max_uses);
    }
}
