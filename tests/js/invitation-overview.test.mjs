import assert from 'node:assert/strict';
import test from 'node:test';
import InvitationJourney from '../../resources/js/components/admin/InvitationJourney.vue';
import { render } from './stubs.mjs';

test('shared invitation progress distinguishes recorded visits and server accounts from redemptions', async () => {
    const html = await render(InvitationJourney, { invite: {
        template: false, uses: 3, recordedVisits: 2, recordedJoins: 1, activeAccounts: 4, waitingAccounts: 2,
        delivery: [{ channel: 'Email' }],
    } });
    assert.match(html, /Recorded visits/);
    assert.match(html, /Redemptions/);
    assert.match(html, /Active accounts/);
    assert.match(html, /2 awaiting activation/);
    assert.doesNotMatch(html, /Completed/);
});

test('missing visit history does not assert a link was never opened', async () => {
    const html = await render(InvitationJourney, { invite: { template: false, uses: 1, recordedVisits: 0, recordedJoins: 0, activeAccounts: 0, waitingAccounts: 0, delivery: [] } });
    assert.match(html, /No delivery recorded/);
    assert.match(html, /Recorded visits/);
    assert.doesNotMatch(html, /Not opened|Never opened|Completed/);
});

test('templates do not show recipient progress', async () => {
    const html = await render(InvitationJourney, { invite: { template: true } });
    assert.doesNotMatch(html, /Recorded visits|Active accounts/);
});
