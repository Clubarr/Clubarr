#!/usr/bin/env bash
# Starts the image the way people run it and checks what a release must do:
#   1. update an installation of the released image without losing its data
#      (a copy is made before migrating), 2. answer its health check with all
#   programs running, 3. stop gracefully within the grace period, 4. start
#   again, 5. install fresh on an empty /config with Unraid's PUID/PGID.
# Usage: container-smoke.sh <image> [released image]
set -euo pipefail

IMAGE="$1"
RELEASED="${2:-ghcr.io/lolles1911/clubarr-next:beta}"
WORK="$(mktemp -d)"
OLD_CONFIG="$WORK/update" NEW_CONFIG="$WORK/fresh"
mkdir -p "$OLD_CONFIG" "$NEW_CONFIG"

fail() { echo "::error::$*"; exit 1; }
logs() { for c in clubarr-old clubarr-new clubarr-fresh; do docker logs "$c" 2>&1 | tail -n 80 | sed "s/^/[$c] /" || true; done; }
cleanup() { docker rm -f clubarr-old clubarr-new clubarr-fresh >/dev/null 2>&1 || true; }
trap 'status=$?; [ $status -ne 0 ] && logs; cleanup; exit $status' EXIT

wait_healthy() {
    for _ in $(seq 1 60); do
        case "$(docker inspect -f '{{.State.Health.Status}}' "$1" 2>/dev/null)" in
            healthy) return 0 ;;
            unhealthy) fail "$1 became unhealthy" ;;
        esac
        [ "$(docker inspect -f '{{.State.Running}}' "$1")" = "true" ] || fail "$1 stopped while starting"
        sleep 3
    done
    fail "$1 was not healthy within 3 minutes"
}
# As the programs run (supervisord gives them HOME=/tmp; the clubarr user has no home).
artisan() { local c="$1"; shift; docker exec -u clubarr -e HOME=/tmp "$c" php /app/artisan "$@"; }
# /config belongs to the container's user (backups are 0700, app.key 0600): look from inside.
inside() { local c="$1"; shift; docker exec "$c" sh -c "$*"; }

echo "== 1. Update from $RELEASED, keeping its data"
docker pull -q "$RELEASED"
docker run -d --name clubarr-old -e APP_URL=http://localhost:8080 -v "$OLD_CONFIG:/config" "$RELEASED" >/dev/null
wait_healthy clubarr-old
artisan clubarr-old tinker --execute="App\Models\User::create(['name' => 'Kept', 'email' => 'kept@example.com', 'password' => 'Member-pass-1234']);"
# Compare key fingerprints internally, never print the key or fingerprint.
old_key="$(inside clubarr-old 'sha256sum /config/app.key | cut -d " " -f 1')"
[ -n "$old_key" ] || fail "the released image has no key fingerprint"
# Compare the actual migrated schema with the candidate's migration files.
# A code-only update must not create a database backup.
docker exec -u clubarr clubarr-old php -r 'foreach ((new PDO("sqlite:/config/clubarr.sqlite"))->query("SELECT migration FROM migrations")->fetchAll(PDO::FETCH_COLUMN) as $name) echo $name, PHP_EOL;' | LC_ALL=C sort -u > "$WORK/ran"
docker run --rm --entrypoint sh "$IMAGE" -c 'for file in /app/database/migrations/*.php; do basename "$file" .php; done' | LC_ALL=C sort -u > "$WORK/candidate"
pending="$(LC_ALL=C comm -13 "$WORK/ran" "$WORK/candidate")"
expected_backups=0
if [ -n "$pending" ]; then
    expected_backups=1
fi
docker stop -t 30 clubarr-old >/dev/null && docker rm clubarr-old >/dev/null

