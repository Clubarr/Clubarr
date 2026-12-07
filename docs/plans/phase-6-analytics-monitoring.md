# Phase 6: Analytics, Monitoring & Insights

Branch `feature/analytics-monitoring` from `main` at v0.33.0-beta (`26129f9`).
Progress: [phase-6-progress.md](phase-6-progress.md). Phase 5 verified merged and
released (PR #12, CI green). Baseline: 472 PHP tests pass, build ok.

## Audit (what exists)

- **Live**: `Watching` reads Tracearr or Tautulli (`WatchSource::streams`) for
  `/admin/stats/live` (polls 15 s). Jellyfin/Emby `/Sessions` is used only for
  user ids (`playingUsers`). Plex and Silo have no direct session reader.
- **History**: nothing is stored. Plays come live from Tracearr/Tautulli
  `history()` and Jellyfin/Emby/Silo `watched()` per user, cached
  (`Watching::summarize`, `MemberHistory`). `/admin/stats` covers 7–365 days.
  `/my-stats` exists.
- **Monitoring**: `server_checks` (up/down every 5 min, kept 90 days, no
  latency), `media_servers.last_checked_at/last_error`, `server.up/down`
  audit, `SystemHealth`, `IntegrationHealth`, `Heartbeats`.
- **Requests**: `media_requests` (status, cost, created_at, ready_at, user,
  server_name, seerr_request_id). Seerr requests made elsewhere are not
  stored.
- **Members**: `access_expires_at`, `disabled_at`, `created_at`,
  `last_seen_at`, `last_portal_activity_at`, `onboarding.completed_at`, groups.
- **Automation**: `workflow_runs` and `workflow_run_steps` (Phase 5).
- **Alerts**: `AdminAlerts` (audit action → channels: Discord, ntfy,
  Telegram, Gotify, webhook) plus workflows on audit events. Admin mail only
  in `MonthlyReport`.
- **Retention**: `Retention::run()` via `clubarr:housekeeping` (settings in
  days).
- **Charts**: only the hand-made `BarChart`/`Meter`/`Stat`. No chart library.

## Decisions

- **D1 One collector, adapters per server.** A new driver interface
  `ReadsSessions::sessions(): list<SessionData>` (normalised fields: user,
  title, show, episode, type, poster ref, position, duration, state, client,
  device, platform, video and audio codec, height, bitrate, bandwidth,
  decision direct_play / direct_stream / transcode, transcode reason,
  hardware).
  - Jellyfin/Emby use `/Sessions`.
  - Plex uses `/status/sessions` (owner token).
  - Silo has no sessions API: its capability says so and the UI shows "not
    available"; nothing is invented.
- **D2 Collection.** `clubarr:collect-activity` runs on the scheduler, every
  `analytics_interval` seconds (30/60/120/300, default 60; sub-minute through
  `schedule:work`). It polls servers with a concurrency cap and backs off
  after failures.
  - It writes the live snapshot to the cache, so the Live page never calls
    the servers itself.
  - Each playback becomes one `play_sessions` row, deduplicated on (server,
    session key, started).
  - It writes one `activity_samples` row per server per tick (streams,
    transcodes, bandwidth) for peaks and the time-of-day view.
  - A failed collection is recorded (`IntegrationHealth` and an alert).
- **D3 History import.** `clubarr:import-activity` imports Tracearr or
  Tautulli history (Plex, Jellyfin, Emby), deduplicated on the source row id.
  Silo, Jellyfin and Emby `watched()` per member give dated plays without
  durations, imported daily and marked `duration_known=false`.
- **D4 Aggregation.**
  - Nightly `activity_daily` per server and day: plays, watch time, unique
    users, peak streams, decisions, bandwidth.
  - Ranges up to 90 days query `play_sessions` (indexed). Longer ranges and
    trends use `activity_daily`.
  - Results are cached for 10 minutes per range.
- **D5 Retention.**
  - `play_sessions` 365 days, `activity_samples` 30 days, `activity_daily`
    3 years, `alerts` 180 days.
  - All are settings and are pruned by `Retention`.
  - A member's history can be deleted (by an admin, or by the member on
    their own page), and it is removed with the member.
- **D6 Monitoring.**
  - `server_checks` gains `response_ms` and `error`; the server version is
    stored on `media_servers` from `ServerInfo`.
  - The health page shows status, latency, uptime 24 h/7 d/30 d, status
    changes (from the audit log), sync age, errors and sessions.
  - CPU, RAM and GPU are not shown, because no integration provides them.
    An optional `MonitorSource` interface is left for later.
- **D7 Alert center without a second rule engine.**
  - A `Monitor` runs each minute and evaluates threshold checks from
    settings: offline server, repeated errors, slow responses, many
    streams, many transcodes, stale sync, collection failures, failed
    workflows.
  - It opens, deduplicates (by fingerprint), cools down and auto-resolves
    rows in `alerts`, with severity, acknowledgement and history.
  - Opening and resolving write `alert.opened` and `alert.resolved` audit
    entries.
  - Notifications go through the existing `AdminAlerts` channels and
    workflows. Both events are workflow triggers, so per-rule routing is a
    workflow (Phase 5).
- **D8 Analytics services** (`app/Analytics`): `MediaAnalytics`,
  `MemberAnalytics`, `RequestAnalytics` (from `media_requests`; existing
  request logic is not duplicated), `AutomationAnalytics` (from
  `workflow_runs`), `ServerMonitor` and `Reports`.
  - Every number comes from stored data. Missing data reads "not
    available", never 0.
- **D9 Reports.** On demand for a period, with comparison to the period
  before; download as CSV or JSON. Scheduled daily, weekly or monthly mail
  to the staff who turned it on (permission `statistics.view`), through the
  existing mail and scheduler.
- **D10 Charts.** Apache ECharts, tree-shaken (line, bar, heatmap, pie;
  SVG renderer), loaded only on analytics pages. `BarChart` stays where it
  is used.
- **D11 Pages**, in an "Insights" group, all in `AdminLayout`, light and
  dark, Danish and English:
  - `/admin/analytics` (overview and media), `/admin/analytics/live`,
    `/admin/analytics/members` and `/admin/analytics/members/{id}`;
  - `/admin/analytics/servers`, `/admin/analytics/requests`,
    `/admin/analytics/automation`, `/admin/alerts`, `/admin/reports`;
  - `/admin/stats` redirects to the overview.
  - Permissions: `statistics.view`, `statistics.live` for live, `system.view`
    for servers and alerts, and `members.view` as well for member profiles.
  - `/my-stats` adds the member's own stored plays.

## Milestones

1. **Collection**: `ReadsSessions` (Jellyfin/Emby/Plex), `SessionData`,
   migrations, collector, live snapshot, import, daily aggregation,
   retention, member history deletion. Tests with servers faked over HTTP.
2. **Monitoring and alerts**: check latency and version, `ServerMonitor`,
   `Monitor` and `alerts`, audit events, AdminAlerts entry, workflow
   triggers. Tests.
3. **Analytics and reports**: the services, controllers, routes,
   permissions, CSV/JSON export, scheduled reports. Tests (access, privacy,
   larger data sets, no N+1).
4. **UI**: ECharts and the pages (a Sonnet subagent with exact props),
   `/my-stats`, navigation, Danish; Playwright checks.
5. **Delivery**: full suite, upgrade test, audit
   `docs/audit/analytics-monitoring.md`, CHANGELOG, ROADMAP, final review,
   PR (no merge).
