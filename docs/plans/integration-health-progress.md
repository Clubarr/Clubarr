# IMP-022 — Integration health cleanup

PR #35: fix/integration-health-cleanup. Base: PR #34 merged as 0500b11. Implementation approved; merge and release require owner approval.

## Implementation and decisions

- [x] Fix disappearing active observations: renew the shared index TTL whenever an observation is written. Repair missing index membership even on a throttled successful call.
- [x] Serialize index mutations with the existing Laravel shared cache lock (30-second lease, up to 1-second acquisition wait). Keep recording best effort; health bookkeeping cannot fail a remote call.
- [x] Remove expired index entries, compact duplicate keys, and remove unconfigured recognized Seerr, Tracearr, Tautulli, Radarr, Sonarr and Discord observations through the existing hourly `clubarr:prune-cache` job. No new scheduler or service.
- [x] Remove old observations when global settings change or a media server / per-server Arr connection is removed or disabled, only if no enabled server or global configuration still uses that name/normalized origin. Do not remove historical audit events or analytics.
- [x] Preserve current manual forget permissions, confirmation and audit; remove the corresponding index reference as well.
- [x] Admin System Health uses last failure for failing services, also shows last success when available, and avoids a misleading HTTP null label for transport failures.
- [x] Database-cache regression tests: active index across TTL, scheduled pruning, changing/deleting global provider, shared Radarr, disabling servers, Discord removal, manual forget and subsequent observation.
- [x] Claude handoff, roadmap, changelog, previous PR #34 verified merge status.
- [x] Verify CI, including MariaDB/PostgreSQL and Docker: PR run 349 and main run 350 both passed.
- [x] Separate same-name/same-host HTTP and HTTPS endpoints by effective port. Normalize default ports and host case; handle bracketed IPv6. Add an `endpoint` field to the existing health payload, retain `host` for older readers, and select exact endpoints in admin/manual forget. Host-only requests remain valid only when unambiguous. Old cache entries lack port provenance and are hidden then pruned; fresh observations repopulate them. No audit deletion.
- [x] Add real multi-process load harness: `php tests/Load/integration-health-load.php 6 20`, using Laravel's database cache/locks on a fresh isolated SQLite WAL database. Six PHP processes each record 20 distinct same-name/host ports with alternating success/failure, perform concurrent pruning and forget their own temporary endpoint. Fail on worker error, missing/wrong status, wrong index count or SQLite integrity error; report throughput and p95 recording latency. CI PHP 8.4 gates on this test.
- [x] Verify actual load-test execution and metrics in CI: 6 workers, 120/120 endpoints, 62.5 observations/s, p95 251.5 ms, no missing/wrong statuses, no failed workers, 120 index keys, integrity OK.
- [ ] Browser and Unraid production-load validation remain pending.

## CI follow-up

- Initial [run 341](https://github.com/Lolles1911/Clubarr-next/actions/runs/47949700681) passed PostgreSQL, MariaDB and Docker; PHP 8.3/8.4 failed one existing PosterCache test (634 passed) because pruning an empty health index unnecessarily loaded the settings cache. Larastan flagged redundant array_values on an already-list argument.
- Return early on an empty index; read configured endpoints lazily only for recognized provider entries, and remove redundant array_values. Added exact-port tests, load harness and CI step following owner request. Final run [349](https://github.com/Lolles1911/Clubarr-next/actions/runs/47951021531) passed 6/6; 639 PHP tests, 7701 assertions. Merged as 50346c21360145dab50ccc26c5f9a691bcd9a057; [main run 350](https://github.com/Lolles1911/Clubarr-next/actions/runs/47951562100) passed. v0.38.0-beta published 2026-12-08 00:18:50 UTC.

## Compatibility and limitations

No database migration, new dependencies, permissions or routes. Health schema 1 gains the additive endpoint field; old host is unchanged except normalization to lowercase. Different paths under the same protocol, name, hostname and port intentionally remain grouped because integration clients append API paths. Old host-only cache records cannot be attributed safely and will be repopulated on fresh calls. A known-provider probe not saved in configuration may disappear at the next hourly maintenance; unknown labels and Plex cloud observations expire after seven days instead of being guessed obsolete. A late observation from an in-flight call may reappear, and recognized obsolete providers are pruned on the next hourly run. Lock contention can drop best-effort observations; the previous status remains until a later call. Configured failures are not cleared just because they are old within the existing seven-day retention. Tests authored before implementation, but initial CI exposed regressions; follow-up CI is the merge gate. No production service is contacted by the load harness; production and visual QA remain outstanding.

## Phase 2 dashboard follow-up

CI #458 failed the existing six-worker harness with 118/120 endpoints, no failed workers and intact database. A lock timeout is a plausible explanation (record silently tolerated acquisition failure); add up to three one-second lock acquisition attempts with small randomized delay and targeted regression coverage. Keep the same cache/index format, lease, strict test expectations and best-effort semantics. The original run did not identify exact exception causes; verify via CI. Sustained contention or cache failure may still drop observations.
