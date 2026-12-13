# Visual inventory on develop 2a0e226

Run from the root after npm ci with a clean checkout.

```sh
git ls-files -z | node scripts/theme-inventory.mjs > /tmp/clubarr-visual.jsonl
```

Each file record includes its finding count, including zero. Each CSS declaration records source, line, selector ancestry, conditional rules, value and priority in source order. Columns are relative to the parsed block or attribute after Blade placeholder substitution. Embedded styles include Vue and Blade. Blade expressions are restored after parsing. Conditional directives and unparseable templates or inline styles retain source lines for review. Review rows preserve source lines for class and style bindings, icon choices, runtime writes, geometry and chart options. Some lines overlap parsed declarations. Treat matches as candidates, including plugin defaults and functional states. Inspect generated strings, inherited styles, external library defaults, dynamic class names and computed browser styles manually. This does not prove complete coverage or act as an enforcement gate.

The baseline covers 876 tracked source files with 285 containing findings. It includes 8,541 parsed declarations (321 inline, 39 important), 29 template and generated CSS review entries and 6,261 review lines. Tests, tools, translations, documentation, lockfiles, binary assets and generated builds are outside the scan.

## Migration order

1. Separate shared defaults and presets from admin.css, member.css, clubarr.css, member-tokens.css and portal-chrome.css. Preserve focus and forced colors.
2. Trace scoped component rules and inline bindings back to their consumers. Prioritize Invitations, AdminWorkflowBuilder, AdminMember, MemberHome and the standalone site layout. Check permission-dependent states independently.
3. Review JS chart options, progress, viewport listeners, PHP branding and custom CSS output, bundled manifests, legacy public themes and mail rendering. Separate data-driven dimensions and accessibility constraints from presentation before enabling a gate.
