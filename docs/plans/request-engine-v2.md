# Request Engine V2

Eight owner-approved slices. Preserve the existing Requests, DirectRequests, MediaRequest, Seerr/Arr integration, webhook and playback verification systems; no parallel request engine. Preserve Plex, Jellyfin, Emby and Silo capabilities and distinctions between external request acceptance, import and authorized playback. Do not infer download or approval states that are not observed. Keep member Danish and English translation requirements.

1. Request Control Center — all local requests, filters, counts and attention.
2. Request Manager — request detail, known lifecycle events, retry eligibility, safe actions and audit.
3. Discover V2 — improved catalogue and artwork, popular/upcoming only where source supports them.
4. Request Builder — film/season/episode review, quota quote and duplicate/access checks.
5. Download and import — provider-observed progress and verified playback, clear unavailable states.
6. Policies — existing quota/access/group overrides and approval capabilities, avoid inventing provider approval.
7. Engine hardening — idempotency, concurrency, retries, webhook validation and recovery.
8. Verification and beta — role/compatibility/regression matrix and staged release.

## Phase 1 — Request Control Center (merged)

Base eb73987 (Media Server Engine V2 phase 8 merged, main CI #497 green). Branch feature/request-control-center-v2.

- Extend existing /admin/request-queue and its permission, keep existing Arr issues/recheck/retry routes and navigation key. Local Clubarr media_requests, including wish submissions, all-time aggregate counts and bounded 25-row history with independent request_page pagination. Grouped status counts and SQL quota aggregates; no remote reads or write on page load. Existing Arr queue fetched on explicit load/destination choice.
- Direct state from stored status only, Seerr rows (no arr_title_id) labelled sent, not approved/available; unknown direct state explicit. Available means Arr imported, ready_at means historical playback confirmation, not necessarily whole request or current access. Needs attention overlaps status counts and matches existing issue list (direct errors/expired/cancelled). Units/refunds are all-time member request costs excluding wishes, not remaining weekly quota. No raw errors, tokens, external account IDs, submission keys or emails in new projection. Member names require members.view; non-full staff do not see administrator identities. Settings/analytics links permission gated.
- Search title, status/source/type/origin filters; global KPIs unaffected by filters; responsive cards/pipeline and existing issue tools retained. No new mutation endpoints, dependencies or migrations. Three feature cases and two SSR cases authored first; full local RED/GREEN unavailable. Actual provider/browser and scale tests outstanding.

- Verification: [PR #60](https://github.com/Lolles1911/Clubarr-next/pull/60) merged into main on 2026-12-08, merge commit `bb92c7b690f4e736bc7a68768704883e4f4a509a`. [PR CI #500](https://github.com/Lolles1911/Clubarr-next/actions/runs/48053669066) passed all six jobs (PHP 8.3/8.4, PostgreSQL 17, MariaDB 11, Larastan, Docker build/update/restart). Main CI #501 was subsequently cancelled. No new release published.

## Phase 2 — Request Manager (merged)

Add individual request detail, observed lifecycle events, retry eligibility, permission-gated safe actions and audit. Preserve existing request semantics; do not invent lifecycle events or provider states.

- Dedicated GET `/admin/request-queue/{mediaRequest}` with existing `requests.manage` route permission, shared row projection and a link from each request card. No provider calls; show persisted creation, playback confirmation, deadline and next check separately; episode evidence and units as recorded, unknown/external Seerr state explicitly not verified. Retry eligibility reused from existing active direct error/deadline policy; existing POST lock and database revalidation unchanged, no extra mutations.
- Audit history limited to 30 directly linked queued/quota returned/retry scheduled events, with audit permission, no actor/IP/raw metadata. No complete transition history or remote Seerr decisions claimed. No migration or dependency. Three feature tests authored before implementation; local RED/GREEN unavailable, browser/live verification pending.

- PR #61 CI correction: CI #516 reported Larastan's redundant nullsafe access on the non-null audit created_at timestamp. Fixed in c383254 by using normal property access; existing test gate retained. Original PHP 8.3/8.4 and PostgreSQL jobs passed; replacement [CI #521](https://github.com/Lolles1911/Clubarr-next/actions/runs/48055570240) passed all six jobs; [PR #61](https://github.com/Lolles1911/Clubarr-next/pull/61) merged into main, commit `d1ad9246f906263d43d9aa62509c4ceb02195934`.

## Phase 3 — Discover V2 (merged)

- Branch `feature/request-discover-v2`. Featured title uses an existing popular poster and permitted details/search action only. Filter locally by film/series and choose grid/rail; preserve provider order, distinct TVDB/TMDB series identity and existing access checks. Search moves above discovery, fallback retains destination and history filters. Upcoming remains a separate provider-supported rail. Added Danish controls and explicit empty states. No new provider reads, routes, migrations or dependencies.
- Two JS tests authored before implementation for filtering, deduplication and absent data. [PR #62](https://github.com/Lolles1911/Clubarr-next/pull/62) merged into main, commit `94f4ed0e4bf226b5ee11db9ac4e81679385c69e5`; [CI #533](https://github.com/Lolles1911/Clubarr-next/actions/runs/48056513903) passed all six jobs. Browser/mobile and live integration checks pending. Next Phase 4 Request Builder.

## Phase 4 — Request Builder V2 (merged)

- Branch `feature/request-builder-v2`. Extend existing TitleDetail dialog with choose-content and review steps. Direct series can select all quoted missing episodes or clear selection; validate distinct positive episode numbers against the selected season, preserve whole-film and Seerr one-unit semantics. Review shows exact selection, projected remaining weekly units and notification option. Unlimited quota remains unlimited.
- `requestBuilder.js` builds a validated draft and compares snapshots. Review is invalidated on selection, context, access, cost/quota or notification changes. Obsolete quote responses cannot authorize a draft. The existing server submission independently checks access, duplicates, availability and quota; review is not a reservation. Preserve direct retry using the existing submission key and frozen payload after uncertain submission; no new automatic Seerr retry.
- Three JS regression cases authored first for invalid selection, quota, review invalidation, movie and Seerr rules. Local full RED/GREEN and browser/live verification unavailable; [PR #63](https://github.com/Lolles1911/Clubarr-next/pull/63) merged into main, commit `0b82762eaf3bbda57fc3429dbc2a849d0f99b011`; [CI #549](https://github.com/Lolles1911/Clubarr-next/actions/runs/48057761784) passed all six jobs. Danish translation keys checked. No new dependencies, migrations or routes.

## Phase 5 — Download & Import V2 (merged)

- Branch `feature/request-download-import-v2`. Explicit read-only `GET /admin/request-queue/{mediaRequest}/download` uses existing request permission, throttling and configured enabled Arr destination; resolve catalogue ID to internal Arr record ID before matching queue items. Inspect at most 100 records; expose allowlisted state and byte percentage only for valid total/remaining sizes. No matching record is not proof of completion; partial queue coverage and provider failure are explicit. No raw file paths, release titles or provider errors returned.
- Admin Request Manager separates this timestamped observation from persisted episode import and historical verified playback. Sonarr observations are series-wide (not matched to a particular season/episode), no aggregate download percentage. Seerr download evidence unavailable. No automatic polling, state mutation, new dependencies or migrations.
- Two feature regression cases authored first for identity match, bounded incomplete coverage, unavailable progress, access control, disabled destination and no writes. Local full RED/GREEN unavailable; Practical browser/live provider verification pending. Next Phase 6 Policies.

- CI #562: four PHP/database jobs failed the same RequestDownloadTest assertion (expected 403, got 302 because no initial admin existed, triggering RequireSetup). Larastan and Docker passed. Fix 8194290 creates the admin before the member permission check; the 403 assertion and production authorization remain unchanged. Replacement [CI #569](https://github.com/Lolles1911/Clubarr-next/actions/runs/48059302031) passed all six jobs; [PR #64](https://github.com/Lolles1911/Clubarr-next/pull/64) merged into main, commit `5429b1cf33fd1dbe461db3b24e932903bba95746`.

## Phase 6 — Request Policies V2 (merged)

- Branch `feature/request-policies-v2`. Control Center explains current provider, configured (not live) status, rolling quota window from Requests::WINDOW_DAYS, units per title/episode and the existing approval boundary. Seerr controls external approval; direct Arr uses existing server-side checks, no new approval workflow.
- Individual Request Manager exposes current saved member access and quota, remaining quota from Requests::remaining, eligibility from Requests::accessSummary and provenance from GroupRules::requestDefaults plus saved overrides. Group defaults and saved effective values are separate; warn about differences without changing the user. Null limit remains unlimited, zero remains zero. Member policy requires members.view, hides admin policy from non-full staff, and excludes wish submissions. Links point to existing permission-gated settings; existing mutation authorization unchanged.
- Two feature regression cases authored first for group defaults, individual overrides, zero/unlimited quota, provider configuration, permission and no remote calls. [PR #65](https://github.com/Lolles1911/Clubarr-next/pull/65) merged into main, commit `d530b61f8f302610ffdd723c617c1f651d299174`; [CI #585](https://github.com/Lolles1911/Clubarr-next/actions/runs/48061070979) passed all six jobs. Browser/live integration and local RED/GREEN verification pending. No new routes, mutations, migrations or dependencies.

## Phase 7 — Engine Hardening (merged)

- Branch `feature/request-engine-hardening-v2`. Under existing member quota lock, a saved submission key is a successful replay only for matching provider/title/type, and for direct requests matching destination, season, quoted cost and explicit episode set. Legacy omitted episode selection remains supported. Mismatches fail with a translated safe validation message; existing same-user key uniqueness and retry behavior retained. No claim of external exactly-once delivery if Seerr accepts a request before the local save fails.
- Scheduled batch only selects valid direct movie/TV records with positive IDs; recheck identity/status/due time under existing lock, deterministic ordering by due time and ID. Direct checker refuses invalid/closed records. Webhook job checks positive title ID and linked destination again within per-request lock; does not change request status. Existing authenticated/allowlisted webhook normalization, rate limit and deduplication retained.
- Three new feature cases and two extended cases for replay mismatch, closed/invalid records and detached webhook rows. Local RED/GREEN and real multi-worker/provider testing pending. No migrations or dependencies. Next Phase 8 Verification & Beta; release only with explicit approval.

- CI #601: PHP 8.3/8.4 failed Pint fully_qualified_strict_types in RequestRecoveryTest.php; fixed in c233406 by importing MediaServerException. Larastan and Docker passed; PostgreSQL and MariaDB were still running when checked. Replacement [CI #608](https://github.com/Lolles1911/Clubarr-next/actions/runs/48062490461) passed all six jobs; [PR #66](https://github.com/Lolles1911/Clubarr-next/pull/66) merged into main, commit `e5efba5119c95597faf7528908ff9fbd8de34aa9`.

## Phase 8 — Verification & Beta preparation (merged)

- Branch `feature/request-v2-verification`. Review prior phases and add [release verification matrix](request-v2-smoke-test.md) for role gates, provider capability boundaries, quota and replay, webhook recovery, responsive/member translations and Unraid upgrade. Existing seven PR gates each passed six jobs; phase 8 PR gate passed; exact release commit main gate remains required.
- Fix connection construction outside safe exception handling in Arr download observation, queue issue and refresh endpoints. Invalid saved addresses now return safe unavailable responses; existing permissions and not-found semantics unchanged, error responses private/no-store. No provider data fabricated.
- Three regression tests added before fix: invalid address, no external Seerr download endpoint, held request lock followed by scheduler recovery and single refund. Local full RED/GREEN unavailable; Live provider/browser/multi-worker verification pending. No new dependencies or migrations. No beta published; owner approval required after merge and verified main CI.

- CI #624: PHP 8.3/8.4 failed Pint return spacing in AdminRequestQueueController.php. Applied the exact formatter diff in e548ffe; content SHA matches CI's formatted file. Larastan passed; remaining jobs were running when checked. Replacement [CI #631](https://github.com/Lolles1911/Clubarr-next/actions/runs/48064243053) passed all six jobs; [PR #67](https://github.com/Lolles1911/Clubarr-next/pull/67) merged into main, commit `c996b0097795ef951c25ffa7755af87e336dc214`.

- Release: v0.43.0-beta published 2026-12-08 from 663908b8eb174382c1bcfc42ff31f3634c21404c. Main CI #636 passed 6/6; Docker release workflow 48066111079 succeeded (configured amd64/arm64 build and push). Live provider/browser/multi-worker and actual Unraid upgrade verification remain outstanding. [Release](https://github.com/Lolles1911/Clubarr-next/releases/tag/v0.43.0-beta) · [Main CI](https://github.com/Lolles1911/Clubarr-next/actions/runs/48065092955) · [Docker workflow](https://github.com/Lolles1911/Clubarr-next/actions/runs/48066111079).
