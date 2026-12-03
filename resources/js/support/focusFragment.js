export function focusFragment(allowed) {
    const id = window.location.hash.slice(1);
    if (!allowed.test(id)) return;
    const target = document.getElementById(id);
    target?.focus({ preventScroll: true });
    target?.scrollIntoView({ block: 'start' });
}
