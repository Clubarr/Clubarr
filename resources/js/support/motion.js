// Only built-in profiles can animate real numbers. Never invent statistics.
export function motionDuration(profile) {
    switch (profile) {
        case 'subtle': return 360;
        case 'balanced': return 650;
        case 'immersive': return 950;
        default: return 0;
    }
}

export function counterFrame(from, to, progress) {
    const t = Math.max(0, Math.min(1, progress));
    return Math.round(from + (to - from) * (1 - (1 - t) ** 3));
}
