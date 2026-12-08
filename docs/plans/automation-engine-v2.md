# Automation Engine V2

Target v0.46.0-beta, owner approved direction. Extend existing Laravel workflow engine, Vue Flow builder and immutable graph versions. Preserve queue/scheduler, dry-run, approvals, safety guards, current integrations and capability-based Plex, Jellyfin, Emby and Silo behavior.

| Phase | Scope | Status |
| --- | --- | --- |
| 1 | Automation Control Center | Merged (#86, CI #865 6/6) |
| 2 | Visual Workflow Builder V2 | Merged (#87, CI #877 6/6) |
| 3 | Triggers & Events V2 | Merged (#88, CI #889 6/6) |
| 4 | Actions & Conditions V2 | PR #89 CI #905 6/6; merge pending |
| 5 | Automation Templates | Implemented on stacked branch; CI pending |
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

## Phase 4 — Actions & Conditions V2

Phase 2 merged PR #87 d70a9686b9fe50b6e52ceb7ae9bbc5ba74472755, [CI #877](https://github.com/Lolles1911/Clubarr-next/actions/runs/48120546370) 6/6. Phase 3 merged PR #88 be4b231e9d205b83d0da42ffa91f28aac0d96e2c, [CI #889](https://github.com/Lolles1911/Clubarr-next/actions/runs/48121463796) 6/6. Branch `feature/automation-actions-v2` extends the existing registry.

- Set request quota: explicit finite 0–1000 member-specific override; always requires approval (graph validation plus runtime guard), both members.manage and requests.manage permissions, existing request quota lock and transaction/row lock, excludes administrator targets, audits only changes. Preserves request access, other overrides and usage history. Fixed value rather than additive change; does not grant unlimited quota or clear overrides.
- Member request quota: saved access enabled/disabled, exhausted/unlimited/remaining at least N, using existing Requests::remaining with refunded units. Saved permission is not proof of remote availability. No provider traffic.
- Request status: local saved request status via request subject or member-owned request.made reference; missing/unknown does not match. No external lookup, live Seerr status or new provider support. Non-request contexts cannot match.

Existing dry-run, execution, graph, permission checks and provider capability contracts preserved. Three regression cases added (approval/preview, conditions, role restriction); Danish labels included. No new dependencies, routes or migrations. Local RED/GREEN, real provider/browser and concurrency testing unavailable; CI pending. Existing group defaults remain effective except the explicit quota override. Approval applies at run level per existing executor. Next phase 5 Automation Templates after owner-approved merge.

## Phase 5 — Automation Templates V2

Branch `feature/automation-templates-v2` stacked on `feature/automation-actions-v2`. Phase 4 PR #89 [CI #905](https://github.com/Lolles1911/Clubarr-next/actions/runs/48150350938) passed all six jobs, not merged. Preserve seven existing built-in templates and add five: media server recovery notification, held library sync review, scheduled request retry alert, exhausted quota after refund (fixed quota 5, explicitly approved and customizable), and declined membership extension alert. Use existing event/condition/action nodes and permission checks. Server sends display-only catalogue metadata derived from the registry (category, step labels/kinds, setup fields, explicit approval flag, allowed), not raw graph configuration. Existing create endpoint still validates permissions and creates disabled drafts; no actions run on installation. Search translated names, descriptions, categories and steps; show role restrictions, configuration hints and selected template. English/Danish UI labels; template message bodies use existing editable English defaults. Two PHP regression cases authored first (metadata and permission restrictions, new graph validity and disabled installation). No new dependencies, routes or migrations. Local RED/GREEN, browser/provider and practical testing unavailable; CI pending. Setup hints are conservative reference-field hints, not a complete readiness check; review all settings and alert channels before enabling. No marketplace, automatic activation, or user-generated template sharing in this phase. Next Phase 6 Execution & Monitoring after sequential owner-approved merges.

## Previous beta

v0.45.0-beta published 2026-12-08T16:46:26Z, tag commit 1fe16e351b8b926b936db5a06c140dc2a9a5c5d0. Main CI #850 (48108926618) succeeded; release workflow #52 (48110095579) succeeded. Later CI #851 cancelled. Independent image manifest and practical Unraid/browser/provider checks remain unverified.
