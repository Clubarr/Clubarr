# Access Engine 3C and 4 — technical handoff

The implementation in #391 builds on #390 at 0422c17 and develop at 1594f07. It defaults to off. No members change authority on upgrade. The notes below the historical heading describe earlier stages.

## Deployment and approval

1. Stop schedulers, old workers and external writers before migration or cutover. Back up the database, application key and configuration. Record the current remote user IDs and policies independently. Migrate before starting the new code on every node. Check that the normal Laravel scheduler runs on one leader.
2. Keep legacy authority for Plex, Silo, family accounts, pending or paused members and any unresolved review. The verified path supports Jellyfin and Emby with matching nonempty library catalogues, ordinary remote accounts and an independently known system ID. Test first on an isolated server. Never infer identity from the URL alone.
3. Run `php artisan clubarr:access-shadow 123 --import`, then `php artisan clubarr:access-shadow 123 --plan`. Review the original snapshot, all future rules, exceptions, group policy and consent. The plan intentionally exits nonzero. Record a clean review with `php artisan clubarr:access-shadow 123 --checkpoint=REVISION`. No command here changes live rights.
4. Only after explicit operational approval set `CLUBARR_ACCESS_ENGINE=true`, refresh cached configuration on each node and run `php artisan clubarr:access-dispatch activate 123 --revision=REVISION --server=7=SYSTEM_ID`. Repeat the server option for every linked server. The CLI trusts the operating-system operator. The transition checks live policies outside the transaction and revalidates the checkpoint under the AccessCoordinator member lock. It changes no remote permissions on activation.
5. Start the scheduler. Monitor access_member_states, access_account_states, access_events and audit entries. The existing member form now marks live rule changes. An old shadow form or stale live version returns HTTP 409. Review again before submitting. Existing invitation, self-service, family, legacy expiry and blanket enable paths cannot safely express scoped rights and are restricted for managed members.

## Admin interface

Full administrators can now import a member's current access directly from Members → member → Access Manager. Import is explicit, idempotent and read-only with respect to remote servers. The existing proposal form supports finite single-use trials and audited free renewal choices, and displays the current period rather than only the original event. Saving a matching review stores a checkpoint; activation requires the existing global configuration switch, independent server IDs for every linked server, explicit operator confirmation of backup and quiesced writers, and the same remote and version checks as the CLI. Configure CLUBARR_ACCESS_ENGINE=true through the container configuration and restart only for an isolated, reviewed Jellyfin/Emby pilot. Existing members are not migrated automatically. Plex/Silo/family accounts and unresolved reviews remain unsupported. No payments.

## Runtime

AccessEnforcement uses the existing member state as a versioned work item. The scheduler checks due rows each minute. A claim excludes competing workers. AccessRenewalRules handles opted-in finite free periods before AccessResolver computes scopes. Use `php artisan clubarr:access-dispatch opt-in 123 --membership=45 --actor=1 --reason="Recorded consent"` or opt-out with an authorized full administrator. Trials, imports and lifetime terms do not renew. No payments.

AccessManager verifies the endpoint binding, system ID, library catalogue, remote ID, enabled state and exact scope. The Media Browser driver checks policy and dispatch authorization immediately before its single policy write. It rereads remote evidence before recording the applied version. A verified engine closure may reopen with new libraries in the same policy write. Explicit holds override grants. MemberRequests delivers a scoped loss notice after confirmation. The event and applied state commit together. Delivery is best effort, so a process exit after commit can lose the notice.

A successful pass schedules the next rule boundary or a 15-minute verification. Each failed account retries after 2, 4, 8 and 16 minutes. Five failures require operator review. Healthy accounts continue. Investigate identity or catalogue drift and ambiguous writes independently. A failed verification can leave remote access unchanged past expiry. Never blindly replay a write. After correcting the cause use `php artisan clubarr:access-dispatch retry 123`. For an interrupted claim, stop and confirm termination of the old worker, verify all actual policies and supply `--recover=VERSION` after 30 minutes. Recovery fences the old version.

## Rollback and limits

