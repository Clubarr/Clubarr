<?php

use App\Services\Health\IntegrationHealth;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Actual concurrent Clubarr health-cache operations, not mocked locks.
 * Run from a development checkout: php tests/Load/integration-health-load.php 6 20
 * Each worker uses the same service name and host but distinct ports.
 * Always use a new temporary SQLite database; no configured services are called.
 */
function bootHealthLoad(string $dir): void
{
    foreach ([
        'APP_ENV' => 'testing',
        'APP_CONFIG_CACHE' => $dir.'/config.php',
        'DB_CONNECTION' => 'sqlite',
        'DB_DATABASE' => $dir.'/health.sqlite',
        'DB_URL' => '',
        'DB_JOURNAL_MODE' => 'wal',
        'DB_BUSY_TIMEOUT' => '15000',
        'CACHE_STORE' => 'database',
        'CACHE_PREFIX' => 'health-load',
        'DB_CACHE_CONNECTION' => 'sqlite',
        'DB_CACHE_LOCK_CONNECTION' => 'sqlite',
        'DB_CACHE_TABLE' => 'cache',
        'DB_CACHE_LOCK_TABLE' => 'cache_locks',
        'LOG_CHANNEL' => 'stderr',
    ] as $key => $value) {
        putenv($key.'='.$value);
        $_ENV[$key] = $_SERVER[$key] = $value;
    }

    require dirname(__DIR__, 2).'/vendor/autoload.php';
    $app = require dirname(__DIR__, 2).'/bootstrap/app.php';
    $app->make(Kernel::class)->bootstrap();
    if (config('database.default') !== 'sqlite' || config('database.connections.sqlite.database') !== $dir.'/health.sqlite' || config('cache.default') !== 'database') {
        throw new RuntimeException('Refusing to run against anything except the isolated test database.');
    }
}

function healthLoadEndpoint(int $worker, int $round): string
{
    return 'http://load.test:'.(10000 + $worker * 100 + $round);
}

if (($argv[1] ?? '') === '--worker') {
    $dir = (string) ($argv[2] ?? '');
    if (dirname($dir) !== rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR) || ! preg_match('/^clubarr-health-load-[a-f0-9]{16}$/D', basename($dir)) || ! is_file($dir.'/health.sqlite')) {
        exit(2);
    }
    $worker = (int) $argv[3];
    $rounds = (int) $argv[4];
    bootHealthLoad($dir);
    $deadline = microtime(true) + 10;
    while (! is_file($dir.'/start')) {
        if (microtime(true) >= $deadline) {
            exit(2);
        }
        usleep(10000);
    }

    $times = [];
    for ($round = 0; $round < $rounds; $round++) {
        $endpoint = healthLoadEndpoint($worker, $round);
        $start = microtime(true);
        IntegrationHealth::record('Load probe', $endpoint.'/api', $round % 2 === 0, $round % 2 === 0 ? 200 : 503);
        $times[] = (microtime(true) - $start) * 1000;
        if ($round % 5 === 0) {
            IntegrationHealth::prune();
        }
        // Model a sustained stream of calls rather than a single fork burst.
        usleep(20000 + $worker * 1000);
    }
    $temporary = 'http://load.test:'.(20000 + $worker);
    IntegrationHealth::record('Load probe', $temporary, false, 503);
    if (! IntegrationHealth::forgetObserved('Load probe', 'load.test', $temporary)) {
        exit(3);
    }
    echo json_encode($times, JSON_THROW_ON_ERROR), "\n";
    exit(0);
}

$workers = (int) ($argv[1] ?? 6);
$rounds = (int) ($argv[2] ?? 20);
if ($workers < 2 || $workers > 12 || $rounds < 1 || $rounds > 50) {
    fwrite(STDERR, "Use 2–12 workers and 1–50 observations per worker.\n");
    exit(2);
}

$dir = rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR).'/clubarr-health-load-'.bin2hex(random_bytes(8));
if (! mkdir($dir, 0700)) {
    exit(2);
}

$processes = [];
$times = [];
$exit = 1;
try {
    $pdo = new PDO('sqlite:'.$dir.'/health.sqlite', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $pdo->exec('PRAGMA journal_mode = WAL; PRAGMA synchronous = NORMAL; PRAGMA busy_timeout = 15000');
    $pdo->exec('CREATE TABLE cache (key TEXT PRIMARY KEY, value TEXT NOT NULL, expiration INTEGER NOT NULL)');
    $pdo->exec('CREATE TABLE cache_locks (key TEXT PRIMARY KEY, owner TEXT NOT NULL, expiration INTEGER NOT NULL)');
    $pdo->exec('CREATE TABLE settings (key TEXT PRIMARY KEY, value TEXT)');
    $pdo = null;

    for ($worker = 0; $worker < $workers; $worker++) {
        $process = proc_open([PHP_BINARY, __FILE__, '--worker', $dir, (string) $worker, (string) $rounds], [1 => ['pipe', 'w'], 2 => STDERR], $pipes);
        if (! is_resource($process)) {
            throw new RuntimeException('Could not start health load worker.');
        }
        $processes[] = [$process, $pipes[1]];
    }
    $start = microtime(true);
    touch($dir.'/start');
    $failedWorkers = 0;
    foreach ($processes as [$process, $out]) {
        $result = json_decode((string) stream_get_contents($out), true);
        fclose($out);
        $code = proc_close($process);
        if ($code !== 0 || ! is_array($result) || count($result) !== $rounds) {
            $failedWorkers++;
        } else {
            array_push($times, ...$result);
        }
    }
    $elapsed = max(0.001, microtime(true) - $start);
    $processes = [];

    bootHealthLoad($dir);
    IntegrationHealth::prune();
    $rows = array_column(IntegrationHealth::all(), 'status', 'endpoint');
    $expected = $workers * $rounds;
    $wrong = 0;
    for ($worker = 0; $worker < $workers; $worker++) {
        for ($round = 0; $round < $rounds; $round++) {
            if (($rows[healthLoadEndpoint($worker, $round)] ?? null) !== ($round % 2 === 0 ? 'ok' : 'fail')) {
                $wrong++;
            }
        }
    }
    sort($times);
    $p95 = $times === [] ? 0 : $times[(int) floor((count($times) - 1) * 0.95)];
    $index = (array) Cache::get('clubarr:integrations', []);
    $integrity = DB::selectOne('PRAGMA integrity_check')->integrity_check;
    printf("Integration health: %d workers, %d/%d endpoints, %.1f observations/s, p95 %.1f ms, missing/wrong %d, failed workers %d, index keys %d, integrity %s\n",
        $workers, count($rows), $expected, count($times) / $elapsed, $p95, $wrong, $failedWorkers, count($index), $integrity);
    $exit = $failedWorkers === 0 && $wrong === 0 && count($rows) === $expected && count($index) === $expected && $integrity === 'ok' ? 0 : 1;
    DB::disconnect();
} finally {
    foreach ($processes as [$process, $out]) {
        if (is_resource($out)) {
            fclose($out);
        }
        if (is_resource($process)) {
            proc_terminate($process);
            proc_close($process);
        }
    }
    foreach (glob($dir.'/*') ?: [] as $file) {
        unlink($file);
    }
    rmdir($dir);
}
exit($exit);
