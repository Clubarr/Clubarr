export const seasonDefaults = Object.freeze({
    mode: 'auto', preset: 'christmas', intensity: 'extreme', timezone: '', density: 85, speed: 65,
    public: 'yes', member: 'yes', admin: 'no', schedule: '', glow: 90, depth: 100, decorations: 'yes', wind: 'yes',
    palette: 'seasonal', color_primary: '', color_secondary: '',
});

export function isSeasonsStudio(plugin) {
    return plugin?.id === 'clubarr/seasons' && plugin.source === 'bundled';
}

export function seasonSettings(fields) {
    const values = { ...seasonDefaults };
    for (const field of fields) {
        if (Object.hasOwn(values, field.name) && field.value != null && field.value !== '') {
            values[field.name] = field.value;
        }
    }
    return values;
}

const seasonKeys = ['christmas', 'new-year', 'halloween', 'spring', 'easter', 'summer', 'autumn', 'valentine'];
export function selectSeason(values, preset) {
    return seasonKeys.includes(preset) ? { ...values, preset, mode: 'manual' } : values;
}
