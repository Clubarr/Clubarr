# Access Engine phase 0: legacy contract

This is a characterization baseline, not a change to access policy. The development plan is in [Clubarr-dev](https://github.com/Clubarr/Clubarr-dev/blob/c0728efa4be5362c27016c448250d4e26ed56e64/docs/access-engine-plan.md).

## Access field audit

The following is a starting inventory from source inspection and code search (default branch search plus develop source checks). References are grouped by responsibility, not an exhaustive call graph. Recheck all writers on the actual integration base before enabling enforcement.

| Field | Key readers | Mutation paths or paths requiring write audit |
| --- | --- | --- |
| `access_expires_at` | User, PolicyEngine, AccountSummary, MemberControlCenter, CheckAccess, automation conditions/triggers, API V1, dashboard and notifications | Redeemer, GroupRules, MemberAdmin, SelfService, automation EndAccess/ExtendAccess, admin batch/management/server users, API V1, Discord interactions |
| `disabled_at` | User, EnsureActiveMember, AdminRole, TwoFactor, sign-in, PolicyEngine/Enforcer, member requests and dashboard | MemberAdmin, automation EnableMember/DisableMember, inactivity automation, waitlist/return flow, API V1, admin server users |
| `library_ids` and `library_access_known` | ServerAccount, Invitation, MemberServerSupport, NewOnServers, ServerLibraryCatalog | AccessManager, InvitationMaker, FamilyUsers, automation SetLibraries, MemberAccessController, admin invitation flows, media server drivers |
| ServerAccount status | User, AccountSummary, PolicyEngine/Enforcer, MemberControlCenter, streaming limits, member dashboard | AccessManager, ServerSync, ExistingUsers, SelfService, Waitlist, InactivityAutomation, FamilyUsers, claim/account flows, API V1, automation EnableAccount/DisableAccount |

## Baseline tests

- LegacyAccessContractTest: active/pending/disabled accounts; global suspension; exact expiry boundary; multi-server global expiry with fake HTTP and notification deduplication; no_end with suspension; unknown vs known-all vs explicit library scope.
- JoinTest: existing invitation redemption preserves a later deadline, clears it for an unlimited invitation, and never replaces an unlimited deadline with a timed invitation.
- Existing MemberLifecycleTest, AccessTest, MemberAdminTest, MemberGroupPolicyTest, SelfServiceTest, NotificationPreferencesTest and automation tests cover adjacent legacy behavior.

Run `php artisan test --filter=LegacyAccessContractTest`, `php artisan test --filter=JoinTest`, then `composer test` with the repository's normal CI environment.

The legacy model regards the deadline as expired only when strictly past; CheckAccess selects it at or before now. The characterization intentionally preserves this difference.

## Proposed decisions for subsequent phases

- Mixed durations: compute timed/unlimited at the server scope; global suspension overrides all grants. Do not silently reinterpret legacy global timed/unlimited automation conditions for mixed members. Block transition when a relevant rule is ambiguous.
- no_end: preserve legacy behavior for legacy-mode members. For new paid scopes, group no_end must not silently convert payment terms into lifetime grants. Explicit audited grants may overlap paid grants.
- Trials: one per member and stable offer identity by default. Renewal or a renamed offer must not reset trial history. No automatic charge.
- These are design proposals, not implemented changes. Resolve and test them before relevant enforcement transitions.

## Release gate

No production files or schema are changed in phase 0. Verify the focused and full CI suites before merge. A green run is necessary before treating the characterization as established. Further audit of indirect writers and additional edge tests may be needed before phase 2/3.
