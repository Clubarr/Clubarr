// Texts in the Vue pages, translated the way Laravel's __() does it: the
// English text is the key, lang/<locale>.json has the other languages.
// HandleInertiaRequests shares the active language's lines once per language
// (an Inertia "once" prop), so every page reads the same dictionary as PHP.
import { usePage } from '@inertiajs/vue3';

// For tests and for code that runs before Inertia has a page.
let fallback = { lines: {}, locale: 'en' };

export function setTranslations(lines, code) {
    fallback = { lines: lines ?? {}, locale: code ?? 'en' };
}

function props() {
    try {
        return usePage().props;
    } catch {
        return undefined;
    }
}

export function locale() {
    return props()?.locale ?? fallback.locale;
}

function line(text) {
    const shared = props()?.translations;
    const lines = shared && props()?.locale ? shared : fallback.lines;
    const found = lines?.[text];
    return typeof found === 'string' && found !== '' ? found : text;
}

function fill(text, replace) {
    if (!replace) return text;
    // Longest names first, so :counter is not read as :count + "er".
    const keys = Object.keys(replace).sort((a, b) => b.length - a.length);
    let result = text;
    for (const key of keys) {
        const value = String(replace[key] ?? '');
        const upper = key.toUpperCase();
        const capital = key.charAt(0).toUpperCase() + key.slice(1);
        result = result
            .replaceAll(`:${upper}`, value.toUpperCase())
            .replaceAll(`:${capital}`, value.charAt(0).toUpperCase() + value.slice(1))
            .replaceAll(`:${key}`, value);
    }
    return result;
}

/** Marks a text for translation where it is translated later with t(variable); the translation test finds it. */
export const mark = text => text;

export function t(text, replace) {
    return fill(line(text), replace);
}

const RANGE = /^\s*(\{\s*(-?\d+)\s*\}|\[\s*(-?\d+|\*)\s*,\s*(-?\d+|\*)\s*\])\s*/;

function choose(segments, count) {
    for (const segment of segments) {
        const match = segment.match(RANGE);
        if (!match) continue;
        const text = segment.slice(match[0].length);
        if (match[2] !== undefined && Number(match[2]) === count) return text;
        if (match[3] !== undefined) {
            const from = match[3] === '*' ? -Infinity : Number(match[3]);
            const to = match[4] === '*' ? Infinity : Number(match[4]);
            if (count >= from && count <= to) return text;
        }
    }
    const plain = segments.map(segment => segment.replace(RANGE, ''));
    // English and Danish: the first form for exactly one, the second otherwise.
    return plain.length > 1 && count !== 1 ? plain[1] : plain[0];
}

export function tc(text, count, replace = {}) {
    return fill(choose(line(text).split('|'), count), { count, ...replace });
}
