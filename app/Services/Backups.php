<?php

namespace App\Services;

use App\Plugins\Plugins;
use Illuminate\Database\Migrations\Migrator;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use PDO;
use RuntimeException;
use Throwable;

/**
 * Backups of Clubarr's database (SQLite, the default).
 *
 * - Automatic: every night a copy in /config/backups; the newest 7 are kept.
 *   Same installation, so the same encryption key.
 * - Download: the database and the encryption key in one file, encrypted
 *   with a password the admin chooses (AES-256-GCM, key from PBKDF2-SHA256).
 *   The password is never stored; without it the file can't be read.
 *
 * Restoring puts a copy of the current database next to the backups first.
 * A backup from another installation has its secrets (server keys, 2FA
 * secrets, settings) decrypted with its own key and encrypted again with
 * this one, so no key has to be moved and nothing restarted.
 */
class Backups
{
    public const KEEP = 7;

    private const MAGIC = "CLUBARR-BACKUP-1\n";

    private const ITERATIONS = 600000;

    /** Encrypted columns: [table, column] (see the models' "encrypted" casts and SiteSettings::SECRET). */
    private const ENCRYPTED = [
        'media_servers' => ['api_key', 'request_settings'],
        'server_accounts' => ['claim_url'],
        'users' => ['app_authentication_secret', 'app_authentication_recovery_codes'],
        'invitations' => ['reminder_link', 'pending_code', 'code_secret', 'pending_email'],
        'sent_mails' => ['html', 'text'],
        'plugins' => ['config'],
        'commerce_gateway_accounts' => ['credentials', 'webhook_secret', 'previous_webhook_secret'],
        'commerce_webhook_events' => ['payload'],
        'commerce_billing_profiles' => ['name', 'company', 'address', 'vat_id'],
        'commerce_orders' => ['billing_snapshot'],
        'commerce_order_items' => ['recipient_email'],
        'commerce_invoices' => ['buyer_snapshot'],
        'commerce_credit_notes' => ['buyer_snapshot'],
        'commerce_subscriptions' => ['cancel_comment'],
    ];

    private const REQUIRED_TABLES = ['users', 'settings', 'media_servers', 'invitations', 'migrations'];

    public static function supported(): bool
    {
        return DB::getDriverName() === 'sqlite' && self::databasePath() !== null;
    }

    public static function databasePath(): ?string
    {
        $path = (string) config('database.connections.sqlite.database');

        return $path !== '' && $path !== ':memory:' ? $path : null;
    }

    public static function directory(): string
    {
        $dir = (string) (config('clubarr.backup_path') ?: dirname((string) self::databasePath()).'/backups');
        if (! is_dir($dir)) {
            @mkdir($dir, 0700, true);
        }

        return $dir;
    }

    /** @return list<array{name: string, size: int, time: int}> the automatic backups, newest first */
    public static function list(): array
    {
        $files = glob(self::directory().'/clubarr-*.sqlite') ?: [];
        $rows = array_map(fn ($f) => ['name' => basename($f), 'size' => (int) filesize($f), 'time' => (int) filemtime($f)], $files);
        usort($rows, fn ($a, $b) => [$b['time'], $b['name']] <=> [$a['time'], $a['name']]);

        return $rows;
    }

    /** A consistent copy of the database, made while it is in use. */
    public function snapshot(string $to): void
    {
        $this->assertSupported();
        @unlink($to);
        DB::statement('VACUUM INTO ?', [$to]);
        @chmod($to, 0600);
    }

    /** The scheduled copy; older ones beyond the number kept are removed, and it is copied to the second folder. Returns its file name. */
    public function automatic(): string
    {
        $name = 'clubarr-'.now()->format('Y-m-d-His').'.sqlite';
        $this->snapshot(self::directory().'/'.$name);
        foreach (array_slice(self::list(), self::keep()) as $old) {
            @unlink(self::directory().'/'.$old['name']);
        }
        $mirror = $this->mirror($name);
        app(SiteSettings::class)->set(['internal_backup_last' => json_encode([
            'at' => now()->getTimestamp(), 'name' => $name, 'mirror' => $mirror,
        ])]);

        return $name;
    }

    /** How many automatic copies are kept (Backups → Schedule; 7 by default). */
    public static function keep(): int
    {
        return max(1, min(90, (int) app(SiteSettings::class)->get('backup_keep', (string) self::KEEP)));
    }

