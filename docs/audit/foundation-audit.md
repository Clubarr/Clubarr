# Foundation audit (Phase 1: Foundation & Stability)

Branch `feature/foundation-stability`, December 2026, starting from
`main` at 0.28.0-beta (`7dffe3d`).

This audit covers the whole repository: backend and frontend, services,
controllers, models and middleware, the database and migrations, the API and
integrations, dependencies, Docker, GitHub Actions and the tests. Each
finding has a severity, the evidence for it, and what happened to it. "Fixed"
names the commit on this branch; "Open" names the roadmap phase
([ROADMAP.md](../ROADMAP.md)) that takes it on.

## Summary

| | |
|---|---|
| Code | 234 PHP files in `app/`, 108 Vue/JS/CSS files in `resources/`, 49 tables, 42 migrations |
| Tests before | 262 tests, all passing (PHP 8.3 in CI); Pint and Larastan (level 5) clean |
| Tests after | 280 tests, passing on PHP 8.3, 8.4, PostgreSQL 17 and MariaDB 11; Pint and Larastan clean |
| Dependency audits | `composer audit` and `npm audit` (production): no known vulnerabilities, before and after |
| Critical findings | None |
| Fixed on this branch | 5 high, 9 medium, 2 low |
| Open | 0 high, 0 medium, 7 low (see below) |

The security model held up: no authorization gap, injection or secret leak
was found. The weak spots were operations: an end-of-life base image, an
image only built when a release was tagged, restore and update paths that
could leave the database in a bad state, and settings that assumed one user
at a time.

## High

### H1. Base image without security fixes — Fixed
`alpine:3.20` has had no security updates since 1 April 2026, so nginx,
OpenSSL and the PHP packages in the image were frozen.
**Fix:** `alpine:3.24` with PHP 8.4 (Alpine's packages, amd64 and arm64; every
extension was checked to exist on both architectures). The image grows from
50 to 54 MB (measured the same way in CI), the newer packages outweighing
what is now left out. Commit "Docker: Alpine 3.24 and PHP 8.4, …".

### H2. Dependencies installed without checking the PHP they run on — Fixed
The vendor stage used the `composer:2.8` image, whose PHP is not the
runtime's 8.3, so it needed `--ignore-platform-reqs`. A dependency needing a
newer PHP or a missing extension would have been installed and failed only
when the container started. **Fix:** the vendor stage runs on the same Alpine
and PHP as the image, without the flag, and `composer check-platform-reqs`
fails the build on a mismatch.

### H3. The image was first built when a release was tagged — Fixed
`docker.yml` only ran on `v*` tags; pull requests never built or started the
image. **Fix:** a `docker` job on every pull request builds amd64 and arm64 and
runs `.github/scripts/container-smoke.sh` (update from the released image with
data kept and a backup made, health, the four programs, WAL, graceful stop,
restart, fresh install with PUID 99/PGID 100). The release workflow runs the
same checks before it pushes.

### H4. Restoring a backup left the queue on the old database — Fixed
A restore renames the new file over the database. The queue worker keeps its
open connection to the old (unlinked) file, so jobs queued after the restore
(mails, alerts) were not run until the worker restarted, up to an hour later
(`--max-time=3600`). In WAL mode a second problem appears: the old database's
`-wal` file would be replayed onto the restored one. A test with uncheckpointed
changes in the WAL showed exactly that (the old rows appeared in the restored
database). **Fix:** the worker is told to restart, in the old database, before
the swap; the restored file is made self-contained; the old log is
checkpointed and `-wal`/`-shm`/`-journal` are removed. Commit "SQLite: WAL, …;
safe restores".

### H5. No restore point before an update migrated the database — Fixed
The entrypoint ran `migrate --force` on every start. If an update's migration
failed, the newest copy was the nightly one, up to a day old. **Fix:**
`clubarr:backup --before-update` copies the database when migrations are
waiting; if the copy can't be made, the container stops instead of migrating
(`CLUBARR_SKIP_UPDATE_BACKUP=1` overrides). The copy is listed under
Settings → Backup. Commit "Back up the database before an update migrates it".

## Medium

