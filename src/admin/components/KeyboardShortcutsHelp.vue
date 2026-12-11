<template>
    <el-dialog
        v-model="visible"
        :title="$t('Keyboard Shortcuts')"
        width="480px"
        :append-to-body="true"
    >
        <div class="bivomedia-shortcuts-list">
            <div
                v-for="group in groupedShortcuts"
                :key="group.title"
                class="bivomedia-shortcuts-group"
            >
                <div class="bivomedia-shortcuts-group-title">{{ group.title }}</div>
                <div
                    v-for="item in group.items"
                    :key="item.id"
                    class="bivomedia-shortcut-row"
                >
                    <span class="bivomedia-shortcut-desc">{{ item.description }}</span>
                    <kbd class="bivomedia-shortcut-key">{{ item.label }}</kbd>
                </div>
            </div>
        </div>
        <template #footer>
            <el-button @click="visible = false">{{ $t('Close') }}</el-button>
        </template>
    </el-dialog>
</template>

<script>
export default {
    name: 'KeyboardShortcutsHelp',
    props: {
        modelValue: { type: Boolean, default: false },
        shortcuts: { type: Array, default: () => [] },
    },
    emits: ['update:modelValue'],
    computed: {
        visible: {
            get() { return this.modelValue; },
            set(val) { this.$emit('update:modelValue', val); },
        },
        groupedShortcuts() {
            const groups = {};
            for (const s of this.shortcuts) {
                const group = s.group || this.$t('General');
                if (!groups[group]) groups[group] = [];
                groups[group].push(s);
            }
            return Object.entries(groups).map(([title, items]) => ({ title, items }));
        },
    },
};
</script>

<style lang="scss" src="../scss/components/keyboard-shortcuts-help.scss"></style>
