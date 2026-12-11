/**
 * Formatting shared by the admin app, the Media Library sidebar and Pro's
 * scan screens, so a number or timestamp reads the same everywhere.
 */

import { $t, $_n } from './i18n.js';

const UNITS = ['B', 'KB', 'MB', 'GB', 'TB'];

/**
 * Human-readable byte count: "0 B", "812 KB", "1.5 MB", "12 MB". Whole
 * numbers, except one decimal for MB and up below 10.
 */
export function formatBytes(bytes) {
    const value = Number(bytes) || 0;
    if (value <= 0) return '0 B';

    let size = value;
    let unit = 0;

    while (size >= 1024 && unit < UNITS.length - 1) {
        size /= 1024;
        unit++;
    }

    const decimals = unit >= 2 && size < 10 ? 1 : 0;

    return `${size.toFixed(decimals)} ${UNITS[unit]}`;
}

/**
 * A MySQL datetime ("2026-09-20 14:03:00", site time, no zone) as a Date,
 * or null. `new Date()` does not parse that shape reliably, and the zero
 * date ('0000-00-00 00:00:00') returns null.
 */
export function parseDate(value) {
    if (!value || typeof value !== 'string') return null;

    const parts = value.split(/[-: T]/).map(Number);

    if (parts.length < 3 || !parts[0] || !parts[1] || !parts[2]) return null;

    const date = new Date(parts[0], parts[1] - 1, parts[2], parts[3] || 0, parts[4] || 0, parts[5] || 0);

    return Number.isNaN(date.getTime()) ? null : date;
}

/**
 * The locale wp-admin is rendered in, from <html lang>, so dates and numbers
 * match the rest of the screen. undefined falls back to the browser's.
 *
 * @returns {string|undefined}
 */
export function siteLocale() {
    const lang = typeof document !== 'undefined' ? document.documentElement?.lang : '';

    if (!lang) return undefined;

    try {
        return Intl.getCanonicalLocales(lang)[0];
    } catch {
        return undefined;
    }
}

/**
 * "a, b and c" (or, with type 'disjunction', "a, b or c") joined the way the
 * site's locale joins a list.
 */
export function formatList(items, type = 'conjunction') {
    const list = (items || []).map(String);

    try {
        return new Intl.ListFormat(siteLocale(), { style: 'long', type }).format(list);
    } catch {
        return list.join(', ');
    }
}

/** 12,345 grouped as the site's locale groups it. */
export function formatCount(value) {
    return Number(value || 0).toLocaleString(siteLocale());
}

/** "20 Sept 2026, 14:03" in the site's locale; '' for nothing or a zero date. */
export function formatDateTime(value) {
    const date = parseDate(value);

    if (!date) return '';

    return date.toLocaleString(siteLocale(), {
        day: 'numeric', month: 'short', year: 'numeric', hour: 'numeric', minute: '2-digit',
    });
}

/**
 * A server date (site wall-clock time) as a timestamp. parseDate() reads it
 * in the browser's timezone; the site's UTC offset (config `utcOffset`,
 * seconds) corrects that when present.
 */
function siteTimestamp(date) {
    const offset = Number(typeof window !== 'undefined' ? window.BivoMediaConfig?.utcOffset : NaN);

    if (!Number.isFinite(offset)) return date.getTime();

    return Date.UTC(date.getFullYear(), date.getMonth(), date.getDate(), date.getHours(), date.getMinutes(), date.getSeconds()) - offset * 1000;
}

/** "just now", "5 min ago", "3 days ago", then the full date. */
export function relativeTime(value) {
    const date = parseDate(value);

    if (!date) return '';

    const seconds = Math.round((Date.now() - siteTimestamp(date)) / 1000);

    if (seconds < 90) return $t('just now');
    /* translators: %s: number of minutes */
    if (seconds < 3600) return $t('%s min ago', Math.round(seconds / 60));
    if (seconds < 86400) {
        /* translators: %s: number of hours */
        return $_n('%s hour ago', '%s hours ago', Math.round(seconds / 3600));
    }
    if (seconds < 2592000) {
        /* translators: %s: number of days */
        return $_n('%s day ago', '%s days ago', Math.round(seconds / 86400));
    }

    return formatDateTime(value);
}
