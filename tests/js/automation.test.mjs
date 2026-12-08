import assert from 'node:assert/strict';
import test from 'node:test';
import AdminWorkflowRun from '../../resources/js/pages/AdminWorkflowRun.vue';
import { canRetry, excerpt, isOpen, metaRows, runStatus, stepStatus, when } from '../../resources/js/support/automation.js';
import { render } from './stubs.mjs';

test('statuses map to a label and a tone', () => {
    assert.deepEqual(runStatus('awaiting_approval'), ['Awaiting approval', 'warn']);
    assert.deepEqual(stepStatus('not_reached'), ['Not reached', 'off']);
    assert.deepEqual(runStatus('odd'), ['odd', 'off']);
});

test('open runs and retryable runs', () => {
    assert.ok(isOpen('waiting') && !isOpen('failed'));
    assert.ok(canRetry({ status: 'failed', dry: false }) && canRetry({ status: 'cancelled', dry: false }));
    assert.ok(!canRetry({ status: 'failed', dry: true }) && !canRetry({ status: 'succeeded', dry: false }));
});

test('time, meta and excerpt helpers', () => {
    const now = Date.parse('2026-01-01T12:00:00Z');
    assert.match(when('2026-01-01T11:00:00Z', now), /1 hr|1 h|hour/);
    assert.equal(when(null), '—');
    assert.deepEqual(metaRows({ old_end: '2026-01-01', n: 3, o: { a: 1 } }), [['old end', '2026-01-01'], ['n', '3'], ['o', '{"a":1}']]);
    assert.equal(excerpt('x'.repeat(100), 10).length, 10);
});

const run = (over = {}) => ({ id: 7, workflow: 'Nightly', workflowId: 1, status: 'failed', trigger: 'On a schedule', dry: false, depth: 0, subject: 'Ann', createdAt: '2026-01-01T10:00:00Z',
    finishedAt: null, resumeAt: null, error: null, version: 2, canManage: true, workflowEnabled: true, canRetryRun: true, startedAt: null, observedAt: null, context: { event: null }, approvedAt: null, approvedBy: null, sweep: null, sweepSize: 0, ...over });
const step = (id, status, over = {}) => ({ id, type: 'x', kind: 'action', label: `Step ${id}`, destructive: false, status, attempt: 1, summary: null, error: null, branch: null, startedAt: null, finishedAt: null, nextAttemptAt: null, ...over });
const urls = { retry: '/r', approve: '/a', cancel: '/c', workflow: '/w', workflows: '/ws' };

test('the run page shows every step state, branches and actions', async () => {
    const steps = [step('a', 'succeeded', { summary: 'Sent' }), step('b', 'failed', { error: 'Boom', attempt: 3, branch: 'false' }), step('c', 'not_reached')];
    const html = await render(AdminWorkflowRun, { site: { name: 'C' }, viewer: {}, urls, current: 'workflows', run: run({ error: 'Boom' }), steps });
    for (const text of ['Sent', 'Boom', 'Attempt 3', 'Done', 'Failed', 'Not reached', 'Try again']) assert.match(html, new RegExp(text));
    assert.match(html, /is-dim/);
    assert.match(html, /Answer<\/span>|Answer: No|Answer/);
    assert.doesNotMatch(html, /Approve/);
});

test('an approval run offers approve all and stop all', async () => {
    const html = await render(AdminWorkflowRun, { site: { name: 'C' }, viewer: {}, urls, current: 'workflows', run: run({ status: 'awaiting_approval', sweep: 's', sweepSize: 4 }), steps: [step('a', 'preview')] });
    assert.match(html, /Approve all 4/);
    assert.match(html, /Stop all/);
    assert.doesNotMatch(html, /Try again/);
});

test('monitoring counts terminal, waiting and unvisited steps separately', async () => {
    const { summarizeSteps, filterSteps } = await import('../../resources/js/support/automationMonitoring.js');
    const steps = [{id:'a', status:'succeeded'}, {id:'b', status:'preview'}, {id:'c', status:'retrying', error:'Network'}, {id:'d', status:'not_reached'}, {id:'e', status:'failed'}, {id:'f', status:'skipped'}];
    assert.deepEqual(summarizeSteps(steps), { total:6, done:2, failed:1, pending:1, skipped:1, notReached:1, other:0 });
    assert.deepEqual(filterSteps(steps, 'attention').map(s => s.id), ['c','e']);
    assert.deepEqual(filterSteps(steps, 'reached').map(s => s.id), ['a','b','c','e','f']);
    assert.equal(summarizeSteps([{status:'unexpected'}]).other, 1);
    assert.deepEqual(filterSteps(steps, 'all'), steps);
});
test('wall clock durations require real timestamps and never invent a start', async () => {
    const { elapsedSeconds } = await import('../../resources/js/support/automationMonitoring.js');
    const start = '2026-12-08T10:00:00Z';
    assert.equal(elapsedSeconds(start, '2026-12-08T10:01:05Z'), 65);
    assert.equal(elapsedSeconds(null, '2026-12-08T10:01:05Z'), null);
    assert.equal(elapsedSeconds(start, '2026-12-08T09:00:00Z'), null);
    assert.equal(elapsedSeconds(start, 'bad'), null);
});

test('monitoring shows real duration, separates stopped runs and hides forbidden retries', async () => {
    const html = await render(AdminWorkflowRun, { site: { name: 'C' }, viewer: {}, urls, current: 'workflows',
        run: run({ status:'cancelled', error:'Stopped by admin', canManage:false, startedAt:'2026-01-01T10:00:00Z', finishedAt:'2026-01-01T10:02:05Z' }),
        steps: [step('a','succeeded'),step('b','not_reached')] });
    assert.match(html, /Execution overview/);
    assert.match(html, /2 min 5 sec/);
    assert.match(html, /Run stopped/);
    assert.doesNotMatch(html, /This run failed|Try again/);
});
