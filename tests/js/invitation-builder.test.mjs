import assert from 'node:assert/strict';
import test from 'node:test';
import { accessError, rulesError, builderPayload, templateKind, libraryDescription, errorStep } from '../../resources/js/support/invitationBuilder.js';
import InvitationPreview from '../../resources/js/components/admin/InvitationPreview.vue';
import { render } from './stubs.mjs';

const media = [{ id: 1, name: 'Silo', type: 'Silo', libraries: [{ id: 11, name: 'Films' }] }, { id: 2, name: 'Plex', type: 'Plex', libraries: [{ id: 22, name: 'Series' }] }];
const draft = { label: 'Family', servers: [{ id: 1, libraries: [11] }], max_uses: 1, expires_at: '2027-01-01T10:00', access_days: 90, seerr_access: true, request_limit: 0, max_streams: 2, member_group_id: 1, wizard_bundle_id: 2, greeting: '<script>private</script>', send_to: 'member@example.test', send_discord: '123456789012345', template: false };

test('restricted or unavailable libraries cannot silently turn into all access', () => {
    assert.equal(accessError(draft, { 1: true }, media), '');
    assert.match(accessError({ ...draft, servers: [{ id: 1, libraries: [] }] }, { 1: true }, media), /library/i);
    assert.match(accessError({ ...draft, servers: [{ id: 1, libraries: [22] }] }, { 1: true }, media), /library/i);
    assert.match(accessError({ ...draft, servers: [{ id: 3, libraries: [] }] }, {}, media), /server/i);
    assert.match(libraryDescription({ id: 1, libraries: [] }, media[0], true), /No libraries/);
    assert.equal(libraryDescription({ id: 1, libraries: [] }, media[0], false), 'All libraries');
    assert.match(libraryDescription({ id: 1, libraries: [22] }, media[0], true), /Unavailable/);
});

test('rule validation respects no expiry, zero request quota and numeric bounds', () => {
    assert.equal(rulesError(draft, 'single', true), '');
    assert.equal(rulesError({ ...draft, max_uses: null, expires_at: null }, 'shared', true), '');
    assert.match(rulesError({ ...draft, max_uses: 0 }, 'shared', true), /redemptions/i);
    assert.match(rulesError({ ...draft, access_days: 1.5 }, 'single', true), /duration/i);
    assert.match(rulesError({ ...draft, max_streams: 51 }, 'single', true), /streams/i);
    assert.match(rulesError({ ...draft, request_limit: -1 }, 'single', true), /requests/i);
});

test('payload preserves selected libraries and removes hidden delivery and request values', () => {
    const single = builderPayload(draft, 'single', true);
    assert.deepEqual(single.servers, draft.servers);
    assert.equal(single.request_limit, 0);
    const template = builderPayload(draft, 'template', false);
    assert.equal(template.template, true);
    assert.equal(template.expires_at, null);
    assert.equal(template.send_to, null);
    assert.equal(template.send_discord, null);
    assert.equal(template.seerr_access, false);
    assert.equal(template.request_limit, null);
    assert.equal(builderPayload({ ...draft, max_uses: 10 }, 'single', true).max_uses, 1);
    assert.equal(templateKind({ max_uses: null }), 'shared');
    assert.equal(templateKind({ max_uses: 4 }), 'shared');
    assert.equal(templateKind({ max_uses: 1 }), 'single');
});

test('validation returns to the earliest relevant step', () => {
    assert.equal(errorStep({ 'servers.0.libraries': 'Invalid', send_to: 'Invalid' }), 0);
    assert.equal(errorStep({ max_streams: 'Invalid' }), 1);
    assert.equal(errorStep({ greeting: 'Invalid', send_to: 'Invalid' }), 2);
    assert.equal(errorStep({ unknown: 'Invalid' }), 3);
});

test('review is an escaped draft with precise server, quota and expiry facts', async () => {
    const html = await render(InvitationPreview, { draft, media, restricted: { 1: true }, siteName: 'WaffleHub', timeZone: 'Europe/Copenhagen', groups: [{ id: 1, name: 'Family group' }], wizards: [{ id: 2, name: 'Start here' }], requestsEnabled: true, kind: 'single' });
    assert.match(html, /WaffleHub/);
    assert.match(html, /Films/);
    assert.match(html, /0 per week/);
    assert.match(html, /90 days/);
    assert.match(html, /Europe\/Copenhagen/);
    assert.match(html, /Family group/);
    assert.match(html, /Start here/);
    assert.match(html, /&lt;script&gt;private&lt;\/script&gt;/);
    assert.doesNotMatch(html, /<script>|href="[^"]*\/join\//);
});
