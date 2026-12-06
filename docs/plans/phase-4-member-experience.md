# Phase 4 – Member Experience: Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task by task. Steps use checkbox (`- [ ]`) syntax. Progress lives in [phase-4-progress.md](phase-4-progress.md): read both before you start.

**Goal:** Turn the member side of Clubarr Next into a standalone streaming-style product: a new member design system (light and dark), a personal dashboard, guided onboarding, a complete account area, discovery and requests, per-member notification choices, and complete Danish, all on real backend data.

**Architecture:** Laravel 13 + Inertia 3 + Vue 3 stay. The member side gets its own design layer (`resources/css/member.css`, scoped to `.mx`, the same way Phase 3 scoped the admin side to `.cx`), its own shell (`components/member/MemberLayout.vue`) and its own building blocks (`components/member/*`). It keeps the club's accent colour and font from `Theme`. The server stays the only source of data: controllers pass props that already exist where they can, and new data comes from the existing services (`Requests`, `DirectRequests`, `NewOnServers`, `ComingSoon`, `MemberHistory`, `WizardSteps`, `InvitationProgress`, `AccessManager`, `SelfService`, `WebPush`, `DiscordSync`). Two small backend additions carry the new features: a per-member notification matrix (`App\Support\MemberNotifications`) behind the existing fan-out `MemberRequests::tell()`, and a frontend translation bridge (shared `translations` + `t()`), with an optional per-member language.

**Tech Stack:** PHP 8.3/8.4, Laravel 13, Inertia 3, Vue 3.5, lucide-vue-next, Vite 7, PHPUnit 12, `node --test` with the existing Vue loader. No new dependencies.

**Spec:** the Phase 4 task description (sections 1–14) as given by the owner on 2026-12-06, together with the roadmap entry "4. Member Experience" in [docs/ROADMAP.md](../ROADMAP.md). The audit findings are below.

## Audit (2026-12-06)

- **Phase 3 is done:** PR #10 "Admin Control Center (Phase 3)" was merged on 2026-12-06 and released as 0.31.0-beta (`6ef18cf`). CI on `main` is green (Tests, Release notes). No blocker.
- **Branch:** `feature/member-experience`, in the worktree `.claude/worktrees/feature+member-experience`, from `origin/main` at `6ef18cf`. The main checkout (`/data/Clubarr-next`, branch `feature/security-reliability`) had no local changes and was not touched.
- **Baseline:** `npm test`: 13/13 pass. `npm run build` passes. The PHP suite can't run on this machine: there's no PHP, Composer or Docker, and downloading a PHP binary was blocked by the permission system. The owner chose to (a) install a static PHP 8.4 under `~/.local/php` themselves and (b) let feature-branch pushes run the full CI (PHP 8.3/8.4, PostgreSQL 17, MariaDB 11, Docker amd64/arm64 build, update, restart). The PHP baseline is recorded in the progress file once it has run.
- **Member side today:** 12 member pages (`MemberHome`, `MemberAccess`, `MemberStart`, `MemberProfile`, `MemberRequests` (541 lines), `MemberLibrary`, `MemberStats`, `MemberClub`, `MemberWishes`, `MemberHelp`, `MemberDevices`, `MemberInvitations`) plus `Join`, `SignIn`, `PublicRegistration`, `PasswordReset`, `ClaimAccount`, `WaitlistReturn`. They render in `AppShell.vue` (a sidebar), styled by `resources/css/clubarr.css` (dark only, `color-scheme: dark`, terse global classes) with the site theme variables (`--base`, `--accent`, `--panel`, …) from `inertia.blade.php` and `Theme`.
- **Reusable:** every data path the spec asks for already exists in a service. Member home: accounts, expiry, quota, resume, recent requests, announcements, maintenance. Requests: `Requests`/`DirectRequests`/Seerr, quota, availability, already requested, watch links. Upcoming: `ComingSoon` (Sonarr/Radarr calendar, 14 days). New: `NewOnServers`. Highlights: `MemberHighlights`. Onboarding: `WizardSteps`, `InvitationProgress`, `ServerType::apps()`, the Plex/claim flows in `JoinController`. Account: profile update with password (`Password::min(10)`), 2FA (`MemberTwoFactorController`), sessions, family users, pause/resume, move server, Discord link, web push subscribe, email change by signed link. SSO: `SingleSignOn` (sign-in by OIDC; linking rules from Phase 2).
- **Gaps found:**
  1. Notifications: `MemberRequests::tell()` sends every member message to Discord, web push and mail at once. A member can only switch the digest, newsletter and episode alerts. No per-event or per-channel choice. `CheckAccess` and `SendAnnouncement` call `DiscordSync::tell()` directly.
  2. Translation: no Vue text is translated (all English literals); the locale is site-wide only (`ApplySiteLocale`); `lang/da.json` has 569 lines for server texts. CLAUDE.md says new Danish lines aren't required. The owner's Phase 4 brief asks for complete Danish and English, and that newer instruction wins for Phase 4 texts.
  3. Light mode: the member side is dark only.
  4. Discovery: no "popular" list. Seerr can give one (`/api/v1/discover/trending`); without Seerr, "popular in the club" can be counted from `media_requests`.
  5. Onboarding: `MemberStart` is a static list of guides; no steps, no device choice, no progress the member can come back to.
