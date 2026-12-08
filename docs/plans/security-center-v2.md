# Security Center V2 — initial implementation

Owner requested a further development round after Analytics & Insights V2. Planned beta 48 track; exact release numbering/combined release is not decided here. Preserve existing permission checks, provider capabilities, monitor defaults, approval rules, privacy settings and risk scoring. No new dependencies, migrations, routes or provider calls.

| Phase | Initial slice |
| --- | --- |
| 1 Security Control Center | Count distinct members with recorded current suspensions rather than action rows; clear existing event filters. |
| 2 Event & case handling | Explicit confirmation, optional 500-character review note using the existing endpoint, and busy-state guard; held approvals/declines require confirmation. |
| 3 Account sharing & risk | Search returned top risk scores, show recorded observation time and distinguish missing/stale risk observations (over two hours; UI informational only). No scoring or sanction changes. |
| 4 Device management | Search/filter returned device rows by name, platform, client, server and trusted/blocked state; confirm device mutations. |
| 5 Session management | Confirm admin session termination/sign-out; missing or foreign session returns validation error and no successful audit. Playback panel labels historical observations honestly. |
| 6 Access policies & privacy | Settings show nested sharing validation errors, constrain threshold input to 0–100, reset unsaved changes; existing policy engine and privacy behavior unchanged. |
| 7 Hardening | UI busy guard, no false session-ended audit, retain existing authorization; no claim of cross-worker atomic approval or complete security audit. |
| 8 Verification | Four JS and two PHP regression cases authored first; exact CI and practical checks pending. |

## Verification
- [ ] Exact PR head full six CI jobs, including translation scan and Pint.
- [ ] Browser at 390/430/820/1440 px, keyboard dialogs, dark/light, Danish/English; check busy/errors and risk labels.
- [ ] Verify custom staff roles, full admins, members and foreign targets; no weakening of authorization.
- [ ] Verify review notes, held approvals/declines, stale actions, double submission and real multi-worker races (not solved by a UI guard).
- [ ] Test policy monitor/enforce/dry-run and real Plex, Jellyfin, Emby and Silo capabilities; unsupported operations remain unsupported.
- [ ] Check VPN/geolocation false positives and personal data retention/exports; no new IP exposure.
- [ ] Test upgrade/rollback on disposable Unraid; release only after exact green main CI and separate owner approval.

This is an initial integrated set, not a complete security-engine rewrite. Risk cache still has existing retention; stale warning is calculated at render time, not live polling. Device filter covers only returned rows. Existing approval race, policy builder redesign, privacy audit and real-world verification remain open. Local full suite and browser execution unavailable.
