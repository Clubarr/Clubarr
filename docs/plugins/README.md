# Plugins, themes and language packs

Clubarr can be extended with three kinds of plugin, all installed and managed
under **Admin → System → Plugins** (full admins, permission
`plugins.manage`):

| Type | What it is | Runs code? |
|---|---|---|
| `extension` | PHP code that adds workflow steps, dashboard widgets, navigation links, event hooks, analytics cards, report sections and API endpoints | **Yes** |
| `theme` | A base theme plus design tokens (colours, radius, font) | No, data only |
| `language` | A JSON file of translated texts | No, data only |

> **Security.** An extension plugin is trusted code: it runs inside Clubarr
> with the same access as Clubarr itself (database, files, secrets,
> network). The permissions it declares guard honest plugins against
> mistakes; they are **not a sandbox**. Install only extensions from authors
> you trust. Themes and language packs are checked data files and contain
> no code.

## Where things live

- Installed plugins: `CLUBARR_PLUGINS_PATH`, which is `/config/plugins` in
  Docker. They survive restarts, updates and recreating the container. Their
  settings are in the database (encrypted).
- Plugins shipped with Clubarr are in `plugins/` in the code and are copied
  into place when the admin installs them, so updating the image never
  changes an installed plugin by itself.

## Installing, updating, removing

- **Shipped with Clubarr**: Plugins → Shipped with Clubarr → Install.
- **From a registry**: Plugins → Marketplace (see [registry.md](registry.md)).
- **Upload**: Plugins → Upload a `.zip`, optionally with a signature.

Every package is checked before anything is written: at most 20 MB and 2000
files, no absolute paths, `..` or links, only allowed file types (data
plugins: json/md/txt; extensions also php/sql), a valid manifest,
compatibility with this Clubarr and the SDK, dependencies installed, and
`php -l` on every PHP file. A plugin is **verified** only with a valid
ed25519 signature by a trusted publisher key (or when shipped with Clubarr).
An unverified plugin needs the admin to confirm they trust its author.

New plugins start **disabled**. Enabling runs the plugin's migrations (only
with the `database` permission) and starts it; if it throws, it is not
enabled and the error is shown.

**Updating** installs the new version beside the old one. If anything fails
(package, migrations, start-up) the old folder and version are put back;
migrations that already ran stay, so write additive migrations. An older
version is never installed over a newer one.

**Uninstalling** removes the plugin's files. Its data (tables, settings) is
kept unless the admin ticks "also remove its data". A plugin another enabled
plugin needs can't be disabled or removed.

### When a plugin breaks Clubarr

- A plugin that throws while starting is switched to **failed** with its
  error, and Clubarr carries on. A failing hook, widget, card or endpoint is
  recorded in the plugin's error log (the last 50) without switching it off.
- **Recovery mode** runs no plugin code at all: Plugins → Recovery mode, or
  create `/config/plugins/.safe-mode`, or set `CLUBARR_SAFE_MODE=1`. Language
  packs still load. Remove the file (or the variable) to leave it.
- A plugin update's PHP errors beyond syntax show on the next request (PHP
  can't reload a class in the same process); the plugin is then switched off
  with its error.

## SDK 2 foundation

SDK 1 remains compatible. SDK 2 introduces the extension-only `lifecycle`
permission and requires a single `lifecycleGuard` registration for a plugin
that declares it. The guard returns exactly `true` only when explicit
shutdown is safe. It must be read-only and must not expose secrets.

```php
$x->lifecycleGuard(fn (): bool => ! $this->hasOutstandingWork());
```

A false result, missing guard, thrown exception, failed plugin or recovery
mode blocks explicit disable of a protected enabled plugin. Uninstall uses
that disable check and never permits deleting protected plugin data. Updates
cannot remove the lifecycle permission. Existing SDK 1 plugins are unchanged.
This foundation does not yet serialize shutdown with incoming work, guarantee
background processing through recovery mode or make updates transactional.
Do not move financial runtime into it until those release gates are implemented.

### Authenticated read-only pages (SDK 2)

An extension declaring `pages` may register a page with the core's text-only
Vue renderer. The callback receives the authenticated User. Admin pages
require a known core staff permission, checked on every request after admin
authentication and two-factor enforcement. Member pages require an active
authenticated account and may not specify a staff permission.

