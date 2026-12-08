# Media Server Engine V2

Owner-approved direction: modernize media administration in eight slices. Preserve Laravel/Inertia/Vue, Unraid single-container deployment, SQLite/MariaDB/PostgreSQL and current integration, invitation and permission contracts.

1. Control Center V2: cards, capacity, status, search and filters.
2. Individual server dashboard: overview, users, libraries, activity, health, settings.
3. Connection wizard: provider-specific credentials and validated setup.
4. User Management V2: safe import, linking, pending activation, account actions.
5. Library Manager V2: library scope, permissions and invitation references.
6. Live Activity: existing collector, sessions, Direct Play/transcode only where supported.
7. Server Engine: sync/resilience, safe reconciliation and diagnostics.
8. Verification: permissions, actual provider checks, mobile/browser and beta release.

## Phase 1 — Control Center V2

Base fcb640f; branch feature/media-server-control-center-v2.

- Dedicated MediaServers page at existing /admin/media-servers; existing manage/add routes and permission gate unchanged.
- Server-side search, provider and health filters, 20 per page, global summary counts (not just page). Read-only view and refresh.
- Capacity uses existing seat semantics: active + pending + Waitlist::held. Disabled accounts separate. Unlimited and over-capacity distinct; no capacity or provisioning policy change.
- Last known status based on stored check; successful observations older than 15 minutes stale. Failure remains attention until next check. Recent response duration from ServerCheck. Last sync from heartbeat.
- Stream count only with statistics.live, enabled supported server, fresh (2 collection intervals + 30s) successful snapshot; missing/stale/failed/unsupported distinct from zero. Summary labels measured-server coverage; no session payload or credential/endpoint/raw error returned. Health/live links preserve StudioLayout permissions.
- Summary reads minimal global server metadata; page uses withCount, latest-check subqueries and one existing hold count per displayed server. No provider calls, migrations or dependencies.
- Three feature tests and three component SSR cases authored first; PR #52 CI #452 6/6, merged 41aa028. Full local RED/GREEN and actual browser checks unavailable.
- Remaining: real mobile/browser verification, actual provider and large installation performance checks. No new hardware metrics. Next: server detail dashboard.

## Phase 2 — Server Dashboard V2

Base 41aa028, branch feature/media-server-dashboard-v2. Owner requested merge and next phase.

- Dedicated /admin/media-servers/{server}/dashboard with existing server permission and manage-card navigation. Existing connection edit/new/save and tools routes unchanged; settings back-link to dashboard.
- Reuse Control Center row and cached observation policy. Overview, users (counts only), libraries (first 100 stored), activity (aggregate only), health and settings link. Full user/library actions deferred to phases 4/5.
- Provider capabilities describe the driver contract, not remote privileges. Playback decisions from matching fresh cached sessions only; unknown stays unknown, mismatched totals suppress breakdown. Requires statistics.live; health history requires system.view; request settings link requires integrations.manage. No raw session data, keys, URLs or provider errors in dashboard.
- Existing ServerCheck uptime and hourly SQL helper, 24 UTC buckets with gaps, latest ten failed-check times. No new collector, remote probe, dependency or migration.
- Two feature and three SSR tests authored first; PR #53 CI #462 6/6, merged da16a76. Live/mobile verification pending; full local RED/GREEN unavailable.
- Next: phase 3 Connection Wizard. Existing server tools/connection form remain the working actions; no hardware telemetry, no new destructive operations.

- CI #458: 733 PHP tests passed, but Larastan flagged redundant array_values and existing integration health load harness retained 118/120 observations. Correct redundant call; bounded retry of shared health index lock acquisition (three one-second attempts with jitter), regression coverage; original logs do not establish the exact drop cause. Strict load gate unchanged; CI #462 passed.

## Phase 3 — Connection Wizard V2

Base da16a76; branch feature/media-server-connection-wizard-v2.

