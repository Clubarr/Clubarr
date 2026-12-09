import assert from 'node:assert/strict';
import test from 'node:test';
import { healthCounts, filterHealth, filterJobs, diagnosticSummary, previewGuard, backupMatches, backupResponseError } from '../../resources/js/support/systemMaintenanceV2.js';

test('health counts do not count off or missing checks as healthy', () => {
    assert.deepEqual(healthCounts({ database: { status: 'ok' }, queue: { status: 'fail' }, backups: { status: 'off' }, disk: { status: 'warn' }, other: {} }), { ok: 1, warn: 1, fail: 1, off: 1, unknown: 1 });
});

test('filter health by visible name and status without searching addresses', () => {
    const rows = [{ name: 'Silo', status: 'off', host: 'private.local' }, { name: 'Plex', status: 'fail' }];
    assert.deepEqual(filterHealth(rows, 'silo', 'off'), [rows[0]]);
    assert.deepEqual(filterHealth(rows, 'private.local'), []);
});

test('job search is bounded to returned names and states, not error contents', () => {
    const jobs = [{ name: 'Sync', state: 'running' }, { name: 'Sync', state: 'delayed', error: 'secret' }];
    assert.deepEqual(filterJobs(jobs, 'sync', 'running'), [jobs[0]]);
    assert.deepEqual(filterJobs(jobs, 'secret'), []);
});

test('support summary is allowlisted and includes no raw hosts, paths, errors or payloads', () => {
    const snapshot = { schema: 1, checked_at: '2026-12-08T12:00:00Z', status: 'warn', version: '0.46.0-beta', components: {
        database: { status: 'ok', driver: 'sqlite', path: '/private', error: 'secret' },
        integrations: { status: 'fail', services: [{ host: 'private.local', name: 'Secret' }] },
        queue: { status: 'warn', pending: { default: 3 }, failed_total: 1, payload: 'token' },
    } };
    const summary = diagnosticSummary(snapshot);
    assert.deepEqual(summary.components, { database: { status: 'ok', driver: 'sqlite' }, queue: { status: 'warn', failed_total: 1 }, integrations: { status: 'fail' } });
    assert.equal(summary.version, '0.46.0-beta');
    assert.doesNotMatch(JSON.stringify(summary), /private|secret|token/i);
});

test('a later preview or changed selection invalidates the first response', () => {
    const guard = previewGuard();
    const first = guard.begin();
    assert.equal(guard.current(first), true);
    guard.invalidate();
    assert.equal(guard.current(first), false);
    const second = guard.begin();
    assert.equal(guard.current(first), false);
    assert.equal(guard.current(second), true);
});

test('backup history filters only returned filenames and kinds', () => {
    const rows = [{ name: 'first.sqlite', kind: 'automatic' }, { name: 'second.sqlite', kind: 'before-update' }];
    assert.deepEqual(backupMatches(rows, 'second', 'before-update'), [rows[1]]);
    assert.deepEqual(backupMatches(rows, '', 'automatic'), [rows[0]]);
});

test('backup responses explain rejected uploads, expired sessions and server failures', () => {
    assert.equal(backupResponseError(413, false, null), 'The backup file exceeds the server upload limit.');
    assert.equal(backupResponseError(419, false, null), 'Your session has expired. Reload the page and sign in again.');
    assert.equal(backupResponseError(200, true, null), 'Your session has expired. Reload the page and sign in again.');
    assert.equal(backupResponseError(422, false, { message: 'Invalid input.', errors: { file: ['The file failed to upload.'] } }), 'The file failed to upload.');
    assert.equal(backupResponseError(422, false, { message: 'Wrong password, or the file is damaged.' }), 'Wrong password, or the file is damaged.');
    assert.equal(backupResponseError(500, false, { message: 'private exception' }), 'The server could not check the backup. Check the container log.');
    assert.equal(backupResponseError(200, false, null), 'The server returned an unexpected response. Reload the page and try again.');
    assert.equal(backupResponseError(200, false, { ok: false, problems: ['Invalid backup'] }), null);
    assert.equal(backupResponseError(200, false, { ok: true }), null);
});
