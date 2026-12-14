// Inertia can finish a visit during a redirect without delivering a success
// callback to the departing component. Report explicit transport/HTTP errors,
// not an inferred failure from onFinish. The deadline still bounds requests.
export function signInAttempt(form, sensitiveField, notice, {
    schedule = fn => setTimeout(fn, 30000),
    unschedule = timer => clearTimeout(timer),
} = {}) {
    let active = null;
    function finish(attempt) {
        if (active !== attempt) return;
        unschedule(attempt.timer);
        active = null;
        form.reset(sensitiveField);
    }
    function failed(attempt) {
        if (active === attempt && !attempt.cancelled) notice('connection');
        return false;
    }
    function start(url) {
        if (active || form.processing) return;
        notice('');
        const attempt = { cancelled: false };
        active = attempt;
        attempt.timer = schedule(() => {
            if (active !== attempt) return;
            attempt.cancelled = true;
            notice('timeout');
            form.cancel();
            finish(attempt);
        });
        try {
            form.post(url, {
                onSuccess: () => { if (active === attempt && !attempt.cancelled) notice(''); },
                onError: () => { /* Inertia displays server-side validation errors. */ },
                onNetworkError: () => failed(attempt),
                onHttpException: response => {
                    // Inertia location responses are navigation, not a failed login.
                    const headers = response?.headers;
                    if (response?.status === 409 && (headers?.get?.('x-inertia-location') || headers?.['x-inertia-location'])) return;
                    return failed(attempt);
                },
                onCancel: () => { attempt.cancelled = true; },
                onFinish: () => finish(attempt),
            });
        } catch {
            failed(attempt);
            finish(attempt);
        }
    }
    function dispose() {
        if (!active) return;
        const attempt = active;
        attempt.cancelled = true;
        form.cancel();
        finish(attempt);
    }
    return { start, dispose };
}
