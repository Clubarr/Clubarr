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
    const hero = html.indexOf('class="portal-hero"');
    const actions = html.indexOf('class="home-actions"');
    const onboarding = html.indexOf('Finish getting started');
    assert.ok(announcement >= 0 && hero > announcement && actions > hero);
    assert.ok(onboarding > actions);
    assert.equal(html.split('Club update').length - 1, 1);
    assert.match(html, /Important message/);
});

test('no active announcements leaves no empty announcement or system notice container', async () => {
    const html = await render(MemberHome, props);
    assert.doesNotMatch(html, /class="home-announcements"/);
    assert.doesNotMatch(html, /class="home-notices"/);
});
