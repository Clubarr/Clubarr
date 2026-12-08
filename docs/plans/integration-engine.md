# Original roadmap milestone 9 — Integration Engine

Owner approved implementation on 2026-12-08. This is separate from theme phase 9.

## Goals

Reuse the existing ServerHttp, media driver contracts, SiteSettings, IntegrationHealth, automation and queue infrastructure. Keep the existing Laravel/Inertia/Vue stack and one-container Unraid deployment. All ten providers: Plex, Jellyfin, Emby, Silo, Seerr, Sonarr, Radarr, Tracearr, Tautulli and Discord.

## Delivery slices

1. Foundation: one built-in provider catalogue, shared global credentials and connection tests; preserve existing media and Discord authentication, encrypted settings and health identity. Explicitly prohibit retrying GET operations that mutate remote state.
2. Resilience: initial opt-in safe-read circuit and reactive Retry-After cooldown, followed by provider-specific rate-limit budgets, bounded backoff, per-connection recovery and health reporting. Distinguish auth failures, missing resources, invalid responses and transport errors. Never retry writes without verified idempotency; protect security actions from silent failure.
3. Contracts: shared connection result and capability catalogue, then all ten provider connection/auth fixtures and broader payload, redaction, errors, duplicate instances, concurrent work and outage recovery tests. Do not claim support for APIs without evidence.
4. Integration management: status, capabilities and diagnostics on existing admin pages, explicit connection identity; retain routes and permissions, no secrets in UI, logs or audit.
5. Inbound webhooks: initial native Seerr/Sonarr/Radarr receivers with dedicated bearer credentials, bounded payloads, finite deduplication, queued request hints and polling fallback. Extend to authenticated media-server events only with verified contracts; durable replay protection and safe polling reduction remain future gates. No unauthenticated remote mutations.
6. Extensible integrations: additive SDK 1 registration for external API adapters, shared transport and admin diagnostics without breaking the existing closed ServerType enum, persisted values or member access policies. Media-server driver replacement remains a separate design/migration task. Backend plugins remain trusted, not sandboxed. Real isolation is separate research, not a promise.
7. Verification: full CI on PHP 8.3/8.4, MariaDB and PostgreSQL, Docker amd64/arm64, load and live-service tests, browser checks, audit, changelog and owner-approved beta release.

No mandatory new service, no destructive migration, no unsupported capabilities invented. Preserve provider-specific semantics, existing tokens, request routing, identities and permissions.
