# Clubarr 1.1 — Commerce & Membership Update

Status: proposed, post-1.0; candidate milestone 1.1, no committed release date. Owner decision: build the commerce experience natively in Clubarr with Stripe and PayPal as the two initial payment gateways. The previous external billing-system/extension-first design is superseded. Keep the 1.0 release candidate and stabilization scope independent.

## Goal and scope

Clubarr is the store and the only required member portal. Administrators define products, prices, currencies, availability, access templates and refund policies. Members can purchase or renew access, top up requests or buy an invitation from the relevant Clubarr page. No separate billing account or additional billing container is required by this design. Gateway-hosted payment, authentication or approval may open a provider page; return to Clubarr afterward. Free installations and existing manual workflows remain unchanged; commerce is disabled by default.

Commercial offers are only for content/access the operator is entitled to distribute and must comply with provider terms and applicable tax, consumer and privacy rules.

## Integrated workstreams

The owner has expanded the post-1.0 direction into a coordinated Commerce & Membership Update. These names are proposed planning tracks, not separate products or implemented features. Reuse existing engines and UI; do not build a parallel identity or provisioning system. See [Claude Code preparation handoff](commerce-preparation-handoff.md) for the complete research brief and deliverables.

| Track | Scope |
| --- | --- |
| Commerce Engine V1 | Native products, server-priced orders, subscriptions, refunds, purchase history, eligibility, discounts and promotional offers (scope and tax treatment to be assessed). |
| Payment Gateway Engine V1 | Stripe and PayPal only, independently configurable, verified events, sandbox/live isolation and reconciliation. |
| Member Management V3 | Unified member/customer profile, free/paid/manual entitlements, concurrent memberships, subscription and billing state, credits, purchased invites and audited admin adjustments. |
| Invitation Engine V3 | Manual/member/paid/gift/trial/automation invitations, verified recipient binding, automatic activation, templates, seat validation and secure delivery/recovery. |
| Public Website V3 | Configurable storefront, pricing and comparison, free/paid/invite-only entry modes, FAQ, terms, privacy, translations and theme compatibility. |
| Member Portal V4 | Access, renewal/upgrade/cancellation, credit top-ups in Requests, invite purchases, orders, receipt/refund status and provider-managed payment methods. |
| Onboarding Engine V3 | One identity and activation journey for new members, existing members and gift recipients; verification, abandoned checkout and safe provisioning recovery. |
| Request Credit Engine V1 | Auditable separate wallet, expiry, atomic consumption, free quota first by default, refunds/reversals and direct Arr/Seerr integration. |
| Commerce Control Center | Compact admin navigation, products, memberships, orders, gateway settings, transactions, refunds, revenue and reconciliation. |

## Identity and invitation delivery decisions

- New paid onboarding: select product, register or sign in to a Clubarr account, verify its email, pay, verify payment server-side, fulfill via the existing invitation/membership engine, provision eligible media access, enter the Member Portal.
- Bind orders to internal immutable member/order identifiers. A different payment-provider email is not grounds to relink or merge accounts. A verified Clubarr email is the delivery address for the account holder's own invitation; verification alone is not payment confirmation.
- For existing members, renew/upgrade/top up against the same account. Do not require another registration or create another invitation unless a product/provisioning step needs one.
- Distinguish a gift purchaser from the intended recipient. Deliver receipts to the purchaser and recipient-bound, expiring, single-use invitations to the verified or securely claimed recipient. Decide whether an unassigned purchased invite can be held in inventory, assigned later or transferred; prevent double assignment/redemption.
- Keep payment, order, entitlement, membership, invitation and media account states separate. A failed payment/refund may affect only the associated commercial grant; preserve all unrelated free/manual/paid entitlements. Avoid remote deletion, and make partial fulfillment and dispute handling explicit.
- Preserve existing invitation-only and free workflows with commerce disabled. Public paid/free registration is explicitly configurable, not automatically enabled. Media provider-specific linking/activation steps remain supported for Plex, Jellyfin, Emby and Silo.

