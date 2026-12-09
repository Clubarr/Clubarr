# Production Readiness — RC preparation

Target the next combined beta after PRs #98–100. Preparation, not stable certification.

## Initial implementation
- Refuse to generate a new encryption key over a nonempty existing SQLite database without explicit APP_KEY; recover using original key.
- Extend disposable Docker smoke: key fingerprints across update/restart, missing-key refusal and recovery. Preserve all prior checks.
- Load and execute ARM64 PHP under QEMU in CI and before release push; verify essential extensions. AMD64 retains full container smoke.
- Verify both Linux architectures in published image tag manifests after push. A failed manifest check does not unpublish an image.
- Document consistent stopped backups, pinned-image rollback, external DB recovery, and RC release gates.

## Release gate (record evidence)
- [ ] Before 1.0 Stable, implement and verify [Release & Development Infrastructure V1](release-development-infrastructure.md): protected stable branch, isolated develop/release branches, channel-safe image publishing and update selection, separate Unraid test installation. This is an additional owner-approved gate; no existing gate removed.
- [ ] Six PR CI jobs successful on exact head; owner-approved merge.
- [ ] Exact target main commit has successful Tests workflow; record SHA and CI links.
- [ ] Release notes match merged changes; owner-approved release tag from tested commit.
- [ ] Docker release workflow successful, versioned image and beta tags verified, exact app version and digest, linux/amd64 + linux/arm64 manifest. Native ARM64 installation separately tested.
- [ ] Fresh install and update on disposable Unraid config (99:100), /up, clubarr:health, scheduler, queues and browser sign-in.
- [ ] Restore drill from matching config and encryption key, encrypted download and pre-migration SQLite backup; external PostgreSQL/MariaDB backup/restore with native tools. Record recovery time and data-loss window.
- [ ] Live Plex, Jellyfin, Emby and Silo accounts, permissions, invites, expiry, provider-specific playback and requests; Seerr/Sonarr/Radarr, mail, webhooks, plugin recovery mode.
- [ ] HTTPS, trusted proxies, secure cookies, 2FA, member isolation, staff boundaries, dependency audit, rate limits and secrets redaction; resolve critical/high blockers.
- [ ] Browser/mobile/tablet, Danish/English, light/dark, keyboard and reduced motion.
- [ ] Measure realistic DB/job p50/p95, CPU, memory, I/O; check retries and retention under concurrent workers.
- [ ] Known limitations and support instructions reviewed; owner approves RC1.

No new dependencies, migrations, permissions, provider API behavior, automatic release or rollback, or channel policy changes. Guard detects missing file on nonempty SQLite, not wrong explicit keys or missing external database keys. Empty SQLite startup remains allowed. ARM64 probe is emulated CLI only, not full native smoke. Manifest verification is after push. Exact CI, staging, restore, live providers, browser and benchmark checks pending.
