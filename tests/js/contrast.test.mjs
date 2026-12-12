// WCAG 2.2 AA for the member look: text pairs from resources/css/member.css,
// light and dark, and the club's accent used as text for any accent an admin
// may choose (the CSS mixes it towards ink in oklab, as computed here).
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const css = readFileSync(new URL('../../resources/css/member.css', import.meta.url), 'utf8');

function block(selector) {
    const start = css.indexOf(`${selector} {`);
    assert.notEqual(start, -1, `${selector} not found`);
    const body = css.slice(start, css.indexOf('}', start));
    return Object.fromEntries([...body.matchAll(/--(mx-[a-z0-9-]+):\s*(#[0-9a-f]{6})/gi)].map(m => [m[1], m[2]]));
}

const light = block(':root');
const dark = { ...light, ...block(':root[data-mx-theme="dark"]') };

const hex = h => [1, 3, 5].map(i => parseInt(h.slice(i, i + 2), 16) / 255);
const lin = c => (c <= 0.04045 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4);
const unlin = c => (c <= 0.0031308 ? 12.92 * c : 1.055 * c ** (1 / 2.4) - 0.055);
const luminance = rgb => { const [r, g, b] = rgb.map(lin); return 0.2126 * r + 0.7152 * g + 0.0722 * b; };
const ratio = (a, b) => { const [x, y] = [luminance(a), luminance(b)].sort((p, q) => q - p); return (x + 0.05) / (y + 0.05); };

function toOklab([r, g, b]) {
    [r, g, b] = [r, g, b].map(lin);
    const l = Math.cbrt(0.4122214708 * r + 0.5363325363 * g + 0.0514459929 * b);
    const m = Math.cbrt(0.2119034982 * r + 0.6806995451 * g + 0.1073969566 * b);
    const s = Math.cbrt(0.0883024619 * r + 0.2817188376 * g + 0.6299787005 * b);
    return [0.2104542553 * l + 0.793617785 * m - 0.0040720468 * s, 1.9779984951 * l - 2.428592205 * m + 0.4505937099 * s, 0.0259040371 * l + 0.7827717662 * m - 0.808675766 * s];
}
function fromOklab([L, a, b]) {
    const l = (L + 0.3963377774 * a + 0.2158037573 * b) ** 3;
    const m = (L - 0.1055613458 * a - 0.0638541728 * b) ** 3;
    const s = (L - 0.0894841775 * a - 1.291485548 * b) ** 3;
    return [4.0767416621 * l - 3.3077115913 * m + 0.2309699292 * s, -1.2684380046 * l + 2.6097574011 * m - 0.3413193965 * s, -0.0041960863 * l - 0.7034186147 * m + 1.707614701 * s]
        .map(c => Math.min(1, Math.max(0, unlin(c))));
}
const mix = (a, b, share) => { const [p, q] = [toOklab(a), toOklab(b)]; return fromOklab(p.map((v, i) => v * share + q[i] * (1 - share))); };

function share(theme) {
    const m = css.slice(css.indexOf(theme === 'light' ? ':root {' : ':root[data-mx-theme="dark"] {')).match(/--mx-accent-text:\s*color-mix\(in oklab, var\(--mx-accent\) (\d+)%, (#[0-9a-f]{3,6})\)/i);
    assert.ok(m, `accent text rule for ${theme}`);
    return [Number(m[1]) / 100, m[2].length === 4 ? `#${m[2][1].repeat(2)}${m[2][2].repeat(2)}${m[2][3].repeat(2)}` : m[2]];
}

test('text and muted text reach 4.5:1 on every surface, light and dark', () => {
    for (const [name, t] of [['light', light], ['dark', dark]]) {
        for (const surface of ['mx-bg', 'mx-surface', 'mx-raised']) {
            for (const text of ['mx-text', 'mx-muted', 'mx-faint']) {
                const r = ratio(hex(t[text]), hex(t[surface]));
                assert.ok(r >= 4.5, `${name}: ${text} on ${surface} is ${r.toFixed(2)}`);
            }
        }
    }
});

test('status colours read on their own tint and on the surface', () => {
    for (const [name, t] of [['light', light], ['dark', dark]]) {
        for (const tone of ['ok', 'warn', 'fail', 'info', 'off']) {
            for (const back of [`mx-${tone}-soft`, 'mx-surface']) {
                const r = ratio(hex(t[`mx-${tone}`]), hex(t[back]));
                assert.ok(r >= 4.5, `${name}: mx-${tone} on ${back} is ${r.toFixed(2)}`);
            }
        }
    }
});

test('control borders (inputs, toggles, buttons) reach 3:1 on the page and the surface', () => {
    for (const [name, t] of [['light', light], ['dark', dark]]) {
        for (const surface of ['mx-bg', 'mx-surface']) {
            const r = ratio(hex(t['mx-control']), hex(t[surface]));
            assert.ok(r >= 3, `${name}: mx-control on ${surface} is ${r.toFixed(2)}`);
        }
    }
});

test('the club accent as text reads in light and dark for every theme default and odd custom colours', () => {
    // The four theme defaults (Theme::accentHex), the old default and hard custom picks: yellow, cyan, lime, navy, pink.
    const accents = ['#e8b44c', '#e11d48', '#f43f5e', '#7c3aed', '#6d4fd8', '#ffe600', '#00e5ff', '#b7f36a', '#1e2a78', '#ff5fa2'];
    for (const [name, t] of [['light', light], ['dark', dark]]) {
        const [part, ink] = share(name);
        for (const accent of accents) {
            const text = mix(hex(accent), hex(ink), part);
            for (const surface of ['mx-bg', 'mx-surface']) {
                const r = ratio(text, hex(t[surface]));
                assert.ok(r >= 4.5, `${name}: accent ${accent} as text on ${surface} is ${r.toFixed(2)}`);
            }
        }
    }
});

test('Cinema theme foregrounds and accent buttons meet AA on both palettes', () => {
    const { theme } = JSON.parse(readFileSync(new URL('../../plugins/clubarr/theme-cinema/plugin.json', import.meta.url), 'utf8'));
    for (const [mode, tokens] of Object.entries(theme.tokens)) {
        for (const surface of ['background', 'surface', 'raised']) {
            for (const foreground of ['text', 'muted', 'accent-text']) {
                const r = ratio(hex(tokens[foreground]), hex(tokens[surface]));
                assert.ok(r >= 4.5, `${mode}: Cinema ${foreground} on ${surface} is ${r.toFixed(2)}`);
            }
        }
        // Match Theme::onAccentHex: choose between Clubarr ink and white.
        const button = Math.max(ratio(hex(tokens.accent), hex('#1a1c22')), ratio(hex(tokens.accent), hex('#ffffff')));
        assert.ok(button >= 4.5, `${mode}: Cinema accent button is ${button.toFixed(2)}`);
    }
});

test('the current storefront plan uses a surface covered by the theme contrast checks', () => {
    const product = readFileSync(new URL('../../resources/js/commerce/StoreProduct.vue', import.meta.url), 'utf8');
    assert.match(product, /\.sp-compare tr\[aria-current\] td \{ background: var\(--mx-surface\)/);
});

test('admin danger actions use the fail text and tint pair in both modes', () => {
    const admin = readFileSync(new URL('../../resources/css/admin.css', import.meta.url), 'utf8');
    assert.match(admin, /\.cx-btn\.is-danger\s*\{[^}]*background: var\(--cx-fail-soft\)[^}]*color: var\(--cx-fail\)/);
    const colors = token => [...admin.matchAll(new RegExp(`--cx-${token}:\\s*(#[0-9a-f]{6})`, 'g'))].map(match => hex(match[1]));
    const text = colors('fail');
    const backgrounds = colors('fail-soft');
    assert.equal(text.length, 2);
    for (const [index, color] of text.entries()) {
        assert.ok(ratio(color, backgrounds[index]) >= 4.5);
    }
});

test('theme entry motion keeps actionable text opaque', () => {
    const atmosphere = readFileSync(new URL('../../public/css/motion-atmosphere.css', import.meta.url), 'utf8');
    for (const [source, keyframe] of [[css, 'mx-theme-enter'], [atmosphere, 'mx-atmosphere-reveal']]) {
        const rule = source.match(new RegExp(`@keyframes ${keyframe} \\{[\\s\\S]*?^\\}`, 'm'))?.[0];
        assert.ok(rule);
        assert.doesNotMatch(rule, /opacity:/);
    }
});

test('admin secondary text meets AA on all neutral surfaces in both themes', () => {
    const css = readFileSync(new URL('../../resources/css/admin.css', import.meta.url), 'utf8');
    const colors = token => [...css.matchAll(new RegExp(`--cx-${token}:\\s*(#[0-9a-f]{6})`, 'g'))].map(match => hex(match[1]));
    for (const token of ['bg', 'surface', 'surface-2', 'surface-3']) {
        for (const [index, color] of colors('faint').entries()) {
            const contrast = ratio(color, colors(token)[index]);
            assert.ok(contrast >= 4.5, `${token} theme ${index}: ${contrast.toFixed(2)}`);
        }
    }
});
