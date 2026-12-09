# Commerce & Billing Integration — future project

Status: proposed, post-1.0. No implementation, provider compatibility or release date confirmed. Keep the 1.0 release candidate and stabilization scope independent.

## Goal

Paymenter is the primary billing provider, as requested by the owner. Start with a standalone Paymenter server extension and a versioned Clubarr API contract/mock. Paywarr compatibility is a later adapter/verification target, not a prerequisite. A club can offer paid access, additional requests or invitations where it has the necessary rights and complies with applicable provider terms. Free membership and existing manual workflows must continue working without a billing provider.

## Product types

| Product | Clubarr fulfillment |
| --- | --- |
| Access | Grant or extend a membership for a configured period, media server selection, libraries, group and policy. |
| Subscription | Renew an existing entitlement when a verified recurring payment succeeds; apply explicit expiry/grace rules. |
| Request credits | Add a defined number of extra movie/TV request credits to the member's existing quota through a separate auditable ledger; define expiry and spending/refund rules. |
| Invitation | Generate an expiring single-use invitation using an approved template after confirmed payment; deliver securely to the buyer or designated recipient, subject to eligibility and seat limits. |

## Ownership and architecture

Paymenter (and a future Paywarr adapter) owns product pricing, checkout, payment state, invoice, tax and refunds. Clubarr owns membership, account provisioning, request limits, invitation redemption, permissions and lifecycle. Use the existing engines for fulfillment; never provision accounts from an unverified payment redirect. No card data or payment credentials in Clubarr. Investigate Paymenter's actual extension lifecycle and payment confirmation semantics first. Prefer feature-gated native Clubarr Commerce API/entitlement services rather than requiring a separately installed Clubarr plugin; confirm design before implementing. Paywarr compatibility comes after the Paymenter MVP. One billing connection initially; extensible provider interface, no assumption that the two APIs are identical.

### Proposed flow

1. Admin connects the billing provider and maps an external product ID to a Clubarr entitlement template.
2. Member or prospective member starts checkout; an expiring signed correlation or verified customer link associates the order with the intended identity. Never link solely by a matching email address.
3. Billing confirms paid status; authenticated signed webhook or equivalent verified server-to-server notification is stored durably. Verify provider, amount, currency, product, order state and correlation against authoritative billing data where supported.
4. Clubarr applies the mapped entitlement exactly once at the local ledger level, queues existing provisioning steps, and records pending/fulfilled/failed/manual-review status. Use idempotency per provider/order/item/event and safe remote recovery; do not promise exactly-once remote mutations.
5. The member sees fulfillment status, access dates, credits or a secure invite link. Billing invoices remain available through the external system.
6. Refunds, chargebacks, cancellation, delayed events and renewals go through a defined reconciliation policy. Do not silently remove unrelated existing entitlements, delete users or revoke already redeemed invitations; consumed credits and partially fulfilled orders need explicit handling.

## Existing API and proposed extension-first contract

Verified against Clubarr main cfd2dbf, routes/api.php, docs/api.md and V1Controller: the existing REST API exposes status, health, paginated member read, invitation read/create from a template, webhook management and plugin routes. It does not expose general membership renewal/suspension or request-credit writes. The invitation creation response returns a link once and lacks an explicit order-level idempotency contract. Do not retry it blindly for paid orders.

Proposed additive endpoints under /api/v1/commerce (names are design candidates, not existing routes):

| Method and path (relative to /api/v1/commerce) | Purpose |
| --- | --- |
| GET /capabilities | Enabled commerce features and contract version |
| GET /products | Allowed Clubarr entitlement templates, not payment prices |
| POST /customers/link | Verified customer-to-member binding or signed claim flow |
| POST /orders | Accept verified paid order/item or renewal, with stable idempotency identity |
| GET /orders/{id} | Scoped fulfillment status, safe retry reconciliation |
| POST /orders/{id}/events | Authenticated cancellation/refund/chargeback lifecycle events; apply only associated entitlements |
| GET /entitlements/{id} | Scoped access expiry, credit balance or invitation fulfillment state |

Prefer commands through the entitlement ledger rather than arbitrary member writes. Separate commerce read/write scopes explicitly granted to a dedicated credential; pre-existing unscoped keys must not automatically gain billing authority. Provider and order identity, allowed templates, event authentication, replay prevention, and member ownership are server-side enforced. Price and payment authority remain in Paymenter. Verify provider order/payment state where supported; no grant based on browser return. Define safe link recovery and async fulfillment responses before extension integration. Update OpenAPI and contract tests with implementation.

## Development phases (proposed)

1. Paymenter extension first — inspect its supported version and lifecycle SDK, draft the Clubarr API contract, build extension skeleton and mocked API contract tests; no real paid provisioning until Clubarr API is available. Paywarr compatibility later.
2. Clubarr Commerce API foundation and product mapping — feature-gated endpoints, explicit least-privilege scopes, admin configuration, test connection, external checkout links and permissions.
3. Order and entitlement ledger — durable inbox, stable order/item identity, replay/out-of-order handling, audit, reconciliation and admin manual review.
4. Access and subscription fulfillment — existing membership/invite/account lifecycle, group/library templates, renewals, grace and partial remote failure handling.
5. Request credit packs — separate balances, atomic quota consumption, expiry, refund/reversal and concurrency tests.
6. Paid invitations — safe single-use templates, seat and eligibility checks, delivery, claim expiry and unclaimed-order recovery.
7. Commerce Control Center and member experience — product mapping, order/fulfillment status, retry/review, external billing portal, purchase history and credit balances. No embedded payment collection by default.
8. Security, staging and release — provider contract and sandbox tests, signatures/replay, refunds, concurrent renewals, backup/restore, mobile accessibility, permission isolation and disabled-mode regressions.

## Acceptance and open decisions

- Free installations work unchanged; optional features disabled by default.
- Failed, pending, duplicated or forged payments cannot grant duplicate or unauthorized access, credits or invites.
- Verify each provider independently, including Paywarr-specific deviations; do not advertise compatibility before testing.
- Define credit units, pricing/expiry policy, invitation eligibility, refund/chargeback behavior, data retention and supported billing versions with the owner before implementation.
- Support Plex, Jellyfin, Emby and Silo through existing Clubarr media capabilities, not billing-specific provider provisioning.
- Commercial distribution and payment processing require appropriate rights, provider terms and applicable tax/consumer/privacy rules.
- No changes to the current beta/RC release gates. No implementation approved by this planning document alone.
