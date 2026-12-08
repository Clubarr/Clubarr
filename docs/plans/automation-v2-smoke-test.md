# Automation Engine V2 — beta 46 verification checklist

Target v0.46.0-beta. This is a checklist, not evidence that manual tests have run. Use a disposable staging installation restored from a backup of beta 45, with test members and test provider accounts. Do not execute destructive workflows against real members.

## Automated regression coverage

- `tests/Feature/Automation/EngineTest.php`: audit events, scheduling, window eligibility, duplicate dispatch, bounded retries, delays, pinned graph versions, restart recovery, approval/sweep limits, recursion limits, cancellation, canonical member locking and condition failure.
- `tests/Feature/Automation/ActionsTest.php`: dry-run and approval before quota override, local quota and request status, provider behavior using HTTP fixtures for Plex, Jellyfin, Emby and Silo.
- `tests/Feature/Automation/GraphTest.php`: validation, event catalogue, invalid configurations.
- `tests/Feature/Automation/AdminWorkflowsTest.php`: roles, creation/import/export/versioning, production-only statistics, restricted templates, disabled installation, run detail and end-to-end template preview.
- `tests/js/automation-overview.test.mjs`, `tests/js/workflow-graph.test.mjs`, `tests/js/automation.test.mjs`: search, graph history/layout, monitoring counters, rendering, duration and state.
- [x] Exact phase 8 head 1d29f17932f0c2807016c51b219eb50e173cac62 passed [CI #952](https://github.com/Lolles1911/Clubarr-next/actions/runs/48153354742), all six jobs: PHP 8.3, PHP 8.4, Larastan, MariaDB 11, PostgreSQL 17 and Docker build/update/stop/restart.

## Staging UI / accessibility

- [ ] Check control center and run cards at 390, 430, 820 and 1440 px, light/dark, English/Danish, keyboard navigation, focus, reduced motion and long labels.
- [ ] Filter workflow directory independently of run history. Verify real-run counters against saved records; dry-runs excluded from production totals, zero vs missing, old pending runs.
- [ ] Create blank workflow and install all twelve templates as disabled drafts; verify category/search, setup hints, step previews, name preservation and restricted roles.
- [ ] Builder: drag/drop, keyboard step picker, zoom, arrange, undo/redo, branches, save/restore, unsaved edits; verify node config and edge semantics unchanged. Check rapid edits, slow/offline validation and permission errors.
- [ ] Run details: actual start/finish and elapsed wall time, all/reached/attention step filters, failed vs cancelled, retry/approval eligibility, manual refresh and pause/resume; hidden tab and ended run stop polling. Check network failure and stale snapshots.

## Staging execution / integrations

- [ ] Use test member with finite quota, refund event, approval-required quota change; dry-run leaves quota/history untouched, real run waits, authorized approval changes only intended override, group defaults respected.
- [ ] Exercise event triggers for invitation create/revoke, extension declined, request retry/refund, import and held/incomplete server sync; duplicate event does not create another run. Verify actual subject types.
- [ ] Exercise Plex, Jellyfin, Emby and Silo on test servers. Compare advertised capabilities with real drivers. Verify supported action results and explicit unsupported states; do not assume live sessions or post-claim library changes for Silo.
- [ ] Check Seerr requests and direct Arr requests separately; request condition is local state, not remote availability. Test alert channels and member notification preferences.
- [ ] Simulate a delayed run across restart and edit/restore workflow while waiting: old run stays pinned to its original version. Test approval after restart, cancellation while waiting, provider timeout and retry exhaustion; no false condition branch.
- [ ] With shared cache and at least two workers, race scheduler, duplicated jobs, retry, approve/cancel and member/request/account actions. Confirm terminal states and limits, audit entries, bounded recovery. Record observed side effects; exactly-once remote mutations are not guaranteed and in-flight calls cannot be undone.

## Upgrade, release and rollback

- [ ] Back up persistent /config and external database if used; verify restoration to separate staging instance.
- [ ] Upgrade from beta 45 preserving workflows, versions, runs, settings, roles and integrations. Verify existing enabled workflows retain configuration, no automatic new-template activation. Test queue/scheduler and pending runs before/after restart.
- [ ] Verify rollback using backup and pinned beta 45 image; do not test rollback on sole production copy.
- [x] Owner approved publication and phases 7 and 8 merged after green CI.
- [ ] Exact final main commit passes all six jobs.
- [x] Owner explicitly approved beta 46 release.
- [ ] Confirm tag v0.46.0-beta absent; publish from verified main commit, never move an existing release tag.
- [ ] Verify release workflow, image tags 0.46.0-beta and beta, actual manifest platforms linux/amd64 and linux/arm64; test pull/update in Unraid and confirm displayed version 46.
- [ ] Record release URL, tag commit, CI and build evidence in CLAUDE.md, ROADMAP, CHANGELOG and automation plan. Mark only actually verified items complete.

Known limitations: latest step attempt only; no full attempt history, external exactly-once guarantee, collision-aware graph layout, live workflow directory polling, or remote template marketplace. Practical provider, browser, multi-worker and upgrade checks remain pending until performed.
