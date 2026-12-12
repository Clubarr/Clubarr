import assert from 'node:assert/strict';
import test from 'node:test';
import MarketplaceState from '../../resources/js/components/admin/MarketplaceState.vue';
import { render } from './stubs.mjs';

test('installed extensions distinguish failure, disabled and enabled states', async () => {
    for (const [state, label, tone] of [['failed', 'Failed', 'fail'], ['disabled', 'Disabled', 'off'], ['enabled', 'Enabled', 'ok']]) {
        const html = await render(MarketplaceState, { state });
        assert.match(html, new RegExp(label));
        assert.match(html, new RegExp('is-' + tone));
    }
    assert.doesNotMatch(await render(MarketplaceState, {}), /cx-status/);
});
