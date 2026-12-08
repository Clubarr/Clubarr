# Invitation Engine V2

Owner requested review and then implementation of phase 1. Base main b00c391,
branch feature/invitation-control-center-v2. Keep the existing Laravel/Vue
stack, invite secret handling, permissions, seat reservation, access and
provisioning. Merge and release remain separate owner approvals.

## 1. Invitation Control Center

- [x] Responsive admin PageHeader, 2×2 mobile summary grid, status badges,
  compact cards, collapsible details, templates and redeemed views.
- [x] Distinguish approval, activation and stalled links. Activation counts
  links with current pending accounts on assigned enabled servers, excluding
  disabled/expired members; includes withdrawn links because existing members
  keep access. Counts overlap, independent of search and pagination.
- [x] Recorded visits and joins from existing progress relation counts,
  redemptions from uses, current active/pending server-account counts from
  existing rows. No false all-complete claim or inference about manually
  shared links; old progress data may be absent.
- [x] No changes to code reveal/rotation, bulk, builder, template creation,
  onboarding or permissions. No new remote calls, migrations or dependencies.
- [x] Four feature and three JS regression cases authored first.
- [x] PR #46 CI #412 passed 6/6; merged ebcc936.
- [ ] Practical browser/mobile test. Local full RED/GREEN unavailable.

## 2. Invitation Builder V2

Base ebcc936, branch feature/invitation-builder-v2. Owner requested next phase.

- [x] Four steps: access, rules, personalize, review. Backward step navigation,
  focus management, mobile layout and separate link/member access presets.
- [x] Quick create from up to four usable existing templates; preserve template
  redemption limits (single vs shared), server/library selections and rules.
- [x] Validate restricted library selection and numeric rules again at final
  submit. Do not silently interpret an empty restricted selection as all access.
  Server-side validation remains authoritative; unchanged POST contract.
- [x] Escaped recipient draft preview and full access review, including groups,
  stream limits, onboarding guide, requests and delivery. Preview is not an
  exact rendered member join page and creates no actual invitation.
- [x] Strip hidden template delivery, expiry and unavailable request values from
  submission. Preserve zero quota. Existing post-create copy/share/QR remains.
- [x] Five JS regression cases authored first (including SSR preview).
- [x] PR #47 CI #416 passed 6/6; merged 99160e2.
- [ ] Actual mobile/browser verification. Local full RED/GREEN unavailable.
- No changes to provisioning, redemption, API, database or dependencies.
  Template design customization, actual member UI and template management
  remain subsequent phases.

## 3. Invitation Templates V2

Base 99160e2, branch feature/invitation-templates-v2. Owner requested next phase.

- [x] Dedicated paginated template library cards, server/library scope, limits,
  group/onboarding, ready/attention totals. Include templates without servers.
- [x] Shared InvitationTemplateCatalog readiness based on stored configuration.
  Missing assigned libraries, disabled servers or no servers prevent admin
  direct reuse and bulk creation; existing builder also uses ready defaults.
  No live provider probe. Existing direct reuse and bulk single-use semantics
  unchanged when ready. Repair uses existing detail editor.
- [x] Create invitation, duplicate as editable draft (no source mutation),
  or bulk create from ready cards. No saved changes until explicit submission.
- [x] Three PHP feature cases and three JS cases (including card render) authored
  first. PR #48 CI #423 passed 6/6 after adding the Danish validation line;
  merged 1614dbf. Mobile/browser verification pending; local full RED/GREEN unavailable.
- No migration, dependency or new permissions. Member, public API, automation,
  waitlist and applications template paths are unchanged and must be reviewed in
  phase 5. Existing redeemed members and generated invitations are not modified.
  No template inheritance or retrospective updates.

## 4. Join & Onboarding V2

Base 1614dbf, branch feature/join-onboarding-v2. Owner requested next phase.

- [x] Responsive public invitation overview, server cards, real screen count
  (including configured guide pages), keyboard focus on step changes, account
  form hints and submission state. Existing Plex popup/redirect resumes at
  account screen if pending/signed in. No new redemption/provisioning calls.
- [x] Member onboarding summary distinguishes real active, pending and
  unavailable server accounts from self-reported checklist progress. Existing
  Silo claim and Plex acceptance remain; My access handles renewal/checks.
