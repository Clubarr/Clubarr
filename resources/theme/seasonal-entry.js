import './visual-effects.css';
import { setPortalEffects, setBrowserEffects, effectsAllowed, getPortalEffects, startPortalEffectsSync } from './visual-effects.js';

function start() {
    try {
        const data = JSON.parse(document.body.dataset.portalEffects || '[]');
        const account = document.body.dataset.accountEffects;
        setPortalEffects(data, account ? account === 'on' : undefined);
        const button = document.getElementById('site-effects-toggle');
        startPortalEffectsSync(document.body.dataset.effectsUrl);
        if (button) {
            const update = () => {
                button.hidden = getPortalEffects().length === 0;
                button.setAttribute('aria-pressed', String(effectsAllowed()));
                button.textContent = effectsAllowed() ? button.dataset.on : button.dataset.off;
            };
            button.addEventListener('click', () => { setBrowserEffects(!effectsAllowed()); update(); });
            window.addEventListener('clubarr:visual-effects', update);
            update();
        }
    } catch {
        // Decorations are optional; the page remains fully usable.
    }
}
if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start, { once: true });
else start();