- **Technical debt and regression risks:** `AppShell.vue` serves both member and older admin pages (the admin branch delegates to `AdminLayout`), so the member shell must be replaced without breaking the admin branch. `clubarr.css` global classes (`.button`, `.surface`, `.pill`, …) are used by public pages and older admin pages; the member CSS must be scoped and must not change them. The site themes (`foyer`, `streaming`, `midnight`, `classic`) and custom CSS hook into these classes; `.mx` must read `--accent`/`--on-accent`/font from them. Route names are `filament.app.*` (historic); keep them. `preventLazyLoading` is on in tests, so new queries must eager-load.

## Approaches considered

1. **Restyle in place** (edit `clubarr.css` and each page): least code, but it changes public and admin pages that share the global classes, and keeps the "admin panel" sidebar look. Rejected: it causes regressions and doesn't meet "not an admin panel".
2. **A separate member SPA/bundle:** full freedom, but it duplicates Inertia setup, auth and shared props, and adds build complexity. Rejected: it violates "keep Inertia, avoid duplication".
3. **A scoped member layer on the same stack (chosen):** `.mx` design tokens and components next to `.cx` (Phase 3's pattern), a new `MemberLayout` that `AppShell` uses for member pages, and pages migrated one at a time onto it. It's the same pattern the project already accepted, it's backward compatible, and it can be shipped page by page.

Translations: a dependency (vue-i18n) was rejected because the brief says to avoid unnecessary dependencies. Instead, `HandleInertiaRequests` shares the active locale's JSON lines, and a tiny `t(text, replacements)` in `resources/js/support/i18n.js` uses the English text as the key, exactly like Laravel's `__()`. That way one `lang/da.json` serves both PHP and Vue, and adding a language means adding `lang/<code>.json` plus one entry in `ApplySiteLocale::LOCALES`.

## Decisions (made autonomously; the owner asked not to be asked about these)

- **D1 Member design system "Marquee":** `.mx` scope, its own tokens in light and dark. The accent comes from the club (`--accent`), ink and paper in light mode, a warm near-black in dark mode, a poster-led layout, a top bar on desktop and a bottom tab bar on mobile (≤ 860px), no sidebar. Status always shows an icon and a word. The light/dark choice is kept per browser (`mx-theme`) and falls back to the system; it's set before paint like `cx-theme`.
- **D2 Language per member:** a new nullable `users.locale` column (`en`, `da` or null = the site's language). `ApplySiteLocale` prefers the signed-in member's value. Mails sent to a member are sent in their locale (`HasLocalePreference` on `User`).
- **D3 Notifications:** a nullable `users.notification_preferences` JSON column. Its shape is `{event: {channel: bool}}`. Events: `membership` (expiry, ended, extended, paused, inactivity), `access` (access given, changed, removed; setup reminders), `requests` (request submitted or declined, wishes), `request_status` (ready to watch, new episodes), `system` (announcements, messages from staff, support answers), `operations` (maintenance, movie nights). Channels: `mail`, `discord`, `push`. Null or a missing key means **on**, so the current behaviour is unchanged for every existing member (backward compatible). Security mails (new sign-in, email change, password reset, invitation links) always go out and aren't in the matrix. A channel only shows when it's set up for the site **and** for the member: mail when `mail_enabled`, Discord when the bot is set up and the member has linked an account, push when VAPID is set up (the member subscribes in the same panel).
- **D4 Popular:** Seerr trending when requests run through Seerr; otherwise "popular in the club" = the most requested titles in the last 90 days from `media_requests` (real data). The section is hidden when neither has data.
- **D5 Onboarding progress:** derived from the real state (`InvitationProgress::state`, account statuses, claim URLs). The only stored value is the member's chosen device and which guide steps they ticked off, in a nullable `users.onboarding` JSON column (`{device: string|null, done: string[], completed_at: ?string}`). The member can resume at `/get-started` at any time. The dashboard shows "Finish setting up" until it's complete.
- **D6 No mock data:** every section renders a real empty state, or is left out, when its integration isn't set up or returns nothing.
- **D7 Danish:** every text the member side shows (Vue and PHP) gets a line in `lang/da.json`. A test fails when a member page uses `t('…')` without a Danish line (scoped to member pages and member components, so admin pages keep the old rule from CLAUDE.md).

## Global Constraints

- Keep Laravel, Vue 3, Inertia, all existing features and routes, the integration architecture, the Docker architecture and Unraid compatibility.
- No new runtime or dev dependencies.
- Migrations: additive, nullable, reversible (`down()`), tested on SQLite, PostgreSQL and MariaDB by CI.
- Every member endpoint: `auth` + `EnsureActiveMember`, scoped to `$request->user()`, input validated on the server, throttled like its neighbours, changes logged with `Audit::log()`.
- No secrets in props, logs, the audit log or exceptions.
- Texts: English source with `__()` (PHP) and `t()` (Vue). Every member text also gets a line in `lang/da.json` with the same placeholders.
- Before every commit: `php artisan test`, `vendor/bin/pint --test`, `npm test`, `npm run build`. Larastan before every milestone review.
- WCAG 2.2 AA: contrast ≥ 4.5:1 for text (3:1 for large text and UI), visible focus (2px), targets ≥ 24×24 px, keyboard access, `prefers-reduced-motion`, labelled landmarks and controls.
- Images: `loading="lazy"`, `decoding="async"`, width and height set.

## Review Focus

1. **A member with no media server account, or an expired or disabled member:** dashboard, requests and onboarding show a clear state and an action, never an error or empty grid. Tests: `test_dashboard_for_member_without_accounts`, `test_dashboard_for_expired_member` (Task 3.1).
2. **Integrations down or not configured (Seerr, Sonarr/Radarr, Tautulli/Tracearr):** the page renders; only the affected section shows a retry or is left out. Tests use `Http::fake` with 500s (Tasks 3.1, 6.1).
3. **Another member's resources:** a member can't read or change another member's server account, request, onboarding or preferences by ID. Authorization tests in every task that adds an endpoint.
4. **Existing members after the upgrade:** null `notification_preferences`, `locale` or `onboarding` behaves exactly like 0.31 (all notifications on, the site's language, no onboarding nag for members whose accounts are already active). Test: `test_existing_member_defaults_after_upgrade` (Task 2.1) and the migration test (Task 1.2).
5. **Long and missing values:** long server or title names, missing posters, a null expiry (no end) and 0/unlimited request quotas render without overflow or a misleading "0". Component tests (Task 1.3) and dashboard tests (Task 3.1).

---

## Milestone 1 – Foundations

### Task 1.1: Frontend translation bridge

**Files:** Create `resources/js/support/i18n.js`. Modify `app/Http/Middleware/HandleInertiaRequests.php` and `app/Http/Middleware/ApplySiteLocale.php`. Test: `tests/js/i18n.test.mjs`, `tests/Feature/Members/MemberLocaleTest.php`.

**Interfaces:** Produces `t(text: string, replace?: Record<string,string|number>): string`, `tc(text: string, count: number, replace?)` (the `one|other` pipe form, like Laravel's `trans_choice`), `locale(): string` and `setTranslations(lines, locale)` (used by tests). The Inertia shared props get `locale` (string), `locales` (`{code: label}`) and `translations` (object, empty for `en`), each a lazy closure computed once per request.

- [ ] JS test: `t('Hello :name', {name: 'Ana'})` → `Hello Ana`. With `setTranslations({'Hello :name': 'Hej :name'}, 'da')` → `Hej Ana`. An unknown key returns the key. `tc('{1} :count title|[2,*] :count titles', 3)` → `3 titles`.
- [ ] Implement `i18n.js`: read `usePage().props.translations` when it's available; the module also keeps a fallback store for tests.
- [ ] PHP test `MemberLocaleTest`: `test_shared_props_carry_danish_lines_when_site_is_danish`, `test_member_locale_overrides_site_locale` (needs Task 1.2), `test_english_shares_no_lines`.
- [ ] Implement: `ApplySiteLocale` uses `$request->user()?->locale` when it's in `LOCALES`, otherwise the site setting. `HandleInertiaRequests::share` adds the three props; the translations are read from `lang/{locale}.json` and cached in memory per request.
- [ ] Commit `Member i18n: Vue texts translated from lang/*.json, language per member`.

### Task 1.2: Migration for member preferences

**Files:** Create `database/migrations/2027_01_10_000100_member_experience_preferences.php`. Modify `app/Models/User.php`. Test: `tests/Feature/Database/MemberExperienceMigrationTest.php`.

**Interfaces:** Produces `users.locale` (string 8, nullable), `users.notification_preferences` (json, nullable, cast `array`) and `users.onboarding` (json, nullable, cast `array`). `User implements HasLocalePreference` with `preferredLocale(): ?string`.

- [ ] Test: the columns exist after migrating; `down()` removes them; an existing user row keeps every value (insert before `up()` by running the migration on a fresh table with `Artisan::call('migrate:rollback', ['--step' => 1])` then `migrate`).
- [ ] Implement the migration and casts; `SchemaTest` must stay green.
- [ ] Commit.

### Task 1.3: Member design system and building blocks

**Files:** Create `resources/css/member.css` and `resources/js/components/member/{MemberLayout,MxCard,MxSection,MxSkeleton,MxEmpty,MxNotice,MxStatus,MxPoster,MxPosterRail,MxStat,MxTabs,MxDialog,MxField,MxToggle,ThemeToggle}.vue` and `resources/js/support/memberTheme.js`. Modify `resources/js/clubarr.js` (import `member.css`), `resources/views/inertia.blade.php` (set `data-mx-theme` before paint) and `resources/js/components/AppShell.vue` (member branch renders `MemberLayout`). Test: `tests/js/member-components.test.mjs`.

**Interfaces:** `MemberLayout` props are `{ title, site, viewer, urls, current }` (the same as AppShell), with slots `default`, `hero` and `actions`. Navigation: Home, Discover (requests/find), Library (my requests), Access, Club, Help, and an account menu (Profile, Notifications, Security, Language, Theme, Admin, Sign out). On mobile it's a bottom bar with 5 items plus "More". `MxStatus` props are `{ status: 'active'|'pending'|'inactive'|'unavailable'|'expired'|'ok'|'warn'|'fail'|'info', label? }`, and it always renders an icon and a word. `MxPoster` props are `{ src?, title, year?, width=160 }`: a lazy `<img>` with a title-initial fallback, never a broken image. `MxEmpty` props are `{ title, body?, icon? }` with an action slot. `MxSkeleton` props are `{ lines?, poster?, count? }` and use `aria-busy`.

- [ ] JS tests: status carries a word and an icon; the poster without `src` renders the fallback and with `src` renders `loading="lazy"`; the empty state renders its title; the layout marks the current item with `aria-current="page"` and has a skip link and `<nav aria-label>`; the theme toggle has a pressed state and an accessible name.
- [ ] Implement the tokens (light and dark) and components; contrast is checked with a small script (`tests/js/contrast.test.mjs`: the light and dark text/background and muted/background pairs ≥ 4.5).
- [ ] Commit `Member design system: tokens, shell and building blocks`.

**Milestone 1 review:** superpowers:requesting-code-review on the milestone diff. Fix the findings, update the progress file and push (CI).

## Milestone 2 – Notifications (backend first)

### Task 2.1: Per-member notification matrix

**Files:** Create `app/Support/MemberNotifications.php`. Modify `app/Services/MemberRequests.php` and every `tell` caller (see the audit list in the progress file), `app/Console/Commands/CheckAccess.php`, `app/Jobs/SendAnnouncement.php`, `app/Services/DirectRequests.php` (RequestedMediaReady), `app/Console/Commands/SendNewEpisodes.php`. Test: `tests/Feature/Members/NotificationPreferencesTest.php`.

**Interfaces:** `MemberNotifications::EVENTS` (list of the 6 event keys from D3), `::CHANNELS = ['mail','discord','push']`, `::wants(User $u, string $event, string $channel): bool`, `::availableChannels(User $u): list<string>`, `::matrix(User $u): array` (for the UI) and `::save(User $u, array $input): void` (validates the keys, stores only booleans, audits `member.notifications_changed`). `MemberRequests::tell(User $user, string $subject, string $text, string $event = 'system')`: the default keeps the old callers working.

- [ ] Tests: `test_existing_member_defaults_after_upgrade` (null → all on); `test_turning_off_discord_for_requests_skips_discord_only` (`Http::fake` for Discord, `Notification::fake` for mail, a WebPush spy); `test_unknown_events_and_channels_are_ignored`; `test_security_mails_ignore_preferences` (NewSignIn still sent); `test_ready_request_mail_respects_request_status_mail_off`; `test_unconfigured_channel_is_not_offered`.
- [ ] Implement, and pass the event at each call site (expiry and ended → `membership`; extension → `membership`; inactivity → `membership`; invitation approved or declined → `access`; one step left → `access`; tickets → `system`; batch message → `system`; announcements → `system`; movie night → `operations`; wishes → `requests`; new episodes and ready → `request_status`).
- [ ] Commit.

### Task 2.2: Notification settings endpoint

**Files:** Modify `routes/member.php` (`POST /profile/notifications`, `throttle:20,1,member-notifications`, name `filament.app.profile.notifications`) and `app/Http/Controllers/MemberProfileController.php`. Test: add `test_member_saves_only_own_preferences` and `test_invalid_payload_is_rejected` to `NotificationPreferencesTest`.

- [ ] Tests first, then the implementation; the profile props get `notifications: {events, channels, matrix}`.
- [ ] Commit, then the milestone review and push.

## Milestone 3 – Dashboard

### Task 3.1: Dashboard data

**Files:** Create `app/Services/MemberDashboard.php` (gathers the data `StudioController::member` builds today, plus a membership summary, warnings, quick actions, a stats teaser from `MemberHistory`, news (announcements + maintenance) and recommendations (`NewOnServers::forMember`, `ComingSoon::items`)), each slow part deferred. Modify `StudioController::member` to delegate. Test: `tests/Feature/Members/MemberDashboardTest.php`.

**Interfaces:** `MemberDashboard::for(User $member): array` with the keys `membership{state, expires, daysLeft, paused, canAskForTime}`, `accounts[]` (today's shape), `warnings[] {kind, tone, text, action?{label,url}}`, `quickActions[]`, `requestQuota`, plus deferred `resume`, `recentRequests`, `stats{hours30, plays30}|null`, `fresh[]` and `upcoming[]`.

- [ ] Tests: `test_dashboard_for_member_without_accounts`, `test_dashboard_for_expired_member` (warning `expired` with the extension action when allowed), `test_dashboard_warns_seven_days_before_expiry`, `test_dashboard_hides_sections_without_integrations`, `test_dashboard_runs_a_fixed_number_of_queries` (a query count with 5 accounts equals the count with 1).
- [ ] Implement and commit.

### Task 3.2: Dashboard page

**Files:** Rewrite `resources/js/pages/MemberHome.vue` on `MemberLayout`; reuse and restyle `HomeHero`, `ResumeRail`, `ServerCard`, `QuotaRing` and `RequestList` (move them under `components/member/` only if they're rewritten). Test: extend `member-components.test.mjs` (`ServerCard` renders watch and setup actions by status).

- [ ] Commit, then the milestone review and push.

## Milestone 4 – Account and membership

### Task 4.1: Account area

**Files:** Rewrite `MemberProfile.vue` as an account area with tabs (`MxTabs`, the hash keeps the tab): Overview (memberships, expiry, limits, services), Profile (name, email, language), Security (password, 2FA (reuse `ProfileTwoFactor`), sessions, SSO status), Media accounts (from `MemberAccess`: accounts, check, password, claim, link), Notifications (the Task 2.2 matrix + `ProfilePush` + Discord link) and Membership actions (pause, resume, move, family, delete). `MemberAccess.vue` keeps its route and is restyled; it's linked from the tabs. Backend: add `locale` to `update` (validated `in:` the locales or empty) and `sso` to the props (`{enabled, provider, linked}` from `SingleSignOn`; no secrets). Tests: `tests/Feature/Members/MemberAccountTest.php`: `test_member_changes_language`, `test_language_must_be_known`, `test_sso_props_carry_no_secrets`, `test_member_cannot_check_another_members_account` (exists? extend).

- [ ] Commit, then the milestone review and push.

## Milestone 5 – Onboarding

### Task 5.1: Onboarding state

**Files:** Create `app/Services/MemberOnboarding.php`. Modify `MemberStartController`, `routes/member.php` (`POST /get-started/progress`, throttled). Test: `tests/Feature/Members/MemberOnboardingTest.php`.

**Interfaces:** `MemberOnboarding::steps(User $m, ?array $serverIds): array`. The steps per account are `account` (claim, accept Plex or done), `device` (chosen device → the apps from `ServerType::apps()` for that device), `signin` (address + username), `watch` (open link), each `{key, state: done|current|todo, …}`. `::record(User $m, array $input)` stores the device and ticked steps; it completes when every account is active and the steps are ticked, and sets `completed_at`. `::pending(User $m): bool` is used by the dashboard.

- [ ] Tests: `test_steps_follow_real_account_state`, `test_progress_survives_a_new_session`, `test_member_cannot_tick_steps_of_foreign_servers`, `test_completed_onboarding_stops_dashboard_prompt`, `test_existing_active_members_are_not_prompted` (null `onboarding` and all accounts active → not pending).

### Task 5.2: Invitation and onboarding pages

**Files:** Restyle `Join.vue` (invitation: valid, expired, used up, unknown, renew), `PublicRegistration.vue`, `SignIn.vue` and `PasswordReset.vue` on the member tokens (public pages use `PublicShell`; give it the `.mx` scope); rewrite `MemberStart.vue` as a stepper with a progress bar, device chooser (phone, tablet, TV, computer, console, browser) and the completion screen with watch links. Tests: the existing Join tests stay green; add `test_expired_invitation_page_explains_and_offers_renew` if not covered.

- [ ] Commit, then the milestone review and push.

## Milestone 6 – Discovery and requests

### Task 6.1: Discovery data

**Files:** Create `app/Services/Discovery.php`; add `trending(int $user): array` to `app/Integrations/Seerr.php`. Modify `MediaRequestsController::requests` (deferred `discover{popular, upcoming, fresh}`) and add `GET /requests/title/{type}/{id}` (details: overview, poster, year, genres, runtime, status, already requested or available) via the existing `DirectRequests::quote`/Seerr `title`. Tests: `tests/Feature/Members/DiscoveryTest.php`: `test_popular_comes_from_club_requests_without_seerr`, `test_popular_uses_seerr_trending`, `test_sections_absent_when_not_configured`, `test_title_details_require_request_access`, `test_title_details_mark_available_and_requested`.

### Task 6.2: Discovery and requests UI

**Files:** Split `MemberRequests.vue` (541 lines) into `components/member/requests/{DiscoverRails,SearchPanel,TitleDetail,MyRequests,QuotaSummary}.vue`, keeping its behaviour (submission polling, quote, season and episode choice). Filters: type (film/series), status (my requests: all, waiting, processing, ready, declined). Test: keep the current request feature tests green; component tests for `TitleDetail` states (available, requested, can request, over quota).

- [ ] Commit, then the milestone review and push.

## Milestone 7 – The remaining member pages

### Task 7.1

Move `MemberStats`, `MemberClub`, `MemberWishes`, `MemberHelp`, `MemberDevices`, `MemberInvitations` and `MemberLibrary` onto `MemberLayout` and `Mx*` components, with `t()` for every text. No behaviour changes. The existing feature tests must stay green. Commit per two or three pages.

## Milestone 8 – Danish, accessibility, performance, verification

### Task 8.1: Complete Danish

`tests/Unit/MemberTranslationsTest.php`: every `t('…')`/`tc('…')` in `resources/js/pages/Member*.vue`, `Join.vue`, `SignIn.vue`, `PublicRegistration.vue`, `PasswordReset.vue`, `components/member/**`, and every `__()` in the member controllers and services that reach members, has a Danish line with the same placeholders.

### Task 8.2: Accessibility and performance

The contrast test from 1.3 covers the tokens; a keyboard walk through the navigation, tabs and dialogs (focus trap and return in `MxDialog`); `prefers-reduced-motion`; lazy images; deferred props for slow sections; query-count tests (3.1); a budget check in `npm run build` output (member entry chunks ≤ 60 kB gzip in total, recorded in the audit doc).

### Task 8.3: Visual check

If a headless browser is available (Chromium/Playwright isn't installed and must not be added as a dependency), screenshots at 390, 820 and 1440 px in light and dark. Otherwise, document that it wasn't possible and leave it to the owner. Never claim screenshots that weren't taken.

### Task 8.4: Documentation and delivery

Write `docs/audit/member-experience.md`; update `CHANGELOG.md` (Unreleased), `docs/ROADMAP.md`, `docs/development.md` and the README's member section; final code review; verification before completion; push; a PR against `main` (no merge, tag, release or deploy).
