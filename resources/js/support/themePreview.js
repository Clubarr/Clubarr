const levels = ['subtle', 'balanced', 'immersive'];
const controls = ['glow', 'glass', 'motion', 'posters'];
export const validIntensity = value => levels.includes(value) ? value : 'balanced';
export function previewOptions(settings = {}) {
    return { ...Object.fromEntries(controls.map(key => [key, settings.effects?.[key] !== false])), intensity: validIntensity(settings.intensity) };
}

export function applyPayload(id, version, scope, options, saveEffects) {
    const payload = { id, version, scope };
    if (scope !== 'admin' && saveEffects) {
        payload.effects = Object.fromEntries(controls.map(key => [key, !!options[key]]));
        payload.intensity = validIntensity(options.intensity);
    }
    return payload;
}
