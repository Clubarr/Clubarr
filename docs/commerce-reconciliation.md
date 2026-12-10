# Commerce: reconciliation, webhook inbox and restore

Commerce is in development (1.1) and is off by default. Payments run against sandbox accounts only.

Clubarr never trusts a single webhook or a single page load. Every money-related change is confirmed by fetching the provider's current state again.

## What runs on its own

`clubarr:commerce-reconcile` runs every ten minutes. It never changes access on its own. Anything that disagrees becomes a case in **Commerce → Review queue**.

| Check | When | What it does |
|---|---|---|
| Waiting payments | 10 minutes, 1 hour, then daily for 7 days after checkout | Re-fetches the payment and settles the order if the provider has completed it. |
| Paid orders | Daily, for the last 35 days | Re-fetches the payment. A difference (refunded, disputed, lower amount) opens a case. |
| Subscriptions | Hourly | Re-fetches subscriptions whose period has ended or whose checkout is still open, which catches missed webhooks. A period that stays lapsed for a day while the provider still says "active" opens a case. |
| Consistency | Hourly | Queues receipts that are missing once a seller profile exists, and releases promotion uses held by expired or failed orders. |
| Account deletion | On every run | A subscription cancellation for a deleted account that could not be verified opens a case. |

## Webhook inbox

**Commerce → Webhook inbox** lists the events the providers sent. It needs the "Payment gateways" permission, and the event contents are never shown.

- An event that failed, for example because the database was briefly unavailable, can be processed again with **Process again**. This needs a fresh confirmation of your password and is logged.
- The handlers fetch the provider's state again and are idempotent, so processing an event twice never counts a payment twice.

## After restoring a backup

A backup is a point in time. Payments, refunds and subscription changes that happened at the provider after that point are not in the restored database. Follow these steps in order:

1. Keep the storefront closed until you have finished (**Commerce → Storefront**).
2. Run the reference sweep once by hand:
   ```sh
   docker exec -u clubarr clubarr php artisan clubarr:commerce-reconcile
   ```
3. Open **Commerce → Webhook inbox** and process any failed events again.
4. Work through **Commerce → Review queue**. Each case shows what the provider reports and what Clubarr recorded.
5. For a payment made at the provider while Clubarr was down that has no order in Clubarr, check the provider's dashboard. Provider-wide discovery, which lists every transaction, is added after sandbox verification. Until then, such payments are found through the provider dashboard.
6. Open the storefront again.

## Sandbox evidence

`clubarr:commerce-sandbox-matrix <account>` runs the automatic part of the sandbox test matrix against a **sandbox** gateway account. It refuses live accounts.

- It creates and fetches back a one-time checkout and a subscription checkout without charging anything.
- It lists the buyer steps to finish by hand with a sandbox buyer.
- It writes a report to `storage/app/sandbox-runs/`.
- `--verify=<id>` and `--verify-subscription=<id>` check the result after you have paid or approved as the sandbox buyer.