```php
$x->page('admin', 'overview', 'Overview', fn ($user) => [
    'text' => 'Status',
    'items' => [['label' => 'Viewer', 'value' => $user->name]],
], Permission::STATISTICS);
$x->navigation('admin', 'overview', 'Overview', '/admin/plugin-pages/acme/hello/overview', Permission::STATISTICS);
```

Member pages use `/plugin-pages/<vendor>/<name>/<key>`; admin pages use
`/admin/plugin-pages/<vendor>/<name>/<key>`. The navigation permission must
match the admin page permission. Page registration is scoped to the owning
plugin and area. Disabled, failed and recovery-mode plugins cannot render pages.
Return only display-safe data, never credentials. The renderer treats values
as text, not markup. This slice does not support form submissions, custom
JavaScript assets, arbitrary routes or inbound webhooks. Trusted PHP remains
unsandboxed.

### Visual effects (SDK 2)

An extension declaring `visual.effects` can register a namespaced visual layer, resolved per public, member or admin surface. The shared Theme Engine renderer currently supports the Christmas, New Year, Halloween, Spring, Easter, Summer, Autumn and Valentine presets, with three intensities and bounded particle density and speed. Return null to suppress a layer. No raw scripts, markup or secrets are sent to the browser.

```php
$x->visualEffect('festive', fn (string $surface) => $surface === 'public' ? [
    'preset' => 'christmas', 'intensity' => 'extreme', 'density' => 85, 'speed' => 65,
] : null);
```

The optional bundled Seasons extension is a consumer of this contract. Its configuration is independent of the selected theme. The renderer pauses in hidden tabs and reduced-motion mode, caps combined particle work, and stops when the plugin is disabled on the next navigation/reload. Invitation celebrations take priority over ambient layers. This is the first visual extension contract, not arbitrary plugin-authored JavaScript or a general component runtime. Custom effect primitives, calendar overrides and live administrative preview remain follow-up work.

## Writing a plugin

A plugin is a folder `vendor/name/` with `plugin.json` at its root; zip the
folder (or its contents) to install it. The manifest is described by
[manifest.schema.json](manifest.schema.json).

### Manifest

```json
{
  "id": "acme/hello",
  "name": "Hello",
  "version": "1.0.0",
  "type": "extension",
  "description": "Says hello.",
  "author": "Acme",
  "license": "MIT",
  "homepage": "https://example.com/hello",
  "repository": "https://github.com/acme/hello",
  "clubarr": ">=0.35",
  "sdk": "1",
  "requires": {"clubarr/example": "^1.0"},
  "permissions": ["widgets", "hooks"],
  "autoload": {"Acme\\Hello\\": "src/"},
  "provider": "Acme\\Hello\\HelloPlugin",
  "config": [
    {"name": "greeting", "label": "Greeting", "type": "text"},
    {"name": "token", "label": "API token", "type": "secret"}
  ]
}
```

- `id`: `vendor/name`, lowercase letters, digits and dashes.
- `version`: semver. `clubarr`: a constraint (`^`, `~`, `>=`, `<`, `*`,
  `||`); pre-release suffixes of Clubarr are ignored. `sdk`: `"1"` or `"2"`;
  use SDK 2 only when requiring the new lifecycle contract.
- `permissions`: what the plugin may register: `workflow`, `widgets`,
  `navigation`, `hooks`, `analytics`, `reports`, `api.routes`, `security`, `integrations`, `database`
  (its own migrations), `http` (declares outgoing calls; informational).
  Registering something not declared fails.
- `autoload`: PSR-4 inside the plugin folder; `App\` can't be used.
- `config`: fields the admin fills in (`text`, `textarea`, `number`,
  `select` with `options`, `boolean`, `secret`). Secrets are encrypted and
  never sent to the browser.

### Provider (SDK 1)

```php
namespace Acme\Hello;

use App\Plugins\Sdk\Extensions;
use App\Plugins\Sdk\Plugin;
use App\Support\Permission;