docker run -d --name clubarr-new -p 8080:8080 -e APP_URL=http://localhost:8080 -v "$OLD_CONFIG:/config" "$IMAGE" >/dev/null
wait_healthy clubarr-new
# A release must expose its actual tag in Laravel, not just its OCI label.
# CI uses a deliberately distinct semantic version to catch stale source defaults.
image_version="$(docker image inspect -f '{{ index .Config.Labels "org.opencontainers.image.version" }}' "$IMAGE")"
if [[ "$image_version" =~ ^[vV]?[0-9]+\.[0-9]+\.[0-9]+(-[0-9A-Za-z.]+)?$ ]]; then
    expected_version="$(printf '%s' "$image_version" | sed 's/^[vV]//')"
    actual_version="$(artisan clubarr-new tinker --execute="echo config('clubarr.version');")"
    [ "$actual_version" = "$expected_version" ] || fail "application version $actual_version does not match image version $expected_version"
fi
kept="$(artisan clubarr-new tinker --execute="echo App\Models\User::where('email', 'kept@example.com')->count();" | tr -dc '0-9')"
[ "$kept" = "1" ] || fail "the member made with the released image is gone after the update ($kept)"
backup_count() { inside "$1" 'n=0; for file in /config/backups/clubarr-before-update-*.sqlite; do if [ -f "$file" ]; then n=$((n + 1)); fi; done; echo "$n"'; }
[ "$(backup_count clubarr-new)" = "$expected_backups" ] || fail "expected $expected_backups pre-migration backup(s) after update"
if [ "$expected_backups" = "1" ]; then
    # The backup must contain the old schema and the member, not the migrated database.
    docker exec -u clubarr clubarr-new php -r '$files = glob("/config/backups/clubarr-before-update-*.sqlite"); $db = new PDO("sqlite:".$files[0]); foreach ($db->query("SELECT migration FROM migrations")->fetchAll(PDO::FETCH_COLUMN) as $name) echo $name, PHP_EOL; if ((int) $db->query("SELECT COUNT(*) FROM users WHERE email = " . $db->quote("kept@example.com"))->fetchColumn() !== 1) exit(1);' | LC_ALL=C sort -u > "$WORK/backup-ran"
    cmp -s "$WORK/ran" "$WORK/backup-ran" || fail "backup does not contain the pre-update schema"
fi
inside clubarr-new 'test -s /config/app.key' || fail "the encryption key is gone"
[ "$(inside clubarr-new 'sha256sum /config/app.key | cut -d " " -f 1')" = "$old_key" ] || fail "the encryption key changed during update"

echo "== 2. Health, programs and database"
[ "$(curl -s -o /dev/null -w '%{http_code}' http://localhost:8080/up)" = "200" ] || fail "/up is not 200"
code="$(curl -s -o /dev/null -w '%{http_code}' http://localhost:8080/)"
[ "$code" -lt 500 ] || fail "/ answered $code"
procs="$(docker exec clubarr-new ps -o args)"
for p in "php-fpm: master" "nginx: master" "schedule:work" "queue:work --queue=critical,default" "queue:work --queue=bulk"; do
    echo "$procs" | grep -q "$p" || fail "$p is not running"
done
mode="$(docker exec -u clubarr clubarr-new php -r 'echo (new PDO("sqlite:/config/clubarr.sqlite"))->query("PRAGMA journal_mode")->fetchColumn();')"
[ "$mode" = "wal" ] || fail "SQLite journal mode is $mode, not wal"
docker exec clubarr-new php -v | head -n 1
# System health sees both queue workers and the scheduler running (the scheduler's first task can take a minute).
for _ in $(seq 1 30); do
    artisan clubarr-new clubarr:health >/dev/null 2>&1 && break
    sleep 3
done
artisan clubarr-new clubarr:health || fail "clubarr:health reports a failing part"