- [x] Re-evaluate current readiness rather than historical completion, do not
  present expired membership or disabled servers as ready. Suppress unavailable
  setup/watch links in onboarding and legacy account props.
- [x] Danish lines for new member text; four JS render and two PHP feature
  regression cases authored first. PR #49 CI #427 passed 6/6; merged 6f62b1e.
  Browser verification pending; local full RED/GREEN unavailable.
- No new storage or dependencies. Existing five post-join checklist steps and
  device guidance retained. No actual provider integration test yet; recovery,
  concurrency and template path audit remain phase 5.

## 5. Invitation Engine hardening

Base 6f62b1e, branch feature/invitation-engine-hardening. Owner requested next phase.

- [x] Stored server/library readiness enforced on API, automation, member
  invitations, waitlist, application approval and renewal. For selected
  waitlist/application subsets check only selected servers; empty/unknown
  subsets rejected. Legacy waitlist source links remain supported. Existing
  links are not retroactively revoked.
- [x] Member approval saved on initial insert; row-locked approve/decline
  ignores stale repeated decisions. Notify creator of mailed delivery only
  if reported successful. Existing expiry rules unchanged.
- [x] Reservation rejects stale invitation access rules and server/library
  scope before remote provisioning. Original code/seat/use checks retained.
- [x] Membership group rules, onboarding and clearing matching-code reminder
  saved in local transaction. Remote group enablement and other optional
  post-join tasks isolated from committed redemption; safe audit step/user
  IDs for failures and latest post-join issue on detail view.
- [x] Seven additional regression cases cover API, waitlist, subset,
  automation, stale access settings/library scope and post-commit failure.
  Extend the existing approval test and add stored libraries to restricted
  template fixtures.
- [x] PR #50 CI #435 passed 6/6 after fixing catalogue callback arity;
  merged 4257e49.
- [ ] Live provider and practical concurrency tests; full local RED/GREEN
  unavailable.
- Remaining limitations: no durable outbox/idempotency key for all remote
  writes, ambiguous provider timeouts/failed cleanup and existing-linked
  account rollback are not solved. Do not blindly retry provisioning or
  delivery; post-join audit is diagnostic, not a durable retry queue.
  Configuration can still change after reservation, and application decision
  races and lock lease expiry require further review. No new dependencies
  or schema changes.

## 6. Verification and beta readiness

Base 4257e49, branch feature/invitation-v2-verification. Owner requested next phase.

- [x] Review application decision, provisioning compensation, pending
  activation, invitation detail failure diagnostics, permissions and
  secret handling boundaries from source.
- [x] Lock pending application rows inside a transaction encompassing
  invitation creation and the application decision, for normal approvals,
  renewal approvals and declines. Existing outer cache lock and retry-email
  action retained; delivery stays outside the database transaction.
- [x] Add safe rollback warnings for known failed deletions, unreverted
  existing linked account changes, untracked claims and unknown remote
  identity. No credentials, claim URLs, remote response or blind deletion.
  Admin detail shows the ten latest historical warnings; no claim that
  historical warnings represent current remote state.
- [x] Report pending activation check failures even when subsequent server
  sync succeeds, deduplicate server names and skip disabled server sync.
- [x] Four regression cases authored first: stale approval/decline, local
  decision write failure, failed remote cleanup and failed activation check.
- [x] Document staged smoke test and release gates in
  [invitation-v2-smoke-test.md](invitation-v2-smoke-test.md).
- [x] PR #51 CI #446 passed 6/6 after exact Pint formatting corrections; merged fcb640f.
- [ ] Verify merged main CI and published beta.
- [ ] Browser/mobile and isolated live provider test; actual simultaneous
  submissions and forced provider failures. No credentials or live test
  environment available here. Local full RED/GREEN unavailable.
- [ ] Owner approval to publish beta from verified main. No tag yet.
- No new storage or dependencies. Known limits: no durable remote
  provisioning idempotency, no automatic claim revocation or restoration
  of linked users, and reservation lease/crash ambiguity remains. Rollback
  alerts are diagnostic and best effort; a timed-out first write may be
  unknown. Existing reservation release policy unchanged; administrators
  should withdraw affected links when appropriate until review is complete.
  Beta testing is not production certification.



Separate full activity/audit timeline and invitation settings UI are not
included in phase 1; card observations and existing detail page remain the
source of recipient-level progress. Scope is intentionally non-destructive.
