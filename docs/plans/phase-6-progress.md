# Phase 6 progress

- Plan: [phase-6-analytics-monitoring.md](phase-6-analytics-monitoring.md)
- Worktree `/data/Clubarr-next/.claude/worktrees/feature+analytics-monitoring`, branch `feature/analytics-monitoring` from `26129f9` (v0.33.0-beta). `vendor`/`node_modules` are real copies (a symlinked vendor autoloads another worktree).
- Commands: `S=/tmp/claude-99/-data/212e9e5d-39cb-4a6a-94f1-df67e9dc87f8/scratchpad; PAO_DISABLE=1 PHPRC=$S/php $S/php/php artisan test`; Pint/Larastan the same way; `npm test`; `npm run build`.

## Done
- [x] Phase 5 verified merged and released; baseline 472 PHP tests pass; build ok.
- [x] Audit and plan (D1–D11, milestones 1–5).

- [x] M1 collection: `ReadsSessions` + `SessionData` (Jellyfin/Emby `/Sessions`, Plex `/status/sessions`, posters via `sessionPoster`), migration `2027_03_01_000100` (play_sessions, activity_samples, activity_daily, server_checks.response_ms/error, media_servers.version), `ActivityCollector` (live snapshot in cache, dedup, watched time while playing, backoff, stale on failure), `ActivityImport` (Tracearr/Tautulli; Silo history per member with real durations), `ActivityAggregator`, `clubarr:collect-activity` (every 30 s, honours `analytics_interval`), `clubarr:import-activity`, retention, plays removed with the member; settings defaults (also Phase 5's automation limits, which could not be saved before). `CollectionTest` (7).

## In progress
- [ ] M2 monitoring and alerts.

## Remaining
M3 analytics and reports, M4 UI, M5 delivery.

## Test results
| When | What | Result |
|---|---|---|
| Baseline | full suite, build | 472 passed |
| M1 | full suite, Pint, Larastan | 479 passed; clean |

## Known problems / blockers
- Silo has no sessions API known to Clubarr: no live sessions for Silo (shown as not available).

## Next step
M2: CheckServers records response_ms/error/version; `ServerMonitor` (uptime 24h/7d/30d, latency, changes from audit); `alerts` table + `Monitor` (thresholds in settings, fingerprint dedup, cooldown, auto-resolve, ack) + `clubarr:monitor` every minute; audit `alert.opened/resolved` → AdminAlerts `alerts` event and EventTrigger list.
