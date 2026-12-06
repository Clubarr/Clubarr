# Roadmap

Clubarr Next on its way from beta to a production release. Each phase ends
with a release; open items from the [foundation audit](audit/foundation-audit.md)
are placed in the phase that takes them on. The stack stays as it is: Laravel,
Inertia and Vue 3 in one Docker container, SQLite by default, Unraid
supported.

## 1. Foundation & Stability — done on `feature/foundation-stability`

A sound base to build on: a supported runtime, an image tested before it is
published, a database that copes with several users at once, and updates that
can always be undone.

- Alpine 3.24 and PHP 8.4; dependencies installed against the real PHP
  (no `--ignore-platform-reqs`); tests, docs and sources left out of the
  image; graceful stop in 30 s.
- CI on every pull request: PHP 8.3 and 8.4, PostgreSQL 17 and MariaDB 11,
  the Docker image built for amd64 and arm64 and checked by updating the last
  release, stopping and restarting it. Releases are only pushed after the
  same checks.
- SQLite in WAL mode with a busy timeout and immediate transactions; an index
  on every foreign key; safe restores; a backup before every update that
  migrates.
- Media server reads tried again after passing failures; `/up` checks the
  database; logs never carry tokens or passwords.
- Repository references and the update check fixed.

## 2. Security & Reliability

Close the remaining gaps and make long work resumable.

- Mass sends (messages, newsletters) record progress per member and resume
  after a restart (audit L4); mass sends on their own queue or worker so
  alerts and password links never wait behind them (L5).
- A nonce-based Content Security Policy without `unsafe-inline` (L8).
- A Checks warning when `APP_URL` is https but secure cookies are off (L6).
- Bounded catalog poster cache: size cap and short TTL for misses (L7).
- Every migration can be rolled back (L3), checked in CI.
- Larastan to level 8 with a baseline, PHPUnit 13, Laravel's latest 13.x,
  Composer package renamed (L9).
- Load test of SQLite in WAL mode with realistic member counts; document the
  limits and when to choose PostgreSQL or MariaDB.
- A short circuit breaker for a media server that is down, so pages that
  touch it answer at once instead of waiting for the timeout.
- Dependency and image scanning (e.g. Trivy) in CI; signed images.

## 3. Admin Control Center

One place to see and steer the club.

- A dashboard of what needs attention across servers, members, requests,
  mail and jobs, with direct actions.
- Job and queue view: running, waiting and failed jobs, with retry.
- System health: database size and WAL, disk space in `/config`, backups and
  their age, scheduler heartbeat, versions.
- Backups: scheduled downloads to another location, verify a backup without
  restoring it, restore preview.
- Audit log search and export; role management with finer permissions than
  admin and moderator.

## 4. Member Experience

The member side as the place members come back to.

- Onboarding that adapts to each server and device, with progress the member
  can return to.
- Account and access at a glance: what each server gives them, until when,
  and what to do when something fails.
- Notifications the member chooses (mail, push, Discord) per kind.
- Accessibility (WCAG 2.2 AA) and performance budgets for the Vue pages.
- Complete Danish translation, and a way to add more languages.

## 5. Integration Engine

One consistent way to talk to the outside world.

- A shared integration layer for Jellyfin, Emby, Plex, Silo, Seerr, Sonarr,
  Radarr, Tracearr, Tautulli and Discord: retries, timeouts, health and rate
  limits defined once, and contract tests per integration.
- Webhooks in from media servers and Seerr instead of polling where they
  support it.
- Outgoing webhooks and a documented, versioned API for automation.
- Easier to add a server type or integration (a documented driver contract).

## 6. Production Release

1.0: supported for real clubs.

- Upgrade path tested from every beta still in use, and from Clubarr (the
  original) to Clubarr Next.
- Documentation for install, update, backup and restore, reverse proxies and
  the optional databases; a security policy with response times.
- Semantic versioning and release notes from the changelog; stable and beta
  image tags.
- A final external security review of sign-in, invitations, the API and
  backups.
