import assert from 'node:assert/strict';
import test from 'node:test';
import MemberHome from '../../resources/js/pages/MemberHome.vue';
import { render } from './stubs.mjs';

const props = {
    site: { name: 'Kino' }, viewer: { name: 'Anna' }, current: 'home',
    urls: { home: '/', access: '/my-access', help: '/help', stats: '/my-stats', join: '/join' },
    accounts: [], membership: { state: 'none' }, warnings: [],
    announcements: [], maintenance: [], resume: null, stats: null,
};

test('admin announcements appear before the welcome banner and quick actions, exactly once', async () => {
    const html = await render(MemberHome, {
        ...props,
        announcements: [{ id: 1, title: 'Club update', body: 'Important message' }],
        onboardingPending: true,
    });
    const announcement = html.indexOf('Club update');
    const hero = html.search(/class="[^"]*\bportal-hero\b[^"]*"/);
    const actions = html.indexOf('class="home-actions"');
    const onboarding = html.indexOf('Finish getting started');
    assert.ok(announcement >= 0 && hero > announcement && actions > hero);
    assert.ok(onboarding > hero && onboarding < actions);
    assert.equal(html.split('Club update').length - 1, 1);
    assert.match(html, /Important message/);
});

test('no active announcements leaves no empty announcement or system notice container', async () => {
    const html = await render(MemberHome, props);
    assert.doesNotMatch(html, /class="home-announcements"/);
    assert.doesNotMatch(html, /class="home-notices"/);
});

test('announcement types and dismissal affordance use the shared notice component', async () => {
    const html = await render(MemberHome, { ...props, announcements: [
        { id: 1, title: 'Critical update', body: 'Check this', type: 'critical' },
        { id: 2, title: 'Optional update', body: 'Read this', type: 'warning', dismissUrl: '/announcements/2/dismiss' },
    ] });
    assert.match(html, /is-fail/);
    assert.match(html, /is-warn/);
    assert.equal(html.split('Dismiss announcement').length - 1, 1);
});
