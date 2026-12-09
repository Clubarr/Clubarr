# Pre-1.0 UI & UX Polish

Owner reported desktop/mobile UI issues using screenshots. Scope: visual and presentation-only improvements before stable 1.0.

- Public page: abstract theme-aware portal hero art (no live member/catalogue data, no additional public poster access), safe default intro when admin text is blank and buttons enabled, compact status rows. Retain admin blocks, ordering, background, logo, join/apply/registration controls, prelaunch and custom text. No external images or new public API.
- Member Home: render linked server tiles directly; move search and status filter to My Access with same normalized active/pending/inactive statuses as that page.
- Integrations: grouped media/request/monitoring/other sections, maintain existing validated shared card membership and per-scope actions; fix stretched checkbox and overlapping counter. No automatic URL/credential changes.
- Requests/Discover: inline type and query, responsive compact request rows, remove oversized duplicate featured card; preserve catalogue actions, filters, status and episode details.
- Statistics: responsive source grids and separation of provider reports vs Clubarr observations; do not aggregate or deduplicate different sources.
- Admin Member: avoid repeated library text, compact technical details in disclosure, label confirmed observation as last check rather than current guarantee. No permission/provisioning changes.

Regression specifications cover default public hero/custom text, server filter placement, integration grouping, compact search/request actions, and statistics source separation. Existing front-page visibility/schedule, translations and permission tests remain. No schema/dependencies. No local full runtime/browser execution here; exact CI required, then verify at 390/768/1440/1920 px, dark/light/custom themes, long names, reduced motion, public prelaunch/custom blocks, active/pending/inactive access, filters, one/many requests and card actions. Actual live integrations remain unchanged; verify any suspected wrong Radarr port manually. Modal editor PR #109 is separate. No merge or release without owner approval and green CI.
