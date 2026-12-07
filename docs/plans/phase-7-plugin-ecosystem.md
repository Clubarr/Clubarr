# Phase 7: Plugin & Extension Ecosystem

Branch `feature/plugin-ecosystem` from `main` at v0.34.0-beta (`35eb894`).
Progress: [phase-7-progress.md](phase-7-progress.md). Phase 6 has been
verified as merged and released (PR #13, CI green). Permanent rules are in
`CLAUDE.md`.

## Audit

- **API**: `/api/v1` (status, health, members, invitations) with Bearer
  `ApiKey` (hashed, tied to an active full admin, a `can_invite` flag) and
  throttle groups `clubarr-api` and `clubarr-api-write`. There are no
  scopes per key, no OpenAPI and no webhooks out, apart from the admin
  alert webhook.
- **Languages**: the hard-coded `ApplySiteLocale::LOCALES` (en, da) is used
  in 9 places (middleware, `User::ownLocale`, settings, the profile, the
  shared props, AppServiceProvider). The Vue side already hides the
  language picker when there are fewer than two languages. Lines come from
  `lang/*.json`, through Laravel's JSON loader and the `translations` prop.
- **Themes**: `Theme::THEMES` (foyer, streaming, midnight, classic) are
  stylesheets in `public/css/themes`, plus the admin's accent colour
  (`Branding`, logo). Member tokens are `--mx-*` and admin tokens `--cx-*`.
- **Drivers**: chosen from `ServerType` (an enum), so new server types are
  core code.
- **Docker**: everything kept lives in `/config`. The PHP extensions `sodium`
  and `zip` are installed.
- **Extension points that already exist**: the workflow node registry
  (`Automation\Catalogue`), audit events (`EventBus`), `AdminAlerts`
  channels, the analytics services, `Reports`.

## Decisions

- **D1 Location.** Plugins live in `plugins_path()`: `CLUBARR_PLUGINS_PATH`,
  which is `/config/plugins` in Docker, or `storage/app/plugins`. Each
  plugin is a folder `<vendor>/<name>/` with `plugin.json`. Official
  plugins ship in the repository under `plugins/` and are copied there on
  install, so an image update never replaces an installed plugin behind the
  admin's back.
- **D2 Manifest v1** (`docs/plugins/manifest.schema.json`), with these
  fields:
  - `id` (`vendor/name`), `name`, `version` (semver), `type` (extension,
    theme or language), `description`;
  - `clubarr` (constraint), `sdk` (`1`), `requires` (`{id: constraint}`);
  - `permissions` (declared capabilities), `author`, `homepage`,
    `repository`, `license`;
  - `autoload` (PSR-4 inside the plugin), `provider` (class), `config`
    (fields, like workflow node fields);
  - `language` (code, name, file) or `theme` (base theme, tokens).
- **D3 Registry and lifecycle.** A `plugins` table (version, type, source,
  state, verified, encrypted config, checksum, error) and `plugin_errors`.
  - Install: unpack to staging, validate, check compatibility and
    dependencies, then move into place.
  - Enable: run the plugin's migrations, then boot it.
  - Update: install beside the old version, migrate, and roll back the
    folder on failure (migrations that already ran stay; plugin
    migrations must be additive).
  - Uninstall: data is kept unless the admin chooses to remove it.
  - Every step is audited.
- **D4 Boot and failures.** `PluginServiceProvider` boots enabled extension
  plugins inside a try/catch. A plugin that throws is marked failed and its
  error recorded, while the rest of Clubarr runs. Recovery mode (env
  `CLUBARR_SAFE_MODE=1` or the file `plugins/.safe-mode`) boots no plugin
  code.
- **D5 SDK 1** (`App\Plugins\Sdk`). A plugin's provider extends `Plugin` and
  gets an `Extensions` object to register:
  - workflow nodes, dashboard widgets, navigation items (admin and member);
  - hooks on audit events, analytics cards, report sections;
  - routes under `/plugins/<id>`, migrations and translations.

  Each registration needs the matching declared permission. This guards
  honest plugins; it is not a sandbox (CLAUDE.md). Media server drivers stay
  core in SDK 1, because `ServerType` is an enum used in validation.
- **D6 Packages and trust.** Zip uploads and registry downloads get the same
  checks:
  - size limits, no absolute paths, `..` or links, an allowed file list for
    data plugins;
  - a SHA-256 checksum, and an ed25519 signature (sodium) over the checksum
    by a trusted publisher key (official key in config, plus keys an admin
    adds).
  - A plugin is "verified" only with a valid signature. An unverified
    plugin needs an explicit admin confirmation.
- **D7 Marketplace.** Sources are the plugins bundled in the image, plus
  registry URLs an admin adds (https only, size and time limited, cached;
  GitHub raw works). There is no central service and no default external
  registry, and only entries that really exist are shown. The index format
  is documented.
- **D8 Languages.**
  - `App\Support\Languages` replaces `LOCALES`. Installed languages are
    core (en, da) plus language packs; enabled languages, the site default
    and the default for new members are settings.
  - At least one language is always on, and the default can't be turned
    off. A member on a turned-off language falls back to the default.
  - Packs are JSON data, loaded through Laravel's JSON loader (an added
    path), with English as the fallback.
  - Coverage is shown per language.
  - The page is Admin → Settings → Languages.
- **D9 Themes.** A theme plugin chooses a base theme and whitelisted design
  tokens (validated colours, radius, font from a list). It is applied as a
  style block with the nonce on admin, member and public pages. Activate
  and restore default are in the Plugin Manager.
- **D10 Widgets.** Plugin widgets (title plus a value, list or link, from the
  plugin's provider) appear on the admin dashboard in an order and
  visibility the admin sets.
- **D11 Official plugins** (bundled):
  - `clubarr/prometheus`: metrics for external monitoring at
    `/api/v1/plugins/clubarr/prometheus/metrics`, with scope `metrics:read`;
  - `clubarr/example`: one of each extension point, as the SDK example;
  - `clubarr/theme-nordic`: example theme;
  - `clubarr/lang-nb`: example language pack, Norwegian, partial with
    fallback.

  Sonarr, Radarr, Seerr and Discord stay core integrations. They are listed
  as built-in in the Plugin Manager with their health, and not duplicated.
- **D12 Public API.**
  - API keys gain scopes (existing keys keep exactly what they had),
    per-key rate limits and `/api/v1/openapi.json` (core plus plugin
    routes).
  - Webhooks: endpoints (URL, encrypted secret, events) and deliveries
    (status, attempts, code, next try).
  - Deliveries are signed with HMAC-SHA256 and retried with backoff.
  - Events come from the audit log (the curated workflow event list), and
    the workflow action "Send to a webhook" uses the same deliveries.

## Milestones

1. Plugin engine and SDK, with tests.
2. Plugin Manager: backend and UI.
3. Language management.
4. Themes and widgets.
5. Official plugins and examples.
6. Marketplace: registries, signatures.
7. Public API and webhooks.
8. Verification, docs (developer guide, schema), audit, review, PR (no
   merge).
