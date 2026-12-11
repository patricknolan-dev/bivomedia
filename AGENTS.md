# AGENTS.md

This file provides guidance to Codex (Codex.ai/code) when working with code in this repository.

## Working Rules

These constrain *how* work happens here, not just what the code looks like.

- **Never connect Remote Control.** Don't initiate it, don't suggest it, and don't route work through Remote Control sessions on other machines. Work stays local to the session.
- **No browser automation.** Don't verify with Chrome, the Claude-in-Chrome extension, or Playwright. This is a standing preference, not a capability gap.
- **Verify without a browser instead.** `npm run build` for the Vue bundles, `php -l` for PHP, phpcs and Plugin Check for scanner findings (reproduce a report locally before fixing it), and Node harnesses over the built bundle for component logic. For SQL, generate the real query with a `$wpdb` stub that interpolates placeholders, then run that exact SQL through `wp db query` — use a `SELECT … FROM (SELECT … ) AS wp_postmeta` derived table for fixtures so nothing is written.
- **Don't install packages to enable testing.** Work with what's here.
- **Say what was and wasn't verified.** A clean build is not proof a UI looks right; if something could only be checked by eye, say so rather than implying it was.

## Build & Dev Commands

```bash
npm run build          # Production build → assets/js/ (uses Vite)
npm run dev            # Vite dev server on localhost:5173
```

For dev mode, add `define('BIVOMEDIA_DEV', true);` to `wp-config.php` so assets load from Vite dev server instead of built files.

No test framework is configured yet.

## Architecture

BivoMedia is a WordPress plugin with two separate Vue 3 frontends sharing one PHP backend.

### Two Vue Apps

1. **Media Library Sidebar** (`src/media-library/`) — Standalone Vue 3 app injected into WP's Media Library page (`upload.php`). No router, no Vuex. Creates `#bivomedia-ml-sidebar` on `<body>` and adds `.bivomedia-ml-active` class for layout CSS. Communicates via **REST API** (`/wp-json/bivomedia/v1/`).

2. **Admin Dashboard** (`src/admin/`) — Full Vue 3 app with Vue Router (hash mode), Vuex store, and Element Plus UI. Mounts to `#bivomedia_app` rendered by `includes/views/admin/app.php`. Communicates via **Admin AJAX** (`wp_ajax_bivomedia_admin_ajax` with `route` parameter).

### Vite Build

- Entry points: `src/admin/main.js` and `src/media-library/main.js`
- Output: `assets/js/` with `manifest.json`
- Aliases: `@/` → `src/admin/`, `@ml/` → `src/media-library/`
- Assets loaded via manifest in production (`Menu.php` and `MediaLibraryIntegration.php` read `manifest.json`)

### PHP Backend

- **Namespace**: `BivoMedia\Classes\*` with PSR-4 autoloading (`includes/autoload.php`)
- **Pattern**: Models (DB queries) → Services (business logic) → Controllers/REST endpoints
- **Key classes**:
  - `Core/Activator.php` — Creates 4 database tables on activation via `dbDelta()`
  - `Core/Menu.php` — Admin pages, asset enqueuing
  - `Core/MediaLibraryIntegration.php` — WP media hooks, REST API registration, query filtering
  - `Controllers/AdminAjaxHandler.php` — AJAX route dispatcher (30+ routes)
  - `Providers/BaseProvider.php` — Extension system for Pro features

### Database (4 Custom Tables)

- `wp_bivomedia_folders` — Hierarchical folders (parent_id)
- `wp_bivomedia_folder_items` — Links folders to objects (media/post/page)
- `wp_bivomedia_tags` — Tag definitions
- `wp_bivomedia_tag_items` — Links tags to objects

### Media Library Integration Quirks

- WP's `ajax_query_attachments_args` filter receives `$query` **after** WP strips unknown keys via `array_intersect_key()`. The plugin reads custom params from `$_REQUEST['query']` directly instead.
- WP's Backbone media grid renders asynchronously — DOM elements may not exist when Vue mounts. The plugin uses retry loops and MutationObservers.
- Upload-to-folder works by intercepting `XMLHttpRequest.prototype.open/send` to inject `bivomedia_folder_id` into `async-upload.php` FormData. Do NOT patch `wp.Uploader.prototype` — it breaks WP's native upload UI.
- WP delete/trash uses `jQuery.ajax` (not `wp.media.ajax.send`), so the plugin listens via `jQuery(document).ajaxComplete`.
- PHP returns `id`/`parent_id` as strings from the database. Always use `parseInt()` or `safeInt()` when comparing in JS.

## Conventions

- **Vue**: Options API only (no Composition API, no `<script setup>`). No Pinia.
- **Media Library app**: Shared constants in `constants.js`, shared utilities in `utils.js`. Import from these instead of duplicating.
- **Folder colors**: Use `FOLDER_COLORS` from `constants.js` — never hardcode the color array.
- **Timing/storage keys**: Use `TIMING` and `STORAGE_KEYS` from `constants.js`.
- **State passing**: Media Library app uses `provide/inject` for centralized state (expand state, drag handlers, inline rename).
- **JS config globals**: `window.BivoMediaConfig` (admin), `window.BivoMediaML` (media library) — set via `wp_localize_script`.
- **Hooks**: 19 action hooks (`bivomedia/folder_created`, etc.) and 31 filter hooks (`bivomedia/media_library_query`, etc.) for extensibility.
