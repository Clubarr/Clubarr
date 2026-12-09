# Integration Control Center V3 — beta 50 feedback

The owner reported stale global/per-server Arr observations, unused Tautulli, duplicate-looking Radarr cards, and apparently swapped global Sonarr/Radarr ports. Do not silently change configured addresses or assume a standard port proves provider identity.

## Implementation

- Show configured connections by default, including disabled ones; Show unused providers restores the catalogue. Add opens an editor for unused global URL/key providers or links to existing media, direct request and Discord setup. Edit and confirmed Remove are separate actions. Remove global API settings only or one direct Arr assignment; no remote media, accounts or services are deleted. Block removal of Tracearr when enabled servers depend on Tracearr-only, Seerr when explicitly selected as the shared request provider, and direct Arr when explicitly selected as a shared source from this page. Existing media removal and Discord/plugin lifecycle remain on their dedicated settings.
- Group enabled direct Arr rows only when provider, complete configured address and API credential match, not by hostname alone. Each assignment retains its own settings and removal. Global Coming Soon integrations remain separate. No keys or credential fingerprints in browser data.
- `clubarr:check-integrations` scheduled every five minutes in the background, separate from the existing media-server checks. Test now uses saved credentials and permission-scoped IDs; Test all services queues the command. Identical credentials are checked once per sweep; per-credential lock and cache, existing HTTP retry/cooldown policy. Discord checks the bot only; plugin probes stay manual. Test all services covers configured global and authorized direct Arr services, not media/plugin checks. The scheduler does not promise a hard five-minute completion deadline on slow endpoints.
- Sonarr/Radarr must report their expected appName via system/status on global and direct connection save and scheduled/manual probes. Tracearr uses its strict servers list. Probe status records semantic success/failure, latency and prior success separately from ambient transport observations. Until a probe exists, the existing last-call observation is shown; the original observation can be shared by same provider/origin. Healthy observations go stale after 15 minutes. A local cooldown does not invent a fresh remote failure. Transition events use existing notification routes (no first-observation alert).
- Visible page refreshes cache-only props every 30 seconds when not editing or confirming removal; manual refresh remains. No network calls from the overview GET. No migrations or dependencies.

## Verification (pending)

PHP regression cases: wrong provider, shared credential probe dedup, credential isolation, failure/recovery events, scoped manual probe, removal preserves other assignment, dependency guard, shared grouping. JS regression cases: configured-only visibility and grouping preserving identities. Existing provider fixtures now include appName. Run PHP 8.3/8.4, Pint, Larastan, frontend tests/build, MariaDB/PostgreSQL and Docker CI. Practical mobile/desktop browser, actual provider keys, slow/outage/cooldown and notification delivery tests remain outstanding. Check add/remove cancel and permission denial; verify two Radarr assignments with identical credentials group without merging their configurations. Correct actual Sonarr/Radarr URLs manually only if provider check rejects them. Do not publish beta 50 until exact CI and release approval.

## CI #1111 follow-up

Larastan and Docker passed; four PHP/database jobs failed on two old fixtures (874 passed, 2 failed per reported suite). Update the Tracearr successful fixture to return a string server_id and the missing-version Radarr fixture to identify Radarr without inventing a version. Explicit rejection tests cover malformed Tracearr identity and missing Arr appName. Keep strict production checks unchanged. Exact-head CI pending.

## Mobile editor follow-up

PR #108 merged at cfd2dbf after CI #1113 6/6. Owner reported Edit appeared to do nothing on mobile: inline form inserted above viewport, attempted focus on disabled service select. Move Add/Edit to native showModal dialog, retain existing settings and test/save, cancel clears entered key, modal height is viewport bounded. Structural JS regression checks modal wiring; real iPhone focus/keyboard, scroll restoration and validation feedback still require manual verification. No backend changes or release.