- New connections use four steps: Provider, Connection, Test connection, Review & access. All four provider cards with credential guidance, stable internal address, existing Plex sign-in/discovery and manual token flow. Plex return with pending/completed sign-in resumes Connection.
- Test uses existing probe endpoint (includes library count, version); success belongs to a draft revision. Changes to provider/name/address/key/Plex identity invalidate the result, including late asynchronous responses. Test before review/save; server still independently validates and checks on save. No test receipt or token persisted in the browser or a new backend store. Test success is not a permission grant or public reachability check.
- Review member address (non-Plex), capacity and invitation enablement; no credential value displayed. Existing edit remains direct and existing tools/removal routes unchanged. Clear credentials/address when switching provider; new Plex public URL omitted. Existing public URL backend validation unchanged; wizard performs additional client-side URL safety guidance only.
- Connection-test success response private/no-store; request-settings link permission gated. No new endpoints, migrations or dependencies. Existing Plex sign-in remains time-limited and server-side; stale sessions can still fail save and require reauthentication.
- Six JS tests authored first; PR #54 CI #468 6/6, merged e8fc5d2. Real provider/mobile/keyboard validation outstanding; full local suite unavailable. Next: User Management V2.

## Phase 4 — User Management V2

Base e8fc5d2, branch feature/media-server-user-management-v2.

- Dedicated /admin/media-servers/{server}/users from dashboard Users; server-scoped stored counts, searchable/paginated linked accounts and distinct stored account/member eligibility status. Linked identities require members.view; non-full staff see only non-admin members. Existing member details links focus the selected server account; account checks, activation/reminders/access and removal remain under existing member authorization and tools, not duplicated. Server-only staff keep aggregate counts and existing import rights.
- Explicit remote scan with fresh lookup and error propagation; filter by username/email, 25 results per UI page, selection max 100, review/confirm import; one-time links/results use existing flash. No new delete flow. Existing tools stay available. Server-side import/clean revalidate the entire selection, reject stale selection rather than partially importing, and report remote lookup failures. Fixed legacy scan clearing stale choices.
- UserImport rechecks free remote account and refuses auto-link to administrator or second account on same server. Existing email/claim behavior, capacity policy for importing existing users and no remote library/password mutation retained. No atomic whole-batch guarantee, new claim reservation or distributed lock; duplicates/concurrent remote changes still need review. No new dependencies or migrations.
- Five PHP feature cases and four JS cases authored first; PR #55 CI #474 6/6, merged 12a917e. Full local RED/GREEN and live/mobile verification unavailable. Next Library Manager V2.

## Phase 5 — Library Manager V2

Base 12a917e, branch feature/media-server-library-manager-v2.

- Dedicated /admin/media-servers/{server}/libraries, linked from dashboard. Search/filter/paginate 25 library cards; aggregate stored account scopes (all/restricted/unknown), missing references, and eligible invitation/template scope counts. All account statuses included, not actual playback entitlement; known empty restriction distinct from all. Null invitation pivot uses existing Invitation::libraryIds semantics. Non-revoked templates and outstanding nonexpired/nonspent links (including awaiting approval) only, not a readiness guarantee.
- Selected library and missing-selection previews up to 25 each. Accounts require members.view, non-full staff exclude administrators; invitation references require invitations.manage. No external IDs, tokens, claim URLs, invitation codes or member emails in projection. Existing authorized account/invitation editors are the only access mutation path. Provider capability from ChangesLibraries; no automatic widening or bulk edit.
- Explicit confirmed library-only refresh via existing server tools, disabled servers rejected. Reuses syncLibraries (removes absent catalogue rows but does not change saved selection or sync users), records separate library sync heartbeat; old installations initially show unknown heartbeat. Existing full sync unchanged except heartbeat. No new dependency/migration. Existing sync concurrency and remote completeness assumptions remain; phase 7 will review them.
- Three feature tests, two SSR cases authored first; PR #56 CI #478 6/6, merged 4067e53. Provider/mobile checks pending. Account scan chunked; invitation metadata scanned for one server, previews limited. Full local RED/GREEN unavailable. Next Live Activity.

## Phase 6 — Live Activity V2

Base 4067e53, branch feature/media-server-live-activity-v2.

