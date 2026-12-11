/**
 * Translations for the JS apps. PHP runs every string in the generated
 * TransStrings map through __() and prints it as window.BivoMediaI18n (Pro
 * adds its own map); $t() looks a string up there and falls back to English.
 *
 * Pass literal strings: `npm run i18n` (docs/generate-trans-strings.mjs)
 * collects the strings of every $t and $_n call in src/ into that map. For a
 * string with placeholders, put a translators comment on the line above.
 */
const strings = () => window.BivoMediaI18n || {};

/** Translated string, with %s, %d and %1$s replaced by args in order, and %% as %. */
export function $t(string, ...args) {
    const text = strings()[string] || string;

    if (!args.length) {
        return text;
    }

    let next = 0;
    return text.replace(/%%|%(?:(\d+)\$)?[sd]/g, (match, position) => {
        if (match === '%%') return '%';
        const index = position ? Number(position) - 1 : next++;
        return index < args.length ? String(args[index]) : match;
    });
}

/**
 * Singular or plural by count. The placeholders take args when given (a
 * formatted count, a name), otherwise the count itself.
 */
export function $_n(singular, plural, count, ...args) {
    return $t(Number(count) === 1 ? singular : plural, ...(args.length ? args : [count]));
}

/** Makes $t and $_n available in every component of a Vue app. */
export function installI18n(app) {
    app.config.globalProperties.$t = $t;
    app.config.globalProperties.$_n = $_n;
}
