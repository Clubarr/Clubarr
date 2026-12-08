# Media Server Engine V2

Owner-approved direction: modernize media administration in eight slices. Preserve Laravel/Inertia/Vue, Unraid single-container deployment, SQLite/MariaDB/PostgreSQL and current integration, invitation and permission contracts.

1. Control Center V2: cards, capacity, status, search and filters.
2. Individual server dashboard: overview, users, libraries, activity, health, settings.
3. Connection wizard: provider-specific credentials and validated setup.
4. User Management V2: safe import, linking, pending activation, account actions.
5. Library Manager V2: library scope, permissions and invitation references.
6. Live Activity: existing collector, sessions, Direct Play/transcode only where supported.
7. Server Engine: sync/resilience, safe reconciliation and diagnostics.
8. Verification: permissions, actual provider checks, mobile/browser and beta release.

## Phase 1 — Control Center V2

Base fcb640f; branch feature/media-server-control-center-v2.

- Dedicated MediaServers page at existing /admin/media-servers; existing manage/add routes and permission gate unchanged.
- Server-side search, provider and health filters, 20 per page, global summary counts (not just page). Read-only view and refresh.
- Capacity uses existing seat semantics: active + pending + Waitlist::held. Disabled accounts separate. Unlimited and over-capacity distinct; no capacity or provisioning policy change.
- Last known status based on stored check; successful observations older than 15 minutes stale. Failure remains attention until next check. Recent response duration from ServerCheck. Last sync from heartbeat.
- Stream count only with statistics.live, enabled supported server, fresh (2 collection intervals + 30s) successful snapshot; missing/stale/failed/unsupported distinct from zero. Summary labels measured-server coverage; no session payload or credential/endpoint/raw error returned. Health/live links preserve StudioLayout permissions.
- Summary reads minimal global server metadata; page uses withCount, latest-check subqueries and one existing hold count per displayed server. No provider calls, migrations or dependencies.
- Three feature tests and three component SSR cases authored first; CI pending. Full local RED/GREEN and actual browser checks unavailable.
- Remaining: real mobile/browser verification, actual provider and large installation performance checks. No new hardware metrics. Next: server detail dashboard.
