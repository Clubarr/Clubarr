# Admin Control Center (Phase 3)

Branch `claude/admin-control-center-phase-3-f3hnj3` (asked for as
`feature/admin-control-center`; the session could only push to this name),
December 2026, on `main` after v0.30.0-beta.

Checks run on this branch: 329 PHPUnit tests passing on SQLite and
PostgreSQL 17 (MariaDB runs in CI), Pint and Larastan clean, the Vue build,
13 interface tests (`npm test`), and an upgrade of a v0.30.0-beta database.
The Docker image could not be built inside this session because the Alpine
package mirror is not reachable from it. CI builds it and runs
`container-smoke.sh` on every pull request: it updates the released `:beta`
image (v0.30.0-beta), checks `/up` and the four programs, then stops and
restarts the container.

## What was built

| Area | Where | Notes |
|---|---|---|
| Design system | `resources/css/admin.css`, `resources/js/components/admin/` | Scoped to `.cx` (the admin shell), so member pages and site themes are untouched. Light and dark tokens; the choice is stored per browser, and the system setting applies until one is made. It is set before the first paint (nonce script in `inertia.blade.php`). Components: `AdminLayout`, `CommandPalette`, `Panel`, `Stat`, `StatusBadge`, `EmptyState`, `Skeleton`, `Tabs`, `Meter`, `Notice`, `ConfirmDialog`, `BarChart`. |
| Shell | `AppShell.vue` → `AdminLayout.vue` | A collapsible sidebar (remembered) grouped into People, Media and System, which becomes a drawer on phones. The top bar has the search, the theme switch and an account menu. A link is shown only when the server sends its URL, and the server sends URLs only for what the role may open. The existing admin pages render inside the shell without changes to their code. |
| Search | `GET /admin/search`, Ctrl/Cmd+K | Pages are matched in the browser. Members, invitations, servers and support threads come from the server, at most 5 of each, filtered by permission and `AdminRole::mayHandle`. Matching ignores case on every database. |
| Dashboard | `AdminDashboardController`, `Services/Admin/Dashboard` | Real data only, deferred in three groups (numbers, health, activity) with skeletons. It shows memberships (active, expired, ending in 7 or 30 days), invitations, the waiting list, requests, backups, media servers, the system summary and version, jobs per day, recent activity and streams. A prioritized attention list orders items as critical, warning, to do, then info. Quick actions depend on permissions. |
| System health | `/admin/system`, `AdminSystemHealthController` | Built on `SystemHealth` schema 1, extended additively: a `disk` component, a top-level `update` key, and `schedule`, `keep` and `mirror` on backups. It shows the database driver, latency, journal mode, size, WAL and migrations; disk space; queue workers and backlog; scheduler heartbeat; backups; media servers with last sync; outside services; and installed against newest version. |
| Jobs & queues | `/admin/jobs`, `Services/Jobs/*` | Per-queue cards (critical, default, bulk) with worker state, waiting, delayed, running, oldest wait and failed. Tabs: running and waiting, failed (search, retry, retry all capped at 100, remove), history, and timings (average, p95 and wait over 7 days, computed in PHP so it works on any database). History lives in `job_runs`, written by queue event listeners and kept 14 days (Housekeeping prunes it). |
| Backups | `/admin/backups`, `Services/Backups` | Schedule (off, every 6 h, every 12 h, daily, weekly, at a set time) and how many copies to keep. The `clubarr:backup --scheduled` command runs every 10 minutes and backs up when one is due. The external destination is a second folder (a mounted share or another Unraid disk); paths inside the app, `public`, `storage` or the backup folder are refused. History marks scheduled, before-update and before-restore copies. Verify opens a copy read-only and checks integrity, required tables and migrations. The restore preview compares counts (members, admins, servers, invitations, requests, audit entries) now and in the backup, for a copy on the server or an uploaded encrypted file. A restore needs the preview to pass, a checkbox and a confirm dialog. Encrypted downloads are unchanged. |
| Audit log | `/admin/audit-logs` | Filters by text (action, IP, details, actor, ignoring case), area, action, person, date range and order. CSV export follows the same filters, is capped, is logged, and guards against formula injection. |
| Roles | `/admin/roles`, `Support/Permission`, `Support/AdminRole`, `StaffRole` | 24 permissions in 5 groups. Built-in roles: Admin (everything), Moderator (unchanged from before), Support, Operator and Auditor. Full admins can add custom roles. A permission matrix shows every role at once. |

