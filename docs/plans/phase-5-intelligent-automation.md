# Phase 5: Intelligent Automation

Branch `feature/intelligent-automation`, from `main` at v0.32.0-beta
(`4502e82`). Progress: [phase-5-progress.md](phase-5-progress.md).

## Audit (what exists, December 2026)

- **No domain events.** Every important action already goes through
  `App\Services\Audit::log($action, $subject, $meta, $actorId)`, which also
  feeds `AdminAlerts::fromAudit`. Actions in use include `member.access_ended`,
  `member.cleaned_up`, `invitation.redeemed`, `server.down`, `server.up`,
  `account.gone_on_server`, `server.sync_held`, `waitlist.joined`,
  `extension.requested`, `ticket.opened`, `access.requested`,
  `request.made`, `stream.limit`, `auth.locked`. The audit log is the event bus.
- **Drivers** (`app/MediaServers`): base contract `MediaServerDriver`
  (`test`, `libraries`, `users`, `disable`, `enable`, `delete`); capabilities
  are interfaces: `CreatesUsers` (Jellyfin, Emby), `ChangesLibraries`
  (Jellyfin, Emby, Plex), `SharesWithPlexAccounts` (Plex: invite by share),
  `UsesClaimLinks` (Silo: user made by claim link, password reset link),
  `VerifiesLogins`, `ReadsWatchHistory`, … Silo has no `setLibraries` and no
  direct user creation: libraries are fixed when the claim is made.
  Stream control is in `app/Integrations` (Tracearr/Tautulli `terminate`).
- **Actions already written:** `AccessManager` (`disableAll`, `enableAll`,
  `changeLibraries`, `removeOne`, `removeAll`, `refreshPending`,
  `pauseForInactivity`), `MemberAdmin` (`disable`, `enable`, `setEnd`, `retry`,
  `remove`), `ServerSync` (`check`, `syncUsers`, `syncLibraries`), the
  account comparison from 0.28.
- **Hard-coded automation** (stays as it is, backwards compatible):
  `clubarr:check-access` (expiry warning N days before, access ended,
  self-pause resume, pending refresh), `clubarr:housekeeping`
  (`InactivityAutomation`, cleanup after N days), `clubarr:sync-servers`,
  waitlist, invite reminders, stream limits. Admin page Access automation.
- **Jobs:** queues `critical`, `default`, `bulk`; `job_runs` history,
  `JobManager` retry; idempotency by `Cache::lock` keys; no
  `ShouldBeUnique`. Heartbeats and `IntegrationHealth`.
- **Notifications:** members through `MemberNotifications::wants` (kinds ×
  mail/discord/push), mail notifications, `DiscordSync::tell`,
  `WebPush::tell`, `InLocale::run`; admins through `AdminAlerts` /
  `AlertChannels` (Discord, ntfy, webhook).
- **Permissions:** `Permission` constants, `AuthorizeAdminRoute::MAP` keyed by
  route name (missing = full admin, enforced by a test).
- **Seerr:** `app/Integrations/Seerr.php` has no approve/decline; Seerr's API
  has `POST /api/v1/request/{id}/approve|decline`. Clubarr does not keep the
  Seerr request id today.
- **Frontend:** admin pages `resources/js/pages/Admin*.vue` in `AdminLayout`
  (`admin.css`, `.cx`, light/dark), components in `components/admin/`.
  No graph library. Vue Flow (`@vue-flow/core` 1.48, MIT, Vue ^3.3, d3 parts)
  fits and is loaded only on the builder page.

## Decisions

- **D1 Events from the audit log.** `Audit::log` hands each entry (after it
  is written) to `Automation\EventBus::record()`, which matches enabled
  workflows with an event trigger for that action and queues a run per
  match. The audit log id makes the event id. No change for existing callers.
- **D2 Graph + versions.** A workflow is a graph (nodes, edges) stored as an
  immutable `workflow_versions` row; saving makes a new version; the
  workflow points at its active version. Runs keep the version they ran.
- **D3 Node registry.** PHP classes per node type (trigger, condition,
  action, flow: delay, branch by condition), each with a key, a label, a
  config schema (fields, options, required, validation), and for actions
  `run()`, `preview()` (dry-run) and `destructive`. The builder reads the
  catalogue from the server, so the server is the only source of truth.
- **D4 Capabilities from the drivers.** `Automation\Capabilities::for($server)`
  derives what a server can do from the driver interfaces
  (`users.disable`, `users.enable`, `users.delete`, `users.create`,
  `users.share`, `users.claim`, `libraries.set`, `users.list`). Actions
  declare what they need; validation refuses an action on a server that
  can't do it (Silo: no `libraries.set`). Nothing is simulated.
- **D5 Execution.** One queued job per run step chain (`RunWorkflow`, queue
  `default`), steps recorded in `workflow_run_steps`. A succeeded step is
  never repeated (restart safe). Failing action: retry with exponential
  backoff (`base · 2^attempt`, capped, max attempts per node), timeout per
  action (job timeout + HTTP timeouts). Delay node: run goes `waiting` with
  `resume_at`; the scheduler (`clubarr:workflows`, every minute) resumes due
  runs, stuck `running` runs and due retries.
