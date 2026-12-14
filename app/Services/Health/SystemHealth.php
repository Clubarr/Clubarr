<?php

namespace App\Services\Health;

use App\Jobs\QueueNames;
use App\Models\MediaServer;
use App\Services\Backups;
use App\Services\Jobs\QueueCounts;
use App\Services\SiteSettings;
use App\Services\UpdateCheck;
use Illuminate\Database\Migrations\Migrator;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * How Clubarr is doing, in one place: the database, the queue workers, the
 * scheduler, the media servers (checks and the last sync), the other
 * outside services, failed jobs and backups. Every part has a status
 * ("ok", "warn", "fail" or "off") and the facts behind it; the whole has the
 * worst status of its parts, except that an outside service or a media
 * server failing makes it "warn" (Clubarr itself still works).
 *
 * The shape (schema 1) is stable: clubarr:health prints it, admins read it
 * at /admin/system/health, the API gives a summary at /api/v1/health, and
 * Phase 3's Admin Control Center is built on it. Nothing secret is in it.
 * Phase 3 added, without changing anything that was there: the "disk"
 * component, "update" (the newest release known), and the backup schedule
 * and second folder under "backups". Readers ignore what they don't know.
 */
final class SystemHealth
{
    public const SCHEMA = 1;

    /** Seconds after which a queue worker or the scheduler that should beat every minute counts as stopped. */
    public const STALE = 300;

    private const ORDER = ['ok' => 0, 'off' => 0, 'warn' => 1, 'fail' => 2];

    /** The queue workers the container runs (docker/supervisord.conf), by the queues they take. */
    public const WORKERS = [QueueNames::CRITICAL.','.QueueNames::DEFAULT, QueueNames::BULK];

    /** @return array<string, mixed> */
    public function snapshot(): array
    {
        $components = [
            'database' => $this->safely(fn () => $this->database()),
            'queue' => $this->safely(fn () => $this->queue()),
            'scheduler' => $this->safely(fn () => $this->scheduler()),
            'media_servers' => $this->safely(fn () => $this->mediaServers()),
            'integrations' => $this->safely(fn () => $this->integrations()),
            'backups' => $this->safely(fn () => $this->backups()),
            'disk' => $this->safely(fn () => $this->disk()),
        ];
        $worst = 'ok';
        foreach ($components as $name => $part) {
            $status = in_array($name, ['media_servers', 'integrations'], true) && $part['status'] === 'fail' ? 'warn' : $part['status'];
            $worst = self::ORDER[$status] > self::ORDER[$worst] ? $status : $worst;
        }

        return ['schema' => self::SCHEMA, 'status' => $worst, 'version' => (string) config('clubarr.version'), 'checked_at' => now()->toIso8601String(),
            'update' => $this->update(), 'components' => $components];
    }

    /** @return array<string, mixed> */
    private function database(): array
    {
        $start = microtime(true);
        DB::select('select 1');
        $latency = round((microtime(true) - $start) * 1000, 1);
        $driver = DB::getDriverName();
        $facts = ['driver' => $driver, 'latency_ms' => $latency];
        if ($driver === 'sqlite' && ($path = Backups::databasePath()) !== null) {
            $facts['journal_mode'] = strtolower((string) DB::selectOne('PRAGMA journal_mode')->journal_mode);
            $facts['size_bytes'] = is_file($path) ? (int) filesize($path) : null;
            $facts['wal_bytes'] = is_file($path.'-wal') ? (int) filesize($path.'-wal') : 0;
        }
        $migrator = app(Migrator::class);
        $ran = $migrator->repositoryExists() ? $migrator->getRepository()->getRan() : [];
        $files = $migrator->getMigrationFiles([database_path('migrations'), ...$migrator->paths()]);
        $facts['migrations_pending'] = count(array_diff(array_keys($files), $ran));

        return ['status' => $facts['migrations_pending'] > 0 || $latency > 1000 ? 'warn' : 'ok'] + $facts;
    }

    /** @return array<string, mixed> */
    private function queue(): array
    {
        $now = now()->getTimestamp();
        if (config('queue.default') !== 'database') {
            return ['status' => 'off', 'connection' => (string) config('queue.default')];
        }
        $counts = QueueCounts::current($now);
        $pending = array_map(fn (array $row) => $row['waiting'], $counts);
        $delayed = array_map(fn (array $row) => $row['delayed'], $counts);
        // Preserve the existing oldest-wait check for any custom/plugin queue as well.
        $oldest = DB::table('jobs')->whereNull('reserved_at')->where('available_at', '<=', $now)->min('available_at');
        $workers = [];
        $stopped = 0;
        foreach (self::WORKERS as $queues) {
            $at = Heartbeats::last('queue:'.$queues);
            $running = $at !== null && $at > $now - self::STALE;
            $stopped += $running ? 0 : 1;
            $workers[] = ['queues' => explode(',', $queues), 'last_seen_at' => $this->time($at), 'running' => $running];
        }
        $failed = DB::table('failed_jobs')->where('failed_at', '>=', now()->subDay())->count();
        $waiting = $oldest === null ? 0 : $now - (int) $oldest;
        $status = $stopped > 0 ? 'fail' : ($failed > 0 || $waiting > 600 ? 'warn' : 'ok');

        return ['status' => $status, 'workers' => $workers, 'pending' => $pending, 'delayed' => $delayed, 'oldest_waiting_seconds' => $waiting,
            'failed_last_24h' => $failed, 'failed_total' => DB::table('failed_jobs')->count()];
    }

