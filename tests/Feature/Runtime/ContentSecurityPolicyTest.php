<?php

namespace Tests\Feature\Runtime;

use App\Models\User;
use App\Services\SiteSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Only scripts Clubarr wrote run: every inline or own script carries this answer's nonce. */
class ContentSecurityPolicyTest extends TestCase
{
    use RefreshDatabase;

    private function nonceOf(TestResponse $response): string
    {
        $policy = (string) $response->headers->get('Content-Security-Policy');
        preg_match('/script-src ([^;]+)/', $policy, $scripts);
        $this->assertNotEmpty($scripts, $policy);
        $this->assertStringNotContainsString('unsafe-inline', $scripts[1], 'inline scripts without a nonce are allowed');
        $this->assertSame(1, preg_match("/'nonce-([A-Za-z0-9+\\/=_-]{16,})'/", $scripts[1], $nonce), $policy);

        return $nonce[1];
    }

    private function assertEveryScriptCarries(string $nonce, TestResponse $response, string $page): void
    {
        preg_match_all('/<script\b[^>]*>/i', (string) $response->getContent(), $tags);
        foreach ($tags[0] as $tag) {
            if (preg_match('/type="application\/json"/i', $tag)) {
                continue; // data, never run
            }
            $this->assertStringContainsString('nonce="'.$nonce.'"', $tag, $page.': '.$tag);
        }
    }

    public function test_pages_allow_only_their_own_nonced_scripts(): void
    {
        $admin = new User(['name' => 'Admin', 'email' => 'admin@example.com', 'password' => 'Admin-pass-1234']);
        $admin->is_admin = true;
        $admin->save();
        app(SiteSettings::class)->set(['theme' => 'foyer', 'landing_enabled' => '1']);

        $nonces = [];
        foreach (['/login', '/setup', '/'] as $page) {
            $response = $this->get($page);
            if ($response->isRedirect()) {
                continue;
            }
            $nonce = $this->nonceOf($response);
            $this->assertEveryScriptCarries($nonce, $response, $page);
            $nonces[] = $nonce;
        }
        $this->assertNotEmpty($nonces);
        $this->assertSame($nonces, array_values(array_unique($nonces)), 'a nonce is used for one answer only');
    }

    public function test_a_signed_in_member_page_has_nonced_scripts_too(): void
    {
        $admin = new User(['name' => 'Admin', 'email' => 'admin@example.com', 'password' => 'Admin-pass-1234']);
        $admin->is_admin = true;
        $admin->save();
        $member = User::create(['name' => 'Anna', 'email' => 'anna@example.com', 'password' => 'Member-pass-1']);

        $response = $this->actingAs($member)->get('/my-access');
        $response->assertOk();
        $this->assertEveryScriptCarries($this->nonceOf($response), $response, '/my-access');
    }
}
