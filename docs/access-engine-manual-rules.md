# Access Engine phase 3B: manual rule foundation

This is a shadow-only application service and admin form within the existing member Access Manager. It is not a payment API or activation mechanism. Existing member administration remains the only live access writer.

## Manual proposals

- Only a full administrator can record a proposal for a previously imported, non-admin member.
- A free grant is scoped to an enabled linked server and explicit library selection (null means all, including future libraries). Empty selections are invalid.
- Personal allow/deny exceptions use the same validated server/library scope. Deny precedence and half-open UTC validity remain the responsibility of AccessResolver.
- Every request requires a UUID, reason and valid interval; a repeated identical request returns the original record. Reusing the key with a different payload is rejected. Membership/exception and event are committed together.
- Stored catalogue validation is not live provider verification. No wallet, billing state, payment claims, external calls, notifications or legacy writes are introduced.
- Full administrators can create and cancel proposals in the imported member's existing preview. The form requires an explicit server, scope, validity and reason. Cancellation preserves the record and audit events; edit is intentionally cancel and replace. The UI offers one server and one library or all libraries per proposal. All dates in the form are UTC.
- Creation and cancellation use the normal admin middleware, throttle, CSRF, permission mapping and request validation. There is no separate menu or payment UI. The legacy import is still an explicit operator CLI action.

## Phase 3C activation gate (not implemented)

Before any enforcement switch is exposed:

1. Inventory all legacy read/write paths on the merged develop revision; classify global suspension, invitations, group rules, expiry, automation, API and remote synchronization. Route opted-in members through one authoritative coordinator; keep legacy members on their existing path.
2. Lock and recheck the member, account identity, server catalogue, proposal version and comparison. A comparison that matches now is not proof of future equivalence. Block unresolved policies and unknown scope.
3. Produce a deterministic reconciliation plan per server. Never send an empty/unknown selection as all. Never automatically reopen a manually disabled, paused or pending account. No account deletion.
4. Verify driver capability and remote identity; do not resolve all-minus-library from stale/unknown catalogues. Persist desired and applied versions separately; record failures and retry safely.
5. Exercise a real previous-release upgrade and rollback on a disposable installation. Confirm no rights expansion or loss, including mixed timed/unlimited access, family accounts, partial provider failure and concurrent legacy changes.
6. Only then enable an explicit, per-member pilot. No default activation, no payment or scheduler wiring before this gate.

## Verification

Run the focused AccessManualRulesTest and AccessManualAdministrationTest, the JS access-proposals test and the full repository CI matrix. Tests and source changes are separate commits. CI and integration review are required before merging the rule foundation. Mobile/desktop visual verification, historical data handling and the full activation gate remain outstanding. Do not treat this as activation-ready.
