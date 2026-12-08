import { mark } from './i18n.js';

export function communityTabs(urls, portal = {}) {
    if (!urls?.club) return [];
    return [
        { key: 'activity', label: mark('Activity'), url: urls.club },
        { key: 'wishes', label: mark('Wishes'), url: portal?.communityWishes === false ? null : urls.wishes },
        { key: 'events', label: mark('Events'), url: portal?.communityEvents === false ? null : urls.club + '?tab=events' },
        { key: 'news', label: mark('News'), url: portal?.communityNews === false ? null : urls.club + '?tab=news' },
    ].filter(tab => tab.url);
}

export function communityEntries(entries, tab) {
    return tab === 'news' ? entries.filter(entry => ['message', 'maintenance'].includes(entry.kind)) : entries;
}
