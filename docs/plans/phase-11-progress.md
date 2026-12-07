# Theme track Phase 11 — Marketplace & Live Preview

Branch: feature/phase-11-theme-marketplace. Base: merged Cinema 1.1.0 and marketplace fix; v0.37.1-beta verified published. Owner approved merge; PR #31 merged into main as dac79f1f98df1326ffd87c7f2dc82e66cb6b1cb9.

## Scope and plan
- [x] Add server-sanitized preview descriptors (Theme::preview / previewSettings).
- [x] Marketplace bundled and installed version previews; installed state and management links.
- [x] Shared ThemePreview.vue sample, light/dark, scope, effects, motion intensity, replay and reset. Isolated --tp-* variables; no real media, member data, remote images or plugin CSS/JS.
- [x] Apply an enabled compatible exact installed version to one scope via the existing admin permission-protected theme route. Optional global effects save requires explicit client opt-in; admin apply ignores global effects. Existing multi-scope form works unchanged.
- [x] Danish strings, test coverage, release note, handoff.
- [x] Final CI: PR 47938743293 and push 47938692131, 12/12 jobs passed before merge.
- [ ] Browser QA: desktop and iPhone light/dark, small screen layout, keyboard/focus, touch and reduced motion, theme application reload and active state, registry installed theme preview, and visual fidelity.

## Implementation and tests
- app/Services/Theme.php; app/Plugins/Marketplace.php; AdminPluginsController.php.
- resources/js/support/themePreview.js, components/admin/ThemePreview.vue, AdminMarketplace.vue, AdminPlugin.vue.
- tests/Feature/Plugins/ThemeEngineV2Test.php: scoped apply, wrong version/disabled/recovery rejection, preservation of other settings, admin isolation, bundled/installed preview without installation.
- tests/js/theme-preview.test.mjs: safe token handling, no implicit global effects, isolated illustrative SSR sample. Translation scanner includes shared preview.
- Executed independent pure JS smoke assertions on retrieved helper: valid palette/glow, rejected malicious CSS, admin isolation, no global effects unless requested. Full GitHub CI passed; real-device QA not run locally. Tests written before production implementation; RED not observed.
- Limitations: previews are illustrative, not full actual pages; uninstalled remote registry packages do not provide previews because we do not fetch or execute packages during browsing. Reset affects the draft controls and requires explicit save to persist global settings. No new external dependencies, routes or migrations.
