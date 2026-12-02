/*
 * Clubarr (Foyer theme): the one moment of motion nobody asked for, once.
 * Whether to play it is decided in the page's head, before anything is drawn
 * (html.cb-enter-pass / html.cb-enter-ticket, see Theme::tokens()); here it is
 * only marked as seen, so the membership card slides in once per session and
 * an invitation's stub drops into place once per invitation. Posters fade in
 * as they arrive (html.cb-js). No library.
 */
(() => {
    const root = document.documentElement;
    root.classList.add('cb-js');
    const seen = () => {
        try {
            if (root.classList.contains('cb-enter-pass') && document.querySelector('.cb-pass')) sessionStorage.setItem('cb-pass', '1');
            if (root.classList.contains('cb-enter-ticket') && document.querySelector('.cb-ticket-stub')) sessionStorage.setItem('cb-ticket:' + location.pathname, '1');
        } catch (e) { /* private mode: it plays again, no harm */ }
    };
    document.readyState === 'loading' ? document.addEventListener('DOMContentLoaded', seen) : seen();
})();
