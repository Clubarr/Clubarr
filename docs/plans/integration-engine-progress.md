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
- [ ] CI, real multi-process load, production integration smoke checks and admin diagnostics.

### Scope limits

Reactive read cooldowns, not provider-specific request-per-second quotas. Shared endpoint identity intentionally groups credentials using the same name/base. Discord OAuth form POST and other clients outside ServerHttp are unchanged. Mutation attempts and security actions still reach the remote service and report actual failure; never silently skip them. State is bounded by cache TTL; a cache outage or lock timeout falls back to normal reads. No local full suite (Composer/vendor unavailable).

## Remaining work

- [ ] Consolidate Discord OAuth and remaining connection construction; existing Discord OAuth form POST and per-server Arr configuration remain separate. Existing media drivers are retained, not rewritten.
- [ ] Provider-specific quotas, comprehensive failure classification and provider contract tests; initial read circuit and reactive cooldown implemented, verification pending.
- [ ] Inbound webhook contracts and polling fallback.
- [ ] Admin diagnostics, plugin extensibility, real-service checks, audit and release.

No schema/dependency change or new permissions. No live integrations contacted. No claim of production readiness or completed milestone.
