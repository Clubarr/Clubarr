# IMP-024 — Admin UI consistency

Base: main a93b44f (PR #36 merged). Branch: feature/admin-ui-consistency. Owner approved implementation, not merge/release.

## Scope and implementation

- [x] Migrate eight legacy page components: AdminSettings, AdminMailSettings (mail settings and texts), AdminMailLog, AdminWebsiteLook, AdminFrontPage, AdminSitePage, AdminSitePages, AdminSitePictures.
- [x] Reuse the established PageHeader, Panel, Notice, EmptyState and existing cx-tabs/cx-btn/cx-field tokens. Use responsive grids and wrap actions at narrow widths, not a new theme or a different admin shell.
- [x] Share website and settings tab navigation; preserve original hrefs and aria-current. Convert legacy backup subpage panels without changing backup operations or restore confirmation.
- [x] Shared SettingsActions provides validation summary, submitting state and save label without nested forms. Shared AdminSettingFields associates help/error IDs with checkbox, textarea, select and input controls; preserves type/options/secret/placeholder/limits/disabled bindings. Admin CSS remains token-based in both modes.
- [x] Keep SMTP/IMAP tests, front-page block ordering and data transforms, custom CSS, logo/icon upload and deletion, page publication/slug/Markdown, picture search/upload/rename/copy/delete, mail log filtering/resending and sandboxed iframe intact. No changes to controllers, routes, permissions, storage, schema or dependencies.
- [x] Four JS regression cases authored first: tab semantics, form field accessibility and secret placeholders, save error/pending controls, eight migrated page components. Existing feature tests for Settings/Mail/Site remain the server-side gate.
- [x] Claude handoff, roadmap, changelog, verified PR #36 merge and CI.
- [x] Initial IMP-024 head 4173929: PR and push CI runs [362](https://github.com/Lolles1911/Clubarr-next/actions/runs/47956934641) and [363](https://github.com/Lolles1911/Clubarr-next/actions/runs/47956964373), 12/12 jobs passed.
- [x] Final combined IMP-024/025 PR CI [373](https://github.com/Lolles1911/Clubarr-next/actions/runs/47961359993) 6/6 passed after fixing Pint import ordering. Owner-approved merge #37: d59e216. v0.39.1-beta publication not verified.
- [ ] Actual browser checks at 390/820/1440, light/dark, keyboard navigation, form submission and dialogs.

## Limitations

This is a focused consistency refactor, not a new theme. Newsletter editors, unrelated admin pages and the public-facing site design are outside this migration (shared nav/fields may improve other consumers). Existing native browser confirmations and preview sandbox are preserved. No new layout engine or animation. The new responsive styles are implemented but not visually checked in a running browser; WCAG compliance is not certified. Local RED/GREEN and full test suite unavailable here; GitHub CI must pass before merge. Next: resume original roadmap Integration Engine and Production Release; keep Plex, Jellyfin, Emby and Silo in scope.
