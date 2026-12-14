import { validIntensity } from '../js/support/themePreview.js';
import componentPresets from './presets.json' with { type: 'json' };
import componentTokens from './component-tokens.json' with { type: 'json' };

const defaults = {
    light: { background: '#f4f6f8', surface: '#ffffff', raised: '#f7f9fb', text: '#19212b', muted: '#505d70', line: '#dce1e7', accent: '#7c3aed', 'accent-text': '#6d28d9', radius: '14px', font: 'system' },
    dark: { background: '#14181d', surface: '#1e232b', raised: '#272e37', text: '#f1f3f6', muted: '#b8c2ce', line: '#353d48', accent: '#7c3aed', 'accent-text': '#c4b5fd', radius: '14px', font: 'system' },
};
const fonts = { system: 'system-ui, sans-serif', serif: 'Georgia, serif', rounded: 'ui-rounded, system-ui, sans-serif', mono: 'ui-monospace, monospace' };
const keys = { background: 'bg', surface: 'surface', raised: 'raised', text: 'text', muted: 'muted', line: 'line', accent: 'accent', 'accent-text': 'accent-text', radius: 'radius', font: 'font' };
const componentDefaults = {"button-radius":"999px","button-height":"44px","button-padding":"18px","button-font-size":"15px","button-weight":"600","control-radius":"8px","card-padding":"16px","navigation-radius":"999px","button-icon-size":"18px"};
const componentRanges = {"button-height":[44,64],"button-padding":[8,32],"button-font-size":[14,20],"card-padding":[12,32],"button-icon-size":[16,24]};
function componentValue(key, value) {
    if (typeof value !== 'string') return false;
    if (key === 'button-weight') return ['400', '500', '600', '700'].includes(value);
    if (key === 'control-radius') return /^\d{1,2}px$/.test(value);
    if (key === 'button-radius' || key === 'navigation-radius') return /^(?:\d{1,2}|999)px$/.test(value);
    const range = componentRanges[key];
    return !!range && /^[1-9]\d?px$/.test(value) && parseInt(value, 10) >= range[0] && parseInt(value, 10) <= range[1];
}
const color = value => typeof value === 'string' && /^#[0-9a-f]{6}$/i.test(value);
function onAccent(hex) {
    const [r, g, b] = [1, 3, 5].map(i => {
        const c = parseInt(hex.slice(i, i + 2), 16) / 255;
        return c <= .04045 ? c / 12.92 : ((c + .055) / 1.055) ** 2.4;
    });
    const l = .2126 * r + .7152 * g + .0722 * b;
    return (l + .05) / .0613 > 1.05 / (l + .05) ? '#1a1c22' : '#ffffff';
}
// Diagnostics for the flat preview colours, not a full rendered accessibility audit.
function luminance(hex) {
    return [.2126, .7152, .0722].reduce((sum, weight, index) => {
        const c = parseInt(hex.slice(1 + index * 2, 3 + index * 2), 16) / 255;
        return sum + weight * (c <= .04045 ? c / 12.92 : ((c + .055) / 1.055) ** 2.4);
    }, 0);
}
export function contrastRatio(a, b) {
    if (!color(a) || !color(b) || a.length !== 7 || b.length !== 7) return null;
    const [high, low] = [luminance(a), luminance(b)].sort((x, y) => y - x);
    return (high + .05) / (low + .05);
}
export function previewContrast(style) {
    const surface = style['--tp-surface'];
    const pairs = [
        ['body', style['--tp-text'], style['--tp-bg']],
        ['card', style['--tp-text'], surface],
        ['muted', style['--tp-muted'], surface],
        ['accent', style['--tp-accent-text'], surface],
        ['primary', style['--tp-primary-text'], style['--tp-primary-bg'] === 'transparent' ? surface : style['--tp-primary-bg']],
        ['secondary', style['--tp-secondary-text'], style['--tp-secondary-bg'] === 'transparent' ? surface : style['--tp-secondary-bg']],
    ];
    return pairs.map(([key, text, background]) => {
        const ratio = contrastRatio(text, background);
        return { key, ratio, pass: ratio !== null && ratio >= 4.5 };
    });
}
export function previewStyle(theme, mode, options, scope, brandAccent = null, animations = true, buttonStyles = {}, isolate = false) {
    const selected = mode === 'light' ? 'light' : 'dark';
    const tokens = { ...defaults[selected] };
    for (const key of Object.keys(keys)) {
        const value = theme?.tokens?.[selected]?.[key];
        if (key === 'font' ? Object.hasOwn(fonts, value) : key === 'radius' ? typeof value === 'string' && /^\d{1,2}px$/.test(value) : color(value)) tokens[key] = value;
    }
    if (!color(theme?.tokens?.[selected]?.accent)) tokens.accent = ({ foyer: '#e8b44c', streaming: '#e11d48', midnight: '#f43f5e', classic: '#7c3aed' })[theme?.base] ?? '#7c3aed';
    if (color(brandAccent)) tokens.accent = brandAccent;
    const style = {
        ...(isolate ? Object.fromEntries([...isolatedKeys].map(key => ['--v3-' + key, 'initial'])) : {}),
        ...Object.fromEntries(Object.entries(keys).map(([key, name]) => ['--tp-' + name, key === 'font' ? fonts[tokens[key]] : tokens[key]])),
    };
    const adminV3 = scope === 'admin' && theme?.engine === 3;
    for (const [key, fallback] of Object.entries(componentDefaults)) {
        const value = theme?.tokens?.[selected]?.[key];
        const base = scope !== 'admin' && ['button-radius', 'navigation-radius'].includes(key) ? '10px' : fallback;
        style['--tp-' + key] = (scope !== 'admin' || (adminV3 && key.startsWith('button-'))) && componentValue(key, value) ? value : base;
    }
    if (theme?.engine === 3) {
        const modeTokens = theme.tokens?.[selected] ?? {};
        const name = modeTokens['component-preset'];
        const resolved = typeof name === 'string' && Object.hasOwn(componentPresets, name) ? { ...componentPresets[name] } : {};
        for (const [key, definition] of Object.entries(componentTokens)) {
            const value = modeTokens[key];
            if (definition.values.includes(value)) resolved[definition.key] = value;
        }
        for (const [key, value] of Object.entries(resolved)) style['--v3-' + key] = value;
        for (const role of ['success', 'warning', 'error']) {
            const family = resolved[role + '-glyph'];
            if (family === 'plain' || family === 'circle') {
                style['--v3-' + role + '-glyph-circle'] = family === 'circle' ? 'inline-block' : 'none';
                style['--v3-' + role + '-glyph-plain'] = family === 'plain' ? 'inline-block' : 'none';
            }
        }
        if (resolved.radius !== undefined && !componentValue('control-radius', modeTokens.radius)) style['--tp-radius'] = resolved.radius;
        if (resolved.padding !== undefined && (adminV3 || !componentValue('card-padding', modeTokens['card-padding']))) style['--tp-card-padding'] = resolved.padding;
    }
    const override = scope === 'admin' ? undefined : buttonStyles?.[scope];
    const presets = ['mixed', 'filled', 'outlined'];
    const preset = presets.includes(override) ? override : theme?.tokens?.[selected]?.['button-style'];
    const buttonStyle = (scope !== 'admin' || adminV3) && presets.includes(preset) ? preset : 'mixed';
    const onFill = onAccent(tokens.accent);
    style['--tp-primary-bg'] = buttonStyle === 'outlined' ? 'transparent' : tokens.accent;
    style['--tp-primary-text'] = buttonStyle === 'outlined' ? tokens['accent-text'] : onFill;
    style['--tp-primary-border'] = buttonStyle === 'outlined' ? tokens['accent-text'] : 'transparent';
    style['--tp-secondary-bg'] = buttonStyle === 'filled' ? tokens.accent : buttonStyle === 'outlined' ? 'transparent' : scope === 'admin' ? tokens.surface : tokens.raised;
    style['--tp-secondary-text'] = buttonStyle === 'filled' ? onFill : buttonStyle === 'outlined' ? tokens['accent-text'] : tokens.text;
    style['--tp-secondary-border'] = buttonStyle === 'filled' ? 'transparent' : buttonStyle === 'outlined' ? tokens['accent-text'] : tokens.line;
    const effects = scope !== 'admin' && [2, 3].includes(theme?.engine) ? theme.effects ?? {} : {};
    const motion = animations && options.motion && ['subtle', 'atmospheric'].includes(effects.motion);
    const atmosphere = motion && effects.motion === 'atmospheric';
    const glow = options.glow ? effects.glow === 'strong' ? '30%' : effects.glow === 'soft' ? '18%' : '0%' : '0%';
    return { ...style, '--tp-nav-radius': effects.navigation === 'pill' ? '999px' : '0px', '--tp-layout-max': effects.layout === 'wide' ? '90rem' : '72rem', '--tp-on-accent': onAccent(tokens.accent), '--tp-glow': glow,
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

// The preview is nested inside the active admin theme; absent draft values must
// not inherit that theme's custom properties. CSS fallbacks provide defaults.
const isolatedKeys = new Set([
    ...Object.values(componentTokens).map(definition => definition.key),
    ...Object.values(componentPresets).flatMap(preset => Object.keys(preset)),
    ...['success', 'warning', 'error'].flatMap(role => [role + '-glyph-circle', role + '-glyph-plain']),
]);
export function isolatedPreviewStyle(theme, mode, options, scope, brandAccent, animations, buttonStyles) {
    return previewStyle(theme, mode, options, scope, brandAccent, animations, buttonStyles, true);
}
