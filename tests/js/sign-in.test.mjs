import assert from 'node:assert/strict';
import test from 'node:test';
import { signInAttempt } from '../../resources/js/support/signInAttempt.js';

function setup() {
    let callbacks;
    let timer;
    let resets = 0;
    let cancels = 0;
    const notices = [];
    const form = {
        processing: false,
        post(url, options) { callbacks = options; this.processing = true; },
        cancel() { cancels++; this.processing = false; callbacks.onCancel(); callbacks.onFinish(); },
        reset(field) { assert.equal(field, 'password'); resets++; },
    };
    const attempt = signInAttempt(form, 'password', value => notices.push(value), {
        schedule: fn => { timer = fn; return 1; },
        unschedule: () => { timer = undefined; },
    });
    return { form, attempt, notices, callbacks: () => callbacks, expire: () => timer?.(), resets: () => resets, cancels: () => cancels };
}

test('an explicit network failure shows an error', () => {
    const s = setup();
    s.attempt.start('/login');
    s.callbacks().onNetworkError(new Error('offline'));
    s.callbacks().onFinish();
    assert.deepEqual(s.notices, ['', 'connection']);
    assert.equal(s.resets(), 1);
});

test('a slow request is cancelled with feedback and can be retried', () => {
    const s = setup();
    s.attempt.start('/login');
    s.expire();
    assert.equal(s.cancels(), 1);
    assert.deepEqual(s.notices, ['', 'timeout']);
    s.attempt.start('/login');
    s.callbacks().onSuccess();
    s.callbacks().onFinish();
    assert.equal(s.notices.at(-1), '');
});

test('validation errors keep the server message and successful requests clear the timer', () => {
    const s = setup();
    s.attempt.start('/login');
    s.callbacks().onError({ email: 'Invalid credentials' });
    s.callbacks().onFinish();
    s.expire();
    assert.deepEqual(s.notices, ['']);
    assert.equal(s.cancels(), 0);
});

test('leaving the page cancels the request without showing an error', () => {
    const s = setup();
    s.attempt.start('/login');
    s.attempt.dispose();
    s.expire();
    assert.deepEqual(s.notices, ['']);
    assert.equal(s.cancels(), 1);
});

test('a visit finishing during a successful redirect does not flash a connection error', () => {
    const s = setup();
    s.attempt.start('/login');
    s.callbacks().onFinish();
    s.callbacks().onSuccess();
    assert.deepEqual(s.notices, ['']);
    assert.equal(s.resets(), 1);
});

test('an HTTP exception still reports failure', () => {
    const s = setup();
    s.attempt.start('/login');
    assert.equal(s.callbacks().onHttpException({ status: 503 }), false);
    s.callbacks().onFinish();
    assert.deepEqual(s.notices, ['', 'connection']);
});
