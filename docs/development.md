# Development

Laravel 13, Inertia 3, Vue 3 and PHP 8.4 (the Docker image); PHP 8.3 is still
supported and tested.

```bash
composer install
cp .env.example .env && php artisan key:generate
php artisan migrate
php artisan serve
php artisan test          # all tests
vendor/bin/pint           # code style
vendor/bin/phpstan        # static analysis (Larastan)
```

## Branches and release channels

| Branch | Purpose |
|---|---|
| `main` | Stable history: release promotions and verified hotfixes |
| `develop` | Integration branch for the next version; feature and fix PRs target it once it exists |
| `release/X.Y` | Stabilisation of one version: fixes, docs, release candidates |
| `feature/*`, `fix/*`, `hotfix/*` | Short-lived work, merged by PR after green CI |

The Docker workflow publishes `ghcr.io/clubarr/clubarr` only from these
sources. `.github/scripts/release-channel.sh` decides fail-closed, and CI
tests it (`release-channel-test.sh`):

| Channel | Source | Tags |
|---|---|---|
| Stable | `vX.Y.Z` tag on a commit in `main` | `X.Y.Z`; plus `X.Y`, `X`, `stable` and `latest` only when it is the newest of that line or overall |
| Beta / RC | `vX.Y.Z-beta[.N]` or `-rc[.N]` tag on `main` or a `release/*` branch | the exact version; plus `beta` when it is the newest prerelease. Never `stable` or `latest`. |
| Dev | a commit on `develop` after the Tests workflow passed | `sha-<12>`; plus `dev` while it is still the tip of `develop`. The app reports `X.Y.Z-dev.<sha>`. |

Every publish also follows these rules:

- It requires all six CI jobs to have passed on exactly that commit.
- It refuses a version tag that already exists.
- Only one publish runs at a time.
- It checks the moving aliases again just before pushing.

Tags on any other branch, non-version tags, and manual runs outside
`develop` or a release tag publish nothing.

## Release versions

Publish a new release tag from the verified commit on the branch its channel
requires (see above), never from an old feature branch. The Docker workflow passes the tag through VERSION; the
image writes its normalized semantic version to /app/.build-version, and
Laravel uses it for the UI, update check and plugin compatibility. It lives
outside /config and survives neither an image replacement nor a downgrade
incorrectly: each image supplies its own stamp. Non-release/source builds
use the source semantic fallback. CI builds a distinct version and verifies
the booted application's config before and after a restart. Never reuse or
move a published release tag to repair a wrong target; make a new patch tag.

## Release readiness

Every stable, beta and release candidate promotion must include a completed
release readiness section in the pull request. Use the repository's
[PR template](../.github/PULL_REQUEST_TEMPLATE.md), including when a release
PR is created through the API. Dev images do not require a separate release
review. Review the actual candidate, not an earlier branch or an unverified
plan. For stable releases, compare with the previous published stable tag;
for prereleases, compare with the previous applicable prerelease.

Before merging:

1. Select the semantic version and review the public-facing diff. Update
   README features, integration capability descriptions, install examples,
   screenshots and links when affected. Prefer dynamic badges over hardcoded
   current version text. Screenshots must reflect real shipped behavior.
2. Move relevant Unreleased changelog entries into the exact version section;
   include user-visible changes, security updates, breaking changes, known
   limitations and required upgrade steps. Do not advertise abandoned
   experiments or internal roadmaps as shipped features. Historical migration
   and compatibility guidance belongs in the relevant technical guide.
3. Review configuration and environment variables, API and plugin SDK docs,
   supported providers, backup/restore and rollback instructions, and roadmap.
   Check source fallback version, supported plugin/theme versions, Docker
   Compose, Unraid templates (also the official external template repository),
   and persistent paths. Update only what actually changed; record why
   unchanged items are not applicable.
4. Record dependency audits, all six CI results and relevant manual/provider
   and browser verification, including any limitations. Never bypass gates or
   describe unverified behavior as tested.

