// Fades elements up the first time they scroll into view.
// One shared observer for the whole page, and nothing at all for members
// who ask for reduced motion — they get the finished state immediately.

export const calm = typeof matchMedia === 'function' && matchMedia('(prefers-reduced-motion: reduce)').matches;

let observer;

function shared() {
    observer ??= new IntersectionObserver(entries => {
        for (const entry of entries) {
            if (!entry.isIntersecting) continue;
            entry.target.classList.add('is-revealed');
            observer.unobserve(entry.target);
        }
    }, { threshold: 0.15, rootMargin: '0px 0px -6% 0px' });

    return observer;
}

/** Reveals `el` when it scrolls in. Returns the cleanup to call on unmount. */
export function observeReveal(el, delay = 0) {
    if (calm || !('IntersectionObserver' in window)) {
        el.classList.add('is-revealed');

        return () => {};
    }
    if (delay) el.style.transitionDelay = `${delay}s`;
    shared().observe(el);

    return () => observer?.unobserve(el);
}
