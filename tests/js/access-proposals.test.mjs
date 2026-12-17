import assert from 'node:assert/strict';
import test from 'node:test';
import AccessProposalForm from '../../resources/js/components/admin/AccessProposalForm.vue';
import { render } from './stubs.mjs';

test('proposals are clearly separate from live access and require an explicit scope', async () => {
    const preview = { targets: [{ id: 1, name: 'Home', libraries: [{ id: 'films', name: 'Films' }] }], rules: [],
        createUrl: '/create', cancelUrl: '/cancel', requestKey: 'key', now: 1797350400 };
    const html = await render(AccessProposalForm, { preview });
    assert.match(html, /No live access changes/);
    assert.match(html, /Select scope/);
    assert.match(html, /Reason/);
    assert.match(html, /Start \(UTC\)/);
    assert.match(html, /Save proposal/);
});
