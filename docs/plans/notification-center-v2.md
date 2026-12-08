# Notification Center V2

Owner requested all eight phases in a single implementation before v0.46.0-beta. Extends Alert Center, existing notification settings, mail texts, member profile and existing queue rather than creating a second sending engine. Branch `feature/notification-center-v2`. CI pending, no merge or release in this slice.

| Phase | Implemented scope |
| --- | --- |
| 1 Control Center | Existing alert center adds observed admin-channel delivery states, configuration cards, mail log summary (MAIL permission), recent history/filtering. |
| 2 Channels | Existing Discord, ntfy, Telegram, Gotify, webhook settings and tests retained; configured vs observed explicitly distinguished. Existing email, member Discord and push remain in their current settings. |
| 3 Templates | Sample-only plain-text preview of existing mail templates; editable requested-media-ready template with named variables. Defaults and security mails preserved. |
| 4 Rules | Per-audit-event channel selection, existing event enable/disable, existing severity/threshold settings. Missing selection preserves all configured channels; explicit empty list suppresses delivery. |
| 5 Member Notifications | Member profile inbox for common member notes, expiry warnings/ended and locally verified ready requests; per-kind in-app preference, read/unread and mark all, independent of external channels. |
| 6 Delivery & History | Durable latest observed status and attempts per admin-channel job, 30-day history, existing four attempts/backoff and mail log links. No queued count before first attempt or claimed recipient receipt. |
| 7 Hardening | Stable UUID for new jobs, shared-cache lock, skip repeated accepted jobs, opt-in 0–60 minute identical audit-alert cooldown (default off), Discord rejects redirects, queued ready mail rechecks preference. |
| 8 Verification | Seven PHP/JS regression cases authored; staging checklist below. CI and practical verification pending. |

## Storage and compatibility

One additive reversible migration creates `alert_deliveries` and `member_notices`. History stores channel, job UUID, state, attempt count, timestamps; no message text, addresses, tokens or exception body. Member title/body encrypted at rest; user FK cascade; actor-scoped read route. Both retained for 30 days via existing Retention command. Member list and admin history show latest 30 entries, member unread count covers all retained entries. New in-app preference defaults on for supported notes, independently switchable; existing mail/Discord/push choices unchanged. External channels remain optional, existing mandatory security messages and invitation links unchanged. No new dependencies. Mail settings remain MAIL-gated, settings mutation retains SETTINGS gate, alert center SYSTEM gate, member routes use authenticated member. Existing queued jobs without UUID still run with generated ID; cross-retry dedup only reliable for newly serialized jobs. No historic backfill.

## Limitations

This is an initial integrated implementation of each phase, not a universal delivery engine. Delivery records cover queued administrator channels, not per-recipient mail/Discord DM/push status, direct synchronous settings tests, or not-yet-attempted jobs. Mail counts reflect retained sent-mail log rows, not provider delivery; disabled log is unavailable. Admin history shows current job state and attempt count, not immutable per-attempt log. Existing queue retry facilities remain; no replay of raw payload from history. No recipient read receipt or guaranteed exactly-once provider send; network/process failure between acceptance and database commit can repeat a message. Provider acceptance follows existing channel adapters; not proof of actual delivery. Optional repeat cooldown suppresses identical audit messages only, not a content spam filter or global rate limiter; automation direct alert action retains configured channels. Rules do not introduce new recipient groups or per-event priority beyond existing alert severity. In-app inbox covers selected existing producers, not all notification types or all club announcements; existing messages/announcement pages remain authoritative. No new delivery provider. Sample mail preview is not a full MIME/email rendering. Retention/upgrade/rollback and real providers still need testing.

## CI checkpoint — 2026-12-08

Latest CI checkpoint: #1012 (48158605867) on `480d051` completed 4/6: PostgreSQL 17, MariaDB 11, Larastan and Docker passed; PHP 8.3/8.4 failed only the Pint step after the translation failures were cleared. Pint identified one style issue in tests/Feature/Admin/AlertsAndUpdatesTest.php. Fix `9259e7e7d0ab85416b31e75277792e43577ae530` applies its exact generated diff (MailTexts and MailMessage imports and short class names); resulting blob SHA `2ef33d7f3f1c78f0f02248bdc8ae860244be0fe5` matches Pint's reported prefix. No assertions, test gates or application code changed. Earlier CI #1006 was cancelled. Exact final PR head CI and practical checks still pending; no merge or release.

PR [#94](https://github.com/Lolles1911/Clubarr-next/pull/94) is open. Initial [CI #1004](https://github.com/Lolles1911/Clubarr-next/actions/runs/48157414854) passed Larastan and Docker (2/6); PHP 8.3/8.4 failed JS translation coverage for `Mail log`, PostgreSQL 17/MariaDB 11 failed PHP translation coverage for `Your requested media is ready to watch.`. Existing translation tests reproduced the issues. Commit `0e23830a122045fb53bfc5d34d2b8999b51dd82e` adds the two Danish entries without changing tests or runtime behavior. JSON validity and preservation of all existing entries checked. [CI #1006](https://github.com/Lolles1911/Clubarr-next/actions/runs/48158328329) was in progress when checked. Recheck exact PR head after documentation changes; no local full suite or practical verification claimed. Merge/release remain pending.

## Verification checklist (completion pending)

- [ ] Exact PR head: full CI six jobs (PHP 8.3/8.4, Larastan, PostgreSQL 17, MariaDB 11, Docker update/restart).
- [ ] Regression files: tests/Feature/Admin/AlertsAndUpdatesTest.php (routing, history secrecy, duplicate accepted jobs, failed/skipped, mail template, redirect, cooldown), tests/Feature/Members/NotificationPreferencesTest.php (private inbox, actor-scoped reads, preference), tests/js/notification-center.test.mjs (sample preview, filters). Existing automation/member/mail/provider tests remain.
- [ ] Test responsive 390/430/820/1440, light/dark, keyboard focus, Danish/English, long text and filters; test existing admin alert and mail pages.
- [ ] Send test messages on staging Discord, ntfy, Telegram, Gotify, webhook, mail; test provider errors and retries without secrets in history. Member Discord and push are existing channels; verify opt-outs, security email unchanged. Confirm no cross-account read or body disclosure; check account deletion and retention.
- [ ] Test blank/explicit-empty routes and per-event routing, severity thresholds, optional repeat cooldown, disabled-channel skipped state, duplicate queue worker and provider failure. Test automation and membership notices in member inbox, request-ready with Plex/Jellyfin/Emby/Silo capabilities (unsupported states preserved), Seerr/direct Arr distinction.
- [ ] Backup beta45 /config and external DB, test additive migrations and retained settings, restart queues, rollback in separate staging copy. Verify pending jobs from prior version.
- [ ] Owner-approved merge, exact final main CI and separate release approval, v0.46.0-beta tag and AMD64/ARM64 image manifest verification. Do not mark published until confirmed.

Previous Automation Engine V2: all eight phases merged; main commit 7dea28c638174297ddf6b09e44f4c3d84d0d04db CI #955 (48154660375) succeeded, later #956 cancelled. Latest published release still v0.45.0-beta when checked. Owner wants Notification Center V2 included before beta 46; do not publish earlier main.