## Permissions: enforced on the server

- `AuthorizeAdminRoute` maps every named admin route to a permission. A route
  that is not mapped is open to full admins only, so new routes are safe by
  default. `PermissionsTest` fails if an admin route has no entry.
  Controllers check again for finer actions, such as exporting members,
  member groups, retrying jobs and managing backups.
- Backward compatible: `admin_role = null` means full admin, as before. A
  moderator keeps exactly the pages and actions they had, and existing tests
  for moderators pass unchanged. Role fields posted by someone without
  `admins.manage` are ignored, as before.
- Escalation: only full admins make, change or remove roles and API keys.
  Staff with `admins.manage` can give only roles whose permissions they hold
  themselves (`AdminRole::mayGive`), and can never touch full admins
  (`mayHandle`). Disabled staff lose everything.
- Custom roles are stored in `staff_roles`; `users.admin_role` holds their
  key. A role still held by someone can't be removed.

## Security review of the new parts

- No secrets in props, logs or the audit log. Job errors are reduced to the
  class and a cleaned message: tokens, `key=`/`token=` values, emails and file
  paths are redacted, and messages are cut to 300 characters
  (`JobErrors::clean`). Tested with a failing job whose message carries a key.
- Retry runs only for a job class that still exists. It goes through
  `queue:retry` and is logged. Retry-all is limited to 100 jobs, needs
  confirmation, and is throttled.
- Backup verify and preview never write. They open the SQLite file with
  `SQLITE_OPEN_READONLY`, and an uploaded file is decrypted to a temporary
  file that is removed afterwards. Errors name the problem, not the path.
- Every new POST route is throttled. Every new page and endpoint is behind
  admin 2FA (`RequireAdminTwoFactor`) and the route map.
- The search returns only what the viewer could open. Its LIKE patterns are
  escaped and limited to 80 characters.

## Accessibility and performance

- Skip link, landmarks, `aria-current` in navigation and tabs, and visible
  focus. Native `<dialog>` for confirmations and search, so focus stays
  inside and Escape closes them. The search is a combobox with
  `aria-activedescendant`.
- A status always comes with an icon and a word, never colour alone. Charts
  have `role="img"` with a title, a hover tooltip, a legend when there are
  two series, and a table for screen readers. Their colours pass the dataviz
  palette checks (lightness, colour-vision separation and contrast) in light
  and dark. Every text and background token pair passes WCAG AA (4.5:1).
- `prefers-reduced-motion` turns off the shimmer and drawer transitions.
  `forced-colors` keeps status and current-page borders.
- The dashboard sends its numbers deferred, so the shell and quick actions
  paint at once. Pages are split per route by Vite: AdminHome is 4.7 kB
  gzipped and the shared shell 9.3 kB. No new npm or Composer packages were
  added. The interface tests use Node's built-in test runner and Vue's own
  compiler.

## Upgrade from v0.30.0-beta

A database created and filled by v0.30.0-beta (an admin, a moderator, a
member, settings and a backup) was updated with this branch the way the
container does it: `clubarr:backup --before-update`, then `migrate`. Results:

- a backup was made first;
- one migration ran (`staff_roles`, `job_runs`);
- the admin stayed a full admin;
- the moderator kept the same 7 permissions;
- settings and backups were kept;
- health was `ok`;
- the old backup verified as usable, with 1 migration to run after a
  restore.

The migration rolls back and runs again cleanly. Both new tables are plain
columns plus one JSON column, created on SQLite, PostgreSQL and MariaDB the
same way as the existing tables.

## Not in this phase

- The member area is unchanged, as agreed.
- Backups go to a second folder, not to a cloud service, because that would
  need new dependencies and stored credentials. A mounted share covers NAS
  and Unraid setups.
- The older admin pages take the new surfaces, type, buttons, tables and
  dark mode through the shell and scoped CSS. They were not rewritten one
  by one. Settings, mail and website pages are the next candidates.
- The theme is chosen per browser, not stored on the account.
