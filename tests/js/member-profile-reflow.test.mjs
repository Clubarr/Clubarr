import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

test('the profile request status can wrap inside its card', () => {
    const page = readFileSync(new URL('../../resources/js/pages/MemberProfile.vue', import.meta.url), 'utf8');
    assert.match(page, /<MxStatus class="acc-request-status" :status="requestState\[0\]"/);
    const rule = page.match(/\.acc-request-status\s*\{([^}]+)\}/)?.[1] ?? '';
    assert.match(rule, /max-width:\s*100%/);
    assert.match(rule, /white-space:\s*normal/);
    assert.match(rule, /overflow-wrap:\s*anywhere/);
    assert.match(page, /@media \(forced-colors: active\) \{\s*\.acc-request-status \{ color: CanvasText; background: Canvas; \}/);
});