After merge, confirm green push CI on the exact candidate commit before
creating a new immutable release tag. The existing Docker workflow handles
channel selection, smoke tests and public AMD64/ARM64 verification. The
Release notes workflow synchronizes the changelog to GitHub Releases.
Check the published release notes, Docker tags/digest and pullability,
update the external Unraid listing if required, and communicate the verified
release. Never move a published tag or rebuild an existing immutable version
to correct documentation; documentation-only fixes can synchronize release
notes from main.

This checklist is a required human/maintainer review, not an automatic
guarantee that documentation is accurate. Existing CI and publishing gates
remain unchanged.

## Vue interface

Install the Node dependencies with `npm ci` and compile assets with
`npm run build`. The Docker build compiles the assets and serves them from
the same container. The Vue screens use Inertia and the existing Clubarr
login, admin roles and two-factor setup.

- `/` is the member home and server list.
- `/requests` lets eligible members choose a media server, see their weekly quota and follow requests through Sonarr, Radarr or Seerr.
- `/my-stats` shows the member’s viewing history for the last 30 days or 12 months.
- Member pages (`/`, `/my-access`, `/get-started`, `/requests`, `/profile`, `/my-stats`, `/club`, `/wishes`, `/help`, `/my-devices`, `/invite`, `/find`) and the public pages render in `components/member/MemberLayout.vue` or `PublicShell.vue`, styled by `resources/theme/member.css` (scoped to `.mx`, light and dark, `--mx-*` tokens; element rules in `:where()`). Build member screens from `components/member/*`. Every member text goes through `t()`/`tc()` from `support/i18n.js` (English is the key) and needs a Danish line in `lang/da.json`: `tests/js/translations.test.mjs` and `tests/Unit/MemberTranslationsTest.php` fail otherwise. Admin texts outside the translation test's scanned scope keep the older rule. Automation, insights (including AdminAlertCenter.vue), plugins and security pages in the JS scan also require Danish entries. Inspect the current scan lists in both translation tests; preserve placeholders and run the JS/PHP translation checks before committing.
- `/admin` is the Admin Control Center dashboard; `/admin/system`, `/admin/jobs`, `/admin/backups`, `/admin/roles` and `/admin/audit-logs` are the system pages. Every admin page renders in `components/admin/AdminLayout.vue` (via `AppShell`), styled by `resources/theme/admin.css` (scoped to `.cx`, light and dark).
- `/admin/media-servers` and `/admin/connections` configure servers and API integrations. Direct requests are configured under `/admin/request-settings`.
- `/admin/invitations` supports multi-server invitations, library selection, templates, bulk invitations, and copying, rotating or withdrawing links.

The admin navigation links to these pages. Sign-in, setup, account security and invitation redemption also use Vue.

## Structure

