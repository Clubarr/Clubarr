<?php

/**
 * SQLite under load, the way Clubarr uses it: several processes (web
 * workers, queue workers, the scheduler) reading and writing one file.
 *
 *   php tests/Load/sqlite-load.php <database file> [mode] [workers] [seconds]
 *
 * mode: "wal" (Clubarr's settings: WAL, synchronous NORMAL, IMMEDIATE
 * transactions, busy_timeout 15 s) or "delete" (the settings before:
 * rollback journal, DEFERRED transactions, PDO's 60 s timeout).
 * Each worker loops for the given seconds: 4 of 5 rounds read (a session
 * and a list), 1 of 5 writes in a short transaction (a session, a job and a
 * counter, read first, as Laravel's database queue and cache do). Prints
 * operations per second, latency (p50/p95/max), errors and integrity.
 * Not part of the test suite; see docs/audit/security-reliability-audit.md.
 */
$file = $argv[1] ?? exit("usage: php sqlite-load.php <file> [wal|delete] [workers] [seconds]\n");
$mode = $argv[2] ?? 'wal';
$workers = (int) ($argv[3] ?? 12);
$seconds = (float) ($argv[4] ?? 15);

function connect(string $file, string $mode): PDO
{
    $pdo = new PDO('sqlite:'.$file, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => $mode === 'wal' ? 15 : 60]);
    if ($mode === 'wal') {
        $pdo->exec('PRAGMA journal_mode = WAL; PRAGMA synchronous = NORMAL; PRAGMA busy_timeout = 15000');
    } else {
        $pdo->exec('PRAGMA journal_mode = DELETE');
    }

    return $pdo;
}

if (($argv[5] ?? '') === '--worker') {
    $pdo = connect($file, $mode);
    $begin = $mode === 'wal' ? 'BEGIN IMMEDIATE' : 'BEGIN DEFERRED';
    $ops = $errors = 0;
    $times = [];
    $first = null;
    $until = microtime(true) + $seconds;
    while (microtime(true) < $until) {
        $start = microtime(true);
        try {
            if (random_int(1, 5) > 1) {
                $pdo->query('SELECT payload FROM sessions WHERE id = '.random_int(1, 500))->fetchAll();
                $pdo->query('SELECT id, queue FROM jobs ORDER BY id DESC LIMIT 20')->fetchAll();
            } else {
                $pdo->exec($begin);
                $pdo->query('SELECT n FROM counters WHERE id = 1')->fetchColumn();
                $pdo->exec('INSERT OR REPLACE INTO sessions (id, payload, at) VALUES ('.random_int(1, 500).", '".str_repeat('x', 400)."', ".time().')');
                $pdo->exec("INSERT INTO jobs (queue, payload) VALUES ('default', '".str_repeat('j', 300)."')");
                $pdo->exec('UPDATE counters SET n = n + 1 WHERE id = 1');
                $pdo->exec('COMMIT');
            }
            $ops++;
            $times[] = (microtime(true) - $start) * 1000;
        } catch (PDOException $e) {
            $errors++;
            $first ??= $e->getMessage();
            try {
                $pdo->exec('ROLLBACK');
            } catch (PDOException) {
            }
        }
    }
    echo json_encode(['ops' => $ops, 'errors' => $errors, 'times' => $times, 'first' => $first]), "\n";
    exit;
}

@unlink($file);
@unlink($file.'-wal');
@unlink($file.'-shm');
$pdo = connect($file, $mode);
$pdo->exec('CREATE TABLE sessions (id INTEGER PRIMARY KEY, payload TEXT, at INTEGER)');
$pdo->exec('CREATE TABLE jobs (id INTEGER PRIMARY KEY AUTOINCREMENT, queue TEXT, payload TEXT)');
$pdo->exec('CREATE TABLE counters (id INTEGER PRIMARY KEY, n INTEGER)');
$pdo->exec('INSERT INTO counters VALUES (1, 0)');
$pdo = null;

$procs = [];
for ($i = 0; $i < $workers; $i++) {
    $procs[] = proc_open([PHP_BINARY, __FILE__, $file, $mode, (string) $workers, (string) $seconds, '--worker'], [1 => ['pipe', 'w']], $pipes);
    $out[$i] = $pipes[1];
}
$ops = $errors = 0;
$times = [];
$messages = [];
foreach ($procs as $i => $proc) {
    $result = json_decode((string) stream_get_contents($out[$i]), true) ?: ['ops' => 0, 'errors' => 0, 'times' => []];
    proc_close($proc);
    $ops += $result['ops'];
    $errors += $result['errors'];
    array_push($times, ...$result['times']);
    if (! empty($result['first'])) {
        $messages[$result['first']] = true;
    }
}
sort($times);
$at = fn (float $p) => $times === [] ? 0 : round($times[(int) floor((count($times) - 1) * $p)], 1);
$check = connect($file, $mode);
printf("%-6s %2d workers %4.0fs  %7.0f ops/s  p50 %6.1f ms  p95 %7.1f ms  max %8.1f ms  errors %d  counter %d  integrity %s\n",
    $mode, $workers, $seconds, $ops / $seconds, $at(0.5), $at(0.95), $times === [] ? 0 : round(end($times), 1), $errors,
    (int) $check->query('SELECT n FROM counters')->fetchColumn(), $check->query('PRAGMA integrity_check')->fetchColumn());
foreach (array_keys($messages) as $message) {
    echo '  error: ', $message, "\n";
}
// In CI: Clubarr's settings must not fail a single operation, and the file must stay intact.
exit($mode === 'wal' && ($errors > 0 || $check->query('PRAGMA integrity_check')->fetchColumn() !== 'ok') ? 1 : 0);
