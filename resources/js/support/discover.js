// Keep provider order and namespace: equal TMDB and TVDB numbers are not equal series.
export function discoverKey(item) {
    return `${item.type}-${item.idKind ?? (item.type === 'movie' ? 'tmdb' : 'unknown')}-${item.tmdb}`;
}

export function discoverTitles(items, filter = 'all') {
    const seen = new Set();
    return (items ?? []).filter(item => {
        if (['movie', 'tv'].includes(filter) && item.type !== filter) return false;
        // An unknown or missing catalogue ID cannot establish identity.
        if (!(item.tmdb > 0) || (item.type === 'tv' && !item.idKind)) return true;
        const key = discoverKey(item);
        if (seen.has(key)) return false;
        seen.add(key);
        return true;
    });
}
