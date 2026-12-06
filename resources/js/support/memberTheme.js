// Light or dark for the member pages. The choice is kept in this browser; with
// no choice the system setting decides. resources/views/inertia.blade.php sets
// the attribute before the page paints, so there is no flash.

const KEY = 'mx-theme';

export function readMemberTheme() {
    if (typeof document === 'undefined') return 'light';
    return document.documentElement.dataset.mxTheme === 'dark' ? 'dark' : 'light';
}

export function toggleMemberTheme() {
    const next = readMemberTheme() === 'dark' ? 'light' : 'dark';
    document.documentElement.dataset.mxTheme = next;
    try { localStorage.setItem(KEY, next); } catch { /* private mode */ }
    return next;
}