## Product types

| Product | Clubarr fulfillment |
| --- | --- |
| Access | Grant or extend a membership for a configured period, media server selection, libraries, group and policy. |
| Subscription | Renew on a verified recurring payment; explicit cancellation, expiry, grace and payment-failure policies. |
| Request credits | Add a defined number of extra movie/TV credits to a separate auditable ledger. Configurable expiry and spending rules; preserve normal quota and consume free quota first by default. |
| Invitation | Generate an expiring single-use invitation using an approved template after confirmed payment; deliver securely, subject to eligibility and seat limits. |

## Ownership and gateway boundary

Clubarr owns the product catalogue, immutable order line/price snapshots, member identity, checkout initiation, purchase history, entitlement ledger, fulfillment and operator policies. Stripe and PayPal handle payment authorization/capture, sensitive payment details and provider-side subscription/payment operations. Map their external customer, payment and subscription identifiers to Clubarr records; do not link solely by email. No raw card data or provider login credentials in Clubarr. Merchant API secrets are encrypted server-side, scoped where supported, redacted and separately configurable for test/live. Provider-issued receipts/invoices and required tax information must be reconciled; do not claim a compliant tax/invoicing solution until validated.

Implement a small common gateway contract for checkout creation, payment/status lookup, verified webhook parsing, subscription lifecycle and refunds, with capability discovery and separate provider adapters. Native adapters initially; assess the existing plugin SDK before exposing a payment gateway extension point. Never let a plugin bypass the central verified-payment and fulfillment boundary. Stripe and PayPal can be independently enabled and have independent sandbox/live settings. Do not promise identical payment methods or subscription behavior. Verify current official SDK versions, webhook semantics, merchant-country and currency availability, and provider sandbox behavior during implementation.

## Proposed purchase flow

1. Member opens My Access, Requests or Invitations in Clubarr and selects an enabled product or pack. For public membership purchases, default to registration/sign-in and email verification before checkout; bind the paid order to that existing account. Guest purchasing is an unresolved policy choice, and if allowed requires a secure signed expiring claim flow.
2. Clubarr calculates price/currency server-side and stores an immutable order snapshot and pending status. Member selects an enabled gateway.
3. Clubarr creates the provider checkout/order through a server-side adapter; the buyer completes provider-hosted or supported embedded payment/approval. Browser return only displays pending status; it never grants an entitlement.
4. Clubarr verifies authenticated provider webhook events, records them durably, and reconciles against authoritative provider payment/order data. Match merchant account, environment, order ID, amount/currency and final successful payment state; handle delayed, duplicate and out-of-order events. Use stable idempotency per provider/account/order/item/event.
5. Apply the entitlement exactly once at the local ledger level, queue existing provisioning steps, record pending/fulfilled/failed/manual-review and reconcile remote partial failures. No exactly-once remote mutation guarantee. Provide member status, receipt/reference and secure invite delivery without exposing secrets.
6. Refunds, chargebacks, cancellation and renewals follow a defined policy. Never blindly delete remote users, revoke unrelated access, or reuse redeemed invitations. Consumed credits, partial refunds and disputes require explicit handling. Existing entitlements remain isolated.

## API and implementation boundaries

The existing Clubarr REST API (routes/api.php, docs/api.md, V1Controller at cfd2dbf) has status/health/member reads, invitation reads and template-based creation, webhooks and plugin routes. It does not expose a general billing/order or credit-write contract; existing invitation creation lacks explicit order-level idempotency. Do not call it blindly on payment retries.

Prefer native application services and session-authenticated, CSRF-protected member/admin routes for the shop and checkout. Proposed route names, not implemented endpoints:

| Surface | Purpose |
| --- | --- |
| GET /store | Member-visible eligible products |
| POST /store/checkout | Create server-priced order and initiate chosen gateway |
| GET /store/orders/{order} | Owner-scoped status and purchase history |
| POST /api/commerce/webhooks/stripe | Stripe-specific signature verification and durable event ingestion |
| POST /api/commerce/webhooks/paypal | PayPal-specific verification and durable event ingestion |
| Admin Commerce Center | Products, order/fulfillment review, subscriptions, credits, refunds and gateway configuration |

