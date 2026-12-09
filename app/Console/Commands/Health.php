<?php

namespace App\Console\Commands;

use App\Services\Health\SystemHealth;
use Illuminate\Console\Command;

/** How Clubarr is doing (SystemHealth): a table, or JSON with --json. Exits 1 when something fails. */
class Health extends Command
{
    protected $signature = 'clubarr:health {--json : The whole snapshot as JSON}';

    protected $description = 'Show the health of the database, queue, scheduler, servers, integrations and backups';

    public function handle(SystemHealth $health): int
    {
        $snapshot = $health->snapshot();
        if ($this->option('json')) {
            $this->line((string) json_encode($snapshot, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        } else {
            $this->line('Clubarr '.$snapshot['version'].': '.$snapshot['status']);
            $this->table(['Part', 'Status', 'Detail'], array_map(fn (string $name, array $part) => [
                $name, $part['status'], $this->detail($name, $part),
            ], array_keys($snapshot['components']), $snapshot['components']));
        }

        return $snapshot['status'] === 'fail' ? self::FAILURE : self::SUCCESS;
    }

    /** @param array<string, mixed> $part */
    private function detail(string $name, array $part): string
    {
        return match (true) {
            isset($part['error']) => 'could not be read: '.$part['error'],
            $name === 'database' => $part['driver'].', '.$part['latency_ms'].' ms'.(isset($part['journal_mode']) ? ', '.$part['journal_mode'] : ''),
            $name === 'queue' && isset($part['workers']) => implode(', ', array_map(fn (array $w) => implode('+', $w['queues']).($w['running'] ? ' running' : ' stopped'), $part['workers']))
                .'; waiting '.array_sum($part['pending']).', failed (24 h) '.$part['failed_last_24h'],
            $name === 'scheduler' && ($part['initializing'] ?? false) => 'initializing; waiting for the first heartbeat',
            $name === 'backups' && ($part['awaiting_first'] ?? false) => 'awaiting first scheduled backup',
            $name === 'scheduler' => $part['age_seconds'] === null ? 'never seen' : 'last ran '.$part['age_seconds'].' s ago',
            $name === 'media_servers' => count($part['servers']).' server(s)',
            $name === 'integrations' => count($part['services']).' service(s)',
            $name === 'backups' && isset($part['count']) => $part['count'].' backup(s), newest '.($part['age_hours'] === null ? 'none' : $part['age_hours'].' h ago'),
            default => (string) ($part['reason'] ?? $part['connection'] ?? ''),
        };
    }
}
