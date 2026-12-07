const defaults = {
    light: { background: '#f5f6f8', surface: '#ffffff', raised: '#eceff3', text: '#20242c', muted: '#555d6b', line: '#d5d9df', accent: '#7c3aed', 'accent-text': '#6d28d9', radius: '10px', font: 'system' },
    dark: { background: '#111318', surface: '#1e222b', raised: '#292e38', text: '#f3f4f6', muted: '#b5bcc7', line: '#3a414e', accent: '#a78bfa', 'accent-text': '#c4b5fd', radius: '10px', font: 'system' },
};
const fonts = { system: 'system-ui, sans-serif', serif: 'Georgia, serif', rounded: 'ui-rounded, system-ui, sans-serif', mono: 'ui-monospace, monospace' };
const keys = { background: 'bg', surface: 'surface', raised: 'raised', text: 'text', muted: 'muted', line: 'line', accent: 'accent', 'accent-text': 'accent-text', radius: 'radius', font: 'font' };
const color = value => typeof value === 'string' && /^#[0-9a-f]{6}$/i.test(value);
const levels = ['subtle', 'balanced', 'immersive'];
const controls = ['glow', 'glass', 'motion', 'posters'];
const validIntensity = value => levels.includes(value) ? value : 'balanced';
export function previewOptions(settings = {}) {
    return { ...Object.fromEntries(controls.map(key => [key, settings.effects?.[key] !== false])), intensity: validIntensity(settings.intensity) };
}
function onAccent(hex) {
    const [r, g, b] = [1, 3, 5].map(i => {
        const c = parseInt(hex.slice(i, i + 2), 16) / 255;
        return c <= .04045 ? c / 12.92 : ((c + .055) / 1.055) ** 2.4;
    });
    const l = .2126 * r + .7152 * g + .0722 * b;
    return (l + .05) / .0613 > 1.05 / (l + .05) ? '#1a1c22' : '#ffffff';
}
export function previewStyle(theme, mode, options, scope, brandAccent = null, animations = true) {
    const selected = mode === 'light' ? 'light' : 'dark';
    const tokens = { ...defaults[selected] };
    for (const key of Object.keys(keys)) {
        const value = theme?.tokens?.[selected]?.[key];
        if (key === 'font' ? Object.hasOwn(fonts, value) : key === 'radius' ? typeof value === 'string' && /^\d{1,2}px$/.test(value) : color(value)) tokens[key] = value;
    }
    if (color(brandAccent)) tokens.accent = brandAccent;
    const style = Object.fromEntries(Object.entries(keys).map(([key, name]) => ['--tp-' + name, key === 'font' ? fonts[tokens[key]] : tokens[key]]));
    const effects = scope !== 'admin' && theme?.engine === 2 ? theme.effects ?? {} : {};
    const motion = animations && options.motion && ['subtle', 'atmospheric'].includes(effects.motion);
    const atmosphere = motion && effects.motion === 'atmospheric';
    const glow = options.glow ? effects.glow === 'strong' ? '30%' : effects.glow === 'soft' ? '18%' : '0%' : '0%';
    return { ...style, '--tp-on-accent': onAccent(tokens.accent), '--tp-glow': glow,
        '--tp-glass': options.glass && effects.glass === 'soft' ? '88%' : '100%',
        '--tp-hero': effects.hero === 'cinematic' ? '24%' : '0%',
        '--tp-motion': motion ? 'tp-reveal' : 'none',
        '--tp-drift': atmosphere && glow !== '0%' ? 'tp-drift' : 'none',
        '--tp-shine': atmosphere && glow !== '0%' ? 'tp-shine' : 'none',
        '--tp-lift': animations && options.motion && options.posters && effects.posters === 'lift' ? '-4px' : '0px',
        '--tp-duration': atmosphere ? ({ subtle: '280ms', balanced: '420ms', immersive: '620ms' })[validIntensity(options.intensity)] : '240ms',
        '--tp-shine-alpha': ({ subtle: '.08', balanced: '.16', immersive: '.24' })[validIntensity(options.intensity)],
        '--tp-drift-duration': ({ subtle: '3800ms', balanced: '4600ms', immersive: '4800ms' })[validIntensity(options.intensity)],
    };
}
export function applyPayload(id, version, scope, options, saveEffects) {
    const payload = { id, version, scope };
    if (scope !== 'admin' && saveEffects) {
        payload.effects = Object.fromEntries(controls.map(key => [key, !!options[key]]));
        payload.intensity = validIntensity(options.intensity);
    }
    return payload;
}
