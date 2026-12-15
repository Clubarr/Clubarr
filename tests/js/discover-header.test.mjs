import assert from 'node:assert/strict';
import test from 'node:test';
import { readFileSync } from 'node:fs';

const source = readFileSync(new URL('../../resources/js/pages/MemberRequests.vue', import.meta.url), 'utf8');

test('Discover follows the shared two-column page header', () => {
    const header = source.match(/<header class="mx-head">([\s\S]*?)<\/header>/)?.[1];
    assert.ok(header);
    assert.match(header, /<div class="mx-head-text">[\s\S]*?<QuotaSummary\s+v-if="catalogEnabled && canSubmit"[^>]*\/>[\s\S]*?<\/div>\s*<div class="mx-head-actions">/);
    const actions = header.match(/<div class="mx-head-actions">([\s\S]*?)<\/div>\s*$/)?.[1];
    assert.ok(actions);
    assert.match(actions, /href="#history-heading"/);
    assert.match(actions, /:href="urls.find"/);
    assert.match(actions, /v-if="hasActiveAccess && urls.find && site\?\.portal\?\.library !== false"/);
    assert.doesNotMatch(actions, /QuotaSummary/);
});
