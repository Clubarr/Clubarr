# Media Server Engine V2 — pre-beta verification

Status: phases 1–7 merged, phase 8 CI pending. This is a checklist, not evidence that the manual steps have been executed. Use a disposable staging installation and test users/media; never test destructive flows on real members. Do not copy tokens or claim links into issue reports.

## Automated gate

- [ ] Verify phase 8 PR head: all six jobs green (PHP 8.3, PHP 8.4, Larastan, MariaDB 11, PostgreSQL 17, Docker build/update/stop/restart).
- [ ] Merge only that verified head, then verify main CI. Run `php artisan test`, `vendor/bin/pint --test`, `vendor/bin/phpstan`, `npm test`, `npm run build` on a full checkout if reproducing locally.

## Provider matrix (record server version, test date, observed result)

| Scenario | Plex | Jellyfin | Emby | Silo |
|---|---|---|---|---|
| New connection + wrong credentials, retry, edit | Pending | Pending | Pending | Pending |
| Library-only sync / missing reference | Pending | Pending | Pending | Pending |
| Import existing test user | Pending | Pending | Pending | Pending |
| Invitation and existing account access | Pending share | Pending create | Pending create | Pending claim |
| Live playback / pause / transcode where reported | Pending | Pending | Pending | Verify unavailable |

## Cross-phase checks

- [ ] Back up the staging DB and config/key; upgrade from current beta and verify existing members, invitations, settings, server IDs and encrypted credentials persist. Restore backup to a separate disposable instance and verify sign-in.
- [ ] Control Center: empty, enabled, disabled, failed, unmeasured and stale servers; seats/held seats; filters; server dashboard links. No remote HTTP from cached lists.
- [ ] Wizard: all four provider types; valid/invalid URL and credentials, stale test after edits, Plex sign-in cancellation/return; check save independently revalidates; no credential in rendered page or JSON.
- [ ] Users: search/filter/pagination, pending activation and member eligibility; remote scan failure differs from zero; selection cap and stale selection; explicit import review; links shown once; duplicate/admin account rejected. Disable a server and confirm scans/sync/import/cleanup are refused; connection editing/testing remains possible.
- [ ] Libraries: known-all vs restricted vs unknown, missing IDs, invitation/template references, disabled server; library-only sync does not trigger user sync; check full sync on a healthy server. Empty catalogue preserves existing rows; same nonempty missing set after >=60 seconds permits removal; recovered catalogue clears candidate. Existing access selections unchanged.
- [ ] Live Activity: server-scoped link, provider filter, two simultaneous clients, pause/resume, unknown fields, partial bandwidth, no activity vs unavailable, failed collector and expired snapshot, hidden-tab polling/return. Silo is unsupported, not zero. Verify health/control center agree with fresh observation. No CPU/RAM/GPU claims from playback data.
- [ ] Recovery: temporarily disconnect one provider; observe failure while other providers continue; restore and confirm next scheduled sync; run competing sync actions and confirm per-server lock. Test pending activation failure and mass missing guard. Document duration and data size; lease is 900s, unrelated member/admin actions are not locked.
- [ ] Permission matrix: full admin, operator, server-only custom staff, member-view-only, invitation-only, moderator, ordinary member and unauthenticated. Verify server routes, member/invitation reference visibility and direct requests, live permission, no secrets/IP/claim links in new read-only projections. Test cleanup only against a disposable unlinked test user with explicit confirmation.
- [ ] Desktop and mobile: keyboard navigation, focus, form errors, narrow viewport, light/dark, Danish/English Insights; test actual browser rather than SSR alone.

## Publish beta

- [ ] Record all untested cases and any failures; no stable release claim based solely on CI.
- [ ] Choose next unused semantic beta tag after checking latest releases. Target verified main SHA, never feature branch. Mark pre-release; review notes and changelog.
- [ ] Verify release Docker workflow and image tags/architectures. Upgrade staging Unraid container without changing appdata or config mapping. Check image version, logs, health and restart; test four provider connections as available.
- [ ] If regression occurs, stop using new image; restore prior image and compatible backup if needed. Never move a published tag.

## Known limitations

Silo has no live session API. Current metrics are cached provider observations, not host utilization. Whole-batch import and remote actions are not globally atomic. A valid but incomplete provider list and external concurrent actions remain possible; all-empty existing library catalogue requires investigation. Practical provider, load and browser checks are not yet executed.
