/**
 * First/last-anchored page numbers with `…` gaps: `1 … 17 18 19 … 36`.
 *
 * A sliding window loses the ends, and on a large result set the ends are what
 * tell you where you are.
 */
export function pageWindow(current, total) {
    if (total <= 7) {
        return Array.from({ length: total }, (_, i) => i + 1);
    }

    const pages = [1];
    const left = Math.max(2, current - 1);
    const right = Math.min(total - 1, current + 1);

    if (left > 2) pages.push('…');
    for (let i = left; i <= right; i += 1) pages.push(i);
    if (right < total - 1) pages.push('…');
    pages.push(total);

    return pages;
}