    /** @return array{at: ?int, name: ?string, mirror: ?string} the last scheduled or manual copy and how its second copy went ("ok", "off" or an error) */
    public static function last(): array
    {
        $last = json_decode((string) app(SiteSettings::class)->get('internal_backup_last'), true);

        return ['at' => is_array($last) ? ($last['at'] ?? null) : null, 'name' => is_array($last) ? ($last['name'] ?? null) : null,
            'mirror' => is_array($last) ? ($last['mirror'] ?? null) : null];
    }

    /**
     * Is a scheduled copy due? Every 6 or 12 hours since the last one, or
     * daily or weekly once the time of day has come.
     */
    public static function due(): bool
    {
        $settings = app(SiteSettings::class);
        $schedule = (string) $settings->get('backup_schedule');

        return self::dueAt($schedule, self::anchor(), now());
    }

    /** Read-only first-copy grace; never reset the schedule or hide missing previous copies. */
    public static function awaitingFirst(): bool
    {
        $settings = app(SiteSettings::class);
        $schedule = (string) $settings->get('backup_schedule');
        $since = (int) $settings->get('internal_backup_since', $settings->get('internal_setup_completed_at', '0'));
        if (! in_array($schedule, ['6h', '12h', 'daily', 'weekly'], true) || self::last()['at'] !== null || $since <= 0 || $since > now()->getTimestamp()) {
            return false;
        }

        // Calculate the first slot from the original anchor, not today's slot:
        // an overdue first backup must stay overdue even after midnight.
        $first = now()->setTimestamp($since);
        if (in_array($schedule, ['6h', '12h'], true)) {
            $first->addHours((int) $schedule)->subMinutes(5);
        } else {
            [$hour, $minute] = array_map('intval', explode(':', preg_match('/^\d{2}:\d{2}$/', (string) $settings->get('backup_time')) ? (string) $settings->get('backup_time') : '03:41'));
            $earliest = $schedule === 'weekly' ? $since + 6 * 86400 : $since + 1;
            $first->setTimestamp($earliest)->setTime($hour, $minute);
            if ($first->getTimestamp() < $earliest) {
                $first->addDay();
            }
        }

        // Scheduler checks every ten minutes; allow one polling interval.
        return now()->lt($first->addMinutes(10));
    }

    private static function dueAt(string $schedule, int $last, Carbon $now): bool
    {
        $settings = app(SiteSettings::class);
        if (in_array($schedule, ['6h', '12h'], true)) {
            return $last <= $now->getTimestamp() - ((int) $schedule * 3600) + 300;
        }
        if (! in_array($schedule, ['daily', 'weekly'], true)) {
            return false;
        }
        [$hour, $minute] = array_map('intval', explode(':', preg_match('/^\d{2}:\d{2}$/', (string) $settings->get('backup_time')) ? (string) $settings->get('backup_time') : '03:41'));
        $at = $now->copy()->setTime($hour, $minute);
        if ($now->lt($at)) {
            return false;
        }

        return $last < $at->getTimestamp() && ($schedule === 'daily' || $last <= $now->getTimestamp() - 6 * 86400);
    }

    /**
     * What the schedule counts from: the last scheduled copy, else the newest
     * automatic copy in the folder (made by an older version's nightly run),
     * else the moment the schedule was first looked at. So a new installation,
     * an update or a restart never makes a copy at once: the first one comes
     * at the next slot, as the nightly backup always did.
     */
    private static function anchor(): int
    {
        $at = self::last()['at'];
        if (is_int($at)) {
            return $at;
        }
        foreach (self::list() as $backup) {
            if (self::kind($backup['name']) === 'automatic') {
                return (int) $backup['time'];
            }
        }
        $settings = app(SiteSettings::class);
        $since = (int) $settings->get('internal_backup_since');
        if ($since <= 0) {
            $since = now()->getTimestamp();
            $settings->set(['internal_backup_since' => (string) $since]);
        }

        return $since;
    }