final class HelloPlugin extends Plugin
{
    public function register(Extensions $x): void
    {
        $greeting = (string) $this->context->config('greeting', 'Hello');

        // Dashboard widget, for staff with the permission (default statistics.view).
        $x->widget('greeting', 'Greeting', fn () => ['value' => $greeting], Permission::STATISTICS);

        // Hook: runs after Clubarr writes an audit entry with this action ("*" = all).
        $x->on('member.access_ended', function (string $action, ?string $subjectType, ?int $subjectId, array $meta) {
            // …
        });

        // Workflow step (extends App\Automation\Action; key starts with "plugin.").
        $x->workflowNode(new SayHello);

        // Navigation: area admin|member, a /path or https address, optional permission.
        $x->navigation('admin', 'docs', 'Hello docs', 'https://example.com/hello', Permission::PLUGINS);

        // Analytics card and report section: get an App\Analytics\Period.
        $x->analyticsCard('count', 'Hellos', fn ($period) => ['value' => 42, 'detail' => 'this period']);
        $x->reportSection('count', 'Hellos', fn ($period) => ['said' => 42]);

        // API endpoint: GET /api/v1/plugins/acme/hello/ping for keys with the scope.
        $x->apiRoute('GET', 'ping', 'plugin:acme/hello:read', fn ($request) => ['pong' => true]);
    }
}
```

Security extension points (permission `security`):

```php
// A custom access rule: return a message when broken, or null. Admins set its value on a policy.
$x->accessRule('vpn', 'No known VPN exits', fn (User $user, array $plays, mixed $value) => /* … */ null);
// A sharing/risk signal: points 0–100 and why, or null.
$x->riskRule('odd-hours', 'Watching at odd hours', fn (User $user, Collection $plays) => ['points' => 10, 'why' => '…']);
// An enforcement action admins can put on a policy's ladder.
$x->enforcementAction('ticket', 'Open a ticket', fn (User $user, SecurityEvent $event, array $violation) => 'Ticket opened');
// Every security event opened or seen again.
$x->onSecurityEvent(fn (SecurityEvent $event) => /* … */ null);
// A card on the Security Center.
$x->securityWidget('blocked', 'Blocked by my firewall', fn () => ['value' => 3]);
```

Security events are also audit events (`security.violation`,
`security.sharing_suspected`, `security.sanction_applied`, …), so plugins can
hook them with `on()`, and workflows and webhooks can use them.

`$this->context` gives `id()`, `version()`, `path('file')`, `config('name')`
and `can('permission')`.

Widget and card data: `['value' => …, 'detail' => …]`, `['items' => [[label,
value], …]]`, `['text' => …]` or `['url' => …]`; anything else is dropped.
Show only real data; return nothing rather than inventing numbers.

Migrations go in `migrations/` inside the plugin and run on
enable (needs `database`). Prefix your tables with your plugin's name.

The complete example is [`plugins/clubarr/example`](../../plugins/clubarr/example):
a workflow step, a hook, a widget, a link, an analytics card, a report section
and a setting. [`plugins/clubarr/prometheus`](../../plugins/clubarr/prometheus)
is a real integration (metrics for external monitoring).

### Integration adapters

See [Integration SDK](integration-sdk.md) for registering a namespaced external API connection, using the shared HTTP client and showing its diagnostics in the Integration Control Center. This is additive to SDK 1; extensions remain trusted PHP code.

### Theme

```json
{
  "id": "acme/theme-forest", "name": "Forest", "version": "1.0.0", "type": "theme",
  "clubarr": ">=0.35", "sdk": "1",
  "theme": {
    "base": "classic",
    "tokens": {
      "light": {"accent": "#2f7d4f", "background": "#f4f7f4", "surface": "#ffffff", "raised": "#ebf1ec",
                "text": "#132018", "muted": "#4b5d50", "line": "#d3ded6", "accent-text": "#1d5a37", "radius": "8px", "font": "system"},
      "dark":  {"accent": "#6fcf97", "background": "#0d1510", "surface": "#142019", "text": "#e5efe8"}
    }
  }
}
```

`base` is one of `foyer`, `streaming`, `midnight`, `classic`. Colours are
`#rrggbb`, `radius` is `0px`–`99px`, `font` is `system`, `serif`, `rounded`
or `mono`. Nothing else is accepted. The admin's own accent colour still
wins; text on the accent is picked for contrast. Check your colours reach
WCAG AA contrast (4.5:1 for text). Example:
[`plugins/clubarr/theme-nordic`](../../plugins/clubarr/theme-nordic).
Choose a theme under Plugins → Themes; "Clubarr's own look" restores the
default.

### Language pack

