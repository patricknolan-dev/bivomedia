/**
 * Form-encode a payload the way PHP unpacks it: arrays as `key[]` repeats and
 * keyed maps as `key[sub]`, nested as deep as the data goes. URLSearchParams
 * on its own would send `[1,2]` as "1,2" and an object as "[object Object]".
 *
 * Null and undefined are left out, so PHP sees the field as absent.
 *
 * @param {URLSearchParams} params
 * @param {Object}          data
 * @param {boolean}         [sendEmpty] Send an empty array or map as `key=''`.
 * @returns {URLSearchParams} The same params, for chaining.
 */
export function appendParams(params, data, sendEmpty = false) {
    Object.entries(data || {}).forEach(([key, value]) => appendValue(params, key, value, sendEmpty));
    return params;
}

function appendValue(params, key, value, sendEmpty) {
    if (value === undefined || value === null) return;

    if (Array.isArray(value)) {
        if (!value.length) {
            if (sendEmpty) params.append(key, '');
            return;
        }
        value.forEach((entry, index) => {
            // Objects inside a list need an index, or PHP splits each field
            // into its own entry.
            if (entry && typeof entry === 'object') {
                appendValue(params, `${key}[${index}]`, entry, sendEmpty);
            } else {
                appendValue(params, `${key}[]`, entry, sendEmpty);
            }
        });
        return;
    }

    if (typeof value === 'object') {
        const keys = Object.keys(value);
        if (!keys.length) {
            if (sendEmpty) params.append(key, '');
            return;
        }
        keys.forEach((sub) => appendValue(params, `${key}[${sub}]`, value[sub], sendEmpty));
        return;
    }

    params.append(key, value);
}
