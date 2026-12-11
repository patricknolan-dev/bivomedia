#!/bin/bash

# Release build for BivoMedia.
#
# Usage:
#   bash build.sh               # interactive
#   bash build.sh --node-build  # full release
#
# Flags:
#   --node-build  build the assets first (`npm run build`)
#   --skip-i18n   skip the POT refresh (on by default)
#
# Requires: node/npm, php, rsync, zip, and WP-CLI unless --skip-i18n.
#
# .distignore is the single source of truth for what ships. The package is
# staged under builds/, checked there and zipped as builds/bivomedia.zip with
# bivomedia/ inside, so WordPress installs into the right folder whatever the
# zip is called. The working tree is never changed, apart from the POT refresh
# and the asset build.
#
# No RTL step: the stylesheets use logical properties, and Element Plus is made
# logical at build time (vite.config.js). No Composer step: includes/autoload.php
# is the autoloader.

set -o pipefail

cd "$(dirname "${BASH_SOURCE[0]}")" || exit 1
FREE_DIR=$(pwd)
BUILD_DIR="$FREE_DIR/builds"

fail() {
  echo -e "\nError: $*" >&2
  exit 1
}

# Echo a plugin's version from its "Version:" header, or nothing.
get_plugin_version() {
  [ -f "$1" ] || return 0
  grep -m1 -E "^[[:space:]]*\*?[[:space:]]*Version:" "$1" \
    | sed -E "s/.*Version:[[:space:]]*([^[:space:]]+).*/\\1/"
}

# The header, the version constant and readme.txt's Stable tag must agree:
# assets are cache-busted with the constant, and wp.org serves the Stable tag.
# Args: plugin_dir main_file constant_name
check_versions() {
  local dir="$1" main="$2" constant="$3"
  local header defined stable

  header=$(get_plugin_version "$dir/$main")
  defined=$(grep -m1 "define('$constant'" "$dir/$main" | sed -E "s/.*'$constant',[[:space:]]*'([^']+)'.*/\\1/")
  stable=$(grep -m1 -E "^Stable tag:" "$dir/readme.txt" | sed -E "s/^Stable tag:[[:space:]]*//" | tr -d '\r')

  [ -n "$header" ] || fail "no Version: header in $dir/$main"
  if [ "$header" != "$defined" ] || [ "$header" != "$stable" ]; then
    fail "version mismatch in $(basename "$dir"): header $header, $constant ${defined:-missing}, Stable tag ${stable:-missing}"
  fi
}

# Regenerate a plugin's POT with WP-CLI. Reads PHP only: the JS apps' strings
# reach it through the generated TransStrings classes, so JS is skipped. No
# WordPress site is needed.
# Args: text_domain plugin_dir exclude_list
extract_pot() {
  local domain="$1" dir="$2" exclude="$3"
  local wp_bin
  wp_bin=$(command -v wp) || fail "WP-CLI (wp) is required to regenerate POT files. Install it or pass --skip-i18n."

  local pot="$dir/languages/$domain.pot"
  local previous
  previous=$(mktemp)
  [ -f "$pot" ] && cp "$pot" "$previous"

  echo -e "\nRegenerating $domain.pot\n"
  php -d memory_limit=1024M "$wp_bin" i18n make-pot "$dir" "$pot" \
    --domain="$domain" --exclude="$exclude" --skip-js 2>&1 | grep -vE '^(Notice|Deprecated): '
  [ "${PIPESTATUS[0]}" -eq 0 ] || { rm -f "$previous"; fail "POT extraction failed for $domain"; }

  # make-pot stamps POT-Creation-Date on every run. When nothing else changed,
  # keep the old file so a build does not leave a date-only diff behind.
  if [ -s "$previous" ] && diff -q <(grep -v '^"POT-Creation-Date:' "$previous") <(grep -v '^"POT-Creation-Date:' "$pot") > /dev/null; then
    cp "$previous" "$pot"
    echo "$domain.pot: strings unchanged, kept as is."
  fi
  rm -f "$previous"
}

# Add a "Silence is golden" index.php to every directory under $1 that has no
# PHP file of its own.
create_index_files() {
  find "$1" -type d | while read -r subdir; do
    if [ -z "$(find "$subdir" -maxdepth 1 -type f -name '*.php' -print -quit)" ]; then
      printf '%s\n' '<?php' '// Silence is golden.' > "$subdir/index.php"
    fi
  done
}

