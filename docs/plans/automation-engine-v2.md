# Automation Engine V2

Target v0.46.0-beta, owner approved direction. Extend existing Laravel workflow engine, Vue Flow builder and immutable graph versions. Preserve queue/scheduler, dry-run, approvals, safety guards, current integrations and capability-based Plex, Jellyfin, Emby and Silo behavior.

| Phase | Scope | Status |
| --- | --- | --- |
| 1 | Automation Control Center | Merged (#86, CI #865 6/6) |
| 2 | Visual Workflow Builder V2 | PR #87 retargeted to main; CI pending |
| 3 | Triggers & Events V2 | Implemented on stacked branch; CI pending |
| 4 | Actions & Conditions V2 | Planned |
| 5 | Automation Templates | Planned |
| 6 | Execution & Monitoring V2 | Planned |
| 7 | Engine Hardening | Planned |
| 8 | Verification & Beta | Planned |

## Phase 1 — Automation Control Center

Branch `feature/automation-control-center-v2`. Responsive operational overview with real run counts, active/inactive workflows, seven-day success/failure figures and separate all-age open states (queued, running, waiting, awaiting approval). Workflow cards support independent local search and active/inactive/failure filters; link to existing builder and run history. Keep paginated history, upcoming schedules, media capability display, create/import and templates. Exclude dry runs from operational counts, per-workflow failure/last real run and upcoming resumptions. No changes to executor, graph, actions, permission map or database schema. New UI strings translated to Danish; use existing theme tokens. Two regression cases authored first (PHP production-count boundaries and JS directory filters). No local RED/GREEN, browser or load testing available; full CI required. Workflow directory still loads all workflows, upcoming remains limited to 15 and there is no live polling. Dry runs remain accessible from builder/run detail. Next phase 2 after owner-approved merge.

## Phase 2 — Visual Workflow Builder V2

Stacked branch `feature/automation-builder-v2` based on `feature/automation-control-center-v2`, keeping PR #86 separate until owner-approved merge. Phase 1 CI #865 (48119552570) passed all six jobs. Retain the existing lazy-loaded Vue Flow canvas, drag/drop, zoom, branch labels and server catalogue. Add a 30-edit graph undo/redo history (not workflow name/description; reset on saved version/restore), deterministic automatic positioning in topological levels with disconnected/cyclic drafts placed without changing graph topology, fit-to-view, step picker for keyboard/touch, and category filter in the palette. Abort obsolete checks immediately, reject out-of-order results, time out after 15 seconds and show unavailable rather than a false valid status. Server validation and permissions remain authoritative. Three JS regressions authored first (branch layout preservation, cyclic/disconnected drafts, bounded history). New Danish strings added and keys checked. No new dependencies, routes or migrations. Local RED/GREEN and real browser/touch testing unavailable; CI pending. Arrangement is a simple layered layout, not a collision-aware routing engine. No new execution semantics. Next Phase 3 Triggers & Events after approved merges.

## Phase 3 — Triggers & Events V2

Phase 1 merged PR #86 at 32e9a5aafaf54770c26d7b425cb81f7f3724d313; [CI #865](https://github.com/Lolles1911/Clubarr-next/actions/runs/48119552570) passed all six jobs. PR #87 retargeted to main; phase 2 remains unmerged. Branch `feature/automation-triggers-v2` based on `feature/automation-builder-v2`.

Expose eight existing audit events, verified against producers in InvitationMaker, MemberRequests, AdminRequestQueueController, DirectRequests, UserImport and ServerSync: invitation.created, invitation.revoked, extension.declined, request.retry_scheduled, request.quota_returned, account.imported_many, server.library_sync_held and server.pending_sync_incomplete. Invitation events have no member context; extension events have a member; request events resolve the request's member; import/sync events have a media server. The server catalogue groups all supported events into six categories; field input uses native optgroups with fallback for existing ungrouped fields. Danish labels included. Malformed event config is handled safely by subject resolution. Two PHP regression cases authored first (event delivery, subject/context and idempotency; catalogue grouping and invalid configuration). No new dependencies, migrations, audit producers or external event feeds. Existing trigger keys, permissions, event dispatch, safety checks and schedules unchanged. Existing workflows are not automatically modified. Local RED/GREEN and browser/provider verification unavailable, CI pending. No new multi-event or timezone-aware schedules in this slice. Next Phase 4 Actions & Conditions V2 after sequential approved merges.

## Previous beta

v0.45.0-beta published 2026-12-08T16:46:26Z, tag commit 1fe16e351b8b926b936db5a06c140dc2a9a5c5d0. Main CI #850 (48108926618) succeeded; release workflow #52 (48110095579) succeeded. Later CI #851 cancelled. Independent image manifest and practical Unraid/browser/provider checks remain unverified.
