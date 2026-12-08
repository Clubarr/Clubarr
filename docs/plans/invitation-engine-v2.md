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
  regression cases authored first. CI/browser verification pending; local full
  RED/GREEN unavailable.
- No new storage or dependencies. Existing five post-join checklist steps and
  device guidance retained. No actual provider integration test yet; recovery,
  concurrency and template path audit remain phase 5.

## Next slices

5. Invitation Engine: recovery, safe automation, idempotency, failure review.
6. Verification: browser and actual providers, security audit, release.

Separate full activity/audit timeline and invitation settings UI are not
included in phase 1; card observations and existing detail page remain the
source of recipient-level progress. Scope is intentionally non-destructive.
