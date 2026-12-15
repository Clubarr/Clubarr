# Phase 4 — lifecycle calculation

The existing AccessResolver now finds the next effective symbolic scope change, skipping redundant expiry and start boundaries. Overlapping grants retain access until the final relevant grant ends. Denial expiry may restore only its underlying granted scope. A constant protection block is never lifted by time alone. The read-only shadow comparison exposes next_effective_change per server; next_at remains the next potential boundary.

AccessRenewalPeriod computes UTC half-open intervals starting at the later of previous expiry and effective renewal time. It rejects unlimited memberships, invalid durations and overflow. This is arithmetic, not authorization or an actual renewal.

Before scheduling: complete phase 3C single-authority transition and legacy writer audit. Record eligible opted-in free renewals and verified paid renewals atomically and idempotently; trials require finite duration and unique eligibility per member/offer. Persist desired actions and recheck versions before remote dispatch. Notify only actual confirmed scoped loss, once per scope and deadline. No automatic charge, remote action, notification or renewal worker is introduced here.
