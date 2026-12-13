# Theme Engine V3 ownership gate

Run `npm run theme:check` from the repository root. The same check is part of `npm test` on both PHP jobs. To inspect each finding with its original location, run `node scripts/theme-boundary.mjs --inventory`. This gate covers app, resources and public source files. It excludes generated builds and third-party dependencies.

## Ownership

- Shared Vue files may point to their corresponding engine CSS via an external style block. Vue scopes those selectors except for the existing public shell and five Vue Flow modules that address shared or library markup. No inline SFC rules, alternative style imports, direct icon library imports or raw inline presentation objects.
- Only Theme Engine owns visual values. The client implementation is in resources/theme. The server resolver, contract and shared renderers are Theme, ThemeContract and ThemeSurfaces. The shipped public CSS and motion entry points are enumerated in scripts/theme-boundary.mjs. Review changes there as engine changes.
- Core selects semantic action intent, labels, accessible state, icon roles and permitted navigation items. The engine resolves registered role names, geometry, chart appearance and transitions. Plugins never supply component names, helper code, selectors or arbitrary CSS values.

## Reviewed boundaries

- Numeric progress, chart dimensions, positions and tab counts use bounded engine helpers. The only other style binding is the Marketplace preview's resolved sample. Blade measurements use four ThemeSurfaces methods. These exceptions are expression-specific.
- Poster intrinsic dimensions, SVG chart coordinates and the chart height prop preserve the data scale and reserve space. System color preference, reduced motion and forced colors are behavioral inputs. The admin drawer listens to the engine breakpoint.
- Scoped attribute forwarding is limited to the brand, workflow zoom, authorized link attributes and status data. Three existing QR renderers use their local QR output. The bundled QR implementation is pinned by digest, and its scanning margin is preserved. The service worker's fallback icon identifies the application even before an account or theme loads.
- The legacy clipboard fallback temporarily hides a textarea while selecting text. Only its exact positioning and opacity operations are excluded. The short style in Intl.RelativeTimeFormat formats language.
- Administrator custom CSS is a legacy setting in the server theme resolver. Safe mode suppresses it and plugin output. It is not a plugin capability.

## Transitional page inventory

The gate has no baseline for shared components. Existing Vue pages and standalone Blade templates are tracked separately in scripts/theme-legacy.json. Each digest includes the ordered findings, including the full contents and attributes of local style blocks. Identical counts cannot hide a substitution. A file with all findings removed passes automatically. When retiring only some findings, compare the before and after inventories and review the smaller snapshot from `node scripts/theme-boundary.mjs --snapshot`. Never regenerate the baseline to admit new visual styling.

Static checks cannot prove the final cascade, dynamic code paths, effective contrast or focus behavior. Continue browser checks and review rendered markup, semantic class choices and third-party output. A clean gate still leaves the explicitly tracked page backlog.

## Ratchet and review requirements

On pull requests, the PHP 8.4 CI job runs `node scripts/theme-boundary.mjs --base <full-base-commit-sha>`. It compares exact declaration multisets by file, reason and text using the current analyzer. Removing findings is permitted; substitutions, duplicates and transfers to another file are rejected. Renaming a legacy file with remaining findings is deliberately treated as a new finding; migrate the visual declarations before moving the file. The ordinary snapshot gate still runs as part of the interface tests on both PHP versions.

This is not a tamper-proof security boundary: a PR could weaken the analyzer, its exclusions, tests, baseline or workflow. The CODEOWNERS file nominates the verified maintainer account for those files and itself. To make review mandatory, configure branch protection or an organization ruleset for develop (and main as appropriate) to require pull requests, code owner reviews, and the exact `Tests (PHP 8.4)` status check, with no routine bypass. Verify the actual check name in GitHub settings. The CODEOWNERS file alone does not enforce approval; the base branch must already contain it, and an author cannot approve their own PR. A second eligible maintainer is needed if the sole code owner authors changes. Do not silently relax the requirement or change repository protection from a feature PR. Changes to the gate and engine remain review-sensitive even when CI is green.