# The previous 2 MiB PHP / 4 MiB nginx defaults rejected realistic backup files.
# Exercise the real nginx/PHP path using a disposable unauthenticated upload;
# it must reach Laravel's setup/authentication/CSRF guard, never restore or hit a transport limit.
docker exec clubarr-new php -r 'if (ini_get("upload_max_filesize") !== "32M" || ini_get("post_max_size") !== "34M") exit(1);' || fail "backup upload limits do not match PHP configuration"
dd if=/dev/zero of="$WORK/large-upload.clubarr" bs=1M count=9 status=none
for route in preview restore; do
    code="$(curl -s -D "$WORK/upload-headers" -o /dev/null -w '%{http_code}' -H 'Accept: application/json' -F source=file -F "file=@$WORK/large-upload.clubarr" "http://localhost:8080/admin/backups/$route")"
    case "$code" in
        401|403|419) ;;
        302) grep -Eiq '^location: (https?://[^/]+)?/setup[[:space:]]*
# Other routes still reject large bodies at nginx.
code="$(curl -s -o /dev/null -w '%{http_code}' -F "file=@$WORK/large-upload.clubarr" http://localhost:8080/admin/backups)"
[ "$code" = 413 ] || fail "non-restore route did not retain the 4 MiB nginx limit ($code)"

echo "== 3. Graceful stop within 30 s"
start="$(date +%s)"
docker stop -t 30 clubarr-new >/dev/null
took=$(( $(date +%s) - start ))
exit_code="$(docker inspect -f '{{.State.ExitCode}}' clubarr-new)"
echo "stopped in ${took}s with exit code $exit_code"
[ "$took" -lt 30 ] || fail "stopping took the whole grace period (killed)"
[ "$exit_code" = "0" ] || fail "exit code $exit_code on stop"

echo "== 4. Start again"
docker start clubarr-new >/dev/null
wait_healthy clubarr-new
if [[ "$image_version" =~ ^[vV]?[0-9]+\.[0-9]+\.[0-9]+(-[0-9A-Za-z.]+)?$ ]]; then
    [ "$(artisan clubarr-new tinker --execute="echo config('clubarr.version');")" = "$expected_version" ] || fail "application version changed after restart"
fi
[ "$(backup_count clubarr-new)" = "$expected_backups" ] || fail "a restart without an update changed the backup count"
[ "$(inside clubarr-new 'sha256sum /config/app.key | cut -d " " -f 1')" = "$old_key" ] || fail "the encryption key changed during restart"

echo "== 5. Fresh install with PUID 99 / PGID 100 (Unraid)"
docker run -d --name clubarr-fresh -e APP_URL=http://localhost:8081 -e PUID=99 -e PGID=100 -v "$NEW_CONFIG:/config" "$IMAGE" >/dev/null
wait_healthy clubarr-fresh
# Not grep -q: it stops at the match, docker logs then gets SIGPIPE and pipefail fails the check at random.
docker logs clubarr-fresh 2>&1 | grep -i "setup token" >/dev/null || fail "no setup token in the log"
[ "$(inside clubarr-fresh "stat -c '%u:%g' /config/clubarr.sqlite")" = "99:100" ] || fail "the database is not owned by 99:100"
[ "$(inside clubarr-fresh "stat -c '%a' /config/app.key")" = "600" ] || fail "app.key is readable by others"
[ -z "$(inside clubarr-fresh 'ls /config/backups 2>/dev/null')" ] || fail "a new installation made a backup"

echo "== 6. Existing SQLite database without its encryption key must not start"
# Only the disposable fresh installation above is used.
docker stop -t 30 clubarr-fresh >/dev/null
docker run --rm --entrypoint sh -v "$NEW_CONFIG:/config" "$IMAGE" -c 'test -s /config/clubarr.sqlite && mv /config/app.key /config/app.key.saved'
if docker run --rm -e APP_URL=http://localhost:8081 -e PUID=99 -e PGID=100 -v "$NEW_CONFIG:/config" "$IMAGE" true > "$WORK/missing-key.log" 2>&1; then
    fail "an existing database without its key was allowed to start"
fi
grep -F 'Existing SQLite database has no encryption key' "$WORK/missing-key.log" >/dev/null || fail "startup did not report the missing key"
docker run --rm --entrypoint sh -v "$NEW_CONFIG:/config" "$IMAGE" -c 'test ! -e /config/app.key && test -s /config/app.key.saved && mv /config/app.key.saved /config/app.key' || fail "startup replaced the missing key"
docker start clubarr-fresh >/dev/null
wait_healthy clubarr-fresh

