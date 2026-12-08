// Filters for "My requests", over the history already loaded.
import { mark } from './i18n.js';

export const TYPES = [['all', mark('All types')], ['movie', mark('Films')], ['tv', mark('Series')]];
export const STATUSES = [['all', mark('All statuses')], ['waiting', mark('Waiting')], ['processing', mark('In progress')], ['ready', mark('Ready')], ['declined', mark('Declined')]];

const BUCKET = {
    pending: 'waiting', requested: 'waiting', queued: 'waiting',
    processing: 'processing', approved: 'processing', partial: 'processing', imported: 'processing', partial_ready: 'processing',
    available: 'ready',
    declined: 'declined',
};

/** Which filter an entry belongs to; closed ones (expired, cancelled) only show under "All". */
export const bucket = entry => BUCKET[entry.status] ?? 'other';
const kind = entry => (entry.type === 'tv' || entry.type === 'series' ? 'tv' : entry.type === 'movie' ? 'movie' : null);

export function filterRequests(history, type = 'all', status = 'all') {
    return (history ?? []).filter(entry => (type === 'all' || kind(entry) === type) && (status === 'all' || bucket(entry) === status));
}

/** How many entries each type, and each status within the chosen type, would show. */
export function countRequests(history, type = 'all') {
    const list = history ?? [];
    const ofType = filterRequests(list, type, 'all');

    return {
        types: Object.fromEntries(TYPES.map(([key]) => [key, filterRequests(list, key, 'all').length])),
        statuses: Object.fromEntries(STATUSES.map(([key]) => [key, filterRequests(ofType, 'all', key).length])),
    };
}
