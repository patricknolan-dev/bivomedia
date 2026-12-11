import { createStore } from 'vuex';

import { ajaxCall as call } from '../api.js';
import { flattenTree as flatten } from '../../shared/folderTree.js';

// PHP sends ids as strings; el-select matches with ===.
const flattenTree = (folders) => flatten(folders, (folder, depth) => ({ ...folder, id: Number(folder.id), depth }));

// How long a fetched slice is reused before a revisit refetches it.
const FRESH_FOR_MS = 60 * 1000;

function fresh(loadedAt) {
    return loadedAt > 0 && Date.now() - loadedAt < FRESH_FOR_MS;
}

export default createStore({
    state() {
        return {
            // Media's tree, for galleries.
            folders: [],
            foldersByType: {},
            stats: {},
            settings: {},
            // When each slice was last fetched (ms), 0 = never.
            loadedAt: { folders: 0, stats: 0, settings: 0 },
        };
    },

    mutations: {
        SET_FOLDERS(state, { folders, foldersByType }) {
            state.folders = folders || [];
            state.foldersByType = foldersByType || {};
            state.loadedAt.folders = Date.now();
        },
        SET_STATS(state, stats) {
            state.stats = stats;
            state.loadedAt.stats = Date.now();
        },
        SET_SETTINGS(state, settings) {
            state.settings = settings;
            state.loadedAt.settings = Date.now();
        },
    },

    actions: {
        // ── Folder actions ──

        // Each fetch answers from state while fresh unless { force: true }.
        async fetchFolders({ commit, state }, { force = false } = {}) {
            if (!force && fresh(state.loadedAt.folders)) {
                return { success: true, data: { folders: state.folders, foldersByType: state.foldersByType }, cached: true };
            }
            const res = await call('get_folders');
            if (res.success) {
                commit('SET_FOLDERS', {
                    folders: res.data.folders,
                    foldersByType: res.data.foldersByType,
                });
            }
            return res;
        },

        // ── General actions ──

        async fetchStats({ commit, state }, { force = false } = {}) {
            if (!force && fresh(state.loadedAt.stats)) {
                return { success: true, data: state.stats, cached: true };
            }
            const res = await call('get_stats');
            if (res.success) {
                commit('SET_STATS', res.data);
            }
            return res;
        },

        async fetchSettings({ commit, state }, { force = false } = {}) {
            if (!force && fresh(state.loadedAt.settings)) {
                return { success: true, data: { settings: state.settings }, cached: true };
            }
            const res = await call('get_settings');
            if (res.success) {
                commit('SET_SETTINGS', res.data.settings);
            }
            return res;
        },

        async saveSettings({ commit }, settings) {
            const res = await call('save_settings', settings);
            if (res.success) {
                commit('SET_SETTINGS', res.data.settings);
            }
            return res;
        },

        async resetSettings({ commit }) {
            const res = await call('reset_settings');
            if (res.success) {
                commit('SET_SETTINGS', res.data.settings);
            }
            return res;
        },
    },

    getters: {
        flatFolders(state) {
            return flattenTree(state.folders);
        },

        flatFoldersOf: (state) => (objectType) => flattenTree(state.foldersByType[objectType] || []),
    },
});
