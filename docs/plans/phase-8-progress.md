# Phase 8 progress

- Plan: [phase-8-access-security.md](phase-8-access-security.md). Rules: `CLAUDE.md`.
- Worktree `/data/Clubarr-next/.claude/worktrees/feature+advanced-access-security`, branch `feature/advanced-access-security` from `43e599d` (v0.35.0-beta). `vendor`/`node_modules` are real copies.
- Commands: `S=/tmp/claude-99/-data/212e9e5d-39cb-4a6a-94f1-df67e9dc87f8/scratchpad; PAO_DISABLE=1 PHPRC=$S/php $S/php/php artisan test`; Pint/Larastan the same way; `npm test`; `npm run build`.

## Done
- [x] Phase 7 verified merged (PR #15) and released (v0.35.0-beta); worktree; audit; plan (D1–D11).

- [x] M1 session facts: `SessionData` ip/deviceId/local/controlId (Jellyfin/Emby RemoteEndPoint/DeviceId/Id; Plex Player.address/machineIdentifier/local, Session.id), migration `2027_05_01_000100` (play_sessions ip/local/country/device_id/control_id, member_devices, geo_ranges), collector fills them + `MemberDevice` per member, driver contracts `ControlsSessions` (Jellyfin/Emby/Plex), `MessagesSessions` + `LimitsStreaming` (Jellyfin/Emby), `Security\Geo` (optional, local CSV via `clubarr:geo-import`, country centres), `clubarr:security-cleanup` (IP 30 d, devices 180 d, events 365 d), settings defaults. `SessionFactsTest` (5).

- [x] M2 policy engine: migration `2027_05_01_000200` (access_policies, security_events, enforcement_actions), models, `Security\Rules` (catalogue, clean/validate, enforcement per server type: server/stop/monitor), `Security\Network` (CIDR, household /24 /48, masking), `Security\PolicyEngine` (effective rules with specificity > priority > newest, exemptions, admins skipped; violations: streams/transcodes (global and per-server), devices, servers, libraries, IP allow/deny (LAN never breaks allow), countries, hours (over midnight), Direct Stream/transcode, height, bitrate, plugin rules). SDK: `accessRule`, `riskRule`, `enforcementAction`, `onSecurityEvent`, `securityWidget` (permission `security`). `PolicyEngineTest` (9).

- [x] M3 enforcer: `Security\Enforcer` (events with fingerprint and episodes, grace, cooldown (skipped steps don't count), 30-day ladder, monitor/dry-run rows, sanctions need `security_auto_sanctions` + policy `allow_sanctions` + approval unless off, >5 members held + `security.sweep_held`, one suspension a day, admins/exempt never; actions record, warn_member (MemberRequests::tell + on-screen message), notify_admins, stop_stream (ControlsSessions, otherwise "watched only"), suspend (MemberAdmin::disable, sign out web sessions, auto reactivation unless re-disabled by hand), revoke, require_approval, plugin actions; blocked devices stopped), `clubarr:enforce-policies` every minute, `Security\StreamingLimits` (push transcode/remux/bitrate to Jellyfin/Emby only from enforcing policies, only the rules set), audit events as workflow triggers + webhook events, admin alert group "security". `EnforcerTest` (10). BackupsTest's empty-database test now starts from an empty file (db:wipe's in-place clearing corrupted SQLite with more tables).

- [x] M4 sharing detection: `Security\SharingDetector` + hourly `clubarr:detect-sharing`: concurrent plays from different public networks, many networks (7 d), many untrusted devices (30 d), country changes and impossible travel (geo; ≥1,000 km and >900 km/h), unusual activity vs the member's own 3-week normal, repeated violations, plugin risk rules; thresholds in `security_sharing`; score 0–100 with explanations, cached per member; a case only at the threshold with ≥2 signals; never sanctions. `SharingDetectionTest` (7, incl. household/LAN, one VPN blip, mobile data, trusted devices, neighbour countries).
- [x] Security review fix: suspensions are reversible only when the enforcer itself disabled the member; reactivation skips any later disable (compared by audit id); disabled members are not evaluated. `EnforcerTest` (+1).

## In progress
- [ ] M5 security center backend, devices/sessions, auth review, privacy export.

## Remaining
M6 UI, docs, reviews, PR.

## Test results
| When | What | Result |
|---|---|---|
| M1 | full suite, Pint, Larastan | 554 passed; clean |
| M2–M3 | full suite, Pint, Larastan | 573 passed; clean |

## Known problems / blockers
- `InsightsTest` large-history test has a 10 s wall-clock assertion that can fail when the machine is busy (passed alone and on rerun).

## Next step
M5: `Permission::SECURITY`; controllers: Security Center (KPIs, events filter/search/ack/resolve/dismiss, approve/decline held actions, manual suspend/revoke/stop, enforcement history), policies CRUD (+ enforcement matrix, apply limits), member security profile (effective rules, risk, devices, web sessions, events), devices (trust/block/forget), web sessions revoke; member side: own devices + sessions; settings (geo, retention, sanctions switch, sharing thresholds, mask IPs); failed sign-ins as events; member data export adds devices/sessions/events; routes + MAP.
