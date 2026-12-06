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

## In progress

- [ ] M4 builder UI.

## Remaining

M4 builder, M5 dashboard, M6 verification and delivery.

## Test results

| When | What | Result |
|---|---|---|
| M1 | full suite, Pint, Larastan, build | 442 passed; clean |
| M2 | full suite, Pint, Larastan | 455 passed; clean |
| M3 | full suite, Pint, Larastan | 465 passed; clean |

## Known problems / blockers

- `vendor`/`node_modules` must be real copies in a worktree (a symlinked `vendor` autoloads the other worktree's app code).

## Next step

M4: `npm i @vue-flow/core`, `resources/js/pages/AdminWorkflowBuilder.vue` (lazy Vue Flow chunk, palette, drag-and-drop and keyboard add/connect, yes/no handles, config panel from `catalogue[].fields` incl. `show`, server/group/template/libraries/weekdays pickers, validation via `urls.validate`, save, versions, enable, dry-run with member picker, export, import), `AdminWorkflowRun.vue`; then M5 `AdminAutomation.vue`; nav entry in `AdminLayout.vue` (System → Automation). Texts with `t()` + Danish.
