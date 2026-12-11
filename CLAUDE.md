# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Working Rules

These constrain *how* work happens here, not just what the code looks like.

- **Never connect Remote Control.** Don't initiate it, don't suggest it, and don't route work through Remote Control sessions on other machines. Work stays local to the session.
- **Browser testing: Playwright on this device only.** Use the local Playwright MCP server (stdio, launches its own browser on this machine). Never use Chrome or the Claude-in-Chrome extension, never list or switch to connected browsers, and never route a browser session to another device.
- **Verify without a browser first.** `npm run build` for the Vue bundles, `php -l` for PHP, phpcs and Plugin Check for scanner findings (reproduce a report locally before fixing it), and Node harnesses over the built bundle for component logic. For SQL, generate the real query with a `$wpdb` stub that interpolates placeholders, then run that exact SQL through `wp db query` — use a `SELECT … FROM (SELECT … ) AS wp_postmeta` derived table for fixtures so nothing is written.
- **Don't install packages to enable testing.** Work with what's here.
- **Say what was and wasn't verified.** A clean build is not proof a UI looks right; if something could only be checked by eye, say so rather than implying it was.
- **Keep going when a step doesn't need input.** Put status notes in the same message as the next action. Stop and ask only when you can't continue without the user, or before anything destructive (dropping tables, deleting files, force-push, changes outside this repo and `../bivomedia-pro`).

## Build & Dev Commands

```bash
npm run build          # Production build → assets/js/ (uses Vite), then assets/THIRD-PARTY-LICENSES.txt
npm run dev            # Vite dev server on localhost:5173
bash build.sh --node-build   # Release zip → builds/bivomedia.zip
```

`build.sh` (no flags = interactive) refreshes the POT, builds the assets, stages the plugin from `.distignore`, checks it (versions agree across header, constant and Stable tag; manifest files present; no dev-server code; `php -l`), adds `index.php` guards under `assets/`, and zips. What ships is decided by `.distignore` alone.

For dev mode, add `define('BIVOMEDIA_DEV', true);` to `wp-config.php` so assets load from Vite dev server instead of built files. Everything that talks to the dev server lives in `Core/DevServer.php`, which `.distignore` leaves out of the release; `Assets::isDev()` is false wherever that class is missing, so put any new dev-only enqueue there, not in `Assets` or a service.

No test framework is configured yet.

## Architecture

BivoMedia is a WordPress plugin with two separate Vue 3 frontends sharing one PHP backend.

Pro (`../bivomedia-pro`) keeps its own JS source, Vite config and release script in its own repo; nothing of it lives or ships here. Its bundles are built with this repo's Vite, plugins and aliases (`@/`, `@ml/`, `@shared/`), so they import this plugin's shared modules (`api.js`, `src/shared/*`, `@ml/utils.js`, `mixins/unsavedChanges.js`) directly, and Pro's `npm run build` records the commit of both repos it built from. **Changing anything those bundles import — including `api.js` and `src/shared/` — means rebuilding Pro there.** Pro's `CLAUDE.md` has the details.

### Two Vue Apps

1. **Media Library Sidebar** (`src/media-library/`) — Standalone Vue 3 app injected into WP's Media Library page (`upload.php`). No router, no Vuex. Creates `#bivomedia-ml-sidebar` on `<body>` and adds `.bivomedia-ml-active` class for layout CSS. Communicates via **REST API** (`/wp-json/bivomedia/v1/`).

2. **Admin Dashboard** (`src/admin/`) — Full Vue 3 app with Vue Router (hash mode), Vuex store, and Element Plus UI. Mounts to `#bivomedia_app` rendered by `includes/views/admin/app.php`. Communicates via **Admin AJAX** (`wp_ajax_bivomedia_admin_ajax` with `route` parameter).

### Vite Build

- Entry points: `src/admin/main.js` and `src/media-library/main.js`
- Output: `assets/js/` with `manifest.json`
- Aliases: `@/` → `src/admin/`, `@ml/` → `src/media-library/`
- Assets loaded via manifest in production (`Core/Assets.php` reads `manifest.json` once per request)

### PHP Backend

