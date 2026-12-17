# Theme Engine V3 ownership gate

Run `npm run theme:check` from the repository root. The same check is part of `npm test` on both PHP jobs. To inspect each finding with its original location, run `node scripts/theme-boundary.mjs --inventory`. This gate covers app, resources and public source files. It excludes generated builds and third-party dependencies.

## Ownership

- Shared Vue files and explicitly registered pages may point to their corresponding engine CSS via an external style block. Vue scopes those selectors except for the existing public shell, the Workflow Builder page and five Vue Flow modules that address shared or library markup. No inline SFC rules, alternative style imports, direct icon library imports or raw inline presentation objects.
- Only Theme Engine owns visual values. The client implementation is in resources/theme. The server resolver, contract and shared renderers are Theme, ThemeContract and ThemeSurfaces. The shipped public CSS and motion entry points are enumerated in scripts/theme-boundary.mjs. Review changes there as engine changes.
- Core selects semantic action intent, labels, accessible state, icon roles and permitted navigation items. The engine resolves registered role names, geometry, chart appearance and transitions. Plugins never supply component names, helper code, selectors or arbitrary CSS values. Three V3 status glyph tokens independently select a circle or plain variant for success, warning and error. The engine renders only shipped semantic alternatives, both decorative, and scope/mode CSS displays one. Legacy and recovery mode retain circle glyphs.

## Reviewed boundaries

- Numeric progress, chart dimensions, positions and tab counts use bounded engine helpers. The Marketplace preview's resolved sample and the validated single-color swatch also use exact engine bindings. Blade measurements use four ThemeSurfaces methods. These exceptions are expression-specific.
- Poster intrinsic dimensions, SVG chart coordinates and the chart height prop preserve the data scale and reserve space. System color preference, reduced motion and forced colors are behavioral inputs. The admin drawer listens to the engine breakpoint.
- Scoped attribute forwarding is limited to the brand, workflow zoom, authorized link attributes and status data. Three existing QR renderers use their local QR output. The shared GuideContent renderer accepts server-escaped Markdown only from the three explicitly checked guide call sites; it is not a general HTML renderer. The bundled QR implementation is pinned by digest, and its scanning margin is preserved. The service worker's fallback icon identifies the application even before an account or theme loads.
- The legacy clipboard fallback temporarily hides a textarea while selecting text. Only its exact positioning and opacity operations are excluded. The short style in Intl.RelativeTimeFormat formats language.
- Administrator custom CSS is a legacy setting in the server theme resolver. Safe mode suppresses it and plugin output. It is not a plugin capability.

## Transitional page inventory

The historical Vue and Blade presentation baseline is now empty. `scripts/theme-legacy.json` must stay empty, and a regression test explicitly prohibits grandfathering new findings. Registered migrated pages and server views also reject a matching exemption. New Core appearance must go through Theme Engine; do not generate a new baseline.

Static checks cannot prove the final cascade, dynamic code paths, effective contrast or focus behavior. Continue browser checks and review rendered markup, semantic class choices and third-party output. A clean gate does not prove that every value is independently configurable or that every rendered route is correct.

## Server surfaces and Studio drafts

- Public, Inertia and mail presentation is resolved through closed, shipped fragments or named helpers in ThemeSurfaces. Preserve nonce bootstrap ordering and escaped content. Email clients still receive inline attributes, but those declarations originate in the engine.
- Theme Studio stores one shared site draft through the existing plugin-management permission. It accepts only a bounded V3 JSON document with approved base themes, modes and token values. Palette and typography, button geometry and V3 component, chart and layout values use the same server-side validation as installed manifests. Color input accepts only six-digit hex or an empty inherited value; the editor remains a draft, not a publisher. Saving, restoring or importing a draft never installs or activates it. The illustrative preview has width presets and a normal-text contrast diagnostic for flat resolved colours (4.5:1, unrounded threshold). This is not device emulation, a page preview or WCAG conformance evidence. Optional draft effects use the existing manifest presets (glow, glass, motion, posters, hero, navigation, layout) and apply to both colour modes of a theme; older drafts without effects remain valid. Preview effect switches are temporary, and the admin preview ignores member/public effects. The explicit package export downloads the saved draft as an unsigned data-only ZIP containing only plugin.json, using the studio namespace and current Clubarr version floor. It does not publish, install, sign, enable or activate anything. The editor can copy validated installed or bundled V3 themes and import a V3 plugin manifest as draft data. The source identity, permissions and code are never copied. The installed version takes precedence over a bundled version with the same ID; importing does not mutate the source or persist the new draft until Save. Last successful save wins; separate drafts, publishing and active theme selection are not part of this storage step.

## Ratchet and review requirements

