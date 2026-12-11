/**
 * Keep a localized config's nonces current on a screen left open for hours.
 * Core's heartbeat asks for fresh nonces once the page's own are 12 hours old;
 * PHP's NonceRefresh answers for this plugin when the request carries
 * `bivomedia_nonces`, and the new values are written into `config` in place,
 * so code that reads the config per request picks them up.
 *
 * Does nothing where heartbeat is not loaded or has been switched off.
 *
 * @param {Object} config Localized config object, e.g. window.BivoMediaML.
 * @param {Object} fields Config key => nonce action, e.g. { nonce: 'bivomedia_nonce' }.
 */
export function keepNoncesFresh(config, fields) {
    const $ = window.jQuery;

    if (!config || !$) return;

    $(document)
        .on('heartbeat-send', (event, data) => {
            data.bivomedia_nonces = 1;
        })
        .on('heartbeat-tick', (event, response) => {
            const fresh = response?.bivomedia_nonces;

            if (!fresh) return;

            Object.entries(fields).forEach(([key, action]) => {
                if (typeof fresh[action] === 'string' && fresh[action] !== '') {
                    config[key] = fresh[action];
                }
            });
        });
}
