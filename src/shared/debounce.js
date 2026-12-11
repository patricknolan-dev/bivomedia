/**
 * Call `fn` once `wait` ms after the last call. The returned function has a
 * `cancel()` for teardown, so a component can drop a pending call in
 * beforeUnmount without keeping its own timer id around.
 *
 * @param {Function} fn
 * @param {number}   wait
 * @returns {Function & { cancel: Function }}
 */
export function debounce(fn, wait) {
    let timer = null;

    const debounced = function (...args) {
        clearTimeout(timer);
        timer = setTimeout(() => {
            timer = null;
            fn.apply(this, args);
        }, wait);
    };

    debounced.cancel = () => {
        clearTimeout(timer);
        timer = null;
    };

    return debounced;
}
