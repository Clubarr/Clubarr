# Integration Engine — progress

Base main d59e216 (PR #37, CI #373 passed 6/6). Branch feature/integration-engine-foundation. Owner requested implementation. Merge and release require separate owner approval.

## Foundation (first slice)

- [x] Catalogue all ten built-in provider IDs in app/Integrations/IntegrationProvider.php and bridge the four media IDs to the existing ServerType enum.
- [x] Reuse the catalogue in global settings, admin connection testing and integration-health cleanup. IntegrationEngine centralizes global URL/key lookup for Seerr, Tracearr and Tautulli, and connection probes for those three plus Sonarr and Radarr. Existing setting keys, encrypted storage, API routes, and display order remain unchanged.
- [x] Existing ServerHttp retains its retry defaults, timeouts, redirect protection and health reporting for all current adapters. Add explicit retry opt-out for Tautulli termination (mutating GET).
- [x] Add five feature tests covering catalogue, credentials, probe routing/auth headers, Tautulli mutation and read retries.
- [ ] RED/GREEN and full CI verification: tests authored before implementation, but local Composer/dependencies unavailable; no test execution claimed. GitHub CI is the merge gate.

## Remaining work

- [ ] Consolidate Discord OAuth and remaining connection construction; existing Discord OAuth form POST and per-server Arr configuration remain separate. Existing media drivers are retained, not rewritten.
- [ ] Provider-aware rate limits, circuit breaker, typed failure classification and coverage for every provider.
- [ ] Inbound webhook contracts and polling fallback.
- [ ] Admin diagnostics, plugin extensibility, real-service checks, audit and release.

No schema/dependency change or new permissions. No live integrations contacted. No claim of production readiness or completed milestone.
