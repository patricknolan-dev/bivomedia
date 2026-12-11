<template>
    <div class="bivomedia-setting-row" :class="{ 'bivomedia-setting-row--wide': wide }">
        <div class="bivomedia-setting-row-text">
            <div class="bivomedia-setting-row-title">
                {{ title }}
                <span v-if="pro && !isPro" class="bivomedia-pro-tag">Pro</span>
                <slot name="badge" />
            </div>
            <div :id="descriptionId" class="bivomedia-setting-row-desc">
                <slot name="description">{{ description }}</slot>
            </div>
        </div>
        <div ref="control" :class="wide ? 'bivomedia-setting-row-body' : 'bivomedia-setting-row-control'">
            <slot />
        </div>
    </div>
</template>

<script>
let rowCount = 0;

/**
 * One settings row: bold title, a plain-English description under it, and
 * the control (default slot) on the right. `wide` puts the control on its own
 * line under the text. Styles live in scss/_setting-row.scss.
 */
export default {
    name: 'SettingRow',
    props: {
        title: { type: String, required: true },
        // Overridden by the `description` slot when the text needs markup.
        description: { type: String, default: '' },
        // A Pro-only feature: shows the PRO badge on a Free install.
        pro: { type: Boolean, default: false },
        wide: { type: Boolean, default: false },
    },
    data() {
        rowCount += 1;
        return { descriptionId: `bivomedia-setting-desc-${rowCount}` };
    },
    computed: {
        isPro() {
            return Boolean(this.$config?.isPro);
        },
    },
    mounted() {
        this.describeControls();
        // Controls can appear later (a picker per newly enabled type).
        this.controlObserver = new MutationObserver(() => this.describeControls());
        this.controlObserver.observe(this.$refs.control, { childList: true, subtree: true });
    },
    beforeUnmount() {
        this.controlObserver?.disconnect();
    },
    methods: {
        // Element Plus doesn't forward aria-describedby to the element that
        // takes focus, so the description is attached to that element itself.
        describeControls() {
            this.$refs.control.querySelectorAll('input:not([type="hidden"]), button, textarea').forEach((el) => {
                const ids = (el.getAttribute('aria-describedby') || '').split(/\s+/).filter(Boolean);
                if (!ids.includes(this.descriptionId)) {
                    el.setAttribute('aria-describedby', [...ids, this.descriptionId].join(' '));
                }
            });
        },
    },
};
</script>
