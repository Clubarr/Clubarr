# Request Engine V2 — release verification

This is a release checklist, not a record of completed live tests. All eight merged slices passed their six-job PR gates (phase 8 PR #67, CI #631, merge c996b00); the exact main release commit must be verified before tagging. Use disposable test accounts and authorized test media. Do not exercise production mutations just to test a release.

## Automated coverage

| Area | Regression evidence | Remaining live check |
| --- | --- | --- |
| Control Center and Manager | RequestControlCenterTest, RequestManagerTest | Large history, filters, staff visibility and audit |
| Discovery and review | DiscoveryTest, discover.test.mjs, requestBuilder.test.mjs, requests.test.mjs | Posters, keyboard navigation, review changes, mobile |
| Direct submissions and recovery | DirectRequestsTest, RequestRecoveryTest | Concurrent workers, provider timeout after acceptance, quota/refund |
| Download and import | RequestDownloadTest, DirectRequestsTest | Real Radarr/Sonarr queue, partial season, import and playback |
| Policy and staff permissions | RequestPolicyTest, existing PermissionsTest | Group change, zero and unlimited quota, read-only staff |
| Webhook safety | InboundWebhookTest | Real authorized notification, repeated delivery and provider outage |

Required CI: PHP 8.3 and 8.4 (including Pint, Vue and JS checks as configured), Larastan, PostgreSQL 17, MariaDB 11, Docker smoke. CI uses fixtures and mocked providers; it is not proof of real provider compatibility or load capacity.

## Manual matrix — not yet executed

| Scenario | Expected result | Status |
| --- | --- | --- |
| Radarr movie, Sonarr selected missing episodes | Quote and review agree; one record per submission; server revalidates | Pending |
| Seerr movie and series | One unit per title; external approval not inferred | Pending |
| Plex, Jellyfin, Emby | Confirm playback only through authorized linked accounts and supported driver | Pending |
| Silo | Preserve existing capabilities; do not claim unsupported playback confirmation | Pending |
| Disabled/expired member, zero quota | No new submission; no widening of access | Pending |
| Group default vs individual override, unlimited quota | Show saved values and correct remaining units | Pending |
| Request-only staff, member-view staff, full admin, ordinary member | Restrict queue, member policy, audit and settings independently | Pending |
| Queue absent, malformed, provider offline, missing size | Explicit unknown/unavailable; no invented completion or percentage | Pending |
| Two simultaneous requests, replay and lock contention | No extra local record/quota use; recover on next scheduled check | Pending |
| Valid, duplicate, malformed and unauthorized webhook | Only validated hints can advance a check; no direct availability mutation | Pending |
| Expiry and partial fulfillment | Refund missing units only once; retain historical playback evidence | Pending |
| 390/820/1440 px, dark/light, Danish/English, keyboard | No clipped controls, focus/labels work, translations readable | Pending |
| Upgrade existing Unraid installation | Backup /config, verify image version, database, queue and scheduler after restart | Pending |

## Release gate

- [x] Phase 8 PR CI passes all six jobs and owner approves merge (PR #67, CI #631).
- [x] Release commit 663908b passes main CI #636 (6/6); outstanding live checks documented.
- [x] Owner-approved v0.43.0-beta published; tag resolves to 663908b. Never move an existing published tag.
- [x] Release workflow 48066111079 succeeded (configured amd64/arm64 build and push with smoke checks); tag verified.
- [ ] Independently inspect registry manifest and verify installed build version on a test host.
- [ ] Test upgrade on a disposable installation, preserving /config; verify queue and scheduler restart.
- [ ] Record real results, any deferred checks and limitations in CLAUDE.md and roadmap. Do not promote to stable until outstanding real integration and concurrency checks have been addressed.

Seerr exactly-once delivery is not guaranteed if the provider accepts a request before the local save fails. Sonarr download observations are series-wide, bounded to the first 100 queue records, and are not episode-specific download progress. Historical playback does not prove current access. No beta is published by this checklist.
