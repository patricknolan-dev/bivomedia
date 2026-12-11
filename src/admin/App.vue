<template>
    <AdminLayout>
        <NoAccess v-if="!canAccess($route.meta.access)" :access="$route.meta.access" />
        <NoAccess v-else-if="accessState.revoked" :access="$route.meta.access" revoked />
        <router-view v-else />
    </AdminLayout>

    <KeyboardShortcutsHelp
        v-model="showShortcutsHelp"
        :shortcuts="shortcutsList"
    />
</template>

<script>
import AdminLayout from './components/layouts/AdminLayout.vue';
import KeyboardShortcutsHelp from './components/KeyboardShortcutsHelp.vue';
import NoAccess from './components/NoAccess.vue';
import { ShortcutManager } from '@shared/keyboardShortcuts.js';
import { formatList } from '@shared/format.js';
import { accessState, canAccess } from './access.js';

export default {
    name: 'App',
    components: {
        AdminLayout,
        KeyboardShortcutsHelp,
        NoAccess,
    },
    data() {
        return {
            accessState,
            shortcuts: null,
            showShortcutsHelp: false,
            shortcutsList: [],
        };
    },
    watch: {
        // A refusal belongs to the screen it happened on.
        '$route.path'() {
            accessState.revoked = false;
        },
    },
    mounted() {
        this.shortcuts = new ShortcutManager();
        this.registerShortcuts();
        this.buildShortcutsList();
        this.shortcuts.attach();

        this._showHelpHandler = () => { this.showShortcutsHelp = true; };
        window.addEventListener('bivomedia:show-shortcuts-help', this._showHelpHandler);
    },
    beforeUnmount() {
        if (this.shortcuts) this.shortcuts.detach();
        window.removeEventListener('bivomedia:show-shortcuts-help', this._showHelpHandler);
    },
    methods: {
        canAccess,

        registerShortcuts() {
            const s = this.shortcuts;

            // Navigation
            s.register({ key: 'g', action: () => this.goTo('/'), description: this.$t('Go to Dashboard'), group: this.$t('Navigation'), id: 'nav-dashboard' });

            // General
            const general = this.$t('General');
            s.register({ key: '/', action: () => { this.showShortcutsHelp = true; }, description: this.$t('Show Shortcuts'), group: general });
            s.register({ key: '?', shift: true, action: () => { this.showShortcutsHelp = true; }, description: this.$t('Show Shortcuts'), group: general, id: 'help-alt' });
            s.register({ key: 'Escape', global: true, action: () => { this.showShortcutsHelp = false; }, description: this.$t('Close Dialog'), group: general });
        },

        // One row per description: '/' and '?' both open the help, so that
        // row lists both keys.
        buildShortcutsList() {
            const rows = new Map();

            this.shortcuts.getAll().forEach((entry) => {
                const row = rows.get(entry.description);

                if (row) {
                    row.labels.push(entry.label);
                } else {
                    rows.set(entry.description, { ...entry, labels: [entry.label] });
                }
            });

            // "/ or ?" in the site's language.
            this.shortcutsList = [...rows.values()].map(({ labels, ...row }) => ({
                ...row,
                label: formatList(labels, 'disjunction'),
            }));
        },

        goTo(path) {
            if (this.$route.path !== path) {
                this.$router.push(path);
            }
        },
    },
};
</script>

<style lang="scss" src="./scss/components/app-root.scss"></style>
