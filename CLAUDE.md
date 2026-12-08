# Clubarr: notes for working on this repository

- Read docs/development.md (structure and rules) and docs/security.md before
  changing anything that touches sign-in, invitations or media servers.
- Before a commit: `php artisan test` and `vendor/bin/pint --test` pass.
  Texts are English with `__()` (PHP) or `t()` (Vue). Admin texts need no
  Danish line in lang/da.json (the owner chose to stop adding them);
  member texts do (Phase 4, decision D7), and
  tests/js/translations.test.mjs and tests/Unit/MemberTranslationsTest.php
  fail without them. Pages added since Phase 5 (automation, insights,
  plugins) are translated too and are in that test.
- Secrets never go in logs, the audit log, exceptions, Livewire public
  properties or the browser.

## Shared development handoff

- Member Dashboard PR #70 fix: CI #660: PHP 8.3/8.4 failed Pint import ordering in AdminMemberController.php, fixed in 394802b (exact formatter diff). PostgreSQL failed MemberProfileOverviewTest line 50 (expected disabled, got enabled; 769 other tests passed). The test used update on guarded disabled_at; fixed fixture in 4617896 using forceFill()->save() and asserting persistence before checking the response. No production authorization or assertion weakened. Larastan and Docker passed. Replacement CI required.

- Member Management V2 phase 2: individual AdminMember adds responsive membership overview, expiry, saved account counts and eligibility (separate disabled server state), existing request quota and stream limit, section shortcuts. Read-only staff no longer see remote mutation controls or account actions; existing edit form disabled according to members.manage and mayHandle. Existing routes and server-side authorization unchanged. Two feature regressions authored first for all four providers and read-only role. Local RED/GREEN/browser verification unavailable; CI pending. No new dependencies/migrations. Phase 1 merged PR #69 (f59b834), CI #649 6/6. Next Access Manager after owner merge.

- README V2 PR #68 merged at cb6f462; CI #638 passed all six jobs. Public README now includes five existing development-audit screenshots and Unraid installation. Beta 43 release documentation merged.
- Member Management V2 phase 1: existing /admin/users directory gains six responsive count/filter cards based on saved membership/account state, non-admin totals independent of filters, 7-day expiry and enabled members without an active enabled-server account. Existing actions remain; bulk URL now requires members.manage. Two feature regressions authored first; local RED/GREEN/browser verification unavailable, CI pending. No new routes/migrations/dependencies. See docs/plans/member-management-v2.md. Next Phase 2 Member Dashboard after owner merge.

- README V2: rewrite public overview around the V2 engines, current integrations and capability boundaries, Docker/Unraid quick start, persistence, security, plugins and development. All Markdown relative file links checked against repository. README includes five existing audit screenshots (analytics, live activity, Security Center, Marketplace, member devices on mobile), explicitly labeled as development previews rather than verified current-beta screenshots. Documentation-only branch docs/readme-v2; no runtime changes, CI pending. v0.43.0-beta published 2026-12-08 from 663908b8eb174382c1bcfc42ff31f3634c21404c. Main CI #636 passed 6/6; Docker release workflow 48066111079 succeeded (configured amd64/arm64 build and push). Live provider/browser/multi-worker and actual Unraid upgrade verification remain outstanding.

- Phase 8 PR #67 CI fix: CI #624: PHP 8.3/8.4 failed Pint return spacing in AdminRequestQueueController.php. Applied the exact formatter diff in e548ffe; content SHA matches CI's formatted file. Larastan passed; remaining jobs were running when checked. Replacement CI #631 passed all six jobs; PR #67 merged (c996b00).

- Request Engine V2 phase 8: release verification matrix in docs/plans/request-v2-smoke-test.md covers role permissions, Radarr/Sonarr/Seerr, Plex/Jellyfin/Emby/Silo capabilities, lock/replay, quota/refund, webhooks, responsive accessibility and Unraid upgrade. Added three feature regressions for invalid Arr configuration, external download boundary and busy scheduler lock recovery. Arr download/issue/refresh connection errors handled within existing safe exception boundary, private/no-store failure responses. Prior phases 1–7 merged with 6/6 PR CI each; phase 8 PR #67 merged (c996b00), CI #631 6/6; real provider/browser/multi-worker checks pending. No new dependencies or migrations. No release without owner approval and verified main CI.

