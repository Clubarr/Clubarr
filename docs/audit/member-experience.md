# Member Experience (Phase 4)

Branch `feature/member-experience`, December 2026, on `main` after
v0.31.0-beta. Plan: [phase-4-member-experience.md](../plans/phase-4-member-experience.md);
day-to-day status: [phase-4-progress.md](../plans/phase-4-progress.md).

Checks run on this branch: 419 PHPUnit tests and 51 interface tests
(`npm test`) passing, Pint and Larastan (level 6) clean, the Vue build, and
CI on every push (PHP 8.3 and 8.4, PostgreSQL 17, MariaDB 11, Larastan, the
Docker image built for amd64 and arm64 and updated from the released
`:beta`, stopped and restarted).

## What was built

- **Member look ("Marquee")**: `resources/css/member.css`, scoped to `.mx`,
  light and dark (`data-mx-theme`, set before paint, following the system
  until the member chooses), the club's accent and font. Components in
  `resources/js/components/member/` (layout, status, poster, empty state,
  skeleton, notice, section, tabs, toggle, dialog, ticket, pager,
  invitation share, server tile, title rail, request components).
  Element rules use `:where()` so component classes always win.
- **Every member page** moved to it: home, my access, get started, requests,
  profile, statistics, club, wishes, help, devices, invitations, library,
  and the public pages (sign-in, invitation, apply, password reset, claim,
  waiting list).
- **Home**: membership ticket with days left, quick actions, notices with
  the next step, continue watching, servers, requests, watch time; slow
  parts are deferred and never block the page.
- **Onboarding** (`/get-started`): steps from the member's real account
  state (account, device, app, sign in, watch), progress kept per member
  under a lock, the device chosen changes the guidance. Members from before
  this phase are not asked.
- **Profile** as tabs: overview, profile and language, security (two-factor,
  SSO, browsers), notifications (a matrix of kinds × mail/push/Discord),
  membership (pause, move, family, delete).
- **Requests**: popular titles (Seerr trending, else what the club asked for
  in 90 days) and upcoming, search, a details dialog with where the title
  stands, my requests with type and status filters, the weekly quota.
- **Notifications the member chooses** per kind and channel
  (`App\Support\MemberNotifications`); every call site asks it.
- **Languages**: `users.locale` (empty means the site's language), the member
  side through `t()`/`tc()` (`resources/js/support/i18n.js`) with
  `lang/*.json`; a language is a new JSON file.

## Security review of the new parts

- New routes (`/profile/locale`, `/profile/notifications`,
  `/get-started/progress`, `/requests/title/{type}/{id}`) are behind sign-in,
  validated (`in:` lists, `movie|tv`, ids of at most 9 digits) and throttled
  where they reach outside services. Title details need request access
  (Seerr access and an active account, or a direct request target).
- Nothing secret reaches the browser: no API keys, Seerr or *arr URLs, or
  two-factor secrets in props or JSON (tested); posters go through Clubarr's
  own image routes; claim links are passed on only when they are http(s).
- A member only sees their own requests, onboarding and notification
  settings (tested with a second member).
- Findings from the milestone reviews (Sonnet reviewers, every point checked
  in the code first) were fixed with a test that failed before: onboarding
  prompt following the real state, progress under a lock, Seerr failures
  cached for 60 s, popular titles counting Seerr requests and keeping direct
  series apart, closed requests not marking a title as the member's, Seerr
  "partial" shown as partly available, and saved requests shown (marked
  stale) instead of an empty list when Seerr is down.

## Danish and English

Every text the member side shows has a Danish line with the same
placeholders, checked by two tests: `tests/js/translations.test.mjs` (every
`t()`, `tc()` and `mark()` in member pages and components) and
`tests/Unit/MemberTranslationsTest.php` (every `__()` and `trans_choice()` in
member controllers, services, models and mails). The pages were also read in
Danish in the browser to catch texts from the server. "Anmodning" is used
for a request throughout. Admin pages keep the older rule (English is
enough).

## Accessibility and performance

- **Contrast**: WCAG 2.2 AA for every text pair of the member tokens in both
  themes, and 3:1 for control borders (`tests/js/contrast.test.mjs`).
- **Keyboard**: the details dialog takes focus when it opens, Tab never
  reaches the page behind it (native modal `<dialog>`), Escape closes it and
  focus returns to the button that opened it (checked in Chromium).
- **Every member page at 390 px**: every control has a name, touch targets
  are at least 44 px, one `h1`, no skipped heading levels (checked in
  Chromium). Filters use `aria-pressed` in labelled groups; statuses have
  text, not colour alone.
- **Reduced motion** turns off animations and transitions in the member
  scope; forced colours are supported.
- **Budget**: a member page loads 21–32 kB of JavaScript (gzip) on top of
  the shared entry, under the 60 kB budget: my access 22.8 kB, home 23.4 kB, requests
  31.9 kB, profile 26.3 kB, club 20.6 kB. The shared entry
  (Vue, Inertia, the app) is 74.2 kB JS and 11.2 kB CSS for every
  page, member or admin. Slow sections are deferred props with skeletons;
  posters load lazily.

## Visual check

Every member page at 390, 820 and 1440 px in light and dark (72 screenshots
in Chromium, with posts, wishes, a movie night, a support conversation and
requests in the demo), plus the pages in Danish: no console errors, no
horizontal overflow, every page in the member shell. Problems found this
way were fixed: a primary button that is a link had light text on the
accent in dark mode, "My requests" was empty while Seerr was down, lists
that are cards lost their side padding, and texts from the server (ticket
and wish status, the club feed, the weekly request limit) came out in
English. Reading the pages in Danish also showed that older lines called a
request an "ønske", the word the Wishes page uses; requests are now
"anmodning" throughout.

## Upgrade from v0.31.0-beta

One migration (`2027_01_10_000100_member_experience_preferences`) adds three
nullable columns to `users` (`locale`, `notification_preferences`,
`onboarding`). `MemberExperienceMigrationTest` shows existing members keep
everything when the columns come and go; CI runs every migration, rolls
them all back and runs them again on PostgreSQL and MariaDB, and the Docker
job updates the released `:beta` image to this build. Members who joined
before the update are not sent through onboarding, and they keep getting
every notification they got before until they turn a kind off.

## Not in this phase

- A third language: the mechanism is there (a `lang/xx.json` file and the
  locale list), but only English and Danish ship.
- Admin pages stay English-first, as before.
- "1 member asked" on popular titles shows a count, never a name; no
  minimum count was added.
- Details for an old direct request after a club switches from Sonarr or
  Radarr to Seerr may look the title up by the wrong id (a mode switch edge
  case, noted in review).