    /** @return array<string, mixed> */
    public function scheduler(): array
    {
        $at = Heartbeats::last('scheduler');
        $age = $at === null ? null : now()->getTimestamp() - $at;

        $setup = (int) app(SiteSettings::class)->get('internal_setup_completed_at');
        $elapsed = now()->getTimestamp() - $setup;
        $initializing = $at === null && $setup > 0 && $elapsed >= 0 && $elapsed < 120;

        // Preserve schema 1: off means not assessed yet while initializing, not healthy.
        return ['status' => $initializing ? 'off' : ($age !== null && $age <= self::STALE ? 'ok' : 'fail'),
            'last_run_at' => $this->time($at), 'age_seconds' => $age, 'initializing' => $initializing];
    }

    /** @return array<string, mixed> */
    private function mediaServers(): array
    {
        $rows = MediaServer::query()->orderBy('name')->get(['id', 'name', 'type', 'is_enabled', 'last_checked_at', 'last_error'])
            ->map(function (MediaServer $server) {
                $checked = $server->last_checked_at;
                $status = ! $server->is_enabled ? 'off' : ($server->last_error !== null ? 'fail'
                    : ($checked === null || $checked->lt(now()->subMinutes(15)) ? 'warn' : 'ok'));

                return ['id' => $server->id, 'name' => $server->name, 'type' => $server->type->value, 'status' => $status,
                    'last_checked_at' => $checked?->toIso8601String(), 'last_synced_at' => $this->time(Heartbeats::last('sync:'.$server->id)),
                    'last_error' => $server->last_error === null ? null : mb_substr((string) $server->last_error, 0, 300)];
            })->all();

        return ['status' => $this->worst(array_column($rows, 'status')), 'servers' => $rows];
    }

    /** @return array<string, mixed> */
    private function integrations(): array
    {
        $rows = array_map(fn (array $row) => ['last_success_at' => $this->time($row['last_success_at']), 'last_failure_at' => $this->time($row['last_failure_at'])] + $row,
            IntegrationHealth::all());

        return ['status' => $this->worst(array_column($rows, 'status')), 'services' => $rows];
    }

    /** @return array<string, mixed> */
    public function backups(): array
    {
        if (! Backups::supported()) {
            return ['status' => 'off', 'reason' => 'Not SQLite: back up the database with its own tools.'];
        }
        $list = Backups::list();
        $newest = $list[0]['time'] ?? null;
        $age = $newest === null ? null : now()->getTimestamp() - $newest;

        $awaitingFirst = $newest === null && Backups::awaitingFirst();
        $schedule = (string) app(SiteSettings::class)->get('backup_schedule');

        return ['status' => $schedule === 'off' || $awaitingFirst ? 'off' : ($age !== null && $age <= 48 * 3600 ? 'ok' : 'warn'),
            'awaiting_first' => $awaitingFirst, 'newest_at' => $this->time($newest), 'age_hours' => $age === null ? null : intdiv($age, 3600),
            'count' => count($list), 'total_bytes' => array_sum(array_column($list, 'size')),
            'before_update' => count(array_filter($list, fn (array $b) => str_starts_with($b['name'], 'clubarr-before-update-'))),
            'schedule' => $schedule, 'keep' => Backups::keep(),
            'mirror' => app(SiteSettings::class)->get('backup_mirror_path') === '' ? 'off' : (Backups::last()['mirror'] ?? 'pending')];
    }

    /** @return array<string, mixed> free space where the database and backups are (/config in the container) */
    private function disk(): array
    {
        $path = Backups::databasePath() !== null ? dirname((string) Backups::databasePath()) : storage_path();
        $free = @disk_free_space($path);
        $total = @disk_total_space($path);
        if ($free === false || $total === false || $total <= 0) {
            return ['status' => 'off', 'path' => $path];
        }
        $ratio = $free / $total;
        $status = $free < 500 * 1024 ** 2 || $ratio < 0.02 ? 'fail' : ($free < 2 * 1024 ** 3 || $ratio < 0.10 ? 'warn' : 'ok');
        $backups = Backups::supported() ? array_sum(array_column(Backups::list(), 'size')) : null;

        return ['status' => $status, 'path' => $path, 'free_bytes' => (int) $free, 'total_bytes' => (int) $total,
            'used_percent' => round((1 - $ratio) * 100, 1), 'backups_bytes' => $backups];
    }

    /** @return array<string, mixed> */
    private function update(): array
    {
        try {
            $settings = app(SiteSettings::class);
            $available = UpdateCheck::available();

            return ['current' => (string) config('clubarr.version'), 'latest' => (string) $settings->get('internal_latest_version') ?: null,
                'available' => $available !== null, 'url' => $available['url'] ?? null, 'checking' => $settings->get('update_check') !== '0'];
        } catch (Throwable) {
            return ['current' => (string) config('clubarr.version'), 'latest' => null, 'available' => false, 'url' => null, 'checking' => false];
        }
    }

    /**
     * @param  callable(): array<string, mixed>  $part
     * @return array<string, mixed>
     */
    private function safely(callable $part): array
    {
        try {
            return $part();
        } catch (Throwable $e) {
            return ['status' => 'fail', 'error' => class_basename($e)];
        }
    }

    /** @param list<string> $statuses */
    private function worst(array $statuses): string
    {
        $statuses = array_values(array_filter($statuses, fn (string $s) => $s !== 'off'));
        if ($statuses === []) {
            return 'ok';
        }
        usort($statuses, fn ($a, $b) => self::ORDER[$b] <=> self::ORDER[$a]);

        return $statuses[0];
    }

    private function time(?int $at): ?string
    {
        return $at === null ? null : now()->setTimestamp($at)->toIso8601String();
    }
}