- Phase 7 PR #66 CI fix: CI #601: PHP 8.3/8.4 failed Pint fully_qualified_strict_types in RequestRecoveryTest.php; fixed in c233406 by importing MediaServerException. Larastan and Docker passed; PostgreSQL and MariaDB were still running when checked. Replacement CI #608 passed all six jobs; PR #66 merged (e5efba5).

- Request Engine V2 phase 7: verify same-user submission key against saved provider/title/type and direct destination/season/cost/explicit episode set before accepting replay. Same request remains idempotent under existing quota lock. Scheduled checker selects valid direct movie/TV IDs only, repeats guard under per-request lock, deterministic tie-break; direct checker ignores closed/invalid records. Webhook job requires positive ID and rechecks destination linkage under existing lock; notification remains a scheduling hint only. Danish mismatch message added. Three new feature cases and two extended regressions; PR #66 merged (e5efba5), CI #608 6/6; no local RED/GREEN or real concurrency/provider verification. No migrations or dependencies. External Seerr exactly-once behavior after remote acceptance/local failure is not guaranteed. Next Phase 8 verification.

- Request Engine V2 phase 6: current provider/configured state, rolling quota window and provider-specific unit/approval semantics in Request Control Center. Individual request policy shows saved member permission/quota, current remaining quota, eligibility, group defaults and override provenance using Requests and GroupRules; members.view required and non-full staff cannot see administrator policy, wish submissions excluded. Link to existing member settings and permission-gated request settings. No new enforcement or approval workflow, mutations, provider calls, migrations or dependencies. Two feature regressions authored first; local RED/GREEN and browser/live verification unavailable; PR #65 merged (d530b61), CI #585 6/6.

- Phase 5 PR #64 test fix: CI #562: four PHP/database jobs failed the same RequestDownloadTest assertion (expected 403, got 302 because no initial admin existed, triggering RequireSetup). Larastan and Docker passed. Fix 8194290 creates the admin before the member permission check; the 403 assertion and production authorization remain unchanged. Replacement CI #569 passed all six jobs; PR #64 merged (5429b1c).

- Request Engine V2 phase 5: on-demand read-only Arr download observation on individual admin Request Manager, requests.manage permission and throttle. Resolve catalogue ID to provider record ID; match only movie/series queue rows, bounded first 100, allowlisted status and byte percentage only with valid size/sizeleft. Sonarr evidence is series-wide, never an episode-specific download claim; absence is not completion. Preserve existing stored episode import/playback evidence; no mutation, scheduler change, raw provider metadata, migrations or dependencies. Two feature regressions authored first; PR #64 merged (5429b1c), CI #569 6/6; browser/live provider verification pending. Next Phase 6 Policies.

- Request Engine V2 phase 4: two-step member Request Builder in existing TitleDetail dialog. Validate missing episode selection against the current direct quote; review exact destination, title, season, episodes, cost, remaining quota and notification choice before submission. Invalidate review on relevant changes, discard obsolete quote responses, preserve existing submission key and frozen retry payload after uncertain send. Existing server access, duplicate and cost checks remain authoritative; Seerr still sends a whole title at one unit. Three JS regression tests authored first, Danish translations added and checked for missing keys; PR #63 merged (0b82762), CI #549 6/6; browser/live verification pending. No new endpoints, migrations, dependencies or provider calls beyond existing quote flow.

- Request Engine V2 phase 3: Discover V2 adds featured popular title, responsive poster grid or rail, local movie/series filters and counts, explicit empty states, Danish text, and catalogue search before discovery. Search fallback preserves selected destination and history filters; existing catalogueAction authorization/context checks and provider data retained. Identity deduplication respects TMDB/TVDB namespace. No new provider calls, routes, dependencies or migrations. Two JS regression tests authored before implementation; PR #62 merged (94f4ed0), CI #533 passed all six jobs. Browser/live verification pending. Next Phase 4 Request Builder.

- Request Manager V2 PR #61 fix: CI #516 reported Larastan's redundant nullsafe access on the non-null audit created_at timestamp. Fixed in c383254 by using normal property access; existing test gate retained. Original PHP 8.3/8.4 and PostgreSQL jobs passed; replacement PR CI #521 passed all six jobs.

- Request Engine V2 phase 2: individual /admin/request-queue/{mediaRequest} page with shared status/source projection, recorded timestamps, per-episode import/playback evidence, quota and safe error text. Existing locked retry action and audit reused; request audit entries are allowlisted and only visible with audit permission, member identities remain permission-gated. No remote calls, new mutation routes, migrations or dependencies. Three feature tests authored first; local RED/GREEN and browser checks not available, PR #61 merged (d1ad924, CI #521 6/6). Phase 1 merged (#60, CI #500 6/6). See docs/plans/request-engine-v2.md.

