/**
 * The Replace File control in WordPress's attachment editor. The markup comes
 * from PHP (`attachment_fields_to_edit`) and WP re-renders it on every
 * attachment switch, so this uses delegated listeners, not Backbone views.
 */
import './scss/attachment-actions.scss';
import { restRequest } from './utils.js';
import { TIMING } from './constants.js';
import { keepNoncesFresh } from '../shared/nonceRefresh.js';
import { $t } from '../shared/i18n.js';

(function () {
    'use strict';

    var config = window.BivoMediaReplace;

    if (!config) return;

    var rest = { restUrl: config.restUrl, restNonce: config.nonce };
    keepNoncesFresh(rest, { restNonce: 'wp_rest' });

    function setStatus(field, message, isError) {
        var status = field.querySelector('[class$="__status"]');

        if (!status) return;

        status.textContent = message;
        status.classList.toggle('is-error', !!isError);
    }

    function busy(field, isBusy) {
        field.classList.toggle('is-busy', isBusy);
        field.querySelectorAll('button, input').forEach(function (el) {
            el.disabled = isBusy;
        });
    }

    /**
     * Run one action against an attachment and repaint what it changed.
     *
     * @param {Element}  field    The control's wrapper.
     * @param {number}   id       Attachment id.
     * @param {string}   endpoint REST path under bivomedia/v1.
     * @param {FormData} body
     * @param {string}   working  Status text while it runs.
     */
    function submit(field, id, endpoint, body, working) {
        busy(field, true);
        setStatus(field, working, false);

        return restRequest('media/' + id + '/' + endpoint, { method: 'POST', body: body }, 'media', rest)
            .then(function (result) {
                if (!result || !result.success) {
                    throw new Error((result && result.message) || $t('That did not work.'));
                }

                setStatus(field, result.done || $t('Done.'), false);

                // A repaint error must not be reported as a failed action.
                if (result.urls || result.url) {
                    try {
                        // Rename reports which URL became which.
                        swapUrls(result.moved);
                        refreshPreviews(id, result.urls || [result.url]);
                    } catch (e) {
                        // It worked; only the preview is stale.
                    }
                }

                return result;
            })
            .catch(function (error) {
                setStatus(field, error.message, true);
                return null;
            })
            .then(function (result) {
                busy(field, false);
                return result;
            });
    }

    /**
     * Refetch the modal's copy of the attachment, and cache-bust image URLs
     * that stayed the same because the filename was reused.
     *
     * @param {number}   id
     * @param {string[]} urls Every URL the attachment is now served under.
     */
    function refreshPreviews(id, urls) {
        var wanted = (urls || []).filter(Boolean).map(stripQuery);

        if (!wanted.length) return;

        function bustAll() {
            var stamp = Date.now();

            document.querySelectorAll('img').forEach(function (img) {
                var src = img.getAttribute('src') || '';

                if (wanted.indexOf(stripQuery(src)) === -1) return;

                img.setAttribute('src', stripQuery(src) + '?bivomedia=' + stamp);
            });

            // srcset wins over src on responsive images.
            document.querySelectorAll('img[srcset]').forEach(function (img) {
                var srcset = img.getAttribute('srcset') || '';

                if (!wanted.some(function (url) { return srcset.indexOf(url) !== -1; })) return;

                img.setAttribute('srcset', srcset.replace(/(\S+\.\w+)(\?[^\s]*)?/g, function (match, file) {
                    return wanted.indexOf(file) === -1 ? match : file + '?bivomedia=' + stamp;
                }));
            });
        }

        bustAll();

        if (!window.wp || !wp.media || !wp.media.attachment) return;

        var attachmentId = parseInt(id, 10);
        // Use the edit frame's own model; wp.media.attachment() may return
        // another instance the frame doesn't draw from.
        var frame = wp.media.frames && wp.media.frames.edit;
        var framed = frame && frame.model && frame.model.id === attachmentId;
        var model = framed ? frame.model : wp.media.attachment(attachmentId);

        if (!model) return;

        // Views outside the edit frame keep their old URLs, so swap them by size.
        var oldUrls = sizeUrls(model);

        // Each re-render writes clean URLs back, so re-bust on every model
        // change for a short window around the refetch.
        var rebust = function () { setTimeout(bustAll, 0); };

        model.on('change', rebust);
        setTimeout(function () { model.off('change', rebust); }, TIMING.REPLACE_MODEL_SETTLE);

        var redraw = function () {
            swapUrls(changedUrls(oldUrls, sizeUrls(model)));

            // The frame doesn't redraw on model change; WP uses this trigger.
            if (framed) {
                try {
                    frame.trigger('refresh', model);
                } catch (e) {
                    // Not worth breaking on.
                }
            }

            rebust();
        };

        var refetched = model.fetch();

        if (refetched && typeof refetched.always === 'function') {
            refetched.always(redraw);
        } else {
            setTimeout(redraw, TIMING.REPLACE_REDRAW_DELAY);
        }

        // Catches renders that land after the model stops changing.
        setTimeout(bustAll, TIMING.REPLACE_BUST_DELAY);
    }

    function stripQuery(url) {
        return String(url).split('?')[0];
    }

    /**
     * An attachment model's URLs by size ('full' for the file itself).
     *
     * @returns {Object<string, string>}
     */
    function sizeUrls(model) {
        var urls = {};
        var sizes = model.get('sizes') || {};

        Object.keys(sizes).forEach(function (size) {
            if (sizes[size] && sizes[size].url) urls[size] = stripQuery(sizes[size].url);
        });

        if (model.get('url')) urls.full = stripQuery(model.get('url'));

        return urls;
    }

    /**
     * Old URL => new URL for each size whose URL changed.
     */
    function changedUrls(before, after) {
        var map = {};

        Object.keys(before).forEach(function (size) {
            if (after[size] && after[size] !== before[size]) map[before[size]] = after[size];
        });

        return map;
    }

    /**
     * Point every image still showing an old URL at its new one.
     *
     * @param {Object<string, string>} map Old URL => new URL.
     */
    function swapUrls(map) {
        map = map || {};

        if (!Object.keys(map).length) return;

        document.querySelectorAll('img').forEach(function (img) {
            var src = stripQuery(img.getAttribute('src') || '');

            if (map[src]) img.setAttribute('src', map[src]);

            var srcset = img.getAttribute('srcset');
            if (srcset) {
                img.setAttribute('srcset', srcset.replace(/(\S+\.\w+)(\?[^\s]*)?/g, function (match, file) {
                    return map[file] || match;
                }));
            }
        });
    }

    document.addEventListener('click', function (event) {
        var replaceButton = event.target.closest('.bivomedia-replace__button');

        if (!replaceButton) return;

        event.preventDefault();

        var replaceField = replaceButton.closest('.bivomedia-replace');
        var fileInput = replaceField && replaceField.querySelector('input[type="file"]');

        if (!replaceField) return;

        if (!fileInput || !fileInput.files || !fileInput.files.length) {
            setStatus(replaceField, $t('Choose a file first.'), true);
            return;
        }

        if (config.maxUploadSize > 0 && fileInput.files[0].size > config.maxUploadSize) {
            setStatus(replaceField, config.tooLarge, true);
            return;
        }

        var body = new FormData();
        body.append('file', fileInput.files[0]);
        body.append('keep_name', replaceField.querySelector('.bivomedia-replace__keep-name')?.checked ? '1' : '0');

        submit(
            replaceField,
            replaceField.getAttribute('data-bivomedia-replace'),
            'replace',
            body,
            $t('Replacing…')
        ).then(function () { fileInput.value = ''; });
    });

    // Used by Pro's Rename control; part of Pro's contract.
    window.BivoMediaAttachmentActions = { submit: submit, setStatus: setStatus };

    // Show the chosen file's name.
    document.addEventListener('change', function (event) {
        if (!event.target.matches('.bivomedia-replace input[type="file"]')) return;

        var file = event.target.files && event.target.files[0];

        var chosen = event.target.closest('.bivomedia-replace');

        if (chosen) setStatus(chosen, file ? file.name : '', false);
    });
})();
