# Member Management V2

Extend the existing Clubarr member directory, account detail, group rules and access services. Preserve server-side authorization, provider capabilities, membership data and existing routes. No parallel membership engine. Plex, Jellyfin, Emby and Silo remain supported according to their real capabilities.

## Phases

1. Member Control Center — lifecycle counts, search/filter navigation, access review and permission-aware existing actions.
2. Member Dashboard — individual profile, account/access summary, request and activity evidence.
3. Access Manager — existing server account, library and access editors with clear scope and capability boundaries.
4. Groups & Policies — effective saved rules, group defaults and overrides, review before changes.
5. Membership Lifecycle — renewal, expiration, suspension, inactivity and recovery.
6. Import & Migration — existing-account linkage, duplicate checks and safe provider-aware migration options.
7. Engine Hardening — locks, retry/recovery, safe destructive actions and authorization review.
8. Verification & Beta — regression, role and provider matrix, browser and upgrade verification, owner-approved release.

## Phase 1 — Member Control Center (merged)

Branch `feature/member-control-center-v2`, base README PR #68 merged at cb6f462 (CI #638 6/6). Extend existing /admin/users Directory with six responsive, keyboard-accessible count/filter cards. Totals cover non-admin members only, independent of filters. Enabled excludes suspended and expired; expired excludes suspended; expiring within 7 days and no active enabled-server account overlap enabled. Saved account state is not a live health or playback check. Reuse existing search, groups, request and server filters, pagination, create/export and bulk mutation paths. Lifecycle filters exclude admins and clear when admins-only is selected. Bulk URL now requires members.manage; server-side authorization remains unchanged. Two feature regressions authored first for counts/filter semantics, staff visibility and no remote calls. No new routes, dependencies or migrations. Local RED/GREEN and browser/live verification unavailable; full CI required. PR #69 merged f59b8347d101507629ed32d157d6b1f67a52fadc, [CI #649](https://github.com/Lolles1911/Clubarr-next/actions/runs/48068452066) passed all six jobs.

## Phase 2 — Member Dashboard V2 (merged)

Branch `feature/member-dashboard-v2`. Extend existing AdminMember detail with a responsive summary, membership state and expiry warning, counts of active/pending/disabled accounts and accounts on disabled servers. Counts are mutually exclusive; disabled server takes precedence. Eligible count requires enabled membership and active account on enabled server, not proof of actual playback or library access. Reuse existing request access summary (zero/unlimited distinct), saved stream limit, section shortcuts, existing deferred viewing history and recent requests/activity. Read-only UI hides mutation controls and disables account editing; existing server-side permissions unchanged. Two feature regressions cover all four provider account types, suspension and read-only role. No new routes, dependencies or migrations. Local RED/GREEN and browser/live verification unavailable. CI required. PR #70 merged f727e70d607936d0533849d6b71378faf39e555c, [CI #668](https://github.com/Lolles1911/Clubarr-next/actions/runs/48070450906) passed all six jobs.

- CI #660: PHP 8.3/8.4 failed Pint import ordering in AdminMemberController.php, fixed in 394802b (exact formatter diff). PostgreSQL failed MemberProfileOverviewTest line 50 (expected disabled, got enabled; 769 other tests passed). The test used update on guarded disabled_at; fixed fixture in 4617896 using forceFill()->save() and asserting persistence before checking the response. No production authorization or assertion weakened. Larastan and Docker passed. Replacement CI #668 passed all six jobs.

## Phase 3 — Access Manager V2 (merged)

Branch `feature/member-access-manager-v2`. Extend existing server access cards with unknown/all/restricted library scope, saved catalogue count, missing selections, and edit mode derived from enabled server, linked identity, account status and ChangesLibraries capability. Remote edit and saved-only edit distinguished; disabled server rejects library changes (409) before provider call. Existing authorization, target ownership and catalogue validation retained. Unknown scope starts with no libraries selected; review proposed names/all scope, require confirmation, validate selection against saved catalogue, reset drafts if saved scope/catalogue changes. Existing check/reconcile/remove/link controls preserved. Two feature regressions authored first. No dependencies, routes or migrations. Local RED/GREEN and practical browser/live verification unavailable; full CI required. Concurrent update protection remains a hardening task. PR #71 merged e9a650cc9340108a68a3eab0979f7f8b10f834f6; [CI #679](https://github.com/Lolles1911/Clubarr-next/actions/runs/48071500263) 6/6.

## Phase 4 — Groups & Policies V2 (implemented; CI pending)

Branch `feature/member-groups-policies-v2`. GroupRules read-only policy projection uses saved values and existing defaults, including max streams, no-end and request overrides. Null defaults mean no group rule, zero request quota remains zero, null saved numeric limit remains unlimited. Mismatches identify saved values that would change on group application; overrides intentionally differ. Show contributing groups and current policy on individual profile. Existing group editor shows proposed rules and linked-member count at page load, confirms member-wide updates and explains removal does not undo previously saved values. No new enforcement, routes, dependencies or migrations. Two feature regressions authored first; local RED/GREEN, browser and live provider verification unavailable; full CI required. Concurrent group changes and actual remote enforcement remain outside this slice. Next Phase 5 Membership Lifecycle.
