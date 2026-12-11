<template>
    <div class="bivomedia-default-folders-grid">
        <div v-for="type in types" :key="type.key" class="bivomedia-default-folder-field">
            <!-- translators: %s: content type, e.g. "Media" or "Posts" -->
            <label :for="'bivomedia-default-folder-' + type.key">{{ $t('%s default folder', type.label) }}</label>
            <el-select
                :id="'bivomedia-default-folder-' + type.key"
                :model-value="defaultFolderFor(type.key)"
                @update:model-value="setDefaultFolder(type.key, $event)"
            >
                <el-option :label="type.allLabel || type.label" :value="0" />
                <el-option
                    v-for="folder in foldersFor(type.key)"
                    :key="folder.id"
                    :label="'—'.repeat(folder.depth) + ' ' + folder.name"
                    :value="folder.id"
                />
            </el-select>
        </div>
    </div>
</template>

<script>
// These have fixed default_folder_{type} fields; every other type PHP sends
// is a CPT and lives in default_folder_custom.
const CORE_FOLDER_TYPES = ['media', 'post', 'page'];

/**
 * A default-folder select per enabled content type. Reads the settings form
 * and emits `change` with the fields to merge into it.
 */
export default {
    name: 'DefaultFolderPickers',
    props: {
        types: { type: Array, required: true },
        form: { type: Object, required: true },
    },
    emits: ['change'],
    methods: {
        // Each type has its own tree, so a picker only offers its own folders.
        foldersFor(objectType) {
            return this.$store.getters.flatFoldersOf(objectType);
        },

        // Core types read their own field, CPTs the slug-keyed map.
        defaultFolderFor(key) {
            if (CORE_FOLDER_TYPES.includes(key)) {
                return this.form['default_folder_' + key] ?? 0;
            }
            return this.form.default_folder_custom?.[key] ?? 0;
        },

        setDefaultFolder(key, value) {
            if (CORE_FOLDER_TYPES.includes(key)) {
                this.$emit('change', { ['default_folder_' + key]: value });
                return;
            }
            // Replaced rather than mutated so isDirty's JSON comparison sees it.
            this.$emit('change', { default_folder_custom: { ...this.form.default_folder_custom, [key]: value } });
        },
    },
};
</script>