# Every file the free manifest points at must be in the package.
check_manifest() {
  node -e '
    const fs = require("fs"), path = require("path");
    const root = process.argv[1];
    const manifest = JSON.parse(fs.readFileSync(path.join(root, "assets/manifest.json"), "utf8"));
    const missing = new Set();
    for (const entry of Object.values(manifest)) {
      for (const file of [entry.file, ...(entry.css || []), ...(entry.assets || [])]) {
        if (file && !fs.existsSync(path.join(root, "assets", file))) missing.add(file);
      }
    }
    if (missing.size) {
      console.error("Missing from assets/: " + [...missing].join(", "));
      process.exit(1);
    }
  ' "$1" || fail "the manifest names files the package does not have"
}

# Stage a plugin, check it and zip it.
# Args: source_dir slug zip_basename required_file...
stage_and_zip() {
  local source_dir="$1" slug="$2" zip_basename="$3"
  shift 3
  local dest="$BUILD_DIR/$slug"

  echo -e "\nStaging $slug\n"
  rm -rf "$dest"
  mkdir -p "$dest"
  rsync -a --exclude-from="$source_dir/.distignore" "$source_dir/" "$dest/" \
    || fail "copying $slug failed"

  # Never ship: source maps, macOS metadata, folders .distignore emptied.
  find "$dest" -type f \( -name '*.map' -o -name '.DS_Store' \) -delete
  find "$dest" -type d -empty -delete

  local required
  for required in "$@"; do
    [ -e "$dest/$required" ] || fail "$slug is missing $required. Run with --node-build."
  done

  [ -f "$dest/assets/manifest.json" ] && check_manifest "$dest"

  # Dev-server code stays out of a release (see Core/DevServer.php).
  if grep -rIlq "localhost:5173" "$dest"; then
    fail "$slug contains dev-server code: $(grep -rIl 'localhost:5173' "$dest" | sed "s#$dest/##" | tr '\n' ' ')"
  fi

  local lint_errors
  lint_errors=$(find "$dest" -name '*.php' -exec php -l {} \; 2>&1 | grep -v '^No syntax errors detected')
  [ -z "$lint_errors" ] || fail "PHP lint failed in $slug:\n$lint_errors"

  [ -d "$dest/assets" ] && create_index_files "$dest/assets"

  rm -f "$BUILD_DIR/$zip_basename.zip"
  (cd "$BUILD_DIR" && zip -rq "$zip_basename.zip" "$slug") || fail "zipping $slug failed"
  rm -rf "$dest"

  local files size
  files=$(zipinfo -1 "$BUILD_DIR/$zip_basename.zip" | grep -cv '/$')
  size=$(du -h "$BUILD_DIR/$zip_basename.zip" | cut -f1 | tr -d ' ')
  echo "builds/$zip_basename.zip is ready ($files files, $size, contains $slug/)."
}

npm_install_if_missing() {
  if [ ! -d "$1/node_modules" ]; then
    echo "node_modules not found in $1. Running npm ci..."
    (cd "$1" && npm ci) || fail "npm ci failed in $1"
  fi
}

nodeBuild=false
refreshI18n=true

for arg in "$@"; do
  case "$arg" in
    --node-build) nodeBuild=true ;;
    --skip-i18n) refreshI18n=false ;;
    *) fail "unknown flag: $arg" ;;
  esac
done

# Interactive mode: ask when no flags are passed.
if [ $# -eq 0 ]; then
  echo -e "\n=== BivoMedia Build ===\n"
  read -r -p "  Build assets (node build)? [Y/n] " _res
  [[ ! "$_res" =~ ^[Nn]$ ]] && nodeBuild=true

  read -r -p "  Refresh POT files? [Y/n] " _res
  [[ "$_res" =~ ^[Nn]$ ]] && refreshI18n=false
  echo ""
fi

for tool in node npm php rsync zip; do
  command -v "$tool" > /dev/null 2>&1 || fail "$tool is required"
done

check_versions "$FREE_DIR" bivomedia.php BIVOMEDIA_VERSION

# Translations come from source files only, so they run before the build.
# `npm run i18n` first turns the $t()/$_n() strings in src/ into the
# TransStrings class.
if "$refreshI18n"; then
  echo -e "\nCollecting JS strings into TransStrings\n"
  npm run i18n --silent || fail "JS string collection failed"
  extract_pot bivomedia "$FREE_DIR" "node_modules,assets,src,builds,svn,docs,dev-works"
fi

if "$nodeBuild"; then
  npm_install_if_missing "$FREE_DIR"

  # Vite empties assets/ first, so nothing stale survives.
  echo -e "\nBuilding BivoMedia assets\n"
  npm run build || fail "asset build failed"
fi

mkdir -p "$BUILD_DIR"

stage_and_zip "$FREE_DIR" bivomedia bivomedia \
  bivomedia.php readme.txt uninstall.php includes/autoload.php \
  assets/manifest.json assets/THIRD-PARTY-LICENSES.txt

echo -e "\nbuilds/bivomedia.zip is ready.\n"
exit 0