echo "All container checks passed."
 "$WORK/upload-headers" || fail "backup $route redirected somewhere other than setup" ;;
        *) fail "large unauthenticated backup $route returned $code, expected setup, authentication or CSRF rejection" ;;
    esac
done
# Other routes still reject large bodies at nginx.
code="$(curl -s -o /dev/null -w '%{http_code}' -F "file=@$WORK/large-upload.clubarr" http://localhost:8080/admin/backups)"
[ "$code" = 413 ] || fail "non-restore route did not retain the 4 MiB nginx limit ($code)"

echo "== 3. Graceful stop within 30 s"
start="$(date +%s)"
docker stop -t 30 clubarr-new >/dev/null
took=$(( $(date +%s) - start ))
exit_code="$(docker inspect -f '{{.State.ExitCode}}' clubarr-new)"
echo "stopped in ${took}s with exit code $exit_code"
[ "$took" -lt 30 ] || fail "stopping took the whole grace period (killed)"
[ "$exit_code" = "0" ] || fail "exit code $exit_code on stop"

echo "== 4. Start again"
docker start clubarr-new >/dev/null
wait_healthy clubarr-new
if [[ "$image_version" =~ ^[vV]?[0-9]+\.[0-9]+\.[0-9]+(-[0-9A-Za-z.]+)?$ ]]; then
    [ "$(artisan clubarr-new tinker --execute="echo config('clubarr.version');")" = "$expected_version" ] || fail "application version changed after restart"
fi
[ "$(backup_count clubarr-new)" = "$expected_backups" ] || fail "a restart without an update changed the backup count"
[ "$(inside clubarr-new 'sha256sum /config/app.key | cut -d " " -f 1')" = "$old_key" ] || fail "the encryption key changed during restart"

echo "== 5. Fresh install with PUID 99 / PGID 100 (Unraid)"
docker run -d --name clubarr-fresh -e APP_URL=http://localhost:8081 -e PUID=99 -e PGID=100 -v "$NEW_CONFIG:/config" "$IMAGE" >/dev/null
wait_healthy clubarr-fresh
# Not grep -q: it stops at the match, docker logs then gets SIGPIPE and pipefail fails the check at random.
docker logs clubarr-fresh 2>&1 | grep -i "setup token" >/dev/null || fail "no setup token in the log"
[ "$(inside clubarr-fresh "stat -c '%u:%g' /config/clubarr.sqlite")" = "99:100" ] || fail "the database is not owned by 99:100"
[ "$(inside clubarr-fresh "stat -c '%a' /config/app.key")" = "600" ] || fail "app.key is readable by others"
[ -z "$(inside clubarr-fresh 'ls /config/backups 2>/dev/null')" ] || fail "a new installation made a backup"

echo "== 6. Existing SQLite database without its encryption key must not start"
# Only the disposable fresh installation above is used.
docker stop -t 30 clubarr-fresh >/dev/null
docker run --rm --entrypoint sh -v "$NEW_CONFIG:/config" "$IMAGE" -c 'test -s /config/clubarr.sqlite && mv /config/app.key /config/app.key.saved'
if docker run --rm -e APP_URL=http://localhost:8081 -e PUID=99 -e PGID=100 -v "$NEW_CONFIG:/config" "$IMAGE" true > "$WORK/missing-key.log" 2>&1; then
    fail "an existing database without its key was allowed to start"
fi
grep -F 'Existing SQLite database has no encryption key' "$WORK/missing-key.log" >/dev/null || fail "startup did not report the missing key"
docker run --rm --entrypoint sh -v "$NEW_CONFIG:/config" "$IMAGE" -c 'test ! -e /config/app.key && test -s /config/app.key.saved && mv /config/app.key.saved /config/app.key' || fail "startup replaced the missing key"
docker start clubarr-fresh >/dev/null
wait_healthy clubarr-fresh

echo "All container checks passed."
