# Clubarr 1.1 Commerce & Membership: technical architecture (V1 preparation)

| | |
|---|---|
| Status | Technical preparation for review. Documentation only: no runtime code, migrations, dependencies or credentials. |
| Branch | `planning/commerce-engine-v1`, from `main` at `c7d462b` (v0.52.0-beta line). |
| Builds on | [commerce-integration.md](commerce-integration.md). The owner direction, extended in open PR #111 with [commerce-preparation-handoff.md](commerce-preparation-handoff.md). Release strategy is open PR #112 (`release-development-infrastructure.md`). |
| Gate | Runtime work starts only after (1) the owner reviews and approves this architecture and the open decisions in §12, (2) stable 1.0 is out, and (3) release infrastructure phases 1–3 (develop branch, CI on develop/release, channel-safe `:dev` images) exist. |
| Release path | Implementation PRs go to `develop` and build `:dev`. `release/1.1` produces `:1.1.0-beta.N`/`-rc.N`. Stable comes only after the §11 gates and the owner's approval. Never commit to `main`. |

Commerce is **optional and off by default**. With it off, every existing install behaves exactly as today: invite-only and free workflows, member pages, requests, the API. Facts below are marked **[confirmed]** (read in code or in official docs on 2026-12-09) or **[unverified]** (to verify in the gateway's sandbox before claiming it).

---

## 1. Current codebase: what we reuse, and the gaps

| Area | What exists [confirmed] | Reuse in 1.1 | Gap to close |
|---|---|---|---|
| Identity | `App\Models\User`. One account per member or admin. `email_verified_at` exists but is set only in `SetupController` and `EmailChangeController`, and members who join by invitation are never verified. Single sign-on in `Services\SingleSignOn`, two-factor in `Services\TwoFactor`. | One account is both member and customer. | An email verification flow (signed link) required before checkout, own-invite delivery and claims. |
| Membership | Membership is the user fields `access_expires_at`, `disabled_at`, `self_paused_at` and the `inactive_*` fields. Lifecycle in `MemberAdmin` (`disable`, `enable`, `setEnd`) and `AccessManager` (`disableAll`, `enableAll`, `provision`, …). Groups in `member_groups` via `GroupRules`; family users in `FamilyUsers`. | Remote-account actions come only from `MemberAdmin`/`AccessManager`. | No record of *why* access lasts until a date. Add an **entitlement ledger** that projects onto `access_expires_at` (§4.3). |
| Invitations | `Invitation` holds a code hash, template flag, max/uses, access days, streams, request limit, group, wizard bundle, servers and pivot libraries, sent_to, `by_member`, approval and revocation. `InvitationMaker::create/send/rotate/withdraw`. `Redeemer::redeem` plus `checkSeats` provision through `AccessManager::provision`, which is all or nothing per server set. `MemberInvites` covers member invites (monthly allowance, approval). `Applications` covers packages and applications. `Waitlist`. | Templates are the "access template" for products. Redemption stays the only provisioning path. | No `source`, no order link, no recipient binding, no claim token, no order-level idempotency (§4.6). |
| Providers | Contracts in `app/MediaServers/Contracts`. `MediaBrowserDriver` (Jellyfin/Emby): CreatesUsers, ChangesLibraries, ControlsSessions, LimitsStreaming, … `PlexDriver`: SharesWithPlexAccounts, ChangesLibraries, ControlsSessions, … `SiloDriver`: UsesClaimLinks, ControlsSessions, ReadsSessions, … | Paid fulfilment calls the same `Redeemer`/`AccessManager` paths, so provider differences stay in the drivers. | None for V1. Each product's server set must be valid for the member's linking options (Plex account, Silo claim, Jellyfin/Emby user). |
| Requests | `Services\Requests`: `request_limit` per member/group, a rolling `WINDOW_DAYS = 7` window, `MediaRequest.cost`, `fulfilled_units`, `refunded_units`, and `remaining()`. `DirectRequests`, Seerr/Sonarr/Radarr. | Weekly free quota first, then credits. Refunds already have units. | A **credit wallet and ledger** consumed atomically when the quota is used up (§4.5). |
| Onboarding | `MemberOnboarding` (start, pending, record, state), `InvitationProgress`, wizard bundles and steps, and the `Join`/`ClaimAccount` controllers (`routes/public-access.php`). | One activation journey after fulfilment. | Paid entry: product → account → verify → pay → fulfil → provision → welcome (§9). |
| Public site | `Landing` (blocks, visibility, pages), `ShowLandingPage`, `SitePage`, `Theme`, `Branding`. Applications and packages already exist. | Storefront blocks inside the landing builder and theme. | Pricing and comparison blocks, a registration mode switch, terms and privacy links. |
| Notifications | `MemberRequests::tell` (mail, Discord, push by member choice), `app/Notifications/*`, `NotificationHistory`, `AdminAlerts` and `AlertChannels`, `MailTexts`. | Receipts, invite delivery, renewal and failure reminders. | New templates only. |
| Automation | `Automation\EventBus` records audit entries as workflow triggers. Plugin hooks and outgoing `Webhooks` (HMAC) run from the same entries, plus `EventTrigger::EVENTS`. | Commerce domain events become audit actions, so workflows, webhooks and alerts work for free (§6.3). | Add the events to `EventTrigger::EVENTS` and to the alert groups. |
| Security | `security.manage`, the policy enforcer and Security Center (Phase 8 plus V2), `LoginGuard`, the audit log. | Fraud signals, such as many failed checkouts, appear as security events. | — |
| Permissions | `Support\Permission` constants, `AdminRole` built-in roles (moderator, support, operator, auditor) plus `StaffRole`, and the route map in `AuthorizeAdminRoute::MAP`, enforced by a test. | New `commerce.*` permissions (§7.3). | — |
| API | `/api/v1` with scoped `ApiKey`s (`status:read`, `members:read`, `invitations:*`, `metrics:read`, `webhooks:manage`), OpenAPI, and `/api/integrations/{provider}/webhook` for Seerr/Arr. | The webhook route pattern. | No billing scopes in V1. Gateway webhooks get their own routes (§6.2). |
| Secrets | `SiteSettings::SECRET` keys are encrypted with `APP_KEY`. Backups (`Services\Backups`) cover SQLite. | Gateway credentials are stored encrypted in their own table (§4.1). | Gateway rows keep their secrets in that table, not in settings. |
| Privacy | `MemberExport`, `Retention`, `Security\PersonalData`, and cascades on member delete. | The export gains orders, payments, credits and invitations. | Financial records may need longer retention than member data (open decision O9). |
| Plugins | SDK 1 is trusted code. | A future read-only commerce event hook. | **No payment-gateway extension point in V1**: plugins must never bypass the verified-payment boundary. |

**Dependencies.** None is needed. Both gateways have plain HTTPS APIs. Stripe takes form-encoded requests with a pinned `Stripe-Version` header, and PayPal takes JSON with OAuth2. Laravel's `Http` client covers both, and webhook verification is a few lines (HMAC-SHA256 for Stripe; the PayPal verify postback). This follows the rule "no dependency for what a few lines do". Revisit only if an official SDK becomes necessary for a needed capability (open decision O1).

**Databases.** All tables must work on SQLite, PostgreSQL and MariaDB:
- money as `BIGINT` minor units;
- JSON for snapshots;
- uniqueness via unique indexes, not `SELECT … FOR UPDATE`, which SQLite lacks;
- balance changes via conditional `UPDATE … WHERE balance >= ?` with an affected-rows check;
- no reserved words as column names (MariaDB failed on `delayed` before).

---

## 2. Gateway research summary

### Stripe [confirmed unless marked]

| Topic | Finding |
|---|---|
| Webhooks | The `Stripe-Signature` header carries `t=…,v1=…`: HMAC-SHA256 over `"{t}.{raw body}"` with the `whsec_…` secret, compared in constant time. Libraries tolerate a 5-minute timestamp skew. During secret rotation the old secret stays valid for up to 7 days, so accept any matching `v1`. The raw body must be used. Ordering is **not** guaranteed and duplicates happen: dedupe on event id. Live mode retries for up to 3 days. (docs.stripe.com/webhooks) |
| Checkout fulfilment | Handle `checkout.session.completed` **and** `checkout.session.async_payment_succeeded` (and optionally `…async_payment_failed`). The fulfil function is idempotent and safe under concurrency: it re-retrieves the session with `line_items` and skips while `payment_status = unpaid`. The success page may call the same function. (docs.stripe.com/checkout/fulfillment) |
| Subscriptions | Statuses are `trialing`, `active`, `incomplete` (23 h), `incomplete_expired`, `past_due`, `canceled`, `unpaid` (if configured) and `paused`. Events: `customer.subscription.created/updated/deleted/paused/resumed/trial_will_end`, `invoice.upcoming`, `invoice.paid`, `invoice.payment_failed`, `invoice.payment_action_required`. Provision on `invoice.paid` after checking that the subscription is `active`, and store an access-until timestamp. Smart Retries handle dunning. (docs.stripe.com/billing/subscriptions/webhooks) |
| API version | Format `YYYY-MM-DD.codename`; current is `2026-11-18.endive`. The account default can be overridden with the `Stripe-Version` header. Webhook events use the version set on the endpoint. (docs.stripe.com/api/versioning) |
| Idempotency | `Idempotency-Key` (≤255 chars) on POST. Keys may be pruned after 24 h. Different parameters on the same key produce an error. (docs.stripe.com/api/idempotent_requests) |
| Refunds | Full or partial; the total can't exceed the charge. Statuses are `pending`, `requires_action`, `succeeded`, `failed` and `canceled`. Events: `refund.created/updated/failed`, `charge.refunded`. Fees are not returned. (docs.stripe.com/refunds) |
| Disputes | Funds and a dispute fee are withdrawn when the dispute is created. Evidence goes via `evidence`, due by `evidence_details.due_by`. Event `charge.dispute.created` is confirmed. Other dispute statuses and events **[unverified]**. (docs.stripe.com/disputes) |
| Tax / invoices | Stripe Tax calculates sales tax, VAT and GST for Checkout sessions and subscriptions; registration is the merchant's responsibility. Invoices go draft → open → paid/void/uncollectible. Checkout `invoice_creation` for one-time payments **[unverified]**. |
| Customer portal | A hosted, temporary session (5 minutes, no iframe): update payment method, cancel now or at period end, pause, switch plans (with limits), view invoices. (docs.stripe.com/customer-management) |
| Currencies | Minor units. Zero-decimal currencies such as JPY. Special cases: ISK and UGX are zero-decimal but use two decimals; HUF and TWD charge with two decimals. Minimum charges exist (0.50 USD, 50 JPY, 175 HUF…). Three-decimal rules **[unverified]**. (docs.stripe.com/currencies) |

### PayPal [confirmed unless marked]

| Topic | Finding |
|---|---|
| Auth | OAuth2 client credentials at `POST /v1/oauth2/token`; bearer token with `expires_in`. Sandbox `api-m.sandbox.paypal.com`; live `api-m.paypal.com`. |
| Webhooks | Verify by postback to `POST /v1/notifications/verify-webhook-signature` with `transmission_id`, `transmission_time`, `cert_url`, `auth_algo`, `transmission_sig`, `webhook_id` and the event exactly as received. Self-verification is the alternative: CRC32 of the raw body plus the certificate. Headers are `paypal-transmission-id/-time/-sig/-cert-url`. PayPal retries up to 25 times over 3 days. Ordering and duplicate guarantees are not stated, so treat delivery as at-least-once. The postback can't verify simulator events. |
| Orders v2 | `POST /v2/checkout/orders` (intent `CAPTURE`), buyer approval, then `POST …/{id}/capture` (`PayPal-Request-Id` supported). A decline returns 201 with capture status `DECLINED`. Events: `CHECKOUT.ORDER.APPROVED`, `PAYMENT.CAPTURE.COMPLETED/PENDING/REFUNDED/REVERSED`; the decline event is named `PAYMENT.CAPTURE.DECLINED` in the v2 table and `…DENIED` in v1 **[verify which arrives]**. Full order and capture status enums and `purchase_units.custom_id` **[unverified]**; `reference_id` is confirmed. |
| Idempotency | `PayPal-Request-Id` (UUID). The retention period varies by API **[unverified]**. Reusing an ID returns the earlier status; concurrent duplicates may fail. |
| Subscriptions v1 | Product → Plan → Subscription. `custom_id` (1–127 ASCII) is confirmed on create and get. The buyer approves through the JS SDK v6 popup or an approve link; the server then GETs the subscription and requires `ACTIVE`. `payment_preferences`: `payment_failure_threshold` (suspend after N failures), `auto_bill_outstanding`, setup fee. Cancel, suspend, activate and revise are available. The renewal payment event is `PAYMENT.SALE.COMPLETED`; failure is `BILLING.SUBSCRIPTION.PAYMENT.FAILED`. Lifecycle events CREATED, ACTIVATED, UPDATED, EXPIRED, CANCELLED, SUSPENDED. Changing a plan price affects existing subscriptions, except payments within 10 days. Full status enum and buyer self-service outside our site **[unverified]**. |
| Refunds | `POST /v2/payments/captures/{id}/refund`: an empty body for a full refund, `amount` for a partial one. Events: `PAYMENT.CAPTURE.REFUNDED`, `PAYMENT.REFUND.PENDING/FAILED`. Refund window **[unverified]**. |
| Disputes | Customer Disputes v1: get, list, evidence, accept-claim, offers. Fields `status`, `dispute_life_cycle_stage`, `dispute_outcome`, `seller_response_due_date`. Events `CUSTOMER.DISPUTE.CREATED/UPDATED/RESOLVED`, `PAYMENT.CAPTURE.REVERSED`. When funds are held **[unverified]**. |
| Amounts | `{currency_code, value}` with a string decimal; integer values for zero-decimal currencies such as JPY. HUF and TWD specifics **[unverified]**. |

**Design consequences.**
- Both gateways deliver events at least once and out of order. A durable **inbox with a unique (gateway account, event id) index** is therefore required, and every handler must **re-read the authoritative object from the gateway API** before changing state.
- Browser returns never grant anything.
- Recurring billing stays **provider-managed**: Stripe Subscriptions and PayPal Subscriptions. Clubarr never stores or charges a payment method itself.

---

## 3. Architecture

```
app/Commerce/                         (new domain; runtime later)
  Catalogue/      Product, Price, Availability, Eligibility
  Checkout/       CheckoutService (server-priced order + gateway session), Pricing (minor units, discounts, tax mode)
  Gateways/       Gateway contract, StripeGateway, PayPalGateway, FakeGateway (tests), GatewayRegistry, Capabilities
  Inbox/          WebhookController(s), Verifier per gateway, InboxProcessor (queued), handlers per event family
  Orders/         OrderStateMachine, Fulfilment (exactly-once local apply), FulfilmentRetry
  Subscriptions/  SubscriptionSync, Renewal, Dunning view, Cancellation
  Entitlements/   EntitlementLedger, MembershipProjection (→ users.access_expires_at)
  Credits/        CreditWallet, CreditLedger, RequestCreditConsumer (hooks into Services\Requests)
  Invitations/    PaidInvitationIssuer (wraps InvitationMaker), ClaimService, RecipientBinding
  Money/          Money (int minor + currency), Currencies (exponent table, gateway support)
  Refunds/        RefundService, DisputeSync, ReversalPolicy
  Reconciliation/ ReconcileOrder, DailySweep, Report
  Events/         CommerceEvent → Audit::log('commerce.*') (feeds workflows, webhooks, alerts)
```

### 3.1 Gateway contract (proposed)

```php
interface Gateway {
    public function key(): string;                        // 'stripe' | 'paypal'
    public function capabilities(): Capabilities;         // one_time, subscriptions, partial_refund, customer_portal, tax_calc, …
    public function testConnection(GatewayAccount $a): ConnectionResult;          // identifies merchant/account + environment
    public function createCheckout(Order $o, CheckoutUrls $u, string $idempotencyKey): CheckoutStart; // redirect/approve URL + provider refs
    public function createSubscription(Order $o, Price $p, CheckoutUrls $u, string $idempotencyKey): CheckoutStart;
    public function verifyWebhook(GatewayAccount $a, RawRequest $r): VerifiedEvent; // throws on bad signature
    public function fetchPayment(GatewayAccount $a, string $providerRef): PaymentSnapshot; // authoritative state
    public function fetchSubscription(GatewayAccount $a, string $providerRef): SubscriptionSnapshot;
    public function cancelSubscription(GatewayAccount $a, string $providerRef, bool $atPeriodEnd): void;
    public function refund(GatewayAccount $a, Payment $p, Money $amount, string $idempotencyKey): RefundSnapshot;
    public function portalUrl(GatewayAccount $a, ProviderCustomer $c, string $returnUrl): ?string; // Stripe only
}
```

- **Snapshots** are normalised value objects (status, amount, currency, merchant/account id, environment, our order reference, provider ids). Raw payloads are never passed further.
- **Pinning.** Each gateway row stores its API version: Stripe sends it in the `Stripe-Version` header, and PayPal uses fixed v1/v2 paths. Changing the version is a deliberate admin action with a sandbox test.
- **Order reference.**
  - Stripe: `client_reference_id`/`metadata.order` on the Checkout Session.
  - PayPal: `purchase_units[0].reference_id`, which is confirmed; plus `custom_id` once it is verified.
  - Subscriptions: PayPal `custom_id` (confirmed) and Stripe `metadata`.
  - The reference is the order's **public ULID**, never an email.

### 3.2 Fulfilment invariants

1. An order is created with a price computed on the server. The client sends a price id and quantity, never an amount.
2. Fulfilment runs only when **all** of these match: gateway account and environment, order reference, currency, amount ≥ the order total (an exact match is expected), a final successful payment state from a fresh `fetchPayment`, and an order in `pending` or `requires_action`.
3. Fulfilment is a DB transaction that changes the order to `paid` with a conditional update (`WHERE status IN (...)`, affected rows = 1). It writes the entitlement, credit and invite rows with unique `(order_item_id, kind)` keys, so a second run is a no-op. Remote provisioning is queued **after** commit as idempotent jobs with their own state per item.
4. Remote steps (`AccessManager::provision`, library changes) are at-least-once and idempotent by design (existing all-or-nothing per invitation). A partial failure sets the item to `fulfilment_failed` with a retry/review action, and never rolls back the payment record.
5. A failed payment, refund or dispute affects **only** the grants linked to that order item. It never touches other entitlements, and it never deletes remote users. The policy is a configurable "end grant" action (§5.4).

---

## 4. Database (proposed; all new tables additive and reversible)

Conventions:
- `BIGINT` minor-unit amounts with an ISO 4217 `currency` `CHAR(3)`;
- a `public_id` ULID for anything shown to users or gateways;
- encrypted casts for secrets and gateway payloads;
- `created_by` and `updated_by` for admin changes;
- every foreign key indexed (the existing `SchemaTest` enforces this).

### 4.1 Configuration and catalogue

| Table | Key columns | Constraints and notes |
|---|---|---|
| `commerce_gateway_accounts` | id, gateway (`stripe`/`paypal`), environment (`sandbox`/`live`), enabled, label, credentials (encrypted JSON: secret key, or client id + secret), webhook_secret / webhook_id (encrypted), merchant_ref (verified Stripe account id / PayPal merchant id), api_version, last_test_at, last_test_ok | unique(gateway, environment). The account is chosen per order and pinned. |
| `commerce_products` | id, public_id, kind (`access`, `subscription`, `credits`, `invitation`, `gift_invitation`), name, description, active, visible (`public`, `members`, `hidden`), sort, invitation_template_id (FK invitations, `is_template`), credits (int), eligibility (JSON: groups, new/existing members, max per member, requires servers), refund_policy (JSON) | Templates must be `is_template = true`. Deleting a product is blocked once it has orders (archive instead). |
| `commerce_prices` | id, public_id, product_id, currency, amount_minor, tax_mode (`inclusive`, `exclusive`, `none`), interval (`null`, `day`, `week`, `month`, `year`), interval_count, trial_days, access_days (for one-time access), active | Prices are immutable once used: a change creates a new price. Index (product_id, active). |
| `commerce_price_gateway_refs` | price_id, gateway_account_id, provider_product_ref, provider_price_ref (Stripe price / PayPal plan), synced_at | unique(price_id, gateway_account_id). PayPal subscriptions need a Product and a Plan; Stripe can use `price_data` for one-time payments. |
| `commerce_discounts` | id, code (unique, case-insensitive), kind (`percent`, `amount`), value, currency, applies_to (product ids), starts/ends, max_redemptions, per_member_limit, first_period_only | V1 scope is open decision O4. One-time orders first. |

### 4.2 Orders and money movement

| Table | Key columns | Notes |
|---|---|---|
| `commerce_orders` | id, public_id, user_id (buyer, FK users), status, currency, subtotal_minor, discount_minor, tax_minor, total_minor, gateway_account_id, checkout_ref, idempotency_key (unique), discount_id, snapshot (JSON: product, price and tax mode as they were), expires_at, paid_at, fulfilled_at | Status in §5.1. Index (user_id, created_at), (status, updated_at). |
| `commerce_order_items` | id, order_id, product_id, price_id, quantity, unit_minor, kind, recipient_email (encrypted; gifts), recipient_user_id, fulfilment_status, fulfilment_error, attempts | unique fulfilment rows hang off the item. |
| `commerce_payments` | id, order_id, gateway_account_id, provider_payment_ref (Checkout session / PaymentIntent / PayPal order + capture), status (`pending`, `succeeded`, `failed`, `canceled`, `refunded`, `partially_refunded`, `disputed`), amount_minor, currency, fee_minor (if known), raw_status, last_fetched_at | unique(gateway_account_id, provider_payment_ref). |
| `commerce_refunds` | id, payment_id, provider_refund_ref, amount_minor, status, reason, initiated_by (`admin` / `provider` / `dispute`), requested_by user, idempotency_key | unique(payment_id, provider_refund_ref). |
| `commerce_disputes` | id, payment_id, provider_dispute_ref, status, amount_minor, due_by, outcome | unique(provider ref per account). |
| `commerce_provider_customers` | user_id, gateway_account_id, provider_customer_ref | unique(gateway_account_id, provider_customer_ref) and unique(user_id, gateway_account_id). **Never matched by email.** |
| `commerce_subscriptions` | id, public_id, user_id, order_id (first), price_id, gateway_account_id, provider_subscription_ref, status (normalised: `pending`, `active`, `trialing`, `past_due`, `suspended`, `canceled`, `expired`), current_period_end, cancel_at_period_end, last_payment_id | unique(gateway_account_id, provider_subscription_ref). |
| `commerce_webhook_events` | id, gateway_account_id, provider_event_id, type, payload (encrypted), signature_ok, status (`received`, `processed`, `ignored`, `failed`), attempts, error, received_at, processed_at | **unique(gateway_account_id, provider_event_id)** is the dedupe. Retention 90 days (setting). |

### 4.3 Member Management V3: entitlements

| Table | Key columns | Notes |
|---|---|---|
| `member_entitlements` | id, user_id, source (`manual`, `free`, `invitation`, `order`, `subscription`, `gift`, `trial`, `automation`, `legacy`), source_ref (order item / subscription / invitation id), invitation_template_id, starts_at, ends_at (null = no end), status (`active`, `grace`, `suspended`, `ended`, `revoked`), ended_reason, created_by | unique(source, source_ref) for order and subscription grants (exactly-once). Index (user_id, status, ends_at). |

**Projection.** `MembershipProjection::sync(User)` sets `users.access_expires_at` from the active entitlements:
- null if any active entitlement has no end;
- otherwise the latest `ends_at`.

It **only runs when commerce is enabled or an entitlement changes**, and it calls the existing `MemberAdmin::setEnd`. Every existing behaviour, report and test keeps reading `access_expires_at`.

**Migration.** Existing members get one `legacy` entitlement mirroring their current `access_expires_at`, written lazily the first time commerce is enabled (not at upgrade), so manual access is never shortened. Payment, entitlement, membership (the projection) and the remote account (`server_accounts.status`) remain four separate states.

### 4.4 Invitations V3 (columns added to `invitations`)

`source` (default `manual`; values `member`, `paid`, `gift`, `trial`, `automation`, `waitlist`, `application`), `order_item_id` (nullable FK, unique), `bound_user_id` (the account allowed to redeem; own purchases), `recipient_email_hash` (gift: sha256 of the normalised email), `claim_token_hash`, `claimed_by`, `claimed_at`, `delivery` (`email`, `in_app`, `manual`). Paid invitations always have `max_uses = 1`, an expiry, and a unique `order_item_id`, which gives order-level dedupe.

### 4.5 Request Credit Engine V1

| Table | Key columns | Notes |
|---|---|---|
| `credit_wallets` | user_id (unique), balance (int ≥ 0), version | The balance changes only through the ledger in the same transaction. Debits use `UPDATE … SET balance = balance - :c, version = version + 1 WHERE user_id = ? AND balance >= :c` with affected rows = 1. |
| `credit_ledger` | id, user_id, delta (±int), kind (`purchase`, `grant`, `consume`, `refund`, `expire`, `reverse`, `adjust`), source_ref (order item / media_request / admin), expires_at (for purchase lots), created_by, note | unique(kind, source_ref) for `purchase` and `consume`, so the same request can't be charged twice. Expiry is a daily job that writes `expire` rows FIFO by lot. |

**Hook.** `Services\Requests::request()` checks `remaining()` (the weekly free quota) first, as today. Only when that is exhausted, and the member has credits and the product rules allow it, does `RequestCreditConsumer` debit `cost` units in the same transaction as the `MediaRequest` insert. A refund of request units (the existing `refunded_units`) writes a `refund` row.

### 4.6 Indexes and integrity summary

- **Unique keys** carry the whole idempotency design:
  - `(gateway_account_id, provider_event_id)`;
  - `(gateway_account_id, provider_payment_ref)`;
  - `(source, source_ref)` on entitlements;
  - `(kind, source_ref)` on the credit ledger;
  - `invitations.order_item_id`;
  - `orders.idempotency_key`.
- **Conditional updates** carry the state machines.
- **No cascade deletes** from financial tables to users. Deleting a member anonymises financial rows instead (open decision O9).

---

## 5. Lifecycles

### 5.1 Order

```mermaid
stateDiagram-v2
  [*] --> pending: server-priced order + gateway session
  pending --> requires_action: provider needs buyer action / async method
  pending --> paid: verified + fetched success
  requires_action --> paid: verified + fetched success
  pending --> expired: session expired / abandoned (job)
  pending --> failed: verified failure
  paid --> fulfilled: all items applied locally + remote done
  paid --> partially_fulfilled: some remote steps failed (retry/review)
  partially_fulfilled --> fulfilled: retry ok
  fulfilled --> refunded: full refund verified
  fulfilled --> partially_refunded: partial refund verified
  fulfilled --> disputed: dispute created
  disputed --> fulfilled: won
  disputed --> refunded: lost (policy: end linked grant)
```

### 5.2 Subscription (normalised from both gateways)

```mermaid
stateDiagram-v2
  [*] --> pending: created, awaiting approval/first payment
  pending --> active: first payment verified (Stripe invoice.paid / PayPal ACTIVE + PAYMENT.SALE.COMPLETED)
  pending --> expired: incomplete_expired / approval abandoned
  active --> active: renewal paid → entitlement ends_at = period end + grace
  active --> past_due: payment failed (Stripe past_due / PayPal PAYMENT.FAILED)
  past_due --> active: retry paid
  past_due --> suspended: retries exhausted (PayPal SUSPENDED / Stripe unpaid|canceled per setting)
  active --> canceled: member/admin cancel (at period end by default)
  canceled --> expired: period end reached → entitlement ends
  suspended --> active: reactivated + paid
```

**Grace period.** Access lasts to `current_period_end + grace_days` (a setting, default 3) while the subscription is `past_due`. A failed renewal never ends access early, and it never touches other grants.

### 5.3 Paid onboarding identity

```mermaid
flowchart LR
  A[Choose product] --> B{Signed in?}
  B -- no --> C[Register / sign in]
  C --> D{Email verified?}
  B -- yes --> D
  D -- no --> E[Send signed verification link]
  E --> D
  D -- yes --> F[Server-priced order]
  F --> G[Gateway checkout]
  G --> H[Return page: pending status only]
  G -. webhook .-> I[Inbox → fetch → verify]
  I --> J[Fulfil: entitlement / credits / invite]
  J --> K[Provision via Redeemer/AccessManager]
  K --> L[Welcome + onboarding V3]
```

- Existing members renew or upgrade on the same account, with no new invitation unless the product needs new servers.
- A **gift** follows a separate path: the receipt goes to the purchaser; the invite is bound to the recipient's email hash and claimed by a signed-in, verified account with that email (or a claim link for an unknown recipient, per open decision O6).

### 5.4 Refunds and disputes

1. An admin refund (`commerce.refund`) calls the gateway with an idempotency key. The payment and order change only after the event or fetch is verified.
2. Policy per product, for refunds and lost disputes:
   - **access:** end the linked entitlement now, or keep it until its end (default: end the linked grant);
   - **credits:** reverse only unconsumed units from that lot; consumed units are recorded as a loss;
   - **invitation:** revoke if unredeemed; if redeemed, end only the grant it created.
3. A dispute opening flags the order and notifies admins; access stays by default (open decision O7).

---

## 6. API and webhook contracts

### 6.1 Member and public routes (session-authenticated, CSRF, owner-scoped)

| Route | Purpose |
|---|---|
| `GET /store` | Eligible products for the viewer (public visibility for guests) |
| `POST /store/checkout` | `{price, quantity, gateway, discount?, recipient_email?}` → server-priced order and redirect. Requires verified email and is rate-limited. |
| `GET /store/return/{order}` | Pending/paid status page (polls the order). It never fulfils by itself, except by calling the same idempotent verify-and-fulfil function with a fresh fetch. |
| `GET /my/billing` | Orders, receipts and refunds, subscriptions, the provider portal link (Stripe), cancel |
| `POST /my/subscriptions/{sub}/cancel` | Cancel at period end (provider call, then a verified event) |
| `GET /requests` (existing) | Credit balance, plus a top-up button for the credits product |
| `GET /claim/{token}` | Gift invite claim (signed in, verified, email match) |
| `POST /email/verify` / `GET /email/verify/{id}` (signed) | The new verification flow |

### 6.2 Gateway webhooks (no session, no CSRF, raw body)

- `POST /api/commerce/webhooks/stripe/{account}` and `POST /api/commerce/webhooks/paypal/{account}`. `{account}` is a ULID per gateway account; the URL is not a secret, the signature is.
- Steps:
  1. A body limit of 1 MB.
  2. Verify (Stripe HMAC with tolerance; PayPal verify postback with the stored `webhook_id`). Reject with 400 and **store nothing**.
  3. Insert into `commerce_webhook_events` (a unique conflict is acknowledged with 200).
  4. Queue the processor.
  5. Answer 200 quickly.
- The processor maps event families to handlers. Each handler does a fresh `fetchPayment`/`fetchSubscription` first, so it never acts on event payload data alone.

### 6.3 Domain events (audit actions)

`commerce.order_paid`, `commerce.order_failed`, `commerce.fulfilled`, `commerce.fulfilment_failed`, `commerce.subscription_started`, `commerce.subscription_renewed`, `commerce.subscription_payment_failed`, `commerce.subscription_canceled`, `commerce.access_expired`, `commerce.credits_purchased`, `commerce.credits_consumed`, `commerce.invitation_purchased`, `commerce.invitation_redeemed`, `commerce.refunded`, `commerce.dispute_opened`, `commerce.dispute_closed`.

- Each event is written **once per local state transition**, inside the same transaction as the transition.
- Through `EventBus` they become workflow triggers (added to `EventTrigger::EVENTS`), outgoing webhooks and admin alert groups (`commerce`).
- **Payload minimisation:** order public id, product id, amounts and status. No emails, names or provider payloads in webhooks unless the admin opts in.

### 6.4 External REST

There are no `/api/v1/commerce` endpoints in V1. Existing scopes gain no billing powers. A later read-only `commerce:read` scope is possible if a real use case appears (open decision O10).

---

## 7. Security

### 7.1 Threat model

| Threat | Control | Test |
|---|---|---|
| Forged webhook | Signature check before storing; per-account secret; constant-time comparison; timestamp tolerance (Stripe) | Bad, missing and old signatures; a body changed after signing |
| Replay or duplicate event | Unique event id in the inbox; idempotent handlers; conditional order transitions | The same event ×3, also concurrently |
| Out-of-order events | Handlers fetch the authoritative state; state machines ignore backward transitions | `subscription.updated` before `created`; a refund before the paid event |
| Price manipulation | Server-side pricing from the price id; amount and currency checked against the fetched payment | A tampered quantity or price; a currency mismatch; an underpayment |
| Browser redirect spoofing | The return page shows status only; fulfilment needs a verified provider state | Calling the return URL without paying |
| Cross-environment or cross-merchant | The order is pinned to its gateway account; the fetched merchant id and environment must match | A sandbox event to the live endpoint; another merchant's payment id |
| Account takeover by payment email | No linking by email; provider customers are bound to `user_id` | A payment email that matches another member |
| Stolen invitation link | Bound user or recipient email hash; single use; expiry; signed claim; rotation (`InvitationMaker::rotate`) | Redeeming by another account; a second redeem; after expiry |
| Concurrent wallet spending | Conditional balance update; unique consume per request | 20 parallel requests against a balance of 1 |
| Subscription races | Unique provider ref; renewals keyed by provider invoice or sale id | Duplicate renewal events; renewal versus cancel |
| Privilege escalation | `commerce.*` permissions in `AuthorizeAdminRoute::MAP`; refunds need `commerce.refund`; custom roles can't act on admins' orders | Moderator or support attempts; IDOR on order ids |
| Secret exposure | Encrypted columns; never sent to the browser (`set` flags only); redacted in logs, exceptions and audit; a connection test shows only the merchant id | Grep the responses and logs in tests |
| PII leakage | Owner-scoped queries; encrypted payloads with 90-day retention; minimal webhook payloads; exports include billing | Another member's order URL; export contents |
| Unauthorized refund | Permission check, confirmation, audit, idempotency key | A double click; a role without the permission |
| Chargeback abuse | The dispute flags the order; a policy (default: keep access, alert); security event after repeated disputes | Dispute won and lost paths |
| Partial remote provisioning | Item-level state with retry and review; no rollback of payment records | A provider down during fulfilment |
| Plugin bypass | No gateway extension point; fulfilment only from the inbox or admin manual-grant paths | — |

### 7.2 Data handling

- **No card data.** Hosted Stripe Checkout and the PayPal approval flow only; embedded elements come later, after a compliance review.
- Gateway secrets live encrypted in `commerce_gateway_accounts`. Backups therefore contain them, encrypted with `APP_KEY`, as with existing secrets; document this.
- Sandbox and live are separate rows. CI never uses live credentials, and gateway tests use `FakeGateway` plus recorded, sanitised fixtures.

### 7.3 Authorization matrix (proposed)

| Permission | Full admin | Operator | Support | Moderator | Auditor | Member |
|---|---|---|---|---|---|---|
| `commerce.view` (orders, customers, revenue) | ✓ | ✓ | ✓ (own lookups) | – | ✓ (read) | own orders only |
| `commerce.manage` (catalogue, discounts, storefront) | ✓ | ✓ | – | – | – | – |
| `commerce.refund` (refunds, manual grants and credit adjustments) | ✓ | – | – | – | – | – |
| `commerce.gateways` (credentials, enable live) | ✓ | – | – | – | – | – |

Built-in role defaults are open decision O8. The route MAP test covers every new route.

---

## 8. Reconciliation and recovery

- **Per order.** A job re-fetches orders in `pending` or `requires_action` after 10 minutes, after 1 hour and daily for 7 days, then expires them. Paid orders with failed items are retried with backoff and then flagged for review.
- **Daily sweep.**
  - Compare local payments, refunds and disputes from the last 35 days against fresh fetches of the same provider refs.
  - Report mismatches: amount, status, missing local fulfilment, a refund unknown locally.
  - Nothing is auto-corrected beyond safe idempotent fulfilment.
  - Provider-wide listing (Stripe balance transactions, PayPal transaction search) is open decision O5.
- **Inbox replay.** An admin can re-process a failed event (it is idempotent).
- **Backup and restore.** After restoring an older backup, events and payments newer than the backup are re-fetched by the sweep. The runbook says to run the sweep after a restore.

---

## 9. UX plans (all behind `commerce_enabled`; nothing changes when it is off)

| Surface | Plan |
|---|---|
| Modes | Settings → Commerce: Off (default), Invite-only plus paid extras (credits and invites for members), Paid membership (storefront), Free registration (existing applications or registration), and combinations. Existing invite-only installs need no change. |
| Public Website V3 | Landing blocks: pricing cards and a comparison table from active public prices; FAQ, terms and privacy pages (existing `SitePage`); a registration call-to-action per mode. Theme-compatible, Danish and English, accessible (WCAG 2.2 AA). |
| Onboarding V3 | The §5.3 flow, reusing `MemberOnboarding` and wizard bundles after provisioning. Recovery for abandoned checkout (a resume link on My Access), failed payment, expired claim and partial provisioning (a status card with retry). |
| Member Portal V4 | My Access shows the plan, next renewal, renew, upgrade and cancel, and the Stripe portal link. Requests shows the credit balance and a top-up. Invitations offers buy and manage, with gifts. My Billing lists orders, receipts and refunds. |
| Commerce Control Center | One admin area with tabs: Overview (revenue, MRR estimate, failed fulfilment, disputes due), Products & Prices, Orders, Subscriptions, Customers (links to the member), Credits, Invitations, Refunds & Disputes, Reconciliation, Gateways (connection test, sandbox/live, webhook URL), Settings. Reuses the Phase 6 analytics components and the existing cx design system. |

---

## 10. Implementation phases (refined order)

| # | Phase | Main content | Exit criteria |
|---|---|---|---|
| 0 | Prerequisites | Owner decisions (§12); release infrastructure phases 1–3 (`develop`, CI, `:dev`); stable 1.0 shipped | Develop branch protected with CI; decisions recorded |
| 1 | Commerce Core | Money/currencies, catalogue, orders/items, feature flag, permissions, the gateway contract and `FakeGateway`, inbox table and processor, fulfilment state machine, domain events | Order lifecycle fully tested with the fake gateway; disabled mode leaves existing tests untouched |
| 2 | Member Management V3 entitlements | Entitlement ledger and projection, legacy entitlements written lazily, admin manual grants with audit | Projection equals today's behaviour for manual members; no shortening |
| 3 | Stripe gateway | Account config and test, Checkout for one-time payments, webhook verification, fetch, refunds, Stripe Subscriptions, portal link | Stripe sandbox matrix green (§11) |
| 4 | PayPal gateway | OAuth, Orders v2 create and capture, verify postback, fetch, refunds, Subscriptions v1 (plan sync, approval, renewals) | PayPal sandbox matrix green; unverified items in §2 resolved |
| 5 | Request Credit Engine | Wallet and ledger, consumption hook in `Requests`, expiry, refunds and reversals | Concurrency test of 20 parallel requests; no double charge |
| 6 | Invitation V3 & Onboarding V3 | Email verification, paid and gift invitations, claim, recipient binding, the paid onboarding flow, recovery | Stolen-link and double-claim tests; all four providers' linking paths tested with fakes |
| 7 | Public Website V3, Member Portal V4, Commerce Control Center | All UI from §9, notifications and templates, automation events | Browser checks at 390/820/1440 in light and dark, Danish and English; accessibility |
| 8 | Hardening & release | Reconciliation and sweep, disputes, backup and restore drill, load and concurrency, security review, legal/tax checklist sign-off | §11 gates; owner approval for beta, then stable |

The gateway phases can run in parallel after phase 1. The credits and invitation phases depend on phases 1 and 2, not on a specific gateway.

---

## 11. Acceptance tests and release gates

**Always**
- Commerce off: the full existing suite passes unchanged, and no commerce routes are reachable for members (404) or in navigation.
- Upgrade from the last stable version with commerce off: zero data changes; the migrations are additive and reversible on SQLite, PostgreSQL and MariaDB.

**Per gateway (sandbox)**
- One-time payment: success; delayed or async payment; failure; abandonment and expiry; a duplicate webhook; out-of-order events; a forged signature; a replay outside the tolerance.
- Subscription: first payment; renewal; failed renewal → past_due → recovery; exhausted retries → suspended; cancel at period end; upgrade or downgrade (open decision O3).
- Refund: full, partial, and a refund initiated at the provider; a dispute opened, won and lost.
- An amount or currency mismatch never fulfils; a sandbox event never fulfils a live order.

**Cross-engine**
- Credits: free quota first; atomic under parallel load; expiry FIFO; refund of an unconsumed lot only.
- Invitations: single use; bound user or recipient; expiry; rotate; no double fulfilment per order item; gift receipt versus invite separation.
- Membership: a paid grant plus a manual grant together; a refund ends only the paid grant; no remote deletion.
- Providers: provisioning paths for Plex (share), Jellyfin and Emby (user creation), and Silo (claim link) via fakes; a partial failure leads to retry and review.
- Security: the §7.1 table as tests; the route permission map; no secrets in Inertia props, logs or audit.

**Release gates (beta, then stable)**
- All six CI jobs green on the exact head commit.
- Sandbox matrices recorded with dates.
- Backup and restore plus sweep drill.
- A browser, mobile and accessibility pass.
- Load tests for checkout and webhook bursts.
- Owner and legal review of terms, refund policy, tax setup and privacy notice.
- Commerce stays off by default in the shipped settings.

---

## 12. Open decisions (owner/legal), risks and next steps

| # | Decision | Recommendation |
|---|---|---|
| O1 | Official SDKs or plain HTTP? | Plain `Http` client and our own verifiers; reconsider only for a missing capability. |
| O2 | Currencies | One shop currency in V1 (a setting), with a validated exponent table. Multi-currency later. |
| O3 | Plan upgrades and downgrades and proration | V1: cancel and new purchase. Provider-native switching later (it differs per gateway). |
| O4 | Discounts | V1: Clubarr codes on one-time orders only. Subscription coupons later. |
| O5 | Provider-wide reconciliation | V1: per-reference sweep. Listing APIs later, after verification. |
| O6 | Guest purchase and gifts to unknown recipients | V1: no guest checkout. Gifts use a signed claim link, and claiming requires an account with a verified email. |
| O7 | Dispute policy | Keep access and alert on open. When a dispute is lost, end the linked grant (configurable). |
| O8 | Role defaults for `commerce.*` | Full admins only by default; the matrix in §7.3 as an opt-in suggestion. |
| O9 | Retention of financial records and anonymisation on member delete | Keep orders and payments anonymised for N years (a legal question per country). |
| O10 | External commerce API | None in V1. |
| O11 | Tax and invoices | V1: tax-inclusive prices and provider receipts, plus a Clubarr order receipt. Stripe Tax is optional for Stripe. Legal invoice numbering and VAT handling need legal review before live use. |
| O12 | Content and provider terms | The operator must have the right to sell access, and the gateways' acceptable-use terms must be checked. This is an owner and legal sign-off before production purchases. |

**Risks.**
- Different subscription semantics between the gateways (mitigated by the normalised state machine and the per-gateway matrices).
- Tax and legal obligations (open decision O11).
- Remote provisioning failures after payment (item-level retry and review).
- Webhook downtime (the sweep and per-order re-fetch).
- Scope size: phase gates and the order in §10 keep it shippable.

**Unverified gateway facts to resolve in phases 3–4.**
- Stripe: the dispute status and event set; Checkout `invoice_creation`; three-decimal currency rules.
- PayPal: the order and capture status enums; `custom_id` on orders; the decline event name; idempotency retention; refund window; dispute fund holds; buyer self-service; HUF and TWD handling.

**Next steps.**
1. The owner reviews this document and decides O1–O12.
2. Merge PR #111 and PR #112 (planning), then build release infrastructure phases 1–3.
3. After 1.0 and with `develop` ready, open `feature/commerce-core` against `develop` (phase 1), tests first.
