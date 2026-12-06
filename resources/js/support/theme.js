// Light or dark for the admin area. The choice is kept in this browser; with
// no choice the system setting decides. resources/views/inertia.blade.php sets
// the attribute before the page paints, so there is no flash.

const KEY = 'cx-theme';

export function readTheme() {
    return document.documentElement.dataset.cxTheme === 'dark' ? 'dark' : 'light';
}

export function toggleTheme() {
    const next = readTheme() === 'dark' ? 'light' : 'dark';
    document.documentElement.dataset.cxTheme = next;
    try { localStorage.setItem(KEY, next); } catch { /* private mode */ }
    return next;
}
