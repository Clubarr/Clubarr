// Clipboard API requires a secure context. On local HTTP, try the
// selected read-only field via the legacy copy command. A blocked copy
// leaves the field selected for manual copying; never report false success.
export async function copyInvitationLink(link, input, nav = globalThis.navigator, doc = globalThis.document) {
    if (!link) return false;
    try {
        if (typeof nav?.clipboard?.writeText === 'function') {
            await nav.clipboard.writeText(link);
            return true;
        }
    } catch {
        // Browser denied modern clipboard access; try the local fallback.
    }
    if (!input) return false;
    try {
        input.focus();
        input.select();
        return doc?.execCommand?.('copy') === true;
    } catch {
        return false;
    }
}
