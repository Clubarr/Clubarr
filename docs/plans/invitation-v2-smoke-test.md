# Invitation V2 beta verification

This is an execution checklist, not evidence that manual tests have passed.
Use a disposable Clubarr instance, separate media-server test accounts and
test libraries. Never use live paying members for destructive scenarios.
Back up /config (including app.key and database) before upgrading an
existing test instance. Keep invite codes, passwords, API keys and Silo
claim links out of screenshots and logs.

## Automated gates

- [ ] Latest PR CI: PHP 8.3, PHP 8.4, Larastan, MariaDB 11, PostgreSQL 17,
  Docker build/update/restart.
- [ ] Main CI after merge. Record run URLs and tested commit.
- [ ] Test an upgrade from the deployed beta and a clean install in
  separate containers. Verify persisted settings and version stamp.
- [ ] Docker tag workflow on approved beta tag; verify runtime version and
  both supported architectures. No overwrite of old tags.

## Admin and recipient browser checks

- [ ] Desktop and 390px mobile widths, light/dark, English/Danish member
  text, keyboard navigation and readable validation messages.
- [ ] Create single/shared invitation with explicit restricted libraries;
  use a template, duplicate, bulk-create, verify limits and expiry.
- [ ] Change selected library or disable a server; template reuse fails
  without sending a link or silently widening scope.
- [ ] Copy/share/QR decode locally; withdraw and rotate; old code refuses
  redemption. Do not capture real invitation codes in screenshots.
- [ ] Recipient: no guides and multiple guides, existing member and new
  member, invalid inputs, Plex popup blocked/fallback, actual onboarding
  progress, expired or disabled access. Verify server readiness is not
  inferred from completed checklist ticks.
- [ ] Member cannot access admin, use another member's setup action or
  obtain credentials; test restricted admin permissions. API key without
  write permission refuses creation.

## Provider checks (disposable accounts)

| Provider | Required evidence |
| --- | --- |
| Jellyfin | Create user, selected libraries only, sign in, disable/delete test account. |
| Emby | Same checks independently of Jellyfin. |
| Plex | Own-account sign-in and manual email; pending share then acceptance; selected sections only. |
| Silo | Claim link and pending status, accept claim, exact selected libraries, expired link replacement through existing guarded flow. |

- [ ] For each, compare Clubarr status with actual provider state, check
  repeated refresh does not create another account, and confirm invalid
  credentials and offline server errors expose no secrets.
- [ ] Test mixed-provider invitation with second provider failing. Inspect
  first provider and local account count/use count. Force failed cleanup;
  confirm historical rollback warning in admin detail. Manually reconcile
  test users/claims only after confirming identity and state.
- [ ] Test a pre-existing linked account plus later failure: verify it was
  not deleted; inspect and restore intended permissions manually.
- [ ] Test provider response loss after mutation. No automatic replay.
  Identify any untracked remote account/share/claim. If outcome is
  ambiguous, stop and investigate before continuing.

## Concurrency and delivery

- [ ] Submit a one-use invitation in two independent sessions; exactly one
  successful reservation/redemption and no duplicate remote users.
- [ ] Concurrent approval/decline and approval/approval on same application;
  at most one approved invitation. Simulate failed decision write; no
  persisted extra link. Confirm retry-email uses existing link.
- [ ] Simulate slow provider, cache lock contention, worker restart and
  lease expiry. Document observed local/remote discrepancies.
- [ ] Mail, Discord, Seerr: simulate delivery/queue failure after commit.
  Member still signs in and receives correct access; admin sees safe
  failure category where captured. No repeat provisioning.
- [ ] Verify waitlist seat holds, expiry, blocked invalid template and
  separate queues; check API/member/automation paths with invalid and valid
  templates. Test a valid subset without widening selected servers.

## Release decision

- [ ] Record tested SHA, environment, date, CI URLs, manual result for each
  provider and any unresolved issues. Block release on unexpected access
  widening, duplicate accounts, secret leakage or unhandled cleanup risks.
- [ ] Confirm latest tag and publish a new prerelease from verified main
  only after owner approval. Verify resulting image and update/rollback in
  the isolated instance before deploying widely.

Known limitations: compensation and audit are best effort; no distributed
transaction, durable idempotency/outbox or guaranteed automatic rollback of
claims and pre-existing remote accounts. A failed operation may have been
accepted by a provider. The checklist does not certify production safety.
