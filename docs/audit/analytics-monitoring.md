# Analytics, Monitoring & Insights (Phase 6)

Branch `feature/analytics-monitoring`, December 2026, on `main` after
v0.33.0-beta. Plan: [phase-6-analytics-monitoring.md](../plans/phase-6-analytics-monitoring.md);
status: [phase-6-progress.md](../plans/phase-6-progress.md).

Checks on this branch: PHPUnit (TESTS_PHP, SQLite locally; PostgreSQL 17 and
MariaDB 11 in CI), Pint, Larastan level 6, `npm test` (71), the Vue build,
and CI on every push. CI also builds the Docker image, updates it from
`:beta`, then stops and restarts it.

## What was built

- **Collection** (`app/Analytics/ActivityCollector`) reads every server that
  can say what plays now, through a new driver interface, `ReadsSessions`:
  - Jellyfin and Emby use `/Sessions`.
  - Plex uses `/status/sessions` with the owner token.
  - Sessions are normalised to `SessionData` (title, episode, artwork,
    position, state, client, device, codecs, resolution, bitrate,
    bandwidth, decision, transcode reason, hardware).
  - `clubarr:collect-activity` is scheduled every 30 s and collects at the
    chosen interval (30/60/120/300 s, default 60).
  - Each run keeps the live picture in the cache and writes one
    `play_sessions` row per playback (deduplicated) and one
    `activity_samples` row per server.
  - Watched time is counted only while the stream plays.
- **History**: `clubarr:import-activity` imports Tracearr or Tautulli history
  (each row keyed, so nothing is imported twice). Silo, which has no
  sessions API, is read every hour from its per-member play history, with
  real durations.
- **Daily sums**: `activity_daily` per server and day, for long ranges.
- **Analytics services** (`app/Analytics`): media, members, requests,
  automation (from the Phase 5 runs), server health and reports.
  - Every number comes from stored data. A value the data can't give is
    null and the page says "Not available", never 0.
  - Sums run in SQL on SQLite, PostgreSQL and MariaDB (`Sql` helper) and
    are cached for 10 minutes.
- **Pages** (Insights group, light and dark, Danish and English, responsive):
  - analytics overview;
  - live activity, which reads only the collected picture, so opening it
    adds no load on the servers;
  - members, and each member's activity;
  - server health;
  - requests;
  - automation, linking to workflows and runs;
  - alert center;
  - reports.

  Charts use Apache ECharts (tree-shaken, SVG renderer), loaded only on
  chart pages. Each chart has a hidden data table for screen readers.
- **Members**: `/my-stats` shows the plays Clubarr stored for the member
  (theirs only), with a button to delete them.
- **Monitoring**:
  - Checks every 5 minutes now record response time and error text.
  - The server health page shows status, latency, uptime over 24 h, 7 d
    and 30 d, version, last sync, sessions, errors, status changes and
    integration health.
- **Alert center**: `Monitor`, via `clubarr:monitor` every minute, checks
  eight thresholds an admin can tune:
  - offline server, slow answers, a failing integration, failed workflows;
  - many streams, many transcodes, no sync, collection failing.

  Each threshold has its own severity and cooldown. There is one alert per
  problem (fingerprint): it is counted while it lasts, can be acknowledged,
  resolves by itself when the problem is gone, and is not reopened within
  the cooldown. `alert.opened` and `alert.resolved` are audit entries, so
  the existing admin channels (from a minimum severity) and workflows
  carry the notifications. There is no second rule engine.
- **Reports**: any period compared with the one before; CSV (with spreadsheet
  formula protection) or JSON. A daily, weekly or monthly mail goes to each
  admin who turns it on, with the CSV attached.

## Integrations and their limits

| | Live sessions | Stored plays | Transcode reason | Bandwidth |
|---|---|---|---|---|
| Jellyfin / Emby | `/Sessions` | live, plus Tracearr/Tautulli import | yes | bitrate (bandwidth estimated) |
| Plex | `/status/sessions` | live, plus Tracearr/Tautulli import | not given by Plex | session bandwidth |
| Silo | not available (no sessions API) | per-member play history, hourly | — | — |

- **Hardware**: CPU, memory, GPU, temperatures and disks are not shown,
  because no integration reports them. The architecture leaves room for an
  optional monitoring source later.
- **Requests**: only requests made through Clubarr are counted. Seerr keeps
  the status of Seerr requests, so they count as "sent to Seerr".
- **Watched time** for live plays is sampled: the time between collections
  while the stream plays, at most three intervals per gap.

## Database (additive, rolls back)

- `2027_03_01_000100_add_activity_analytics`:
  - `play_sessions`, removed together with the member;
  - `activity_samples`;
  - `activity_daily`;
  - `server_checks.response_ms` and `server_checks.error`.
- `2027_03_01_000200_create_alerts`: `alerts`.
- Every foreign key is indexed, and the heavy queries use
  (`started_at`), (`user_id`, `started_at`), (`media_server_id`, `ended_at`)
  and the samples' time indexes.