On pull requests, the PHP 8.4 CI job runs `node scripts/theme-boundary.mjs --base <full-base-commit-sha>`. It compares exact declaration multisets by file, reason and text using the current analyzer. Removing findings is permitted; substitutions, duplicates and transfers to another file are rejected. Renaming a legacy file with remaining findings is deliberately treated as a new finding; migrate the visual declarations before moving the file. The ordinary snapshot gate still runs as part of the interface tests on both PHP versions.

This is not a tamper-proof security boundary: a PR could weaken the analyzer, its exclusions, tests, baseline or workflow. The CODEOWNERS file nominates the verified maintainer account for those files and itself. To make review mandatory, configure branch protection or an organization ruleset for develop (and main as appropriate) to require pull requests, code owner reviews, and the exact `Tests (PHP 8.4)` status check, with no routine bypass. Verify the actual check name in GitHub settings. The CODEOWNERS file alone does not enforce approval; the base branch must already contain it, and an author cannot approve their own PR. A second eligible maintainer is needed if the sole code owner authors changes. Do not silently relax the requirement or change repository protection from a feature PR. Changes to the gate and engine remain review-sensitive even when CI is green.

## Chart renderer safety

The shared chart renderer registers and accepts only `line`, `bar`, `pie`, and `heatmap`; the separate ECharts `lines` series affected by CVE-2026-45249 is not registered. Custom HTML tooltip formatters escape data before inserting it into shipped markup. Rejected options or rendering failures display the existing table fallback. These defence-in-depth controls complement the ECharts 6.1.0 dependency update. ECharts and ZRender are locked to 6.1.0, using integrity metadata from Apache Pinot's public lockfile (blob 2292f799292c27da18a8942936cd0206b4ab2474) cross-checked against the official versioned package manifests. CI must verify npm ci integrity, npm audit and actual SVG rendering for all three chart previews before release.

## Cross-browser fixtures

The existing Chromium test remains mandatory. The same static layout and mounted Vue fixtures also run in Firefox and WebKit through an exactly versioned Playwright installation in the runner temporary directory (not a production dependency). These exercise real browser engines and responsive CSS; WebKit on Linux is not the same as actual Safari on macOS/iOS, and neither fixture covers authenticated routes. All browser failures fail the existing PHP 8.4 job.

Studio preview resets unresolved V3 custom properties to their initial values so the surrounding admin theme cannot leak component geometry into the draft. It includes illustrative notices, empty states, skeletons, dialogs, metrics, libraries, requests and heatmaps, and consumes the site's actual preview settings. This remains a component sample, not a full authenticated-route preview.

## Visual effect layers

SDK 2 extensions may select reviewed particle presets through the `visual.effects` permission. All rendering, palettes, canvas geometry, motion and CSS remain in resources/theme. The core filters the resolver output to bounded display-only fields, and recovery mode suppresses visual layers. The invitation celebration uses the same renderer but is not a plugin; it is only offered after invitation validation. No new legacy baseline entries are required.

## Invitation celebration

The Join page owns eligibility and the next onboarding step. InvitationCelebration uses a native modal once per invitation key per session. A disabled visual-effects preference bypasses the modal. Disabling motion in the theme or operating system keeps the invitation readable without the reveal or canvas. The ticket uses the club logo when available and the public shell’s clapperboard otherwise.

Keep the card, ticket and finite transitions in resources/theme/components/InvitationCelebration.css. The shared renderer in resources/theme/visual-effects.js reads the public palette at mount and stops drawing invitation confetti after five seconds. Primary button colors come from the V3 button pair.

The WebKit portal gate runs tests/browser/invitation.mjs. To run it independently, set THEME_PLAYWRIGHT_MODULE to the installed Playwright index.mjs and THEME_BROWSER to webkit or chromium. Set SHOTS to an output directory for screenshots at all six widths. The fixture mounts the actual Vue dialog with simulated Inertia props. For device QA, open a fresh valid invite on iOS Safari, rotate with browser chrome visible, check the safe areas and verify that continuing returns focus to the joining form without consuming the code.

### Member and public regression checks

Keep poster geometry, feedback timing, panel tint and empty outlines in the V3 component registry. Update the manifest schema, preview samples and export round-trip tests together. Compare a populated home with a member awaiting access. Verify keyboard focus and the static layout with effects disabled. Check public status in both modes without an authenticated session.

### Media home

The home shell uses the existing portal links and switches to left navigation at 1021 CSS pixels. Keep search and the featured title ahead of the media rails, with access and server widgets after them in document order. Feature an authorized resume item with artwork first. Newly added items use the library query route when available because their payload carries no playback URL. Missing artwork uses a static theme-coloured landscape. Empty feeds show real club shortcuts.

No additional manifest keys are required. The hero uses the existing member hero columns, heading, padding, surface, accent, shadow and radius controls. Rails use V3 gap and the shared poster ratio and radius. Widgets use the existing server width, action columns and panel tint. Test with discovery and library separately disabled, an empty account, long names and missing artwork. Keep the hero static under all motion settings.
