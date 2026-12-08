// The interval remains 30 seconds; adjacent focus/visibility events coalesce.
export function shouldRefreshBadges({ now, lastStarted, hidden, pending, hasUrl }) {
    return hasUrl && !hidden && !pending && now - lastStarted >= 5000;
}
