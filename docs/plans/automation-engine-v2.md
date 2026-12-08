# Automation Engine V2

Target v0.46.0-beta, owner approved direction. Extend existing Laravel workflow engine, Vue Flow builder and immutable graph versions. Preserve queue/scheduler, dry-run, approvals, safety guards, current integrations and capability-based Plex, Jellyfin, Emby and Silo behavior.

| Phase | Scope | Status |
| --- | --- | --- |
| 1 | Automation Control Center | Implemented; CI pending |
| 2 | Visual Workflow Builder V2 | Planned |
| 3 | Triggers & Events V2 | Planned |
| 4 | Actions & Conditions V2 | Planned |
| 5 | Automation Templates | Planned |
| 6 | Execution & Monitoring V2 | Planned |
| 7 | Engine Hardening | Planned |
| 8 | Verification & Beta | Planned |

## Phase 1 — Automation Control Center

Branch `feature/automation-control-center-v2`. Responsive operational overview with real run counts, active/inactive workflows, seven-day success/failure figures and separate all-age open states (queued, running, waiting, awaiting approval). Workflow cards support independent local search and active/inactive/failure filters; link to existing builder and run history. Keep paginated history, upcoming schedules, media capability display, create/import and templates. Exclude dry runs from operational counts, per-workflow failure/last real run and upcoming resumptions. No changes to executor, graph, actions, permission map or database schema. New UI strings translated to Danish; use existing theme tokens. Two regression cases authored first (PHP production-count boundaries and JS directory filters). No local RED/GREEN, browser or load testing available; full CI required. Workflow directory still loads all workflows, upcoming remains limited to 15 and there is no live polling. Dry runs remain accessible from builder/run detail. Next phase 2 after owner-approved merge.

## Previous beta

v0.45.0-beta published 2026-12-08T16:46:26Z, tag commit 1fe16e351b8b926b936db5a06c140dc2a9a5c5d0. Main CI #850 (48108926618) succeeded; release workflow #52 (48110095579) succeeded. Later CI #851 cancelled. Independent image manifest and practical Unraid/browser/provider checks remain unverified.
