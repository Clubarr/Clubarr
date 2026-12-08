// The UI review is a snapshot, not an authorization or a reservation of quota.
// The existing server submission independently checks access, duplicates and cost.
export function requestDraft({ title, direct, target, season, episodes, quote, remaining, canSubmit, email }) {
    if (!canSubmit || !title || !['movie', 'tv'].includes(title.type) || !Number.isInteger(title.tmdb) || title.tmdb < 1) return null;
    const idKind = title.type === 'tv' && direct ? 'tvdb' : 'tmdb';
    if (title.idKind != null && title.idKind !== idKind) return null;
    if (!Number.isInteger(target) || (direct ? target < 1 : target !== 0)) return null;
    let cost = 1;
    let selection = null;
    if (direct) {
        const quoted = quote?.seasons?.find(entry => entry.number === season);
        if (!quoted || !Number.isInteger(quoted.cost) || quoted.cost < 1 || !Array.isArray(quoted.episodes)) return null;
        if (title.type === 'tv') {
            if (!Number.isInteger(season) || season < 0 || !Array.isArray(episodes) || !episodes.length || episodes.length > 1000) return null;
            if (new Set(episodes).size !== episodes.length || episodes.some(n => !Number.isInteger(n) || n < 1 || !quoted.episodes.includes(n))) return null;
            selection = [...episodes].sort((a, b) => a - b);
            cost = selection.length;
            if (cost > quoted.cost) return null;
        } else if (season !== 0 || quoted.cost !== 1) {
            return null;
        }
    }
    if (remaining !== null && (!Number.isInteger(remaining) || remaining < cost)) return null;
    return {
        type: title.type, tmdb: title.tmdb, idKind, direct: !!direct, target,
        season: direct ? season : null, episodes: selection, cost, email: !!email,
        remaining, remainingAfter: remaining === null ? null : remaining - cost,
    };
}

export function sameRequestDraft(left, right) {
    return !!left && !!right && JSON.stringify(left) === JSON.stringify(right);
}
