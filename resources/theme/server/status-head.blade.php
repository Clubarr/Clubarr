    <link rel="stylesheet" href="https://fonts.bunny.net/css?family={{ urlencode(strtolower(str_replace(' ', '-', $font))) }}:400,600,800&display=swap">
    <style>
        :root { --accent: {{ $color }}; --bg: {{ $pc['bg'] }}; --card: {{ $pc['card'] }}; }
        body { margin: 0; min-height: 100vh; background: {{ $pc['flat'] ? '' : 'radial-gradient(1000px 500px at 50% -10%, color-mix(in oklab, var(--accent) 28%, transparent), transparent 70%),' }} var(--bg); color: {{ $pc['text'] }}; font: 16px/1.55 '{{ $font }}', system-ui, sans-serif; }
        main { max-width: 680px; margin: 0 auto; padding: 48px 20px; }
        h1 { margin: 0 0 4px; font-size: 2rem; letter-spacing: -.02em; }
        .sub { color: {{ $pc['muted'] }}; margin: 0 0 28px; }
        .card { background: var(--card); border: 1px solid {{ $pc['line'] }}; border-radius: {{ $pc['flat'] ? '8px' : '16px' }}; padding: 6px 20px; }
        .row { display: grid; grid-template-columns: 1fr auto; gap: 4px 16px; padding: 14px 0; border-top: 1px solid rgba(255,255,255,.06); }
        .row:first-child { border-top: 0; }
        .name { font-weight: 600; display: flex; align-items: center; gap: 10px; }
        .dot { width: 10px; height: 10px; border-radius: 50%; }
        .up { background: #22c55e; box-shadow: 0 0 12px #22c55e88; } .down { background: #ef4444; box-shadow: 0 0 12px #ef444488; } .maintenance { background: #f59e0b; }
        .state { text-align: right; } .numbers { grid-column: 1 / -1; color: #a1a1aa; font-size: .85rem; }
        .planned { margin-top: 18px; color: #fbbf24; font-size: .95rem; }
        a { color: var(--accent); }
        .surface-return { margin-top:28px; font-size:.9rem; }
    </style>
