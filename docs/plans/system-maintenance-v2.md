# System & Maintenance V2 — initial implementation

Target v0.47.0-beta after the published v0.46.0-beta. Preserve SQLite default, PostgreSQL and MariaDB support, existing permission gates, backup encryption, restore validation, retention, update check and no external side effects. No new dependencies, migrations, routes or automatic destructive tasks.

| Phase | Initial slice |
| --- | --- |
| 1 System Control Center | Counts of existing health component states, server/service filters, guarded refresh. No invented host hardware metrics. |
| 2 Jobs & Queue Manager | Separate ready/delayed health counts, current job filtering, timings respect queue scope; mixed queue timings identified, retry busy guards. |
| 3 Backup & Restore | History filters, invalidate preview on source/file/password changes, ignore late preview responses, block restore without current successful preview; retain existing server-side validation and confirm. |
| 4 Update Manager | Distinguish disabled check and no newer cached version from actual verification; existing version/update checks retained. No automatic container updates. |
| 5 Logs & Diagnostics | CSV corresponds to applied audit filters; allowlisted downloadable health summary without hosts, paths, raw errors or job payloads. Existing privileged raw JSON endpoint unchanged. |
| 6 Database & Storage | Use existing measured DB/disk/backup figures in limited health summary; no new cleanup or optimization commands. |
| 7 Health & Recovery | Busy guards, truthful queue state, limited diagnostic summary, maintain existing maintenance and recovery behavior. |
| 8 Verification | Six JS regressions and two PHP coverage changes authored first; translation scan extended to new translated strings. Full CI and practical checks pending. |

## Verification
- [ ] Exact PR head: all six CI jobs, including PHP 8.3/8.4, JS, Pint, Larastan, PostgreSQL, MariaDB and Docker.
- [ ] Browser: mobile/desktop, Danish/English new labels, keyboard, light/dark, loading/error handling, job filters, diagnostic export.
- [ ] Backup preview: rapidly change source, selection, file and password, confirm late response is discarded; test wrong password and restore on disposable SQLite staging. Verify automatic schedule, mirror, retention and before-update/restore copies.
- [ ] Database: test real SQLite/WAL, PostgreSQL and MariaDB, independent backup/restore drills for external databases; no new external DB backup implementation.
- [ ] Test queue retries under actual concurrent workers, delayed jobs, queue filter, timing aggregation and audit permission/export.
- [ ] Verify health status for Plex, Jellyfin, Emby and Silo and existing recovery mode; no new unsupported capabilities.
- [ ] Upgrade/rollback on Unraid, exact green main CI, owner-approved beta 47, AMD64/ARM64 images.

This is an initial integrated set, not a complete maintenance redesign. Existing backup retention and scheduling remain unchanged; stale preview guard is client-side, not server-side binding to an immutable backup digest. No automatic Docker update, new DB maintenance scheduler, full log aggregation, independent performance benchmark or full translation of legacy English system pages. Local full PHP/browser runtime unavailable.
