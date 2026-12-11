/**
 * What the Pro upgrade modal says for each gated feature, keyed by the
 * name passed to openProUpgradeModal(); a feature leaves out what it
 * takes from the default.
 */
import { $t } from '../shared/i18n.js';

export const DEFAULT_PRO_UPGRADE_FEATURE = {
    title: $t('Unlock BivoMedia Pro'),
    description: $t('Upgrade to Pro to unlock advanced BivoMedia workflows.'),
    eyebrow: 'BivoMedia Pro',
    icon: 'folder',
    benefits: [],
    ctaText: $t('Upgrade to Pro'),
    ctaIcon: 'download',
    cancelText: $t('Maybe later'),
};

export const PRO_UPGRADE_FEATURES = {
    folderDownload: {
        title: $t('Download folders as ZIP'),
        description: $t('Upgrade to Pro to export a full folder, including its media files, as a clean ZIP archive.'),
        icon: 'download',
        benefits: [
            $t('Download complete folders in one click'),
            $t('Preserve folder structure inside the archive'),
            $t('Save time when sharing or backing up media sets'),
        ],
    },
    folderUpload: {
        title: $t('Upload whole folders'),
        description: $t('Upgrade to Pro to drop a folder from your computer into the library and keep its structure — subfolders and all.'),
        icon: 'folderOpen',
        benefits: [
            $t('Pick a folder and upload everything inside it'),
            $t('Subfolders are recreated as media folders'),
            $t('Every file lands in the folder it came from'),
        ],
    },
    tags: {
        title: $t('Tag your media'),
        description: $t('Upgrade to Pro to label media across folders and filter the library down to exactly the set you need.'),
        icon: 'tag',
        benefits: [
            $t('Tag media independently of the folder it lives in'),
            $t('Filter the library to one tag in a click'),
            $t('Bulk-assign tags to a whole selection'),
        ],
    },
    mediaCountSort: {
        title: $t('Sort folders by media count'),
        description: $t('Upgrade to Pro to quickly find your fullest or emptiest folders without manually checking each one.'),
        icon: 'mediaCount',
        benefits: [
            $t('See folders with the most media first'),
            $t('Find empty or low-usage folders faster'),
            $t('Keep large media libraries easier to organize'),
        ],
    },
    duplicateFolder: {
        title: $t('Duplicate folders faster'),
        description: $t('Upgrade to Pro to copy a folder structure and reuse it for campaigns, collections, or repeated media workflows.'),
        icon: 'copy',
        benefits: [
            $t('Duplicate folder structure in seconds'),
            $t('Reuse proven organization patterns'),
            $t('Create clean copies without rebuilding folders by hand'),
        ],
    },
    shareFolder: {
        title: $t('Share folders with others'),
        description: $t('Upgrade to Pro to easily share folders with others for quick access and collaboration.'),
        icon: 'share',
        benefits: [
            $t('Create secure share links in seconds'),
            $t('Give collaborators quick access to folder media'),
            $t('Stop sharing or regenerate links whenever needed'),
        ],
    },
    smartFolders: {
        title: $t('Save any filter as a view'),
        description: $t('Upgrade to Pro for smart folders: views built from rules — file type, size, date, folder — that stay current as the library changes.'),
        icon: 'filter',
        benefits: [
            $t('Build a view from type, size, date or folder rules'),
            $t('Contents and counts update themselves as files arrive'),
            $t('Open the same view from the sidebar in one click'),
        ],
    },
    altTextAI: {
        title: $t('Write alt text with AI'),
        description: $t('Upgrade to Pro to generate alt text from the picture itself — with your own OpenAI, Anthropic or Gemini key, or WordPress\'s built-in AI.'),
        icon: 'sparkles',
        benefits: [
            $t('Generate for one image or a whole page at once'),
            $t('Suggestions land in the field for review — nothing saves itself'),
            $t('Also suggests file names and titles in the attachment editor'),
        ],
    },
    lockFolder: {
        title: $t('Password protect folders'),
        description: $t('Hide folders and their media from other users of the dashboard until they enter a password.'),
        icon: 'lock',
        benefits: [
            $t('Hide a folder\'s media in the Media Library, list views and media pickers'),
            $t('Require a password before users can open locked folders'),
            $t('Keep admins in control with quick unlock access'),
        ],
    },
};
