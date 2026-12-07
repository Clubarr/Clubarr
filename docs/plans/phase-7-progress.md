# Phase 7 progress

- Plan: [phase-7-plugin-ecosystem.md](phase-7-plugin-ecosystem.md). Rules: `CLAUDE.md`.
- Worktree `/data/Clubarr-next/.claude/worktrees/feature+plugin-ecosystem`, branch `feature/plugin-ecosystem` from `35eb894` (v0.34.0-beta). `vendor`/`node_modules` are real copies.
- Commands: `S=/tmp/claude-99/-data/212e9e5d-39cb-4a6a-94f1-df67e9dc87f8/scratchpad; PAO_DISABLE=1 PHPRC=$S/php $S/php/php artisan test`; Pint/Larastan the same way; `npm test`; `npm run build`.

## Done
- [x] Phase 6 verified merged and released; worktree; audit; plan (D1–D12); CLAUDE.md permanent rules.

- [x] M1 engine and SDK: `config/plugins.php`, `App\Plugins\{Semver,Manifest,Package,Trust,Plugins,PluginManager,PluginBoot,PluginHooks}`, `Sdk\{Plugin,PluginContext,Extensions}` (workflow nodes, widgets, navigation, hooks, analytics cards, report sections, API routes; each needs its declared permission), `PluginServiceProvider`, migration `2027_04_01_000100` (plugins, plugin_errors). Zip checks (paths, links, sizes, file types, `php -l`), ed25519 signatures, trust confirmation, compat/deps, update with rollback, uninstall keeping data unless asked, failing plugins switched off, recovery mode. `PluginEngineTest` (10).

## In progress
- [ ] M2 Plugin Manager.

## Remaining
M3 languages, M4 themes and widgets, M5 official plugins, M6 marketplace, M7 API and webhooks, M8 delivery.

## Test results
| When | What | Result |
|---|---|---|
| M1 | full suite, Pint, Larastan | 507 passed; clean |

## Known problems / blockers
- A plugin update's runtime errors (beyond PHP syntax) show on the next request in a fresh process: the plugin is then switched off with its error (PHP can't reload a class in the same process).
- The automated tool safety check was unavailable for a while at the start (no code affected).

## Next step
M2: `AdminPluginsController` (list installed + bundled, upload with trust confirmation, install bundled, enable/disable, update, uninstall (keep/remove data), configure, errors, health), routes + permission `plugins.manage` (new Permission::PLUGINS), nav entry, page `AdminPlugins.vue` + `AdminPlugin.vue` (detail/config). Built-in integrations listed with IntegrationHealth.
