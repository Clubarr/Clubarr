import assert from 'node:assert/strict';
import test from 'node:test';
import { readFileSync } from 'node:fs';
import { render } from './stubs.mjs';
import { setTranslations } from '../../resources/js/support/i18n.js';
import MyRequests from '../../resources/js/components/member/requests/MyRequests.vue';
import TitleRail from '../../resources/js/components/member/TitleRail.vue';
import { recommendationItems } from '../../resources/js/support/memberPortalV3.js';

test('recommendations use the authorized library search without changing source objects', async () => {
    setTranslations({}, 'en');
    const items = Object.freeze([Object.freeze({ title: 'Sea & Sky', poster: '/poster' })]);
    const links = recommendationItems(items, '/find');
    assert.equal(links[0].href, '/find?q=Sea%20%26%20Sky');
    assert.equal(items[0].href, undefined);
    const html = await render(TitleRail, { items: links, label: 'Popular' });
    assert.match(html, /href="\/find\?q=Sea%20%26%20Sky"/);
    assert.equal(recommendationItems(items, null)[0].href, undefined);
    assert.equal(recommendationItems([{ title: 'A' }], '/find')[0].href, undefined);
});

test('empty request history uses a compact state', async () => {
    const html = await render(MyRequests, { history: [], loading: false });
    assert.match(html, /mx-empty--compact/);
    assert.match(html, /Your submitted requests will appear here/);
});

test('all portal toggle buttons have a visible selected state regardless of button theme', () => {
    const css = readFileSync(new URL('../../public/css/portal-chrome.css', import.meta.url), 'utf8');
    assert.match(css, /\.mx-btn\[aria-pressed="true"\][^}]*box-shadow:\s*inset/);
    assert.match(css, /\.mx-btn\[aria-pressed="true"\][^}]*text-decoration:\s*underline/);
});
