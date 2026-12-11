=== BivoMedia ===
Contributors: patricknolan1
Tags: media library, folders, media folders, alt text, gallery
Requires at least: 6.3
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Organize your media library, posts and pages into folders. Fix missing alt text, replace files safely and show any folder as a gallery.

== Description ==

BivoMedia puts folders where you already work in WordPress: the Media Library, the media picker in the editor, and the Posts and Pages lists. It also adds the tools that keep a library in good shape: a missing alt text finder, safe file replacement with undo, and a gallery for any folder.

Folders only group items inside WordPress. Files stay where they are on disk, so no URL changes and nothing that links to your media breaks.

= Folders wherever you work =

* A folder sidebar on the Media Library, in grid and list view, with drag & drop, nested folders, colors and inline rename
* The same sidebar inside the "Select or Upload Media" dialog of the block and classic editors
* Folders on the Posts and Pages lists, with a Folder column and filter; drag rows onto a folder to move them
* Each content type keeps its own folders, with a default folder for each
* Upload straight into a folder, or pick one in the uploader
* Several tree styles, keyboard shortcuts and a quick folder switcher
* Sort media by name, date, size or type

= Fix missing alt text =

* A Missing alt text view counts the images that have none
* Fill them in from one bulk editor instead of opening images one by one

= Replace files safely =

* Swap in a new file and keep the attachment ID, its folders and every place it is used
* When the new file has a different name, the old URL 301-redirects to it
* The original file is kept, so a replacement can be undone from History

= History with undo =

* Bulk and destructive media operations are logged for 90 days, with undo where it is possible

= Any folder as a gallery =

* `[bivomedia_gallery folder="123"]` shows a folder as a grid or masonry gallery, with a lightbox and options for columns, gap, image size and order

= Switch from another folder plugin =

* Import folders from FileBird, Real Media Library, Folders by Premio, Wicked Folders or WP Media Folder, with a preview before anything is written
* Export your folders as a JSON backup and import them again on any site

== Installation ==

1. Upload the `bivomedia` folder to `/wp-content/plugins/`
2. Activate the plugin through the 'Plugins' menu
3. Navigate to BivoMedia in the admin menu

== Frequently Asked Questions ==

= Does moving media between folders move the files on disk? =

No. Folders only group items inside WordPress. File paths and URLs stay the same, so nothing that links to your media breaks.

= What happens to the files when I delete a folder? =

Nothing is deleted from your media library; the items just leave that folder. Any subfolders move up one level.

= Which gallery shortcode options are there? =

`[bivomedia_gallery folder="123" layout="grid" columns="3" gap="10" size="medium" link="lightbox" orderby="date" order="DESC" limit="-1"]`. Only `folder` is required. `layout` is `grid` or `masonry`; `link` is `lightbox`, `file` or `none`.

= Is my data removed when I delete the plugin? =

Not by default: folders, history and settings are kept for a reinstall. To remove everything, turn on **Clear All Data on Uninstall** in BivoMedia → Settings before deleting the plugin. Your media files are never deleted.

= Does it work on multisite? =

Yes. Each site keeps its own folders.

== Privacy ==

BivoMedia does not contact any external service, and it does not track visitors.

It stores the following on your own site:

* Folders and which items are in them.
* A History log of bulk and destructive operations, with the ID of the user who ran each one, so they can be undone. Entries are kept for 90 days.
* The original file of each Replace File, in `wp-content/uploads/bivomedia-backups/`, so the replacement can be undone. Each copy is deleted once its History entry is gone. The folder is protected by an `.htaccess` rule on Apache; on nginx, deny access to it in your server configuration.

== Source code ==

The JavaScript and CSS in `assets/` are compiled from the human-readable source in the `src/` directory of the public repository: https://github.com/patricknolan-dev/bivomedia

To build them yourself, clone that repository, install Node.js, then run `npm ci` and `npm run build`. The output is written to `assets/`.

== Changelog ==

= 1.0.0 =
* Initial release
