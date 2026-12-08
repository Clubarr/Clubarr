# Admin Dashboard V2 — beta 45 verification

Target: v0.45.0-beta. This checklist records expected results, not completed manual tests. All eight phases are merged; phase 8 CI #848 passed all six jobs. Mobile directory fix #77 is included.

## Automated coverage

| Area | Regression files |
| --- | --- |
| Overview | `tests/js/admin-dashboard-overview.test.mjs` |
| Widget order, size, permissions and visibility | `tests/js/dashboard-layout.test.mjs` |
| Playback projection and expiry | `tests/js/dashboard-live.test.mjs`, `tests/Feature/Admin/DashboardLiveActivityTest.php` |
| Analytics windows and comparisons | `tests/js/dashboard-trends.test.mjs` |
| Attention filtering, navigation and permissions | `tests/js/dashboard-attention.test.mjs`, `tests/Feature/Admin/DashboardAttentionTest.php` |
| Personal layout persistence and validation | `tests/Feature/Admin/DashboardPreferencesTest.php` |
| Mobile directory regression | `tests/js/directory-card.test.mjs` |

Phase 8 adds mixed provider coverage (measured zero vs failed, disabled and unsupported), stale compact snapshot expiry, and saved-layout recovery/private serialization. These regressions passed in PR #85 CI #848 (six jobs); no local or practical test execution.

## Practical checks (pending)

- [ ] At 390, 430, 820 and 1440 px, inspect dashboard and member directory in light/dark mode. Long names, email, cards, labels, selection, charts, quick actions and plugin cards must fit without page overflow.
- [ ] Keyboard and touch: focus, priority filters, period selectors, widget move/width/visibility controls, save/cancel/reset and reduced motion. Check contrast and screen-reader labels; no claim of WCAG certification.
- [ ] Save layout as administrator A, reload, sign in on a second device; verify persistence and isolation from administrator B. Cancel edits, reset and save; simulate rejected save and network timeout. Operations must remain visible.
- [ ] Check full admin, support, operator, auditor, custom restricted staff and member accounts. Restricted playback must be forbidden server-side; hidden widgets cannot grant permission. Legacy attention links should not send restricted roles to forbidden pages.
- [ ] Plex, Jellyfin and Emby: compare real observed sessions to provider dashboard; direct play/stream/transcode, progress, bandwidth coverage and partial/unavailable counts. Silo must be marked unsupported for live sessions, not idle.
- [ ] Stop provider, disable server, stale collector, zero streams, >8 sessions, failed request, revoke access; counts must not invent data, detail preview limited to eight. Hide tab/widget and navigate away; polling stops, resume when visible. Compare full activity and compact totals.
- [ ] Analytics: 4/8/12 week and 3/7/14 day selections; actual recorded counts; current partial period excluded from comparison; zero baseline and insufficient history correctly explained.
- [ ] Attention: critical/warning/task/info ordering, search, expiry scope, safe review links and no direct mutations.
- [ ] Load check: representative concurrent admins and many sessions; compare compact/full response size, query timing, CPU and polling behavior. No benchmark performed yet.
- [ ] On disposable Unraid test installation, back up /config and upgrade from v0.44.0-beta. Verify additive migration, login, existing members/invites/requests/settings, personal layout persistence, stop/restart. Verify backup-based rollback; do not test rollback on production.

## Release gates

- [x] Phases 1–7 merged: PRs #78–84; mobile fix #77 included. Phase 7 CI #838 passed all six jobs.
- [x] Phase 8 PR #85 passed all six jobs in [CI #848](https://github.com/Lolles1911/Clubarr-next/actions/runs/48104436132) and merged with owner approval (3cf7a3b2daaf7c18c0e3e488d356d0904fa3d31e).
- [x] Exact release commit 1fe16e351b8b926b936db5a06c140dc2a9a5c5d0 passed [main CI #850](https://github.com/Lolles1911/Clubarr-next/actions/runs/48108926618), 6/6.
- [x] Owner approved publication; [v0.45.0-beta](https://github.com/Lolles1911/Clubarr-next/releases/tag/v0.45.0-beta) published 2026-12-08T16:46:26Z.
- [ ] Release/tag commit and [release workflow #52](https://github.com/Lolles1911/Clubarr-next/actions/runs/48110095579) confirmed successful; architecture/image tags not independently inspected.
- [ ] Record real-device, provider, workload and upgrade verification results separately; disclose pending practical tests if owner chooses an early beta.

Known limitations: six registered section widgets, no drag-and-drop or separate device layouts; last successful preference save wins across tabs; hidden deferred data remains fetched; live collection work and server list scale with configured servers and sessions. Full analytics endpoint remains unchanged. No real provider, browser, workload or upgrade test has been performed in phase 8.
