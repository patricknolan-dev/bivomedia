<template>
    <div class="bivomedia-ml-sidebar-wrap">
        <button
            v-if="isMobile && !mobileSidebarOpen"
            type="button"
            class="bivomedia-ml-mobile-trigger"
            :aria-label="$t('Open BivoMedia folders')"
            @click.stop="openMobileSidebar"
        >
            <ModernIcon name="brand" />
            <span>BivoMedia</span>
        </button>

        <div v-if="!isCollapsed || isMobile" class="bivomedia-ml-sidebar-inner" :style="sidebarStyle">
            <div class="bivomedia-ml-brandbar">
                <!-- On desktop the grip hides the panel, so the mark is decorative. -->
                <button v-if="isMobile" type="button" class="bivomedia-ml-brand-icon" :title="$t('Close folders')" :aria-label="$t('Close folders')" @click="toggleSidebar">
                    <ModernIcon name="brand" />
                </button>
                <span v-else class="bivomedia-ml-brand-icon" aria-hidden="true">
                    <ModernIcon name="brand" />
                </span>
                <div class="bivomedia-ml-brand">
                    <span>BivoMedia</span>
                </div>
                <div class="bivomedia-ml-brand-actions">
                    <button class="bivomedia-ml-utility-btn" :title="$t('Quick switch (Cmd/Ctrl+K)')" :aria-label="$t('Quick switch')" @click="showQuickSwitch = true">
                        <ModernIcon name="search" />
                    </button>
                    <button v-if="canEditFolders" class="bivomedia-ml-utility-btn bivomedia-ml-utility-btn-primary" :title="$t('New folder')" :aria-label="$t('New folder')" @click="showNewFolderModal = true">
                        <ModernIcon name="plus" />
                    </button>
                    <button class="bivomedia-ml-utility-btn" :title="$t('More')" :aria-label="$t('More actions')" aria-haspopup="menu" :aria-expanded="showSidebarMenu" @click.stop="toggleAnchoredMenu('sidebar', $event)">
                        <ModernIcon name="more" />
                    </button>
                </div>
            </div>

            <div class="bivomedia-ml-sidebar-scroll">
                <div v-if="isRefreshing" class="bivomedia-ml-sidebar-loader" role="status" aria-live="polite">
                    <ModernIcon name="loader" class="bivomedia-spin" />
                    <span>{{ $t('Refreshing folders...') }}</span>
                </div>

                <!-- Smart folders are saved queries with no "inside", so they
                     live here, not in the folder tree. -->
                <div v-if="showViewsSection" class="bivomedia-ml-quick-filters">
                    <div class="bivomedia-ml-group-row">
                        <button
                            type="button"
                            class="bivomedia-ml-group-header"
                            :aria-expanded="showSmartViews"
                            @click="showSmartViews = !showSmartViews"
                        >
                            <ModernIcon
                                :name="showSmartViews ? 'chevronDown' : 'chevronRight'"
                                class="bivomedia-ml-group-chevron bivomedia-icon-mirror-rtl"
                            />
                            <span class="bivomedia-ml-group-title">{{ $t('Smart folders') }}</span>
                        </button>
                        <button
                            v-if="smartFoldersEnabled && canEditFolders"
                            type="button"
                            class="bivomedia-ml-group-action"
                            :title="$t('Manage smart folders')"
                            :aria-label="$t('Manage smart folders')"
                            @click.stop="showSmartFolders = true"
                        >
                            <ModernIcon name="filter" />
                        </button>
                    </div>

                    <div v-if="showSmartViews" class="bivomedia-ml-quick-filters-body">
                        <button v-if="showMissingAltView" type="button" class="bivomedia-ml-quick-filter" @click="showAltTextEditor = true">
                            <ModernIcon name="edit" />
                            <span class="bivomedia-ml-quick-filter-label">{{ $t('Missing alt text') }}</span>
                            <span class="bivomedia-ml-quick-filter-count is-attention">{{ $formatCount(missingAltTextCount) }}</span>
                        </button>
                        <button
                            v-for="view in smartFolders"
                            :key="view.id"
                            type="button"
                            class="bivomedia-ml-quick-filter"
                            :class="{ active: activeFolderId === view.id }"
                            :aria-pressed="activeFolderId === view.id"
                            @click="openFolder(view.id)"
                        >
                            <ModernIcon name="filter" :style="{ color: view.color }" />
                            <span class="bivomedia-ml-quick-filter-label">{{ view.name }}</span>
                            <span class="bivomedia-ml-quick-filter-count">{{ $formatCount(view.item_count) }}</span>
                        </button>
                        <p v-if="smartFoldersEnabled && !smartFolders.length" class="bivomedia-ml-views-empty">
                            {{ $t('No smart folders yet.') }}
                            <button v-if="canEditFolders" type="button" class="bivomedia-ml-btn-text" @click="showSmartFolders = true">{{ $t('Create one') }}</button>
                        </p>
                        <button
                            v-if="showSmartFoldersUpsell"
                            type="button"
                            class="bivomedia-ml-quick-filter"
                            :title="$t('Smart folders are a Pro feature')"
                            @click="openProUpgradeModal('smartFolders')"
                        >
                            <ModernIcon name="filter" />
                            <span class="bivomedia-ml-quick-filter-label">{{ $t('Create a smart folder') }}</span>
                            <span class="bivomedia-ml-pro-badge">Pro</span>
                        </button>
                    </div>
                </div>

                <div v-if="!tagsEnabled && showTagsUpsell" class="bivomedia-ml-tags-section">
                    <button
                        type="button"
                        class="bivomedia-ml-group-header"
                        :title="$t('Tags are a Pro feature')"
                        @click="openProUpgradeModal('tags')"
                    >
                        <ModernIcon name="chevronRight" class="bivomedia-ml-group-chevron bivomedia-icon-mirror-rtl" />
                        <span class="bivomedia-ml-group-title">{{ $t('Tags') }}</span>
                        <span class="bivomedia-ml-pro-badge">Pro</span>
                    </button>
                </div>

                <div v-if="tagsEnabled" class="bivomedia-ml-tags-section">
                    <!-- Manage is a sibling: buttons can't nest. -->
                    <div class="bivomedia-ml-group-row">
                        <button type="button" class="bivomedia-ml-group-header" :aria-expanded="showTagsSection" @click="showTagsSection = !showTagsSection">
                            <ModernIcon :name="showTagsSection ? 'chevronDown' : 'chevronRight'" class="bivomedia-ml-group-chevron bivomedia-icon-mirror-rtl" />
                            <span class="bivomedia-ml-group-title">{{ $t('Tags') }}</span>
                        </button>
                        <button
                            v-if="canManageFolders"
                            type="button"
                            class="bivomedia-ml-group-action"
                            :title="$t('Manage tags')"
                            :aria-label="$t('Manage tags')"
                            @click.stop="openTagManager"
                        >
                            <ModernIcon name="tag" />
                        </button>
                    </div>
                    <div v-if="showTagsSection" class="bivomedia-ml-tags-body">
                        <div v-if="tags.length" class="bivomedia-ml-tags-chips">
                            <button
                                v-for="tag in tags"
                                :key="tag.id"
                                type="button"
                                class="bivomedia-ml-tag-chip"
                                :class="{ active: isTagActive(tag) }"
                                :aria-pressed="isTagActive(tag)"
                                @click="toggleTag(tag.id)"
                            >
                                <span class="bivomedia-ml-tag-chip-name">{{ tag.name }}</span>
                                <span class="bivomedia-ml-tag-chip-count">{{ $formatCount(tagCountFor(tag)) }}</span>
                            </button>
                        </div>
                        <p v-else class="bivomedia-ml-tags-empty">{{ $t('No tags yet.') }}</p>
                    </div>
                </div>

                <div class="bivomedia-ml-topbar">
                    <!-- All / Uncategorized are roots of the tree below. -->
                    <span class="bivomedia-ml-group-title">{{ $t('Folders') }}</span>
                    <div class="bivomedia-ml-toolbar">
                        <button class="bivomedia-ml-sort-trigger" :title="$t('Sort folders')" :aria-label="$t('Sort folders')" aria-haspopup="menu" :aria-expanded="showSortMenu" @click.stop="toggleAnchoredMenu('sort', $event)">
                            <ModernIcon name="sort" />
                        </button>
                    </div>
                </div>
                <FolderTree
                    ref="folderTree"
                    :folders="sortedFolders"
                    :active-folder-id="activeFolderId"
                    :all-label="allItemsLabel"
                    :total-media="totalMedia"
                    :uncategorized-count="uncategorizedCount"
                    :show-library-roots="true"
                    :bulk-folder-mode="bulkFolderMode"
                    :selected-folder-ids="selectedFolderIds"
                    :show-folder-ids="showFolderIds"
                    :colors-enabled="colorsEnabled"
                    :tree-view="treeView"

                    :can-manage="canCreateRootFolder"
                    :show-uncategorized="!folderScoped"
                    @select="selectFolder"
                    @toggle-folder-selection="toggleFolderSelection"
                    @context-menu="showContextMenu"
                    @create-folder="showNewFolderModal = true"
                    @drop="handleFolderDrop"
                />
            </div>

            <div v-if="canDeleteFolders" class="bivomedia-ml-folder-bulkbar" :class="{ active: bulkFolderMode }">
                <button type="button" class="bivomedia-ml-folder-bulk-toggle" @click="toggleBulkFolderMode">
                    <ModernIcon name="check" />
                    <span>{{ bulkFolderMode ? $t('Done selecting') : $t('Bulk select folders') }}</span>
                </button>
                <div v-if="bulkFolderMode" class="bivomedia-ml-folder-bulk-actions">
                    <!-- translators: %s: number of selected folders or items -->
                    <span class="bivomedia-ml-folder-bulk-count">{{ $t('%s selected', selectedFolderIds.length) }}</span>
                    <button type="button" class="bivomedia-ml-folder-bulk-link" @click="selectAllFolders">{{ $t('Select all') }}</button>
                    <button type="button" class="bivomedia-ml-folder-bulk-link" :disabled="!selectedFolderIds.length" @click="clearFolderSelection">{{ $t('Clear') }}</button>
                    <button type="button" class="bivomedia-ml-folder-bulk-danger" :disabled="!selectedFolderIds.length" @click="deleteSelectedFolders">{{ $t('Delete') }}</button>
                </div>
            </div>

            <div v-if="selectedMediaIds.length > 0 && canManageFolders" class="bivomedia-ml-bulk-bar">
                <div class="bivomedia-ml-bulk-info">
                    <!-- translators: %s: number of selected items -->
                    <span v-html="$t('%s selected', `<strong>${selectedMediaIds.length}</strong>`)"></span>
                </div>
                <select v-model="bulkMoveTarget" class="bivomedia-ml-bulk-select" :aria-label="$t('Move selected items to folder')" @change="executeBulkMove">
                    <option :value="-1" disabled>{{ $t('Move to folder...') }}</option>
                    <option v-if="!folderScoped" :value="0">{{ $t('Uncategorized') }}</option>
                    <option v-for="opt in flatFolderList" :key="opt.id" :value="opt.id" :disabled="!opt.canManage">{{ opt.prefix }}{{ opt.name }}</option>
                </select>
                <button v-if="tagsEnabled" type="button" class="bivomedia-ml-bulk-tag-btn" @click="openTagManager">
                    <ModernIcon name="tag" />
                    <span>{{ $t('Tag') }}</span>
                </button>
            </div>

        </div>

        <div
            class="bivomedia-ml-resize-handle"
            :class="{ collapsed: isCollapsed }"
            role="separator"
            aria-orientation="vertical"
            :aria-label="$t('Resize folders sidebar')"
            :aria-valuenow="sidebarWidth"
            :aria-valuemin="sidebarMinWidth"
            :aria-valuemax="sidebarMaxWidth"
            :tabindex="isCollapsed ? -1 : 0"
            :title="isCollapsed ? null : $t('Drag to resize — double-click to reset')"
            @pointerdown="onResizeStart"
            @dblclick="resetSidebarWidth"
            @keydown="onResizeKey"
        >
            <button
                type="button"
                class="bivomedia-ml-resize-grip"
                :class="{ collapsed: isCollapsed }"
                :title="isCollapsed ? $t('Show folders') : $t('Drag to resize, click to hide')"
                :aria-label="isCollapsed ? $t('Show folders') : $t('Hide folders')"
                :aria-expanded="!isCollapsed"
                @click="onGripClick"
                @dblclick.stop.prevent
            >
                <ModernIcon :name="isCollapsed ? 'chevronRight' : 'chevronLeft'" class="bivomedia-icon-mirror-rtl" />
            </button>
        </div>

        <FolderContextMenu
            v-if="contextMenu.visible"
            :x="contextMenu.x"
            :y="contextMenu.y"
            :folder="contextMenu.folder"
            :all-folders="folders"
            :is-pro="isPro"
            :can-manage-locks="canManageOptions"

            :can-manage="canEditFolders && contextMenu.folder.can_manage !== false"
            :can-share="canEditFolders && contextMenu.folder.can_manage !== false"
            :can-delete="canDeleteFolders && contextMenu.folder.can_delete !== false"
            :can-create-root="canCreateRootFolder"
            @close="closeContextMenu"
            @create-subfolder="onCreateSubfolder"
            @rename="onRename"
            @details="onShowFolderDetails"
            @duplicate="onDuplicateFolder"
            @share="onShareFolder"
            @toggle-lock="onToggleFolderLock"
            @change-color="onChangeColor"
            @delete="onDeleteFolder"
            @move="onMoveFolder"
            @download="onDownloadFolder"
            @upload-folder="onUploadFolder"
        />

        <!-- Outside the menu, which is torn down the moment it is clicked. -->
        <input
            ref="folderUploadInput"
            type="file"
            class="bivomedia-ml-visually-hidden"
            multiple
            webkitdirectory
            directory
            tabindex="-1"
            aria-hidden="true"
            @change="onFolderPicked"
        />

        <NewFolderModal v-if="showNewFolderModal" :folders="folders" :default-parent-id="newFolderParentId" :allow-root="canCreateRootFolder" @close="closeNewFolderModal" @create="onFolderCreated" />

        <AltTextEditorModal
            v-if="showAltTextEditor"
            @close="showAltTextEditor = false"
            @updated="onAltTextUpdated"
            @upgrade="showAltTextEditor = false; openProUpgradeModal('altTextAI')"
        />

        <SmartFolderModal
            v-if="showSmartFolders"
            @close="showSmartFolders = false"
            @updated="refreshSmartFolders"
        />

        <TagManagerModal
            v-if="showTagManager"
            :selected-ids="selectedMediaIds"
            :object-type="objectType"
            :can-delete="canDeleteTags"
            @close="showTagManager = false"
            @updated="onTagsUpdated"
            @tagged="onTagMembershipChanged"
        />

        <FolderDetailsModal
            v-if="detailsModal.visible && detailsModal.folder"
            :folder="detailsModal.folder"
            :folders="folders"
            @close="detailsModal.visible = false"
        />

        <ProUpgradeModal
            v-if="showProUpgradeModal"
            :title="proUpgradeFeature.title"
            :description="proUpgradeFeature.description"
            :eyebrow="proUpgradeFeature.eyebrow"
            :icon="proUpgradeFeature.icon"
            :benefits="proUpgradeFeature.benefits"
            :cta-text="proUpgradeFeature.ctaText"
            :cta-icon="proUpgradeFeature.ctaIcon"
            :cancel-text="proUpgradeFeature.cancelText"
            :upgrade-url="upgradeUrl"
            @close="showProUpgradeModal = false"
        />

        <FolderPasswordModal
            v-if="passwordModal.visible"
            :title="passwordModal.title"
            :description="passwordModal.description"
            :placeholder="passwordModal.placeholder"
            :submit-text="passwordModal.submitText"
            :submit-icon="passwordModal.submitIcon"
            :loading-text="passwordModal.loadingText"
            :loading="passwordModal.loading"
            :error="passwordModal.error"
            @close="closePasswordModal"
            @submit="submitPasswordModal"
        />

        <FolderShareModal
            v-if="shareModal.visible"
            :folder-name="shareModal.folder?.name || $t('Folder')"
            :share-url="shareModal.url"
            :shared="shareModal.shared"
            :expires-at="shareModal.expiresAt"
            :shared-by="shareModal.sharedBy"
            v-model:expires-in="shareModal.expiresIn"
            :loading="shareModal.loading"
            :busy="shareModal.busy"
            :error="shareModal.error"
            @close="closeShareModal"
            @create="createShareLink"
            @copy="copyShareLink"
            @revoke="revokeShareLink"
        />

        <QuickFolderSwitch
            v-model="showQuickSwitch"
            :folders="folders"
            :recent-folder-ids="recentFolderIds"
            :active-folder-id="activeFolderId"
            :subtitle="$t('Jump to any folder from the media library sidebar.')"
            @select="handleQuickSwitchSelect"
        />

        <transition name="bivomedia-toast">
            <div v-if="upload.active" class="bivomedia-ml-upload-panel">
                <div class="bivomedia-ml-upload-header">
                    <div class="bivomedia-ml-upload-header-left">
                        <span class="dashicons" :class="upload.percent >= 100 ? 'dashicons-yes-alt' : 'dashicons-upload'"></span>
                        <div class="bivomedia-ml-upload-header-text">
                            <!-- translators: 1: files uploaded, 2: files in the upload -->
                            <strong>{{ $t('%1$s of %2$s files uploaded', $formatCount(upload.current), $formatCount(upload.total)) }} · {{ upload.percent }}%</strong>
                            <span class="bivomedia-ml-visually-hidden" role="status">{{ $t('%1$s of %2$s files uploaded', $formatCount(upload.current), $formatCount(upload.total)) }}</span>
                            <!-- translators: 1: size uploaded so far, 2: total size -->
                            <span class="bivomedia-ml-upload-size">{{ $t('%1$s of %2$s', formatSize(upload.uploadedSize), formatSize(upload.totalSize)) }}</span>
                        </div>
                    </div>
                    <button class="bivomedia-ml-upload-close" :aria-label="$t('Dismiss')" @click="dismissUpload">
                        <span class="dashicons dashicons-no-alt"></span>
                    </button>
                </div>
                <div
                    v-if="upload.percent < 100"
                    class="bivomedia-ml-upload-progress"
                    role="progressbar"
                    :aria-label="$t('Upload progress')"
                    aria-valuemin="0"
                    aria-valuemax="100"
                    :aria-valuenow="upload.percent"
                >
                    <div class="bivomedia-ml-upload-progress-fill" :style="{ transform: 'scaleX(' + upload.percent / 100 + ')' }"></div>
                </div>
                <div class="bivomedia-ml-upload-files">
                    <div v-for="file in upload.files" :key="file.name" class="bivomedia-ml-upload-file">
                        <span class="dashicons dashicons-upload bivomedia-ml-upload-file-arrow"></span>
                        <span class="dashicons dashicons-media-default bivomedia-ml-upload-file-icon"></span>
                        <span class="bivomedia-ml-upload-file-name" :title="file.name">{{ file.name }}</span>
                        <span class="bivomedia-ml-upload-file-status" :class="file.status">{{ file.status === 'completed' ? $t('Completed') : file.status === 'uploading' ? $t('Uploading…') : $t('Pending') }}</span>
                    </div>
                </div>
            </div>
        </transition>
        <!-- Teleported because the mobile drawer's transform would become
             the containing block of these position:fixed menus. -->
        <Teleport to="body">
            <div id="bivomedia-ml-menus">
                <div v-if="showSidebarMenu" ref="sidebarMenu" class="bivomedia-ml-action-menu" role="menu" :aria-label="$t('More actions')" :style="menuAnchorStyle" @click.stop="onAnchoredMenuClick" @keydown="onAnchoredMenuKeydown">
                    <button type="button" class="bivomedia-ml-action-item" role="menuitem" tabindex="-1" @click="showSidebarMenu = false; $refs.folderTree?.expandAll()">
                        <ModernIcon name="expand" />
                        <span>{{ $t('Expand all') }}</span>
                    </button>
                    <button type="button" class="bivomedia-ml-action-item" role="menuitem" tabindex="-1" @click="showSidebarMenu = false; $refs.folderTree?.collapseAll()">
                        <ModernIcon name="collapse" />
                        <span>{{ $t('Collapse all') }}</span>
                    </button>
                    <button type="button" class="bivomedia-ml-action-item" role="menuitem" tabindex="-1" @click="showSidebarMenu = false; showQuickSwitch = true">
                        <ModernIcon name="search" />
                        <span>{{ $t('Quick switch') }}</span>
                    </button>
                    <button type="button" class="bivomedia-ml-action-item" role="menuitemcheckbox" tabindex="-1" :aria-checked="showFolderIds" @click="toggleShowFolderIds">
                        <ModernIcon name="check" />
                        <span>{{ showFolderIds ? $t('Hide folder IDs') : $t('Show folder IDs') }}</span>
                        <ModernIcon v-if="showFolderIds" class="bivomedia-ml-sort-check" name="check" />
                    </button>
                    <div class="bivomedia-ml-action-divider" role="separator"></div>
                    <button type="button" class="bivomedia-ml-action-item" role="menuitem" tabindex="-1" @click="showSidebarMenu = false; refreshFolders()">
                        <ModernIcon name="refresh" :class="{ 'bivomedia-spin': isRefreshing }" />
                        <span>{{ $t('Refresh') }}</span>
                    </button>
                </div>
            <div v-if="showSortMenu" ref="sortMenu" class="bivomedia-ml-sort-menu" role="menu" :aria-label="$t('Sort folders')" :style="menuAnchorStyle" @click.stop="onAnchoredMenuClick" @keydown="onAnchoredMenuKeydown">
                <button type="button" class="bivomedia-ml-sort-item" :class="{ active: folderSortBy === 'name' && folderSortOrder === 'ASC' }" role="menuitemradio" tabindex="-1" :aria-checked="folderSortBy === 'name' && folderSortOrder === 'ASC'" @click="setFolderSort('name', 'ASC')">
                    <ModernIcon class="bivomedia-ml-sort-option-icon" name="sortAlpha" />
                    <span>{{ $t('Name (A–Z, default)') }}</span>
                    <ModernIcon class="bivomedia-ml-sort-check" name="check" />
                </button>
                <button type="button" class="bivomedia-ml-sort-item" :class="{ active: folderSortBy === 'name' && folderSortOrder === 'DESC' }" role="menuitemradio" tabindex="-1" :aria-checked="folderSortBy === 'name' && folderSortOrder === 'DESC'" @click="setFolderSort('name', 'DESC')">
                    <ModernIcon class="bivomedia-ml-sort-option-icon" name="sortAlpha" />
                    <span>{{ $t('Name (Z–A)') }}</span>
                    <ModernIcon class="bivomedia-ml-sort-check" name="check" />
                </button>
                <div class="bivomedia-ml-action-divider" role="separator"></div>
                <button type="button" class="bivomedia-ml-sort-item" :class="{ active: folderSortBy === 'created_at' && folderSortOrder === 'DESC' }" role="menuitemradio" tabindex="-1" :aria-checked="folderSortBy === 'created_at' && folderSortOrder === 'DESC'" @click="setFolderSort('created_at', 'DESC')">
                    <ModernIcon class="bivomedia-ml-sort-option-icon" name="clock" />
                    <span>{{ $t('Newest first') }}</span>
                    <ModernIcon class="bivomedia-ml-sort-check" name="check" />
                </button>
                <button type="button" class="bivomedia-ml-sort-item" :class="{ active: folderSortBy === 'created_at' && folderSortOrder === 'ASC' }" role="menuitemradio" tabindex="-1" :aria-checked="folderSortBy === 'created_at' && folderSortOrder === 'ASC'" @click="setFolderSort('created_at', 'ASC')">
                    <ModernIcon class="bivomedia-ml-sort-option-icon" name="clock" />
                    <span>{{ $t('Oldest first') }}</span>
                    <ModernIcon class="bivomedia-ml-sort-check" name="check" />
                </button>
                <div v-if="folderSorts.media_count || showProUpsells" class="bivomedia-ml-action-divider" role="separator"></div>
                <button v-if="folderSorts.media_count || showProUpsells" type="button" class="bivomedia-ml-sort-item" :class="{ active: folderSortBy === 'media_count' && folderSortOrder === 'DESC', disabled: !folderSorts.media_count }" role="menuitemradio" tabindex="-1" :aria-checked="folderSortBy === 'media_count' && folderSortOrder === 'DESC'" @click="setFolderSort('media_count', 'DESC')">
                    <ModernIcon class="bivomedia-ml-sort-option-icon" name="mediaCount" />
                    <!-- translators: %s: what the folders hold, e.g. "media" or "posts" -->
                    <span>{{ $t('Most %s', typeCountLabel) }}</span>
                    <span v-if="!folderSorts.media_count" class="bivomedia-ml-pro-badge">Pro</span>
                    <ModernIcon v-else class="bivomedia-ml-sort-check" name="check" />
                </button>
                <button v-if="folderSorts.media_count || showProUpsells" type="button" class="bivomedia-ml-sort-item" :class="{ active: folderSortBy === 'media_count' && folderSortOrder === 'ASC', disabled: !folderSorts.media_count }" role="menuitemradio" tabindex="-1" :aria-checked="folderSortBy === 'media_count' && folderSortOrder === 'ASC'" @click="setFolderSort('media_count', 'ASC')">
                    <ModernIcon class="bivomedia-ml-sort-option-icon" name="mediaCount" />
                    <!-- translators: %s: what the folders hold, e.g. "media" or "posts" -->
                    <span>{{ $t('Least %s', typeCountLabel) }}</span>
                    <span v-if="!folderSorts.media_count" class="bivomedia-ml-pro-badge">Pro</span>
                    <ModernIcon v-else class="bivomedia-ml-sort-check" name="check" />
                </button>
            </div>
            </div>
        </Teleport>

    </div>
