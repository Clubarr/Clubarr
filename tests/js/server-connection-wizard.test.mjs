import assert from 'node:assert/strict';
import test from 'node:test';
import { connectionError, initialProvider, policyError, probeCurrent, providerDetails } from '../../resources/js/support/serverConnection.js';
import ServerProviderPicker from '../../resources/js/components/admin/ServerProviderPicker.vue';
import { render } from './stubs.mjs';

const types = { plex: 'Plex', jellyfin: 'Jellyfin', emby: 'Emby', silo: 'Silo' };
const draft = { type: 'jellyfin', name: 'Cinema', url: 'http://192.168.1.10:8096', api_key: 'key', public_url: '', capacity: null };

test('all four providers have credential guidance and selectable cards', async () => {
    const html = await render(ServerProviderPicker, { types, modelValue: 'silo' });
    for (const type of Object.keys(types)) {
        assert.match(html, new RegExp(types[type]));
        assert.ok(providerDetails[type].credential);
    }
    assert.match(html, /Invite by claim link/);
    assert.match(html, /Plex owner token/);
    assert.match(html, /aria-pressed="true"/);
});

test('connection validation permits private HTTP and HTTPS with a base path but rejects credentials or queries in an address', () => {
    assert.equal(connectionError(draft, types), null);
    assert.equal(connectionError({ ...draft, url: 'https://media.example.test/jellyfin' }, types), null);
    for (const url of ['ftp://server.test', 'https://user:pass@server.test', 'https://server.test?token=key', 'https://server.test/#secret', 'server.test', 'https://']) {
        assert.ok(connectionError({ ...draft, url }, types), url);
    }
    assert.ok(connectionError({ ...draft, type: 'other' }, types));
    assert.ok(connectionError({ ...draft, name: '' }, types));
});

test('only Plex sign-in substitutes for a manually entered credential on new servers', () => {
    assert.ok(connectionError({ ...draft, api_key: '' }, types, true));
    assert.equal(connectionError({ ...draft, type: 'plex', api_key: '' }, types, true), null);
    assert.ok(connectionError({ ...draft, type: 'plex', api_key: '' }, types, false));
    assert.equal(connectionError({ ...draft, type: 'silo' }, types), null);
});

test('policy validates member URL and whole-number capacity; empty means unlimited', () => {
    assert.equal(policyError(draft), null);
    assert.equal(policyError({ ...draft, capacity: '' }), null);
    assert.equal(policyError({ ...draft, capacity: 100000, public_url: 'https://media.example.test' }), null);
    for (const capacity of [0, -1, 1.5, 100001, 'invalid']) {
        assert.ok(policyError({ ...draft, capacity }));
    }
    assert.ok(policyError({ ...draft, public_url: 'https://user:password@media.test' }));
    assert.equal(policyError({ ...draft, type: 'plex', public_url: 'unused' }), null);
});

test('a successful probe belongs only to its original draft revision', () => {
    assert.equal(probeCurrent(null, 3), false);
    assert.equal(probeCurrent({ revision: 3, libraries: 0 }, 3), true);
    assert.equal(probeCurrent({ revision: 3, libraries: 0 }, 4), false);
});

test('Plex return resumes the Plex provider and existing edits retain their type', () => {
    assert.equal(initialProvider(null, 'Owner', false), 'plex');
    assert.equal(initialProvider(null, null, true), 'plex');
    assert.equal(initialProvider({ type: 'silo' }, 'Owner', true), 'silo');
    assert.equal(initialProvider(null, null, false), 'jellyfin');
});
