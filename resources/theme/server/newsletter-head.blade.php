    <style>
        :root { --accent: {{ $color }}; --bg: {{ $pc['bg'] }}; }
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; background: var(--bg); color: {{ $pc['text'] }}; font: 16px/1.55 system-ui, sans-serif; }
        main { max-width: 440px; padding: 32px 20px; text-align: center; }
        h1 { font-size: 1.6rem; margin: 0 0 8px; }
        p { color: {{ $pc['muted'] }}; }
        button { margin-top: 12px; padding: 12px 22px; border: 0; border-radius: {{ $pc['flat'] ? '4px' : '10px' }}; background: var(--accent); color: {{ \App\Services\Theme::onAccentHex() }}; font: inherit; font-weight: 600; cursor: pointer; }
        a { color: var(--accent); }
        .surface-return { margin-top:28px; font-size:.9rem; }
    </style>
