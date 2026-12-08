# IMP-025 — Admin Navigation V2

Extend open PR #37 (feature/admin-ui-consistency). Base main a93b44f, v0.39.0-beta released before PR #37 was merged. Owner approved implementation, not merge/release.

## Implementation

- [x] Add dedicated Mail (settings/texts/newsletters/log), Website (appearance/front page/pages/pictures) and Community (posts/nights/challenges/announcements) sections. Add member groups, waiting list, extension requests, wishes, onboarding/bundles, Discord, maintenance, detailed analytics, marketplace, policies, access automation, notification settings and checks.
- [x] Keep the existing shell, theme tokens, More tools, mobile drawer and desktop icon-only mode. Group headings use accessible expanded state; active category opens automatically. Nested pages resolve against the most-specific authorized navigation URL; unknown pages fall back to existing current-page aliases/More tools.
- [x] Store up to 20 ordered built-in favorite identifiers and 8 closed section identifiers on the authenticated admin account. Nullable reversible JSON migration, existing CSRF/session/2FA middleware, explicit permission-map entry, bounded rate limit, server-side validation and filtering. No client-supplied URLs or account IDs used. A role change hides unavailable favorites; no privilege escalation.
- [x] Star buttons are separate from links, with pressed state and accessible labels. Favorites render above groups, and only the primary active occurrence has aria-current. Save controls wait for confirmation and show failure.
- [x] Search all authorized internal navigation entries even when closed. Multi-word label/group/key search ranks exact and prefix titles; existing server-side entity search remains.
- [x] Add PHP regression tests for permission visibility, persistence and account isolation, stale favorites, rejected invalid payloads. JS tests for nested active route selection, favorite ordering/filtering, search, pin semantics. Initial tests authored before implementation; full CI pending.
- [x] Update shared Claude handoff, roadmap and changelog.
- [x] Combined PR CI [373](https://github.com/Lolles1911/Clubarr-next/actions/runs/47961359993) passed 6/6; owner-approved merge #37: d59e216.
- [ ] Practical browser verification (390/820/1440, light/dark, keyboard, mobile drawer, multiple accounts).

## Decisions and limits

Default Community and Insights are closed; Mail and Website are open. Active groups reopen when navigating; an active group can be manually collapsed for the current view. Favorites are built-in destinations only, not plugin-supplied links or arbitrary URLs; external plugin links remain accessible in their existing section. The command palette searches internal navigation destinations, not every possible create/edit/detail action; existing entity search handles records. Sidebar width stays browser-local, while favorites and group preferences follow the account. Concurrent saves from different tabs/devices use last successful write; changes appear on the next server-backed visit, not by live push. No new integrations or permissions. No browser/production load test performed here, no full WCAG certification. Next: Integration Engine (Plex, Jellyfin, Emby, Silo and remaining integrations).
