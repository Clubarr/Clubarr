import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

for (const [page, markup] of [
    ['IntegrationSettings', /class="cx-actions cx-integration-tabs" role="group" aria-label="Integration sections"/],
    ['MemberHome', /class="portal-overview" role="group" :aria-label="t\('Your access at a glance'\)"/],
]) {
    test(`${page} exposes the existing label as the name of a group`, () => {
        const source = readFileSync(new URL(`../../resources/js/pages/${page}.vue`, import.meta.url), 'utf8');
        assert.match(source, markup);
    });
}