```json
{
  "id": "acme/lang-sv", "name": "Svenska", "version": "1.0.0", "type": "language",
  "clubarr": ">=0.35", "sdk": "1",
  "language": {"code": "sv", "name": "Svenska", "file": "lang/sv.json"}
}
```

The file maps Clubarr's English texts to yours, with the same
`:placeholders`. Lines you leave out fall back to English, so a pack can be
partial. Coverage is shown under Settings → Languages, where the admin turns
the language on; members then choose it in their profile. Updating the pack
brings new lines without a Clubarr update or restart. Start from
`lang/da.json` for the full list of texts. Example:
[`plugins/clubarr/lang-nb`](../../plugins/clubarr/lang-nb).

### Signing

See [registry.md](registry.md#signing-a-release). Give admins your public
key; they add it under Plugins → Marketplace → Trusted publisher keys.


## Theme Engine V2 (Phase 9)

Theme packages remain **data-only**. The plugin SDK stays at `"sdk": "1"` so installed extensions, language packs and V1 themes remain compatible. Opt into the new theme engine with `"engine": 2` inside the theme object. For example:

```json
{
  "base": "classic",
  "engine": 2,
  "tokens": {
    "light": { "accent": "#2f6f8f" },
    "dark": { "accent": "#6fb3d2" }
  },
  "effects": {
    "glow": "soft",
    "glass": "soft",
    "motion": "subtle",
    "posters": "lift",
    "hero": "cinematic",
    "navigation": "pill",
    "layout": "wide"
  }
}
```

Allowed values: glow off/soft/strong; glass off/soft; motion off/subtle/atmospheric; posters off/lift; hero classic/cinematic; navigation classic/pill; layout standard/wide. Omitted values leave the original behavior intact. All preset CSS is owned by Clubarr; no custom CSS, HTML, external URLs or JavaScript can be supplied through these effects.

Under **System → Plugins → Theme**, choose the admin, member and public theme independently. Existing installations inherit the legacy shared plugin; public inherits the member choice unless overridden. Clubarr's own look disables that scope's plugin. Disabled or missing plugins fall back to the built-in appearance. Recovery mode suppresses theme plugins. Explicit administrator brand color still takes precedence. The legacy base stylesheet remains shared; scoped selections control palettes, typography and approved effects, not arbitrary template replacement. Effects apply only to member/public views, never the existing admin layout. Motion respects the administrator's animation setting and reduced-motion preferences. The global effect switches let administrators disable glow, glass, motion or poster lift without uninstalling the theme.

Cinema is now bundled as `clubarr/theme-cinema` (Phase 10). Install and enable it under Plugins, choose Cinema for the member theme, and optionally let the public site follow it. Keep the existing admin theme selected. Cinema uses Theme Engine V2: restrained charcoal and amber, warm ivory in light mode, soft ambient glow, subtle motion and poster lift. It intentionally uses opaque cards instead of glass and preserves the existing navigation and content structure. It does not expose additional media or depend on external artwork. The administrator's explicit brand color still takes priority; use the theme's default accent to see the amber palette. Advanced theme previews remain follow-up work.

### Motion & Atmosphere (Phase 10.1)

Cinema 1.1.0 opts in using `"motion": "atmospheric"`. Other themes can choose the same validated preset. Select Subtle, Balanced or Immersive in Plugins → Theme. Ambient light and membership highlights are short passes, not endless loops; cards enter with staggered motion, statistics animate to their actual values, and mobile taps get a small response. The member navigation keeps its structure. The global animation switch, theme motion switch, reduced-motion and forced-colors preferences suppress the new animations; disabling glow suppresses the moving light and shine. No effect runs in the admin shell. Existing Cinema 1.0 installations must use Update in the installed plugin list; selection and enabled status are retained.

## Marketplace V2 compatibility

The catalogue and installer continue to use SDK 1 and the existing registry format. Declare the Clubarr version range accurately. An incompatible registry version is rejected before downloading; the downloaded manifest, checksum, signature and dependency checks remain authoritative. The marketplace's selected-version trust confirmation is not a sandbox or permission expansion. See the V2 verification plan and [integration SDK](integration-sdk.md).


### Authenticated page actions (SDK 2)

Declare both `pages` and `page.actions`. After registering the page, register `pageAction(area, page, key, label, fields, handler, permission)`. Fields are up to 20 text inputs (`name`, `label`, optional boolean `required`). Core renders the form, submits via session-authenticated CSRF-protected POST, validates the declared fields (maximum 2,000 characters), and passes only validated data plus the signed-in user to the handler. Admin actions require their own explicit known staff permission in addition to the page permission; member actions have no staff permission. The plugin remains responsible for record ownership, business validation, idempotency, and transactions. Do not collect secrets with these text fields. Arbitrary JS, payment provider webhooks and durable financial processing are not part of this contract.


### Signed raster assets (SDK 2)

Extensions declaring `assets` can list a map of image filenames to lowercase SHA-256 digests in their manifest's `assets` object. Place the matching files under `assets/` in the package. Only PNG, JPEG and WebP files up to 2 MB and 4096 pixels per dimension are accepted. Verified, enabled extensions expose these static images to authenticated active accounts at `/plugin-assets/{vendor}/{name}/{filename}`. Recovery mode, missing files and digest mismatches fail closed. Do not include private records or secrets in assets. JavaScript, CSS, SVG and HTML are not supported by this contract.


### Verified webhook inbox (SDK 2, ingress only)

Declare `webhooks` and `lifecycle`. Register `webhook(key, verify)` with a read-only provider-specific verifier that receives the raw HTTP request and returns a stable, account-scoped event ID only after validating the provider's signature and replay window; return null for invalid signatures. The route is POST `/api/plugin-webhooks/{vendor}/{name}/{key}`. Only verified enabled extensions may accept events. Core encrypts the body at rest, deduplicates exact retries and rejects conflicting bodies for the same event identity. A 202 means durably received, not processed. Nonprocessed receipts prevent explicit shutdown. Recovery or an unavailable verified plugin returns 503; no signature headers or raw payloads are logged by this controller. This is not a consumer or a financial migration: do not connect real providers until a durable worker, retention, update/shutdown serialization and provider acceptance are complete.


### Durable local webhook consumers (SDK 2)

Register `webhookHandler(key, handler)` after the corresponding verifier. The handler receives a `VerifiedWebhookReceipt` with the stored body and stable receipt identity. The core scheduler processes up to 100 due receipts per minute; local writes on the same database connection and receipt completion commit together. Exceptions roll back local writes and retry after 2, 4, 8 and 16 minutes; five failures retain the receipt in failed state for review. Recovery mode pauses processing, and unavailable or stale handlers defer receipts without consuming an attempt. Explicit shutdown shares the plugin row lock and blocks while receipts remain unresolved. Never perform remote I/O in this transaction: external effects require a durable outbox and provider idempotency. Admin retry/review, retention policy and complete update lifecycle serialization remain prerequisites for financial production use.

### Durable effect intents (SDK 2, staging only)

A verified webhook consumer may call `$receipt->deferEffect('provision', 'order-42')` inside its local transaction. Use an immutable, non-sensitive local intent identifier, unique for the operation within the plugin and effect kind; never put secrets, payment details or personal data in it. The intent and receipt completion commit together; failed consumers roll both back. Repeated references deduplicate across receipts. Pending intents block explicit shutdown and protected updates. No dispatcher is installed by this slice: do not use this API with real payments until dispatcher leasing, provider idempotency, ambiguous outcomes, reconciliation and operator recovery are complete.

### Receipt recovery and effect dispatch

Operators may requeue one failed local-only receipt after investigating the cause with `php artisan clubarr:plugin-webhook-retry vendor/name RECEIPT_ID`. Only an enabled verified plugin with a matching handler is eligible; processed receipts cannot be replayed. Register `effectHandler(kind, handler)` for a staged effect. A normal return must mean the provider result has been verified; the handler receives an immutable `EffectIntent` with stable key, kind and local reference. Use the key for provider idempotency. Exceptions or expired claims go to `review`, never automatic replay. Review resolution, provider reconciliation and retention remain required before real financial use. No real payment handler is supplied here.

Protected plugins must be disabled and drained before changing configuration or updating. Lifecycle changes use an exclusive lock on the shared plugin directory; a concurrent admin operation fails rather than racing. Webhook and effect registrations are bound to the package and encrypted configuration fingerprint. This assumes every process sees the same plugin volume; cross-host deployments with separate plugin filesystems are not supported by this lock. Crash recovery and real provider acceptance remain release gates.

A plugin may register `effectReconciler(kind, handler)` after its effect handler. The reconciler must perform a read-only provider lookup for the exact stable effect reference, returning `true` only for confirmed completion. Operators run `php artisan clubarr:plugin-effect-reconcile vendor/name EFFECT_ID` to resolve review items. Unknown or absent outcomes remain blocked; this command never repeats a remote mutation or permits arbitrary manual completion.

### Commerce capture recovery bridge (sandbox, staged)

`App\Commerce\Payments\CaptureRecoveryEffects::register()` supplies the `capture-recorded` SDK effect handler and read-only reconciler. References are `order-<local id>` from an already verified local intent, never arbitrary provider payloads. Both an exact read-only Stripe/PayPal capture observation and the existing payment ledger (including typed transaction aliases) must agree. Late captures also require the existing review record. Missing or ambiguous data stays in review. This does not create captures, payments, grants or refunds and is not registered in core or the preview; the existing Commerce writer remains authoritative until the cutover. Future runtime wiring must derive the order reference from an account-scoped verified receipt and must not run a second financial writer.

`CaptureWebhookIngress::register($extensions, $accountId)` adds the staged capture-only endpoint `stripe-<account ULID>` or `paypal-<account ULID>`. The real provider adapter verifies signatures before durable receipt creation. The local consumer matches only the registered account and checkout reference and stages the recovery effect; unsupported events are rejected, and missing/ambiguous orders remain in receipt recovery. Register both the ingress and `CaptureRecoveryEffects` only in the future Commerce runtime after cutover, never on a second live webhook route. This is not a complete provider endpoint for subscriptions, refunds or disputes.

## Optional component tokens (Theme Engine component extension)

The shared public/member components have semantic actions, not a mandatory visual style. Existing SDK 1 / engine 1 and 2 manifests remain valid; no engine version bump is required. In a newer Clubarr release, a theme can add the following optional tokens independently under `theme.tokens.light` and `theme.tokens.dark`. Set the manifest's minimum Clubarr version to the release that ships this extension before distributing the theme. Older releases do not recognize these new keys.

| Token | Accepted values |
| --- | --- |
| button-radius | 0px–99px or 999px (pill) |
| button-height | 44px–64px |
| button-padding | 8px–32px (horizontal) |
| button-font-size | 14px–20px |
| button-weight | 400, 500, 600, 700 (strings) |
| button-icon-size | 16px–24px |
| control-radius | 0px–99px |
| card-padding | 12px–32px |
| navigation-radius | 0px–99px or 999px |

Example: `"light": {"button-radius":"0px","button-height":"48px","button-padding":"20px","button-weight":"700"}`.

These tokens affect shared member/public components only, not admin controls. Public inherits the member selection unless explicitly configured otherwise. Omitted values use the core fallback; switching or disabling a plugin removes its overrides. Core retains the accessible minimum touch height, readable contrast defaults, keyboard focus and reduced-motion behavior. Existing effect presets continue to control motion, glow, glass and navigation. Compact and contextual controls may have smaller typography/padding. Arbitrary CSS or code is not allowed in plugin manifests. Marketplace preview illustrates the button shape and typography and card padding; it is not a full live rendering.

### Button appearance presets

Set `"button-style": "filled"`, `"outlined"` or `"mixed"` in either mode's token object. Mixed is the backwards-compatible default: primary filled, secondary outlined and quiet transparent. Filled uses the theme accent fill and contrast foreground for ordinary primary, secondary and quiet actions; outlined uses the contrast-adjusted accent text and border. Danger, status, navigation and disabled behavior stay distinct; ticket actions on an accent background use a contrast boundary. Admin → Plugins → Theme supports an explicit member/public style override, or Follow theme to return to the plugin's own per-mode values. A public surface following the member theme also follows its override unless a public override is specified. Recovery mode uses mixed. Overrides persist until reset to Follow theme; they do not mutate a plugin manifest. Admin controls are not affected.

## Theme Engine V3 component presets (initial contract)

Set `theme.engine` to `3` and keep SDK `1`. The following fragment belongs inside a theme manifest. Engines 1 and 2 retain their existing defaults and cannot opt into this token. Engine 3 retains the V2 effect controls and accepts the existing palette and action tokens.

```json
{
  "theme": {
    "engine": 3,
    "base": "classic",
    "tokens": {
      "light": { "component-preset": "editorial" },
      "dark": { "component-preset": "compact" }
    }
  }
}
```

The selection order is explicit surface selection, then inheritance (public follows member, member and admin follow the legacy shared selection). An explicit default stops inheritance. Each mode resolves independently. A missing preset uses the shipped component CSS. Disabled plugins and plugin safe mode also use those defaults. Existing settings and theme files need no rewrite.

| Contract layer | Responsibility |
| --- | --- |
| Semantic components | Status labels, action intent, busy and alert roles, keyboard behavior and permissions |
| Manifest and ThemeContract | Validate version and preset names at install and again before rendering |
| Theme service | Select the active surface, resolve mode tokens and emit scoped declarations |
| resources/theme/presets.json | Trusted geometry shared with Marketplace preview. Compact uses tighter spacing and rounded corners. Editorial uses larger icons, more space and square corners. |
| resources/theme/components.css and icons.js | Defaults for notices, skeletons, empty states, navigation badges and shared status icons, including motion constraints |

The preset controls gap, radius, padding, skeleton height, icon sizes and stroke where consumed. Compact first-run layout has separate spacing. CSS variable names are internal. Plugins cannot supply declarations, selectors, SVG, module paths or executable code through this contract. New values require a registry entry, schema changes and validation tests. Page layouts, responsive navigation, remaining shared controls and Studio are pending. Marketplace shows a sample of the selected preset.

### Admin actions in V3

A V3 admin theme can set `button-style` and the existing validated button radius, height, padding, font size, weight and icon size tokens per mode. Mixed retains the admin hierarchy. Filled uses the resolved accent and a computed foreground. Outlined uses the accent text or the admin accent ink. Primary, secondary and quiet actions retain their semantic classes. Destructive colors and disabled behavior stay distinct. Member and public overrides do not affect admin actions. Engines 1 and 2 retain the legacy admin styling.

### Shared presentation contract

The Theme Engine entry point is `resources/theme/index.js`. It loads built-in defaults in cascade order. Public and member shells also load the shared `public/css/member-tokens.css` and `portal-chrome.css` before plugin declarations. For Vue components the matching external file under `resources/theme/components` provides the built-in appearance. Vue keeps scoped selectors and lazy loading. A component can reference its own engine stylesheet, never supply its contents.

Both V3 presets define shared spacing, surface geometry, shadows, heading size and weight, control padding, row padding, dialog width, status shape and icon scale. Explicit validated tokens such as radius and member card padding take precedence over preset defaults. Absence of a preset retains the built-in geometry. Control focus, state labels and reduced motion stay mandatory. Icons are static imports from the engine registry. A manifest cannot select a module, image URL, raw SVG or CSS expression.

Chart layouts, palettes, motion, icon roles and geometry are shipped under `resources/theme`. Core supplies data, translated labels, table equivalents, accessible names and interaction. Measurement functions accept finite numbers, constrain percentages and return only known properties. Marketplace preview uses an isolated sample and the same preset data. Site-wide custom CSS is a separate legacy administrator setting.

### Recovery and server-rendered components

Safe mode suppresses both plugin CSS and the site administrator's legacy custom CSS. It preserves the settings so they can be inspected or cleared before leaving recovery. Theme selection and Marketplace preview recheck stored theme data. Invalid themes fall back as a unit without applying partially valid tokens. Fixing or replacing the manifest restores the selected scope.

Blade components delegate visual measurements to ThemeSurfaces. Server-generated charts accept a bounded legacy CSS length in px, rem, em or percent. Other values use the engine default. Meter percentages are clamped, and shared components discard forwarded style attributes. Core retains visibility checks and URL generation for background images.

### Chart geometry in V3

The selected component preset also controls the shared chart donut proportions, corner geometry, line and marker sizes, bar width and area opacity. Chart data and units remain independent of appearance. The chart renderer reads the same scoped `--v3-*` values emitted by Theme Engine, constrains numeric values and retains legacy defaults when no preset is selected. Plugins choose trusted presets; they cannot supply arbitrary ECharts options or CSS. This covers the shared ECharts option builders, not all server-rendered charts or complete page layouts.

### Individual V3 component tokens

Engine 3 themes may override the shipped component preset, or configure individual values without selecting a preset. Values are independently selected for light and dark modes and apply only to the selected surface. The shared registry at `resources/theme/component-tokens.json` lists the complete allowed values; the manifest schema mirrors it. Unknown keys and unlisted values are rejected. Explicit component values take precedence over a preset regardless of manifest key order. Existing explicit palette/action tokens retain their established precedence. No raw selectors, arbitrary CSS expressions or plugin code are accepted.

Example (inside the dark token object):

```json
{
  "component-preset": "compact",
  "component-gap": "1rem",
  "component-padding": "1.5rem",
  "component-corner-radius": "12px",
  "component-empty-icon": "36px",
  "chart-line-width": "3"
}
```

The component values cover spacing, corners, icon size/stroke, skeletons, row/control padding, headings, dialogs, shadows, status shapes and the shared chart geometry. This is a safe, composable initial contract, not unrestricted CSS or the complete page-layout migration. Invalid stored themes retain the existing recovery and fallback behavior.

### Responsive dashboard layout (V3, initial page contract)

The Admin and Member dashboards now consume additional validated layout tokens from the same component registry. Admin controls `layout-admin-section-width` and `layout-admin-metric-width`. Member controls `layout-member-hero-columns`, `layout-member-action-columns` and `layout-member-server-width`. For example, `"layout-member-hero-columns": "minmax(0, 1fr)"` stacks the hero on wide screens; `"layout-admin-metric-width": "14rem"` selects wider metric cards. Narrow-screen collapse, overflow constraints and minimum accessible action heights remain mandatory. These are bounded layout choices; not arbitrary grid declarations. The existing per-user dashboard widget order and visibility remain unchanged. The Marketplace sample does not yet render full dashboard layouts.

### Theme Studio draft (initial phase 5)

Admin Plugins includes a temporary V3 draft editor for the component and dashboard registry, base theme, preset and button style. Light and dark tokens are independent. Inherit default removes the explicit token. The draft is previewed using the existing illustrative renderer; not all layout/chart choices appear in that sample. Export and import exchange a bounded JSON theme fragment (engine, base, light and dark tokens only), not an installable plugin ZIP or full manifest. The editor rejects unsupported keys, values and modes. No server write, plugin install, activation or save operation is performed. Reset clears the draft. Persistent versioned drafts, real-page preview, complete token coverage and server-side validation are later phase 5 work.

## Bundled V3 theme migration

Cinema 1.2.0 and Nordic 1.1.0 require Clubarr >=1.1.0 and use theme engine 3 with SDK 1. Cinema retains its existing warm palette and atmosphere effects, selects editorial components and filled actions. Nordic retains its fjord palette, uses compact components and outlined actions. Their original manifest colors and base are preserved. The new versions opt into the validated component and layout registry; no theme supplies executable code or arbitrary CSS.

An existing installed V1 or V2 manifest remains supported; upgrading Clubarr alone is not an instruction to rewrite that installed manifest or its preferences. Review the Marketplace update, then select or update the theme through the normal plugin lifecycle. Scope selections, explicit administrator button preferences and recovery remain independent. Existing administrator overrides may change the resolved action style; select Follow theme to use the manifest choice. V3 settings cannot be used on older engines. These versions are draft migration candidates until the full release gate passes.

### One-way visual migration gate

Migrated page registrations prohibit both current findings and stale grandfathered baseline entries. A pull request must also pass the legacy declaration multiset comparison against its exact base commit: deletions are allowed after updating the snapshot, but adding, duplicating, substituting or moving a legacy declaration to a different file is not. Scoped page CSS may reference only the corresponding registered engine file with standard scoped/src attributes. The gate is a static ownership guard, not a proof of complete visual flexibility or runtime cascade coverage. Engine changes and changes to the guard itself still need review.

### Member presentation in engine 3

Use these optional component tokens in either mode. Values are literal strings. The shared registry supplies Studio controls and validates imported and exported themes.

| Token | Allowed values | Use |
| --- | --- | --- |
| component-poster-ratio | 2 / 3, 3 / 4, 4 / 5, 1 / 1 | Poster frame width / height |
| component-poster-radius | 0px, 4px, 8px, 12px, 16px | Poster corner radius |
| component-panel-tint | 0%, 3%, 6%, 9% | Accent contribution to panel lighting |
| component-feedback-duration | 0ms, 120ms, 180ms, 240ms | Interactive feedback timing |
| component-empty-border | solid, dashed, dotted | Empty state outline |

Check both light and dark previews, including long titles and missing art. Reduced motion and disabled effects take precedence over transition timing. Engines 1 and 2 cannot declare these keys.
