# Phase 6 progress

- Plan: [phase-6-analytics-monitoring.md](phase-6-analytics-monitoring.md)
- Worktree `/data/Clubarr-next/.claude/worktrees/feature+analytics-monitoring`, branch `feature/analytics-monitoring` from `26129f9` (v0.33.0-beta). `vendor`/`node_modules` are real copies (a symlinked vendor autoloads another worktree).
- Commands: `S=/tmp/claude-99/-data/212e9e5d-39cb-4a6a-94f1-df67e9dc87f8/scratchpad; PAO_DISABLE=1 PHPRC=$S/php $S/php/php artisan test`; Pint/Larastan the same way; `npm test`; `npm run build`.

## Done
- [x] Phase 5 verified merged and released; baseline 472 PHP tests pass; build ok.
- [x] Audit and plan (D1–D11, milestones 1–5).

- [x] M1 collection: `ReadsSessions` + `SessionData` (Jellyfin/Emby `/Sessions`, Plex `/status/sessions`, posters via `sessionPoster`), migration `2027_03_01_000100` (play_sessions, activity_samples, activity_daily, server_checks.response_ms/error, media_servers.version), `ActivityCollector` (live snapshot in cache, dedup, watched time while playing, backoff, stale on failure), `ActivityImport` (Tracearr/Tautulli; Silo history per member with real durations), `ActivityAggregator`, `clubarr:collect-activity` (every 30 s, honours `analytics_interval`), `clubarr:import-activity`, retention, plays removed with the member; settings defaults (also Phase 5's automation limits, which could not be saved before). `CollectionTest` (7).

- [x] M2 monitoring and alerts: checks record `response_ms` and `error` (version already in `media_servers.settings`); `alerts` table (`2027_03_01_000200`), `Monitor` (8 rules with thresholds/severity/cooldown in setting `alert_rules`, fingerprint dedup, count, auto-resolve, cooldown), `clubarr:monitor` every minute, audit `alert.opened/resolved` → AdminAlerts `alerts` (min severity `alerts_min_severity`) and workflow triggers; alerts retention 180 days. `MonitorTest` (6).

## In progress
- [ ] M3 analytics services, controllers, reports.

## Remaining
M4 UI, M5 delivery.

## Test results
| When | What | Result |
|---|---|---|
| Baseline | full suite, build | 472 passed |
| M1 | full suite, Pint, Larastan | 479 passed; clean |
| M2 | full suite, Pint, Larastan | 485 passed; clean |

## Known problems / blockers
- Silo has no sessions API known to Clubarr: no live sessions for Silo (shown as not available).

## Next step
M3: `app/Analytics/{MediaAnalytics,MemberAnalytics,RequestAnalytics,AutomationAnalytics,ServerHealth,Reports}`, `AdminAnalyticsController` (overview/media, live JSON+page, members + profile, servers, requests, automation), `AdminAlertsController` (list, ack, rules), `AdminReportsController` (view, CSV/JSON, schedule) + scheduled report mail, poster route, member history deletion, `/my-stats` own plays, permissions map, `/admin/stats` redirect. Tests.
