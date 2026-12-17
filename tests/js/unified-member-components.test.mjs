import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
const source = path => readFileSync(new URL('../../' + path, import.meta.url), 'utf8');

test('member and public buttons use a single base and primary rule', () => {
    const shared = source('public/css/portal-chrome.css');
    const member = source('resources/theme/member.css');
    assert.match(shared, /\.mx-btn,\s*\.site-public \.btn\s*\{/);
    assert.match(shared, /\.mx-btn-primary,\s*\.site-public \.btn\.primary\s*\{/);
    assert.doesNotMatch(member, /^\.mx-btn\s*\{/m);
    assert.doesNotMatch(member, /^\.mx-btn-primary\s*\{/m);
});

test('cards, controls and status primitives live in the shared stylesheet', () => {
    const shared = source('public/css/portal-chrome.css');
    const member = source('resources/theme/member.css');
    assert.match(shared, /\.mx-card,\s*\.site-public \.card\s*\{/);
    assert.match(shared, /\.mx-input, \.mx select, \.mx textarea\s*\{/);
    assert.match(shared, /\.mx-status\.is-ok,\s*\.site-public \.status-state\.is-up\s*\{/);
    assert.doesNotMatch(member, /^\.mx-card\s*\{/m);
    assert.doesNotMatch(member, /^\.mx-input, \.mx select, \.mx textarea\s*\{/m);
});