Only add scoped external /api/v1/commerce endpoints if an actual later use case requires them. Existing unscoped API keys must never acquire payment or entitlement authority. Scope ownership on every order, customer and entitlement query. Use explicit permission checks, least privilege and audit for refunds/manual changes. Separate provider events from public/member checkout routes; verify signatures using official provider mechanisms and correct raw payload/headers. Do not accept prices, paid flags or entitlements from the client. Never use live credentials in CI.

## Development phases (proposed)

1. Commerce Core — product catalogue, money/currency representation using integer minor units with currency-specific handling, immutable orders/items, payment and entitlement ledger, feature flags, permissions, gateway contract and test doubles.
2. Stripe Gateway — secure configuration, sandbox, provider checkout, verified payment events, payment lookup and refunds; test signed, replayed, rejected and delayed events.
3. PayPal Gateway — sandbox checkout, approval/capture and verification, event reconciliation and refunds; same central order/fulfillment invariants, independent adapter contract tests.
4. Member Management V3 & Access/Subscriptions — unified customer profiles, identity bindings, separate entitlement states, existing membership/invite/account lifecycle, group/library templates, verified recurring payments, expiry/grace, cancellation, upgrade, audited admin adjustments and partial remote failure handling.
5. Request Credits — atomic ledger, free quota first, top-up packs, expiry, spending and refund/reversal; concurrency and replay coverage.
6. Invitation Engine V3 & Onboarding V3 — approved single-use templates, account/recipient binding, verified email and paid activation, gift purchaser/recipient split, seat and eligibility checks, secure claim/delivery, expiry, unclaimed-order recovery and existing-member upgrade paths.
7. Public Website V3, Member Portal V4 & Commerce Control Center — configurable storefront/registration modes, theme-compatible pricing cards, products, order history, subscriptions, gateway/test settings, fulfillment retry/review, receipt/reference, permitted refunds, request top-up and invitation purchase within existing member pages; integrate Automation and Notification Center using durable domain events and permission-aware templates.
8. Security, staging & release — independently test both gateways, refunds/chargebacks, recurring payment failures, reconciliation, concurrency, backup/restore, mobile accessibility, permission isolation and disabled-mode regressions. Confirm licensing/provider terms, tax and consumer obligations, privacy and operational support before enabling production purchases.

## Acceptance and open decisions

- Free installations work unchanged; commerce and live payment gateways disabled by default until configured.
- Failed, pending, duplicated or forged payments cannot grant duplicate or unauthorized access, credits or invites.
- No raw card data stored; hosted checkout by default, embedded provider components only after validating security and compliance requirements.
- Both gateways can be enabled independently; a paid order remains pinned to its original gateway, currency, product snapshot and merchant account.
- Validate API versions, sandbox flows, payment statuses and subscription behavior for Stripe and PayPal before claiming compatibility. No other gateway or external billing-system integration is in scope.
- Define pricing, taxes, supported currencies, credit units/expiry, guest purchases, invite eligibility, refund/chargeback policies and retention with owner before implementation.
- Support Plex, Jellyfin, Emby and Silo through existing Clubarr media capabilities, not gateway-specific provisioning.
- No changes to current beta/RC release gates. This is a plan, not implemented code or approval to deploy real payments.

## Preparation gate

Claude Code may prepare architecture on `planning/commerce-engine-v1` before 1.0, documentation only. Review actual existing implementation and official provider docs before proposing database or API contracts. Record findings, dependencies, open decisions, phased acceptance criteria and threat model in the shared handoff. Do not modify runtime code, add dependencies, execute migrations, configure live payment credentials, merge or publish. Implementation requires a separate owner decision after 1.0 stabilization. The eight phases above are a starting sequence; Claude may propose a better dependency order without silently expanding scope.