    /**
     * The second folder for copies (a share mounted into the container), or
     * an error. It must exist, be writable, and be outside Clubarr's own
     * files (never where the web server could serve it) and the backups folder.
     */
    public static function mirrorProblem(string $path): ?string
    {
        if ($path === '') {
            return null;
        }
        $real = realpath($path);
        if (! str_starts_with($path, '/') || $real === false || ! is_dir($real)) {
            return __('The folder must be an absolute path to a folder that exists.');
        }
        foreach ([base_path(), public_path(), storage_path(), self::directory()] as $forbidden) {
            $no = realpath($forbidden);
            if ($no !== false && ($real === $no || str_starts_with($real.'/', rtrim($no, '/').'/') || ($forbidden === base_path() && str_starts_with($no.'/', $real.'/')))) {
                return __('Choose a folder outside Clubarr\'s own files and the backups folder.');
            }
        }
        if (! is_writable($real)) {
            return __('Clubarr can\'t write to that folder.');
        }

        return null;
    }

    /** Copies a backup to the second folder and keeps the same number there. "ok", "off" or a short error. */
    private function mirror(string $name): string
    {
        $path = (string) app(SiteSettings::class)->get('backup_mirror_path');
        if ($path === '') {
            return 'off';
        }
        if (($problem = self::mirrorProblem($path)) !== null) {
            Log::warning('Clubarr: backup: the second folder can\'t be used: '.$problem);

            return $problem;
        }
        $target = rtrim((string) realpath($path), '/');
        if (! @copy(self::directory().'/'.$name, $target.'/'.$name)) {
            return __('Copying to the second folder failed.');
        }
        @chmod($target.'/'.$name, 0600);
        $copies = glob($target.'/clubarr-*.sqlite') ?: [];
        usort($copies, fn ($a, $b) => [filemtime($b), $b] <=> [filemtime($a), $a]);
        foreach (array_slice($copies, self::keep()) as $old) {
            @unlink($old);
        }

        return 'ok';
    }

    /** "automatic", "before-update" or "before-restore", from the file name. */
    public static function kind(string $name): string
    {
        return match (true) {
            str_starts_with($name, 'clubarr-before-update-') => 'before-update',
            str_starts_with($name, 'clubarr-before-restore-') => 'before-restore',
            default => 'automatic',
        };
    }

    /**
     * Checks one of the backups in the folder without restoring it: is it a
     * whole, readable SQLite database with Clubarr's tables, and what is in it.
     *
     * @return array<string, mixed>
     */
    public function verify(string $name): array
    {
        $this->assertSupported();
        $match = collect(self::list())->firstWhere('name', basename($name));
        if ($match === null) {
            throw new RuntimeException(__('That backup is not there.'));
        }

        return $this->inspect(self::directory().'/'.$match['name']) + ['name' => $match['name'], 'size' => $match['size'], 'created_at' => $match['time']];
    }

    /**
     * What restoring a downloaded backup file would do, without doing it: the
     * file is read with its password, checked, compared with now and removed.
     *
     * @return array<string, mixed>
     */
    public function previewFile(string $contents, string $password): array
    {
        $this->assertSupported();
        $payload = $this->decrypt($contents, $password);
        $tmp = self::directory().'/preview-'.bin2hex(random_bytes(4)).'.sqlite';
        try {
            file_put_contents($tmp, base64_decode((string) ($payload['database'] ?? ''), true) ?: '');
            @chmod($tmp, 0600);
            $facts = $this->inspect($tmp);
        } finally {
            @unlink($tmp);
        }
        $key = base64_decode((string) ($payload['key'] ?? ''), true) ?: null;

        return $facts + ['version' => (string) ($payload['version'] ?? ''), 'created_at' => strtotime((string) ($payload['created_at'] ?? '')) ?: null,
            'other_installation' => $key !== null && $key !== $this->currentKey(), 'compare' => $this->compare($facts)];
    }

    /** @return array<string, mixed> the same for a backup in the folder */
    public function previewAutomatic(string $name): array
    {
        $facts = $this->verify($name);

        return $facts + ['other_installation' => false, 'compare' => $this->compare($facts)];
    }

    /**
     * @param  array<string, mixed>  $facts
     * @return list<array{label: string, now: int|null, backup: int|null}>
     */
    private function compare(array $facts): array
    {
        $now = $this->counts(DB::connection()->getPdo());
        $rows = [];
        foreach (self::COUNT_LABELS as $key => $label) {
            $rows[] = ['label' => __($label), 'now' => $now[$key] ?? null, 'backup' => $facts['counts'][$key] ?? null];
        }

        return $rows;
    }

