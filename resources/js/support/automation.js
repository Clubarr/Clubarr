// Labels and tones for workflow runs and steps. Labels are English keys: pass them through t() where shown.
import { relative } from './format.js';
import { mark } from './i18n.js';

export const RUN_STATUSES = ['queued', 'running', 'waiting', 'awaiting_approval', 'succeeded', 'failed', 'cancelled'];
export const OPEN_STATUSES = ['queued', 'running', 'waiting', 'awaiting_approval'];

const RUN = {
    queued: [mark('Queued'), 'info'], running: [mark('Running'), 'info'], waiting: [mark('Waiting'), 'off'], awaiting_approval: [mark('Awaiting approval'), 'warn'],
    succeeded: [mark('Succeeded'), 'ok'], failed: [mark('Failed'), 'fail'], cancelled: [mark('Stopped'), 'off'],
};
const STEP = {
    succeeded: [mark('Done'), 'ok'], failed: [mark('Failed'), 'fail'], retrying: [mark('Trying again'), 'warn'], waiting: [mark('Waiting'), 'off'], preview: [mark('Would run'), 'info'],
    running: [mark('Running'), 'info'], skipped: [mark('Skipped'), 'off'], not_reached: [mark('Not reached'), 'off'],
};

export const runStatus = status => RUN[status] ?? [status, 'off'];
export const stepStatus = status => STEP[status] ?? [status, 'off'];
// How a run started (workflow_runs.trigger), in words.
const TRIGGERS = { event: mark('An event'), schedule: mark('The schedule'), window: mark('A membership\'s end'), manual: mark('An admin') };
export const triggerLabel = trigger => TRIGGERS[trigger] ?? trigger;
export const isOpen = status => OPEN_STATUSES.includes(status);
export const canRetry = run => ['failed', 'cancelled'].includes(run.status) && !run.dry;

/** Relative time for a point that may be in the future; a dash for none. */
export const when = (iso, now) => (iso ? relative(iso, now) : '—');

/** Event meta as [key, value] rows, with objects flattened to text. */
export const metaRows = meta => Object.entries(meta ?? {}).map(([k, v]) => [k.replace(/_/g, ' '), typeof v === 'object' && v !== null ? JSON.stringify(v) : String(v ?? '—')]);

export const excerpt = (text, max = 90) => (text && text.length > max ? `${text.slice(0, max - 1)}…` : (text ?? ''));
