import assert from 'node:assert/strict';
import test from 'node:test';
import BarChart from '../../resources/js/components/admin/BarChart.vue';
import ConfirmDialog from '../../resources/js/components/admin/ConfirmDialog.vue';
import EmptyState from '../../resources/js/components/admin/EmptyState.vue';
import Meter from '../../resources/js/components/admin/Meter.vue';
import Stat from '../../resources/js/components/admin/Stat.vue';
import StatusBadge from '../../resources/js/components/admin/StatusBadge.vue';
import { render } from './stubs.mjs';

test('a status always carries a word and an icon, not colour alone', async () => {
    const html = await render(StatusBadge, { status: 'fail' });
    assert.match(html, /is-fail/);
    assert.match(html, /Failing/);
    assert.match(html, /<svg/);
    assert.match(await render(StatusBadge, { status: 'ok', label: 'Running' }), /Running/);
});

test('a stat formats its number and shows a tone', async () => {
    const html = await render(Stat, { label: 'Active memberships', value: 12345, tone: 'warn' });
    assert.match(html, /Active memberships/);
    assert.match(html, /12,345|12\.345|12 345/);
    assert.match(html, /is-warn/);
});

test('the empty state works with its default icon', async () => {
    const html = await render(EmptyState, { title: 'Nothing here' });
    assert.match(html, /Nothing here/);
    assert.match(html, /<svg/);
});

test('a meter is clamped and exposes its value to assistive technology', async () => {
    const html = await render(Meter, { value: 150, max: 100, warn: 90, label: 'Disk' });
    assert.match(html, /aria-valuenow="100"/);
    assert.match(html, /is-warn/);
});

test('the bar chart draws one bar per period, a legend for two series and a table', async () => {
    const data = [{ label: 'Mon', values: { done: 3, failed: 1 } }, { label: 'Tue', values: { done: 0, failed: 0 } }, { label: 'Wed', values: { done: 5, failed: 0 } }];
    const html = await render(BarChart, { data, title: 'Jobs', series: [{ key: 'done', label: 'Finished' }, { key: 'failed', label: 'Failed', tone: 'fail' }] });
    assert.equal((html.match(/class="cx-bar"/g) ?? []).length, 2, 'finished parts on Mon and Wed');
    assert.equal((html.match(/class="(cx-bar is-fail|is-fail cx-bar)"/g) ?? []).length, 1, 'one failed part, on Mon');
    assert.match(html, /cx-legend/);
    assert.match(html, /<caption>Jobs<\/caption>/);
    assert.match(html, /role="img" aria-label="Jobs"/);
});

test('one series needs no legend', async () => {
    const html = await render(BarChart, { data: [{ label: 'W1', values: { value: 2 } }], title: 'New members' });
    assert.doesNotMatch(html, /cx-legend/);
});

test('a destructive dialog can not be confirmed before it is acknowledged', async () => {
    const html = await render(ConfirmDialog, { open: true, title: 'Restore?', danger: true, acknowledge: 'I understand' }, { default: () => 'Body' });
    assert.match(html, /is-danger[^>]*disabled/);
    assert.match(html, /I understand/);
});