| Where | What |
|---|---|
| `app/MediaServers/` | Talking to media servers. `Contracts/` says what a server can do; `Drivers/` has one class per type; `ServerHttp` is the only HTTP client (timeouts, no redirects, safe errors). |
| `app/Services/` | What Clubarr does: `Redeemer` (an invitation from start to end), `AccessManager` (giving, pausing, removing access), `ServerSync`, `PlexLogin`, `PlexFinder`, `SiteSettings`, `SetupState`, `Audit` (every log line can become an alert: `AdminAlerts`), `Backups`, `Branding`, `NewOnServers`, `UpdateCheck`, `GroupRules`, `LoginGuard` (failed sign-ins, lock, new devices), `AlertChannels`, `MailTexts`, `Retention`, `Watching`, `ComingSoon`, `Tickets`, `MailLog`, `MailInbox` + `Imap` (answers by mail), `Wishes`, `WebPush`, `ActivityFeed`, `MonthlyReport`, `Club`, `Landing` (front page blocks and pages), `Backdrop`, `SiteImages` and `Theme`. |
| `app/Integrations/` | Other programs: Tracearr and Tautulli (both a `WatchSource`), Seerr, Discord. |
| `app/Http/Controllers/Api/` | The REST API (`routes/api.php`, docs/api.md); keys are checked by `AuthenticateApiKey`. |
| `routes/admin.php` | Admin routes, including settings, backups, SMTP, IMAP, mail texts, mail log and newsletters. |
| `routes/member.php`, `routes/public-access.php` | Member pages, login, account security, invitations and setup. |
| `resources/js/` | Vue pages, navigation and shared UI. Admin building blocks (panels, stats, status badges, dialogs, the bar chart, the search) are in `components/admin/`; formatting helpers in `support/format.js`. |
| `app/Support/Permission.php`, `AdminRole.php`, `app/Http/Middleware/AuthorizeAdminRoute.php` | Staff permissions. Every named admin route maps to a permission in `AuthorizeAdminRoute::MAP`; a route missing there is for full admins only, and `PermissionsTest` fails until it is added. Check finer actions with `AdminRole::can($user, Permission::...)`. |
| `app/Services/Jobs/`, `app/Services/Admin/Dashboard.php` | The job manager (history in `job_runs`, failed jobs, retries, cleaned errors) and the dashboard's numbers and attention list. |
| `app/Models/`, `app/Enums/` | Data. Secrets use the `encrypted` cast. |
| `app/Console/Commands/` | `clubarr:check-access` (hourly), `clubarr:check-servers` (every 5 minutes; also fetches "New on the server"), `clubarr:stream-limits`, `clubarr:waitlist`, `clubarr:backup` (`--scheduled` every 10 minutes: backs up when the schedule under Backups says one is due), `clubarr:check-update` (daily), `clubarr:setup-token`. |
| `app/Jobs/` | Queued work: admin alerts (one job per channel) and messages to members. |
| `docker/` | The container: entrypoint, nginx, PHP-FPM, supervisord. |
| `lang/da.json` | Danish for all member texts and admin pages covered by the translation tests; English keys are the source. Tests check missing entries and placeholders. |

## Adding a server type

1. A case in `App\Enums\ServerType` with its driver class.
2. A driver in `app/MediaServers/Drivers` implementing `MediaServerDriver`
   and one of `CreatesUsers`, `SharesWithPlexAccounts` or `UsesClaimLinks`
   (or a new one, handled in `AccessManager::provision()`).
3. Use `ServerHttp` for every call; refuse to change the server's
   administrators.
4. Tests with `Http::fake()` in `tests/Feature/MediaServers`.

## Tests and CI

`.github/workflows/tests.yml` runs on every pull request and push:

- PHPUnit on PHP 8.3 and 8.4, Pint, Larastan, `composer audit` and
  `npm audit`, the Vue build and `npm test` (admin components and helpers
  with `node --test`; `.vue` files compile with Vue's own compiler through
  `tests/js/vue-loader.mjs`, so no test packages are needed).
- The same tests on PostgreSQL 17 and MariaDB 11, with the migrations run
  up, one step back and up again.
- The Docker image built for amd64 and arm64, then
  `.github/scripts/container-smoke.sh`: an installation of the released image
  is updated (data kept, a backup made first), `/up` and the four programs
  (nginx, PHP-FPM, scheduler, queue) are checked, the container stops
  gracefully and starts again, and a fresh install with PUID 99/PGID 100 gets
  a setup token. The release workflow runs the same script before it pushes.

In tests, loading a relation one model at a time (N+1) fails the test
(`Model::preventLazyLoading()` in `tests/TestCase.php`): eager-load it.
`SchemaTest` fails for a foreign key without an index and for an encrypted
attribute in a column that may be too short.

## Rules

- Authorize every action and scope records to the signed-in user where appropriate. Validate browser input on the server.
- Secrets: the `encrypted` cast, `$hidden` on models, never in logs, the audit
  log or exceptions.
- Every change to members or servers goes through a service and is logged
  with `Audit::log()`.
- Texts in English with `__()`. A Danish line in `lang/da.json` is welcome but not required.

## Repository migration

The canonical product repository is `Clubarr/Clubarr`. Official images are published to `ghcr.io/clubarr/clubarr`; the old namespace is the temporary upgrade-test baseline. See [the migration guide](repository-migration.md). CI/release smoke tests use the repository variable `CLUBARR_UPGRADE_IMAGE` (defaults to the legacy beta). Switch the variable only after the new public image is verified. No legacy namespace publication is implied.
