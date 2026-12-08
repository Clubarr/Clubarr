# Development handoff — stability and theme track

Snapshot: 2026-12-07. Read together with [CLAUDE.md](../../CLAUDE.md), [ROADMAP.md](../ROADMAP.md), [plugin guide](../plugins/README.md) and the existing Phase 4–8 plans. This is the cross-agent handoff, not a substitute for checking GitHub. All statuses below are snapshots; verify the current PR head, CI, merge and release before acting.

## Owner decisions

- Keep the existing admin control center design. Fix concrete inconsistencies rather than redesigning it wholesale.
- Prioritize a polished member experience and a matching public landing/sign-in flow. The theme engine is the shared mechanism, not a separate WaffleHub fork.
- Cinema: charcoal, soft amber, ivory light palette; restrained cinema-club style. No galaxy background, rainbow neon, floating menus or excessively glass-heavy layout.
- The owner found Cinema 1.0 too static on iPhone. Motion must be visible with touch, not only hover. Maintain readable text, finite decorative animation, reduced-motion support and no extra runtime dependencies.
- Themes and language packs remain data only. Never introduce executable plugin CSS/JS or loosen CSP/trust checks for a visual effect.
- Retain real data, real permissions and all media integrations (Plex, Jellyfin, Emby and Silo); no invented media/metrics.
- Do not merge or publish without the owner's instruction.

## Verified merged history

