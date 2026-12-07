# IMP-021 — Request artwork cache optimization

PR #34 merged at 0500b11501f2efe6e57c5c0c226647cb1e3a9a50 after CI run 47948212255 passed all six jobs. Release and production load benchmark remain pending.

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
- [x] Verify final PR CI (PHP 8.3/8.4, Pint/JS, Larastan, PostgreSQL, MariaDB and Docker).
- [ ] Measure real multi-worker response times and remote call counts; check placeholder recovery during contention and outages.

## CI follow-up — PR #34

- Initial run [335](https://github.com/Lolles1911/Clubarr-next/actions/runs/47946691568): Docker passed; PHP 8.3/8.4, MariaDB and PostgreSQL failed on the Sonarr priming fixture (627 passed, one failed on PHP 8.3). Larastan reported two always-true/false conditions.
- The Sonarr fixture now explicitly sets `is_enabled` to true: the database supplies this default, but a newly created Eloquent instance does not automatically load it. Keep the production disabled-server guard.
- Replace direct nullable offset comparisons in the cache priming checks with an array/type guard in `hasFreshPoster()`. Mark the cache read impure because another worker can change its contents during lock acquisition. Keep the second check, lock and negative-cache behavior; no PHPStan ignore rules.
- Second run [337](https://github.com/Lolles1911/Clubarr-next/actions/runs/47947435303): PHP 8.3/8.4, MariaDB, PostgreSQL and Docker passed; Larastan still reported one always-false condition. The log did not expose a source line. Refactored the repeated fresh-cache/cooldown check into an explicitly impure `cachedOrCoolingDown()` helper, preserving both checks around lock acquisition. No analysis suppressions or change to cache policy. Final run [339](https://github.com/Lolles1911/Clubarr-next/actions/runs/47948212255) passed 6/6; merged after owner approval.

## Limitations
No new dependencies, migrations, UI texts, background jobs or availability caching. No change to request quotas, submission, playback or authorization. The 7-day lifetime is a maximum from the last successful artwork write; an authoritative missing result clears stale metadata. A first cold lookup can still wait for the integration; distinct cold IDs can still need individual calls, and concurrent distinct IDs may begin before a failure opens the cooldown. The existing club popularity cache may keep an empty poster for its 15-minute TTL. Tests simulate overlapping calls, not actual multi-process traffic. Tests were added first; local RED/GREEN and full runtime benchmark are not available in this chat, so CI must verify them before merge.
