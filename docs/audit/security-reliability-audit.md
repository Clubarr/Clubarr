# Security & reliability audit (Phase 2)

Branch `feature/security-reliability`, December 2026, on `main` after Phase 1.
Tests: 306 passing on PHP 8.3, 8.4, PostgreSQL 17 and MariaDB 11; Pint and
Larastan (now level 6) clean; Docker image built, updated from `:beta`,
checked with `clubarr:health`, stopped and restarted in CI.

## Verified security problems (fixed, each with a regression test that fails on the old code)

| | Problem | Fix |
|---|---|---|
| S1 | API keys kept working after the admin who made them was disabled, demoted or removed (members with emails readable, invitations creatable). | A key works only while its creator is an active full admin; the admin list shows keys that stopped. |
| S2 | First SSO sign-in linked admins (and 2FA accounts) by provider-verified email and skipped Clubarr's 2FA: whoever controlled that email at the provider became admin. | Such accounts link only after their own password (+code) sign-in in the same browser within 15 min. Members without 2FA link by email as before. The old test that expected the unsafe behaviour was rewritten, not removed. |
| S3 | CSP allowed `'unsafe-inline'` scripts. | Per-response nonces; every Clubarr script carries it; checked in Chromium (no violations). |

Reviewed without findings: IDOR on every member route (all scoped to the owner), privilege escalation (only full admins change roles), CSRF (only exemption: signed one-click unsubscribe, RFC 8058), XSS, SSRF (members can't choose URLs), sessions (`auth.session` on all groups; disabled users refused every request), API rate limits.

## Reliability (fixed)

- Rollback: every migration rolls back on SQLite, PostgreSQL and MariaDB (CI runs migrate/reset/migrate).
- Mass sends resume after a restart from the last member (lease + cursor, `clubarr:resume-sends`); at most one member may get it twice.
- Queues: `critical` (password links, alerts) and `default` on one worker, `bulk` sends on another.
- Poster cache: misses kept 1 h, hourly prune of expired entries, `CLUBARR_POSTER_CACHE_MB` cap (200).
- Secure cookies set per https request when `SESSION_SECURE_COOKIE` is unset; an untrusted proxy sending `X-Forwarded-*` shows under Checks.
- Jellyfin/Emby: a user made by a "create" call that got no answer is removed again (it had default access and blocked the name).
- Admin alerts back off 30 s / 2 min / 10 min. (Correction: alerts were already retried before; only the waits changed.)
- System health (`App\Services\Health\SystemHealth`, schema 1): database, workers, scheduler, media servers incl. last sync, outside services, failed jobs, backups. Read via `clubarr:health`, `GET /admin/system/health` (full admins), `GET /api/v1/health` (summary, 503 on fail).

## SQLite WAL under load (tests/Load/sqlite-load.php, 12 processes)

| Where | Before (DELETE, DEFERRED) | Now (WAL, IMMEDIATE) |
|---|---|---|
| Unraid user share (shfs) | 1,703 ops/s, 4,825 errors | 2,684 ops/s, 0 errors |
| Local disk | 475 ops/s, 59 errors | 26,270 ops/s, 0 errors |
| CI runner | 8,580 ops/s, 5,737 errors | 33,443 ops/s, 0 errors |

All errors were `database is locked`; integrity ok everywhere. CI fails on a single error with Clubarr's settings.

## Open

- Larastan: `missingType.iterableValue` (~140 docblocks) is set aside; levels 7 (133) and 8 (190) next. Sampled level-8 null warnings were false positives.
- `x-cb.pass/ticket/stats/stat/meter` Blade components are unused by the app but tested; kept.
- Docs for the new variables/endpoints in configuration.md and api.md are short (see this file).
