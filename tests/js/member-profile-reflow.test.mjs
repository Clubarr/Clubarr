import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

test('the profile request status can wrap inside its card', () => {
    const page = readFileSync(new URL('../../resources/js/pages/MemberProfile.vue', import.meta.url), 'utf8');
    assert.match(page, /<MxStatus class="acc-request-status" :status="requestState\[0\]"/);
    const css = readFileSync(new URL('../../resources/theme/pages/MemberProfile.css', import.meta.url), 'utf8');
    const rule = css.match(/\.acc-request-status\s*\{([^}]+)\}/)?.[1] ?? '';
    assert.match(rule, /max-width:\s*100%/);
    assert.match(rule, /white-space:\s*normal/);
    assert.match(rule, /overflow-wrap:\s*anywhere/);
    assert.match(css, /@media \(forced-colors: active\) \{\s*\.acc-request-status \{ color: CanvasText; background: Canvas; \}/);
});

test('long watch links can break in the hero, membership ticket and server tile', () => {
    const home = readFileSync(new URL('../../resources/theme/pages/MemberHome.css', import.meta.url), 'utf8');
    const tile = readFileSync(new URL('../../resources/theme/components/member/ServerTile.css', import.meta.url), 'utf8');
    for (const [source, selector] of [[home, '.portal-hero-actions .mx-btn'], [home, '.home-top :deep(.mx-ticket-actions .mx-btn)'], [tile, '.mx-server-actions .mx-btn']]) {
        const rule = source.split(selector + ' {')[1]?.split('}')[0] ?? '';
        assert.match(rule, /overflow-wrap: anywhere/);
        assert.match(rule, /white-space: normal/);
    }
});
