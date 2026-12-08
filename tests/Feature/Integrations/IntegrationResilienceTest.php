<?php

namespace Tests\Feature\Integrations;

use App\Integrations\IntegrationUnavailable;
use App\MediaServers\MediaServerException;
use App\MediaServers\ServerHttp;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Tests\TestCase;

class IntegrationResilienceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['cache.default' => 'array', 'clubarr.integration_resilience' => true]);
        Sleep::fake();
        Http::preventStrayRequests();
    }

    private function client(string $url = 'http://media.test:8096'): ServerHttp
    {
        return new ServerHttp($url, ['X-Emby-Token' => 'test-key'], 'Media');
    }

    private function failRead(ServerHttp $client, ?int $status): void
    {
        try {
            $client->json('GET', '/System/Info');
            $this->fail('Expected remote failure.');
        } catch (MediaServerException $error) {
            $this->assertNotInstanceOf(IntegrationUnavailable::class, $error);
            $this->assertSame($status, $error->status);
        }
    }

    private function blocked(ServerHttp $client, int $seconds): void
    {
        try {
            $client->json('GET', '/System/Info');
            $this->fail('Expected local cooldown.');
        } catch (IntegrationUnavailable $error) {
            $this->assertSame($seconds, $error->retryAfter);
            $this->assertNull($error->status);
        }
    }

    public function test_three_failed_logical_reads_open_the_circuit_then_one_read_recovers_it(): void
    {
        Http::fake(['media.test:8096/*' => Http::sequence()->push('', 500)->push('', 500)->push('', 500)->push(['Version' => '1'])->push(['Version' => '1'])]);
        for ($i = 0; $i < 3; $i++) {
            $this->failRead($this->client(), 500);
        }
        $this->blocked($this->client(), 30);
        Http::assertSentCount(3);

        $this->travel(30)->seconds();
        $this->assertSame(['Version' => '1'], $this->client()->json('GET', '/System/Info'));
        $this->assertSame(['Version' => '1'], $this->client()->json('GET', '/System/Info'));
        Http::assertSentCount(5);
    }

    public function test_failed_recovery_doubles_the_cooldown_without_repeating_the_probe(): void
    {
        Http::fake(['media.test:8096/*' => Http::sequence()->push('', 500)->push('', 500)->push('', 500)->push('', 503)]);
        for ($i = 0; $i < 3; $i++) {
            $this->failRead($this->client(), 500);
        }
        $this->travel(30)->seconds();
        $this->failRead($this->client(), 503);
        $this->blocked($this->client(), 60);
        Http::assertSentCount(4);
    }

    public function test_retry_after_is_shared_across_calls_but_not_across_different_ports(): void
    {
        Http::fake([
            'media.test:8096/*' => Http::sequence()->push('', 429, ['Retry-After' => '120'])->push(['Version' => '1']),
            'media.test:8097/*' => Http::response(['Version' => '2']),
        ]);
        $this->failRead($this->client(), 429);
        $this->blocked($this->client(), 120);
        $this->assertSame(['Version' => '2'], $this->client('http://media.test:8097')->json('GET', '/System/Info'));
        Http::assertSentCount(2);
        Sleep::assertNeverSlept();

        $this->travel(120)->seconds();
        $this->assertSame(['Version' => '1'], $this->client()->json('GET', '/System/Info'));
    }

    public function test_writes_and_mutating_gets_are_not_blocked_or_repeated(): void
    {
        Http::fake(['media.test:8096/*' => Http::sequence()->push('', 429)->push('', 503)->push('', 503)]);
        $this->failRead($this->client(), 429);
        foreach (['POST', 'GET'] as $method) {
            try {
                $this->client()->send($method, '/action', retryRead: false);
                $this->fail('Expected remote failure.');
            } catch (MediaServerException $error) {
                $this->assertSame(503, $error->status);
            }
        }
        Http::assertSentCount(3);
        Sleep::assertNeverSlept();
    }

    public function test_authentication_and_missing_resource_responses_do_not_open_a_circuit(): void
    {
        Http::fake(['media.test:8096/*' => Http::sequence()->push('', 401)->push('', 403)->push('', 404)->push(['Version' => '1'])]);
        foreach ([401, 403, 404] as $status) {
            $this->failRead($this->client(), $status);
        }
        $this->assertSame(['Version' => '1'], $this->client()->json('GET', '/System/Info'));
        Http::assertSentCount(4);
    }

    public function test_disabled_feature_keeps_the_existing_retry_contract(): void
    {
        config(['clubarr.integration_resilience' => false]);
        Http::fake(['media.test:8096/*' => Http::sequence()->push('', 429, ['Retry-After' => '120'])->push(['Version' => '1'])]);

        $this->assertSame(['Version' => '1'], $this->client()->json('GET', '/System/Info'));
        Http::assertSentCount(2);
    }

    public function test_a_successful_read_resets_the_failure_streak(): void
    {
        Http::fake(['media.test:8096/*' => Http::sequence()->push('', 500)->push('', 500)->push(['Version' => '1'])->push('', 500)->push('', 500)->push(['Version' => '1'])]);
        for ($i = 0; $i < 2; $i++) {
            $this->failRead($this->client(), 500);
        }
        $this->assertSame(['Version' => '1'], $this->client()->json('GET', '/System/Info'));
        for ($i = 0; $i < 2; $i++) {
            $this->failRead($this->client(), 500);
        }
        $this->assertSame(['Version' => '1'], $this->client()->json('GET', '/System/Info'));
        Http::assertSentCount(6);
    }

    public function test_a_second_read_cannot_enter_while_the_recovery_probe_is_running(): void
    {
        $calls = 0;
        Http::fake(function (Request $request) use (&$calls) {
            $calls++;
            if ($calls <= 3) {
                return Http::response('', 500);
            }
            $this->blocked($this->client(), 60);

            return Http::response(['Version' => '1']);
        });
        for ($i = 0; $i < 3; $i++) {
            $this->failRead($this->client(), 500);
        }
        $this->travel(30)->seconds();
        $this->assertSame(['Version' => '1'], $this->client()->json('GET', '/System/Info'));
        $this->assertSame(4, $calls);
    }
}