### M1. The update check never found a release — Fixed
The repository was renamed from `Clubarr-` to `Clubarr-next`. GitHub answers
the old API address with 301 and the check doesn't follow redirects (on
purpose), so it read no releases and admins were never told about updates.
Verified with the GitHub API (301 vs 200). **Fix:** `config('clubarr.repository')`;
a non-2xx answer is logged as a warning. Test for the address and for a 301.

### M2. Wrong repository references — Fixed
The image's `org.opencontainers.image.source` label and the Unraid template's
Registry, Support, Project and Icon links pointed at `Lolles1911/Clubarr-`.
**Fix:** all point at `Clubarr-next` (the icon address answers 200).

### M3. SQLite settings for a single user — Fixed
PHP-FPM (up to 10 workers), the queue and the scheduler share one SQLite file
that also holds sessions, cache and jobs. It ran in rollback-journal mode
(a writer blocks every reader) with `DEFERRED` transactions, where two
transactions that read and then write fail with "database is locked" at once
instead of waiting. **Fix:** WAL, `synchronous=NORMAL`, `busy_timeout=15000`
and `IMMEDIATE` transactions, each configurable (`DB_JOURNAL_MODE=delete` is
the way back, e.g. on a network share). Not load-tested; see limitations.

### M4. 46 foreign keys without an index — Fixed
SQLite and PostgreSQL don't index foreign keys. Lookups like a member's
tickets, wishes, extension requests or push subscriptions read whole tables,
and deleting a member or a server scanned every table pointing at it. **Fix:**
a migration that only adds the missing indexes (skipping columns that already
lead one, as on MariaDB) and can be rolled back. `SchemaTest` now fails for a
foreign key without an index.

### M5. The health check ignored the database — Fixed
`/up` answered 200 with the database missing (verified by a test that failed
before the fix), so Docker and Unraid showed a broken Clubarr as healthy.
**Fix:** `/up` also runs `select 1`.

### M6. Queue `retry_after` shorter than the longest job — Fixed
Messages and newsletters to every member may run 1800 s; the database queue
handed a job out again after 90 s. Laravel requires `retry_after` to exceed
every job's timeout. **Fix:** 1860 s by default (`DB_QUEUE_RETRY_AFTER`); a
test compares it with every job's `$timeout`.

### M7. Stopping cut work off — Fixed
Docker's default stop timeout is 10 s, while the queue worker was given 30;
PHP-FPM and nginx got TERM (immediate) instead of QUIT (graceful); the
scheduler's `schedule:run` children weren't stopped with it. **Fix:**
supervisord stops nginx, then PHP-FPM (both QUIT), then the scheduler and the
worker with their process groups; the Compose example and the Unraid template
give 30 s. Verified in CI: the container stops in about a second with exit
code 0.

### M8. No second try after a passing failure — Fixed
`ServerHttp` (media servers, Seerr, Tracearr and the integrations using it)
gave up at the first refused connection or 502, so a server restarting showed
as an error and the checks marked it down. **Fix:** reads (GET/HEAD) are tried
again after 250 ms and 1 s on refused/dropped connections and 429, 502, 503
and 504. Writes and timeouts are never repeated (a second "make this user"
could make two; a hanging server would keep a page waiting three times).

### M9. The optional databases were untested; one table didn't fit them — Fixed
The image ships PostgreSQL and MariaDB drivers and the docs offered them, but
nothing ran on them. A new CI job runs every test on PostgreSQL 17 and
MariaDB 11: 275 of 276 passed at once. The one failure was real:
`invitations.pending_email` holds an encrypted value (250+ characters) in a
190-character column. SQLite ignores the length; PostgreSQL and MariaDB
refused a member's invitation waiting for approval. **Fix:** a migration makes
it `text` (values kept); `SchemaTest` fails for any encrypted attribute in a
non-text column.

## Low

### L1. Relations loaded one model at a time — Fixed
Running the tests with lazy loading prevented found two N+1 loops in app code:
`ServerSync` fetched the same server for every user gone from it, and an
inactivity pause reloaded only the first level of a member's relations. Both
fixed; tests now prevent lazy loading, so a new N+1 fails the build.

### L2. Third-party exception text in logs — Fixed (hardening)
Clubarr's own log lines carry no secrets, but an exception from an HTTP
client, a mail server or a library may contain an address with a token, an
Authorization header or `user:password@`. No such leak was found; as a safety
net, `App\Logging\RedactSecrets` redacts these on every log channel.

