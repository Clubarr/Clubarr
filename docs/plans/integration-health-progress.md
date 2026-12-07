# IMP-022 — Integration health cleanup

Branch: fix/integration-health-cleanup. Base: PR #34 merged as 0500b11. Implementation approved; merge and release require owner approval.

## Implementation and decisions

- [x] Fix disappearing active observations: renew the shared index TTL whenever an observation is written. Repair missing index membership even on a throttled successful call.
- [x] Serialize index mutations with the existing Laravel shared cache lock (30-second lease, up to 1-second acquisition wait). Keep recording best effort; health bookkeeping cannot fail a remote call.
- [x] Remove expired index entries, compact duplicate keys, and remove unconfigured recognized Seerr, Tracearr, Tautulli, Radarr, Sonarr and Discord observations through the existing hourly `clubarr:prune-cache` job. No new scheduler or service.
- [x] Remove old observations when global settings change or a media server / per-server Arr connection is removed or disabled, only if no enabled server or global configuration still uses that name/host. Do not remove historical audit events or analytics.
- [x] Preserve current manual forget permissions, confirmation and audit; remove the corresponding index reference as well.
- [x] Admin System Health uses last failure for failing services, also shows last success when available, and avoids a misleading HTTP null label for transport failures.
- [x] Database-cache regression tests: active index across TTL, scheduled pruning, changing/deleting global provider, shared Radarr, disabling servers, Discord removal, manual forget and subsequent observation.
- [x] Claude handoff, roadmap, changelog, previous PR #34 verified merge status.
- [ ] Verify CI, including MariaDB/PostgreSQL and Docker.
- [ ] Real multi-worker and browser validation.

## Compatibility and limitations

No database migration, new dependencies, permissions, routes or changes to the health JSON schema. Current keys retain their original case-insensitive service-name and hostname identity; different ports/paths on the same host are not distinguished. A known-provider probe not saved in configuration may disappear at the next hourly maintenance; unknown labels and Plex cloud observations expire after seven days instead of being guessed obsolete. A late observation from an in-flight call may reappear, and recognized obsolete providers are pruned on the next hourly run. Lock contention can drop best-effort observations; the previous status remains until a later call. Configured failures are not cleared just because they are old within the existing seven-day retention. Tests authored before implementation, but local RED/GREEN execution and load/visual QA unavailable; CI is the merge gate.
