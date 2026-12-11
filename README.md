# BivoMedia

Folders for the WordPress Media Library, posts and pages.

`readme.txt` is the WordPress.org readme. This file is for developers.

## Requirements

- PHP 8.0+ and WordPress 6.3+
- Node.js and npm
- WP-CLI, for regenerating the POT file during a release
- `rsync` and `zip` (both ship with macOS)

## Setup

```bash
npm install
```

## Development

```bash
npm run dev          # Vite dev server on localhost:5173
npm run build        # assets → assets/
```

For dev mode, add `define('BIVOMEDIA_DEV', true);` to `wp-config.php` so the
plugin loads scripts from the Vite dev server instead of `assets/`.

`assets/` is build output and is not committed.

## Release build

`build.sh` turns the working tree into an installable zip.

```bash
bash build.sh               # interactive: asks what to do
bash build.sh --node-build  # full release
```

| Flag | What it does |
|---|---|
| `--node-build` | Builds the assets first (`npm run build`). Runs `npm ci` if `node_modules` is missing. |
| `--skip-i18n` | Skips regenerating `languages/bivomedia.pot`. |

The output is `builds/bivomedia.zip`, with `bivomedia/` inside. The folder
inside keeps the plugin slug, so WordPress installs it to the right place
whatever the zip is called.

### What the script does

1. **Checks versions.** The plugin header, `BIVOMEDIA_VERSION` and the
   `Stable tag` in `readme.txt` must match. If they don't, the build stops.
2. **Refreshes translations.** Regenerates `languages/bivomedia.pot` from the
   PHP files with `wp i18n make-pot`. The Vue apps get their strings from PHP,
   so JavaScript is skipped.
3. **Builds assets** when `--node-build` is passed.
4. **Stages the plugin** in `builds/`, copying everything except what
   `.distignore` lists. `.distignore` is the only list of what ships, so a new
   development-only file or folder belongs there.
5. **Checks the staged copy.** Required files are present, every file in
   `assets/manifest.json` exists, there is no dev-server code
   (`Core/DevServer.php` is excluded), and every PHP file passes `php -l`.
6. **Adds `index.php` guards** to asset folders that have no PHP file.
7. **Zips it** and removes the staged folder.

Only the POT file and `assets/` change in the working tree; everything else
happens in the staged copy.

### Releasing a new version

1. Bump the version in three places: the `Version:` header, the `define()` for
   `BIVOMEDIA_VERSION`, and `Stable tag` in `readme.txt`. Add a changelog entry
   to `readme.txt`.
2. Run `bash build.sh --node-build`.
3. Fix any warnings the POT step prints, and commit the updated POT file.
4. Test the zip on a clean site before publishing.
