import assert from 'node:assert/strict';
import test from 'node:test';
import { dashboardWidgets, normalizeLayout, moveWidget, resizeWidget, visibleWidgets, setWidgetHidden } from '../../resources/js/support/dashboardLayout.js';

test('layout keeps known widgets once and restores omitted defaults', () => {
    const layout = normalizeLayout([{ id: 'media', size: 'half' }, { id: 'media', size: 'wide' }, { id: 'unknown', size: 'half' }, { id: 'metrics', size: 'bad' }]);
    assert.deepEqual(layout.map(item => item.id), ['media', 'metrics', 'operations', 'trends', 'plugins', 'members']);
    assert.equal(layout[0].size, 'half');
    assert.equal(layout[1].size, 'wide');
    assert.deepEqual(normalizeLayout(null).map(item => item.id), dashboardWidgets.map(item => item.id));
});

test('move and resize preserve other entries and reject invalid changes', () => {
    const initial = normalizeLayout(null);
    const moved = moveWidget(initial, 'media', -1);
    assert.deepEqual(moved.map(item => item.id), ['metrics', 'operations', 'trends', 'media', 'plugins', 'members']);
    assert.equal(initial[4].id, 'media');
    assert.deepEqual(moveWidget(initial, 'metrics', -1), initial);
    assert.deepEqual(moveWidget(initial, 'media', 2), initial);
    assert.equal(resizeWidget(moved, 'media', 'half').find(item => item.id === 'media').size, 'half');
    assert.deepEqual(resizeWidget(moved, 'media', 'invalid'), moved);
});

test('permission-restricted widgets are excluded but loading widgets remain eligible', () => {
    const layout = normalizeLayout(null);
    assert.deepEqual(visibleWidgets(layout, { memberships: null, admissions: null, requests: null, backups: null, growth: null, jobs: null, pluginWidgets: null, activity: null }).map(item => item.id), ['operations', 'media']);
    assert.deepEqual(visibleWidgets(layout, {}).map(item => item.id), layout.map(item => item.id));
    assert.deepEqual(visibleWidgets(layout, { pluginWidgets: [] }).map(item => item.id), layout.map(item => item.id));
});

test('movement among available widgets skips restricted positions', () => {
    const initial = normalizeLayout(null);
    const moved = moveWidget(initial, 'media', -1, ['operations', 'media']);
    assert.deepEqual(visibleWidgets(moved, { memberships: null, admissions: null, requests: null, backups: null, growth: null, jobs: null, pluginWidgets: null, activity: null }).map(item => item.id), ['media', 'operations']);
    assert.equal(moved[0].id, 'metrics');
    assert.equal(moved[4].id, 'operations');
});

test('media widget is hidden when server and live playback permissions are both absent', () => {
    const layout = normalizeLayout(null);
    assert.ok(!visibleWidgets(layout, { servers: null, liveDataUrl: null }).some(item => item.id === 'media'));
    assert.ok(visibleWidgets(layout, { servers: null, liveDataUrl: '/admin/analytics/live/data' }).some(item => item.id === 'media'));
});

test('personal visibility preserves order and protects the operations widget', () => {
    const initial = normalizeLayout([{ id: 'media', size: 'half', hidden: true }, { id: 'operations', size: 'wide', hidden: true }]);
    assert.equal(initial[0].hidden, true);
    assert.equal(initial[1].hidden, false);
    assert.equal(setWidgetHidden(initial, 'media', false)[0].hidden, false);
    assert.equal(setWidgetHidden(initial, 'operations', true)[1].hidden, false);
    assert.ok(!visibleWidgets(initial, {}).some(item => item.id === 'media'));
    assert.ok(visibleWidgets(initial, {}, true).some(item => item.id === 'media'));
    assert.ok(!visibleWidgets(initial, { servers: null, liveDataUrl: null }, true).some(item => item.id === 'media'));
});
