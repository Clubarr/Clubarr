# Phase 8 progress

- Plan: [phase-8-access-security.md](phase-8-access-security.md). Rules: `CLAUDE.md`.
- Worktree `/data/Clubarr-next/.claude/worktrees/feature+advanced-access-security`, branch `feature/advanced-access-security` from `43e599d` (v0.35.0-beta). `vendor`/`node_modules` are real copies.
- Commands: `S=/tmp/claude-99/-data/212e9e5d-39cb-4a6a-94f1-df67e9dc87f8/scratchpad; PAO_DISABLE=1 PHPRC=$S/php $S/php/php artisan test`; Pint/Larastan the same way; `npm test`; `npm run build`.

## Done
- [x] Phase 7 verified merged (PR #15) and released (v0.35.0-beta); worktree; audit; plan (D1–D11).

- [x] M1 session facts: `SessionData` ip/deviceId/local/controlId (Jellyfin/Emby RemoteEndPoint/DeviceId/Id; Plex Player.address/machineIdentifier/local, Session.id), migration `2027_05_01_000100` (play_sessions ip/local/country/device_id/control_id, member_devices, geo_ranges), collector fills them + `MemberDevice` per member, driver contracts `ControlsSessions` (Jellyfin/Emby/Plex), `MessagesSessions` + `LimitsStreaming` (Jellyfin/Emby), `Security\Geo` (optional, local CSV via `clubarr:geo-import`, country centres), `clubarr:security-cleanup` (IP 30 d, devices 180 d, events 365 d), settings defaults. `SessionFactsTest` (5).

## In progress
- [ ] M2 policy engine.

## Remaining
M3 enforcer, M4 sharing detection, M5 security center backend + auth + integrations, M6 UI, docs, reviews, PR.

## Test results
| When | What | Result |
|---|---|---|
| M1 | full suite, Pint, Larastan | 554 passed; clean |

## Known problems / blockers
- `InsightsTest` large-history test has a 10 s wall-clock assertion that can fail when the machine is busy (passed alone and on rerun).

## Next step
M2: `access_policies` migration + model, `Security\PolicyEngine::effective(User, ?server)` (scopes global/server/group/membership/member, specificity > priority > newest, exemptions, admins skipped, explanation per rule), `PolicyEngine::violations(User, sessions)`. Tests for evaluation, priority and conflicts.
