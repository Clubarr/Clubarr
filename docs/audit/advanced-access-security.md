# Advanced Access & Security (Phase 8)

Branch `feature/advanced-access-security`, December 2026, on `main` after
v0.35.0-beta (`43e599d`). Plan: [phase-8-access-security.md](../plans/phase-8-access-security.md);
status: [phase-8-progress.md](../plans/phase-8-progress.md). What is
collected and the safeguards are in [docs/security.md](../security.md).

Checks on this branch:
- PHPUnit (SQLite locally; PostgreSQL 17 and MariaDB 11 in CI), Pint,
  Larastan level 6, `npm test` (71) and the Vue build.
- A browser check: the 5 admin security pages at 1440 light, 1440 dark,
  820 light and 390 dark, plus the member page, with no console errors and
  no sideways scroll.
- An upgrade from the v0.35 schema with existing plays, and a rollback and
  re-run of the new migrations.
- An automated security review of each commit, and a final review.

## What was built

- **Session facts** (`SessionData`, `play_sessions`).
  - Each playback now records the IP and whether it is LAN, the device id,
    and a control id.
  - The fields come from Jellyfin/Emby `RemoteEndPoint`, `DeviceId` and the
    session `Id`, and from Plex `Player.address`, `machineIdentifier`,
    `local` and `Session.id`.
  - `member_devices` holds each member's media devices.
- **Driver capabilities, only where the API allows it.**
  - `ControlsSessions` (stop one playback): Jellyfin, Emby and Plex. Plex
    needs Plex Pass.
  - `MessagesSessions` (show a message on screen): Jellyfin and Emby.
  - `LimitsStreaming` (the server refuses transcoding, Direct Stream or a
    high bitrate, set per user): Jellyfin and Emby.
  - Silo has no sessions API.
