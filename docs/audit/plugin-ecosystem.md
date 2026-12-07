# Plugin & Extension Ecosystem (Phase 7)

Branch `feature/plugin-ecosystem`, December 2026, on `main` after
v0.34.0-beta (`35eb894`). Plan: [phase-7-plugin-ecosystem.md](../plans/phase-7-plugin-ecosystem.md);
status: [phase-7-progress.md](../plans/phase-7-progress.md). Developer
guide: [docs/plugins/README.md](../plugins/README.md).

Checks on this branch:
- PHPUnit (SQLite locally; PostgreSQL 17 and MariaDB 11 in CI), Pint,
  Larastan level 6, `npm test` (71) and the Vue build.
- A browser check: 8 pages × 1440 light, 1440 dark, 820 light and 390 dark,
  with no console errors and no sideways scroll.
- An upgrade from the v0.34 schema with an existing API key, and a rollback
  and re-run of the three new migrations.
- An automated security review of each commit, plus a final review.

## Security model

- **Extension plugins are trusted code.**
  - What they can do: they run in Clubarr's PHP process with its full
    access (database, files, secrets, network).
  - Declared permissions: each SDK registration needs the matching
    declared permission. This guards honest plugins against mistakes; it is
    **not** a sandbox.
  - Where it is stated: the UI says so on every page that offers
    extensions, and so do the docs and CLAUDE.md.
- **Themes and language packs are data.**
  - Package contents: only json/md/txt files. A theme's tokens are
    whitelisted (`#rrggbb`, `NNpx`, a font from a fixed list) and checked
    both on install and when rendered.
  - Language files: these go through Laravel's JSON loader and are escaped
    like every other text.
- **Package checks** (every source; nothing is written before they pass):
  - limits: 20 MB, 2000 files and the total unpacked size;
  - no absolute paths, no `..`, no symlinks;
  - an allowed file list;
  - a valid manifest, compatibility with Clubarr and the SDK, dependencies
    installed;
  - `php -l` on every PHP file;
  - for registry downloads: the SHA-256 from the index, and the id and
    version the registry listed.
- **Trust.**
  - Verified: a plugin is verified only with a valid ed25519 signature over
    its SHA-256, by a key from `CLUBARR_PLUGIN_KEYS` or one the admin added.
    Plugins shipped with Clubarr also count as verified.
  - Unverified: these need an explicit "I trust this author" before they
    install.
  - Who may manage plugins: the new permission `plugins.manage` is not
    given to any built-in role except full admins.
- **Registries (SSRF).**
  - Address rules: only public https addresses. Refused: private,
    reserved and CGNAT IPv4; IPv6 outside global unicast, including 6to4,
    Teredo, NAT64 and IPv4-mapped; local host names; credentials in the URL.
  - Every hop: each is pinned to the IP that was checked
    (`CURLOPT_RESOLVE`), and redirects are followed by hand (at most 3).
  - Limits: indexes at most 2 MB; downloads streamed and stopped as soon as
    they pass the limit.
- **Webhooks.**
  - Signing: HMAC-SHA256 over `timestamp.body`, with an encrypted secret
    shown once.
  - Redirects: never followed.
  - Added on the page: full admins add these, and they may target the
    local network on purpose.
  - Added through the API: these need `webhooks:manage`. They must be
    public https, are checked and pinned on every delivery, and the API
    can't see or remove the page's endpoints.
- **API keys.**
  - Scopes: these are checked on every core and plugin endpoint.
  - Existing keys: keys from before (scopes `null`) keep exactly what they
    could do.
  - Limits: a per-key limit (1–6000/min) applies alongside the per-IP
    limit.
- **Failures and recovery.**
  - A plugin that throws while starting is switched to failed with its
    error. Failing hooks, widgets, cards and endpoints are recorded without
    stopping Clubarr.
  - Recovery mode runs no plugin code: `CLUBARR_SAFE_MODE=1` or
    `/config/plugins/.safe-mode`.
- **Data.**
  - Update: an update installs beside the old version and restores folder,
    version and checksum on any failure.
  - Uninstall: data is kept unless the admin ticks "also remove its data".
  - Dependencies: a plugin that another enabled plugin needs can't be
    disabled or removed.
  - Persistence: plugins live in `/config/plugins` (set in the image),
    with their settings encrypted in the database.

## What was built

- **Engine and SDK 1** (`app/Plugins`):
  - the manifest v1 (schema in `docs/plugins/manifest.schema.json`), semver
    constraints and the package checks;
  - the `plugins` and `plugin_errors` tables, and the lifecycle with audit
    entries;
  - SDK extension points: workflow steps, dashboard widgets, admin/member
    navigation, audit-event hooks, analytics cards, report sections, API
    endpoints, and the plugin's own migrations and settings.
- **Plugin Manager** (System → Plugins):
  - installed, shipped and built-in integrations with their health;
  - upload, enable/disable, settings (secrets never sent back) and the
    error log;
  - themes, widget order and visibility, and recovery mode.
- **Marketplace:**
  - sources: the plugins shipped with Clubarr, plus registries the admin
    adds (format in `docs/plugins/registry.md`);
  - browsing: search, type and category filters, version history,
    compatibility, and verified/official badges;
  - managing sources and trusted publisher keys;
  - a daily update check (`clubarr:plugin-updates`) that tells the admins
    once per version and never installs anything.