- **Namespace**: `BivoMedia\Classes\*` with PSR-4 autoloading (`includes/autoload.php`)
- **Pattern**: Models (DB queries) → Services (business logic) → Controllers/REST endpoints
- **Key classes**:
  - `Core/Activator.php` — Install on activation (and on first request after a version change): runs `Database/DBMigrator`, sets defaults, schedules the size backfill
  - `Core/Assets.php` — Vite bundle loading (dev server or manifest) and the `type="module"` tag rewrite; every screen enqueues through it
  - `Core/Menu.php` — Admin page and its JS config
  - `Core/PostFolderIntegration.php` — Folder column + filter on every native list table (media, posts, pages, CPTs), one instance per type
  - `Core/MediaLibraryIntegration.php` — Registrar only: builds the Media Library collaborators (`SidebarAssets`, `AttachmentQueryFilters`, `MediaLifecycle`, `AttachmentActions`, one shared `Services/MediaCounts`) and adds their hooks in a fixed order
  - `Controllers/Rest/` — The `bivomedia/v1` REST routes: `RestController` (shared permissions, request parsing, tree response) and one controller per area (folders, alt text, media replace); Pro's `Features/Tags/TagController` extends `RestController` for the tag routes
  - `Controllers/AdminAjaxHandler.php` — AJAX route dispatcher (14 routes; Pro adds its own through `bivomedia/ajax_routes`)
  - `Providers/BaseProvider.php` — Extension system for Pro features

### Database (4 Custom Tables)

- `wp_bivomedia_folders` — Hierarchical folders (parent_id)
- `wp_bivomedia_folder_items` — Links folders to objects (media/post/page)
- `wp_bivomedia_media_redirects` — Old upload path ⇒ attachment, for 301ing moved files
- `wp_bivomedia_operations` — Append-only log of bulk/destructive media operations, with undo payloads (`summary` for the list, `payload` only for undo)

Schema changes: each table has a migrator in `Database/Migrations/` whose `migrate()` creates the table with `dbDelta()` when it is missing. Unreleased, so none alters an existing table yet; a change after release adds an idempotent check (`DESC` / `SHOW INDEX`) for existing tables in that migrator. `Database/DBMigrator::run()` calls them all; it runs on activation, and on `admin_init` for `activate_plugins` users (5-minute transient lock) when the `bivomedia_db_version` option is behind `BIVOMEDIA_DB_VERSION`. To change a table: edit its CREATE TABLE, add the check for existing tables, bump `BIVOMEDIA_DB_VERSION`. Pro mirrors this with its own `Database/` classes, `BIVOMEDIA_PRO_DB_VERSION` and `bivomedia_pro_db_version`.

### Media Library Integration Quirks

- WP's `ajax_query_attachments_args` filter receives `$query` **after** WP strips unknown keys via `array_intersect_key()`. The plugin reads custom params from `$_REQUEST['query']` directly instead.
- WP's Backbone media grid renders asynchronously — DOM elements may not exist when Vue mounts. The plugin uses retry loops and MutationObservers.
- Upload-to-folder works by intercepting `XMLHttpRequest.prototype.open/send` to inject `bivomedia_folder_id` into `async-upload.php` FormData. Do NOT patch `wp.Uploader.prototype` — it breaks WP's native upload UI.
- WP delete/trash uses `jQuery.ajax` (not `wp.media.ajax.send`), so the plugin listens via `jQuery(document).ajaxComplete`.
- PHP returns `id`/`parent_id` as strings from the database. Always use `parseInt()` or `safeInt()` when comparing in JS.

## Conventions

