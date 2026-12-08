import assert from 'node:assert/strict';
import test from 'node:test';
import InvitationTemplateCard from '../../resources/js/components/admin/InvitationTemplateCard.vue';
import { copyTemplateDraft } from '../../resources/js/support/invitationBuilder.js';
import { render } from './stubs.mjs';

const template = { id: 1, name: 'Family', ready: true, issues: [], servers: [{ name: 'Silo', type: 'Silo', enabled: true, all: false, libraries: ['Films'], missing: 0 }], rules: { max_uses: 3, access_days: 90, max_streams: 2, seerr_access: true, request_limit: 0, member_group_id: null, wizard_bundle_id: null }, defaults: { max_uses: 3, servers: [{ id: 4, libraries: [11] }], greeting: 'Welcome' }, edit: '/admin/invitations/1/details' };

test('ready template card shows actual access and offers review, duplicate and bulk actions', async () => {
    const html = await render(InvitationTemplateCard, { template, canCreate: true, canBulk: true, requestsEnabled: true });
    assert.match(html, /Ready to use/);
    assert.match(html, /Films/);
    assert.match(html, /90 days/);
    assert.match(html, /0 per week/);
    assert.match(html, /Use template/);
    assert.match(html, /Duplicate/);
    assert.match(html, /Bulk invite/);
});

test('broken template only offers repair and never all-library fallback', async () => {
    const html = await render(InvitationTemplateCard, { template: { ...template, ready: false, defaults: null, issues: ['Selected library missing'], servers: [{ name: 'Silo', type: 'Silo', enabled: true, all: false, libraries: [], missing: 1 }] }, canCreate: true, canBulk: true });
    assert.match(html, /Needs attention/);
    assert.match(html, /Selected library missing/);
    assert.match(html, /Edit template/);
    assert.doesNotMatch(html, /Use template|Duplicate|Bulk invite|All libraries/);
});

test('duplicating a template copies its restricted scope and limits without mutating the source', () => {
    const draft = copyTemplateDraft(template);
    assert.equal(draft.label, 'Family copy');
    assert.equal(draft.template, true);
    assert.equal(draft.max_uses, 3);
    assert.deepEqual(draft.servers, template.defaults.servers);
    draft.servers[0].libraries.push(12);
    assert.deepEqual(template.defaults.servers[0].libraries, [11]);
    assert.equal(copyTemplateDraft({ ...template, ready: false, defaults: null }), null);
});
