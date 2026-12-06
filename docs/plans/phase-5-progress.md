# Phase 5 progress

- Plan: [phase-5-intelligent-automation.md](phase-5-intelligent-automation.md)
- Worktree: `/data/Clubarr-next/.claude/worktrees/feature+intelligent-automation`, branch `feature/intelligent-automation` from `origin/main` `4502e82` (v0.32.0-beta). `vendor` and `node_modules` are symlinks to the Phase 4 worktree (same lock files).
- Commands: `S=/tmp/claude-99/-data/212e9e5d-39cb-4a6a-94f1-df67e9dc87f8/scratchpad; PAO_DISABLE=1 PHPRC=$S/php $S/php/php artisan test`; Pint and Larastan the same way; `npm test`, `npm run build`.

## Done

- [x] Phase 4 verified merged and released (v0.32.0-beta, CI green on `main`).
- [x] Audit of existing automation, drivers, events, jobs, notifications, permissions, admin UI (in the plan).
- [x] Plan written (decisions D1–D12, node catalogue, milestones M1–M6).

- [x] M1 engine core: migration `2027_02_01_000100_create_workflows` (workflows, versions, runs, steps), `app/Automation` (Node/Trigger/Condition/Action, Registry, Catalogue, Capabilities from driver interfaces, Graph validation, Executor, Runs, EventBus from `Audit::log`, Scheduler, Limits, Workflows), `RunWorkflow` job (per-run lock, concurrency slots), `clubarr:workflows` every minute; triggers event/schedule/membership window/manual; flow delay/stop. Tests: `GraphTest` (7), `EngineTest` (16): events, branches, idempotency, backoff retries, attempt limit, delay, dry-run, approval, depth limit and self-trigger, concurrency, restart recovery, schedule slots, membership window, sweep hold.

## In progress

- [ ] M2 node catalogue.

## Remaining

M3 admin API, M4 builder, M5 dashboard, M6 verification and delivery.

## Test results

| When | What | Result |
|---|---|---|
| M1 | full suite, Pint, Larastan, build | 442 passed; clean |

## Known problems / blockers

- `vendor`/`node_modules` must be real copies in a worktree (a symlinked `vendor` autoloads the other worktree's app code).

## Next step

M2: conditions (member, server, account, event field, time window), actions (membership, media on AccessManager/MemberAdmin/ServerSync, invite, notify member/admins, Seerr approve/decline with stored request id), destructive guard fields (require_approval, attempts, continue_on_error on every action), `workflow.*` alerts in AdminAlerts. Tests with Plex/Jellyfin/Emby/Silo faked over HTTP.
