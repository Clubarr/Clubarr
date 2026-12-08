# Performance & Optimization — first implementation

Target the next combined beta after PRs #98 and #99, subject to owner release decision. Preserve existing permission checks, provider-specific data, cache lifetime, retention and API shapes. No migrations or dependencies.

## Implemented
- Media analytics: one play aggregate replaces separate count, known duration, sum and distinct user counts; reuse it for coverage. Peak streams/bandwidth share a grouped query. Remove unused top-title aggregates. Existing cache TTL and key unchanged because output semantics are preserved.
- Member analytics: one in-period aggregate instead of count, exists and sum; null watch time remains unknown and measured zero stays zero.
- Job manager: grouped ready/delayed/reserved/oldest counts for all known queues in one SQL query, failed counts grouped too. Health shares the aggregate while keeping oldest wait across custom queues.
- Daily job chart: database groups by day and status instead of materializing all job history in PHP. Existing status counting retained.
- Browser navigation: coalesce focus/visibility events within 5 seconds and cancel hung requests after 15 seconds. Normal 30-second polling remains; no persistent shared user cache.
- Verification: two PHP query-budget regression tests and one JS polling test authored first; exact CI and browser load tests pending.

## Verification and remaining work
- [ ] Exact PR head six jobs, SQLite/PostgreSQL/MariaDB, Larastan/Pint, JS and Docker.
- [ ] Run EXPLAIN and measured p50/p95 before/after on realistic play/job history, check CPU, memory, I/O and database cache.
- [ ] Verify unknown/zero, guest/user counts, period/server filters, empty and custom queues, daily UTC buckets and both queue drivers.
- [ ] Benchmark existing poster cache, retention, plugin and integration workloads for Plex, Jellyfin, Emby and Silo. No cache invalidation/retention changes or additional index migration in this slice.
- [ ] Browser profiling on mobile/tablet/desktop, hidden-tab/focus and request timeout behavior.
- [ ] Unraid staging upgrade and restore drill; exact green main CI and owner-approved beta with AMD64/ARM64 verification.

No measured percentage speedup claimed. This is query/polling optimization, not a complete load test, index audit, cache rewrite or production-readiness certification. Existing percentile job statistics still materialize the selected time window. Full runtime and browser tests not available locally.

## CI #1042 follow-up

PHP 8.3/8.4 reported a Pint style issue in MediaAnalytics. MariaDB rejected the reserved SQL alias `delayed`, causing queue and health tests to fail. Rename the internal alias to `delayed_count` without changing the public field or aggregation, and use an explicit false comparison in the decision filter. Existing regression tests reproduce the SQL failure on MariaDB; no tests disabled. New CI pending.

CI #1044 confirmed MariaDB, PostgreSQL, Larastan and Docker passing. PHP 8.3/8.4 still failed Pint phpdoc_align. Corrected the PHPDoc spacing before `$facts` to match adjacent classes; no runtime change. Await exact new CI.
