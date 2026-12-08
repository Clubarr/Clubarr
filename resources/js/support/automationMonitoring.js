// Snapshot summaries: unvisited branches are not assumed to be failures or completed work.
export function summarizeSteps(steps) {
    const counts = { total: steps.length, done: 0, failed: 0, pending: 0, skipped: 0, notReached: 0, other: 0 };
    for (const step of steps) {
        if (['succeeded', 'preview'].includes(step.status)) counts.done++;
        else if (step.status === 'failed') counts.failed++;
        else if (['waiting', 'retrying', 'running'].includes(step.status)) counts.pending++;
        else if (step.status === 'skipped') counts.skipped++;
        else if (step.status === 'not_reached') counts.notReached++;
        else counts.other++;
    }
    return counts;
}
export function filterSteps(steps, filter) {
    if (filter === 'attention') return steps.filter(step => ['failed', 'retrying'].includes(step.status) || step.error);
    if (filter === 'reached') return steps.filter(step => step.status !== 'not_reached');
    return steps;
}
export function elapsedSeconds(start, end) {
    if (!start || !end) return null;
    const a = Date.parse(start), b = Date.parse(end);
    return Number.isFinite(a) && Number.isFinite(b) && b >= a ? Math.floor((b - a) / 1000) : null;
}