### L3. One migration can't be rolled back on SQLite — Open (Phase 2)
`2026_11_29_000100_members_and_automation` drops `users.oidc_sub` in `down()`
while a unique index still uses it, which SQLite refuses. Only matters for
`migrate:rollback` across that migration; the update path (forward only, with
a backup) is not affected.

### L4. An interrupted mass send is not resumed — Open (Phase 2)
`SendAnnouncement` and `SendNewsletter` mark the message as sent first and are
tried once, so they never send twice. If the container stops mid-send, the
remaining members don't get it. Documented in configuration.md; the fix is
per-recipient progress so a send can resume.

### L5. One queue worker for everything — Open (Phase 2)
A send to every member can occupy the only worker for up to 30 minutes, during
which alerts, password links and invitations wait. A second worker or a
separate queue for mass sends would fix it.

### L6. Secure cookies are not inferred — Open, by design (Phase 2)
`SESSION_SECURE_COOKIE` must be set by the admin. Inferring it from an https
`APP_URL` would sign out everyone who opens Clubarr over http on the LAN
(common on Unraid). Phase 2: a Checks warning when `APP_URL` is https and the
setting is off.

### L7. Catalog poster cache in the database — Open (Phase 2)
TMDB/TVDB posters (up to 3 MB each, base64) and failed lookups are cached in
the database cache for 7 days. Signed-in members could fill the cache table
with many file names. Phase 2: a size cap and a short TTL for misses.

### L8. Inline scripts allowed by the CSP — Open (Phase 2)
`script-src 'self' 'unsafe-inline'` is needed for the Inertia bootstrap.
Nonces would remove `unsafe-inline` and make any future XSS much harder to
use. No XSS was found (Markdown escapes HTML and drops unsafe links; the only
`v-html` uses are that Markdown and server-made QR SVGs).

### L9. Tooling behind — Open (Phase 2)
Larastan runs at level 5; PHPUnit 13 and Laravel 13.45 are available; the
Composer package is still named `lolles1911/clubarr` (renaming it changes the
lock file's hash, so it waits for a dependency update). `CLAUDE.md` still
mentions Livewire public properties (the app uses Inertia now).

## Reviewed without findings

- **Authorization:** every `/admin` route requires an active admin and (unless
  turned off) two-factor sign-in. Settings, backups, servers, connections,
  API keys, the log, the look and mail settings call `AdminRole::full()`
  (checked action by action, including via shared helpers); the remaining
  actions are the ones the moderator role is meant to have.
- **Invitations and sign-up:** redemption runs under one lock with the use
  reserved in a transaction; a failure removes what was made on the servers
  and gives the use back. Two simultaneous redemptions of the last use, or a
  double submit, can't both succeed. `IMMEDIATE` transactions (M3) make the
  waiting side wait instead of failing.
- **API keys:** random, stored as a hash, rate-limited per key and per IP,
  writes need a key allowed to and a template.
- **SSO and 2FA:** OIDC code flow with PKCE, a one-time state checked with
  `hash_equals` and a 10-minute limit; the setup token, ticket tags and other
  secrets are compared in constant time; admin 2FA is enforced by middleware.
- **CSRF, XSS, SSRF:** CSRF on every form; Markdown with `html_input=escape`;
  outbound calls to admin-configured addresses only, never following
  redirects; the poster proxy only calls TMDB/TVDB with a strict file-name
  pattern; the alert webhook must be Discord's; push endpoints only the known
  push services.
- **Sessions, cookies, encryption:** encrypted database sessions, HttpOnly,
  SameSite=Lax; secrets use the `encrypted` cast with `/config/app.key`;
  downloaded backups are AES-256-GCM with a PBKDF2 key (600,000 rounds).
- **Rate limiting:** sign-in, password reset, 2FA, invitations, applications,
  the API and most admin writes have limits.

## Not verified here

- WAL under real load (many members at once); the settings follow SQLite's
  guidance but no load test was run.
- A real Unraid host. CI runs the container with Unraid's PUID/PGID and the
  template's stop timeout, but not on Unraid's `shfs` file system, where WAL
  on `/mnt/user` is less proven than on `/mnt/cache` (see
  `DB_JOURNAL_MODE`).
- The arm64 image is built in CI but not started (no arm64 runner).