- **Access policies** (`access_policies`, `Security\PolicyEngine`).
  - Scopes: global, server, group, membership (with or without an end
    date) and member.
  - The most specific policy wins each rule, then priority, then the newer
    policy. Exemptions apply, and admins are never evaluated.
  - Rules:
    - streams and transcodes at once (overall, or per server under that
      server's own policy) and devices in 30 days;
    - allowed servers and libraries;
    - IP allow/deny lists (a LAN play never breaks an allow list) and
      country allow/deny lists;
    - allowed times, including across midnight;
    - whether Direct Stream and transcoding are allowed, and the highest
      resolution and bitrate;
    - rules added by plugins.
  - Each rule is labelled per server type: enforced by the server,
    stopped by Clubarr, or monitored only.
- **Enforcement** (`Security\Enforcer`, `clubarr:enforce-policies` every
  minute).
  - Events are deduplicated, with a count of separate episodes.
  - Each policy has a grace period, a cooldown and a 30-day ladder.
  - Actions:
    - record;
    - warn the member, through their own channels plus an on-screen
      message;
    - notify the admins through the alert channels;
    - stop the stream;
    - suspend, with automatic reactivation;
    - revoke;
    - ask for review;
    - actions added by plugins.
  - Blocked devices are stopped.
  - Jellyfin/Emby limits are pushed only from enforcing policies, and only
    the rules that are set.
- **Sharing detection** (`Security\SharingDetector`, hourly).
  - Signals: two places at once, many networks, many untrusted devices,
    country changes and impossible travel (with geolocation), unusual
    activity, repeated violations, and plugin signals.
  - The score runs from 0 to 100, with an explanation for each signal. A
    case needs the threshold and two or more signals.
- **Security Center.**
  - KPIs and events with filters, search and handling.
  - Held actions to approve or decline, and the enforcement history.
  - The member security profile shows the effective rules per server,
    risk, devices, browsers, sessions, plays and history. From it an admin
    can:
    - suspend for a chosen number of hours, revoke or reactivate;
    - trust, block or forget a device;
    - end one sign-in, or sign the member out everywhere;
    - export the member's data, or forget their security data.
  - Settings cover the sanctions switch, geolocation, IP masking,
    retention and the sharing thresholds.
  - The new permission `security.manage` goes to full admins. Custom-role
    staff can't act on admins.
- **Members** (Devices and sign-ins).
  - They see their own devices, browsers and sessions.
  - They can sign out other browsers, report a device, and download their
    data.
- **Privacy.**
  - IPs are cleared after 30 days, unused devices after 180 days, and old
    security history after 365 days (`clubarr:security-cleanup`).
  - Geolocation is optional and local: an imported free CSV, sent nowhere.
  - IPs are masked unless revealed, and revealing is audited.
- **Integration.**
  - Security audit events are workflow triggers and webhook events.
  - There is a new admin alert group, "security".
  - A sign-in lock becomes a security event.
  - The SDK gains `accessRule`, `riskRule`, `enforcementAction`,
    `onSecurityEvent` and `securityWidget` (permission `security`).

## Authentication and authorization review

- **Already in place and kept.**
  - Sign-in:
    - `LoginGuard`: an account locks for 15 minutes after 10 failures,
      with per-IP throttles;
    - two-factor for admins (`RequireAdminTwoFactor`), and SSO linking.
  - Roles and API keys:
    - granular staff permissions, enforced per route by
      `AuthorizeAdminRoute`;
    - API key scopes and per-key limits (Phase 7).
  - Plugin permissions are declared and checked at registration. They are
    not a sandbox.
- **Added.**
  - Admins can end a member's sign-ins or sign them out everywhere. This
    also happens on every suspension or revocation.
  - Members can sign out their other browsers.
  - Lockouts appear in the Security Center.
- **Fixed by the per-commit security review.**
  - Reactivation:
    - a suspension is reversible only when the enforcer itself disabled
      the member;
    - reactivation compares audit ids, so it never undoes a later disable
      by an admin, a workflow or inactivity;
    - the suspension's own disable entry is captured race-free.
  - Custom-role staff with `security.manage` can't open, export, sign out
    or decide events about admins.
- **Plugins.** Phase 7 plugin permissions were reviewed. The new
  `security` permission gates the security extension points. Extension
  plugins remain trusted code.

## Final review

A final correctness and security review of the whole branch found the
following, fixed with tests:

- **Suspension retention:** retention could delete a suspension that was
  still running, or a held action, so the member would never have been
  reactivated. Both are now kept.
- **Partial suspensions:** a suspension where one server refused was
  recorded as failed and never reversed. It is now done, notes the
  failure, and ends on time.
- **Per-playback rules:** a second playback breaking the same rule
  replaced the first, so only one was stopped or warned about. They are
  now merged.
- **The ladder:** it counted every event of a policy, so breaking two
  rules at once skipped steps. It now counts repeats of the same problem.
- **Sharing and sign-in cases:** their count went up every hour. A new
  episode now needs a 6-hour pause.
- **Allowed times:** they were evaluated in UTC. They now use the club's
  time zone (the container's `TZ`, or the rule's own), and the editor
  shows it.
- **Held actions:** an approved action that could not run (already
  suspended today, already disabled) stayed in the queue. It is now
  closed.
- **Blocked devices:** two playbacks on one blocked device were stopped
  in turn every minute. They are now stopped once each.
- **Performance:** a new index on `(source, ended_at, last_seen_at)` for
  the minute-level check, and device rows written at most every 5 minutes
  instead of every tick.

The tests now run with `TZ=UTC`, so a developer's own time zone no longer
changes their results.

## Tests

| Area | Test | Count |
|---|---|---|
| Session facts, devices, geolocation, driver controls, retention | `SessionFactsTest` | 5 |
| Policy evaluation, priority, conflicts, every rule | `PolicyEngineTest` | 9 |
| Enforcement, monitor mode, dry-run, grace, ladder, sanctions, reactivation, safeguards | `EnforcerTest` | 13 |
| Sharing detection, false positives, risk scores | `SharingDetectionTest` | 7 |
| Security Center, access control, privacy, policies, member side, login events | `SecurityCenterTest` | 11 |

The full suite passes 594 tests. `npm test` passes 71, including
translations of the new pages.

## Screenshots

![Security Center](screenshots/security-center.png)
![Access policies, dark](screenshots/access-policies.png)
![Member security profile](screenshots/security-member.png)
![Devices and sign-ins on a phone, dark](screenshots/member-devices-mobile.png)

## Known limits

- **What can be enforced depends on the server.**
  - Plex: stopping a stream needs Plex Pass on the owner account.
    Transcode, Direct Stream and bitrate rules are watched there, and the
    stream is stopped after the fact.
  - Silo: it has no sessions API, so live rules are not seen.
- **Membership types.** Clubarr can tell only "timed" (an access end date)
  from "unlimited". There are no named plans.
- **Geolocation is coarse.** It works at country level, and impossible
  travel uses country centres.
- **No ASN or VPN data.** VPN use is handled with thresholds and the
  two-signal rule, not detected.
- **Pushed limits stay on the server.** Removing a rule does not undo it
  there; set the rule to "allowed" to lift it.
- **Existing stream limits are separate.** The Tracearr stream limits
  (`users.max_streams`) still work as before, independently of policies.
- **Retroactive data.** IP and device facts exist only for plays collected
  after the update.
- **The Phase 6 test `InsightsTest`** asserts a 10-second wall-clock limit
  and can fail on a busy machine. It passed alone and on reruns.
