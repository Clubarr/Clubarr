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

- [x] M5 official plugins: bundled in `plugins/`: `clubarr/prometheus` (Prometheus text at `/api/v1/plugins/clubarr/prometheus/metrics`, scope `metrics:read`), `clubarr/example` (workflow step, hook, widget, navigation, analytics card, report section, config), `clubarr/theme-nordic` (light/dark tokens, on-accent computed per mode), `clubarr/lang-nb` (46 lines, falls back to English). API keys gained scopes (`2027_04_01_000200`; old keys keep read + invite-if-allowed) and per-key rate limits; core endpoints check scopes; plugin API through one fixed route (route cache stays valid). Plugin navigation (shared `pluginNavigation`), analytics cards (`pluginCards` deferred) and report sections (`plugins` section) wired in. Sonarr/Radarr/Seerr/Discord stay core, listed as built-in. `OfficialPluginsTest` (4).

- [x] M6 marketplace: `Plugins\Marketplace` (bundled + admin registries, public-https-only incl. redirects, 2 MB index, 1 h cache, entries validated, compatible/verified per version), install from registry (sha256 must match, signature → verified, otherwise trust needed, package id must match), `/admin/plugins/marketplace` (+ install, sources incl. trusted keys, refresh), daily `clubarr:plugin-updates` (audit `plugin.update_available` once per version, in the "new version" alert; never installs). `docs/plugins/registry.md`. `MarketplaceTest` (8).

## In progress
- [ ] M7 API and webhooks.

## Remaining
M8 delivery (UI pass, docs, reviews, PR).

## Test results
| When | What | Result |
|---|---|---|
| M1 | full suite, Pint, Larastan | 507 passed; clean |
| M2–M4 | full suite, Pint, Larastan | 521 passed; clean |
| M5 | full suite, Pint, Larastan | 525 passed; clean |
| M6 | full suite, Pint, Larastan | 533 passed; clean |

## Known problems / blockers
- A plugin update's runtime errors (beyond PHP syntax) show on the next request in a fresh process: the plugin is then switched off with its error (PHP can't reload a class in the same process).
- The automated tool safety check was unavailable for a while at the start (no code affected).

## Next step
M7: `/api/v1/openapi.json` (core + plugin routes, scopes), API keys page gets scopes + rate limit, webhook endpoints/deliveries (migration, encrypted secret, events from audit, HMAC-SHA256 `X-Clubarr-Signature`, retry with backoff via queue/scheduler, history), workflow action "Send to a webhook", scope `webhooks:manage` endpoints. Tests.
