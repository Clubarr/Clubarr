# Member Portal V3 — initial implementation

Target combined beta 47 with System & Maintenance V2. Existing permission checks and provider-specific capabilities retained. No migrations, dependencies, routes or provider API requests.

| Phase | Initial slice |
| --- | --- |
| 1 Dashboard | Responsive streaming-inspired hero, real account counts, available play/request/access links, existing membership ticket and notices retained, theme-aware accents and reduced-motion-aware hover. |
| 2 Media hub | Search/status filters over existing linked Plex/Jellyfin/Emby/Silo accounts; server tile styling and accessible playback links. |
| 3 Discover | Request history and library shortcuts; existing request workflow unchanged. |
| 4 Access | Membership ticket retained with prominent access link; counts distinguish watch links from active records. |
| 5 Statistics | Search returned top/recent titles, preserve rank and source totals. |
| 6 Security | Confirm sign-out of other browsers, busy guards and validation error for missing/foreign session. |
| 7 Customization | Settings > Member portal controls home discovery, statistics navigation/home, library navigation/home; defaults on. Disabled optional home sections avoid associated deferred requests. Visibility only, not authorization or global hiding. |
| 8 Verification | Four JS regressions and one PHP test authored first; CI and practical verification pending. |

## Verification
- [ ] Exact six CI jobs: PHP 8.3/8.4, JS, Pint, Larastan, PostgreSQL, MariaDB and Docker.
- [ ] Mobile/tablet/desktop, Danish/English, light/dark, reduced motion and third-party themes.
- [ ] Active/expired/paused/no access and actual Plex/Jellyfin/Emby/Silo links.
- [ ] Admin tab save, default-on upgrade and staff permissions; direct routes retain permissions.
- [ ] Request history anchor, statistics search, session confirmations/errors and private data isolation.
- [ ] Practical restore and Unraid upgrade checks; exact green main CI and owner-approved beta 47 AMD64/ARM64 release.

Initial slice, not a complete redesign or permission matrix. No drag-and-drop widgets or advanced animations; no full local runtime/browser test. Real provider checks and admin save testing pending.