- **Retention** (settings; 0 keeps): plays 365 days, samples 30 days, daily
  sums 1095 days, resolved alerts 180 days, pruned by `clubarr:housekeeping`.
- **New settings**: `analytics_interval`, `retention_*`, `alert_rules`,
  `alerts_min_severity`, `report_schedule`, `report_recipients`. Phase 5's
  `automation_concurrency` and `automation_sweep_limit` are now saved too;
  before, saving them was silently ignored.

## Security and privacy

- **Permissions**:
  - analytics and reports need `statistics.view`;
  - live activity needs `statistics.live`;
  - server health and the alert center need `system.view`;
  - alert rules and the report schedule need `settings.manage`;
  - member profiles need `members.view`, and deleting a member's history
    needs `members.manage`;
  - automation analytics needs `automation.manage`.
- A report contains only the sections its reader's role may see, and mails
  are built per recipient.
- Posters go through Clubarr. Only raster images are served (no SVG), and
  the server address and key never reach the browser.
- Members see only their own stored plays and can delete them. An admin can
  delete a member's history (audited), and the history is removed with the
  member.
- No credentials in logs, cache, reports or alerts. Stored error texts are the
  admin-facing messages Clubarr already shows (server addresses, never keys).
- **Automated security review** during the phase found that reports included
  system details for statistics-only staff. Fixed, with a test.
- **Final review** (Sonnet) found no authorization, SSRF, XSS or secret
  problems. Its findings were fixed:
  - the collection alert ignored its threshold;
  - imports counted plays Clubarr had already seen live twice (now skipped:
    same server and user within 10 minutes);
  - forgetting history and deleting a member left rows tied to the member
    only by their server user name (now removed too);
  - failed posters were cached for a day (now only good ones, at most
    2 MB);
  - Silo's hourly history import ran inside collection (now its own
    command);
  - imports looked up one user per row (now one map per server);
  - a poster could come from the wrong server;
  - a custom range in the future was accepted;
  - CSV labels were not escaped;
  - the group's request limit also limited posters and the live poll;
  - one empty answer from a server split a play in two (a play now ends
    only after two missed intervals).

## Performance

- The collector asks each server once per interval, one at a time. A failing
  server gets a doubling backoff (up to 15 minutes), with its last picture
  shown as stale. Pages never call the servers.
- 20 000 stored plays are summarised in under 40 queries (test).
- ECharts lives in its own chunks, about 340 kB gzip, loaded only on chart
  pages. The shared entry is 76.6 kB (was 75.8 kB).
- No new containers or services: no InfluxDB, Prometheus or Grafana.

## Tests

- `CollectionTest` (7) covers collection and history, with servers faked
  over HTTP:
  - Jellyfin and Plex normalisation, Silo marked unsupported;
  - deduplication and watched time, backoff and stale pictures;
  - the interval;
  - Tautulli import and Silo history without duplicates;
  - daily sums, retention, deletion with the member.
- `MonitorTest` (6) covers the alert center:
  - offline alert lifecycle with cooldown, slow answers, transcodes;
  - rule settings;
  - no claims from stale data;
  - channel delivery by severity;
  - latency and errors on checks.
- `InsightsTest` (11) covers the pages and numbers:
  - permissions for every page;
  - media numbers, including "not available" and a large data set;
  - members, requests, automation, server health;
  - reports and their mail recipients, CSV safety;
  - alert acknowledgement and rules;
  - privacy and forgetting history;
  - live data without server calls, raster-only posters.
- `AnalyticsMigrationTest` covers the update from 0.33 and the rollback.
- JS: `analytics.test.mjs` (8). The translations test scans the new pages.
- **Browser check (Chromium)**: all eight Insights pages at 1440 px light
  and dark, 820 px light and 390 px dark, with demo data. No console errors
  and no sideways scrolling. Two problems found this way were fixed: hidden
  chart tables made pages too tall, and alert severities were not
  translated.

## Upgrade from v0.33.0-beta

Update the container as usual. Two migrations add tables and two nullable
columns, and a backup is made first. Collection starts by itself within a
minute. To bring in older history from Tracearr or Tautulli, run
`php artisan clubarr:import-activity --days=90` once inside the container.
Existing statistics (`/admin/stats`) and the existing automatic tasks are
unchanged.

## Known limits

- Silo has no live sessions in its API, so it gets no live view and no
  peaks.
- Plex gives no transcode reason. Jellyfin/Emby bandwidth is estimated from
  bitrate and labelled as such.
- Watched time for live plays is sampled at the collection interval. Imports
  use the source's own durations.
- History before the update exists only where Tracearr or Tautulli kept it
  (or Silo's history). Clubarr did not store plays before Phase 6.
- Schedule and heatmap times are in UTC (the server's clock).
- Stale live sessions show the time of the last collection, not per session.
- Forgetting history removes what is stored; a member who keeps watching is
  recorded again (it is not a standing opt-out).
- Daily sums (used for ranges over 90 days) count unknown watch time as 0,
  and are not rebuilt after history is forgotten. They hold no names.
