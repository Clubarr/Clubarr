// Keep asynchronous connection test results tied to the editor inputs that started them.
export function connectionTestState() {
    let revision = 0;
    return {
        begin: () => ++revision,
        invalidate: () => { revision++; },
        current: attempt => attempt === revision,
    };
}

// An explicit stored connection stays explicit; new routing can reuse saved credentials.
export function preferSavedIntegration(saved) {
    if (saved?.usesIntegration) return true;
    return Boolean(saved?.integrationUrl && !saved.enabled && !saved.url);
}
