<template>
    <teleport to="body">
        <div class="bivomedia-modal-overlay" @click.self="$emit('close')">
            <div class="bivomedia-modal bivomedia-pro-upgrade-modal" ref="dialog" role="dialog" aria-modal="true" :aria-labelledby="dialogTitleId" tabindex="-1">
                <div class="bivomedia-modal-header">
                    <div class="bivomedia-modal-title-wrap">
                        <span class="bivomedia-modal-title-icon bivomedia-pro-upgrade-modal-icon">
                            <ModernIcon :name="icon" />
                        </span>
                        <h3 :id="dialogTitleId">{{ title }}</h3>
                    </div>
                    <button class="bivomedia-modal-close" type="button" :aria-label="$t('Close')" @click="$emit('close')">
                        <ModernIcon name="close" />
                    </button>
                </div>

                <div class="bivomedia-modal-body">
                    <span class="bivomedia-pro-upgrade-kicker">{{ eyebrow }}</span>
                    <p class="bivomedia-pro-upgrade-lede">{{ description }}</p>
                    <div v-if="benefits.length" class="bivomedia-pro-upgrade-benefits">
                        <div v-for="benefit in benefits" :key="benefit" class="bivomedia-pro-upgrade-benefit">
                            <ModernIcon name="check" />
                            <span>{{ benefit }}</span>
                        </div>
                    </div>
                </div>

                <div class="bivomedia-modal-footer">
                    <button class="bivomedia-modal-btn secondary" type="button" @click="$emit('close')">{{ cancelText }}</button>
                    <a class="bivomedia-modal-btn primary" :href="upgradeUrl" target="_blank" rel="noopener noreferrer">
                        <ModernIcon :name="ctaIcon" />
                        {{ ctaText }}
                    </a>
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
    name: 'ProUpgradeModal',

    components: { ModernIcon },

    mixins: [closeOnEscape],

    props: {
        title: {
            type: String,
            default: () => $t('Unlock BivoMedia Pro'),
        },
        description: {
            type: String,
            default: () => $t('Upgrade to Pro to unlock advanced BivoMedia workflows.'),
        },
        eyebrow: {
            type: String,
            default: 'BivoMedia Pro',
        },
        icon: {
            type: String,
            default: 'folder',
        },
        benefits: {
            type: Array,
            default: () => [],
        },
        ctaText: {
            type: String,
            default: () => $t('Upgrade to Pro'),
        },
        ctaIcon: {
            type: String,
            default: 'download',
        },
        cancelText: {
            type: String,
            default: () => $t('Maybe later'),
        },
        upgradeUrl: {
            type: String,
            default: 'https://bivomedia.com/pricing/',
        },
    },

    emits: ['close'],
};
</script>
