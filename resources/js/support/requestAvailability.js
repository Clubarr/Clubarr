// What the requests page says about a catalogue title and whether it can be requested.
// `ctx` is { direct, playback, checked }: direct requests to a shared library (or Seerr),
// the playback links found for the search, and availability checks made while choosing.
import { mark, t } from './i18n.js';
import { requestStatus } from './requestStatus.js';

const DIRECT = {
    queued: mark('Already requested · in progress'),
    available: mark('Imported into the shared library'),
    aired_available: mark('All aired episodes are in the shared library'),
    playable: mark('Already available to watch'),
    not_aired: mark('No aired episodes to request yet'),
    unknown: mark('Availability needs checking'),
};
const SEERR = {
    processing: mark('Already requested · in progress'),
    requested: mark('Already requested'),
};

export const GOOD_STATES = ['available', 'aired_available', 'playable'];

// The same number can name different series in TMDB and TVDB. Never guess a translation.
export const catalogueIdKind = (type, direct) => type === 'tv' && direct ? 'tvdb' : 'tmdb';
export function catalogueAction(item, ctx) {
    if (!ctx.enabled || !['movie', 'tv'].includes(item.type)) return 'none';
    if (ctx.direct && !ctx.types?.includes(item.type)) return 'none';
    const kind = item.idKind ?? (item.type === 'movie' ? 'tmdb' : null);
    if (item.tmdb > 0 && kind === catalogueIdKind(item.type, ctx.direct) && (!ctx.direct || ctx.type === item.type)) return 'details';
    return typeof item.title === 'string' && item.title.trim() && !/^#\d+$/.test(item.title.trim()) ? 'search' : 'none';
}

export const titleKey = title => `${title.type}-${title.tmdb}`;
export const availability = (title, ctx) => ctx.checked?.[titleKey(title)] ?? title;
export const watchLinks = (title, ctx) => ctx.playback?.[title.tmdb] ?? [];

/** The message when the check found nothing left to request. */
export const emptyMessage = state => DIRECT[state] ?? mark('No titles or episodes left to request.');

/** One line about where the title stands; empty when there is nothing to add. */
export function requestState(title, ctx) {
    const state = availability(title, ctx).state;
    if (watchLinks(title, ctx).length && (title.type === 'movie' || state === 'available' || state === 'playable')) return '';
    const message = (ctx.direct ? DIRECT : SEERR)[state];
    if (message) return t(message);
    const known = requestStatus(state);

    return known.status === 'info' ? '' : known.label;
}

export function requestable(title, ctx) {
    const state = availability(title, ctx).state;
    return (state === 'none' || (ctx.direct && ['partial', 'unknown'].includes(state)))
        && (title.type !== 'movie' || !watchLinks(title, ctx).length);
}

export function requestLabel(title, ctx) {
    if (ctx.direct && availability(title, ctx).state === 'unknown') return t('Check availability');

    return ctx.direct && title.type === 'tv' ? t('Choose missing episodes') : t('Request');
}
