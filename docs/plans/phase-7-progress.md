# Phase 7 progress

- Plan: [phase-7-plugin-ecosystem.md](phase-7-plugin-ecosystem.md). Rules: `CLAUDE.md`.
- Worktree `/data/Clubarr-next/.claude/worktrees/feature+plugin-ecosystem`, branch `feature/plugin-ecosystem` from `35eb894` (v0.34.0-beta). `vendor`/`node_modules` are real copies.
- Commands: `S=/tmp/claude-99/-data/212e9e5d-39cb-4a6a-94f1-df67e9dc87f8/scratchpad; PAO_DISABLE=1 PHPRC=$S/php $S/php/php artisan test`; Pint/Larastan the same way; `npm test`; `npm run build`.

## Done
- [x] Phase 6 verified merged and released; worktree; audit; plan (D1–D12); CLAUDE.md permanent rules.

- [x] M1 engine and SDK: `config/plugins.php`, `App\Plugins\{Semver,Manifest,Package,Trust,Plugins,PluginManager,PluginBoot,PluginHooks}`, `Sdk\{Plugin,PluginContext,Extensions}` (workflow nodes, widgets, navigation, hooks, analytics cards, report sections, API routes; each needs its declared permission), `PluginServiceProvider`, migration `2027_04_01_000100` (plugins, plugin_errors). Zip checks (paths, links, sizes, file types, `php -l`), ed25519 signatures, trust confirmation, compat/deps, update with rollback, uninstall keeping data unless asked, failing plugins switched off, recovery mode. `PluginEngineTest` (10).

- [x] M2 Plugin Manager backend (`d41f471`): `AdminPluginsController`, routes `/admin/plugins/*`, `Permission::PLUGINS` (full admins). `PluginManagerTest` (5). UI comes with the other pages in one UI pass.
- [x] M3 languages (`51485d5`): `App\Support\Languages` replaces `ApplySiteLocale::LOCALES`; Settings → Languages (`AdminLanguagesController`); packs via the JSON loader; coverage; new members' language; fallbacks. `LanguagesTest` (6).
- [x] M4 themes and widgets: `Theme::plugin()/pluginCss()` (whitelisted tokens on member and admin, base theme from the manifest, admin accent still wins, restore default), `Plugins\Widgets` (order/hidden layout, permission per widget, failing widget recorded), `pluginWidgets` deferred on the dashboard, `/admin/plugins/theme` and `/widgets`. `ThemesWidgetsTest` (3).

## In progress
- [ ] M5 official plugins.

## Remaining
M6 marketplace, M7 API and webhooks, M8 delivery.

## Test results
| When | What | Result |
|---|---|---|
| M1 | full suite, Pint, Larastan | 507 passed; clean |
| M2–M4 | full suite, Pint, Larastan | 521 passed; clean |

## Known problems / blockers
- A plugin update's runtime errors (beyond PHP syntax) show on the next request in a fresh process: the plugin is then switched off with its error (PHP can't reload a class in the same process).
- The automated tool safety check was unavailable for a while at the start (no code affected).

## Next step
M5: bundled plugins in `plugins/`: `clubarr/prometheus` (API route `/api/v1/plugins/clubarr/prometheus/metrics`, scope), `clubarr/example` (widget, workflow node, hook, nav, analytics card, report section, config), `clubarr/theme-nordic`, `clubarr/lang-nb` (partial Norwegian). Wire analytics cards/report sections/navigation/API routes into the core where they show. Test every bundled manifest is valid.
