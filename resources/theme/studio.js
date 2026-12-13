import registry from './component-tokens.json' with { type: 'json' };
import presets from './presets.json' with { type: 'json' };
import effects from './effects.json' with { type: 'json' };

export const studioEffects = Object.entries(effects).map(([name, values]) => ({ name, values }));
const validEffect = (name, value) => Object.hasOwn(effects, name) && typeof value === 'string' && effects[name].includes(value);

const colorNames = ['accent', 'accent-text', 'background', 'surface', 'raised', 'text', 'muted', 'line'];
const pixels = (min, max) => Array.from({ length: max - min + 1 }, (_, index) => (index + min) + 'px');
const radius = pixels(0, 99);
const geometry = {
    'button-radius': [...radius, '999px'],
    'button-height': pixels(44, 64),
    'button-padding': pixels(8, 32),
    'button-font-size': pixels(14, 20),
    'button-weight': ['400', '500', '600', '700'],
    'button-icon-size': pixels(16, 24),
    'control-radius': radius,
    'card-padding': pixels(12, 32),
    'navigation-radius': [...radius, '999px'],
    radius,
};
const definitions = Object.freeze({
    ...Object.fromEntries(colorNames.map(name => [name, []])),
    font: ['system', 'serif', 'rounded', 'mono'],
    ...geometry,
    'component-preset': Object.keys(presets),
    'button-style': ['mixed', 'filled', 'outlined'],
    ...Object.fromEntries(Object.entries(registry).map(([name, definition]) => [name, definition.values])),
});
export const studioDefinitions = Object.entries(definitions).map(([name, values]) => ({
    name, values,
    kind: colorNames.includes(name) ? 'color' : 'select',
    group: colorNames.includes(name) || name === 'font' ? 'palette' : Object.hasOwn(geometry, name) || name === 'button-style' ? 'geometry' : name.startsWith('chart-') ? 'chart' : name.startsWith('layout-') ? 'layout' : 'component',
}));
const bases = ['classic', 'foyer', 'streaming', 'midnight'];
const modes = ['light', 'dark'];
const isRecord = value => value !== null && typeof value === 'object' && !Array.isArray(value);
const exactKeys = (value, keys) => isRecord(value) && Object.keys(value).length === keys.length && keys.every(key => Object.hasOwn(value, key));
function valid(name, value) {
    if (!Object.hasOwn(definitions, name) || typeof value !== 'string') return false;
    if (colorNames.includes(name)) return value.length === 7 && /^#[0-9a-f]{6}$/i.test(value);
    if (['radius', 'control-radius', 'button-radius', 'navigation-radius'].includes(name)) {
        // Match the existing manifest contract, including previously accepted leading zeros.
        return (value.length === 3 || value.length === 4) && /^\d{1,2}px$/.test(value) || definitions[name].includes(value);
    }
    return definitions[name].includes(value);
}

export function createStudioDraft() {
    return { engine: 3, base: 'classic', tokens: { light: {}, dark: {} } };
}

function validate(draft) {
    if ((!exactKeys(draft, ['engine', 'base', 'tokens']) && !exactKeys(draft, ['engine', 'base', 'tokens', 'effects'])) || draft.engine !== 3 || !bases.includes(draft.base) || !exactKeys(draft.tokens, modes)) throw Error('Invalid V3 draft');
    const result = createStudioDraft();
    result.base = draft.base;
    for (const mode of modes) {
        if (!isRecord(draft.tokens[mode])) throw Error('Invalid token set');
        for (const [name, value] of Object.entries(draft.tokens[mode])) {
            if (!valid(name, value)) throw Error('Invalid token');
            result.tokens[mode][name] = value;
        }
    }
    if (Object.hasOwn(draft, 'effects')) {
        if (!isRecord(draft.effects)) throw Error('Invalid effect set');
        for (const [name, value] of Object.entries(draft.effects)) {
            if (!validEffect(name, value)) throw Error('Invalid effect');
            (result.effects ??= {})[name] = value;
        }
    }
    return result;
}

export function setStudioEffect(draft, name, value) {
    if (!Object.hasOwn(effects, name) || (value !== '' && !validEffect(name, value))) throw Error('Invalid effect');
    const next = validate(draft);
    if (value === '') {
        if (next.effects) {
            delete next.effects[name];
            if (!Object.keys(next.effects).length) delete next.effects;
        }
    } else {
        (next.effects ??= {})[name] = value;
    }
    return next;
}

export function setStudioToken(draft, mode, name, value) {
    if (!modes.includes(mode) || !Object.hasOwn(definitions, name) || (value !== '' && !valid(name, value))) throw Error('Invalid token');
    const next = validate(draft);
    if (value === '') delete next.tokens[mode][name];
    else next.tokens[mode][name] = value;
    return next;
}

export function importStudioDraft(source) {
    if (typeof source !== 'string' || source.length > 32768) throw Error('Invalid draft size');
    return validate(JSON.parse(source));
}

// Import only theme data, never plugin identity, permissions, executable fields or code.
export function importStudioManifest(source) {
    if (typeof source !== 'string' || source.length > 32768) throw Error('Invalid manifest size');
    const manifest = JSON.parse(source);
    if (!isRecord(manifest) || manifest.type !== 'theme' || Object.hasOwn(manifest, 'provider') || Object.hasOwn(manifest, 'autoload')
        || (Object.hasOwn(manifest, 'permissions') && (!Array.isArray(manifest.permissions) || manifest.permissions.length))) throw Error('Invalid theme manifest');
    const theme = manifest.theme;
    if (!isRecord(theme) || theme.engine !== 3 || !Object.keys(theme).every(key => ['engine', 'base', 'tokens', 'effects'].includes(key))) throw Error('Invalid V3 theme');
    const tokens = Object.hasOwn(theme, 'tokens') ? theme.tokens : {};
    if (!isRecord(tokens) || !Object.keys(tokens).every(key => modes.includes(key))) throw Error('Invalid token set');
    const draft = { engine: theme.engine, base: theme.base, tokens: {
        light: Object.hasOwn(tokens, 'light') ? tokens.light : {},
        dark: Object.hasOwn(tokens, 'dark') ? tokens.dark : {},
    } };
    if (Object.hasOwn(theme, 'effects')) draft.effects = theme.effects;
    return validate(draft);
}

export function exportStudioDraft(draft) {
    return JSON.stringify(validate(draft), null, 2);
}
