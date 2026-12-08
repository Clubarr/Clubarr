# Admin Dashboard V2

Target: v0.45.0-beta (owner-approved direction; no release created). Include the mobile member-directory fix (#77, CI #738 6/6, actual device retest outstanding). Phase 1 included the fix; PRs #77 and #78 are confirmed merged. Keep the existing Laravel/Inertia/Vue architecture, theme tokens, plugin cards, role-gated deferred dashboard payloads and provider capabilities; do not build a parallel data engine.

| Phase | Scope | Status |
| --- | --- | --- |
| 1 | Visual redesign and responsive command overview | Merged (#78, CI #747 6/6) |
| 2 | Widget Engine: registered widgets, ordering and responsive sizing | Merged (#79, CI #759 6/6) |
| 3 | Live Activity: actual provider-supported sessions, timestamps and availability | Implemented; CI pending |
| 4 | Interactive analytics: time ranges, chart exploration and comparisons | Planned |
| 5 | Attention & Action Center: prioritized alerts, filtered actions and safe navigation | Planned |
| 6 | Dashboard customization: validated per-admin layout, reset and preferences | Planned |
| 7 | Performance & hardening: bounded loads, permission checks, accessibility | Planned |
| 8 | Verification & beta: CI, browser/provider/upgrade checks, approved release | Planned |

## Phase 1 — visual redesign

Branch `feature/admin-dashboard-v2-phase1`. Reorganize existing AdminHome into a responsive command overview, large key figures, operations, trends, server cards, stream snapshot and member activity. Summary uses existing deferred attention, system health and server observations; distinguishes pending, unavailable and empty data. Server cards use real recorded checks and saved active linked account counts. Existing streams are bounded to eight results; empty does not imply all servers are idle. Preserve all existing data, quick actions, chart components, plugin widgets, deferred groups, permission-gated URLs and empty/loading states. Theme-aware accent, hover transitions with reduced-motion support, responsive card grids rather than squeezed tables. No new endpoints, polling, dependencies or migrations. Three SSR tests authored first for summary states; CI required; no local RED/GREEN or browser screenshots available. Manual review at 390/430/820/1440 px, keyboard, light/dark, restricted staff, long server names and plugin cards remains pending. Actual real-time capability and widget customization are later phases. PR #78 merged 4385a535cb4e6145ac1cd2012306c6bac7237155; [CI #747](https://github.com/Lolles1911/Clubarr-next/actions/runs/48087461128) passed all six jobs. PR #77 also confirmed merged.

## Phase 2 — Widget Engine V2 (merged)

Branch `feature/admin-dashboard-widget-engine-v2`. Register six existing sections (metrics, operations, trends, plugins, media, members), normalize duplicate/unknown IDs, restore defaults and validate half/wide sizes. Render named slots in actual layout order; accessible edit mode with move up/down, width selector, reset and status announcements. Container grid collapses to one column on narrow displays; half width available when content width is at least 56rem. Hide explicitly restricted sections and empty plugin section; keep loading states. No changes to server-side authorization or deferred queries. Layout is temporary for the page visit; account persistence, hide/show preferences and drag interactions are not implemented in this phase. Four JS regression cases; no local RED/GREEN or actual browser verification available. Full CI required, then owner-approved merge. PR #79 merged be9e153a35522304a6dc3602db36f6c5430bccc5; [CI #759](https://github.com/Lolles1911/Clubarr-next/actions/runs/48088630478) passed all six jobs.

## Phase 3 — Live Activity V2 (implemented; CI pending)

Branch `feature/admin-dashboard-live-v2`. Use existing `statistics.live` authorization and `/admin/analytics/live/data` cache-only collector endpoint instead of the legacy Watching dashboard read. Reuse currentPicture/liveTotals to distinguish measured zero, missing, stale, failed, disabled and unsupported observations; Silo live sessions remain unsupported. Compute totals before limiting current session preview to eight records; show coverage, playback type, resolution, progress and reported bandwidth (estimated from bitrate when necessary). No new provider requests on refresh. Refresh at collector interval while tab visible, manual refresh, no overlapping fetch, abort on hide/unmount and 15-second timeout. Retain prior picture but exclude stale data from current totals. Hide media section if neither server nor live access is permitted. Five regression cases authored; local RED/GREEN and real browser/provider testing unavailable; CI required. Existing endpoint returns full snapshot (only preview rendering bounded); payload/performance review remains phase 7. Next Phase 4 Interactive Analytics.
