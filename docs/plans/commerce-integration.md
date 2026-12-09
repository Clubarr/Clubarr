# Clubarr Commerce Engine V1 — future project

Status: proposed, post-1.0; candidate milestone 1.1, no committed release date. Owner decision: build the commerce experience natively in Clubarr with Stripe and PayPal as the two initial payment gateways. The previous external billing-system/extension-first design is superseded. Keep the 1.0 release candidate and stabilization scope independent.

## Goal and scope

Clubarr is the store and the only required member portal. Administrators define products, prices, currencies, availability, access templates and refund policies. Members can purchase or renew access, top up requests or buy an invitation from the relevant Clubarr page. No separate billing account or additional billing container is required by this design. Gateway-hosted payment, authentication or approval may open a provider page; return to Clubarr afterward. Free installations and existing manual workflows remain unchanged; commerce is disabled by default.

Commercial offers are only for content/access the operator is entitled to distribute and must comply with provider terms and applicable tax, consumer and privacy rules.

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

1. Member opens My Access, Requests or Invitations in Clubarr and selects an enabled product or pack. A public membership purchase path, if offered, uses a signed expiring claim flow with verified recipient identity; guest purchasing is a separate policy decision.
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
4. Access & Subscriptions — existing membership/invite/account lifecycle, group/library templates, verified recurring payments, expiry/grace, cancellation, upgrade and partial remote failure handling.
5. Request Credits — atomic ledger, free quota first, top-up packs, expiry, spending and refund/reversal; concurrency and replay coverage.
6. Invitation Store — approved single-use templates, seat and eligibility checks, secure claim/delivery, expiry and unclaimed-order recovery.
7. Commerce Control Center & Member Store — products, prices, order history, subscriptions, gateway/test settings, fulfillment retry/review, receipt/reference, permitted refunds, request top-up and invitation purchase within existing member pages.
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
