<?php

namespace App\Console\Commands;

use App\Commerce\Gateways\GatewayAccount;
use App\Commerce\Sandbox\SandboxMatrix;
use App\Services\Audit;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use InvalidArgumentException;

/** Revision 4 §11: run the automatic sandbox matrix against one sandbox account and write the evidence report. */
final class CommerceSandboxMatrix extends Command
{
    protected $signature = 'clubarr:commerce-sandbox-matrix {account : public id of a sandbox gateway account}
        {--currency=DKK} {--return-url=https://example.invalid/sandbox-return}
        {--verify= : fetch a one-time payment created earlier} {--verify-subscription= : fetch a subscription created earlier}';

    protected $description = 'Run the Commerce sandbox matrix (no charge) against a sandbox gateway account and write a report';

    public function handle(SandboxMatrix $matrix): int
    {
        $account = GatewayAccount::query()->where('public_id', (string) $this->argument('account'))->first();
        if ($account === null) {
            $this->error('Unknown gateway account.');

            return self::FAILURE;
        }
        try {
            if (($ref = $this->option('verify')) || ($ref = $this->option('verify-subscription'))) {
                $state = $matrix->verify($account, (string) $ref, (bool) $this->option('verify-subscription'));
                $this->line(json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

                return self::SUCCESS;
            }
            $report = $matrix->run($account, strtoupper((string) $this->option('currency')), (string) $this->option('return-url'));
        } catch (InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        $path = storage_path('app/sandbox-runs/'.now()->format('Ymd-His').'-'.$account->gateway.'.json');
        File::ensureDirectoryExists(dirname($path), 0700);
        File::put($path, json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        Audit::log('commerce.sandbox_matrix.run', $account, ['gateway' => $account->gateway, 'failed' => count(array_filter($report['steps'], fn ($s) => $s['result'] !== 'pass'))]);
        foreach ($report['steps'] as $step) {
            $this->line(sprintf('%-22s %s', $step['step'], strtoupper($step['result'])));
        }
        foreach ($report['manual'] as $line) {
            $this->line('Manual: '.$line);
        }
        $this->info("Report: {$path}");

        return collect($report['steps'])->every(fn ($s) => $s['result'] === 'pass') ? self::SUCCESS : self::FAILURE;
    }
}
