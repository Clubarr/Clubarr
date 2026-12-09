# Claude Code preparation — Clubarr 1.1 Commerce & Membership Update

Status: owner-agreed planning direction, documentation-only preparation. No implementation authorized by this brief. Candidate milestone 1.1 after stable 1.0. This brief consolidates the shared planning conversation; the detailed architecture and eight provisional phases are in [commerce-integration.md](commerce-integration.md).

## Start here

Read CLAUDE.md, docs/ROADMAP.md, docs/development.md, docs/security.md and docs/plans/commerce-integration.md. Inspect actual models, migrations, services, permission gates, routes/API, Vue components, theme system, plugin SDK and existing engines before proposing changes. Research official Stripe and PayPal docs and verify current SDK/API versions, event and payment semantics, capabilities, supported currencies and merchant constraints. Separate confirmed source/code findings from assumptions and design proposals.

Work on a separate `planning/commerce-engine-v1` branch. Check existing branch/PR work before creating or editing it; do not overwrite concurrent agent changes. Keep token consumption economical. Reuse existing services and architecture, and keep the 1.0 stabilization branch independent.

## Scope of technical preparation

| Area | Required design work |
| --- | --- |
| Commerce Engine V1 | Native catalogue, prices/currencies, one-time and recurring orders, membership upgrades, request packs, gift invitations, immutable price snapshots, transactions, purchase/refund history, availability and eligibility; evaluate discounts/promotions, tax/invoice requirements and purchase limits. |
| Payment Gateway Engine V1 | Stripe and PayPal only; shared adapter contracts, per-gateway sandbox/live config, encrypted credentials, checkout, subscriptions, verified webhooks, idempotency, lookup/reconciliation, refunds/disputes, failed-payment recovery, connection tests and health. Provider-hosted approval/authentication allowed; never store raw card data or trust browser redirects. |
| Member Management V3 | One account for member/customer, free/manual/paid entitlements, multiple concurrent grants, customer identifiers, renewals/upgrades, grace/suspend/reactivate, credit and invitation holdings, billing history, manual adjustments, audit, retention and deletion. Keep payment, entitlement, membership and remote-account states distinct. |
| Invitation Engine V3 | Extend current templates and provisioning for manual/member/paid/gift/trial/automation sources. Verified Clubarr email for own invitation delivery, account-bound activation, recipient-specific claim, one-time secure delivery, seat validation, eligibility, expiry, recovery, redemption, refunds and order-level deduplication. Receipt goes to purchaser; invite goes to intended recipient. |
| Public Website V3 | Configurable storefront/plan pricing/comparison, branding, FAQ/terms/privacy, invitation-only/free/paid modes, registration and product visibility switches, mobile/desktop accessibility, Danish and English. Existing invite-only installs work unchanged. |
| Member Portal V4 | My Access, renewal/upgrade/cancel, next payment, top-up directly in Requests, buy/manage invites, orders/receipts/refunds, provider-managed payment methods and notifications. Clubarr is the sole required member portal. |
| Onboarding Engine V3 | Unified invite/free/paid/gift flow. New paid member: choose product, register/sign in, verify Clubarr email, pay, verify payment, fulfill, provision, welcome. Existing member stays on same account; handle abandoned checkout, failed payment, expired claim, partial provisioning, retry and recovery. No duplicate identity, no matching on payment email alone. |
| Request Credit Engine V1 | Separate audited credit ledger, purchase/manual grants, expiry, free allowance first by default, atomic consumption, concurrency, request eligibility, refunds/reversals and history; integrate existing Sonarr/Radarr/Seerr paths. |
| Commerce Control Center | Compact administration for products/prices, orders, customers, subscriptions, credits, invitations, transactions/refunds, revenue, gateway settings, failed fulfillment, reconciliation and audit. Permission-scoped access, no secrets. |

## Cross-engine integration

Reuse Member Management, Invitation, Media Server, Request, Automation, Notification, Security, Integration, Analytics, Plugin/Marketplace, System/Maintenance and Backup/Recovery capabilities. Include all existing providers: Plex, Jellyfin, Emby and Silo. Review provider-specific provisioning and linking without inventing uniform capabilities.

Propose durable, idempotent Commerce domain events for completed/failed payments, subscriptions created/renewed/cancelled, access expiry, credits purchased/consumed, invitation purchase/redemption, refund and fulfillment failure. Reuse notification channels/templates for payment confirmation, receipts, invite delivery and renewal/failure reminders. Audit manual changes and avoid exposing secrets or unnecessary customer data.

## Data, API and safety

Propose models, relationships, indexes, constraints and lifecycle diagrams for products/prices, orders/items, payment attempts/transactions, provider config/customer mappings, subscriptions, entitlements, credit wallets/ledger, purchased invitations, refunds, webhook inbox and fulfillment. Assess SQLite, MariaDB and PostgreSQL. Use integer minor units with currency-specific handling, immutable order snapshots, transactions, stable idempotency keys, permission boundaries and owner-scoped queries.

Prefer session-authenticated, CSRF-protected internal member/admin routes and existing services. Propose public REST additions only for verified needs, with scopes/rate limits/OpenAPI. Existing unscoped API keys must not acquire billing powers. Never trust a client-supplied price, paid flag or browser redirect. Verify provider-side merchant/environment/order/amount/currency/payment state before fulfillment. Test webhook forgery/replay/out-of-order and duplicate deliveries, impersonation, price manipulation, unauthorized refunds, concurrent wallet consumption, subscription races, stolen invitation links, permission escalation, PII exposure, chargebacks and partial remote provisioning. Local ledger exactly-once is a goal; no guarantee of exactly-once remote mutations. Never revoke unrelated entitlements because one payment fails.

Review provider terms, legal distribution rights, consumer/privacy/tax/receipt obligations and payment compliance; identify policy questions for owner/legal review rather than treating compliance as established. No real credentials or transactions in tests. Preserve free mode, existing migrations/upgrade support, AMD64/ARM64 and Unraid deployment. Plan backups, recovery, sandbox verification for each gateway, browser/mobile/theme/translation checks and performance/concurrency tests.

## Required deliverables

1. Current codebase inventory and reusable-service/gap matrix with file references.
2. Integrated architecture and gateway contracts, including dependency/migration assessment.
3. Proposed database schema and relationships, state/lifecycle diagrams for identity, payments, membership, invitations and subscriptions.
4. Proposed API and webhook contracts, security threat model, authorization matrix and reconciliation/recovery plan.
5. Admin, public, onboarding and member UX plans, including disabled/free/invite-only modes.
6. Dependency-ordered implementation phases (start from the eight provisional phases; refine if evidence requires), acceptance criteria, test matrix and release gates.
7. Open decisions, risks, confirmed vs unverified findings, blockers and next steps; cross-agent handoff updates.

Keep implementation out of the 1.0 release. Update CLAUDE.md, docs/ROADMAP.md and relevant development plans, preserving other contributors' work. Planning/documentation only: do not modify runtime code, add dependencies, execute migrations, configure live credentials, merge or release. No claim that a gateway or provider flow works until verified. Return a concise summary with files changed, unresolved decisions and proposed next implementation steps. 
