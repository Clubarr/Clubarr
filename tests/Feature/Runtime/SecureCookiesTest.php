<?php

namespace Tests\Feature\Runtime;

use App\Http\Middleware\SecureCookiesBehindProxies;
use App\Models\User;
use App\Services\Checks;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Secure cookies over https without breaking http on the LAN, and an ignored proxy is noticed. */
class SecureCookiesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $admin = new User(['name' => 'Admin', 'email' => 'admin@example.com', 'password' => 'Admin-pass-1234']);
        $admin->is_admin = true;
        $admin->save();
    }

    private function sessionCookieIsSecure(TestResponse $response): bool
    {
        foreach ($response->headers->getCookies() as $cookie) {
            if ($cookie->getName() === config('session.cookie')) {
                return $cookie->isSecure();
            }
        }
        $this->fail('No session cookie');
    }

    public function test_cookies_are_secure_over_https_and_not_over_plain_http_when_nothing_is_set(): void
    {
        config(['session.secure' => null]);
        $this->assertTrue($this->sessionCookieIsSecure($this->get('https://club.example.com/login')));

        config(['session.secure' => null]);
        $this->assertFalse($this->sessionCookieIsSecure($this->get('http://192.168.1.10:8080/login')));
    }

    public function test_an_explicit_setting_wins(): void
    {
        config(['session.secure' => false]);
        $this->assertFalse($this->sessionCookieIsSecure($this->get('https://club.example.com/login')));
        config(['session.secure' => true]);
        $this->assertTrue($this->sessionCookieIsSecure($this->get('http://192.168.1.10:8080/login')));
    }

    public function test_forwarded_headers_from_a_proxy_that_is_not_trusted_show_under_checks(): void
    {
        $this->get('/login')->assertOk();
        $this->assertNull(Cache::get(SecureCookiesBehindProxies::UNTRUSTED));

        $this->withServerVariables(['REMOTE_ADDR' => '172.18.0.5'])
            ->withHeaders(['X-Forwarded-For' => '203.0.113.7', 'X-Forwarded-Proto' => 'https'])->get('/login')->assertOk();

        $titles = array_column(app(Checks::class)->all(), 'title');
        $this->assertContains('A reverse proxy is not trusted', $titles);
        $row = collect(app(Checks::class)->all())->firstWhere('title', 'A reverse proxy is not trusted');
        $this->assertStringContainsString('172.18.0.5', $row['detail']);
    }
}
