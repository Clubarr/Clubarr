# Member Management V2 — release verification

This is a release checklist, not a record of completed live tests. All eight slices have passed their six-job PR gates and are merged. The exact main release commit must pass CI before tagging. Use disposable accounts and authorized test servers; do not perform destructive tests on production.

## Automated coverage

| Area | Regression evidence | Remaining practical checks |
| --- | --- | --- |
| Member directory | MemberControlCenterTest | Filters, large member list and staff permissions |
| Profile | MemberProfileOverviewTest | Layout, account evidence, activity and quota |
| Libraries and access | MemberAccessManagerTest, MemberAccessHardeningTest | Real provider capability, stale drafts and lock recovery |
| Groups | MemberGroupPolicyTest | Combined groups, request overrides, member-wide updates |
| Lifecycle | MemberLifecycleTest | Renewal, expiry, suspension and inactivity automation |
| Linking and migration | MemberImportMigrationTest, LinkExistingTest, ImportTest | Fresh candidates, duplicates and source retained |
| Final access boundaries | MemberVerificationTest | Unlinked account rejection, foreign account rejection, stale membership revision |

Required CI: PHP 8.3 and 8.4, Pint/JS/Vue checks as configured, Larastan, PostgreSQL 17, MariaDB 11, Docker smoke. CI fixtures are not real provider or multi-worker verification.

## Manual matrix — not yet executed

| Scenario | Expected result | Status |
| --- | --- | --- |
| Full admin, restricted staff, ordinary member | Permissions enforced on reads and mutations; unauthorized actions rejected | Pending |
| Enabled, expired, suspended and open-ended memberships | Separate saved states, correct counts, no implicit unsuspension | Pending |
| Plex | Link an existing share, check setup/access; respect provider capability | Pending |
| Jellyfin and Emby | Check actual library selection, edit reviewed scope, verify with test playback | Pending |
| Silo | Check setup/claim and linked access; no invented library or session capability | Pending |
| Group no-end, max stream limit, request zero/unlimited and override | Saved values and defaults distinguished; no silent overwrite of request overrides | Pending |
| Renewal 7/30/90/365 days | Review draft before save; preserve suspension and group rules | Pending |
| Inactivity exemption/grace and warning | Saved evidence matches current records; assess automation separately | Pending |
| Import refresh, stale selection and duplicate destination | Reject duplicate; revalidate selected account; preserve source | Pending |
| Concurrent direct library update, reconciliation and removal | Held lock rejects conflicting operation; stale supplied revision rejected | Pending |
| Bulk, automation, import and concurrent linking | Verify races and recovery; not covered by the individual account lock | Pending |
| Provider timeout or partial success | No invented success; inspect remote state and reconcile before retry | Pending |
| 390/820/1440 px, dark/light and keyboard | No clipped controls, clear focus and readable confirmation | Pending |
| Disposable Unraid upgrade from beta 43 | Backup /config, verify image version, database, accounts, groups and scheduler after restart | Pending |

## Release gate

- [x] Phases 1–7 merged after passing all six CI jobs (PRs #69–75, CI #649, #668, #679, #691, #702, #713, #725).
- [x] Phase 8 PR #76 merged 949cdd0; CI #735 passed all six jobs.
- [ ] Exact main release commit passes all six jobs; remaining checks explicitly recorded.
- [x] Owner approves publishing v0.44.0-beta.
- [ ] Confirm tag does not already exist before publication. Never move a published tag.
- [ ] Verify release workflow build/push and image manifest for linux/amd64 and linux/arm64; verify deployed version on disposable test host.
- [ ] Upgrade test with preserved /config and rollback backup. Record actual test evidence.
- [ ] Address outstanding practical integration and concurrency checks before stable promotion.

Known limitations: direct library edits and individual removal share the account reconciliation lock, not a universal lock across all mutations; optional revision is backwards compatible and older clients without one are not protected against stale edits. Concurrent linking and remote partial-success recovery remain unverified. Linking existing accounts does not copy media, passwords, library assignments or watch history. No beta is published by this checklist.

## Reported mobile regression

- iPhone screenshot on beta 44 confirms the member directory's narrow table layout is unusable. Responsive card fix implemented; actual device retest pending. Check long identity strings, request state and quota, select-all, admin exclusion, pagination and manage links on phone/tablet and desktop.