Stop writes and obtain a fresh plan. Run `php artisan clubarr:access-dispatch rollback 123 --revision=REVISION --server=7=SYSTEM_ID` only with matching baseline rights, no outstanding scoped rules and no holds. The command also works with the switch off. Turning the flag off freezes managed jobs and keeps the authority fence. It does not hand members back to legacy. The migration refuses to discard active state. If scopes differ, retain evidence, reconcile manually and check later changes before restoring. A database restore cannot undo remote writes.

CI uses simulated Media Browser responses. On revision 042a5ae the PHP 8.3 suite passed 1,050 tests with 11,656 assertions and PostgreSQL passed 1,049 with the SQLite-only rehearsal skipped. The SQLite test uses two independent connections, an overlapping delivery, an upgrade over a populated checkpoint and restoration from a quiesced file copy. See [#391](https://github.com/Clubarr/Clubarr/pull/391) for final head results, including the later recovery and stale-form tests.

Before production, rehearse on real Jellyfin and Emby versions, restore production-like MariaDB and PostgreSQL backups, and check extensions or direct SQL writers that bypass model events. Remote APIs have no transactional compare-and-swap. Out-of-band changes during the HTTP write can only be detected by readback. Manual holds have no automatic release. Resolve them with a separate audited operator review. Revalidate #390 and rerun CI on the final develop base.

## Historical implementation notes


This phase slice provides a pure per-account planner and connects it to the existing shadow CLI. It deliberately does not enable Access Engine enforcement. A future executor must be the sole writer for opted-in members, and use AccessManager rather than call drivers independently.

## Operator assessment

After an explicit shadow import, run:

```sh
php artisan clubarr:access-shadow 123 --plan
```

The command is read-only, exits nonzero deliberately and always returns activation_allowed=false. Do not combine --plan and --import. A local assessment cannot independently verify remote identity, live catalogue or applied permissions. It never uses the stored catalogue as trusted evidence and never assumes that a disabled account was closed by Access Engine.

The pure planner accepts explicit evidence from its future coordinator and produces none, manual_review, change_libraries, disable or enable. All-library access is null only when explicitly granted; no libraries is an empty array and must never be passed to a driver as all. All minus a library requires verified catalogue evidence. Unknown current scope, pending accounts, protected members and unsupported driver operations block changes. Enable requires proof of an engine-owned closure; manual closures cannot be reopened by a grant. No deletion exists in this planner.

## Advisory revision

Each assessment includes a SHA-256 revision over the local member snapshot, all membership/grant/exception rows (including future and revoked rules), and the computed assessment. Re-reading unchanged inputs and effective time boundaries gives the same revision. A rule change or remote identity change invalidates the prior revision. This is intentionally not an applied version, ownership flag, or evidence of remote state. Existing legacy writers are not all serialized by the member lock; a revision must never authorize a driver call. The future coordinator must recheck revisions together with live evidence and shared write locking before enforcement.

## Concrete cutover inventory

Source search plus inspection of CheckAccess, AccessManager, ServerType, SelfService and User on the preceding implementation branch. The list is not an exhaustive writer audit; each path must be checked on the actual integration base before activating a member.

| Area | Current path | Required transition |
| --- | --- | --- |
| Global expiry, notification and self-resume | CheckAccess, SelfService, Housekeeping | Keep legacy behavior for legacy members; prevent global expiry/resume for scoped members and replace with versioned scoped jobs. Preserve global safety locks. |
| Manual administration | MemberAdmin, AdminMemberController, AdminMemberBatchController, AdminServerUsersController, AdminManagementController | Distinguish intentional global suspension from scoped grant mutation. Route all scoped writes through one coordinator, including API-equivalent actions. |
| Invitation and renewal | Redeemer, GroupRules, MemberRequests, AdminDecisionsController, AdminInvitationController, DiscordInteractionsController | Translate accepted invitations to their server scopes; do not extend unrelated rights; resolve no_end policy. |
| Automated changes | EndAccess, ExtendAccess, EnableMember, DisableMember, EnableAccount, DisableAccount, SetLibraries, Scheduler | Keep explicit global sanctions; prevent direct writes for opted-in members. Define mixed-duration conditions before enabling workflows. |
| Server synchronization | ServerSync, AccessManager, ServerLibraryCatalog, Waitlist, InactivityAutomation, ExistingUsers, FamilyUsers, ClaimAccountController | Separate observed state from desired state; retain pause/claim/waitlist semantics and handle family members explicitly. |
| Security and API | Security/Enforcer, Security/PolicyEngine, Api/V1Controller, EnsureActiveMember | Preserve security sanctions and membership-wide protection; update read models and API to represent scoped access consistently. |

## Next implementation gate

- Persist per-member authority and per-account applied version, closure provenance and retry state, under the same lock used by every relevant legacy mutation.
- Introduce the coordinator with no transition path exposed until all relevant writers are routed and tested. Recheck remote identity and fresh driver capability; verify scope and the plan version immediately before applying.
- Driver calls must be outside the transaction; record results atomically and distinguish partial family failure. AccessManager::enableOne clears inactivity flags; only call it for proven engine-owned closures after all guards pass. AccessManager::disableOne has family follow-up; do not assume success for every family account.
- Exercise previous-version upgrade/rollback with a populated backup; test concurrent jobs, partial remote failures, manual closure, group/invite changes and family users. Retain the old authority when any result is ambiguous.
- Until these gates are met, no activation endpoint, scheduler or payment integration is present.

Tests: AccessReconciliationPlanTest and AccessReconciliationPreviewTest; full repository CI remains required. The preview does not demonstrate a real driver change or certify production readiness.

## Handoff after reviewing #382–384

Keep legacy authority. The #383 description predates its admin form and cancellation routes. Full-admin access and request deduplication protect proposals only. The admin page and CLI both use LegacyAccessShadow. Keep AccessResolver as the only scope calculation. Reuse AccessManager for any later driver work. Consolidate the duplicate grant insertion and scope-key calculation in import and manual rules before adding another producer.

- Revision format 2 includes endpoint, driver type and configured machine ID. Older snapshots deliberately show legacy_changed. Compare them manually against a backup before any audited rebaseline. Never automatically replace the old snapshot. A matching local hash cannot detect replacement behind an unchanged URL.
- Bind any future approval to a fresh revision. Serialize existing writers and jobs per member, check ownership and applied version again before dispatch, and verify remote identity, catalogue and actual permissions after each operation. Reject stale work and preserve manual and MemberAccountProtection holds. Test overlapping expiry, renewal, cancellation, server sync and partial family retries on real database connections.
- Stop writers before rollback. Dropping revoked_at with cancellations is blocked because it would restore both allows and denies. Rehearse restoring a populated backup and reconciling later changes, including older code that ignores revoked_at. Do not rely on schema rollback alone.
- Recheck each PR after retargeting. The changes here are advisory only. No worker, activation route or live access writes.

## Shared proposal coordinator

AccessCoordinator centralizes member row locking and grant insertion for the shadow import, manual proposals and reconciliation preview. Grant insertion requires a transaction and validates the member/membership/server relationship and entire scope before writing. Null explicitly means all; an empty selection writes no grants. Existing authorization and request idempotency remain in ManualAccessRules. This does not serialize legacy writers, persist applied versions, verify remote state or authorize a cutover. Legacy authority remains unchanged.

## Versioned local checkpoint

After obtaining a matching assessment with `--plan`, an operator may explicitly store its revision using `php artisan clubarr:access-shadow 123 --checkpoint=REVISION`. This rechecks the revision under the member lock and rejects unresolved differences, blocked accounts and stale reviews. Identical reviews are idempotent; a changed matching review advances the member and desired-account versions. The existing member remains under legacy authority and applied versions remain null. No remote observation, approval to execute, scheduler or activation is implied. Existing legacy writers still need to join the coordination protocol; checkpoint freshness alone does not establish remote correctness. The migration refuses rollback if any nonlegacy authority or applied version is present.

## Remote evidence and remaining cutover

MediaBrowserDriver::observedAccess now accepts strict: true for Jellyfin/Emby. It uses the existing GET reader, rejects administrators, unknown flags and malformed library scopes rather than coercing them, and returns a canonical selection. Existing member diagnostics retain their previous behavior. This is only one part of remote verification: verify the configured server identity against an independently established ID, validate a fresh complete catalogue, check actual scope/status before and after each action and recheck the member revision. Plex and Silo still require explicit capability-specific verification. The local checkpoint is not permission to activate. Complete the legacy writer audit, exclusive authority transition, versioned dispatch/retries and populated backup/rollback rehearsal before enabling the scheduler or payment contracts.