- After every phase implementation, fix, merge or release, update this handoff and the corresponding plan/progress and roadmap with verified PR/commit and CI evidence, remaining limitations, and the next step. Keep CHANGELOG Unreleased for user-facing changes; do not mark a release published until confirmed. This is required for Claude, ChatGPT and Codex.
- Request Engine V2 phase 1: upgrade existing /admin/request-queue to local Request Control Center; all saved requests including wishes, direct stored statuses and external Seerr sent status, imported vs playback confirmation, attention, all-time member units/refunds, independent 25-row history and filters. No provider reads on initial page; existing Arr issues/recheck/retry retained on explicit interaction. Gate member identities/settings/analytics, no raw keys/errors in new rows. Three PHP and two SSR cases authored first; merged PR #60 (bb92c7b), PR CI #500 passed 6/6. Main CI #501 was later cancelled; provider/browser/scale checks outstanding. No beta released for this phase. See docs/plans/request-engine-v2.md. Media Server Engine V2 completed (#59 CI #496, main #497 green). Next individual Request Manager.

- Media Server Engine V2 phase 8: final verification PR aligns legacy Server Health with shared fresh observation/connection status, rejects disabled server remote scan and maintenance tools, rejects invalid/duplicate remote IDs before scan/import/cleanup, private/no-store scan failures. Three new regression cases and one updated observation fixture; CI required, real provider/browser/concurrency tests outstanding. Phase 7 merged (#58 CI #488 6/6) after model default fix. See docs/plans/media-server-engine-v2.md and docs/plans/media-server-v2-smoke-test.md. No release published, no new dependencies/migrations.

- Media Server Engine V2 phase 7: shared 900s nonblocking per-server reconciliation lock; reject obsolete connection responses, malformed IDs/list shapes, incomplete Silo user pages; transactional library updates, retain empty catalogue, same nonempty missing set needs >=60s confirmation within 24h. Held library stops full sync; normal scheduled retries. Existing mass-user guard retained, re-read missing rows before removal, pending failures partial diagnostics, no successful heartbeat for held/partial. Dashboard and library manager show safe outcome counts/time. Four tests, CI/provider concurrency pending. Phase 6 merged (#57 CI #482 6/6). See docs/plans/media-server-engine-v2.md; no migrations or dependencies. Next verification.

- Media Server Engine V2 phase 6: enhance existing Insights Live Activity with shared freshness/availability policy, configured server rows, server/provider scoped KPIs, selected-server dashboard link, historical session labels on stale/failed polls, race-safe visibility polling, search/state/current-only filters, identified-viewer identity and bandwidth coverage/estimate. No second collector, raw errors, new controls or dependencies/migrations. Silo unsupported explicitly. One PHP + four JS regression tests, Danish translations, CI/live/mobile verification pending. Phase 5 merged (#56 CI #478 6/6). See docs/plans/media-server-engine-v2.md. Next engine hardening.

- Media Server Engine V2 phase 5: server library catalogue route, searchable/paginated cards, aggregate saved all/restricted/unknown scopes and missing-selection warnings; reference previews gated by members.view/invitations.manage; existing account/invitation editors for changes. Confirmed library-only sync via existing tools, separate library heartbeat, no account sync or permission widening. Existing sync completeness/concurrency assumptions remain. Three feature + two SSR tests, CI/mobile verification pending. Phase 4 merged (#55 CI #474 6/6). See docs/plans/media-server-engine-v2.md.

- Media Server Engine V2 phase 4: dedicated server users route, global server counts, paginated/filterable linked accounts (members.view; non-full staff exclude admins), scoped member account links, fresh unlinked scan with explicit errors, search/review/import up to 100 and existing one-time flash results. Revalidate entire selection; UserImport rechecks free account and rejects automatic admin/duplicate-server linking. Existing account actions and confirmed remote deletion stay in existing authorized tools; no new migrations/dependencies. Five feature + four JS tests, CI/mobile verification pending. Phase 3 merged (#54 CI #468 6/6). See docs/plans/media-server-engine-v2.md.

- Media Server Engine V2 phase 3: new-server four-step wizard, provider cards and credential guidance for Plex/Jellyfin/Emby/Silo, Plex resume/discovery, revision-bound connection preview invalidated on draft/auth change, review with masked credential/capacity/member URL; final save still independently validated. Existing edit/tools preserved; private no-store probe success and permission-gated requests link. Five JS tests; CI/live/mobile verification pending. Phase 2 merged (#53 CI #462 6/6 incl load). See docs/plans/media-server-engine-v2.md. Next users.

- Phase 2 CI #458: 733 PHP tests passed, Larastan flagged redundant array_values; concurrent integration health harness missed 2/120 observations. Remove redundant call and retry transient shared-index lock acquisition up to three one-second attempts with small jitter; best-effort behavior and strict 120/120 gate unchanged. Added focused lock-timeout regression case. Lock timeout is a plausible cause, not proven by original logs; fresh CI required. No remote request retry or cache write replay intended.

- Media Server Engine V2 phase 2: per-server dashboard route and card Manage link, shared overview row/observation policy, user counts and first 100 stored libraries, driver capabilities, fresh playback decision aggregates (statistics.live), 24-hour latency and existing uptime (system.view), existing settings/tools links. No remote calls or credential/session disclosure. Phase 1 merged (#52 CI #452 6/6); two feature + three SSR cases, CI/mobile verification pending. See docs/plans/media-server-engine-v2.md. Next connection wizard.

- Media Server Engine V2 phase 1: dedicated paginated MediaServers control center with stored status and freshness, provider/name/status filters, existing Waitlist::held seat semantics, read-only cards and activity coverage from cached collector. Live aggregate requires statistics.live; health/live links retain permission checks. No raw endpoints/keys/session details, migrations or provider calls. Three feature + three SSR cases, CI/browser verification pending. See docs/plans/media-server-engine-v2.md. Invitation phase 6 merged (#51, CI #446 6/6); live verification remains open.

- Invitation V2 phase 6: application approval/renewal/decline serialized under database row lock; invitation insert and decision atomic, mail outside transaction. Known incomplete cleanup audit `invitation.rollback_incomplete` exposes only server ID and category, latest ten warnings on admin detail. No blind retries/deletion. Pending activation failures reported separately from successful user sync. Four regression cases, no migration/dependency. Phase 5 merged (#50 CI #435 6/6). See docs/plans/invitation-engine-v2.md and invitation-v2-smoke-test.md. CI, live providers, actual concurrency and browser tests outstanding; publish beta only after explicit owner approval. Durable remote idempotency/lease expiry and full rollback remain open.

- Invitation Engine hardening (phase 5): extend stored readiness across API/member/automation/waitlist/applications; subset-aware, keep legacy waitlist source links. Pending approval set before initial insert, row-locked approve/decline. Reject stale access configuration before reserving; local onboarding/group rules atomic with redemption, optional post-commit work audited without replay. Admin shows latest post-join failure category. No blind remote retries/outbox guarantee; provider timeout/cleanup, application decision races and lease expiry remain open. Phase 4 merged (#49 CI #427 6/6). See docs/plans/invitation-engine-v2.md; CI/live verification pending.

- Join & Onboarding V2 (phase 4): member public step progress, responsive access overview, account hints/focus and resume Plex on account step. MemberStart summary separates current readiness/pending/unavailable from checklist ticks. Disabled/expired access must not show ready or setup/watch URLs; historical completion alone is not current readiness. Danish lines included; no new redemption/provisioning behavior. Phase 3 merged (#48 CI #423 6/6). See docs/plans/invitation-engine-v2.md; CI/mobile verification pending.

- Invitation Templates V2 (phase 3): dedicated template cards, readiness and missing library diagnostics; shared catalog used by admin direct/bulk reuse and builder. Duplicate creates only a draft; no source mutation. Do not equate stored readiness with live health. Member/API/automation/waitlist/application reuse paths remain unchanged for phase 5. Phase 2 merged (#47 CI #416 6/6). See docs/plans/invitation-engine-v2.md; CI/mobile verification pending.

- Invitation Builder V2 (phase 2): four-step admin draft flow, quick create from usable templates, explicit library guardrails, normalized existing POST payload, escaped recipient/access review. Never convert empty restricted libraries to all libraries, preserve zero requests, keep backend validation and actual join unchanged. Phase 1 merged (#46 CI #412 6/6). See docs/plans/invitation-engine-v2.md; CI/mobile verification pending.

- Invitation Engine V2 is a separate six-slice follow-up. Phase 1 Control Center from b00c391: use real recorded visits/redemptions and current server-account counts, never infer completed people from a shared link. Activation filter includes existing pending access on withdrawn links; withdrawal does not revoke member access. Keep existing secret reveal POST and permissions, no new provisioning or redemption changes. See docs/plans/invitation-engine-v2.md; CI/mobile verification pending.

- Control Center V2: mobile layout uses bounded wrapping cards, 2×2 metrics and collapsible diagnostics; stale observations are not failures. Full admins can manage inbound webhooks through encrypted SiteSettings, preserving environment defaults; explicit disabled overrides environment. Never expose saved tokens or raw payloads. Recent processed events reuse audit history. See integration-engine-progress; CI/browser verification pending.

- Release version fix: owner reported UI still showing 0.35.0-beta. Docker previously set only the OCI version label, not Laravel config. Release images now stamp /app/.build-version (not /config); CI compares booted config to a distinct build tag and checks it after restart. The published v0.40.0-beta tag targets feature/member-navigation-settings at b02c71b, not current main, so it lacks Integration Engine. Do not move the published tag; publish v0.40.1-beta from the verified main commit after green CI and verify the image build. No data reset needed.

- Integration Engine slice 6: SDK 1 now permits namespaced external API adapters via Extensions::integration; both integrations/http manifest permissions required. Keep plugin config encrypted, probe fixed GET path and Control Center behind existing INTEGRATIONS + PLUGINS. Do not add arbitrary plugin media-server types to closed ServerType or grant access from plugin metadata. Read docs/plugins/integration-sdk.md and progress; full milestone verification remains outstanding.

- Integration Engine slice 5: inbound webhooks for Seerr/Sonarr/Radarr are disabled until dedicated environment secrets are configured. Never trust an external event as a Clubarr state transition; Arr import signals only bring existing read checks forward. Keep polling, auth, payload bounds and replay limitations. Read docs/inbound-webhooks.md and integration-engine-progress.

- Integration Engine slice 4: existing connections page is the Control Center; diagnostics are read-only cached observations, not live pings. Keep media rows behind SERVERS permission, never expose keys or raw remote errors, and do not bypass read cooldowns. See integration-engine-progress.

- Integration Engine slice 3: use IntegrationEngine connection tests and IntegrationProbeResult for safe metadata; IntegrationProvider::capabilities describes implemented adapter features, not proof of permissions or live availability. Preserve existing driver interfaces, settings and admin response shapes.

- Integration Engine slice 2: read resilience is opt-in via CLUBARR_INTEGRATION_RESILIENCE=true. Never use the read circuit to skip mutations, and never retry non-idempotent operations. See integration-engine-progress for scope and CI evidence.

- Current owner-approved work: original roadmap Integration Engine (not theme phase 9). Read [plan](docs/plans/integration-engine.md) and [progress](docs/plans/integration-engine-progress.md) first. Preserve existing settings, driver contracts, permission checks and the shared HTTP client. Do not mark the entire engine complete until all acceptance gates pass.

- Read [docs/plans/theme-track-progress.md](docs/plans/theme-track-progress.md) before resuming the stability/theme work. It records the owner's design decisions, merged changes, open pull requests, known limitations and the next step. Fetch current GitHub state before relying on its CI snapshot.
- Every coding agent (Claude, ChatGPT, Codex or another) must update the relevant progress file and shared handoff whenever it changes the cross-agent state. Record implementation paths, test evidence, unverified behaviour and PR/commit references. Keep release and merge status factual.
- The owner inserted a theme track (9, 10, 10.1, 11) ahead of the original integration and production milestones; those original goals remain pending. See ROADMAP for the distinction.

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
- Each phase keeps `docs/plans/phase-N-*.md` (plan) and
  `docs/plans/phase-N-progress.md` (status, next step) up to date and ends
  with `docs/audit/<phase>.md`, CHANGELOG (Unreleased) and ROADMAP.
- Resuming work: read this file, the phase plan, its progress file and
  `git status`/`git log`, then continue from the next unfinished step.
- Plugins with backend code are trusted code with full system access: never
  describe them as sandboxed. Language packs and themes are data only.
- Security enforcement (Phase 8): new access policies start in monitor
  mode; suspensions and revocations need the admin's explicit switch;
  never claim a server enforces what its API can't do (mark it
  "monitored only"); one suspicious signal is never proof of sharing.
