# Phase 5 progress

- Plan: [phase-5-intelligent-automation.md](phase-5-intelligent-automation.md)
- Worktree: `/data/Clubarr-next/.claude/worktrees/feature+intelligent-automation`, branch `feature/intelligent-automation` from `origin/main` `4502e82` (v0.32.0-beta). `vendor` and `node_modules` are symlinks to the Phase 4 worktree (same lock files).
- Commands: `S=/tmp/claude-99/-data/212e9e5d-39cb-4a6a-94f1-df67e9dc87f8/scratchpad; PAO_DISABLE=1 PHPRC=$S/php $S/php/php artisan test`; Pint and Larastan the same way; `npm test`, `npm run build`.

## Done

- [x] Phase 4 verified merged and released (v0.32.0-beta, CI green on `main`).
- [x] Audit of existing automation, drivers, events, jobs, notifications, permissions, admin UI (in the plan).
- [x] Plan written (decisions D1–D12, node catalogue, milestones M1–M6).

- [x] M1 engine core: migration `2027_02_01_000100_create_workflows` (workflows, versions, runs, steps), `app/Automation` (Node/Trigger/Condition/Action, Registry, Catalogue, Capabilities from driver interfaces, Graph validation, Executor, Runs, EventBus from `Audit::log`, Scheduler, Limits, Workflows), `RunWorkflow` job (per-run lock, concurrency slots), `clubarr:workflows` every minute; triggers event/schedule/membership window/manual; flow delay/stop. Tests: `GraphTest` (7), `EngineTest` (16): events, branches, idempotency, backoff retries, attempt limit, delay, dry-run, approval, depth limit and self-trigger, concurrency, restart recovery, schedule slots, membership window, sweep hold.

- [x] Security review fixes (`97801f0`): a workflow turned off cancels its open runs and the executor refuses runs of a disabled workflow; workflow.failed/awaiting_approval logged inside the run (depth limit, never itself).
- [x] M2 node catalogue (27 nodes): conditions member access/group/account, server state, event detail, time window; actions extend/end access, disable/enable member, inactivity grace, disable/enable/remove on a server, set libraries, check access, sync server, send server invitation (template), notify member (their channels per kind, placeholders), alert admins, approve/decline in Seerr (`media_requests.seerr_request_id`, migration `2027_02_01_000200`); common action fields attempts/continue_on_error/require_approval (destructive); `AccessManager::disableOne/enableOne`; `workflows` admin alert. `libraries.set` follows `ChangesLibraries` only. `ActionsTest` (10) with Jellyfin, Emby, Plex, Silo faked over HTTP.

- [x] M3 admin API: `AdminWorkflowsController` + 18 routes under `admin/workflows` (dashboard, create from template, builder data, save as version, draft check, enable/disable, restore version, dry/real run with member, export/import (unknown server/group/template ids dropped), delete, member picker (emails only with members.view), run detail, retry from failed step, approve one or whole held sweep, cancel); `Permission::AUTOMATION` (Operator gets it), route map, nav url `workflows`; `Automation\Templates` (7). `AdminWorkflowsTest` (10).

- [x] Permission fix (`93db029`): nodes declare staff permissions; save/import/restore/enable/real run/retry/approve require them.
- [x] M4 builder (`2895a0a`, Sonnet subagent): Vue Flow canvas in its own chunk (52.8 kB gzip), palette with drag-and-drop and Add buttons, yes/no handles, config panel from the schema, live validation, versions, test dialog, import/export.
- [x] M5 dashboard and run page (`f26e2ba`, Sonnet subagent); nav entry; 341 Danish lines; translations test scans the automation pages (`c4da711`).
- [x] Browser check (`b6cc073`): 390/820/1440 light/dark, no console errors; fixed sideways scroll, filter wrapping, trigger words; builder add/save/dry-run worked in Chromium.
- [x] Final review (Sonnet) and fixes (`32d15e5`): see the audit doc.
- [x] M6 docs: audit, CHANGELOG, ROADMAP, `AutomationMigrationTest`.

## In progress

- [x] CI green on all six jobs (run 47721850429, after the PostgreSQL savepoint fix); PR #12 opened against main (not merged).

## Remaining

The PR.

## Test results

| When | What | Result |
|---|---|---|
| M1 | full suite, Pint, Larastan, build | 442 passed; clean |
| M2 | full suite, Pint, Larastan | 455 passed; clean |
| M3 | full suite, Pint, Larastan | 465 passed; clean |
| Final | full suite, Pint, Larastan, npm test, build | 472 passed; 63 JS; clean |

## Known problems / blockers

- `vendor`/`node_modules` must be real copies in a worktree (a symlinked `vendor` autoloads the other worktree's app code).

## Next step

Phase 5 complete; PR #12 waits for the owner. Do not merge, tag, release or deploy without being asked.

Demo: `php -S 127.0.0.1:8898` in `public/` with `DB_DATABASE=$S/p5.sqlite`; admin demo-admin@example.com / Admin-pass-1234; scripts `$S/shots/p5.mjs`, `builder-fn.mjs`.
