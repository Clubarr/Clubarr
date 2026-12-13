import './visual-effects.css';
import { setPortalEffects } from './visual-effects.js';

function start() {
    try {
        setPortalEffects(JSON.parse(document.body.dataset.portalEffects || '[]'));
    } catch {
        // Decorations are optional; the page remains fully usable.
    }
}
if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start, { once: true });
else start();
