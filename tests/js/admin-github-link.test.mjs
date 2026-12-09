import assert from 'node:assert/strict';
import test from 'node:test';
import { readFileSync } from 'node:fs';

const source = path => readFileSync(new URL('../../' + path, import.meta.url), 'utf8');

test('admin footer links only to the public Clubarr repository with a translated accessible label', () => {
    const layout = source('resources/js/components/admin/AdminLayout.vue');
    const footer = layout.match(/<footer class="cx-footer">([\s\S]*?)<\/footer>/)?.[1];
    assert.ok(footer);
    assert.match(footer, /site\.version/);
    assert.match(footer, /href="https:\/\/github\.com\/Clubarr\/Clubarr"/);
    assert.match(footer, /target="_blank" rel="noopener noreferrer"/);
    assert.match(footer, /<Github[^>]*aria-hidden="true"/);
    assert.match(footer, /t\('Source code'\)/);
    assert.doesNotMatch(footer, /Clubarr-dev/);
    assert.ok(JSON.parse(source('lang/da.json'))['Source code']);
});
