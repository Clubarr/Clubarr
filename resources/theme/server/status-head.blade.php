    {{ \App\Services\ThemeSurfaces::fragment('inertia-mode', ['accountTheme' => null]) }}
    <link rel="stylesheet" href="https://fonts.bunny.net/css?family={{ urlencode(strtolower(str_replace(' ', '-', $font))) }}:400,600,800&display=swap">
    <link rel="stylesheet" href="{{ \App\Services\Theme::memberTokensStylesheet() }}">
    <style>
        :root { --accent: {{ $color }}; --member-font: '{{ $font }}', system-ui, sans-serif; color-scheme: light; }
        :root[data-mx-theme="dark"] { color-scheme: dark; }
        body {
            margin: 0;
            min-height: 100svh;
            background: radial-gradient(ellipse at 50% 0, var(--mx-accent-soft), transparent 60%), var(--mx-bg);
            color: var(--mx-text);
            font: 1rem/1.55 var(--mx-font);
            overflow-wrap: anywhere;
        }
        main { max-width: 42rem; margin: 0 auto; padding: clamp(1.25rem, 6vw, 4rem) 1rem; }
        h1 { margin: 0 0 .25rem; font-size: var(--v3-heading-size, 2rem); font-weight: var(--v3-heading-weight, 800); letter-spacing: -.025em; }
        .sub { color: var(--mx-muted); margin: 0 0 1.5rem; }
        .card { background: var(--mx-surface); border: 1px solid var(--mx-line); border-radius: var(--mx-radius); padding: 0 var(--mx-card-padding); box-shadow: var(--v3-shadow, var(--mx-shadow)); }
        .row { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: .4rem 1rem; padding-block: 1rem; }
        .row + .row { border-top: 1px solid var(--mx-line); }
        .name { font-weight: 600; display: flex; align-items: center; gap: .65rem; }
        .dot { flex: none; width: .65rem; height: .65rem; border-radius: 50%; }
        .up { background: var(--mx-ok); }
        .down { background: var(--mx-fail); }
        .maintenance { background: var(--mx-warn); }
        .state { font-weight: 600; }
        .numbers { grid-column: 1 / -1; color: var(--mx-muted); font-size: .875rem; font-variant-numeric: tabular-nums; }
        .planned { padding: .8rem; background: var(--mx-warn-soft); color: var(--mx-warn); border-radius: var(--mx-radius-sm); }
        a { display: inline-flex; align-items: center; min-height: 2.75rem; color: var(--mx-accent-text); text-underline-offset: .2em; }
        a:focus-visible { outline: 2px solid currentColor; outline-offset: 3px; }
        @media (max-width: 26rem) { .row { grid-template-columns: minmax(0, 1fr); } }
    </style>
    {{ \App\Services\Theme::pluginCss() }}