- **D6 Idempotency and loops.** `workflow_runs.idempotency_key` is unique
  (workflow + event id, or workflow + subject + schedule slot). Audit entries
  written during a run carry the run id; a run started by such an entry has
  `depth + 1`; depth above 3 is refused, and a workflow never triggers itself
  for the same subject within its cooldown. Per-subject lock while a run
  acts on a member.
- **D7 Safety for destructive actions.** Actions that disable, remove,
  end access or take libraries away are `destructive`. A node can require
  approval (run waits `awaiting_approval` until an admin approves). A
  scheduled sweep that would run destructive actions for more members than
  the limit (setting, default 10) holds the whole sweep for approval and
  alerts admins. Dry-run runs the graph with `preview()` only.
- **D8 Concurrency.** At most N runs execute at once (setting, default 4,
  checked with an atomic counter lock); others stay queued. Per-workflow
  `max_concurrent` optional.
- **D9 No secrets in workflows.** Nodes reference servers, groups and
  templates by id; credentials stay in existing encrypted settings. Export
  contains the graph only; import validates every node against the
  catalogue and re-maps unknown server ids to "choose a server".
- **D10 Permissions.** New `Permission::AUTOMATION` (`automation.manage`) for
  workflows, runs, approvals; viewing runs also with `system.view`. Every
  change is audited (`workflow.*`). Built-in admin roles: Operator gets it.
- **D11 Languages.** New automation pages use `t()` with Danish lines (the
  brief asks for both languages), checked by the translations test.
- **D12 Existing automation stays.** The hard-coded commands keep running;
  templates offer the same behaviours as workflows for clubs that want to
  adapt them. No behaviour change without the admin enabling a workflow.

## Node catalogue (first version)

Triggers: event (any audit action from a curated list: member activated,
access ended, invitation redeemed, server down/up, account gone, extension
requested, request made/ready, workflow failed), schedule (every N minutes,
daily at, weekly on), membership window (members whose access ends within N
days / ended N days ago: grace periods and reminders), manual.

Conditions: member (active access, ends within N days, in group, exempt,
has account on server), server (type, capability, enabled), account status,
event field compare, time window (weekdays, hours). Each condition has a
true and a false output (branches).

Actions: membership (extend by N days, set end, end access, enable access,
set grace until), media (disable / enable / remove account on a server, set
libraries, refresh pending account, sync a server, compare accounts and
report differences), invite (send a server invitation from a template),
requests (approve / decline in Seerr where the request id is known),
notify (member by their channels and kind, admins by alert channels, a
workflow summary), flow (delay N minutes/hours/days, stop).

## Global Constraints

- Laravel 13, Inertia 3, Vue 3; one Docker container; SQLite default,
  PostgreSQL and MariaDB tested; Unraid unchanged.
- Migrations are additive; every one rolls back.
- No mock data in production code; tests fake HTTP with `Http::fake`.
- Admin pages in `AdminLayout` with `admin.css` tokens, light and dark,
  WCAG 2.2 AA; texts through `t()` with Danish lines.
- Tests first for every engine rule; the full suite green before each push.
- Secrets never in logs, audit meta, run steps, props or exports.

## Milestones

### M1 Engine core
Migrations (`workflows`, `workflow_versions`, `workflow_runs`,
`workflow_run_steps`), models, `Automation\Registry`, `Graph` (validation:
one trigger, reachable nodes, no cycles, known types, required config,
capabilities), `Executor` (walk, branches, record steps), `RunWorkflow` job
(retry/backoff, timeout), delay/resume, idempotency, depth guard,
concurrency limit, dry-run, `EventBus` from `Audit::log`,
`clubarr:workflows` (schedules, resume, recovery). Tests:
`tests/Feature/Automation/{Graph,Executor,Triggers,Reliability}Test.php`.

### M2 Node catalogue
Triggers, conditions, actions above on top of `AccessManager`,
`MemberAdmin`, `ServerSync`, notifications; `Capabilities`; destructive
guard (approval, sweep limit); Seerr approve/decline (store the Seerr
request id). Tests per action, with Plex, Jellyfin, Emby and Silo faked at
the HTTP level, including unsupported capability refusals.

### M3 Admin API
Routes under `admin/automation/workflows` and `admin/automation/runs`:
list, create, update (new version), versions and restore, enable/disable,
validate, dry-run, run now, import/export, templates, runs list with
filters, run detail, retry, approve, cancel. Permissions, audit, throttles.
Tests: permissions, validation, import safety, audit.

### M4 Workflow builder
`AdminWorkflowBuilder.vue` with Vue Flow (lazy chunk): palette with
drag-and-drop, connections with branch handles, node config panel from the
schema, validation shown on nodes, save, versions, enable, dry-run with a
member picker showing step results, import/export, templates. Keyboard
access for adding and connecting nodes (not only drag).

### M5 Automation dashboard
`AdminAutomation.vue`: workflows (active/inactive), success rate, failed,
waiting for approval, upcoming (next schedule slots and delayed runs),
integration status with capabilities, recent runs with search and filters,
run detail with step timeline, retry, approve, cancel.

### M6 Verification and delivery
Translations, accessibility, Playwright screenshots (light/dark,
390/820/1440), upgrade from v0.32.0-beta, audit doc
`docs/audit/intelligent-automation.md`, CHANGELOG, ROADMAP, final review,
PR against main (no merge).
