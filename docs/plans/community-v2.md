# Community V2 — beta 48

Single member navigation item Community, common route-based tabs for Activity, Wishes, Events and News. Existing /club and /wishes routes, deep links, post/comment/report/reaction/vote, request links, eligibility and permissions are preserved. Wishes stays a separate page behind the shared tabs, with its own polling; disabled Wishes feature remains enforced. Events uses the existing member-scoped movie nights/challenges projection and RSVP route, with fixed internal return destination. News filters the authorized bounded activity feed (announcements/maintenance). No fake events, expanded history, or provider API requests on unrelated tabs. The existing member access highlights remain available.

Settings > Member portal: optional Wishes, Events and News tab visibility, defaults on. Activity is always available as the fallback. Visibility toggles are not authorization; old direct wishes links and events on My access remain, and activity can still include news and wishes. Existing functional Club/Wishes settings remain separate. No migration or dependency added for Community V2.

CI #1055 from the earlier feedback PR: SQL matrix failed because HTML member denial redirects rather than 403; now assert redirect and forbidden for staff lacking servers permission. Request SSR test now asserts both distinct new All labels. No authorization change.

CI #1057: Docker, Larastan, PostgreSQL and MariaDB passed; PHP 8.3/8.4 failed on the old standalone Wishes navigation expectation. Updated SSR regression to assert Community navigation, no standalone Wishes link, active Community on /wishes, and visible/hidden Wishes tab. New CI pending.

CI #1059: all 212 interface tests passed; Pint reported one ordered_imports violation in routes/admin.php. Applied the exact formatter diff (AdminUnmanagedUsersController after AdminTicketController), without changing behavior or disabling tests. npm audit also reports a moderate ECharts advisory, not a failing gate; investigate separately before stable. New exact-head CI pending.

## Verification
- [ ] Exact six-job CI, member route and existing permissions, SSR labels, translation checks.
- [ ] Mobile/desktop tabs and nav active state, query/back/forward, direct old links and hashes, settings changes.
- [ ] Live events, RSVP and challenges, news filtering/reactions and wishes vote/catalogue.
- [ ] Existing beta 48 feedback migration, server scans, imports, ignores, invitation status and admin navigation.