- Extend existing Insights Live Activity (not a second collector). Dashboard opens it preselected to the specific server. Global live snapshot projects configured servers with shared ActivityCollector freshness/state rules (2 intervals + 30s); disabled/unsupported/unknown/failed/stale streams unavailable, known zero distinct. Filter out sessions of deleted, disabled or unsupported servers. Raw collection errors no longer sent to browser.
- Browser also expires snapshots and marks retained sessions historical on failed refresh, preventing old stream counts from looking current. Poll only while visible, abort/ignore superseded requests. Existing cached JSON, poster proxy and statistics.live permission retained. No remote session requests from page or new stream-control actions.
- Server/provider scope applies to KPIs; search/user/client/decision/state/current-only filters apply to cards. Member IDs deduplicate identified viewers, unlinked names scoped by server, unknown identities excluded. Unknown playback decisions and missing session detail distinguished from known counts; partial bandwidth coverage stated, fallback bitrate labelled estimated, unavailable not zero. No hardware utilization inference; provider-reported hardware transcoding remains available.
- All four providers retained; Silo remains unsupported for live sessions. Existing historical analytics/collector unchanged except shared observation helper. English/Danish Insights translations. One PHP regression and four JS cases authored first; PR #57 CI #482 6/6, merged b43a66c. Real provider/mobile verification pending; full local RED/GREEN unavailable. Next Server Engine hardening.

## Phase 7 — Server Engine hardening

Base b43a66c, branch feature/media-server-engine-hardening-v2.

- Shared per-server cache lock for library and user reconciliation (900-second lease, nonblocking). No overlapping reconciliation reads while lease held. Validate saved connection before and after read; library catalogue updates are transactional. Full sync still runs check, libraries and users separately; no global transaction with remote mutations, no lock on unrelated member/invite/edit actions.
- Reject malformed/duplicate library and user IDs; MediaBrowser rejects malformed list shape. Silo user pagination requires complete pages and rejects cursor cycles/cap exhaustion. No write retries. An empty catalogue cannot erase stored libraries; nonempty missing-set removal requires same missing set observed at least 60 seconds later (candidate expires in 24h, reset on recovery/empty). A held catalogue throws a safe actionable error, leaving old catalogue unchanged; full sync stops before user reconciliation and next scheduled sync retries. All-library empty catalogue requires manual investigation rather than automatic erasure. Account/invitation selections never widened or rewritten.
- Existing user mass-disappearance guard retained. Re-read missing account before deletion, count actual removals, invalidate remote-user cache; pending activation checks report partial failures and do not advance success heartbeat. Held user reconciliation also does not advance heartbeat. No guarantee against every race or partial-but-valid provider list; per-server lock expiry and external concurrent mutations remain limitations. Status cache projects state/time/affected counts, no raw errors/keys. Dashboard and library manager show safe last outcomes; existing schedule performs recovery without adding jobs.
- Four regression cases authored first; PR #58 CI #488 6/6, merged 2b6bab4 after matching the model's enabled default to its database default. Full local RED/GREEN and live parallel-provider verification unavailable. Next verification/release.

## Phase 8 — Verification and release preparation

Base 2b6bab4, branch feature/media-server-v2-verification.

- Review phases 1–7 against the existing permission gates, shared collector and reconciliation safeguards. Align legacy Insights Server Health with the shared observation rule (fresh zero distinct from unknown, stale and failed); stale connection checks no longer look online and recent successful latency is required. Preserve historical uptime and existing diagnostics.
- Disabled server tools now reject remote scans and all four maintenance actions before contacting providers; connection settings/test and removal remain available. Refuse ambiguous/invalid remote user IDs before populating the unlinked list, import or cleanup. Scan responses including failures are private/no-store. Existing role gates and explicit cleanup confirmation retained.
- Three regression tests added before implementation; update healthy fixture to include an actual successful observation. No migrations/dependencies. Full local RED/GREEN and actual four-provider/browser/parallel tests unavailable; CI is required before merge. See [release smoke test](media-server-v2-smoke-test.md). No release published in this PR.
