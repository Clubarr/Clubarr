# IMP-023 — Persistent account theme preferences

Base: main 50346c2, v0.38.0-beta published. Branch: feature/account-theme-preferences. Owner approved implementation, not merge or release.

## Implementation and decisions

- [x] Add nullable `member_theme` and `admin_theme` strings to users via a reversible migration. Keep independent scopes to preserve the existing admin/member design. Null means existing browser choice, then operating-system preference. No automatic migration of a potentially shared browser choice; explicitly using the existing toggle saves an account preference.
- [x] Add authenticated, CSRF-protected, rate-limited POST /profile/theme within the existing member profile middleware group. Only the authenticated account is updated, only light/dark modes and member/admin scopes are accepted, and only staff can write the admin scope. No new admin routes or privileges.
- [x] Share only the current account modes and a relative save URL via Inertia (including partial visits). Initialize the root attributes in the CSP-nonce script before rendering, with the same account/browser/system priority. Existing public Inertia shell shares the member mode when signed in; guests and standalone public Blade pages remain browser-local.
- [x] Reuse one Vue composable in the existing admin, member and public Inertia switches. Confirm account changes through the server response, disable duplicate submissions and report failures. No account override is written to guest localStorage. Danish error string included.
- [x] PHP regression tests for default values, own account vs injected ID, fresh session props, initial document, distinct admin and member modes, disabled/guest permissions and invalid inputs. JS test for account/browser/system precedence.
- [x] Update Claude handoff, roadmap, changelog and verified IMP-022 release/CI status.
- [x] PR #36 CI runs [355](https://github.com/Lolles1911/Clubarr-next/actions/runs/47955009228) and [356](https://github.com/Lolles1911/Clubarr-next/actions/runs/47955051599): all 12 jobs passed, including database migration checks. Merged at a93b44f78ab67fa07dd738a5936c2328f777f5f6.
- [ ] Real browser checks on mobile/desktop with different accounts, refresh and login on a second device.

## Limitations

This persists light/dark only, not the site-wide theme plugin, accent, motion settings or sidebar preferences. No dedicated reset-to-system control is introduced. Existing null account values keep local/system fallback until an explicit toggle. Another open device picks up changes on its next server-backed visit/reload, not through live push; cached browser history may briefly restore an older page preference. Standalone public Blade pages remain local as before. No production/browser execution here; tests authored first, local RED/GREEN not run. PR and push CI passed before merge; real-browser checks still pending.