    private const COUNT_LABELS = ['members' => 'Members', 'admins' => 'Admins', 'servers' => 'Media servers', 'invitations' => 'Invitations',
        'requests' => 'Requests', 'audit' => 'Audit log entries'];

    /**
     * Opens a database file read-only and checks it. Never writes to it.
     *
     * @return array{ok: bool, problems: list<string>, integrity: string, tables: int, migrations: int, newest_migration: ?string, pending_migrations: int, counts: array<string, int|null>}
     */
    private function inspect(string $file): array
    {
        $problems = [];
        if (! is_file($file) || file_get_contents($file, false, null, 0, 16) !== "SQLite format 3\0") {
            return ['ok' => false, 'problems' => [__('This is not a SQLite database.')], 'integrity' => 'unreadable', 'tables' => 0,
                'migrations' => 0, 'newest_migration' => null, 'pending_migrations' => 0, 'counts' => []];
        }
        try {
            $pdo = new PDO('sqlite:'.$file, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::SQLITE_ATTR_OPEN_FLAGS => PDO::SQLITE_OPEN_READONLY]);
            $integrity = (string) $pdo->query('PRAGMA integrity_check')->fetchColumn();
            $tables = $pdo->query("SELECT name FROM sqlite_master WHERE type = 'table'")->fetchAll(PDO::FETCH_COLUMN);
            $missing = array_diff(self::REQUIRED_TABLES, $tables);
            if ($integrity !== 'ok') {
                $problems[] = __('The database is damaged (integrity check: :result).', ['result' => mb_substr($integrity, 0, 80)]);
            }
            if ($missing !== []) {
                $problems[] = __('Clubarr tables are missing: :tables.', ['tables' => implode(', ', $missing)]);
            }
            $ran = in_array('migrations', $tables, true) ? $pdo->query('SELECT migration FROM migrations ORDER BY migration')->fetchAll(PDO::FETCH_COLUMN) : [];
            // Use the same registered migration paths as Laravel's migrate command.
            // Module migrations retain their original identities when moved out of core.
            $migrator = app(Migrator::class);
            $known = array_keys($migrator->getMigrationFiles([database_path('migrations'), ...$migrator->paths()]));
            $unknown = array_diff($ran, $known);
            if ($unknown !== []) {
                $problems[] = __('This backup is from a newer Clubarr. Update Clubarr first.');
            }

            return ['ok' => $problems === [], 'problems' => $problems, 'integrity' => $integrity, 'tables' => count($tables), 'migrations' => count($ran),
                'newest_migration' => $ran === [] ? null : (string) end($ran), 'pending_migrations' => count(array_diff($known, $ran)),
                'counts' => $missing === [] ? $this->counts($pdo) : []];
        } catch (Throwable $e) {
            return ['ok' => false, 'problems' => [__('The database could not be read: :reason', ['reason' => class_basename($e)])], 'integrity' => 'unreadable',
                'tables' => 0, 'migrations' => 0, 'newest_migration' => null, 'pending_migrations' => 0, 'counts' => []];
        }
    }

    /** @return array<string, int|null> */
    private function counts(PDO $pdo): array
    {
        $count = function (string $sql) use ($pdo): ?int {
            try {
                return (int) $pdo->query($sql)->fetchColumn();
            } catch (Throwable) {
                return null;
            }
        };

        return [
            'members' => $count('SELECT COUNT(*) FROM users WHERE is_admin = 0'),
            'admins' => $count('SELECT COUNT(*) FROM users WHERE is_admin = 1'),
            'servers' => $count('SELECT COUNT(*) FROM media_servers'),
            'invitations' => $count('SELECT COUNT(*) FROM invitations'),
            'requests' => $count('SELECT COUNT(*) FROM media_requests'),
            'audit' => $count('SELECT COUNT(*) FROM audit_logs'),
        ];
    }

    /** Before the container migrates to a new version: a copy named for it. Returns its file name. */
    public function beforeUpdate(): string
    {
        $name = 'clubarr-before-update-'.preg_replace('/[^0-9A-Za-z.-]/', '', (string) config('clubarr.version')).'-'.now()->format('Y-m-d-His').'.sqlite';
        $this->snapshot(self::directory().'/'.$name);

        return $name;
    }

    /** The download: database and key, encrypted with the password. */
    public function export(string $password): string
    {
        $tmp = tempnam(sys_get_temp_dir(), 'clubarr');
        try {
            $this->snapshot($tmp);
            $payload = json_encode([
                'format' => 1,
                'version' => config('clubarr.version'),
                'created_at' => now()->toIso8601String(),
                'key' => base64_encode($this->currentKey()),
                'database' => base64_encode((string) file_get_contents($tmp)),
            ], JSON_THROW_ON_ERROR);
        } finally {
            @unlink($tmp);
        }
        $salt = random_bytes(16);
        $iv = random_bytes(12);
        $cipher = openssl_encrypt((string) gzencode($payload, 6), 'aes-256-gcm', $this->derive($password, $salt), OPENSSL_RAW_DATA, $iv, $tag);
        if ($cipher === false) {
            throw new RuntimeException('Encryption failed.');
        }

        return self::MAGIC.base64_encode($salt.$iv.$tag.$cipher);
    }

    /** Restores a downloaded backup file. */
    public function restoreFile(string $contents, string $password): void
    {
        $this->assertSupported();
        $payload = $this->decrypt($contents, $password);
        $tmp = self::directory().'/restore-'.bin2hex(random_bytes(4)).'.sqlite';
        file_put_contents($tmp, base64_decode((string) ($payload['database'] ?? ''), true) ?: '');
        $this->restoreDatabase($tmp, base64_decode((string) ($payload['key'] ?? ''), true) ?: null);
    }

    /** @return array<string, mixed> a downloaded backup's contents, read with its password */
    private function decrypt(string $contents, string $password): array
    {
        if (! str_starts_with($contents, self::MAGIC) || ($raw = base64_decode(substr($contents, strlen(self::MAGIC)), true)) === false || strlen($raw) < 45) {
            throw new RuntimeException(__('This is not a Clubarr backup file.'));
        }
        [$salt, $iv, $tag, $cipher] = [substr($raw, 0, 16), substr($raw, 16, 12), substr($raw, 28, 16), substr($raw, 44)];
        $plain = openssl_decrypt($cipher, 'aes-256-gcm', $this->derive($password, $salt), OPENSSL_RAW_DATA, $iv, $tag);
        $payload = $plain === false ? null : json_decode((string) @gzdecode($plain), true);
        if (! is_array($payload) || ($payload['format'] ?? null) !== 1) {
            throw new RuntimeException(__('Wrong password, or the file is damaged.'));
        }
        if (version_compare((string) ($payload['version'] ?? '0'), (string) config('clubarr.version'), '>')) {
            throw new RuntimeException(__('This backup is from a newer Clubarr (:version). Update Clubarr first.', ['version' => (string) $payload['version']]));
        }

        return $payload;
    }

    /** Restores one of the automatic backups (by its file name only). */
    public function restoreAutomatic(string $name): void
    {
        $this->assertSupported();
        $match = collect(self::list())->firstWhere('name', basename($name));
        if ($match === null) {
            throw new RuntimeException(__('That backup is not there.'));
        }
        $tmp = self::directory().'/restore-'.bin2hex(random_bytes(4)).'.sqlite';
        copy(self::directory().'/'.$match['name'], $tmp);
        $this->restoreDatabase($tmp, null);
    }

    /** Checks the copy, fits its secrets to this key, keeps the current database aside, then swaps them. */
    private function restoreDatabase(string $tmp, ?string $key): void
    {
        try {
            $pdo = $this->open($tmp);
            if ($key !== null && $key !== $this->currentKey()) {
                $this->reencrypt($pdo, new Encrypter($key, (string) config('app.cipher')));
            }
            $pdo->exec('DELETE FROM sessions'); // nobody stays signed in across a restore
            // One self-contained file: everything written above is in it, not in a -wal file beside it.
            $pdo->query('PRAGMA journal_mode = DELETE')->fetchAll();
            $pdo = null;
        } catch (Throwable $e) {
            @unlink($tmp);

            throw $e instanceof RuntimeException ? $e : new RuntimeException(__('This backup can\'t be used: :reason', ['reason' => class_basename($e)]));
        }
        $this->snapshot(self::directory().'/clubarr-before-restore-'.now()->format('Y-m-d-His').'.sqlite');
        // The queue worker keeps its connection to the database being replaced, so it would go on
        // reading the old file. Tell it to restart, in that old database, before the swap.
        $this->restartQueueWorkers();
        try {
            DB::statement('PRAGMA wal_checkpoint(TRUNCATE)');
        } catch (Throwable) {
            // Not in WAL mode, or another connection reads right now: the -wal file is removed below.
        }
        DB::disconnect();
        $path = (string) self::databasePath();
        if (! @rename($tmp, $path)) {
            @unlink($tmp);
            DB::reconnect();

            throw new RuntimeException(__('The database could not be replaced. Nothing was changed.'));
        }
        // The old database's write-ahead log must never be replayed onto the restored one.
        foreach (['-wal', '-shm', '-journal'] as $suffix) {
            @unlink($path.$suffix);
        }
        @chmod($path, 0600);
        DB::reconnect();
        Artisan::call('migrate', ['--force' => true]); // an older backup gets this version's tables
        Cache::flush();
        Plugins::forget();
        app(SiteSettings::class)->forget();
    }

    /** Asks running queue workers to finish their job and restart (they are kept running by supervisord). */
    private function restartQueueWorkers(): void
    {
        try {
            Artisan::call('queue:restart');
        } catch (Throwable $e) {
            Log::info('Clubarr: restore: could not signal the queue worker: '.class_basename($e));
        }
    }

    private function open(string $file): PDO
    {
        if (file_get_contents($file, false, null, 0, 16) !== "SQLite format 3\0") {
            throw new RuntimeException(__('This is not a Clubarr backup file.'));
        }
        $pdo = new PDO('sqlite:'.$file, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $tables = $pdo->query("SELECT name FROM sqlite_master WHERE type = 'table'")->fetchAll(PDO::FETCH_COLUMN);
        if (array_diff(self::REQUIRED_TABLES, $tables) !== [] || $pdo->query('PRAGMA integrity_check')->fetchColumn() !== 'ok') {
            throw new RuntimeException(__('This is not a Clubarr backup file.'));
        }

        return $pdo;
    }

    /** Decrypts every secret with the backup's key and encrypts it with this one; what can't be read is emptied. */
    private function reencrypt(PDO $pdo, Encrypter $from): void
    {
        $lost = 0;
        $redo = function (?string $value) use ($from, &$lost): ?string {
            if ($value === null || $value === '') {
                return $value;
            }
            try {
                return Crypt::encryptString($from->decryptString($value));
            } catch (Throwable) {
                $lost++;

                return null;
            }
        };
        foreach (self::ENCRYPTED as $table => $columns) {
            $available = $pdo->query("PRAGMA table_info({$table})")->fetchAll(PDO::FETCH_ASSOC);
            foreach (array_intersect($columns, array_column($available, 'name')) as $column) {
                foreach ($pdo->query("SELECT id, {$column} AS v FROM {$table} WHERE {$column} IS NOT NULL")->fetchAll(PDO::FETCH_ASSOC) as $row) {
                    $value = $redo($row['v']);
                    if ($value === null && ($table === 'plugins' || str_starts_with($table, 'commerce_'))) {
                        throw new RuntimeException(__('The backup contains unreadable plugin or billing data. Restore stopped before replacing the database.'));
                    }
                    $pdo->prepare("UPDATE {$table} SET {$column} = ? WHERE id = ?")->execute([$value, $row['id']]);
                }
            }
        }
        $secret = implode(',', array_fill(0, count(SiteSettings::SECRET), '?'));
        $select = $pdo->prepare("SELECT key, value FROM settings WHERE key IN ({$secret}) AND value IS NOT NULL AND value != ''");
        $select->execute(SiteSettings::SECRET);
        foreach ($select->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $pdo->prepare('UPDATE settings SET value = ? WHERE key = ?')->execute([$redo($row['value']), $row['key']]);
        }
        if ($lost > 0) {
            Log::warning('Clubarr: restore: '.$lost.' secret(s) could not be read and were emptied.');
        }
    }

    private function derive(string $password, string $salt): string
    {
        return hash_pbkdf2('sha256', $password, $salt, self::ITERATIONS, 32, true);
    }

    private function currentKey(): string
    {
        $key = (string) config('app.key');

        return str_starts_with($key, 'base64:') ? (string) base64_decode(substr($key, 7)) : $key;
    }

    private function assertSupported(): void
    {
        if (! self::supported()) {
            throw new RuntimeException(__('Backups here are for the built-in SQLite database. Back up your database with its own tools.'));
        }
    }
}
