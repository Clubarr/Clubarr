# Roadmap

Clubarr Next on its way from beta to a production release. Each phase ends
with a release; open items from the [foundation audit](audit/foundation-audit.md)
are placed in the phase that takes them on. The stack stays as it is: Laravel,
Inertia and Vue 3 in one Docker container, SQLite by default, Unraid
supported.

## 1. Foundation & Stability — done on `feature/foundation-stability`

A sound base to build on: a supported runtime, an image tested before it is
published, a database that copes with several users at once, and updates that
can always be undone.

- Alpine 3.24 and PHP 8.4; dependencies installed against the real PHP
  (no `--ignore-platform-reqs`); tests, docs and sources left out of the
  image; graceful stop in 30 s.
- CI on every pull request: PHP 8.3 and 8.4, PostgreSQL 17 and MariaDB 11,
  the Docker image built for amd64 and arm64 and checked by updating the last
  release, stopping and restarting it. Releases are only pushed after the
  same checks.
- SQLite in WAL mode with a busy timeout and immediate transactions; an index
  on every foreign key; safe restores; a backup before every update that
  migrates.
- Media server reads tried again after passing failures; `/up` checks the
  database; logs never carry tokens or passwords.
- Repository references and the update check fixed.

## 2. Security & Reliability — done on `feature/security-reliability`

See [security-reliability-audit.md](audit/security-reliability-audit.md):
API keys follow their admin, SSO links admins only after their own sign-in,
nonce CSP, rollbacks on every database, resumable mass sends on their own
queue, bounded poster cache, secure cookies per https request, no half-made
Jellyfin/Emby users, Larastan level 6, WAL measured on Unraid, and a system
health snapshot (`SystemHealth`) for Phase 3.

Left for later: Larastan iterable types and levels 7–8; image scanning and
signed images; a circuit breaker for servers that are down.

## 3. Admin Control Center — done on `claude/admin-control-center-phase-3-f3hnj3`

See [admin-control-center.md](audit/admin-control-center.md). The Phase 3
work covers:

- A new admin design system: light and dark mode, a collapsible sidebar and
  Ctrl/Cmd+K search.
- A dashboard with a prioritized attention list and real statistics.
- System health built on `SystemHealth` schema 1, adding disk space and
  versions.
- A job and queue manager with history, timings and safe retries.
- A backup center with a schedule, a second folder, verify and a restore
  preview.
- Audit log filters and CSV export.
- Granular staff roles, enforced for every admin route on the server and
  backward compatible with existing admins and moderators.

Left for later: rewriting the older settings, mail and website pages on the
new components; backups to cloud storage; a theme stored on the account.

## 4. Member Experience — done, released as v0.32.0-beta

See [member-experience.md](audit/member-experience.md).

The member side as the place members come back to.

- Onboarding that adapts to each server and device, with progress the member
  can return to.
- Account and access at a glance: what each server gives them, until when,
  and what to do when something fails.
- Notifications the member chooses (mail, push, Discord) per kind.
- Accessibility (WCAG 2.2 AA) and performance budgets for the Vue pages.
- Complete Danish translation, and a way to add more languages.

## 5. Intelligent Automation — done, released as v0.33.0-beta

See [intelligent-automation.md](audit/intelligent-automation.md): an
event-based workflow engine (triggers, conditions, actions, schedules,
delays, retries with backoff, idempotency, dry-run, approvals, history)
on Laravel's queue and scheduler, a visual workflow builder, and an
automation dashboard. Plex, Jellyfin, Emby and Silo through their real
driver capabilities.

## 6. Analytics, Monitoring & Insights — done, released as v0.34.0-beta

See [analytics-monitoring.md](audit/analytics-monitoring.md): one collector
for live sessions (Jellyfin, Emby, Plex; Silo through its play history),
stored plays and daily sums, a live activity center, media, member,
request and automation analytics, server health, an alert center that
routes through the existing channels and workflows, and scheduled reports.
No extra containers.

## 7. Plugin & Extension Ecosystem — done, released as v0.35.0-beta

