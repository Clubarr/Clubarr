# Integration Engine — progress

Base main d59e216 (PR #37, CI #373 passed 6/6). Branch feature/integration-engine-foundation. Owner requested implementation. Merge and release require separate owner approval.

## Foundation (first slice)

- [x] Catalogue all ten built-in provider IDs in app/Integrations/IntegrationProvider.php and bridge the four media IDs to the existing ServerType enum.
- [x] Reuse the catalogue in global settings, admin connection testing and integration-health cleanup. IntegrationEngine centralizes global URL/key lookup for Seerr, Tracearr and Tautulli, and connection probes for those three plus Sonarr and Radarr. Existing setting keys, encrypted storage, API routes, and display order remain unchanged.
- [x] Existing ServerHttp retains its retry defaults, timeouts, redirect protection and health reporting for all current adapters. Add explicit retry opt-out for Tautulli termination (mutating GET).
- [x] Add five feature tests covering catalogue, credentials, probe routing/auth headers, Tautulli mutation and read retries.
- [x] PR #38 CI [379](https://github.com/Lolles1911/Clubarr-next/actions/runs/47963441273) passed 6/6 after fixing controller indentation. Owner-approved merge 38abb7b. Local RED not run; release not verified.

## Resilience (second slice)

- [x] Opt-in shared read circuit in ReadResilience, applied by ServerHttp to safe GET/HEAD calls. Default off to preserve deployed behaviour; enable using CLUBARR_INTEGRATION_RESILIENCE=true.
- [x] Three failed logical reads (including transport errors, 408 and 5xx) open a 30-second cooldown; one recovery probe at expiry, no retries during probe. Failed recovery doubles cooldown up to 300 seconds. Real reachable responses clear outage streak; auth and 404 do not open a circuit.
- [x] Respect HTTP 429 and 503 with valid Retry-After (seconds or HTTP-date, bounded to 1–300 seconds, cooldown minimum 30). Do not sleep or retry when these signal a cooldown. Otherwise retain current bounded read retries. Local IntegrationUnavailable is a MediaServerException with no invented HTTP status.
- [x] Shared cache locks serialize state changes, not network calls; generation guards ignore stale results, probe lease allows recovery after a dead worker. Key hashes service name, scheme, host, port and base path; no credentials stored. Cache failures fail open. No schema or extra service.
- [x] Eight regression cases authored first: threshold, recovery, failed probe backoff, rate limit/port isolation, mutation bypass, auth/404, disabled compatibility, failure reset and single probe. Test execution pending.
- [x] PR #39 CI [383](https://github.com/Lolles1911/Clubarr-next/actions/runs/47965231843) passed 6/6; owner-approved merge 9324c3b.
- [ ] Real multi-process resilience load, production integration smoke checks and admin diagnostics.

### Scope limits

Reactive read cooldowns, not provider-specific request-per-second quotas. Shared endpoint identity intentionally groups credentials using the same name/base. Discord OAuth form POST and other clients outside ServerHttp are unchanged. Mutation attempts and security actions still reach the remote service and report actual failure; never silently skip them. State is bounded by cache TTL; a cache outage or lock timeout falls back to normal reads. No local full suite (Composer/vendor unavailable).

## Contracts (third slice)

Base main 9324c3b, branch feature/integration-contracts. Owner requested implementation. Merge and release require separate approval.

- [x] Shared IntegrationProbeResult carries provider, name, optional version and optional library count, never credentials. IntegrationEngine now exposes the existing media, global API and Discord bot probes with that result.
- [x] Existing media server admin test and Discord bot test use the engine; preserve permissions, response fields, driver instances and existing settings save behavior. Global tests continue to use existing endpoint/authentication behavior. Missing or unknown global version is null. Tracearr and Silo do not invent versions. Discord bot test does not verify OAuth or role permissions.
- [x] IntegrationProvider exposes stable adapter feature identifiers. Media features derive from existing driver interfaces, and other features reflect current adapters. This is capability metadata, not a grant of rights or evidence of remote support.
- [x] Contract fixtures authored before implementation: successful read-only probe and credential rejection for every built-in provider (20 parameterized cases), optional media library count, capability differences, and missing version (3 additional cases). Existing feature tests remain the mutation and access-safety gate.
- [x] PR #40 CI [387](https://github.com/Lolles1911/Clubarr-next/actions/runs/47966347565) passed 6/6; owner-approved merge f5e7b47.
- [ ] Live provider verification, local RED/GREEN (Composer/vendor unavailable here), and broader malformed response, redaction and concurrency contracts.

No changes to schema, dependencies, permissions, remote mutation APIs or resilience defaults. Provider-specific authentication formats retained (Tautulli requires query key). No production traffic sent. Existing adapters do not uniformly validate malformed success payloads, and this slice does not change those semantics.

## Control Center (fourth slice)

Base main f5e7b47; branch feature/integration-control-center. Owner approved implementation, not merge/release.

- [x] Existing /admin/connections and /admin/integrations show one read-only inventory for all ten provider types (media rows require SERVERS as well as INTEGRATIONS). Configured media and per-server Arr connections have stable row IDs, separate ports and explicit disabled/unconfigured/unknown/healthy/stale/failing states.
- [x] Use existing IntegrationHealth observations, normalized origin, last success/failure, last failure HTTP code and sampled logical HTTP duration measured by ServerHttp (including retries). No raw remote error text, keys, query strings or URL paths in the new diagnostic payload.
- [x] Read-only circuit diagnostics expose disabled/closed/cooldown-or-recovery-lease/recovery-due/unknown, failure count and remaining seconds. No forced reset or bypass. Global Arr displays separate probe and API circuit snapshots.
- [x] Existing admin PageHeader, Panel, StatusBadge and Notice; searchable and filterable cards, count filters, capability disclosures, refresh of cached status only, and links to existing settings/probe forms. Existing routes, permissions and form payloads retained.
- [x] Six feature cases authored first: empty inventory/no network, port and stale/disabled distinction, per-server Arr, actual duration/cooldown, limited staff and member denial.
- [x] PR #41 CI [391](https://github.com/Lolles1911/Clubarr-next/actions/runs/47967337957) passed 6/6; owner-approved merge dab52a8.
- [ ] Real-browser checks; no local Laravel/Vue dependencies available here.

Scope: this is cached diagnostic status, not uptime monitoring; healthy observations older than 15 minutes are marked stale. Health uses existing name+origin grouping, so separate paths or duplicate credentials can share health; circuits use the existing base-path identity. Plex cloud health is still in System Health; Discord bot/OAuth permissions are not inferred. Durations are sampled logical call times, not an RTT distribution. Latest failure time/code only, not a full historical timeline. Existing tests/links are the recovery workflow, not an automatic mutation or force-probe. No new schedule, dependency, DB migration or route.

## Webhook Engine (fifth slice)

Base main dab52a8, branch feature/integration-webhook-engine. Owner approved implementation, not merge/release.

- [x] Native Seerr, Sonarr and Radarr POST receivers; dedicated opt-in environment secrets, constant-time Authorization comparison, HTTP throttle 30/min per IP, 64 KiB application payload limit, depth limit, JSON object and event allowlists. No untrusted identifiers except positive bounded Arr title ID, no arbitrary URL, member or actor.
- [x] Provider test notifications return success without queueing. Identical authenticated body within five minutes is deduplicated via atomic cache add; cache/dispatch failures return 503. Queue contains only provider, allowed event and optional title ID.
- [x] Arr import (Download) notifications bring forward at most 25 matching existing processing/partial checks per event under the same per-request lock as the scheduler. No new request, no forced availability, no access action, no direct remote call. The scheduled checker verifies real availability; polling stays unchanged. Provider-wide signals can match multiple configured instances by title ID; each subsequent check uses its own stored connection.
- [x] A distinct integration.webhook_received event passes through existing audit and Automation Engine with no external subject or actor. Only existing owner-configured workflows act. Existing outbound webhooks and Discord signed interactions retained.
- [x] Nine feature tests authored first for configuration/auth, test notifications, bounds, allowlists, dedup/secret exclusion, event bus and request hints.
- [x] PR #42 CI [395](https://github.com/Lolles1911/Clubarr-next/actions/runs/47968724499) passed 6/6; owner-approved merge e59e343.
- [ ] Live-provider verification, local RED/GREEN (Composer/vendor unavailable here), durable delivery/replay protection and authenticated provider-specific playback events.

Scope: this initial receiver supports three of ten providers; others continue polling or existing Discord handling. Bearer auth is not an HMAC signature; duplicate suppression is finite, not indefinite replay protection. Shared cache required for cross-worker suppression. Per-provider secret, not per-instance authentication. No raw payload storage, webhook history UI, new dependencies or schema. Queue processing is best effort; missed events fall back to polling. See docs/inbound-webhooks.md.

## Integration SDK (sixth slice)

Base main e59e343; branch feature/integration-sdk. Owner approved implementation, not merge/release.

- [x] New additive SDK 1 IntegrationAdapter descriptor and Extensions::integration registration; requires declared integrations and http permissions, typed text address/secret credential fields, bounded names/capabilities and fixed relative probe path. Namespace plugin:<vendor>/<name>:<key> prevents built-in collisions; duplicate registration rejected and existing PluginBoot failure/disable cleanup reused.
- [x] PluginIntegrations resolves current enabled extension registrations and encrypted configuration, hides all in recovery mode; PluginIntegrationConnection uses ServerHttp with bearer or X-Api-Key, shared retries/health/circuit state. Probe is transport-level GET only, not a proof of remote features.
- [x] Plugin cards in the existing Control Center, no live requests during render; settings link and explicit throttled POST connection probe require both INTEGRATIONS and PLUGINS. No raw error or credential in new responses, plugin IDs visible only to authorized staff. Keep original media type enum and account/access rules.
- [x] Seven regression tests authored first covering real plugin installation, shared transport, health, configuration, permissions, duplicates/path validation, disable/recovery and admin probe error redaction. Docs and manifest schema updated.
- [x] PR #43 CI [401](https://github.com/Lolles1911/Clubarr-next/actions/runs/47970323247) passed 6/6 after fixing Pint and Larastan; owner-approved merge ad60811.
- [ ] Browser/live-service checks and local RED/GREEN (Composer/vendor unavailable here).

Scope: third-party external API connections, not replacement media-server drivers or plugin-defined account provisioning. Trusted PHP runs with full application rights; registration permission is not a sandbox. Plugin authors choose the fixed read-only endpoint and are responsible for API-specific response semantics and for never retrying state-changing GETs. No new DB migration, dependency or mandatory service. No generic third-party webhook receiver. Plugin capabilities are declared metadata, not verified permissions.

## Release correction

- v0.40.0-beta was published from feature/member-navigation-settings at b02c71b, not main ad60811; Docker image workflow #44 succeeded but this tag does not contain the new SDK. Do not rewrite the tag.
- The previous Docker build only labeled VERSION; Laravel config always returned 0.35.0-beta. On fix/docker-release-version the build stamps the normalized release tag outside /config and the shared container smoke test asserts the running cached app version matches the image label and survives restart. CI version is a deliberately distinct semantic tag. Non-release/source fallback is preserved. No new schema or dependency.
- Owner approved correction and a new patch beta. PR #44 CI #403 passed 6/6 and merged 4ab7439. After merge publish v0.40.1-beta from verified main, wait for Docker publishing to succeed, then update Unraid without deleting /config. Live deployment has not been verified.

## Control Center V2 (mobile follow-up)

Owner reported horizontal overflow in the deployed integration cards and requested V2. Branch feature/integration-control-center-v2 from 4ab7439.

- Responsive two-column stat grid, bounded cards and wrapping long endpoint/status text; compact summaries with expandable diagnostics; explanatory disclosure. Separate failed calls from stale/unobserved status. No global layout overrides.
- Full-admin-only inbound webhook tab: environment compatibility (default), encrypted managed secret/rotation, explicit disable even with environment token. No secret in Inertia props or audit metadata; existing token field is excluded from session flash. Existing auth, allowlist, queue and polling remain unchanged. Configuration is per provider, not per instance.
- Recent 30 processed inbound events from existing audit log. No raw payload or delivery/rejection/test log, no time series. UI status refresh remains cached, not a remote ping.
- Five backend feature tests and two JS cases authored before code. PR #45 CI #408 passed 6/6 and merged b00c391. Real mobile/browser verification pending. No new dependency or migration.

## Remaining work

- [ ] Consolidate Discord OAuth and remaining connection construction; existing Discord OAuth form POST and per-server Arr configuration remain separate. Existing media drivers are retained, not rewritten.
- [ ] Provider-specific quotas, comprehensive failure classification, malformed response and mutation contract coverage; initial read circuit and all ten connection/auth fixtures implemented. Contracts CI passed; broader coverage pending.
- [ ] Broader inbound provider contracts, per-instance credentials, durable delivery/replay protection and verified polling reduction; initial Seerr/Sonarr/Radarr receivers merged with green CI.
- [ ] Browser/production diagnostics verification, historical metrics if needed, actual plugin media-server driver support and isolation research, real-service checks, final audit and owner-approved beta release.

No schema/dependency change or new permissions. No live integrations contacted. No claim of production readiness or completed milestone.
