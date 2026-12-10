import { t } from './i18n.js';

const labels = { pending: 'Pending', active: 'Active', trialing: 'Trial', past_due: 'Payment failed', suspended: 'Paused', canceled: 'Ended', expired: 'Ended' };

export const statusLabel = status => t(labels[status] ?? status);

export const every = s => (s.intervalCount > 1
    ? t(s.interval === 'year' ? 'every :count years' : 'every :count months', { count: s.intervalCount })
    : t(s.interval === 'year' ? 'per year' : 'per month'));
