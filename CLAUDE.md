# Clubarr: notes for working on this repository

- Read docs/development.md (structure and rules) and docs/security.md before
  changing anything that touches sign-in, invitations or media servers.
- Before a commit: `php artisan test` and `vendor/bin/pint --test` pass.
  Texts are English with `__()` (PHP) or `t()` (Vue). Admin texts need no
  Danish line in lang/da.json (the owner chose to stop adding them);
  member texts do (Phase 4, decision D7), and
  tests/js/translations.test.mjs and tests/Unit/MemberTranslationsTest.php
  fail without them. Pages added since Phase 5 (automation, insights,
  plugins, security) are translated too and are in that test. Check the actual
  scanned file lists before adding any UI/PHP translation key; in particular,
  AdminAlertCenter.vue requires Danish strings. Preserve placeholders.
  Run `npm test` and the PHP translation tests before committing.
- Secrets never go in logs, the audit log, exceptions, Livewire public
  properties or the browser.

## Development planning

Internal plans, decisions, progress notes and agent handoffs are kept in the maintainers' private development workspace, not in this repository. Public technical documentation (docs/*.md, docs/plugins, docs/audit) stays here.

## Permanent rules (every phase)

- Stack stays: Laravel, Inertia, Vue 3, one Docker container (Unraid), SQLite
  by default with PostgreSQL and MariaDB tested in CI. No mandatory extra
  containers or services; no dependency for what a few lines do.
- Everything that must survive a container update lives in `/config`
  (database, app.key, backups, plugins).
- Backwards compatible: migrations are additive and roll back; existing
  behaviour changes only when an admin turns something on.
- Real data only in production code: a value the data can't give is shown as
  "not available", never invented. Fakes belong in tests.
- Danish and English, light and dark mode, WCAG 2.2 AA, responsive
  (390/820/1440) for every new page.
- Every route needs a permission in `AuthorizeAdminRoute::MAP` (a test
  enforces it); a feature never does more than its user may do by hand.
- Tests first for new logic; run targeted tests while working and the full
  suite, Pint, Larastan (`vendor/bin/phpstan analyse`), `npm test` and
  `npm run build` before pushing. Never claim a test passed that did not run.
- Never merge, tag, release or deploy without the owner asking.
- Each phase's plan and progress notes live in the maintainers' private
  workspace; the public result is `docs/audit/<phase>.md`, CHANGELOG
  (Unreleased) and ROADMAP.
- Resuming work: read this file, the private phase plan and progress file, and
  `git status`/`git log`, then continue from the next unfinished step.
- Plugins with backend code are trusted code with full system access: never
  describe them as sandboxed. Language packs and themes are data only.
- Security enforcement (Phase 8): new access policies start in monitor
  mode; suspensions and revocations need the admin's explicit switch;
  never claim a server enforces what its API can't do (mark it
  "monitored only"); one suspicious signal is never proof of sharing.