</template>

<script>
import FolderTree from './components/FolderTree.vue';
import FolderContextMenu from './components/FolderContextMenu.vue';
import NewFolderModal from './components/NewFolderModal.vue';
import FolderDetailsModal from './components/FolderDetailsModal.vue';
import ProUpgradeModal from './components/ProUpgradeModal.vue';
import FolderPasswordModal from './components/FolderPasswordModal.vue';
import FolderShareModal from './components/FolderShareModal.vue';
import AltTextEditorModal from './components/AltTextEditorModal.vue';
import TagManagerModal from './components/TagManagerModal.vue';
import SmartFolderModal from './components/SmartFolderModal.vue';
import ModernIcon from './components/ModernIcon.vue';
import { flattenForSelect, safeInt, boolFlag, restRequest, listFilterParams } from './utils.js';
import { STORAGE_KEYS, SIDEBAR } from './constants.js';
import { formatBytes } from '@shared/format.js';
import QuickFolderSwitch from './components/QuickFolderSwitch.vue';
import { loadRecentFolderIds, pushRecentFolderId, saveRecentFolderIds } from '@shared/folderQuickSwitch.js';
import { indexTree, ancestorsOf } from '@shared/folderTree.js';
import { showToast as showToastCard } from './toast.js';
import { DEFAULT_PRO_UPGRADE_FEATURE, PRO_UPGRADE_FEATURES } from './proUpgradeFeatures.js';
import { SHOW_PRO_UPSELLS } from '@shared/proUpsell.js';
import layout from './mixins/sidebar/layout.js';
import gridBridge from './mixins/sidebar/gridBridge.js';
import uploads, { uploadTargetFor } from './mixins/sidebar/uploads.js';
import dragDrop from './mixins/sidebar/dragDrop.js';
import folderTree from './mixins/sidebar/folderTree.js';
import folderActions from './mixins/sidebar/folderActions.js';
import folderLocks from './mixins/sidebar/folderLocks.js';
import folderShare from './mixins/sidebar/folderShare.js';
import tagsAndViews, { normalizeViews } from './mixins/sidebar/tagsAndViews.js';
import keyboardShortcuts from './mixins/sidebar/keyboardShortcuts.js';

