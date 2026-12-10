// Bounded polling for an order's status: backs off, stops on a terminal state, and gives up after
// about two and a half minutes (the page then offers a manual refresh).
const DELAYS = [2000, 3000, 5000, 8000, 10000, 15000, 15000, 20000, 20000, 30000, 30000];

export function pollDelays() {
    return [...DELAYS];
}

export function shouldPoll(status, attempt) {
    return !status?.terminal && attempt < DELAYS.length;
}