- **Languages** (Settings → Languages):
  - `App\Support\Languages` replaces the fixed list of two languages;
  - admins choose the enabled languages, the site language and the
    language new members start in, and see coverage per language;
  - packs load through Laravel's JSON loader, with English as the fallback
    and no second translation system;
  - members only choose enabled languages, and the picker hides when only
    one is on;
  - pack updates apply without a restart.
- **Themes and widgets:**
  - theme plugins choose a base theme and tokens for light and dark, and
    the admin's accent colour still wins;
  - plugin widgets appear on the dashboard (deferred), filtered by
    permission.
- **Official plugins** (`plugins/`):
  - `clubarr/prometheus`: metrics for external monitoring, scope
    `metrics:read`;
  - `clubarr/example`: every extension point;
  - `clubarr/theme-nordic`;
  - `clubarr/lang-nb`: 46 lines, partial;
  - Sonarr, Radarr, Seerr, Discord, Tracearr and Tautulli stay core and are
    listed as built-in, not duplicated.
- **Public API and webhooks:**
  - scopes and per-key limits;
  - `/api/v1/openapi.json`, `/api/v1/webhooks` and `/api/v1/plugins/…`;
  - signed webhook deliveries with retries (1 min, 5 min, 30 min, 2 h,
    12 h, then failed) and 30 days of history;
  - the workflow step "Send to a webhook".
- **Fixed on the way:**
  - success messages sent with `->with('success')` were never shown;
  - **Docker didn't set the plugin path:** plugins would have been lost
    when the container was recreated, until `CLUBARR_PLUGINS_PATH=/config/plugins`
    was added.

## Final review

A final correctness and security review of the whole branch found, and
these were fixed with tests:

- **Plugin PHP files were linted with `PHP_BINARY`.** Under php-fpm that is
  not the CLI, so in Docker every extension install would have failed. The
  lint now uses the PHP CLI.
- **The image caches PHP without checking files**
  (`opcache.validate_timestamps=0`), and queue workers keep classes in
  memory. Every plugin change now resets opcache and restarts the workers.
- **A language pack with broken JSON could stop every page in its
  language**, including the admin area when it was the site language. Packs
  must now be a flat JSON object of texts, and loading falls back instead
  of failing.
- **A language pack could ship an `en.json`** and change Clubarr's English
  texts. Packs may now hold only `plugin.json` and their own language file.
- **Updates and the start-up check:** an update of a plugin that had
  already started in the same request skipped the start-up check, and an
  update in recovery mode always rolled back. Both are fixed.
- **Uninstall and update steps:** a refused uninstall no longer disables
  the plugin first, and an update that can't move the new folder into place
  restores the old one.
- **Webhook deliveries:**
  - each try is claimed atomically, so a delivery is not sent twice when
    the job and the retry command meet;
  - a disabled endpoint gets no more tries;
  - Retry only applies to failed deliveries.
- **Rate limits:** the per-IP limit rises with a key's own limit, so a
  limit above 120 is real. The key is looked up once per request.
- **The Marketplace page loads registry status deferred**, so a slow
  registry no longer holds the page.
- **Validation:** strict end anchors (`D`) in all plugin validation
  patterns; the theme choice is validated; the real unpacked size is
  counted while extracting.
- **Uploads are capped by PHP and nginx** (2 MB in Docker). The form says
  the real limit; registry downloads may be up to 20 MB.

## Tests

| Area | Test | Count |
|---|---|---|
| Engine, packages, trust, boot, hooks, rollback | `PluginEngineTest` | 12 |
| Manager pages, trust, secrets, recovery, select settings | `PluginManagerTest` | 7 |
| Languages | `LanguagesTest` | 7 |
| Themes and widgets | `ThemesWidgetsTest` | 3 |
| Official plugins, scopes, plugin API | `OfficialPluginsTest` | 4 |
| Marketplace, SSRF, checksum, signatures, updates | `MarketplaceTest` | 11 |
| Webhooks, API scopes, rate limit, OpenAPI | `WebhooksApiTest` | 8 |

The full suite passes 549 tests. `npm test` passes 71, including
translations for the new pages.

## Screenshots

![Plugins](screenshots/plugins.png)
![Marketplace, dark](screenshots/marketplace.png)
![Languages](screenshots/languages.png)
![Webhooks on a phone, dark](screenshots/webhooks-mobile.png)

## Known limits

- **No isolation for extension code.** Real isolation (a separate process
  or container) would break the one-container rule and is not built.
- **Plugin updates and runtime errors.** Errors beyond PHP syntax show on
  the next request, because PHP can't reload a class in the same process.
  The plugin is then switched off with its error.
- **Media server drivers stay core.** They are not plugins in SDK 1,
  because `ServerType` is a closed enum.
- **Migration rollback on update.** A plugin update restores its folder,
  but migrations that already ran are not rolled back. Plugin authors
  should write additive migrations.
- **No official publisher key yet.** `CLUBARR_PLUGIN_KEYS` is empty by
  default, so registry plugins are verified only with keys the admin adds.
- **Upload size.** Uploads in Docker are limited to 2 MB by PHP and nginx.
  Larger plugins install from a registry (up to 20 MB).
- **Delivery order.** Webhooks deliver at least once, with no order
  guarantee. Receivers should de-duplicate on `X-Clubarr-Delivery`.
