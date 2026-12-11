<template>
    <teleport to="body">
        <div class="bivomedia-modal-overlay" @click.self="$emit('close')">
            <div class="bivomedia-modal" ref="dialog" role="dialog" aria-modal="true" :aria-labelledby="dialogTitleId" tabindex="-1">
                <div class="bivomedia-modal-header">
                    <div class="bivomedia-modal-title-wrap">
                        <span class="bivomedia-modal-title-icon">
                            <ModernIcon name="share" />
                        </span>
                        <!-- translators: %s: folder name -->
                        <h3 :id="dialogTitleId">{{ $t('Share "%s"', folderName) }}</h3>
                    </div>
                    <button class="bivomedia-modal-close" type="button" :aria-label="$t('Close')" @click="$emit('close')">
                        <ModernIcon name="close" />
                    </button>
                </div>

                <div class="bivomedia-modal-body">
                    <p class="bivomedia-share-modal-copy">
                        {{ $t('Easily share folders with others for quick access and collaboration.') }}
                    </p>

                    <div v-if="loading" class="bivomedia-share-modal-state">
                        <ModernIcon name="loader" class="bivomedia-spin" />
                        <span>{{ $t('Loading share link…') }}</span>
                    </div>

                    <template v-else>
                        <template v-if="shareUrl">
                            <div class="bivomedia-share-link-box">
                                <input :value="shareUrl" readonly :aria-label="$t('Share link')" @focus="$event.target.select()" />
                                <button type="button" class="bivomedia-modal-btn primary" @click="$emit('copy')">
                                    <ModernIcon name="copy" />
                                    {{ $t('Copy') }}
                                </button>
                            </div>
                            <p class="bivomedia-share-note">
                                {{ $t('Copy it now. For security the link isn\'t stored, so it can\'t be shown again.') }}
                                <!-- translators: %s: expiry date -->
                                <template v-if="expiresAt"> {{ $t('Expires %s.', expiresAt) }}</template>
                            </p>
                        </template>
                        <div v-else-if="shared" class="bivomedia-share-empty">
                            <strong>{{ $t('This folder is shared') }}</strong>
                            <span v-if="sharedBy || expiresAt">
                                <!-- translators: %s: user name -->
                                <template v-if="sharedBy">{{ $t('Shared by %s', sharedBy) }}</template><template v-if="sharedBy && expiresAt"> · </template>
                                <!-- translators: %s: expiry date -->
                                <template v-if="expiresAt">{{ $t('Expires %s', expiresAt) }}</template>
                            </span>
                            <span>{{ $t('The link was shown once when it was created. Regenerate to get a new one; the old link stops working.') }}</span>
                        </div>
                        <div v-else class="bivomedia-share-empty">
                            <strong>{{ $t('No share link yet') }}</strong>
                            <span>{{ $t('Create a secure link that can be stopped any time.') }}</span>
                        </div>

                        <div class="bivomedia-modal-field bivomedia-share-expiry">
                            <label for="bivomedia-share-expiry">{{ shared ? $t('New link expires') : $t('Link expires') }}</label>
                            <div class="bivomedia-modal-select-wrap">
                                <select
                                    id="bivomedia-share-expiry"
                                    :value="expiresIn"
                                    :disabled="busy"
                                    @change="$emit('update:expiresIn', Number($event.target.value))"
                                >
                                    <option :value="0">{{ $t('Never') }}</option>
                                    <option :value="1">{{ $t('After 1 day') }}</option>
                                    <option :value="7">{{ $t('After 7 days') }}</option>
                                    <option :value="30">{{ $t('After 30 days') }}</option>
                                </select>
                                <ModernIcon name="chevronRight" class="bivomedia-modal-select-caret" />
                            </div>
                        </div>
                    </template>

                    <div v-if="error" class="bivomedia-modal-error" role="alert">{{ error }}</div>
                </div>

                <div class="bivomedia-modal-footer">
                    <button class="bivomedia-modal-btn secondary" type="button" @click="$emit('close')">{{ $t('Close') }}</button>
                    <button
                        v-if="shared"
                        class="bivomedia-modal-btn secondary danger"
                        type="button"
                        :disabled="busy || loading"
                        @click="$emit('revoke')"
                    >
                        {{ $t('Stop sharing') }}
                    </button>
                    <button class="bivomedia-modal-btn primary" type="button" :disabled="busy || loading" @click="$emit('create')">
                        <ModernIcon v-if="busy" name="loader" class="bivomedia-spin" />
                        <ModernIcon v-else name="share" />
                        {{ shared ? $t('Regenerate link') : $t('Create share link') }}
                    </button>
                </div>
            </div>
        </div>
    </teleport>
</template>

<script>
import ModernIcon from './ModernIcon.vue';
import closeOnEscape from '@shared/closeOnEscape.js';
import { $t } from '../../shared/i18n.js';

export default {
    name: 'FolderShareModal',

    mixins: [closeOnEscape],

    components: { ModernIcon },

    props: {
        folderName: { type: String, default: () => $t('Folder') },
        shareUrl: { type: String, default: '' },
        shared: { type: Boolean, default: false },
        expiresAt: { type: String, default: '' },
        sharedBy: { type: String, default: '' },
        expiresIn: { type: Number, default: 0 },
        loading: { type: Boolean, default: false },
        busy: { type: Boolean, default: false },
        error: { type: String, default: '' },
    },

    emits: ['close', 'create', 'copy', 'revoke', 'update:expiresIn'],

    methods: {
        // Overrides the mixin: a share being created or revoked is not
        // something to walk away from with a keystroke.
        onEscapeKeydown(event) {
            if (event.key === 'Escape' && !this.busy) {
                this.$emit('close');
            }
        },
    },
};
</script>
