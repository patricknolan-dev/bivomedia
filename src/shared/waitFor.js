/**
 * Resolve once `probe()` returns something truthy, polling every `interval`
 * ms up to `maxAttempts` times; resolve null when it never does. For parts
 * of WordPress that render after our code runs (media toolbar, uploader).
 *
 * The promise carries `cancel()` for beforeUnmount.
 *
 * @param {Function} probe
 * @param {{ interval: number, maxAttempts: number }} timing
 * @returns {Promise & { cancel: Function }}
 */
export function waitFor(probe, { interval, maxAttempts }) {
    let timer = null;
    let cancelled = false;

    const promise = new Promise((resolve) => {
        let attempts = 0;

        const tick = () => {
            if (cancelled) return resolve(null);

            const found = probe();
            if (found) return resolve(found);

            if (attempts++ >= maxAttempts) return resolve(null);
            timer = setTimeout(tick, interval);
        };

        tick();
    });

    promise.cancel = () => {
        cancelled = true;
        clearTimeout(timer);
    };

    return promise;
}
