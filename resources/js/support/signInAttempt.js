// Inertia reports validation errors and success separately. If a visit ends
// without either, there was no usable response. Never keep a login pending forever.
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
        if (!attempt.responded && !attempt.cancelled) notice('connection');
    }
    function start(url) {
        if (active || form.processing) return;
        notice('');
        const attempt = { responded: false, cancelled: false };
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
                onSuccess: () => { attempt.responded = true; },
                onError: () => { attempt.responded = true; },
                onCancel: () => { attempt.cancelled = true; },
                onFinish: () => finish(attempt),
            });
        } catch {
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
