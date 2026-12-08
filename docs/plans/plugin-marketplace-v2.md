# Plugin & Marketplace V2 — initial implementation

Owner requested the next plugin track after Security Center V2. Release number and combined beta sequencing remain to be decided. Preserve current SDK 1, manifest/registry formats, routes, server permission checks, trusted-code warning, package validation, signatures, checksum, recovery and existing rollback behavior. No dependencies or migrations.

| Phase | Initial slice |
| --- | --- |
| 1 Plugin Control Center | Installed counts, state/type/search filters and guarded single-click actions. Update count covers known bundled updates, not a live registry scan. |
| 2 Marketplace V2 | Availability filters and result count; version-specific signature badge. Reuses existing catalogue cards; no remote screenshots or tracking. |
| 3 Installer V2 | Confirmation of selected version/source/signature state, refuse incompatible registry versions before downloading; existing package and dependency validation remain authoritative. |
| 4 Settings Engine | Keep blank secrets, filter configuration payload to known manifest fields, reset unsaved changes and protect pending uninstall. |
| 5 Theme Marketplace | Existing scoped previews retained; compatible/installed/update filters apply to themes. No new preview renderer. |
| 6 Developer SDK | Compatibility guidance documented below and in docs/plugins/README.md. SDK 1 remains; no SDK 2 API or new hooks shipped. |
| 7 Security & Recovery | Trust checkbox scoped to source/id/version/checksum and reset on version changes; guard repeated operations; existing server trust and recovery safeguards remain. |
| 8 Verification | Five JS regressions and one PHP regression authored before implementation; full CI and practical verification pending. |

## Developer compatibility

Test the manifest and package with SDK 1. Keep the supported Clubarr version constraint accurate. Registry metadata describes the release but package validation remains authoritative. Never assume a signature means code is sandboxed. Use the existing integration SDK for declared provider capabilities including Plex, Jellyfin, Emby and Silo where supported.

## Verification checklist

- [ ] Exact PR head six CI jobs: PHP 8.3/8.4, Pint, JS, Larastan, PostgreSQL, MariaDB and Docker.
- [ ] Browser mobile/desktop, Danish/English, light/dark: filters, preview, confirm/version switch, busy and failure states.
- [ ] Verify approved version and checksum changes require renewed UI trust; server still verifies bytes and publisher signature.
- [ ] Test malformed packages, missing dependencies, incompatible versions, update failure/rollback, recovery marker and environment override on disposable staging.
- [ ] Test config secret retention, enable/disable, uninstall with and without retained data, role permissions, existing themes and language packs.
- [ ] Review SDK compatibility and actual integration capabilities, no unsupported features invented.
- [ ] Verify upgrade on Unraid and release images AMD64/ARM64; exact green main CI and separate release approval.

No local full runtime/browser/registry test execution. This is a bounded first implementation, not a full marketplace redesign, SDK version bump, transactional installer rewrite, or independent security audit. Recovery/rollback and dependency resolution continue to use existing engine; no new manual rollback UI. Practical tests outstanding.