See [plugin-ecosystem.md](audit/plugin-ecosystem.md): a plugin engine with
SDK 1 (extensions, themes, language packs) kept in `/config/plugins`, a
Plugin Manager with signatures, trust confirmation, rollback and recovery
mode, a marketplace over admin-added registries, language management,
theme plugins and dashboard widgets, official plugins (Prometheus, example,
Nordic theme, Norwegian), outgoing signed webhooks, API key scopes and
OpenAPI. Extension plugins are trusted code, not sandboxed.

## 8. Advanced Access & Security — done on `feature/advanced-access-security`

See [advanced-access-security.md](audit/advanced-access-security.md):
access policies with honest per-server enforcement, an enforcement engine
that starts in monitor mode and guards against wrong sanctions,
rule-based account sharing detection with explained risk scores, device
and session management, the Security Center, optional local geolocation
and privacy retention. Security events feed workflows, webhooks and
alerts; plugins can extend all of it.

## Current priority — theme track

The owner chose to preserve the admin design and improve the member/public experience first. Follow the [shared development handoff](plans/theme-track-progress.md) for verified pull requests, tests, installation instructions and outstanding visual checks.

- Theme track Phase 9 — Theme Engine V2: merged (#26).
- Theme track Phase 10 — Cinema: merged (#27), released in v0.37.0-beta.
- Theme track Phase 10.1 — Motion & Atmosphere: merged (#29), released in v0.37.1-beta; Cinema 1.1.0, mobile-visible motion and adjustable intensity.
- Theme track Phase 11 — Marketplace preview and direct scoped theme application: merged (#31); [progress](plans/phase-11-progress.md). Marketplace installation fix (#28) already merged.

### Stability follow-up

- FIX-018 / FIX-019 — plugin installation safety: merged (#32).
- FIX-020 — request catalogue identity: merged (#33), MariaDB compatibility verified.
- IMP-021 — artwork cache optimization: merged (#34), 6/6 CI; [progress](plans/poster-cache-progress.md).
- IMP-022 — integration status retention and cleanup: merged (#35), released in v0.38.0-beta; port-aware identity and parallel load test verified; [progress](plans/integration-health-progress.md).
- IMP-023 — account-level theme preference: merged (#36), 12/12 CI jobs; [progress](plans/account-theme-progress.md).
- IMP-024 — consistency of older settings, mail and website pages: merged (#37), final PR CI #373 6/6; [progress](plans/admin-ui-consistency-progress.md).
- IMP-025 — Admin Navigation V2: merged (#37); [progress](plans/admin-navigation-progress.md).

The following original roadmap milestones now resume with Integration Engine; their numbers predate the inserted theme track. Do not confuse them with the theme phases.

## 9. Integration Engine — in progress

[Plan](plans/integration-engine.md) · [Progress](plans/integration-engine-progress.md). Foundation merged (#38), PR CI #379 6/6. Resilience merged (#39), PR CI #383 6/6. Contracts merged (#40), PR CI #387 6/6. Control Center merged (#41), PR CI #391 6/6. Inbound webhooks merged (#42), PR CI #395 6/6. SDK merged (#43), PR CI #401 6/6. All six initial slices merged; version fix merged (#44, CI #403 6/6). Control Center V2 mobile and inbound settings merged (#45, CI #408 6/6); live verification pending.

One consistent way to talk to the outside world.

- A shared integration layer for Jellyfin, Emby, Plex, Silo, Seerr, Sonarr,
  Radarr, Tracearr, Tautulli and Discord: retries, timeouts, health and rate
  limits defined once, and contract tests per integration.
- Webhooks in from media servers and Seerr instead of polling where they
  support it.
- Media server drivers as plugins (needs `ServerType` to stop being a
  closed enum), and real isolation for plugin code if it is ever wanted.

## Invitation Engine V2 — in progress

[Plan and progress](plans/invitation-engine-v2.md). Six owner-approved direction slices, Control Center merged (#46, CI #412 6/6); Invitation Builder V2 merged (#47, CI #416 6/6); Invitation Templates V2 merged (#48, CI #423 6/6); Join & Onboarding V2 merged (#49, CI #427 6/6); Invitation Engine hardening merged (#50, CI #435 6/6); verification implementation merged (#51, CI #446 6/6); practical provider verification remains. Preserve invitation redemption, server provisioning and existing permissions.

## Media Server Engine V2 — in progress

[Plan and progress](plans/media-server-engine-v2.md). Eight owner-approved slices. Control Center V2 merged (#52, CI #452 6/6); individual dashboard merged (#53, CI #462 6/6); connection wizard merged (#54, CI #468 6/6); user management merged (#55, CI #474 6/6); library manager merged (#56, CI #478 6/6); live activity merged (#57, CI #482 6/6); server engine hardening merged (#58, CI #488 6/6); verification implementation merged (#59, CI #496 6/6; main CI #497 green). Reuse existing health/activity/seat data and preserve Plex, Jellyfin, Emby and Silo contracts.

## Request Engine V2 — released in v0.43.0-beta

[Plan and progress](plans/request-engine-v2.md). Eight owner-approved slices. Request Control Center merged (#60, PR CI #500 6/6); main CI #501 subsequently cancelled. Provider/browser/scale checks remain outstanding. Individual Request Manager merged (#61, PR CI #521 6/6). Discover V2 merged (#62, PR CI #533 6/6); Request Builder V2 merged (#63, PR CI #549 6/6); Download & Import V2 merged (#64, PR CI #569 6/6); CI #562 test setup corrected (8194290); Request Policies V2 merged (#65, PR CI #585 6/6); Engine Hardening merged (#66, PR CI #608 6/6); CI #601 Pint issue corrected (c233406); final verification merged (#67, PR CI #631 6/6); CI #624 Pint issue corrected (e548ffe); all eight slices merged; main CI #636 passed 6/6; v0.43.0-beta published from 663908b, Docker release workflow 48066111079 successful; [release checklist](plans/request-v2-smoke-test.md). Reuse existing request and provider contracts.

## Member Management V2 — in progress

[Plan and progress](plans/member-management-v2.md). Eight owner-approved phases. Member Control Center merged (#69, CI #649 6/6); Member Dashboard V2 merged (#70, CI #668 6/6; CI #660 Pint and guarded fixture corrected); Access Manager V2 merged (#71, CI #679 6/6); Groups & Policies V2 merged (#72, CI #691 6/6); Membership Lifecycle V2 merged (#73, CI #702 6/6); Import & Migration V2 merged (#74, CI #713 6/6); Engine Hardening V2 merged (#75, CI #725 6/6); Verification & Beta merged (#76, CI #735 6/6). Reuse existing member access, account, group and lifecycle services, preserve all four media provider contracts. All eight phases merged; v0.44.0-beta published 2026-12-08. Mobile member-directory layout regression reported; card fix PR #77 merged with #78; CI #738 and #747 6/6; device retest pending, included for beta 45. [Verification checklist](plans/member-v2-smoke-test.md); live/provider, browser, multi-worker and upgrade checks pending.

## Admin Dashboard V2 — released in v0.45.0-beta

[Plan and progress](plans/admin-dashboard-v2.md). Eight phases; phase 1 visual redesign merged (#78, CI #747 6/6); phase 2 Widget Engine merged (#79, CI #759 6/6); phase 3 Live Activity merged (#80, CI #775 6/6); phase 4 Interactive Analytics merged (#81, CI #786 6/6); phase 5 Attention & Action Center merged (#82, CI #799 6/6); phase 6 Dashboard Customization merged (#83, CI #819 6/6); phase 7 Performance & Hardening merged (#84, CI #838 6/6); phase 8 verification merged (#85, CI #848 6/6), with [smoke checklist](plans/admin-dashboard-v2-smoke-test.md). Includes mobile directory fix #77 for v0.45.0-beta. Reuse existing dashboard data and permissions, provider capabilities and plugins. All eight phases merged; v0.45.0-beta published 2026-12-08 at 16:46:26 UTC from 1fe16e3; main CI #850 6/6 and release workflow #52 successful; later #851 cancelled. Practical verification remains pending.

## Automation Engine V2 — in progress

[Plan and progress](plans/automation-engine-v2.md). Eight phases; phase 1 Automation Control Center merged (#86, CI #865 6/6); phase 2 Visual Workflow Builder V2 merged (#87, CI #877 6/6); phase 3 Triggers & Events V2 merged (#88, CI #889 6/6); phase 4 Actions & Conditions V2 merged (#89, CI #905 6/6); phase 5 Automation Templates merged (#90, CI #916 6/6); phase 6 Execution & Monitoring V2 merged (#91, CI #930 6/6); phase 7 Engine Hardening merged (#92, CI #943 6/6); phase 8 Verification & Beta merged (#93, CI #952 6/6), with [staging/release checklist](plans/automation-v2-smoke-test.md). Target v0.46.0-beta. Reuse existing workflow engine, versioned graphs, permissions and Plex/Jellyfin/Emby/Silo capabilities. All eight phases merged; main CI #955 (48154660375) passed, later #956 cancelled. Owner subsequently requested Notification Center V2 before beta 46; final combined main CI and release approval/build verification required. Practical checks remain pending.

## Notification Center V2 — implemented, CI fix pending verification

[Plan and progress](plans/notification-center-v2.md). All eight phases have initial integrated implementation on feature/notification-center-v2: Control Center, Channels, Templates, Rules, Member Notifications, Delivery & History, Hardening and Verification. Reuse existing notification infrastructure; durable admin-channel delivery states and private member inbox, per-event routing, sample template previews, optional repeat cooldown. One additive reversible migration. Target beta 46 together with Automation Engine V2. PR #94 initial CI #1004 failed four translation checks; both missing Danish keys fixed in `0e23830`. CI #1006 was in progress when checked; verify the exact final PR head. Practical checks pending, owner-approved merge and separate release approval required. Delivery coverage and exactly-once limitations are documented.

## Analytics & Insights V2 — initial implementation, CI pending

[Plan and progress](plans/analytics-insights-v2.md). Target beta 47. Eight initial slices: Control Center, Live Activity, Member Analytics, Media Analytics, Server Analytics, Reports & Export, data hardening and verification. Reuse existing permission-gated analytics, media capabilities and schedules. Practical verification, profiling, exact CI and release approval pending.

## Security Center V2 — initial implementation, CI pending

[Plan and progress](plans/security-center-v2.md). Eight initial slices: Control Center, case handling, risk, devices, sessions, policies/privacy settings, hardening and verification. Existing security policies, capabilities and approval semantics unchanged. Practical security/provider/browser tests and exact CI pending. Analytics PR #95 merged with CI #1021 6/6; final main/release verification pending.

## Plugin & Marketplace V2 — initial implementation, CI pending

[Plan and progress](plans/plugin-marketplace-v2.md). Initial Control Center, catalogue, installer, settings, theme, SDK documentation, trust/recovery safeguards and verification slices. SDK 1 retained; no new hooks or manual rollback UI. Security PR #96 merged with CI #1025 6/6; main and release verification pending.

## System & Maintenance V2 — initial implementation, CI pending

[Plan and progress](plans/system-maintenance-v2.md). Target beta 47. Initial system overview, queue monitoring, backup preview safeguards, cached update status, limited diagnostic export, existing storage figures and recovery safeguards. Practical restore, browser, provider and scale testing pending. Beta 46 was published with PRs #86–97; main CI #1030 and Docker image #53 succeeded.

## Member Portal V3 — initial implementation, CI pending

[Plan and progress](plans/member-portal-v3.md). Target combined beta 47 with System & Maintenance V2. Responsive dashboard, media access filters, request shortcuts, membership visibility, stats search, security confirmations, admin display controls and verification. Browser/staging checks outstanding.

## Performance & Optimization — first implementation, CI pending

[Plan and verification](plans/performance-optimization.md). Consolidated analytics SQL, grouped queue/job statistics, reduced duplicate browser polling. No schema or retention changes; measured benchmarks and profiling outstanding.

## Production Readiness — initial implementation, CI pending

[Release and recovery checklist](plans/production-readiness.md). Missing-key startup guard, upgrade/restart key preservation and recovery smoke, ARM64 runtime checks and published manifest verification, safe rollback. Native ARM64, Unraid, restore, live provider, browser and load verification remain RC1 gates.

## Beta 48 — live feedback and navigation

[Feedback fixes](plans/beta48-feedback.md): distinct filters, mobile grid, stalled invitation logic, unmanaged users review/import/link/ignore, compact admin navigation. Exact CI and practical verification pending.

## Community V2 — beta 48

[Plan and verification](plans/community-v2.md): shared member navigation and route tabs, real events/challenges and RSVP, bounded news, optional tab visibility. Existing permissions and deep links preserved.

## Silo Integration V3 — native live observations

[Implementation and verification](plans/silo-live-sessions.md): read-only native sessions, runtime capabilities, existing dashboard/Insights, history overlap protection and legacy fallback. CI and live provider checks pending; control and WebSocket follow separately.

## Integration Engine V3 — beta 50 candidate

[Plan and verification](plans/integration-engine-v3.md): PR #105 phase 2 (CI #1077 6/6) and #106 phases 3–8 initial implementation (CI #1099 6/6) merged. Native Silo WebSocket and Tracearr SSE refresh hints, verified native playback automation, bounded read-only overlap review, explicit source policy and mapping. Follow-up hardening adds fresh ownership checks for remote enforcement, native-only play evidence in sharing risk, bounded Silo history pagination and a four-provider Tracearr snapshot regression. Follow-up CI and practical provider/browser/load verification pending. Exact cross-source equivalence is not proven by upstream IDs; automatic destructive deduplication remains excluded.

## Integration Control Center V3 — beta 50 follow-up

[Plan and verification](plans/integration-control-center-v3.md): configured connections by default, unused provider catalogue, direct scoped test/remove, shared Arr cards, periodic service probes, strict Arr identity and status refresh. Integration Engine hardening PR #107 merged at c27fe69 after CI #1104 6/6. New follow-up CI and practical verification pending.

## 10. Production Release

1.0: supported for real clubs.

- Upgrade path tested from every beta still in use, and from Clubarr (the
  original) to Clubarr Next.
- Documentation for install, update, backup and restore, reverse proxies and
  the optional databases; a security policy with response times.
- Semantic versioning and release notes from the changelog; stable and beta
  image tags.
- A final external security review of sign-in, invitations, the API and
  backups.

## 11. Future project — Clubarr 1.1 Commerce & Membership Update (post-1.0)

[Proposed plan](plans/commerce-integration.md). Native optional Clubarr store, products/prices, orders, membership subscriptions, request credit packs and paid single-use invitations. Stripe and PayPal are the only planned initial payment gateways; no external billing-system dependency. Provider-neutral gateway contracts, hosted/embedded provider checkout, verified payment events, idempotent fulfillment, refunds and reconciliation, admin controls and member purchase history. Planned only; no implementation or verified provider compatibility. Not a blocker for 1.0; 1.1 is a proposed milestone, not a committed release date.

Integrated workstreams: Commerce Engine V1, Payment Gateway Engine V1 (Stripe/PayPal), Member Management V3, Invitation Engine V3, Public Website V3, Member Portal V4, Onboarding Engine V3, Request Credit Engine V1 and Commerce Control Center. Reuse existing Automation, Notification, Security, Integration, Analytics and maintenance services. Unified verified account identity, separate purchaser/recipient for gift invitations, no duplicate registrations or entitlement grants, and preserve unrelated access on payment failure. Configurable public storefront and free/paid/invite-only modes. [Claude Code preparation brief](plans/commerce-preparation-handoff.md): documentation-only architecture and codebase review on planning/commerce-engine-v1, with no runtime changes or release until owner-approved after 1.0. All workstream names and phase order remain proposed.