- **Vue**: Options API only (no Composition API, no `<script setup>`). No Pinia.
- **Media Library app**: Shared constants in `constants.js`, shared utilities in `utils.js` (`restRequest`/`proRequest` for every network call). Import from these instead of duplicating. Modals get Escape, focus on open, a Tab trap and focus return from `src/shared/closeOnEscape.js` (Pro's admin drawers use it too); the template puts `ref="dialog"`, `role="dialog"`, `aria-modal` and `:aria-labelledby="dialogTitleId"` on `.bivomedia-modal` and `:id="dialogTitleId"` on its heading. The sidebar `App.vue` keeps the template, `data()`, shared computeds, watchers, lifecycle hooks and core navigation; each concern's methods live in a mixin under `mixins/sidebar/` (layout, gridBridge, uploads, dragDrop, folderTree, folderActions, folderLocks, folderShare, tagsAndViews, keyboardShortcuts). Those mixins take no lifecycle hooks or watchers (setup order stays in `mounted()`), and a name must be defined only once — Vue lets the component silently override a mixin. `npm run build` stops on a repeat (`docs/check-sidebar-mixins.mjs`).
- **Admin app**: `api.js` is the only AJAX transport (`ajaxRequest` raw envelope for the stores, `adminRequest` unwrapped for pages). Settings-style pages share dirty tracking and leave guards through `mixins/unsavedChanges.js`.
- **Folder CRUD** lives in `Services/FolderService.php`, including the `bivomedia/can_manage_folder` permission check; REST handlers only translate its result to a response.
- **Stylesheets**: each app keeps its SCSS in a `scss/` folder beside its entry JS (`src/admin/scss/`, `src/media-library/scss/`, `src/public/scss/`). A file imported by JS, a Vue `<style src>` or a Vite input is an entry and has no underscore; a file reached only through `@use` is a partial and starts with `_`. Entries are a short header plus an ordered `@use` list, tokens first (CSS custom properties in `_tokens.scss`, not Sass variables). Page stylesheets go in `pages/`, component ones in `components/`. The Media Library entry loads `base/` (layout) before `theme/` (look), one partial per component in each, with `theme/_a11y.scss` last so focus and reduced-motion states win. Cascade order is load order, so after moving rules, diff the built CSS rule by rule against a build of `HEAD` (`assets/` is gitignored).
- **Folder colors**: Use `FOLDER_COLORS` from `constants.js` — never hardcode the color array.
- **Timing/storage keys**: Use `TIMING` and `STORAGE_KEYS` from `constants.js`.
- **State passing**: Media Library app uses `provide/inject` for centralized state (expand state, drag handlers, inline rename).
- **JS config globals**: `window.BivoMediaConfig` (admin), `window.BivoMediaML` (media library) — set via `wp_localize_script`.
- **JS strings**: every user-facing string goes through `$t('Text', ...args)` / `$_n('%s item', '%s items', n, ...args)` from `src/shared/i18n.js` (global in Vue templates and `this.$t` in components; import it in plain modules), with a literal string on one line and no text domain. Placeholders are `%s`, `%d`, `%1$s` (and `%%`), filled from the extra arguments; `$_n` fills them with `n` unless args are given (pass a formatted count there). A whole sentence per string — no gluing translated fragments — and markup only through `v-html` with plugin-owned values. Put a `/* translators: … */` (or `<!-- translators: … -->`) comment on the line above the call or above the tag whose attribute holds it. `npm run i18n` collects the strings into `includes/Classes/Services/TransStrings.php` (Pro runs the same `docs/generate-trans-strings.mjs` with its own root and text domain), which `Assets` prints as `window.BivoMediaI18n`; `build.sh` runs it before the POT refresh. Never edit TransStrings.php by hand. The public lightbox is the exception: its few strings come from `GalleryService::addLightboxStrings()`, so a visitor's page does not carry the admin map.
- **Free/Pro minimum versions**: `BIVOMEDIA_MIN_PRO_VERSION` (`bivomedia.php`) and `BIVOMEDIA_PRO_MIN_CORE_VERSION` (`bivomedia-pro.php`). Raise the first when a Free change breaks an older Pro, the second when Pro needs something newer in Free. Pro checks both on `plugins_loaded` and stays off with an admin notice on a mismatch; Pro's `build.sh` refuses to zip against a free plugin that fails either.
- **Pro's admin contract**: `window.BivoMediaApp` (`src/admin/main.js`: `app`, `router`, `store`, `lib.vue`, `lib.api` and api.js's exports) plus the app-wide `$t`, `$_n`, `$message` and `$config`, and the router's upgrade route names (`CleanupUpgrade`, `UsageUpgrade`, `PermissionsUpgrade`, which Pro removes before adding its pages), are what Pro's separately built bundle runs against. Adding to it is free; renaming or removing anything, or changing what it takes, bumps `BIVOMEDIA_MODULE_API` (`bivomedia.php`, note what the new number means) and Pro's `BIVOMEDIA_PRO_MIN_MODULE_API` once Pro is rebuilt for it. Pro counts a missing or lower module API as "free plugin too old".
- **Pro-only features keep no code here.** Tags (tables, model, service, REST routes, query filters) live in Pro's `Features/Tags/`; the free plugin exposes hooks for them (`bivomedia/media_library_scope_sql`, `trashed_membership`, `membership_restored`, `object_memberships_removed`, `dashboard_stats`, `gallery_tags_enabled`, `gallery_item_tags`) and reports `tagsEnabled`, `smartFoldersEnabled` and `folderSorts` off until Pro fills them in through `bivomedia/media_library_config`. A free-side `isPro` check may only open an upgrade prompt for a feature whose work happens in Pro, never switch off code that works on its own (WordPress.org Guideline 5).
- **Hooks**: 21 action hooks (`bivomedia/folder_created`, etc.) and 44 filter hooks (`bivomedia/media_library_query`, etc.) for extensibility, each marked with an `@action`/`@filter` docblock at its call site — count them with `grep -rho "@action bivomedia/[a-z_]*" includes/ | sort -u`. Pro adds its own (run the same grep in `../bivomedia-pro/includes/`); `docs/HOOKS.md` lists both, regenerated by `php docs/generate-hooks.php > docs/HOOKS.md`.
