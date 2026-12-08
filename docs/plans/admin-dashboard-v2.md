# Admin Dashboard V2

Target: v0.45.0-beta (owner-approved direction; no release created). Include the mobile member-directory fix (#77, CI #738 6/6, actual device retest outstanding). Phase 1 branch is stacked on that fix so the release carries both. Keep the existing Laravel/Inertia/Vue architecture, theme tokens, plugin cards, role-gated deferred dashboard payloads and provider capabilities; do not build a parallel data engine.

| Phase | Scope | Status |
| --- | --- | --- |
| 1 | Visual redesign and responsive command overview | Implemented; CI pending |
| 2 | Widget Engine: registered widgets, ordering and responsive sizing | Planned |
| 3 | Live Activity: actual provider-supported sessions, timestamps and availability | Planned |
| 4 | Interactive analytics: time ranges, chart exploration and comparisons | Planned |
| 5 | Attention & Action Center: prioritized alerts, filtered actions and safe navigation | Planned |
| 6 | Dashboard customization: validated per-admin layout, reset and preferences | Planned |
| 7 | Performance & hardening: bounded loads, permission checks, accessibility | Planned |
| 8 | Verification & beta: CI, browser/provider/upgrade checks, approved release | Planned |

## Phase 1 — visual redesign

Branch `feature/admin-dashboard-v2-phase1`. Reorganize existing AdminHome into a responsive command overview, large key figures, operations, trends, server cards, stream snapshot and member activity. Summary uses existing deferred attention, system health and server observations; distinguishes pending, unavailable and empty data. Server cards use real recorded checks and saved active linked account counts. Existing streams are bounded to eight results; empty does not imply all servers are idle. Preserve all existing data, quick actions, chart components, plugin widgets, deferred groups, permission-gated URLs and empty/loading states. Theme-aware accent, hover transitions with reduced-motion support, responsive card grids rather than squeezed tables. No new endpoints, polling, dependencies or migrations. Three SSR tests authored first for summary states; CI required; no local RED/GREEN or browser screenshots available. Manual review at 390/430/820/1440 px, keyboard, light/dark, restricted staff, long server names and plugin cards remains pending. Actual real-time capability and widget customization are later phases. Next phase 2 after owner-approved merge.
