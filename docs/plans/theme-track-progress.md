# Development handoff — stability and theme track

Snapshot: 2026-12-07. Read together with [CLAUDE.md](../../CLAUDE.md), [ROADMAP.md](../ROADMAP.md), [plugin guide](../plugins/README.md) and the existing Phase 4–8 plans. This is the cross-agent handoff, not a substitute for checking GitHub. All statuses below are snapshots; verify the current PR head, CI, merge and release before acting.

## Owner decisions

- Keep the existing admin control center design. Fix concrete inconsistencies rather than redesigning it wholesale.
- Prioritize a polished member experience and a matching public landing/sign-in flow. The theme engine is the shared mechanism, not a separate WaffleHub fork.
- Cinema: charcoal, soft amber, ivory light palette; restrained cinema-club style. No galaxy background, rainbow neon, floating menus or excessively glass-heavy layout.
- The owner found Cinema 1.0 too static on iPhone. Motion must be visible with touch, not only hover. Maintain readable text, finite decorative animation, reduced-motion support and no extra runtime dependencies.
- Themes and language packs remain data only. Never introduce executable plugin CSS/JS or loosen CSP/trust checks for a visual effect.
- Retain real data, real permissions and all media integrations (Plex, Jellyfin, Emby and Silo); no invented media/metrics.
- Do not merge or publish without the owner's instruction.

## Verified merged history

