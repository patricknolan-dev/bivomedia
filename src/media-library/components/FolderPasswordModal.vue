<template>
    <teleport to="body">
        <div class="bivomedia-modal-overlay" @click.self="$emit('close')">
            <div class="bivomedia-modal" ref="dialog" role="dialog" aria-modal="true" :aria-labelledby="dialogTitleId" tabindex="-1">
                <div class="bivomedia-modal-header">
                    <div class="bivomedia-modal-title-wrap">
                        <span class="bivomedia-modal-title-icon">
                            <ModernIcon name="lock" />
                        </span>
                        <h3 :id="dialogTitleId">{{ title }}</h3>
                    </div>
                    <button class="bivomedia-modal-close" type="button" :aria-label="$t('Close')" @click="$emit('close')">
                        <ModernIcon name="close" />
                    </button>
                </div>

                <div class="bivomedia-modal-body">
                    <p class="bivomedia-password-modal-copy">{{ description }}</p>
                    <div class="bivomedia-modal-field">
                        <label :for="dialogTitleId + '-password'">{{ $t('Password') }}</label>
                        <input
                            :id="dialogTitleId + '-password'"
                            ref="passwordInput"
                            v-model="password"
                            type="password"
                            autocomplete="new-password"
                            :placeholder="placeholder"
                            @keyup.enter="submit"
                        />
                        <!-- new-password, not off: browsers ignore "off" on
                             password fields and would offer the WordPress login
                             password for a folder's. -->
                    </div>
                    <div v-if="error" class="bivomedia-modal-error" role="alert">{{ error }}</div>
                </div>

                <div class="bivomedia-modal-footer">
                    <button class="bivomedia-modal-btn secondary" type="button" @click="$emit('close')">{{ $t('Cancel') }}</button>
                    <button class="bivomedia-modal-btn primary" type="button" :disabled="!password.trim() || loading" @click="submit">
                        <ModernIcon v-if="loading" name="loader" class="bivomedia-spin" />
                        <ModernIcon v-else :name="submitIcon" />
                        {{ loading ? loadingText : submitText }}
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
    name: 'FolderPasswordModal',

    components: { ModernIcon },

    mixins: [closeOnEscape],

    props: {
        title: { type: String, required: true },
        description: { type: String, default: '' },
        placeholder: { type: String, default: () => $t('Enter password…') },
        submitText: { type: String, default: () => $t('Continue') },
        submitIcon: { type: String, default: 'lock' },
        loadingText: { type: String, default: () => $t('Checking…') },
        loading: { type: Boolean, default: false },
        error: { type: String, default: '' },
    },

    emits: ['close', 'submit'],

    data() {
        return {
            password: '',
        };
    },

    mounted() {
        this.$nextTick(() => {
            this.$refs.passwordInput?.focus();
        });
    },

    methods: {
        submit() {
            const password = this.password.trim();
            if (!password || this.loading) return;
            this.$emit('submit', password);
        },
    },
};
</script>
