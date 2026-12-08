import assert from 'node:assert/strict';
import test from 'node:test';
import ServerLibraryCard from '../../resources/js/components/admin/ServerLibraryCard.vue';
import { render } from './stubs.mjs';

const library = { id: 1, name: 'Films', kind: 'movie', accountScopes: 0, invitationScopes: null, detailUrl: '/libraries?library=1' };
test('library card distinguishes zero configured accounts from restricted invitation data', async () => {
    const html = await render(ServerLibraryCard, { library });
    assert.match(html, /Films/);
    assert.match(html, /0/);
    assert.match(html, /Stored account scopes/);
    assert.doesNotMatch(html, /Invitation scopes/);
    assert.match(html, /library=1/);
});
test('library card includes permitted invitation counts and unknown library types', async () => {
    const html = await render(ServerLibraryCard, { library: { ...library, kind: null, invitationScopes: 3 } });
    assert.match(html, /Unknown type/);
    assert.match(html, /Invitation scopes/);
    assert.match(html, />3</);
});
