# Analytics & Insights V2 — initial implementation

Target v0.47.0-beta. Owner requested the next analytics track on 2026-12-08. Preserve Laravel/Inertia/Vue, current permission gates, recorded-data semantics and Plex, Jellyfin, Emby and Silo capabilities. No new dependencies, migrations, routes or external calls.

| Phase | Initial slice |
| --- | --- |
| 1 Control Center | Chart metric switch; server changes retain committed date range; clarify cross-server comparison scope. |
| 2 Live Activity | Pausable auto-refresh, 15-second request deadline, clear previous data on authorization errors, retain freshness expiry. |
| 3 Member Analytics | Search and sort returned top watchers, existing membership/retention KPIs remain. |
| 4 Media Analytics | Sort returned titles/libraries by plays or reported hours; unknown hours remain unknown. No claim of global hours ranking outside the existing bounded top-by-plays rows. |
| 5 Server Analytics | Name/type and health-status filters over existing cards; uptime/latency already exist, no hardware metrics invented. |
| 6 Reports & Export | Select one visible report section or all; JSON/CSV download respects server-built authorized sections. Scheduled reports unchanged; no arbitrary report designer. |
| 7 Hardening | Watch-time coverage counts, versioned media cache key, strict custom calendar dates. No new indexes or database tuning claim; existing cache TTL and retention unchanged. |
| 8 Verification | Five JS and three PHP regressions authored before implementation; full CI, browser, provider and scale checks pending. |

## Verification gates

- [ ] Exact PR head: all six CI jobs, including Pint, translation coverage, Larastan, PostgreSQL, MariaDB and Docker.
- [ ] Browser: 390/430/820/1440 px, keyboard, light/dark, English/Danish; date range retained when changing server; chart series and sorting.
- [ ] Live pause/manual refresh/visibility/timeout, stale and unsupported snapshots, revoked permissions.
- [ ] Real Plex/Jellyfin/Emby/Silo: recorded coverage and unknown values; Tracearr/Tautulli imports; Silo does not invent live sessions.
- [ ] Verify authorized report sections and restricted roles, CSV formula safety, existing scheduled mail; reports show only observed data.
- [ ] Benchmark history queries and cache on realistic databases; retention and deleted history; no performance gain claimed until measured.
- [ ] Confirm beta 46 publication and image manifests independently; owner-approved merge, exact final main CI, staging Unraid upgrade/rollback, separately approved beta 47 and AMD64/ARM64 builds.

No local full runtime or browser tests executed. Initial slices are not a complete redesign or arbitrary report builder. Existing report uptime calculation, historical capacity, report scheduling customization and database/index profiling need further evaluation.
