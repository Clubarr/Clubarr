import assert from 'node:assert/strict';
import test from 'node:test';
import { readFileSync } from 'node:fs';
import { h } from 'vue';
import MxEmpty from '../../resources/js/components/member/MxEmpty.vue';
import { render } from './stubs.mjs';

const source = path => readFileSync(new URL('../../' + path, import.meta.url), 'utf8');

test('compact empty state retains its message and action, without changing the default layout', async () => {
    const props = { title: 'No servers connected', body: 'Enter an invitation.' };
    const slots = { default: () => h('a', { href: '/join' }, 'Enter invitation code') };
    const html = await render(MxEmpty, { ...props, compact: true }, slots);
    assert.match(html, /mx-empty--compact/);
    assert.match(html, /No servers connected/);
    assert.match(html, /Enter an invitation\./);
    assert.match(html, /href="\/join"/);
    assert.doesNotMatch(await render(MxEmpty, props), /mx-empty--compact/);
});

test('first-run member pages use compact empty states but keep independent statistics sources', () => {
    assert.match(source('resources/js/pages/MemberHome.vue'), /<MxEmpty v-else compact[^>]*No servers connected/);
    const stats = source('resources/js/pages/MemberStats.vue');
    assert.match(stats, /<MxEmpty v-if="!available" compact/);
    assert.match(stats, /<MxEmpty v-if="!stored\?\.totals\?\.allPlays" compact/);
    assert.match(stats, /data="numbers"/);
    assert.match(stats, /data="stored"/);
    assert.match(stats, /Seen by Clubarr/);
});

test('request access keeps all existing gated actions in one member action group', () => {
    const view = source('resources/js/pages/MemberRequests.vue');
    const card = view.match(/<RequestAccess[\s\S]*?<\/RequestAccess>/)?.[0];
    assert.ok(card);
    assert.match(card, /class="member-request-access"/);
    assert.match(card, /class="member-request-actions"/);
    assert.match(card, /v-if="enableOwnUrl"/);
    assert.match(card, /selfPermission\.post\(enableOwnUrl/);
    assert.match(card, /v-if="ownAdminUrl"/);
    const notice = view.match(/<MxNotice v-if="requestAccess"[\s\S]*?<\/MxNotice>/)?.[0];
    assert.ok(notice);
    assert.match(notice, /:href="urls\.access"/);
    assert.match(notice, /:href="urls\.help"/);
    assert.match(card, /v-if="urls\.requestSettings"/);
    assert.doesNotMatch(card, /:settings-url=/);
    const css = source('resources/theme/member.css') + source('resources/theme/components.css');
    assert.match(css, /\.member-request-actions\s*\{[^}]*justify-content:\s*flex-start/);
    assert.match(css, /\.mx-empty--compact\s*\{[^}]*grid-template-columns:/);
});

test('long retry labels wrap inside the member notice', () => {
    const css = source('resources/theme/member.css') + source('resources/theme/components.css');
    const rule = css.match(/\.mx-notice-actions \.mx-btn\s*\{([^}]+)\}/)?.[1] ?? '';
    assert.match(rule, /max-width:\s*100%/);
    assert.match(rule, /white-space:\s*normal/);
    assert.match(rule, /overflow-wrap:\s*anywhere/);
});
