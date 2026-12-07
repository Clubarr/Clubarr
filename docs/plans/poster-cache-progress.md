# IMP-021 — Request artwork cache optimization

Branch: perf/request-artwork-cache. Base: FIX-020 merged as f537534; approved implementation, not merge or release.

## Cache policy

| Item | Policy |
| --- | --- |
| Valid poster metadata | Fresh for 24 hours |
| Last known good metadata | Retained for up to 7 days from successful fetch, used during outage or concurrent refresh |
| Missing poster/title | 5 minutes, no source-wide cooldown |
| Provider exception | 60-second source cooldown for artwork lookups only |
| Duplicate in-flight lookup | Non-blocking per-title lock; recheck cache after acquisition; contenders return cached stale metadata or empty placeholder |
| Source change | HMAC fingerprint of provider, configured URL/key, server and direct content type; old entries expire naturally |

Lock lease covers the configured HTTP timeout and worst-case six attempts for the two Arr metadata reads, with a minimum 120 seconds. Cache failures degrade to optional empty artwork rather than bypassing locks and flooding remote integrations.

## Implementation
- [x] RequestArtwork: positive/negative cache, stale copy, source-scoped cooldown and single-flight lock. Preserve the existing allowlisted TMDB/TVDB poster proxy.
- [x] Prime from already retrieved Arr search results, Seerr search/detail responses and fresh trending responses only. Never fetch extra data merely to prime.
- [x] Read cached artwork in offline Seerr history; no extra provider calls in the fallback.
- [x] Regression tests: overlapping identical lookup, stale fallback, expiry, negative cache, cooldown across distinct cold titles, source changes, priming, unsafe poster rejection. Integration tests assert no extra lookup after direct catalogue/trending results, and retained offline Seerr posters.
- [x] Shared handoff, roadmap and changelog.
- [ ] Verify final PR CI (PHP 8.3/8.4, Pint/JS, Larastan, PostgreSQL, MariaDB and Docker).
- [ ] Measure real multi-worker response times and remote call counts; check placeholder recovery during contention and outages.

## Limitations
No new dependencies, migrations, UI texts, background jobs or availability caching. No change to request quotas, submission, playback or authorization. The 7-day lifetime is a maximum from the last successful artwork write; an authoritative missing result clears stale metadata. A first cold lookup can still wait for the integration; distinct cold IDs can still need individual calls, and concurrent distinct IDs may begin before a failure opens the cooldown. The existing club popularity cache may keep an empty poster for its 15-minute TTL. Tests simulate overlapping calls, not actual multi-process traffic. Tests were added first; local RED/GREEN and full runtime benchmark are not available in this chat, so CI must verify them before merge.
