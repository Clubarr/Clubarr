<?php

namespace Tests\Feature\Analytics;

use App\MediaServers\Contracts\ControlsSessions;
use App\MediaServers\Drivers\SiloDriver;
use App\MediaServers\MediaServerException;
use App\Models\MediaServer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SiloSessionControlTest extends TestCase
{
    use RefreshDatabase;

    private function driver(bool $enabled): SiloDriver
    {
        $server = MediaServer::create(['name' => 'Silo', 'type' => 'silo', 'url' => 'http://silo.local', 'api_key' => 'k', 'settings' => ['silo_session_control' => $enabled]]);

        return new SiloDriver($server);
    }

    private function capability(): array
    {
        return ['available' => true, 'actions' => ['terminate'], 'terminate_revokes_authority' => true];
    }

    public function test_runtime_handle_and_durable_termination_receipt(): void
    {
        $driver = $this->driver(true);
        $this->assertInstanceOf(ControlsSessions::class, $driver);
        Http::preventStrayRequests()->fake([
            'silo.local/api/v2/admin/sessions/capabilities' => Http::response(['available' => true]),
            'silo.local/api/v2/admin/sessions?*' => Http::response(['items' => [['session_id' => 'sess-1', 'user_id' => '5', 'username' => 'anna', 'is_paused' => false]], 'page' => ['has_more' => false]]),
            'silo.local/api/v2/admin/sessions/command-capabilities' => Http::response($this->capability()),
            'silo.local/api/v2/admin/sessions/sess-1/terminate' => Http::response(['session_id' => 'sess-1', 'authority_revoked' => true, 'durable_state' => 'stopped', 'client_notified' => false]),
        ]);
        $session = $driver->sessions()[0];
        $this->assertSame('sess-1', $session->controlId);
        $driver->stopSession('sess-1', 'Member stop');
        Http::assertSent(fn (Request $request) => $request->method() === 'POST' && str_ends_with($request->url(), '/sess-1/terminate') && $request['reason'] === 'Member stop');
    }

    public function test_disabled_control_never_calls_remote_endpoint(): void
    {
        $driver = $this->driver(false);
        Http::fake();
        try {
            $driver->stopSession('sess-1', 'Do not send');
            $this->fail('Disabled control must fail closed.');
        } catch (MediaServerException) {
            Http::assertNothingSent();
        }
    }

    public function test_stop_requires_exact_durable_receipt(): void
    {
        $driver = $this->driver(true);
        Http::preventStrayRequests()->fake([
            'silo.local/api/v2/admin/sessions/command-capabilities' => Http::response($this->capability()),
            'silo.local/api/v2/admin/sessions/sess-1/terminate' => Http::response(['session_id' => 'sess-1', 'authority_revoked' => false, 'durable_state' => 'unknown']),
        ]);
        $this->expectException(MediaServerException::class);
        $driver->stopSession('sess-1', 'Member stop');
    }
}
