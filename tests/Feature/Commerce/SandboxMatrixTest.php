<?php

namespace Tests\Feature\Commerce;

use App\Commerce\Gateways\FakeGateway;
use App\Commerce\Gateways\GatewayAccount;
use App\Models\AuditLog;
use App\Services\SiteSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/** Revision 4 §11: the automatic sandbox matrix only runs against sandbox accounts and writes an evidence report. */
class SandboxMatrixTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['clubarr.commerce_fake_gateway' => true]);
        app(SiteSettings::class)->set(['commerce_enabled' => '1', 'commerce_currency' => 'DKK']);
        File::deleteDirectory(storage_path('app/sandbox-runs'));
    }

    public function test_a_run_creates_and_fetches_without_charging_and_writes_a_report(): void
    {
        $account = GatewayAccount::query()->create(['gateway' => 'fake', 'environment' => 'sandbox', 'label' => 'T', 'enabled' => true, 'credentials' => [], 'webhook_secret' => 'x', 'merchant_ref' => 'fake-merchant']);
        $this->artisan('clubarr:commerce-sandbox-matrix', ['account' => $account->public_id])
            ->expectsOutputToContain('connection             PASS')->expectsOutputToContain('one_time_checkout      PASS')
            ->expectsOutputToContain('subscription_checkout  PASS')->expectsOutputToContain('Manual: One-time')->assertSuccessful();

        $report = json_decode(File::get(File::files(storage_path('app/sandbox-runs'))[0]->getPathname()), true);
        $this->assertSame(['fake', 'sandbox'], [$report['gateway'], $report['mode']]);
        $ref = $report['steps'][1]['details']['provider_ref'];
        $this->assertNotSame('succeeded', $report['steps'][1]['details']['status'], 'nothing was paid');
        $this->assertTrue(AuditLog::query()->where('action', 'commerce.sandbox_matrix.run')->exists());

        FakeGateway::complete($ref, 'succeeded'); // a person paid with a sandbox buyer
        $this->artisan('clubarr:commerce-sandbox-matrix', ['account' => $account->public_id, '--verify' => $ref])->expectsOutputToContain('"status": "succeeded"')->assertSuccessful();
    }

    public function test_it_refuses_anything_but_a_sandbox_account(): void
    {
        $live = GatewayAccount::query()->create(['gateway' => 'fake', 'environment' => 'live', 'label' => 'L', 'enabled' => true, 'credentials' => [], 'webhook_secret' => 'x']);
        $this->artisan('clubarr:commerce-sandbox-matrix', ['account' => $live->public_id])->expectsOutputToContain('only against an enabled sandbox account')->assertFailed();
        $this->artisan('clubarr:commerce-sandbox-matrix', ['account' => 'nope'])->assertFailed();
        $this->assertFalse(File::isDirectory(storage_path('app/sandbox-runs')) && File::files(storage_path('app/sandbox-runs')) !== []);
    }
}
