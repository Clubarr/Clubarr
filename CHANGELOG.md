# Changelog

## Unreleased

## 1.1.0

Standalone member and media administration release. Back up the configuration and database before upgrading. Existing members remain on legacy access authority unless explicitly migrated; Access Engine enforcement is opt-in and disabled by default.

- Access Engine foundation: scoped member/server/library grants, audited exceptions, read-only shadow import and comparison, finite single-use trials and consent-based free renewals. Controlled enforcement is limited to verified Jellyfin/Emby pilot accounts; Plex, Silo, family and unresolved accounts retain legacy authority. Review [the runbook](docs/access-engine-reconciliation.md) before activation. Real-server and production backup rehearsals remain necessary before using enforcement.
- Commerce retirement: Clubarr no longer includes the experimental payment runtime, checkout or financial schema; upgrades from Commerce development builds require the guarded preflight described in README. Existing ordinary membership and access remain independent of Paywarr. No native crypto payment gateway or Paywarr API integration is included.
- Plugin SDK: permission-checked extension pages and actions, signed non-executable assets, durable webhook inbox and transactional effect outbox, with SDK 1 compatibility retained.

- Seasons 1.1.0 adds optional seasonal/theme/custom effect colors, validates the data-only palette, and refreshes saved effects when a browser restores a cached page or receives a new settings revision. Existing presets and personal opt-out are preserved (#359, #363). Existing Seasons installations can update through the official plugin manager.

- Keep connection test feedback inside the editor, clear stale results when inputs change, and prefer an existing Arr integration when creating new request routing without changing legacy connections (#355, #356).

- Desktop member layout refinements: balanced home shortcuts and ticket contrast, consistent page widths, compact server and reaction cards, full-width support without guides, theme-aware statistics period controls and no misleading zero-duration chart. Home, Library and Discover reuse authorized recent/resume data, including recently watched titles from local account-scoped playback history and Library offers direct links for servers without member-scoped search (including Silo).

- Polish shared member controls and compact empty states, link personal recommendations to authorized library search, keep home playback actions restricted to active accounts and maintain desktop sidebar usability at short viewport heights.

- Standard public and member actions default to the shared outlined style; existing explicit overrides and theme manifests still win. Member utility links move to the mobile account menu and desktop pages share the same sidebar. Home keeps a single contextual access action, access management no longer loads club activity or inactive request quotas, and Discover provides a compact access notice, gated administrator controls and personal recommendation rails.

- Sign-in reports explicit connection failures rather than inferring failure from a completed redirect. Shared portal controls theme browser autofill; the empty member home uses a compact welcome and themed shortcuts, without duplicate Discover navigation or decorative horizon. Discover uses its navigation title and retains access checks.

- Member home opens with library search, a featured title and playback rails. A desktop sidebar keeps navigation available while membership and servers follow media on phones.
- Clubarr Standard pairs server access with membership and playback with activity. Shared member and public controls, posters, focus feedback and loading states now follow the updated V3 defaults and motion preferences.
- Member home now prioritizes active announcements by severity, with scheduling and optional per-member dismissal. The dashboard, navigation and server cards use shared theme geometry and clearer focus states.
- Invitations now open with a theme-aware cinema ticket, a short reveal and finite confetti. The welcome card supports compact screens, keyboard navigation and a static reduced-motion presentation.
- Theme Engine V3: admin, member and public pages, Blade views and emails take their presentation from the shared Theme Engine. Themes can set engine 3 component tokens and presets (spacing, radius, button style and geometry, card, control and navigation geometry, status glyphs, chart and layout values), all checked against a fixed list of allowed values. Existing engine 1 and 2 themes keep working unchanged, and safe mode turns all theme and custom CSS off.
- Theme Studio (System → Plugins): edit, save and preview one shared V3 draft in light and dark, copy an installed or bundled V3 theme into it, import a V3 manifest and export the saved draft as an unsigned theme ZIP. Saving or exporting never installs or activates a theme. A saved draft that no longer passes validation is reported at the top of Studio instead of being dropped silently, and export names that cannot be encoded return a validation error instead of a server error.
- Charts render only the reviewed chart types (line, bar, pie, heatmap) with escaped tooltips and an accessible table fallback; ECharts and ZRender are updated to 6.1.0 for GHSA-fgmj-fm8m-jvvx.

## 1.0.2

Security update. No new features and no database changes; updating is a normal image update.

- Update guzzlehttp/guzzle to 8.6.5 (with guzzlehttp/psr7 3.6.1) for two low advisories: response header lines misread as separate headers ([GHSA-q8xj-qg45-4pvq](https://github.com/guzzle/guzzle/security/advisories/GHSA-q8xj-qg45-4pvq)) and proxy credentials sent to tunnelled origins ([GHSA-fhrc-5gm6-wm85](https://github.com/guzzle/guzzle/security/advisories/GHSA-fhrc-5gm6-wm85)).
- Update laravel/framework to 13.46.0 for the moderate advisories published in December 2026 (open redirect, X-Forwarded-Prefix handling, `distinct` validation, whereRelation operator injection and others).
- Two Packagist advisories with malformed version ranges (PKSA-8qx3-n5y5-vvnd, PKSA-4hy6-m98j-dz9f) flag every Laravel 12/13 release; both are fixed in versions far below 13.46.0. They are ignored temporarily and only while Laravel is at least 13.46.0, until Packagist corrects them ([composer/packagist#2042](https://github.com/composer/packagist/issues/2042)).

## 1.0.1

Security update. No new features and no database changes; updating is a normal image update.

- Update nesbot/carbon to 3.15.2 for two moderate advisories where specially crafted input took quadratic CPU time: CarbonInterval::fromString() ([GHSA-5m4p-gmwq-gpww](https://github.com/advisories/GHSA-5m4p-gmwq-gpww)) and isoFormat()/translatedFormat() ([GHSA-2v85-79j8-g549](https://github.com/advisories/GHSA-2v85-79j8-g549)).

## 1.0.0

Clubarr 1.0, the first stable release. New installations start fresh with `ghcr.io/clubarr/clubarr:latest`. It contains everything in 1.0.0-rc.1 and the betas before it, and:

- New installations are named Clubarr: container `clubarr`, Unraid appdata `/mnt/user/appdata/clubarr`, Compose config `./clubarr-config`. Existing installations keep their container, config directory, database and encryption key.
- README, the Compose example and the Unraid template use the stable image; `:stable` and `:latest` point to the same verified release.
- Published images carry the OCI version label again; development images are stamped `X.Y.Z-dev.<commit>`.
- Support is on GitHub: issue forms for bugs and feature requests, Discussions for questions, private vulnerability reporting for security problems.
- Known limitation: `php artisan tinker` needs `-e HOME=/tmp` when run as the `clubarr` user (fixed in 1.0.1).

## 1.0.0-rc.1

First release candidate for Clubarr 1.0. Feature freeze: from here on only stability, security, bug fixes and release verification until 1.0.0. It contains everything since 0.35.0-beta (betas 0.36 to 0.53), listed below, and:

- Stable installations are never offered a prerelease as an update; beta and RC installations still see newer prereleases and stable releases.
- Docker images are published per channel: stable tags set `X.Y.Z`, `X.Y`, `X`, `stable` and `latest` only for the newest stable release; beta and RC tags set the exact version and `beta`; `develop` builds set `sha-<commit>` and `dev`. Publishing requires all six CI jobs on that exact commit and never overwrites a published version.
- The official image is `ghcr.io/clubarr/clubarr` (see docs/repository-migration.md).
- Open integration Add/Edit in a responsive dialog instead of an offscreen inline form.

- Polish the public landing page and member/admin layouts: simpler Home, access filters, compact Discover and request history, grouped integrations, clearer historical access observations and responsive statistics.

- Simplify integration management with Add/Edit/Remove, shared Arr connection cards, automatic service probes, strict Sonarr/Radarr provider detection, manual tests and status refresh.

- Revalidate native playback ownership before automatic remote enforcement, use native-only play evidence for sharing risk, and bound Silo history pagination without accepting failed partial results.

- Add opt-in native Silo WebSocket refresh hints, a bounded read-only cross-source history review and verified native playback-observed workflow triggers.

- Add opt-in Tracearr lifecycle SSE refresh hints, capability-checked native Silo termination, scheduled mapped history, stable native Silo history identity and source-change automation events.

- Share native live observations with the member devices page, revalidate native stop ownership, show monitoring diagnostics, guard legacy controls and reconcile exact measured Silo history.

- Discover and select Tracearr servers by provider, validate changed mappings, correlate finalized history using exact provider account IDs and avoid reimporting stable Tracearr chains with revised start times.

- Add per-server native/Tracearr monitoring policy with explicit mapping, native-first fallback, source labels and finalized history source boundaries.

- Add native Silo v2 live playback observations to the existing session collector, with capability detection, strict pagination and history overlap protection. Older Silo servers retain history and account management.

- Unify Club and Wishes into Community navigation with Activity, Wishes, Events and News tabs, existing movie-night RSVP and challenge progress, and optional administrator tab visibility.

- Distinguish member request filters, fix discover poster grid flow and exclude exhausted invitation visits from stalled joins.
- Add unmanaged user review by media server with scan, import, existing member link and reversible ignore; compact admin navigation into expandable groups.

- Protect existing SQLite installations from silent encryption-key replacement, extend upgrade/recovery smoke checks, verify ARM64 runtime and published image platforms, and document safe rollback and RC verification.

- Reduce repeated analytics and queue count queries, aggregate daily job charts in the database, and coalesce navigation refresh events with a request timeout.

- Refresh member home with a responsive hero and linked-account overview, server filters, request shortcuts, viewing-title search, session confirmation and admin portal display settings (visibility only).

- Improve system maintenance with health state counts, limited diagnostic summary, ready/delayed job counts, queue-scoped timings, backup history filters and stale restore preview protection, cached update-status wording and applied audit export filters.

- Improve plugin management and marketplace filters, selected-version trust and install review, compatible-release preflight, configuration reset and guarded plugin actions. Preserve SDK 1 and existing recovery behavior.

- Improve Security Center with distinct suspension counts, review-note confirmations, risk observation timestamps, device filters, confirmations for device/session changes, truthful missing-session errors and unsaved settings reset.

- Improve Insights with chart metric selection, preserved server-filter date ranges, observed watch-time coverage, local ranking/search, live refresh controls and deadlines, server health filters and permission-scoped report section downloads. Reject impossible custom calendar dates.

- Add Notification Center V2: recorded administrator-channel delivery states and history, per-event routing, optional duplicate-alert cooldown, editable request-ready mail and sample previews, private in-app member notes and read controls. Existing channels and security emails remain; delivery acceptance is not a receipt.

- Harden automation execution against stale cancellation and approval updates, premature retries, failed-condition branch traversal, duplicate recovery claims and overlapping member/request/account workflows.

- Improve automation run monitoring with recorded step counts, elapsed time, step filters, pausable refresh, explicit stopped state and permission-aware approval/retry controls.

- Expand the automation template library to twelve built-in templates with search, category filters, step previews, setup and approval hints, and permission-aware selection. Install as disabled drafts.

- Add automation nodes for approved member request quota overrides, saved quota conditions and local request status conditions, with existing permission and dry-run safeguards.

- Add eight existing audit-event triggers for invitations, membership extensions, requests and media server synchronization, grouped event selection and safer malformed-trigger validation.

- Improve the visual workflow editor with graph undo/redo, automatic arrangement, step navigation, palette type filters and race-safe server validation feedback.

- Redesign the automation control center with responsive workflow cards, independent search/state filters, pending-run shortcuts and production-only activity counts.

- Reduce dashboard live playback payloads to eight detail records while preserving full measured totals, expire failed observations and scope legacy dashboard diagnostic links to authorized destinations.

- Save personal dashboard widget order, widths and visibility to each staff account, with explicit save, cancel and reset, validated preferences and protected attention/system visibility.

- Add a searchable, severity-filtered dashboard attention center with safe review links, compact prioritized previews and a permission-scoped upcoming membership expiry warning.

- Add independent interactive dashboard chart ranges, recorded totals, completed-period comparisons and accessible inspection of individual member, request and background-job periods.

- Replace the admin dashboard stream preview with a permission-scoped, automatically refreshed collector-based playback widget, measured server coverage, playback details and stale-observation protection.

- Add an editable dashboard widget grid with accessible reordering, responsive half/full widths and reset, preserving existing sections and permission boundaries.

- Redesign the admin dashboard with a responsive recorded-status command overview, larger key figures, grouped operations and analytics, server cards and clearer stream snapshot evidence.

- Fix cramped mobile directory tables with responsive member cards, readable identities and retained status, quota, selection and management actions.

- Reject library changes for unlinked server accounts and add final member access regressions and beta verification checklist.

- Harden individual member library changes and server-account removal with shared reconciliation locking, stale library-draft detection, refreshed authorization and safer error messages.

- Improve existing-account import and staged migration with searchable candidates, fresh refresh, account review, duplicate-destination protection and explicit confirmation without automatic source removal.

- Add a membership lifecycle overview with saved suspension, expiry and inactivity evidence, protected renewal-date suggestions, and confirmation before changing a member's end date.

- Explain saved membership policies, current group defaults and individual request overrides, highlight mismatches and add rule review and confirmation to the group editor.

- Improve member Access Manager with explicit saved library scope, missing catalogue selections, provider-aware edit modes, review and confirmation of library changes, and disabled-server mutation protection.

- Add an individual Member Dashboard V2 with membership and expiry summary, saved server account states, request quota and stream limit, section shortcuts and a read-only interface for staff without member management permission.

- Add a responsive Member Control Center with saved membership lifecycle counts, seven-day expiration and missing active server filters. Preserve existing member directory actions and hide bulk management controls from read-only staff.

- Return safe unavailable responses for invalid Arr connection configuration in request download, queue and refresh tools; add request recovery regressions and a release verification checklist.

- Harden request submission replay validation, restrict scheduled processing to valid direct requests, and recheck webhook destination linkage under the existing request lock. Preserve same-request retries and prevent mismatched submission references from being accepted as successful.

- Explain current request provider and quota policy in the Request Control Center, and show permission-gated member quota, group defaults, individual overrides and eligibility in the Request Manager. Existing policy enforcement and Seerr approval boundaries remain unchanged.

- Add an explicit read-only download observation to the admin Request Manager with scoped Arr queue evidence, known byte progress, incomplete/unavailable states and clear separation from recorded import and playback confirmation.

- Add a two-step member Request Builder with missing-episode selection, exact review of quoted request units and projected remaining quota, explicit confirmation, and automatic review invalidation when the selection or context changes. Existing server-side checks and safe retry semantics remain authoritative.

- Refresh member discovery with a featured title from the existing popular catalogue, responsive poster grid or row, film/series filters, explicit empty states and more accessible catalogue search. Preserve selected request destination and distinct catalogue identities.

- Add an individual Request Manager page with recorded lifecycle evidence, requested/imported/playable episodes, quota and refunds, permission-gated recent request audit actions and existing safe retry scheduling. No live provider status is inferred.

- Upgrade the existing request queue to Request Control Center with stored request totals, pipeline, quota accounting, searchable/filterable history, source and origin labels, and explicit import versus playback confirmation. Existing Arr troubleshooting remains available on demand.

- Complete Media Server Engine V2 release preparation: align legacy server health with fresh observations, prevent disabled server maintenance and ambiguous remote user imports, and document provider-specific verification and release gates.

- Harden media server reconciliation with per-server locking, transactional catalogue updates, delayed confirmation of missing libraries, malformed-list and Silo pagination guards, pending-activation diagnostics and safe recovery through the existing sync schedule.

- Upgrade existing Live Activity with server-scoped dashboard links and KPIs, shared snapshot freshness, explicit unavailable/historical states, client/state/search filters, identified viewers and bandwidth coverage. Hide raw collection errors and stop treating old or unreported observations as current.

- Add a dedicated Library Manager with searchable stored library catalogue, account and invitation scope references, missing-selection warnings and a confirmed library-only sync with its own heartbeat. Preserve existing permission editors and provider capabilities.

- Add server-specific user management with linked account search, state filters, permission-aware account links and a review-first remote import flow. Surface scan failures, reject stale selections, and prevent automatic import into administrator accounts or duplicate same-server memberships.

- Add a four-step Media Server Connection Wizard with provider-specific setup, existing Plex discovery and sign-in, draft-bound connection preview, member address and capacity review; retain independent save validation and direct existing-server editing.

- Retry transient integration health index lock contention within a bounded three-attempt budget; retain best-effort observation recording and the strict concurrent load test.

- Add an individual Media Server Dashboard V2 with overview, account counts, stored libraries, permission-gated playback breakdown and health history, capability descriptions and direct links to existing settings and sync tools.

- Add Media Server Control Center V2 with responsive provider cards, health freshness, seat capacity including reserved waitlist seats, global summary and server-side filters. Reuse stored latency, sync heartbeat and permission-gated cached playback counts; never show missing activity as zero.

- Serialize application approvals, renewals and declines with database transactions. Record incomplete invitation cleanup safely in admin details and report pending activation failures even if server user sync succeeds. Add invitation beta verification checklist.

- Harden invitation creation and redemption: validate template readiness across API, automation, members, waiting list and applications; save approval state atomically and ignore stale decisions; refuse changed access scope before reserving. Keep local onboarding and group rules in the redemption transaction and record post-join failures separately instead of repeating account creation.

- Refresh the recipient invitation and member onboarding experience with mobile server cards, actual guide progress, clearer account setup, and current server readiness counts. Do not mark disabled servers or expired memberships ready or show unavailable onboarding setup/watch links.

- Add Invitation Templates V2 with dedicated template library, readiness warnings, access summary, quick reuse, duplicate draft and bulk actions. Prevent admin direct/bulk creation from templates with missing libraries, disabled or absent servers.

- Add Invitation Builder V2: quick creation from saved templates, four-step guided setup, link and member access presets, restricted-library validation, explicit recipient draft and complete access review. Preserve existing create endpoint, link sharing and redemption.

- Refresh admin Invitations with a responsive Control Center, separate approval/activation/stalled filters, dedicated template/redeemed views, and compact recorded delivery, visit, redemption and server-account activity. Retain the existing builder, link actions and access rules.

- Improve Integration Control Center mobile layout with compact status grid, wrapping connection cards, expandable diagnostics and separate failed/stale observations. Add full-admin inbound webhook management with encrypted secret rotation, explicit disable and environment compatibility, plus recent processed events from the audit log.

- Fix Docker release version reporting: stamp the normalized release tag into the image and use it in Laravel's version, update checks and plugin compatibility. Test that the booted application matches the image label before and after restart.

- Add an additive plugin Integration SDK for namespaced external API adapters, encrypted configuration, shared HTTP/resilience and Control Center diagnostics and explicit read-only connection tests. Requires declared integrations/http permissions; existing media types and access contracts remain unchanged.

- Add opt-in inbound Seerr, Sonarr and Radarr notification endpoints with dedicated bearer secrets, event allowlists, bounded JSON, short duplicate suppression and queued normalized events for workflows. Arr import notifications bring matching pending request checks forward; normal polling remains enabled and verifies availability.

- Add an Integration Control Center on the existing connections page with provider and per-server connection cards, sampled call duration, latest success/failure, stale observations, read-circuit state, capability lists and searchable status filters. Preserve existing settings and permissions; refresh does not contact remote services.

- Standardize connection test results and adapter capability metadata across Plex, Jellyfin, Emby, Silo, Seerr, Sonarr, Radarr, Tracearr, Tautulli and Discord. Reuse existing authenticated probes, leave unknown versions unavailable, and preserve the existing admin forms and permissions.

- Add an opt-in shared-cache circuit breaker for integration reads, with a single recovery probe, bounded exponential cooldown and HTTP Retry-After handling for rate limits. Local cooldowns are distinguishable from remote failures; writes and state-changing GET requests are never blocked by the read circuit.

- Begin Integration Engine: centralize the ten built-in provider identifiers, global connection settings and connection tests while preserving the existing provider adapters. Do not retry Tautulli session termination, which uses GET despite changing remote state.

- Add direct Mail, Website and Community navigation, plus links to existing administration tools. Save collapsible categories and up to 20 ordered favorites on the admin account, respect route permissions, highlight nested pages correctly and search all authorized built-in navigation pages even when their categories are closed.

- Align older Settings, Mail and Website administration screens with the existing admin design system. Reuse section tabs, panels, notices and accessible form fields, with consistent validation summaries and saving feedback. Keep existing mail tests, site editing, uploads and backup operations unchanged.

- Save personal light/dark display choices on the account independently for the member portal and admin area. Existing browser/system defaults remain until the user chooses a mode. Account preferences take priority on signed-in Inertia pages, without changing global themes or guest browser choices.

- Retain the integration health index while services are actively observed. Automatically compact expired entries hourly and remove obsolete configured-provider observations after settings or server changes, while preserving shared connections and audit history. Show the real last failure time and last success in System Health. Distinguish same-host services on different ports and protocols; allow exact endpoint status removal. Discard ambiguous pre-upgrade cached observations rather than attributing them to the wrong port.

- Reduce duplicate request-artwork lookups with shared non-blocking locks, source-specific cache identities, a short outage cooldown and bounded stale poster retention. Reuse already fetched catalogue metadata and keep previously cached posters visible in offline Seerr request history.

- Keep Sonarr TVDB series identifiers separate from Seerr TMDB series identifiers in Discovery, history and title lookup. Search by title when switching to an incompatible catalogue rather than opening an unrelated series; stale explicit identifier namespaces are rejected before contacting the provider. Movies continue to share TMDB identity.

- Reject stale bundled plugin versions selected in Marketplace. Do not register installs whose files failed to move into place, overwrite unregistered plugin folders, or replace a plugin without a successful backup. If rollback cannot restore files, retain the backup, mark the plugin failed and prevent activation while its manifest is missing.

- Add an interactive theme gallery in Marketplace and installed theme details: light/dark samples, scope preview, motion controls, replay and reset, and direct application of an enabled compatible installed theme version to a single area. Global member/public effects are saved only when explicitly selected. Third-party registry theme previews appear after installation; samples do not execute plugin code or display real member data.

- Add access policies: rules globally, per media server, member group, membership (with or without an end date) or member, with priorities and individual exceptions. Rules cover streams and transcodes at once, devices, allowed servers and libraries, IP and country allow/deny lists, allowed times, Direct Play only / Direct Stream / transcoding, highest resolution and bitrate. Each member's page shows which rules apply and which policy set each.
- Add enforcement with safeguards: new policies only watch; dry-run, grace periods, cooldowns and a step-by-step ladder (record, warn the member, tell the admins, stop the stream, suspend with automatic reactivation, revoke, ask for review). Suspending and revoking need an explicit global switch, the policy's own permission and, by default, an admin's approval; many members at once are held for review; admins and exempt members are never touched. Rules a server can't act on are marked "monitored only".
- Stop streams on Jellyfin, Emby and Plex (Plex Pass) where a policy says so, show messages on Jellyfin/Emby screens, and have Jellyfin/Emby refuse transcoding, Direct Stream or high bitrates themselves.
- Add account sharing detection: rule-based signals (two places at once, many networks or devices, country changes and impossible travel with optional geolocation, unusual activity, repeated violations) with a 0-100 risk score and an explanation per signal. It allows for households, LAN, VPNs and mobile data, needs two signals, and never sanctions by itself.
- Add the Security Center: open events, violations, sharing cases, risk, suspended members, held actions, new devices, failed sign-ins, active streams and sign-ins; acknowledge, resolve, dismiss; enforcement history; member security profiles with devices and sessions (trust, block, sign out everywhere). IP addresses are masked unless revealed, which is audited.
- Members see their own media devices, browsers and sign-ins, can sign out other browsers, report a device that isn't theirs, and download what Clubarr keeps about them.
- Add privacy controls: IP addresses cleared after 30 days by default, unused devices after 180, old security history after 365; geolocation is optional and fully local (an imported free country file; no IP is sent anywhere).
- Security events are workflow triggers and webhook events, and can be sent to the admins' alert channels. Plugins can add access rules, risk signals, enforcement actions, security event handlers and Security Center cards.

## 0.35.0-beta

- Add plugins: extensions (PHP code that adds workflow steps, dashboard widgets, navigation links, event hooks, analytics cards, report sections and API endpoints through SDK 1), themes and language packs, installed under System → Plugins and kept in `/config/plugins` across container updates. Extension plugins are trusted code with Clubarr's full access, not sandboxed; themes and language packs are data only.
- Every package is checked before anything is written (size, paths, links, file types, manifest, compatibility, dependencies, PHP syntax). Plugins signed with a trusted publisher key (ed25519) are verified; anything else needs the admin to confirm they trust its author. New plugins start disabled; updates roll back by themselves when they fail; uninstalling keeps the plugin's data unless the admin asks to remove it; a plugin that fails to start is switched off with its error while Clubarr carries on; recovery mode runs no plugin code.
- Add a marketplace: the plugins shipped with Clubarr and registries the admin adds (a JSON file on any public https address, e.g. in a GitHub repository), with search, categories, version history, compatibility and verified badges. No central service and no registry by default. Clubarr checks for updates once a day and tells the admins; it never installs on its own.
- Ship four official plugins: Prometheus metrics for external monitoring, an example plugin using every extension point, the Nordic theme and a partial Norwegian language pack.
- Add Settings → Languages: turn languages on and off, choose the site's language and the one new members start in, see each language's coverage, and install language packs that update without a Clubarr update or restart. At least one language stays on, members only choose languages that are on, and missing texts fall back to English.
- Add theme plugins (a base theme with checked colours, radius and font for light and dark) and plugin widgets on the dashboard in an order the admin sets.
- Add outgoing webhooks for the events workflows start from: signed with HMAC-SHA256, retried with growing waits, with a delivery history, a test button and a workflow step "Send to a webhook".
- API keys can be limited to scopes and given their own request limit; keys made before keep working exactly as before. Add `/api/v1/openapi.json`, `/api/v1/webhooks`, and plugin endpoints under `/api/v1/plugins/…`.

## 0.34.0-beta

- Add Insights: Clubarr now records what plays on Jellyfin, Emby and Plex itself (every minute by default, configurable), reads Silo's play history per member, and can import Tracearr or Tautulli history (`php artisan clubarr:import-activity`). Nothing extra to install.
- Add a live activity center: every stream with artwork, member, server, client and device, progress, direct play / direct stream / transcode with reason and hardware, codecs, resolution, bitrate and total bandwidth, with filters. It reads Clubarr's own collected picture, so opening it never adds load on the servers.
- Add analytics for 24 hours, 7, 30, 90 days or chosen dates, compared with the period before: plays, hours, unique viewers, peak streams and bandwidth, a weekday-by-hour heatmap, top titles, libraries, devices and platforms, how things play, per server and per source; members (active, new, ended, ending soon, retention, onboarding completion, top watchers and requesters, per-member activity); requests (status, processing time, top titles and members, quota use, per source); and automation (success and failure rates, run time, retries, failed steps, slowest runs, upcoming).
- Add server health: answering, response time, uptime over 24 hours, 7 and 30 days, version, last sync, live sessions, errors and status changes, plus every integration's state.
- Add an alert center: thresholds for offline servers, slow answers, failing integrations, failed workflows, many streams, many transcodes, missing syncs and statistics that can't be collected, each with a severity and cooldown. One alert per problem, acknowledged by an admin, closed by itself when the problem is gone. Alerts go to the existing alert channels from a chosen severity, and can start workflows.
- Add reports for any period with comparison, as CSV or JSON, and a daily, weekly or monthly report by mail for each admin who turns it on. Reports show only what the reader's role may see.
- Members see the plays Clubarr stored about them on their statistics page and can delete them; admins can delete a member's history. Plays are kept 365 days, samples 30 days and daily sums three years by default.

## 0.33.0-beta

- Add workflows: automations an admin builds from triggers (something happens in Clubarr, a schedule, a number of days around a membership's end, or by hand), conditions with yes/no branches, actions and waits. Actions extend or end access, disable, enable or remove a member's user on Plex, Jellyfin, Emby or Silo, change libraries where the server allows it, sync and check servers, send server invitations from a template, notify members by their own channel choices, alert the admins, and approve or decline Seerr requests made through Clubarr.
- Add a visual workflow builder: drag steps onto a canvas and connect them (or add and connect them by keyboard), configure each step, see problems as you build, save versions and restore earlier ones, test with a dry-run for a chosen member, import and export, and start from seven templates.
- Add an automation dashboard under System: active and inactive workflows, success rate, failed runs, runs waiting for approval, what is coming up, what each media server lets a workflow do, and every run with search, filters, a step-by-step view, retry, approve and stop.
- Runs never repeat a step that succeeded, retry failing steps with growing waits, survive a container restart, never start twice for the same event, and stop at a depth limit when workflows start each other. Steps that take access away can wait for an admin's approval, and a scheduled sweep that would act on more members than the limit waits as a whole. A workflow never does more than the admin who saves, enables or approves it may do by hand; a new permission, "Workflows", is given to full admins and Operators.
- The existing automatic tasks (expiry, inactivity, sync, reminders) work exactly as before.

## 0.32.0-beta

- Redesign the member area and the public pages (sign-in, invitation, apply, password reset, claim, waiting list): light and dark mode, the club's colour and font, consistent cards, statuses, empty states and dialogs, built for phones first. Admin pages are unchanged.
- Show members their membership at a glance on the home page: days left, what to do next when something needs attention, continue watching, servers, requests and watch time.
- Add a get-started guide that follows each member's real account state and device, with progress they can come back to. Members from before the update are not asked.
- Turn the profile into tabs for profile and language, security, notifications and membership. Members choose per kind whether they get mail, push or Discord messages.
- Show popular and upcoming titles on the requests page, a details dialog with where a title stands, filters for my requests and the weekly quota. When Seerr does not answer, the requests Clubarr saved are shown instead of an empty list.
- Let each member choose their language, and translate every member page, message and member mail into Danish.
- Fix popular titles leaving out requests made through Seerr and merging different series requested directly, and a declined or cancelled request keeping a title marked as requested.

## 0.31.0-beta

- Redesign the admin area as the Admin Control Center: light and dark mode, a collapsible sidebar grouped by area, Ctrl/Cmd+K search for pages, members, invitations, servers and support, and consistent tables, forms, dialogs, status badges, skeletons and empty states. Member pages are unchanged.
- Add a dashboard with a prioritized attention list, membership, invitation, waiting-list, request and backup numbers, media server status, weekly charts, recent activity and quick actions.
- Add System health (database and WAL, disk space, queue workers, scheduler, backups, media servers, outside services, installed and newest version) and Jobs & queues (running, waiting and failed jobs per queue, history, timings, retry without secrets in errors).
- Add a Backup center: scheduled backups (every 6 or 12 hours, daily or weekly) with how many to keep, a second folder, verifying a backup without restoring it, and a restore preview before a confirmed restore.
- Filter the audit log by text, area, action, person and dates, and export it as CSV.
- Add staff roles with granular permissions (Support, Operator, Auditor and custom roles), checked on the server for every admin route. Existing admins and moderators keep exactly what they had.

## 0.29.0-beta

- Run on Alpine 3.24 and PHP 8.4, and install dependencies against the PHP the image runs. Stop gracefully within 30 seconds; the Unraid template and Compose example allow for it.
- Copy the database to `/config/backups` before an update migrates it, and stop instead of migrating if the copy can't be made. Restore it under Settings → Backup.
- Run SQLite in WAL mode with a busy timeout, so pages, the queue and the scheduler no longer block each other. Index every foreign key. Restores are safe in WAL mode and restart the queue worker.
- Retry media server reads after a refused connection or a 429/502/503/504. Writes and timeouts are not repeated.
- Report the container unhealthy when the database can't be read. Remove tokens, keys and passwords from every log line.
- Fix the update check, which found no releases after the repository was renamed, and the repository links in the image and the Unraid template.
- Fix member invitations awaiting approval on PostgreSQL and MariaDB. Every test now runs on both, and every pull request builds, updates and restarts the Docker image.

## 0.28.0-beta

- Coordinate invitation redemption and waiting-list reservations so simultaneous requests cannot claim the same last place. Show reservation expiry in Admissions and retry failed application emails using the original invitation.
- Compare Clubarr access with the live account on each media server and reconcile individual accounts. For Jellyfin and Emby, copy observed libraries into Clubarr or apply the saved selection to the server.
- Keep server health and the time of the last successful playback update visible during a telemetry outage. Mark previous stream data as last reported and show hardware acceleration when reported.

## 0.27.0-beta

- Show watch links for playable films and distinguish missing episodes from episodes that are already requested. Check current availability again when submitting a request.
- Open unread support conversations directly from the navigation badge and link notification emails to the relevant ticket.
- Show Plex and Arr retry information and recent mail delivery failures under Management checks.
- Filter members by media server, preview who a bulk change affects, and retry failed member changes without applying an access extension twice.

## 0.26.0-beta

- Show each member’s media server status and saved library access in one place. Check a single server, compare observed Jellyfin or Emby libraries, send a setup reminder, or replace an unavailable Silo setup link.
- Link directly to a member’s server setup from invitation progress.

## 0.25.0-beta

- Add an Automation dashboard for server capacity, inactivity rules, warnings, approval and preview. Support member and group exceptions and independent server pauses.
- Let applicants choose separate server queues. Configure reservation length and return priority, restore paused access from a signed invitation, and retry failed email delivery.

## 0.24.0-beta

- Let applicants choose one, several or all active servers, with or without a configured package.
- Count Clubarr visits and verified media activity before automatically pausing inactive members and freeing seats.
- Align the Appearance, front page and settings layouts and improve public sign-in and form controls on narrow screens.

## 0.23.0-beta

- Rebuild Requests to match: the weekly quota as a ring in the page header, catalogue results as a poster grid with their availability, request history as cards that show progress at a glance, and placeholder cards while a search runs.
- Rebuild the member home page: a hero with the title to resume, posters and progress for continue watching, server cards that show their state at a glance, and an animated weekly request quota. Sections fade in as they are reached, and everything holds still for members who ask for reduced motion.

## 0.22.0-beta

- Use one shared request pipeline with Radarr for films and Sonarr for series, or Seerr for both. Show links to accessible media libraries and let members with quota start a request from a wish.
- Retry transient catalogue errors and load playback links separately.
- Show posters in Club and link activity to the relevant wish or new titles.
- Schedule separate opening times for the public home page and applications. Enable the application link when applications open.
- Refresh the application form, invitation editor, member group colours and support conversations.

## 0.21.0-beta

- Guide admins through single-use links, shareable invitations and templates, with a review of selected servers, libraries, expiry and limits before sharing.
- Show unread support conversations for members and staff. Add navigation counts for reports, pending approvals, ready requests and other actions that need attention.

## 0.20.0-beta

- Show playback and request actions per destination in the catalogue, and add progress, deadlines and watch links to recent requests on the member home page.
- Show live playback and bitrate in Management, add an admin request and import queue, and explain request access per server on member accounts.
- Show library confirmation for queued wishes and link directly to posting, moderation and settings from Club.

## 0.19.0-beta

- Show catalogue and request history errors in their own sections with separate retry buttons.
- Mark films and complete series already in the selected Radarr or Sonarr library as available and let members request missing episodes for partially available series.

## 0.18.0-beta

- Show film and series posters in the Radarr and Sonarr request catalogues.

## 0.17.0-beta

- Show request errors at the failing step and let members verify whether a submission was saved before retrying.

## 0.16.0-beta

- Let full admins enable request access for their own account directly from Requests.
- Let admins send catalogue wishes to configured Sonarr or Radarr destinations and show their import progress on the wish.

## 0.15.0-beta

- Keep Requests visible in member navigation and show why requests are unavailable.
- Add request status and quota filters to Members, and expose membership controls for administrators.
- Look up wishes using Radarr and Sonarr and save title, year and poster.
- Add live streams, per-server status, playback details and a recent stream chart to admin statistics.
- Show request permissions, weekly quota and server readiness on member profiles. Let admins edit request access for their own accounts and override group defaults for individual members.

## 0.14.0-beta

- Filter request history by server, follow individual episodes and see confirmed playback separately from Sonarr and Radarr imports.
- Notify members of ready requests in Clubarr and optionally by email.
- Search member libraries from the dashboard, open matches on the right server and carry a title into the request form.
- Show in-progress viewing, availability on direct requests and a recheck and support link for pending server access.
- Put media server access, setup actions and the request quota on the member home page.
- Show the request cost before confirmation and add server-type filters and recent viewing to member statistics.

## 0.13.0-beta

- Add members with existing media server access directly from Members.
- Show administrator accounts by default for full admins, and mark their own account.
- Show recorded invitation delivery, redemptions and current server access in admin.
- Show Plex playback mode, reported buffering, codecs, bitrate and hardware acceleration from Tautulli in Management.

## 0.12.0-beta

- Move settings, backups, SMTP, IMAP, mail texts, mail log and newsletters to Vue.
- Remove Filament and Livewire from the application and Docker image.

## 0.11.0-beta

- Move the front page editor, appearance, public pages and picture library to Vue.
- Move integrations, admin notifications and API key management to Vue.

## 0.10.0-beta

- Move club moderation, movie nights, challenges, member messages and admin viewing statistics to Vue.

## 0.9.0-beta

- Move member groups, onboarding guide steps and bundles, maintenance and checks to Vue.
- Remove the old Filament invitation and media server pages and route their old URLs to Vue.

## 0.8.0-beta

- Move applications, replacement invitation links and waiting list administration to Vue.

## 0.7.0-beta

- Move support tickets, access extension requests and member wishes to Vue.

## 0.6.0-beta

- Finish moving member administration to Vue, including batch actions, CSV export, password resets and linking existing server accounts.

## 0.5.0-beta

- Add Vue screens for member accounts, library access, invitation editing and progress, and media server operations including Plex sign-in.
- Move the Management dashboard to Vue and give administrators direct access to the tools available to their role.

## 0.4.0-beta

- Move first-time setup, sign-in, password reset, two-factor setup, member profiles and public invitations to Vue.
- Move applications, waiting lists, guest support, account claims, friend invitations and viewing devices to Vue.
- Move the audit log into the Vue admin workspace and remove the separate member panel.

## 0.3.0-beta

- Move My access, Club, Wishes, Help and Get started into the Vue member workspace and keep detailed viewing statistics in the same design.
- Send the Plex sharing options explicitly when redeeming an invitation, and record safe failure reasons in the admin log.

## 0.2.0-beta

- Connect Sonarr and Radarr to individual media servers so eligible members can request without Seerr.
- Let members choose episodes or a whole season and return weekly request quota for items still missing at the configured deadline.
- Configure media servers and API integrations in the admin workspace.
- Save invitation templates and create batches of single-use links in the invitations workspace.
- Preserve encrypted request connections and invitation links when restoring a backup to another installation.

## 0.1.0-beta

- Show the member and admin workspaces by default after login.
- Open the new invitations, members and server directories at their usual addresses.
- Create invitations for multiple servers with library selection and optional Seerr access.
- Give eligible members a Requests workspace with title search, remaining quota and request history.
- Provide separate Docker and Unraid installation settings for Clubarr Next.
