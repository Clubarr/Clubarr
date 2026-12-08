import assert from 'node:assert/strict';
import test from 'node:test';
import { previewMail, filterDeliveries } from '../../resources/js/support/notificationCenter.js';

test('mail preview substitutes known sample variables only, without interpreting markup', () => {
    assert.equal(previewMail('Hi {name} <b>{unknown}</b>', '', { name:'Example member' }), 'Hi Example member <b>{unknown}</b>');
    assert.equal(previewMail('   ', 'Default {site}', { site:'Clubarr' }), 'Default Clubarr');
    assert.equal(previewMail('{name}', '', { name:'{site}', site:'Clubarr' }), '{site}');
});
test('delivery filters never treat retry or skipped as accepted', () => {
    const rows = [{channel:'discord', status:'accepted'}, {channel:'discord', status:'retrying'}, {channel:'ntfy', status:'skipped'}];
    assert.deepEqual(filterDeliveries(rows, 'discord', 'retrying'), [rows[1]]);
    assert.deepEqual(filterDeliveries(rows, '', 'accepted'), [rows[0]]);
    assert.deepEqual(filterDeliveries(rows, 'ntfy', 'accepted'), []);
});