| PR | Merge commit | Work |
|---|---|---|
| [#16](https://github.com/Lolles1911/Clubarr-next/pull/16) | 4127afe | Phase 8 advanced access and security; see existing plan/progress/audit |
| [#17](https://github.com/Lolles1911/Clubarr-next/pull/17) | e40f6e1 | All server shortcuts, poster sizing, media-server health cleanup; Docker smoke backup check |
| [#18](https://github.com/Lolles1911/Clubarr-next/pull/18) | 3e6e622 | Request artwork in Discovery and member history, cache and same-origin poster URLs; deterministic 2FA replay test |
| [#19](https://github.com/Lolles1911/Clubarr-next/pull/19) | 07a74b7 | Sign-in timeout/connection feedback; sticky navigation and scroll padding |
| [#20](https://github.com/Lolles1911/Clubarr-next/pull/20) | ac48d09 | Forget obsolete integration status; clear displayed status history while retaining audit records |
| [#21](https://github.com/Lolles1911/Clubarr-next/pull/21) | 3e6ba97 | Member navigation, language selection under account settings |
| [#22](https://github.com/Lolles1911/Clubarr-next/pull/22) | 2532b57 | Scope light/dark theme plugin variables to the active shell |
| [#23](https://github.com/Lolles1911/Clubarr-next/pull/23) | 6145a2f | Member request cards, precise watch minutes, quota, mobile membership layout |
| [#24](https://github.com/Lolles1911/Clubarr-next/pull/24) | a5c4bcd | Public sign-in shell and background selector fixes |
| [#25](https://github.com/Lolles1911/Clubarr-next/pull/25) | 8a4105b | Standalone landing follows member palette/mode; welcome hero and status cards |
| [#26](https://github.com/Lolles1911/Clubarr-next/pull/26) | c7c6381 | Theme track Phase 9: independent admin/member/public theme choices and validated V2 presets |
| [#27](https://github.com/Lolles1911/Clubarr-next/pull/27) | 1fff728 | Theme track Phase 10: optional bundled Cinema 1.0.0 |

Latest release observed: [v0.37.0-beta](https://github.com/Lolles1911/Clubarr-next/releases/tag/v0.37.0-beta), published 2026-12-07. Owner confirmed Cinema installs via bundled plugins, enables and changes appearance after selecting it as Member theme and saving. This is not a full visual or accessibility audit.

## Open pull requests — do not treat as merged

### PR #28 — Marketplace Install Fix

- Branch: `fix/marketplace-install-actions`; head `20efa094ef6ef394542c395093d26d50190d90e1`.
- Cause: PHP array union discarded Marketplace-specific URLs because StudioLayout already supplied the urls key.
- Fix: merge action URLs into layout.urls; install progress, validation/missing-action feedback, prevent simultaneous clicks.
- Test: actual Inertia action URLs followed by bundled Cinema installation, verified/disabled state and redirect.
- Snapshot: PR CI [47930693074](https://github.com/Lolles1911/Clubarr-next/actions/runs/47930693074) 6/6 green, no separate push run returned, mergeable clean, awaiting owner merge.
- Marketplace install on iPhone still requires verification after deployment. Bundled plugin installation is the workaround.

### PR #29 — Theme track Phase 10.1: Motion & Atmosphere

- Branch: `feature/phase-10-1-motion-atmosphere`; head `0122d9aeb4e8bef9ddd9011e1f580b0174e4cb38`.
- Engine 2 supports validated atmospheric motion; global intensity subtle/balanced/immersive. Cinema bundled manifest version 1.1.0 opts in. Existing installed 1.0.0 must be updated after release; selection and enabled state should be preserved (covered by upgrade test).
- Scoped settings, member/public shell data attributes, shared `public/css/motion-atmosphere.css`, `MotionMetric.vue` and pure counter helpers. Finite ambient drift, membership shine, staggered entrance, navigation underline animation, touch feedback, loading shimmer, active-status pulses, real viewing-stat counter animation.
- Master/theme motion and glow switches, reduced-motion and forced-colors safeguards; no requirement that Safari support forced-colors:none. No new admin animation or custom plugin executable code.
- Snapshot: PR CI [47933495998](https://github.com/Lolles1911/Clubarr-next/actions/runs/47933495998) 3/6 green (PHP 8.3, PHP 8.4, Larastan); MariaDB, PostgreSQL and Docker running. Push CI [47933484279](https://github.com/Lolles1911/Clubarr-next/actions/runs/47933484279) pending. No reported failures. Recheck before merging.
- Limitation: entrance motion, not complete cross-page exit transitions; no structural member-layout rewrite. Browser/mobile verification outstanding.

## Implementation notes and unresolved work

- Theme Engine V2 retains plugin SDK 1. Scope choices are inherit/default/enabled theme id; public inherits member. The legacy base stylesheet stays shared, while palettes, fonts and safe presets are scoped. Explicit administrator brand color overrides plugin accent.
- The user reported the HTTPS login issue fixed after trusted-proxy configuration in their deployment. Do not copy deployment-specific addresses or secrets into source.
- Request artwork caching is not persisted backfill; cold-cache history may still make per-title remote requests and some outage rows may lack posters. Validate the remaining cases rather than marking all artwork issues solved.
- Integration cleanup is selective/manual for historical records; automatic cleanup for every integration and retention controls are not complete.
- Visual checks (especially Safari/iPhone, light/dark, custom backgrounds, mobile navigation) are outstanding; passing backend/JS CI does not establish a visual pass.
- After owner approval and green CI, merge #28 and #29 individually, checking for conflicts and fresh main CI. Do not assume one contains the other. Release next beta only on explicit request. On deployment, update Cinema to 1.1.0, select it for members, and verify intensity and motion on mobile with normal and reduced-motion preferences.
- Next theme track Phase 11: Marketplace preview and direct Apply theme for admin/member/public; show installation/activation/selection distinctly. Not implemented.
- Original roadmap also used Phase 9 for Integration Engine and Phase 10 for Production Release. The owner inserted the theme track first; those original goals remain pending. Do not treat them as completed or silently change their scope.

## Resuming with any coding agent

1. Read CLAUDE.md, this handoff, relevant existing plans and plugin guide. Fetch the latest repo and inspect git status/log; do not overwrite someone else's changes.
2. Check open PRs, CI and release tags against GitHub; update this handoff with the verified facts.
3. Follow the established Laravel/Inertia/Vue architecture and test/permission/translation rules. Record any new decision, implementation location, limitations, test results and next step in the relevant progress file and this handoff when it changes the cross-agent state.
4. Keep this file and the roadmap current with each new PR; update the changelog for merged user-facing changes. Never report pending tests as passed or a release as published before verification.
