import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

for (const [page, label] of [
    ['AdminAudit', 'Audit entries'], ['AdminRoles', 'Role permissions'],
    ['AdminJobs', 'Current jobs'], ['AdminJobs', 'Failed jobs'], ['AdminJobs', 'Job history'], ['AdminJobs', 'Job timings'],
]) {
    test(`${page} gives its ${label} table scroll region a name and a keyboard stop`, () => {
        const source = readFileSync(new URL(`../../resources/js/pages/${page}.vue`, import.meta.url), 'utf8');
        assert.match(source, new RegExp(`class="cx-table-wrap" role="region" tabindex="0" aria-label="${label}"`));
    });
}
