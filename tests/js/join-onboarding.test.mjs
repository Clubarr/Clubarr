import assert from 'node:assert/strict';
import test from 'node:test';
import MxJoinProgress from '../../resources/js/components/member/MxJoinProgress.vue';
import MxOnboardingAccounts from '../../resources/js/components/member/MxOnboardingAccounts.vue';
import { render } from './stubs.mjs';

test('join progress handles no guides and never shows account creation as completed before submitting', async () => {
    const html = await render(MxJoinProgress, { current: 1, guideCount: 0 });
    assert.match(html, /Step 2 of 2/);
    assert.match(html, /Server access/);
    assert.match(html, /Your account/);
    assert.equal((html.match(/aria-current="step"/g) ?? []).length, 1);
    assert.doesNotMatch(html, /Ready to watch|100%/);
});

test('multiple guides count as real separate screens', async () => {
    const html = await render(MxJoinProgress, { current: 2, guideCount: 4 });
    assert.match(html, /Step 3 of 6/);
    assert.match(html, /Guide 2 of 4/);
    assert.equal((html.match(/aria-current="step"/g) ?? []).length, 1);
});

test('onboarding shows real ready and pending counts rather than completed checklist ticks', async () => {
    const html = await render(MxOnboardingAccounts, { accounts: [{ id: 1, name: 'Silo', ready: false, setup: 'pending', kind: 'silo' }, { id: 2, name: 'Plex', ready: true, setup: 'ready', kind: 'plex' }, { id: 3, name: 'Emby', ready: false, setup: 'unavailable', kind: 'emby' }], accessUrl: '/my-access' });
    assert.match(html, /1 of 3 servers ready/);
    assert.match(html, /1 awaiting activation/);
    assert.match(html, /1 unavailable/);
    assert.match(html, /href="\/my-access"/);
    assert.doesNotMatch(html, /Your servers are ready/);
});

test('onboarding with no accounts does not say all ready', async () => {
    const html = await render(MxOnboardingAccounts, { accounts: [], accessUrl: '/my-access' });
    assert.match(html, /No server accounts yet/);
    assert.doesNotMatch(html, /0 of 0 servers ready/);
});
