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

## Phase 1 — Member Control Center (implemented; CI pending)

Branch `feature/member-control-center-v2`, base README PR #68 merged at cb6f462 (CI #638 6/6). Extend existing /admin/users Directory with six responsive, keyboard-accessible count/filter cards. Totals cover non-admin members only, independent of filters. Enabled excludes suspended and expired; expired excludes suspended; expiring within 7 days and no active enabled-server account overlap enabled. Saved account state is not a live health or playback check. Reuse existing search, groups, request and server filters, pagination, create/export and bulk mutation paths. Lifecycle filters exclude admins and clear when admins-only is selected. Bulk URL now requires members.manage; server-side authorization remains unchanged. Two feature regressions authored first for counts/filter semantics, staff visibility and no remote calls. No new routes, dependencies or migrations. Local RED/GREEN and browser/live verification unavailable; full CI required. Next phase 2 after owner-approved merge.