export default {
    name: 'BivoMediaSidebar',
    components: { FolderTree, FolderContextMenu, NewFolderModal, FolderDetailsModal, ProUpgradeModal, FolderPasswordModal, FolderShareModal, AltTextEditorModal, TagManagerModal, SmartFolderModal, QuickFolderSwitch, ModernIcon },
    mixins: [layout, gridBridge, uploads, dragDrop, folderTree, folderActions, folderLocks, folderShare, tagsAndViews, keyboardShortcuts],

    provide() {
        return {
            handleFolderDrop: this.handleFolderDrop,
            moveFolderByDrag: this.moveFolderByDrag,
            handleInlineRename: this.onRename,
            canManageFolders: this.canManageFolders,
            canEditFolders: this.canEditFolders,
        };
    },

    data() {
        let sidebarWidth = SIDEBAR.DEFAULT_WIDTH;
        try {
            const saved = localStorage.getItem(STORAGE_KEYS.SIDEBAR_WIDTH);
            if (saved !== null) sidebarWidth = safeInt(saved, SIDEBAR.DEFAULT_WIDTH);
            if (sidebarWidth < 0) sidebarWidth = SIDEBAR.DEFAULT_WIDTH;
        } catch { /* ignore */ }

        const objectType = window.BivoMediaML?.objectType || 'media';
        const access = window.BivoMediaML?.access || {};
        const canEditFolders = Boolean(access.canManage) && Boolean(window.BivoMediaML?.canEditFolders);

        // A tag param wins over a folder one, as on the server
        // (AttachmentQueryFilters).
        let initialFolder = safeInt(window.BivoMediaML?.defaultFolderId) || 0;
        let initialTag = 0;
        const urlParams = new URLSearchParams(window.location.search);
        const params = listFilterParams(objectType);
        const urlTag = urlParams.get(params.tag);
        if (urlTag !== null) {
            initialTag = safeInt(urlTag);
            initialFolder = 0;
        } else {
            const urlFolder = urlParams.get(params.folder);
            if (urlFolder !== null) initialFolder = safeInt(urlFolder);
        }

        // Allow-lists come from SettingsModel via the config.
        const treeViews = Array.isArray(window.BivoMediaML?.treeViews) ? window.BivoMediaML.treeViews : [];
        const allowedTreeViews = treeViews.map(view => view.value);
        const defaultTreeView = allowedTreeViews.includes(window.BivoMediaML?.defaultTreeView)
            ? window.BivoMediaML.defaultTreeView
            : (allowedTreeViews[0] || 'classic');

        const sortOptions = Array.isArray(window.BivoMediaML?.sortOptions) ? window.BivoMediaML.sortOptions : [];
        const allowedOrderbys = sortOptions.map(option => option.value);
        const defaultOrderby = allowedOrderbys.includes(window.BivoMediaML?.defaultOrderby)
            ? window.BivoMediaML.defaultOrderby
            : (allowedOrderbys[0] || 'date');
        const allowedOrders = ['ASC', 'DESC'];
        const defaultOrder = allowedOrders.includes(window.BivoMediaML?.defaultOrder)
            ? window.BivoMediaML.defaultOrder
            : 'DESC';

        const isPro = Boolean(window.BivoMediaML?.isPro);
        // Extra sorts as sort key => numeric folder field, added through
        // bivomedia/media_library_config (Pro: media_count => item_count).
        const folderSorts = window.BivoMediaML?.folderSorts && typeof window.BivoMediaML.folderSorts === 'object'
            ? window.BivoMediaML.folderSorts
            : {};
        let folderSortBy = 'name';
        let folderSortOrder = 'ASC';
        let showFolderIds = false;
        try {
            const savedSort = JSON.parse(localStorage.getItem(STORAGE_KEYS.FOLDER_SORT) || '{}');
            const allowedSorts = ['name', 'created_at', ...Object.keys(folderSorts)];
            const allowedOrders = ['ASC', 'DESC'];
            if (allowedSorts.includes(savedSort.sortBy)) {
                folderSortBy = savedSort.sortBy;
            }
            if (allowedOrders.includes(savedSort.order)) {
                folderSortOrder = savedSort.order;
            }
        } catch { /* ignore */ }
        try {
            showFolderIds = localStorage.getItem(STORAGE_KEYS.SHOW_FOLDER_IDS) === '1';
        } catch { /* ignore */ }

        return {
            // Post-type screens have no Backbone grid; on upload.php the
            // markup shows the user's list/grid choice.
            listMode: (window.BivoMediaML?.objectType || 'media') !== 'media'
                || (!document.querySelector('.media-frame') && !document.getElementById('wp-media-grid')),
            objectType,
            folders: window.BivoMediaML?.folders || [],
            isPro,
            showProUpsells: SHOW_PRO_UPSELLS,
            folderSorts,
            canManageOptions: Boolean(window.BivoMediaML?.canManageOptions),
            // Pro's access rules narrow these; the server enforces them too.
            canManageFolders: Boolean(access.canManage),
            // Changing the tree also needs edit_others_posts: it is shared.
            canEditFolders,
            // Edit-level users organise without deleting.
            canDeleteFolders: canEditFolders && Boolean(access.canDelete),
            canCreateRootFolder: canEditFolders && Boolean(access.canCreateRoot),
            // Tag delete needs manage_categories; create/rename/assign do not.
            canDeleteTags: Boolean(window.BivoMediaML?.canDeleteTags),
            // Limited to certain folders: no Uncategorized row, counts are theirs only.
            folderScoped: Boolean(access.scoped),
            upgradeUrl: window.BivoMediaML?.upgradeUrl || 'https://bivomedia.com/pricing/',
            totalMedia: safeInt(window.BivoMediaML?.totalMedia),
            uncategorizedCount: safeInt(window.BivoMediaML?.uncategorizedCount),
            altTextViewEnabled: boolFlag(window.BivoMediaML?.altTextViewEnabled),
            uploadFolderEnabled: boolFlag(window.BivoMediaML?.uploadFolderEnabled),
            missingAltTextCount: safeInt(window.BivoMediaML?.missingAltTextCount),
            showAltTextEditor: false,
            colorsEnabled: boolFlag(window.BivoMediaML?.colorsEnabled),
            treeView: defaultTreeView,
            sortOptions,
            tags: window.BivoMediaML?.tags || [],
            tagsEnabled: boolFlag(window.BivoMediaML?.tagsEnabled),
            smartFoldersEnabled: boolFlag(window.BivoMediaML?.smartFoldersEnabled, false),
            smartFoldersSettingEnabled: boolFlag(window.BivoMediaML?.smartFoldersSettingEnabled, false),
            // Saved queries (Pro): {id (negative), name, color, item_count}.
            smartFolders: normalizeViews(window.BivoMediaML?.smartFolders),
            // The setting alone, to tell "tags turned off" from "needs Pro".
            tagsSettingEnabled: boolFlag(window.BivoMediaML?.tagsSettingEnabled),
            activeTagId: initialTag,
            showTagManager: false,
            showSmartFolders: false,
            showTagsSection: true,
            showSmartViews: true,
            activeFolderId: initialFolder,
            isRefreshing: false,
            // Sequence numbers so a slow refresh can't put back an older tree.
            treeSeq: 0,
            refreshSeq: 0,

            // The folder a directory upload files into (0 = library root).
            folderUploadParentId: 0,
            sidebarWidth,
            isResizing: false,

            contextMenu: { visible: false, x: 0, y: 0, folder: null },

            showNewFolderModal: false,
            detailsModal: { visible: false, folder: null },
            showProUpgradeModal: false,
            proUpgradeFeature: { ...DEFAULT_PRO_UPGRADE_FEATURE },
            passwordModal: {
                visible: false,
                mode: '',
                folder: null,
                pendingFolderId: 0,
                afterUnlock: null,
                title: '',
                description: '',
                placeholder: '',
                submitText: '',
                submitIcon: 'lock',
                loadingText: '',
                loading: false,
                error: '',
            },
            shareModal: {
                visible: false,
                folder: null,
                url: '',
                shared: false,
                expiresAt: '',
                expiresIn: 30,
                sharedBy: '',
                loading: false,
                busy: false,
                error: '',
            },
            newFolderParentId: 0,
            showQuickSwitch: false,
            showSidebarMenu: false,
            showSortMenu: false,
            menuAnchorStyle: null,
            recentFolderIds: loadRecentFolderIds(),

            selectedMediaIds: [],
            bulkMoveTarget: -1,
            bulkFolderMode: false,
            selectedFolderIds: [],

            uploadTargetFolderId: uploadTargetFor(initialFolder),
            // A manual "Upload to folder" pick stays until changed or reload.
            uploadTargetPinned: false,
            upload: { active: false, current: 0, total: 0, percent: 0, files: [], totalSize: 0, uploadedSize: 0 },
            isMobile: window.matchMedia('(max-width: 960px)').matches,
            mobileSidebarOpen: !window.matchMedia('(max-width: 960px)').matches,

            currentOrderby: defaultOrderby,
            currentOrder: defaultOrder,
            folderSortBy,
            folderSortOrder,
            showFolderIds,

            selectionObserver: null,
        };
    },

    computed: {
        // PHP sends the label, since only it knows a CPT's plural name.
        typeCountLabel() {
            return window.BivoMediaML?.objectTypeLabel
                || { media: this.$t('Media'), post: this.$t('Posts'), page: this.$t('Pages') }[this.objectType]
                || this.$t('Items');
        },

        // The post type's all_items label, translated by WordPress.
        allItemsLabel() {
            return window.BivoMediaML?.allItemsLabel || this.$t('All Media');
        },

        // Wraps data resolved once from the page; a computed over
        // document.querySelector() would not be reactive.
        isListMode() {
            return this.listMode;
        },

        breadcrumbs() {
            if (this.activeFolderId === -1) {
                return [
                    { id: 0, name: this.allItemsLabel },
                    { id: -1, name: this.$t('Uncategorized') },
                ];
            }
            if (this.activeFolderId <= 0) {
                return [{ id: 0, name: this.allItemsLabel }];
            }

            const current = this.findFolderById(this.activeFolderId);
            if (!current) {
                return [{ id: 0, name: this.allItemsLabel }];
            }

            const trail = ancestorsOf(current.id, this.folderIndex).concat(current)
                .map(folder => ({ id: safeInt(folder.id), name: folder.name }));

            return [{ id: 0, name: this.allItemsLabel }].concat(trail);
        },

        flatFolderList() {
            return flattenForSelect(this.sortedFolders);
        },

        // id => node, built once per tree change.
        folderIndex() {
            return indexTree(this.folders);
        },

    },

    watch: {
        activeFolderId() {
            this.updateBreadcrumb();
            if (!this.uploadTargetPinned) {
                this.uploadTargetFolderId = uploadTargetFor(this.activeFolderId);
            }
            this.updateUploadFolderSelect();
        },
        // Shallow: updateFromResponse() replaces the tree wholesale.
        folders() {
            this.updateBreadcrumb();
            // A deleted pinned folder hands back to the open folder.
            if (this.uploadTargetPinned && this.uploadTargetFolderId > 0 && !this.findFolderById(this.uploadTargetFolderId)) {
                this.uploadTargetPinned = false;
                this.uploadTargetFolderId = uploadTargetFor(this.activeFolderId);
            }
            this.updateUploadFolderSelect();
        },
        totalMedia() {
            this.updateBreadcrumb();
        },
        uncategorizedCount() {
            this.updateBreadcrumb();
        },
    },

    created() {
        // Non-reactive: a DOM node nothing renders.
        this.menuTriggerEl = null;

        // A locked initial folder (URL or default setting) asks for its
        // password. The grid starts on All meanwhile.
        const initial = this.activeFolderId > 0 ? this.findFolderById(this.activeFolderId) : null;
        if (initial?.is_locked && !initial.is_unlocked) {
            if (!this.isListMode) this.activeFolderId = 0;
            this.openUnlockFolderModal(initial);
        }
    },

    mounted() {
        this.updateResponsiveState();
        this.applySidebarWidth();
        requestAnimationFrame(() => {
            document.body.classList.remove('bivomedia-ml-booting');
            document.body.classList.add('bivomedia-ml-ready');
        });
        this.setupDragAndDrop();
        this.setupSelectionWatch();
        if (this.objectType === 'media') {
            this.setupMediaFilter();
            this.setupUploadHook();
            this.injectUploadFolderSelect();
            this.injectBreadcrumb();
            this.injectSortingToolbar();
        } else {
            this.pointAddNewAtFolder();
        }
        if (this.isListMode) this.showStashedToast();
        document.addEventListener('click', this.onDocumentClick);
        window.addEventListener('resize', this.updateResponsiveState);
        window.addEventListener('resize', this.closeFloatingMenus);
        this.setupKeyboardShortcuts();

        // The Dashboard's "Fix alt text" links here with ?bivomedia_alt_text=1.
        if (this.objectType === 'media' && this.altTextViewEnabled && this.missingAltTextCount > 0) {
            const params = new URLSearchParams(window.location.search);
            if (params.get('bivomedia_alt_text') === '1') {
                this.showAltTextEditor = true;
            }
        }

        document.addEventListener('dragend', this.clearInternalDragClass);
        document.addEventListener('drop', this.clearInternalDragClass);

        this.setupDeleteWatch();
    },

    beforeUnmount() {
        document.removeEventListener('click', this.onDocumentClick);
        window.removeEventListener('resize', this.updateResponsiveState);
        window.removeEventListener('resize', this.closeFloatingMenus);
        document.removeEventListener('scroll', this.repositionAnchoredMenu, true);
        if (this._shortcuts) this._shortcuts.detach();
        document.removeEventListener('pointermove', this.onResizeMove);
        document.removeEventListener('pointerup', this.onResizeEnd);
        document.removeEventListener('pointercancel', this.onResizeEnd);
        if (this._resizeFrame) cancelAnimationFrame(this._resizeFrame);
        document.removeEventListener('dragend', this.clearInternalDragClass);
        document.removeEventListener('drop', this.clearInternalDragClass);
        if (this._onAjaxComplete && typeof jQuery !== 'undefined') jQuery(document).off('ajaxComplete', this._onAjaxComplete);
        if (this.selectionObserver) this.selectionObserver.disconnect();
        this._selectionChangeTarget?.removeEventListener('change', this._selectionChangeHandler);
        if (this._dragObserver) this._dragObserver.disconnect();
        if (this._dragRetryTimer) clearTimeout(this._dragRetryTimer);
        if (this._selectionRetryTimer) clearTimeout(this._selectionRetryTimer);
        if (this._uploadDismissTimer) clearTimeout(this._uploadDismissTimer);
        if (this._viewsRefreshTimer) clearTimeout(this._viewsRefreshTimer);
        if (this._folderRefreshTimer) clearTimeout(this._folderRefreshTimer);
        for (const wait of [this._uploadFolderSelectWait, this._breadcrumbWait, this._sortToolbarWait]) {
            if (wait) wait.cancel();
        }
        document.body.classList.remove('bivomedia-ml-mobile', 'bivomedia-ml-mobile-sidebar-open');
    },

    methods: {
        openProUpgradeModal(feature = {}) {
            const config = typeof feature === 'string'
                ? PRO_UPGRADE_FEATURES[feature] || {}
                : feature;

            this.proUpgradeFeature = {
                ...DEFAULT_PRO_UPGRADE_FEATURE,
                ...config,
            };
            this.showProUpgradeModal = true;
        },

        showToast(message, type = 'success', undoFn = null, title = '') {
            showToastCard(message, { type, title, undo: undoFn });
        },

        // Arrows outside the tree focus the open folder; false leaves the key to the page.
        navigateFolder() {
            return this.$refs.folderTree?.focusActiveRow() || false;
        },

        rememberRecentFolder(folderId) {
            this.recentFolderIds = pushRecentFolderId(folderId, this.recentFolderIds);
            saveRecentFolderIds(this.recentFolderIds);
        },

        handleQuickSwitchSelect(item) {
            this.rememberRecentFolder(item.id);
            this.selectFolder(item.id);
        },

        apiRequest(url, options = {}) {
            return restRequest(url, options, this.objectType);
        },

        updateFromResponse(data) {
            this.treeSeq++;

            // Replacing an identical tree would still re-sort, re-render and
            // re-save the expanded state.
            if (data.folders !== undefined && JSON.stringify(data.folders) !== JSON.stringify(this.folders)) {
                this.folders = data.folders;
            }
            if (data.totalMedia !== undefined) this.totalMedia = data.totalMedia;
            if (data.uncategorizedCount !== undefined) this.uncategorizedCount = data.uncategorizedCount;
        },

        selectFolder(folderId) {
            const id = safeInt(folderId);
            const folder = this.findFolderById(id);
            if (folder?.is_locked && !folder.is_unlocked) {
                this.openUnlockFolderModal(folder);
                return;
            }

            this.openFolder(id);
        },

        openFolder(folderId) {
            this.activeTagId = 0; // folder and tag filters are mutually exclusive
            this.activeFolderId = safeInt(folderId);
            if (this.activeFolderId > 0) {
                this.rememberRecentFolder(this.activeFolderId);
            }

            if (this.isListMode) {
                this.navigateListMode('folder', this.activeFolderId);
                return;
            }

            this.setGridFilter({ bivomedia_folder_id: this.activeFolderId, bivomedia_tag_id: 0 });
            this.updateBreadcrumb();
            if (this.isMobile) {
                this.closeMobileSidebar();
            }
        },

        // List mode has no grid to re-query, so filtering is a page load.
        navigateListMode(which, value) {
            const params = listFilterParams(this.objectType);
            const url = new URL(window.location.href);

            url.searchParams.delete(which === 'folder' ? params.tag : params.folder);
            // Without a folder param the server opens the default folder.
            if (value === 0 && which === 'folder' && safeInt(window.BivoMediaML?.defaultFolderId) > 0) {
                url.searchParams.set(params.folder, 0);
            } else if (value === 0) {
                url.searchParams.delete(params[which]);
            } else {
                url.searchParams.set(params[which], value);
            }
            url.searchParams.delete('paged');
            window.location.href = url.toString();
        },

        findFolderById(folderId) {
            const id = safeInt(folderId);
            if (id <= 0) return null;
            return this.folderIndex.get(id) || null;
        },

        formatSize: formatBytes,

        // An unserved pro_* route answers 'pro_required' (AdminAjaxHandler):
        // show the upgrade prompt, not an error.
        isProGateError(error) {
            return error?.code === 'pro_required';
        },
    },
};
</script>
