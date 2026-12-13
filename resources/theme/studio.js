import registry from './component-tokens.json' with { type: 'json' };
import presets from './presets.json' with { type: 'json' };

const definitions = Object.freeze({
    'component-preset': Object.keys(presets),
    'button-style': ['mixed', 'filled', 'outlined'],
    ...Object.fromEntries(Object.entries(registry).map(([name, definition]) => [name, definition.values])),
});
export const studioDefinitions = Object.entries(definitions).map(([name, values]) => ({ name, values }));
const bases = ['classic', 'foyer', 'streaming', 'midnight'];
const modes = ['light', 'dark'];
const isRecord = value => value !== null && typeof value === 'object' && !Array.isArray(value);
const exactKeys = (value, keys) => isRecord(value) && Object.keys(value).length === keys.length && keys.every(key => Object.hasOwn(value, key));
const valid = (name, value) => Object.hasOwn(definitions, name) && typeof value === 'string' && definitions[name].includes(value);

export function createStudioDraft() {
    return { engine: 3, base: 'classic', tokens: { light: {}, dark: {} } };
}

function validate(draft) {
    if (!exactKeys(draft, ['engine', 'base', 'tokens']) || draft.engine !== 3 || !bases.includes(draft.base) || !exactKeys(draft.tokens, modes)) throw Error('Invalid V3 draft');
    const result = createStudioDraft();
    result.base = draft.base;
    for (const mode of modes) {
        if (!isRecord(draft.tokens[mode])) throw Error('Invalid token set');
        for (const [name, value] of Object.entries(draft.tokens[mode])) {
            if (!valid(name, value)) throw Error('Invalid token');
            result.tokens[mode][name] = value;
        }
    }
    return result;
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

export function exportStudioDraft(draft) {
    return JSON.stringify(validate(draft), null, 2);
}
