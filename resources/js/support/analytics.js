// Pure helpers for the Insights pages: what a stream is called, how a change
// reads, how bandwidth is shown. A value the data cannot give is null here too
// ("not available"), never 0.
import { mark } from './i18n.js';

/** Height in pixels to the name people know: 4K, 1080p, 720p, SD. */
export function resolutionLabel(height) {
    const h = Number(height);
    if (!h || h < 0) return null;
    if (h >= 2000) return '4K';
    if (h >= 1400) return '1440p';
    if (h >= 1000) return '1080p';
    if (h >= 700) return '720p';
    return 'SD';
}

const DECISIONS = { direct_play: mark('Direct play'), direct_stream: mark('Direct stream'), transcode: mark('Transcode'), unknown: mark('Unknown') };
export const DECISION_KEYS = Object.keys(DECISIONS);
/** English text for t(): anything the server does not know reads "Unknown". */
export const decisionLabel = decision => DECISIONS[decision] ?? DECISIONS.unknown;
export const decisionTone = decision => ({ direct_play: 'ok', direct_stream: 'info', transcode: 'warn' })[decision] ?? 'off';

export const SOURCES = { live: mark('Seen live'), tracearr: mark('Tracearr'), tautulli: mark('Tautulli'), history: mark('Server history') };
export const sourceLabel = source => SOURCES[source] ?? source;

/** Percent change from previous to current; null when either is missing or there was nothing before. */
export function changePct(current, previous) {
    if (current === null || current === undefined || previous === null || previous === undefined || !Number(previous)) return null;
    return Math.round(((Number(current) - Number(previous)) / Number(previous)) * 100);
}

/** kbps as "850 kbps" or "4.2 Mbps"; null reads a dash. */
export function bandwidth(kbps, locale) {
    if (kbps === null || kbps === undefined || Number.isNaN(Number(kbps))) return '—';
    const value = Number(kbps);
    if (value < 1000) return `${new Intl.NumberFormat(locale).format(Math.round(value))} kbps`;
    return `${new Intl.NumberFormat(locale, { maximumFractionDigits: 1 }).format(value / 1000)} Mbps`;
}

/** The total of the sessions' bandwidth (bitrate when the server gave none); estimated when any fell back or is missing. */
export function totalBandwidth(sessions) {
    let kbps = 0;
    let estimated = false;
    for (const s of sessions) {
        const known = s.bandwidthKbps ?? s.bitrateKbps ?? 0;
        if (s.bandwidthKbps === null || s.bandwidthKbps === undefined) estimated = true;
        kbps += Number(known) || 0;
    }
    return { kbps, estimated };
}

/** Percent played, 0-100, or null without a duration. */
export function progress(positionMs, durationMs) {
    if (!durationMs || durationMs <= 0 || positionMs === null || positionMs === undefined) return null;
    return Math.max(0, Math.min(100, Math.round((positionMs / durationMs) * 100)));
}

/** 3725000 ms as "1:02:05", 95000 as "1:35". */
export function clock(ms) {
    if (ms === null || ms === undefined || ms < 0) return '—';
    const total = Math.floor(ms / 1000);
    const h = Math.floor(total / 3600);
    const m = Math.floor((total % 3600) / 60);
    const s = String(total % 60).padStart(2, '0');
    return h ? `${h}:${String(m).padStart(2, '0')}:${s}` : `${m}:${s}`;
}

/** [[weekday 0 = Sunday, hour, plays]] to 7 rows of 24 and the largest cell. */
export function heatmapMatrix(data) {
    const rows = Array.from({ length: 7 }, () => Array(24).fill(0));
    let max = 0;
    for (const [day, hour, plays] of data ?? []) {
        if (day < 0 || day > 6 || hour < 0 || hour > 23) continue;
        rows[day][hour] += plays;
        max = Math.max(max, rows[day][hour]);
    }
    return { rows, max };
}

/** Weekday names from Intl, Sunday first. */
export function weekdays(locale, width = 'short') {
    const format = new Intl.DateTimeFormat(locale, { weekday: width, timeZone: 'UTC' });
    return Array.from({ length: 7 }, (_, i) => format.format(new Date(Date.UTC(2023, 0, 1 + i))));
}

export const progressTone = (used, limit) => (limit && used >= limit ? 'fail' : limit && used / limit >= 0.8 ? 'warn' : null);

/** Replaces __ID__ in a link template. */
export const withId = (template, id) => (template ? template.replace('__ID__', encodeURIComponent(id)) : null);

// The alert rules' names and units come from the server in English; marked here so they are translated.
export const RULE_TEXTS = [
    mark('A media server does not answer'), mark('A media server answers slowly'), mark('An integration keeps failing'), mark('Workflows fail'), mark('Unusually many streams at once'),
    mark('Many transcodes at once'), mark('A server has not synced'), mark('Statistics can\'t be collected from a server'),
    mark('minutes'), mark('ms'), mark('failures in an hour'), mark('streams'), mark('transcodes'), mark('failures in a row'),
];
export const SEVERITIES = [mark('info'), mark('warning'), mark('critical')];
export const SEVERITY_TONE = { info: 'info', warning: 'warn', critical: 'fail' };
export const SEVERITY_LABEL = { info: mark('Information'), warning: mark('Warning'), critical: mark('Critical') };
