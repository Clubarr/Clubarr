import assert from 'node:assert/strict';
import test from 'node:test';
import { filterWorkflows } from '../../resources/js/support/automationOverview.js';

const rows = [
    { id: 1, name: 'Renew access', description: 'Membership reminder', enabled: true, failed: 0 },
    { id: 2, name: 'Server check', description: 'Jellyfin', enabled: true, failed: 2 },
    { id: 3, name: 'Welcome', description: 'Invitation', enabled: false, failed: 1 },
];
test('workflow filters combine search and state without mutating the list', () => {
    assert.deepEqual(filterWorkflows(rows, 'active', ' jellyfin ').map(w => w.id), [2]);
    assert.deepEqual(filterWorkflows(rows, 'failed', '').map(w => w.id), [2,3]);
    assert.deepEqual(filterWorkflows(rows, 'inactive', '').map(w => w.id), [3]);
    assert.deepEqual(filterWorkflows(rows, 'all', 'missing'), []);
    assert.deepEqual(rows.map(w => w.id), [1,2,3]);
});
