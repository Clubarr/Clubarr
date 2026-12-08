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
- Three feature tests and three component SSR cases authored first; PR #52 CI #452 6/6, merged 41aa028. Full local RED/GREEN and actual browser checks unavailable.
- Remaining: real mobile/browser verification, actual provider and large installation performance checks. No new hardware metrics. Next: server detail dashboard.

## Phase 2 — Server Dashboard V2

Base 41aa028, branch feature/media-server-dashboard-v2. Owner requested merge and next phase.

- Dedicated /admin/media-servers/{server}/dashboard with existing server permission and manage-card navigation. Existing connection edit/new/save and tools routes unchanged; settings back-link to dashboard.
- Reuse Control Center row and cached observation policy. Overview, users (counts only), libraries (first 100 stored), activity (aggregate only), health and settings link. Full user/library actions deferred to phases 4/5.
- Provider capabilities describe the driver contract, not remote privileges. Playback decisions from matching fresh cached sessions only; unknown stays unknown, mismatched totals suppress breakdown. Requires statistics.live; health history requires system.view; request settings link requires integrations.manage. No raw session data, keys, URLs or provider errors in dashboard.
- Existing ServerCheck uptime and hourly SQL helper, 24 UTC buckets with gaps, latest ten failed-check times. No new collector, remote probe, dependency or migration.
- Two feature and three SSR tests authored first; CI and live/mobile verification pending; full local RED/GREEN unavailable.
- Next: phase 3 Connection Wizard. Existing server tools/connection form remain the working actions; no hardware telemetry, no new destructive operations.

- CI #458: 733 PHP tests passed, but Larastan flagged redundant array_values and existing integration health load harness retained 118/120 observations. Correct redundant call; bounded retry of shared health index lock acquisition (three one-second attempts with jitter), regression coverage; original logs do not establish the exact drop cause. Strict load gate unchanged; new CI pending.