| PR | Merge commit | Work |
|---|---|---|
| [#16](https://github.com/Lolles1911/Clubarr-next/pull/16) | 4127afe | Phase 8 advanced access and security; see existing plan/progress/audit |
| [#17](https://github.com/Lolles1911/Clubarr-next/pull/17) | e40f6e1 | All server shortcuts, poster sizing, media-server health cleanup; Docker smoke backup check |
| [#18](https://github.com/Lolles1911/Clubarr-next/pull/18) | 3e6e622 | Request artwork in Discovery and member history, cache and same-origin poster URLs; deterministic 2FA replay test |
| [#19](https://github.com/Lolles1911/Clubarr-next/pull/19) | 07a74b7 | Sign-in timeout/connection feedback; sticky navigation and scroll padding |
| [#20](https://github.com/Lolles1911/Clubarr-next/pull/20) | ac48d09 | Forget obsolete integration status; clear displayed status history while retaining audit records |
| [#21](https://github.com/Lolles1911/Clubarr-next/pull/21) | 3e6ba97 | Member navigation, language selection under account settings |
| [#22](https://github.com/Lolles1911/Clubarr-next/pull/22) | 2532b57 | Scope light/dark theme plugin variables to the active shell |
| [#23](https://github.com/Lolles1911/Clubarr-next/pull/23) | 6145a2f | Member request cards, precise watch minutes, quota, mobile membership layout |
| [#24](https://github.com/Lolles1911/Clubarr-next/pull/24) | a5c4bcd | Public sign-in shell and background selector fixes |
| [#25](https://github.com/Lolles1911/Clubarr-next/pull/25) | 8a4105b | Standalone landing follows member palette/mode; welcome hero and status cards |
| [#26](https://github.com/Lolles1911/Clubarr-next/pull/26) | c7c6381 | Theme track Phase 9: independent admin/member/public theme choices and validated V2 presets |
| [#27](https://github.com/Lolles1911/Clubarr-next/pull/27) | 1fff728 | Theme track Phase 10: optional bundled Cinema 1.0.0 |

Latest release observed: [v0.37.1-beta](https://github.com/Lolles1911/Clubarr-next/releases/tag/v0.37.1-beta), published 2026-12-07. Includes #28, #29 and shared handoff #30 (a99f7ff). Final combined #29 PR/push CI passed 12/12. Owner reports Cinema looks better after upgrade; not a full device audit. Owner confirmed Cinema installs via bundled plugins, enables and changes appearance after selecting it as Member theme and saving. This is not a full visual or accessibility audit.

## Completed follow-ups (historical CI snapshots below)

### PR #28 — Marketplace Install Fix — merged dda5343

- Branch: `fix/marketplace-install-actions`; head `20efa094ef6ef394542c395093d26d50190d90e1`.
- Cause: PHP array union discarded Marketplace-specific URLs because StudioLayout already supplied the urls key.
- Fix: merge action URLs into layout.urls; install progress, validation/missing-action feedback, prevent simultaneous clicks.
- Test: actual Inertia action URLs followed by bundled Cinema installation, verified/disabled state and redirect.
- Snapshot: PR CI [47930693074](https://github.com/Lolles1911/Clubarr-next/actions/runs/47930693074) 6/6 green, no separate push run returned, mergeable clean, awaiting owner merge.
- Marketplace install on iPhone still requires verification after deployment. Bundled plugin installation is the workaround.

### PR #29 — Theme track Phase 10.1: Motion & Atmosphere — merged 917d596

- Branch: `feature/phase-10-1-motion-atmosphere`; head `0122d9aeb4e8bef9ddd9011e1f580b0174e4cb38`.
- Engine 2 supports validated atmospheric motion; global intensity subtle/balanced/immersive. Cinema bundled manifest version 1.1.0 opts in. Existing installed 1.0.0 must be updated after release; selection and enabled state should be preserved (covered by upgrade test).
- Scoped settings, member/public shell data attributes, shared `public/css/motion-atmosphere.css`, `MotionMetric.vue` and pure counter helpers. Finite ambient drift, membership shine, staggered entrance, navigation underline animation, touch feedback, loading shimmer, active-status pulses, real viewing-stat counter animation.
- Master/theme motion and glow switches, reduced-motion and forced-colors safeguards; no requirement that Safari support forced-colors:none. No new admin animation or custom plugin executable code.
- Snapshot: PR CI [47933495998](https://github.com/Lolles1911/Clubarr-next/actions/runs/47933495998) 3/6 green (PHP 8.3, PHP 8.4, Larastan); MariaDB, PostgreSQL and Docker running. Push CI [47933484279](https://github.com/Lolles1911/Clubarr-next/actions/runs/47933484279) pending. No reported failures. Recheck before merging.
- Limitation: entrance motion, not complete cross-page exit transitions; no structural member-layout rewrite. Browser/mobile verification outstanding.

## Implementation notes and unresolved work

- Theme Engine V2 retains plugin SDK 1. Scope choices are inherit/default/enabled theme id; public inherits member. The legacy base stylesheet stays shared, while palettes, fonts and safe presets are scoped. Explicit administrator brand color overrides plugin accent.
- The user reported the HTTPS login issue fixed after trusted-proxy configuration in their deployment. Do not copy deployment-specific addresses or secrets into source.
- Request artwork caching is not persisted backfill; cold-cache history may still make per-title remote requests and some outage rows may lack posters. Validate the remaining cases rather than marking all artwork issues solved.
- Integration cleanup is selective/manual for historical records; automatic cleanup for every integration and retention controls are not complete.
- Visual checks (especially Safari/iPhone, light/dark, custom backgrounds, mobile navigation) are outstanding; passing backend/JS CI does not establish a visual pass.
- #28 and #29 merged; their conflict was resolved without losing either feature, and the Marketplace test now reads the bundled Cinema version. #30 shared handoff merged. Release v0.37.1-beta published. On deployment, update Cinema to 1.1.0, select it for members, and verify intensity and motion on mobile with normal and reduced-motion preferences.
- Theme track Phase 11: PR #31 merged at dac79f1 after 12/12 CI jobs passed. See [phase-11-progress.md](phase-11-progress.md). Visual QA still pending.
- Original roadmap also used Phase 9 for Integration Engine and Phase 10 for Production Release. The owner inserted the theme track first; those original goals remain pending. Do not treat them as completed or silently change their scope.

## Phase 11 decisions

- Show interactive, illustrative samples of validated installed or bundled theme descriptors, never executable third-party content. Registry previews are available after installation, not by downloading untrusted packages just to browse.
- Preview is client-local, with light/dark, member/public/admin scope, effect controls, replay and reset. Apply requires an enabled compatible installed version and recovery mode off. Only selected scope changes; global member/public effect settings require separate opt-in. Applying to admin cannot change global motion effects.
- Existing installation, trust, permissions, theme forms and scope inheritance remain. The preview is not a full real-page rendering; test on iPhone and desktop before calling the visual work complete.

## Plugin reliability follow-up — FIX-018 and FIX-019

- PR #32 merged at 4a733ea427368fb8398779e2e3aea3e17fff402a after all six CI jobs passed (run 47942712321); no separate push run was returned.
- FIX-018: Marketplace passes the requested version and bundled plugin identity into the package manager's existing exact-match verification. Stale or nonexistent versions are rejected without a new install/update.
- FIX-019: require a successful staging-to-live move before creating the plugin record; do not delete an unregistered existing plugin folder. Updates require a successful live-to-backup move before replacing files. Backup directory names use a random suffix. If replacement fails, restore the previous files and manifest; if restoration also fails, preserve the backup and mark the plugin failed so it does not boot. Missing manifest files block activation. Enabled plugin cache is invalidated on update/rollback. Recovery copies live under the configured plugin root's `.rollback/vendor/` directory.
- Regression tests in MarketplaceTest and PluginEngineTest cover wrong versions, failed install/backup/replacement/rollback moves, retained unregistered folders, and activation with missing files. Written before fixes; PR CI passed 6/6.
- Scope: filesystem move failure handling, not complete transactional rollback of plugin database migrations or a general concurrent installation redesign. Failed restore needs administrator file recovery.
- Remaining prioritized work after FIX-020: poster cache/API load and integration status retention.

## Request catalogue identity — FIX-020

- PR #33 merged at f537534cd9aced886268fa6ac96da30ce897a2c2 after all six CI jobs passed (run 47945213475); no separate push run was returned. Sonarr series use TVDB identifiers, whereas Seerr series and both movie providers use TMDB identifiers. Previously a numeric collision could merge unrelated series in Discovery and open the wrong title after a provider change.
- Discovery groups by type, numeric ID and identifier namespace; cache version bumped. Direct artwork uses the original direct source, and movies still count distinct members across providers. History and search rows now expose `idKind`. The current catalogue opens compatible IDs only; incompatible series lead to a title search rather than guessing a cross-provider mapping. No catalogue action is offered without request access or a supported content type.
- The title-detail request now carries its identifier namespace and the server rejects an incompatible explicit namespace with HTTP 409 before contacting an integration. Existing clients that omit this optional parameter retain their existing contract.
- No migrations, quota changes, automatic ID conversion, or submission through the historical provider. Historical Seerr availability and history still depend on existing integration settings. Tests cover namespace collision, direct history, stale lookups in both directions, catalogue link selection and provider search identity. Initial PR CI run 47944262001 passed 5/6 jobs; MariaDB 11 failed nine tests with SQLSTATE 1055 under strict GROUP BY. The fix projects catalogue identity in a derived table, then groups its named columns. No SQL mode change or database-specific branch. The fresh CI run 47945213475 passed 6/6, including MariaDB and PostgreSQL. Real-browser checks pending.

## Artwork cache reliability — IMP-021

- PR #34 merged at 0500b11501f2efe6e57c5c0c226647cb1e3a9a50 after final CI run 47948212255 passed all six jobs. No separate push run returned. See [poster-cache-progress.md](poster-cache-progress.md) for implementation, tests, cache policy and limitations. PR #34 initial CI run 47946691568 passed Docker only; Sonarr test fixture lacked explicit enabled state and Larastan flagged nullable cache-offset checks. Fixture and priming checks corrected. CI run 47947435303 passed 5/6 (all runtime jobs); one Larastan always-false condition remained. Shared cache/cooldown reads now use an explicitly impure helper before and after the lock; final CI verified 6/6 and merged.
- Fewer repeated metadata calls: non-blocking per-title shared cache lock with a second cache check; 24-hour positive cache, seven-day maximum stale lifetime, five-minute negative cache, 60-second source-level outage cooldown. Already fetched direct search, Seerr search/details and newly fetched trending metadata can prime the cache. Saved Seerr history uses cached posters when its live history request fails.
- Keys use an HMAC fingerprint of the configured provider, source and credentials, plus type and title ID; no raw integration secrets or member-specific statuses in cached artwork. Preserve separate TVDB/TMDB identity and existing access checks. No extra container, Redis requirement or migration.
- Next: IMP-022 integration status retention and cleanup. Remaining cold titles may still require individual synchronous lookups; no performance benchmark or full concurrent worker load test yet.

## Integration health cleanup — IMP-022

- PR #35 merged at `50346c21360145dab50ccc26c5f9a691bcd9a057`. Final PR CI run 47951021531 and main CI run 47951562100 succeeded. Released in v0.38.0-beta (published 2026-12-08 00:18:50 UTC). See [integration-health-progress.md](integration-health-progress.md).
- IntegrationHealth index TTL is refreshed on observation writes, including existing keys. Shared index lock serializes record, cleanup and manual forgetting; hourly `clubarr:prune-cache` removes expired index entries and obsolete recognized providers. Existing media-server lifecycle cleanup now handles unused per-server Arr connections and retains still-configured shared endpoints.
- Global Seerr, Tracearr, Tautulli, Sonarr, Radarr and Discord changes clean old unused observations after settings are saved. Unrecognized temporary observations and Plex cloud probes expire normally; audit logs and server check history are untouched.
- Admin System Health distinguishes last failure from last success; permissions and schema 1 remain, with an additive endpoint field. Identity now includes scheme, hostname and effective port; default ports normalize, IPv6 works and host-only forget is permitted only for an unambiguous match. Old portless observations are hidden and pruned, not guessed; audit history remains. Different paths on the same origin remain grouped.
- Owner requested practical load coverage: PHP 8.4 CI now gates on a real six-process, 120-endpoint shared SQLite database-cache test with concurrent prune/forget, exact status/index checks, throughput, p95 and integrity reporting. Verified in run 349: 120/120 endpoints, 62.5 observations/s, p95 251.5 ms, zero missing/wrong statuses or failed workers, 120 index keys, SQLite integrity OK. 639 PHP tests / 7701 assertions passed. Real Unraid workload and browser checks remain outstanding.
- Next: IMP-023 account-level theme preference.

## Account display preferences — IMP-023

- PR #36 merged as a93b44f78ab67fa07dd738a5936c2328f777f5f6 after CI runs 355 and 356 passed all 12 jobs. See [account-theme-progress.md](account-theme-progress.md).
- Add nullable, independent member/admin modes to the user account. Existing browser/system fallback stays until explicit selection; the stored account mode then wins before first paint and on Inertia visits. Guest choices remain browser-local; signed-in choices do not overwrite guest storage.
- Authenticated, rate-limited profile route saves only the current account, validates light/dark and scope, and rejects member writes to admin scope. Existing global theme plugins, effects, and admin design remain unchanged. No new dependency. CI verified; real-browser/device verification pending.
- Next: IMP-024 older settings/mail/site design consistency.

## Admin UI consistency — IMP-024

- Branch `feature/admin-ui-consistency`; see [admin-ui-consistency-progress.md](admin-ui-consistency-progress.md). Eight older page components use the existing PageHeader, Panel, Notice, cx-tabs, field styles and shared save controls. The legacy backup component also uses the existing panels. Existing requests, payloads, permissions, theme plugins and admin shell stay intact.
- Shared dynamic settings fields now associate every input type with its help/errors, preserve password placeholders and disable controls during saves. Mail test buttons remain separate actions; save error summary and pending state are consistent. Native dialogs and sandboxed mail preview remain. Existing newsletter pages are not redesigned; shared section tabs apply where used.
- PR #37 original IMP-024 head 4173929 passed all twelve jobs in runs 362 and 363. The owner published v0.39.0-beta while #37 was open, so the UI migration is not in that tag; do not claim otherwise.
- Continue in the same PR with IMP-025; new CI must pass before merge.

## Admin Navigation V2 — IMP-025

- PR #37 now also includes [admin-navigation-progress.md](admin-navigation-progress.md). Dedicated Mail, Website and Community sections, direct access to other existing tools, collapsible categories, ordered favorites and a permission-aware command palette.
- The built-in route registry is tied to AuthorizeAdminRoute's permission map. Only authorized routes are shown or accepted as favorites. The signed-in admin's bounded navigation preferences are stored in a nullable JSON column, separate from theme preferences. Never widen permissions.
- Active routes use the longest matching path (including child pages); active sections open automatically. Desktop compact mode and mobile drawer reuse the same menu.
- New CI and actual browser checks pending; next original milestone: Integration Engine, followed by Production Release.

## Resuming with any coding agent

1. Read CLAUDE.md, this handoff, relevant existing plans and plugin guide. Fetch the latest repo and inspect git status/log; do not overwrite someone else's changes.
2. Check open PRs, CI and release tags against GitHub; update this handoff with the verified facts.
3. Follow the established Laravel/Inertia/Vue architecture and test/permission/translation rules. Record any new decision, implementation location, limitations, test results and next step in the relevant progress file and this handoff when it changes the cross-agent state.
4. Keep this file and the roadmap current with each new PR; update the changelog for merged user-facing changes. Never report pending tests as passed or a release as published before verification.
