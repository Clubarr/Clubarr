# Intelligent Automation (Phase 5)

Branch `feature/intelligent-automation`, December 2026, on `main` after
v0.32.0-beta. Plan: [phase-5-intelligent-automation.md](../plans/phase-5-intelligent-automation.md);
status: [phase-5-progress.md](../plans/phase-5-progress.md).

Checks run on this branch: PHPUnit (472 tests, SQLite locally;
PostgreSQL 17 and MariaDB 11 in CI), Pint, Larastan level 6, `npm test`
(63), the Vue build, and CI on every push (PHP 8.3 and 8.4, both
optional databases, the Docker image built, updated from `:beta`, stopped
and restarted).

## What was built

- **Engine** (`app/Automation`): workflows with immutable versions; runs
  and per-node steps in the database; node types in a registry
  (`Catalogue`). The builder reads them from there, so the server is the
  only source of truth.
- **Triggers**: events (the audit log is the event bus: `Audit::log` hands
  each entry to `EventBus` after it is written, with no change for
  callers), schedules (every N minutes, daily, weekdays), membership
  windows (N days before or after access ends, once per member and end
  date), and manual runs.
- **Conditions** with yes/no branches: member access, group, server
  account, server state and capability, event detail, time of day.
- **Actions** reuse the services that already do the work
  (`AccessManager`, `MemberAdmin`, `ServerSync`, `MemberServerSupport`,
  `InvitationMaker`, `MemberRequests::tell`, `AlertChannels`):
  - extend or end access;
  - disable or enable a member;
  - give an inactivity grace period;
  - disable, enable or remove a user on one server;
  - set libraries;
  - check access;
  - sync a server;
  - send a server invitation from a template;
  - notify the member;
  - alert the admins;
  - approve or decline a Seerr request (Seerr's request id is now stored).
- **Flow**: wait (kept in the database), stop.
- **Admin**: dashboard (`/admin/workflows`), builder
  (`/admin/workflows/{id}`, Vue Flow in its own chunk) and run detail.

## Integrations: what each server can do

Capabilities are read from the interfaces each driver implements
(`Automation\Capabilities`); an action needs the capabilities it uses, and
validation refuses a step on a server that lacks them. Nothing is
simulated.

| | Plex | Jellyfin | Emby | Silo |
|---|---|---|---|---|
| List users and libraries, disable, enable, remove | yes | yes | yes | yes |
| Create users / set passwords | no (invites by share) | yes | yes | no (claim link) |
| Change library access | yes (share) | yes | yes | no: set when the claim link is made |
| Watch history | via Tautulli/Tracearr | yes | yes | yes |

On Plex, "disable" removes the share and "enable" shares again (Plex has
no disabled state). A server invitation works for every type, because
redeeming it uses each server's own way: a Plex share, a Jellyfin or Emby
user, or a Silo claim link.

## Reliability

- **Idempotency**: `workflow_runs.idempotency_key` is unique: workflow plus
  the audit entry, the schedule slot, or the member and end date.
- **Never twice**: one worker holds a run (per-run lock). A succeeded step
  is never repeated: the cursor and steps are saved after every node.
- **Retries** with doubling waits (60 s, 120 s, … up to an hour) and an
  attempt limit per step. Retrying makes sense only for server errors; a
  member with no user on the server fails at once.
- **Restart recovery**: waits and retries are kept in the database.
  `clubarr:workflows`, every minute, resumes due runs, and hands runs a
  stopped worker left behind to a new worker after 10 minutes.
- **Loops**: entries written during a run carry it, so a run they start is
  one level deeper. Past depth 3 nothing starts, and a workflow never starts
  itself, including through "a workflow failed".
- **Concurrency**: at most 4 runs at once (setting `automation_concurrency`),
  and one run at a time per member or server.
- **Unavailable servers**: a server that does not answer means a retry
  later. A server turned off in Clubarr fails the step with a clear message.

## Security review

- A new permission `automation.manage` ("Workflows") is required on every
  route. Full admins and Operators have it.
- Each step names the staff permissions it needs:
  - members.manage for member and server-account actions;
  - invitations.manage for invitations;
  - community.manage for notifying members;
  - servers.manage for syncing a server;
  - requests.manage for Seerr decisions.

  Saving, creating from a template, importing, restoring, turning on, a
  real run, retrying and approving all require them. A workflow never does
  more than its editor may do by hand. Dry-runs only read.
- **Destructive steps** (end access, disable, remove, set libraries) wait
  for an admin's approval by default.
- **Sweep limit**: a scheduled sweep that would act destructively on more
  members than the limit (`automation_sweep_limit`, default 10) holds every
  run for approval and alerts the admins.
- **Turning a workflow off** cancels its open runs. The executor also
  refuses a run of a workflow that is off.
- **No secrets** in graphs, exports, props or run steps. Servers, groups and
  templates are referenced by id. An import drops ids that don't exist here;
  files are limited to 200 kB, and graphs over 60 steps are refused (a
  save also limits edges to 200). The member picker shows
  emails only to staff who may see members.
- **Audit**: every change is audited (`workflow.created`, `.saved`,
  `.enabled`, `.disabled`, `.imported`, `.exported`, `.deleted`, `.dry_run`,
  `.run_by_hand`, `.run_approved`, `.run_retried`, `.run_cancelled`,
  `.failed`, `.awaiting_approval`, `.sweep_held`). Actions log what they did
  through the services' own audit entries. Mutations are throttled.
- **Final review** (Sonnet) found no authorization gap, IDOR, XSS or
  secret leak. Its six important findings were fixed with tests:
  - a condition that throws is retried and then fails the run, instead of
    taking its "no" side;
  - many events at once for a destructive workflow hold the rest for
    approval (sweep limit within 10 minutes);
  - a run stopped or turned off mid-way does nothing more, and its stop is
    never overwritten;
  - a held run that was stopped can't be retried without approval;
  - an approved window run checks that the member is still in the window;
  - an invitation that could not be sent is not made again on retry.

  Smaller fixes from the same review: type checks on fields, at most 200
  connections, resumed runs queued once, a warning before leaving the
  builder with unsaved changes, and one query for version authors.
- **Automated security review** during the phase found three problems, all
  fixed with tests:
  - runs of a disabled workflow kept acting;
  - a failure event escaped the depth limit;
  - Operators could build member-removing workflows.

## Tests

- `GraphTest` (8) covers validation: triggers, actions, circles,
  reachability, branches, config, capabilities and subjects.
- `EngineTest` (23) covers the engine:
  - events, branches, idempotency, backoff, attempt limits, delays;
  - dry-run, approval, depth limit and self-start, concurrency;
  - restart recovery, schedule slots, membership windows, sweep hold;
  - turning off, failures inside runs;
  - conditions that throw, runs stopped mid-way, event sweeps, window re-checks.
- `ActionsTest` (10) runs every action and condition against Jellyfin, Emby,
  Plex and Silo, faked over HTTP.
- `AdminWorkflowsTest` (11) covers the admin side:
  - permissions, templates and no secrets;
  - versions and restore, on/off;
  - dry and real runs, export/import, approve, cancel, retry;
  - dashboard numbers and filters, the member picker;
  - the editor's permissions.
- `AutomationMigrationTest` covers the update from 0.32 and the rollback.
- JS: `workflow-graph.test.mjs` and `automation.test.mjs`. The translations
  test now also scans the automation pages.

## Accessibility, languages and performance

- The builder can be used without a mouse: an Add button on every palette
  step, and "Connect to…" with Yes/No in the step panel. Inputs are
  labelled, statuses are given in words, and touch targets are at least
  44 px.
- Light and dark mode use the admin tokens only.
- Every text on the automation pages, and the whole node catalogue, is in
  Danish and English.
- Bundle size (gzip):

  | Chunk | Size |
  |---|---|
  | Builder page | 12.5 kB |
  | Vue Flow canvas, loaded only on the builder | 52.8 kB |
  | Dashboard | 4.3 kB |
  | Run page | 3.1 kB |
  | Shared entry | 75.8 kB (was 74.2 kB) |

- **Browser check (Chromium)**: dashboard, builder and run page at 390,
  820 and 1440 px in light and dark showed no console errors and no
  sideways scrolling. In the builder, a step was added and the workflow
  saved. A dry-run from the test dialog previewed every step.

## Upgrade from v0.32.0-beta

Two additive migrations:
- `2027_02_01_000100_create_workflows`: four tables, every foreign key
  indexed;
- `2027_02_01_000200_add_seerr_request_id`: one nullable column.

Both roll back. No workflow exists after the update, so nothing changes
until an admin builds and turns one on. The hard-coded automation (expiry,
inactivity, sync, reminders, waiting list) keeps running exactly as
before.

## Limits

- Seerr requests can be decided only when made through Clubarr after this
  update, because older requests have no stored Seerr id. Requests made in
  Seerr directly are not seen: Seerr webhooks belong to the Integration
  Engine phase.
- Run summaries and errors are written in the language the queue worker runs
  in, not each admin's. The admin pages translate their own texts.
- An action interrupted by a crash between the server call and saving the
  step is tried again. Every action is safe to repeat (disabling twice is
  harmless), apart from sending an invitation or a message twice.
- Schedule times are in UTC (the server's clock; the field says so). A
  daily workflow turned on after its time runs once that day straight away.
- Tracearr and Tautulli stream control and Discord roles are not
  workflow actions yet.
