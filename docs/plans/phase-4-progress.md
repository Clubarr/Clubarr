# Phase 4 – Progress

Resuming in a new session: read [phase-4-member-experience.md](phase-4-member-experience.md) (plan, audit, decisions D1–D7), then this file, then `git status` and `git log --oneline main..HEAD`, and continue from **Next step** below.

- Worktree: `/data/Clubarr-next/.claude/worktrees/feature+member-experience`, branch `feature/member-experience` (from `origin/main` `6ef18cf`, 0.31.0-beta).
- PHP: a static PHP 8.4 runs the suite locally (`PHPRC=$S/php $S/php/php artisan test`, `$S` = the session scratchpad; `PAO_DISABLE=1` for readable tool output). CI still runs on every push.
- CI: every push to `feature/member-experience` runs the full workflow (the owner allowed pushes during the phase). No PR until the end.

## Current phase

Milestone 6 – Discovery and requests (in progress). Milestones 1–4 done and reviewed; M5 done except the public-page restyle (5.2b). The M4+M5 review is still due.

## Done

- [x] Audit, Phase 3 verified as merged (PR #10, CI green on `main`), worktree and branch, plan written.
- [x] Task 1.1 Translation bridge: `support/i18n.js` (`t`, `tc`, `locale`), shared `locale`/`locales`/`translations` (once prop per language + release), `users.locale` preferred by `ApplySiteLocale`, `POST /profile/locale`.
- [x] Task 1.2 Migration `2027_01_10_000100_member_experience_preferences` (locale, notification_preferences, onboarding), `User implements HasLocalePreference`.
- [x] Task 1.3 `resources/css/member.css` (`.mx`, light/dark, `--mx-control` 3:1 borders), `components/member/*` (MemberLayout, MxStatus, MxPoster, MxEmpty, MxSkeleton, MxNotice, MxSection, MxTicket, MxToggle, MxTabs, MxDialog), `AppShell` → `MemberLayout` for member pages, `data-mx-theme` before paint, club font on member pages.
- [x] Task 2.1 `App\Support\MemberNotifications` + every call site tagged (see the commit "Notifications: …").
- [x] Task 2.2 `POST /profile/notifications`, profile prop `notifications` {channels, matrix, discordLinkable, save}.
- [x] M1 review fixes: `User::ownLocale()` vs `preferredLocale()` (own or the site's), admin routes in the site's language, legacy colour overrides in `member.css`, `<html lang>` sync, `tests/js/translations.test.mjs` (+ `mark()`), Danish shell.
- [x] Task 3.1 `App\Services\MemberDashboard` (membership, warnings as keys, deferred stats/fresh/upcoming), `StudioController::member`.
- [x] Task 3.2 `MemberHome.vue` (ticket, quick actions, notices, rails, servers, requests, watch time), `ServerTile`, `TitleRail`, `support/requestStatus.js`; old HomeHero/ServerCard/ResumeRail/RequestList removed.
- [x] M2–M3 review fixes: push for expiry/ended, `tell()` takes closures (member's language), `InvitationUsed` respects access mail, `extension_pending` warning, 'today' forms.
- [x] Task 4.1 `MemberProfile.vue` as tabs (overview, profile + language, security: `TwoFactorPanel`, SSO, browsers; notifications: `NotificationMatrix`, `PushToggle`, Discord, regular mails; membership: pause, move, family, delete), `sso` prop. Old ProfileTwoFactor/ProfilePush removed.

- [x] Task 5.1 `MemberOnboarding` (account, device, app, sign in, watch; `users.onboarding` {device, done, completed_at}; members from before are not asked), `POST /get-started/progress`, `MemberOnboardingTest` (`9568bb2`).
- [x] Task 5.2a `MemberStart.vue` stepper with progress, device choice, sign-in details, finished screen; home asks to finish while pending (`9568bb2`).
- [x] Task 6.1a `Discovery` popular (Seerr trending, else the club's requests in 90 days) and upcoming, deferred `discover` on /requests, `DiscoveryTest` (`2b32af2`).
- [x] CI fix: the request-page test now expects `discover` as the only deferred group (`6d4c052`). Local suite 382/382.

- [x] Task 6.1b title details `GET /requests/title/{type}/{id}` (Seerr and direct; status available/requested/requestable/unavailable, `requested_by_me`, Clubarr poster URLs, safe error) (`b1f66b5`, by a Sonnet subagent).
- [x] M4+M5 review (Sonnet reviewer, findings checked in code first) and fixes (`4f6158a`): onboarding prompt follows the real state and needs accounts, progress under a lock, http(s)-only claim links, Seerr failure cached 60 s, declined/cancelled not popular, Danish catalogue error. Two review points were wrong (locale tests exist; wizard guides are escaped Markdown).

- [x] Tests (Sonnet subagent, `848ade0`): `MemberTwoFactorTest` (18 tests: password and TOTP checks, no secret in props or audit, admin can't disable when required, recovery codes once, isolation, throttle), direct-Radarr title details, Danish request messages. No app bug found.
- [x] Task 5.2b public pages on the member look (Sonnet subagent, `c46f022`): `PublicShell` in `.mx mx-public` with theme toggle; Join, PublicRegistration, SignIn, PasswordReset, ClaimAccount, WaitlistReturn on `mx-*` with `t()` and 98 Danish lines; added to the translations test. Setup and GuestConversation keep their texts inside the new shell.

- [x] Visual check of the 5.2b public pages: sign-in, invitation and apply at 390 and 1440 px in light and dark (12 screenshots in Chromium): no console errors, no horizontal overflow, both themes readable.

- [x] Task 6.2 requests page (Sonnet subagent, `a559841`): `components/member/requests/{DiscoverRails,SearchPanel,TitleDetail,TitleFacts,MyRequests,RequestEntry,QuotaSummary}`, `support/{requestAvailability,requestFilters,inlineFailure}.js`, title details dialog via `studio.requests.title`, type/status filters with counts, quota bar; old CatalogCard, CatalogGridSkeleton, QuotaRing, RequestHistoryItem removed; `tests/js/requests.test.mjs`.
- [x] Fix found in the browser (`09b3eaa`, `c6e5f07`): with Seerr down, "My requests" was empty although the member had requests. Now the requests Clubarr saved show, marked stale with "Status unavailable", a notice and a retry (test first, failed before).
- [x] Fix found in the screenshots (`ce82cfd`): `.mx a` beat `.mx-btn-primary`, so link buttons had light text on the accent in dark mode. Element rules in `.mx` now use `:where()`.
- [x] Screenshot sweep of all 12 member pages (home, my-access, get-started, requests, profile, my-stats, club, wishes, help, my-devices, invite, find) at 1440 light and 390 dark: no console errors, no overflow, every page in the member shell. Local: 414 PHP tests, 49 JS tests, Pint and Larastan clean, build ok.

- [x] M6 review (Sonnet, `537b151`): popular titles counted no Seerr request (NULL status) and merged direct series (tmdb_id 0); closed requests kept a title "Requested"; Seerr "partial" showed as on the server; stale history filters; title id length. All fixed with failing tests first. Not changed: "1 member asked" (no name), mode-switch details edge case.
- [x] Task 7.1 (Sonnet subagent, `8904ae4`, `a311109`, `c714437`): Stats, Club, Wishes, Help, Devices, Invitations, Library on the member look, `MxPagination`, `MxInvitationShare`, 133 Danish lines.
- [x] MemberAccess and AccessHighlights restyled (`f28a2c0`); Task 4.1 had left it on the old look.
- [x] Task 8.1 (`6130fe1`, `0ae46e5`, last commit): `tests/Unit/MemberTranslationsTest.php` over `__()`/`trans_choice()` in member controllers, services, models, mails and `AccountSummary`; 122 Danish lines; "anmodning" for a request everywhere ("ønske" only for wishes).
- [x] Task 8.2: dialog focus in/trap/return and Escape, names, 44 px targets, one h1, heading order on all pages (Chromium, `$S/shots/a11y.mjs`); reduced motion; budget 21–32 kB per member page beyond the shared entry (≤ 60 kB).
- [x] Task 8.3: 72 screenshots (12 pages × 390/820/1440 × light/dark) with demo content, plus Danish at 390 dark and 1440 light; English scan of the Danish pages (`$S/shots/english.mjs`). Fixed: dark-mode link buttons, card lists without padding, server texts in English.
- [x] Task 8.4: `docs/audit/member-experience.md`, CHANGELOG (Unreleased), ROADMAP, development.md, README, CLAUDE.md (member texts need Danish).

## In progress

- [x] Final review (Sonnet) of the 7.1 and MemberAccess commits: no behaviour, security or accessibility regression (forms, confirmations, v-html sources checked); two minor i18n points fixed (hour unit on My access, spoken hours in the statistics chart).
- [x] CI green on `b31057d` (run 47693023424: PHP 8.3, 8.4, PostgreSQL 17, MariaDB 11, Larastan, Docker build/update/restart). Two flaky checks from earlier phases fixed on the way: the Docker fresh-install check (`grep -q` under pipefail, `c35b069`) and the admin search test (random factory emails, `b31057d`).
- [x] PR against main opened (not merged, tagged, released or deployed).

## Acceptance criteria

The Definition of Done from the brief (section 13), checked off here as it is met:

- [x] Member area fully implemented and redesigned
- [x] Every page on real data
- [x] Onboarding works
- [x] Membership and account management work
- [x] Discovery and requests work
- [x] Notification settings work
- [x] Mobile, tablet and desktop verified
- [x] Light and dark mode work
- [x] Danish and English complete
- [x] Existing functionality kept (full suite green)
- [x] Docker build verified (CI)
- [x] Upgrade from Phase 3 tested (migration test + CI container update)
- [x] Documentation updated
- [x] Code review done, no known critical bugs or security problems

## Architecture decisions

See D1–D7 in the plan.

## Changed files

(updated per task)

## Test results

| When | Command | Result |
|---|---|---|
| 2026-12-06 baseline | `npm test` | 13 pass, 0 fail |
| 2026-12-06 baseline | `npm run build` | ok |
| 2026-12-06 baseline | `php artisan test` | not run locally: no PHP on the machine; CI on `main` 0.31.0-beta green |
| 2026-12-06 `086dd38` (M1) | CI: PHP 8.3, 8.4, PostgreSQL 17, MariaDB 11 | 338 passed each; Larastan, Pint, Docker build+update+restart green |
| 2026-12-06 `086dd38` (M1) | `npm test` | 30 pass |
| 2026-12-06 `47666625826` (M2) | CI all jobs | green |
| 2026-12-06 `478da86` (M3–M4 + fixes) | `npm test` | 35 pass; CI see the run for this commit |
| 2026-12-06 `478da86`, `9568bb2`, `2b32af2` | CI | failed: InLocale (`BadMethodCallException`), then the dashboard query count, then the request-page deferred-props test; each fixed in the next commit |
| 2026-12-06 `6d4c052` | local `php artisan test` / `npm test` / Pint / Larastan | 382 pass / 35 pass / clean / clean |
| 2026-12-06 `4f6158a` | local `php artisan test` / `npm test` / Larastan | 392 pass / 35 pass / clean |
| 2026-12-06 `848ade0` | local `php artisan test` / `npm test` / Pint / Larastan / build | 412 pass / 35 pass / clean / clean / ok |
| 2026-12-06 `7b022ec` | CI run 47679125690 (PHP 8.3, 8.4, PostgreSQL 17, MariaDB 11, Larastan, Docker) | all green |

## Known bugs

- Member pages not yet migrated (M3–M7) render inside the new shell with the old `clubarr.css` pieces; some of those (`.pill`, hover colours) are hard-coded for dark and look off in light mode until each page is moved over.

## Deliberate limits (document in the audit)

- Announcements go by the channels the admin picks (mail, Discord), filtered by the member's `system` choice; they are not pushed.
- Ready-to-watch stays mail only (per-request 'email me' box) plus the in-app badge; turning off `request_status` mail also stops it.
- Texts typed by staff (ticket answers, batch messages, wish answers) stay in the language they were written in.
- Components planned but not needed so far: MxCard/MxStat/MxField (CSS classes do the job), ThemeToggle (inside MemberLayout).

## Debugging notes

- CI run 47667440670: the query-count test switched user in one session; `auth.session` signs that out (302). Fresh session in the test.

- CI run 47665484467: (1) `MemberLocaleTest` got 302 because `RequireSetup` sends everything to /setup until an admin exists; the tests now create one. (2) Larastan: inserting `preferredLocale()` separated `serverAccounts()` from its `@return HasMany<ServerAccount, $this>` docblock; restored.
- CI run 47665863298: the test expected a Danish line that `da.json` doesn't have; it now uses the first line in the file.

## Blockers

- No PHP or Docker on the machine: solved by the owner installing PHP; Docker is verified only in CI.
- No headless browser: solved; the owner installed the Playwright plugin, and a headless Chromium runs from the session scratchpad.

## Next step

Phase 4 is complete on the branch; the PR waits for the owner's review and merge. Nothing else is open.

Demo for browser checks: `php -S 127.0.0.1:8897` in `public/` with `DB_DATABASE=$S/p4.sqlite`; member sofie@example.com / Member-pass-1234 (locale da now); Seerr and Tracearr point at the dead 127.0.0.1:9 on purpose; member invites on; posts, wishes, a movie night and a ticket seeded. Scripts in `$S/shots`: `p4all.mjs [out] [da]`, `english.mjs`, `a11y.mjs`.
