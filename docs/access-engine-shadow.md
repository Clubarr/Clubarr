# Access Engine phases 1–2: isolated foundation and shadow pilot

Based on [the development plan](https://github.com/Clubarr/Clubarr-dev/blob/c0728efa4be5362c27016c448250d4e26ed56e64/docs/access-engine-plan.md).

The migration creates access_memberships, access_grants, access_exceptions and access_events. It does not import, update or enforce legacy member access. No scheduled task or HTTP endpoint invokes the new engine. The legacy model, drivers and expiry job remain authoritative.

## Contract

- A membership has a globally unique source pair, price kind, status, UTC Unix-second validity, renewal/trial flags, version and optional legacy snapshot. Only active membership records contribute grants. A future payment adapter must create active paid records only after verified settlement; there is no payment handling here.
- Grants are server-scoped, with null library explicitly meaning all (including future libraries); a non-null scope hash ensures uniqueness. A personal exception is server-scoped, with validity and an administrator/reason field. Administration, validation of persisted mutations and payment authorization remain future phases.
- AccessResolver is pure, takes an explicit time, combines allow windows, applies deny precedence, and returns all/selected/excluded scopes plus the next potentially relevant boundary. A caller supplies a higher priority block. All minus a library stays symbolic, never translated into an unverified driver request.
- Validity uses [start, end). Legacy null start indicates unknown historic start. Legacy null end does not imply a purchase. Imported price is unknown and renew is off.

## Operator pilot

Run from the application environment as a trusted operator, replacing 123 with a member ID.

```sh
php artisan clubarr:access-shadow 123
php artisan clubarr:access-shadow 123 --import
php artisan clubarr:access-shadow 123
```

Without --import the command does not create records. With --import the original snapshot is copied once, under a member lock; subsequent imports return the existing ID. Nothing is changed on the media server. The result is a JSON comparison at the current instant and exits nonzero for blockers. Unknown scope, pending/disabled/paused accounts, unresolved groups, drift, mismatched scopes and unmapped grants block readiness. No automatic snapshot overwrite or automatic cutover. A reviewed refresh procedure, stronger concurrency guarantees across legacy writers and final transition lock/recheck belong to phase 3. Readiness is an advisory point-in-time comparison, not approval to activate or a prediction of future equality. Current local account state is not independent proof of remote state.

## Verification and release

- Focused: php artisan test --filter=AccessResolverTest and php artisan test --filter=AccessShadowTest.
- Full: composer test and repository CI (Pint, Larastan, build and other required jobs).
- Migration tests exercise a populated legacy schema; a separate real previous-version backup/upgrade drill is still required before pilot.
- Only use the rollback migration on a disposable pilot or after verified backup/export. It drops the new tables; it does not revert legacy access.
- Before phase 3: review all legacy writers, future grants, privacy/retention, driver catalogue/support, audited operator refresh and rollback. Trial eligibility, validated membership writes, exception administration, authoritative applied state and payments are not implemented. Do not enable enforcement from shadow output.
