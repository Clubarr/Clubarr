import './visual-effects.css';
import { setPortalEffects, setBrowserEffects, effectsAllowed } from './visual-effects.js';

function start() {
    try {
        const data = JSON.parse(document.body.dataset.portalEffects || '[]');
        const account = document.body.dataset.accountEffects;
        setPortalEffects(data, account ? account === 'on' : undefined);
        const button = document.getElementById('site-effects-toggle');
        if (button && data.length) {
            button.hidden = false;
            const update = () => {
                button.setAttribute('aria-pressed', String(effectsAllowed()));
                button.textContent = effectsAllowed() ? button.dataset.on : button.dataset.off;
            };
            button.addEventListener('click', () => { setBrowserEffects(!effectsAllowed()); update(); });
            update();
        }
    } catch {
        // Decorations are optional; the page remains fully usable.
    }
}
if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start, { once: true });
else start();
