# Phase 8: Advanced Access & Security

Branch `feature/advanced-access-security` from `main` at v0.35.0-beta
(`43e599d`). Phase 7 has been verified as merged (PR #15, CI green) and
released. Progress: [phase-8-progress.md](phase-8-progress.md). Rules:
`CLAUDE.md`.

## Audit (what exists)

- **Sessions (Phase 6).**
  - `ActivityCollector` reads `ReadsSessions` (Jellyfin, Emby, Plex) every
    minute into `play_sessions`.
  - Each row keeps the client, device, platform, decision, height and
    bitrate.
  - There is **no IP, no device id and no stop handle**. Silo has no
    sessions API (history only).
- **Stream limits.**
  - `users.max_streams` and `member_groups.max_streams` exist.
  - They are enforced only through Tracearr (`Watching::enforceLimits`,
    audit `stream.limit`).
- **Suspension.**
  - `MemberAdmin::disable/enable` and `AccessManager` disable and enable a
    member's server users; family users follow.
  - The Phase 5 actions `DisableMember`, `EnableMember` and `EndAccess`
    use them.
- **Notifying.**
  - Members: `MemberRequests::tell` by mail, Discord or push, as each member
    chose.
  - Admins: `AdminAlerts` channels, from the audit log.
  - Workflows: triggers from audit events (`EventTrigger::EVENTS`).
  - Webhooks (Phase 7): fed from the same audit events.
- **Portal sign-in.**
  - `LoginGuard`: 10 failures lock an account for 15 min, with throttles.
  - `KnownDevice`: remembered browsers, and a new-device notice.
  - Two-factor for admins; database sessions (`sessions.user_id`).
  - `AdminRole` permissions; `RequireAdminTwoFactor`.
- **Groups and memberships.**
  - `member_groups` (`max_streams`, `no_end`, …).
  - There is no stored membership type.
- **Plugins (Phase 7).** SDK 1 extension points, with
  `plugins.manage` for full admins.

## Decisions

- **D1 Session facts.**
  - `SessionData` and `play_sessions` gain `ip`, `device_id`, `local`
    (LAN) and `control_id`, a handle to stop or message that one playback.
    `country` is added only when geolocation is on.
  - Where the facts come from: Jellyfin/Emby `RemoteEndPoint`,
    `DeviceId` and the session `Id`; Plex `Player.address`,
    `Player.machineIdentifier`, `Player.local` and `Session.id`.
- **D2 Media devices.**
  - `member_devices` (user, server, device key, name, client, platform,
    first/last seen, last IP, trusted, blocked) is filled by the collector.
  - Portal browsers stay in `KnownDevice`; the pages show both.
- **D3 Geolocation is optional and local.**
  - It is off by default.
  - The admin imports a free IP-to-country CSV (DB-IP Lite or IP2Location
    LITE) into `geo_ranges` with `clubarr:geo-import`. Nothing is sent
    anywhere.
  - Country only. Impossible travel uses country centroids, with generous
    thresholds and a stated imprecision.
- **D4 Policies.**
  - The `access_policies` table holds:
    - name, `enabled`, mode (`monitor`, the default, or `enforce`),
      `dry_run`;
    - scope: `global`, `server`, `group`, `membership` (`timed` or
      `unlimited`, derived from the access end date, since no type is
      stored) or `member`;
    - `priority` and `rules`;
    - `actions`: the progressive ladder, grace, cooldown, suspend hours;
    - `exempt_user_ids`.
  - Rules:
    - `max_streams`, `max_transcodes`, `max_devices`;
    - `servers` and `libraries` allowed;
    - `ip_allow` and `ip_deny` (CIDR), `countries_allow` and
      `countries_deny`;
    - `hours` (days, from, to);
    - `direct_stream` and `transcode` allowed (both off means Direct Play
      only), `max_height`, `max_bitrate_kbps`.
  - Effective rules per member: the most specific scope wins per rule
    (member > membership > group > server > global), then the higher
    priority, then the newer policy.
  - Exemptions skip a policy for a member. Admins are never evaluated.
  - `PolicyEngine::effective()` explains which policy set each rule.
- **D5 Enforcement capabilities, honest per integration.**

  | Rule or action | Enforced directly | Otherwise |
  |---|---|---|
  | Stop a stream | Jellyfin and Emby (`/Sessions/{id}/Playing/Stop`); Plex with Plex Pass (`/status/sessions/terminate`); Tracearr | Monitor |
  | Message on screen | Jellyfin and Emby | — |
  | Transcode, remux and bitrate limit | Jellyfin and Emby user policy (opt-in push) | Plex and Silo: monitor and stop |
  | Suspend or revoke | Every server through `MemberAdmin`/`AccessManager` | — |
  | Libraries and servers | Existing `ChangesLibraries` | Monitor |
  | Silo | No sessions API | Policies are monitored from history only |

  The UI marks every rule as "enforced" or "monitored only" per server
  type.
- **D6 Enforcer.**
  - Violations become `security_events`, deduplicated by fingerprint.
  - Each policy has grace minutes (the violation must persist) and a
    cooldown per member and policy.
  - Progressive ladder: violation count in 30 days maps to a step.
  - Actions: record, warn member, notify admins, stop stream, suspend
    (with automatic reactivation), revoke, require approval.
  - Monitor mode and dry-run record what would happen.
  - Suspend and revoke also need the global switch
    `security_auto_sanctions` and the policy's own `allow_sanctions`.
  - Safeguards:
    - never act on admins or exempt members;
    - at most one suspension per member a day;
    - a run that would sanction more than 5 members is held as a whole and
      the admins are alerted.
  - Every step goes in `enforcement_actions` and the audit log, which
    feeds workflows, webhooks and admin alerts.
- **D7 Sharing detection** (rule-based, hourly, `play_sessions` over 30
  days).
  - Signals with weights and thresholds (settings):
    - concurrent streams from different public networks (/24 or /48);
    - many networks in 7 days;
    - many devices in 30 days (trusted devices are not counted);
    - frequent country changes (geo);
    - impossible travel (geo);
    - activity far above the member's own normal;
    - repeated violations.
  - LAN and same-network streams don't count.
  - The score is 0–100 with an explanation per signal. A sharing event
    opens only at the threshold **and** with 2 or more signals. It is a
    suspicion for review and never sanctions by itself, unless the admin
    explicitly turns that on.
- **D8 Security Center.**
  - Events, with filters, search, acknowledge, resolve and dismiss, and
    approving held actions.
  - KPIs: open events, violations, suspects, suspended members, unknown
    devices, failed sign-ins, active sessions.
  - Enforcement history and a member security profile.
  - Policy CRUD, and devices and sessions per member.
  - New permission `security.manage` (full admins); IPs are masked unless
    the viewer has it.
- **D9 Auth hardening (no new auth system).**
  - Web session list and revocation for admins (any member) and members
    (their own).
  - "Sign out everywhere" when a member is suspended or revoked.
  - Failed sign-ins appear as security events.
  - The review covers roles, API tokens and plugin permissions.
- **D10 Privacy.**
  - Settings for IP retention (default 30 days; IPs are then cleared from
    sessions and devices), device history (180) and security events (365).
  - Daily clean-up, with geolocation off by default.
  - Member data export gains devices, sessions and security events;
    deleting a member cascades.
  - `docs/security.md` documents what is collected.
- **D11 Extensibility.**
  - SDK 1 gains `accessRule`, `riskRule`, `enforcementAction` and
    `securityWidget`.
  - Security audit events (`security.event_opened`,
    `security.sanction_applied`, `security.sharing_suspected`, …) become
    workflow triggers and webhook events.
  - Admins are notified through the existing alert channels (new group
    "security").

## Milestones

1. Session facts, devices, geo import, retention.
2. Policy engine and the effective-rules view.
3. Enforcer, the driver stop/message/limits, suspension and reactivation.
4. Sharing detection and risk scores.
5. Security Center backend, device and session management, auth review,
   workflows, alerts, SDK.
6. UI (one Sonnet subagent), Playwright, docs, audit, reviews, PR (no
   merge).
