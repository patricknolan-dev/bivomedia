import { defineConfig } from 'vite';
import vue from '@vitejs/plugin-vue';
import path from 'path';
import fs from 'fs';

// Built files keep stable names; WordPress cache-busts them with ?ver=.
const VERSION = fs.readFileSync(path.resolve(__dirname, 'bivomedia.php'), 'utf8')
    .match(/define\('BIVOMEDIA_VERSION',\s*'([^']+)'\)/)[1];

// Relative imports carry the same ?ver= WordPress enqueues with, so a module
// reached both ways is one URL and is evaluated once.
function versionImports(version) {
    return {
        name: 'bivomedia-version-imports',
        apply: 'build',
        enforce: 'post',
        // After Vite fills each chunk's preload list; a versioned specifier
        // would no longer match the file and leave the list empty.
        generateBundle: {
            order: 'post',
            handler(_, bundle) {
                let versionedCss = false;
                let helperFixed = false;

                for (const file of Object.values(bundle)) {
                    if (file.type !== 'chunk') {
                        continue;
                    }

                    file.code = file.code.replace(
                        /(["'])(\.{1,2}\/(?:[\w-]+\/)*[\w-]+\.(?:js|css))\1/g,
                        (match, quote, specifier) => {
                            versionedCss ||= specifier.endsWith('.css');
                            return `${quote}${specifier}?ver=${version}${quote}`;
                        }
                    );

                    // Vite's preload helper checks endsWith(".css"), which ?ver
                    // defeats, so the sheet would load as a module and fail.
                    file.code = file.code.replace(/([\w$]+)\.endsWith\((["'])\.css\2\)/g, (match, name) => {
                        helperFixed = true;
                        return `/\\.css(\\?|$)/.test(${name})`;
                    });
                }

                if (versionedCss && !helperFixed) {
                    this.error('bivomedia-version-imports: lazy CSS is versioned but Vite\'s preload helper was not found to patch.');
                }
            },
        },
    };
}

// Element Plus has no RTL stylesheet, so its physical sides become logical
// ones. Skipped: centring at 50%, rotated shapes, and popper placement, which
// floating-ui computes physically.
const SIDE = { left: 'start', right: 'end' };
const CORNER = { top: 'start', bottom: 'end' };

function physicalToLogical(prop, value) {
    let m;
    if ((m = prop.match(/^(margin|padding|border)-(left|right)(-(?:width|style|color))?$/))) {
        return [[`${m[1]}-inline-${SIDE[m[2]]}${m[3] || ''}`, value]];
    }
    if ((m = prop.match(/^border-(top|bottom)-(left|right)-radius$/))) {
        return [[`border-${CORNER[m[1]]}-${SIDE[m[2]]}-radius`, value]];
    }
    if ((prop === 'left' || prop === 'right') && !value.includes('50%')) {
        return [[`inset-inline-${SIDE[prop]}`, value]];
    }
    if ((prop === 'text-align' || prop === 'float') && SIDE[value]) {
        return [[prop, prop === 'float' ? `inline-${SIDE[value]}` : SIDE[value]]];
    }

    const parts = value.split(/\s+(?![^(]*\))/);
    if ((prop === 'margin' || prop === 'padding') && parts.length === 4 && parts[1] !== parts[3]) {
        return [[`${prop}-block`, parts[0] === parts[2] ? parts[0] : `${parts[0]} ${parts[2]}`], [`${prop}-inline`, `${parts[3]} ${parts[1]}`]];
    }
    if (prop === 'border-radius' && !value.includes('/') && parts.length > 1) {
        const [tl, tr = tl, br = tl, bl = tr] = parts;
        if (tl !== tr || bl !== br) {
            return [['border-start-start-radius', tl], ['border-start-end-radius', tr], ['border-end-end-radius', br], ['border-end-start-radius', bl]];
        }
    }
    return null;
}

function elementPlusRtl() {
    return {
        postcssPlugin: 'bivomedia-element-plus-rtl',
        Once(root) {
            if (!/node_modules\/element-plus\//.test(root.source?.input?.file || '')) {
                return;
            }
            root.walkRules((rule) => {
                if (rule.selector.includes('data-popper-placement') || rule.parent?.name?.endsWith('keyframes')) {
                    return;
                }
                if (rule.some((d) => d.prop === 'transform' && d.value.includes('rotate'))) {
                    return;
                }
                rule.walkDecls((decl) => {
                    const logical = physicalToLogical(decl.prop, decl.value);
                    if (!logical) {
                        return;
                    }
                    for (const [prop, value] of logical) {
                        decl.cloneBefore({ prop, value });
                    }
                    decl.remove();
                });
            });
        },
    };
}

// Every emitted file is kebab-case, including split chunks named after a
// source file or library internal.
const kebab = (name) => name
    .replace(/\.[a-z]+$/i, '')
    .replace(/\.esm-bundler$/, '')
    .replace(/([a-z0-9])([A-Z])/g, '$1-$2')
    .replace(/[^a-zA-Z0-9]+/g, '-')
    .replace(/^-+|-+$/g, '')
    .toLowerCase();

// Packages that name a chunk whenever they are in it: helpers such as lodash
// outnumber Element Plus in module count but not in size.
const ANCHOR_PACKAGES = ['element-plus', '@element-plus/icons-vue', '@vue/runtime-core', '@vue/reactivity'];

// A chunk made only of dependencies is named after its anchor package, else the most common one.
function vendorName(moduleIds) {
    const counts = {};

    for (const id of moduleIds) {
        const match = id.match(/node_modules\/((?:@[^/]+\/)?[^/]+)/);
        if (!match && !id.startsWith('\0')) {
            return null;
        }
        if (match) {
            counts[match[1]] = (counts[match[1]] || 0) + 1;
        }
    }

    const top = ANCHOR_PACKAGES.find((pkg) => counts[pkg])
        || Object.keys(counts).sort((a, b) => counts[b] - counts[a])[0];

    return top ? kebab(top) : null;
}

const chunkName = (chunk) => (!chunk.isEntry && !chunk.isDynamicEntry && vendorName(chunk.moduleIds)) || kebab(chunk.name);

export default defineConfig({
    // Relative, so lazy chunks resolve from assets/, not the site root.
    base: './',
    plugins: [vue(), versionImports(VERSION)],
    css: {
        postcss: { plugins: [elementPlusRtl()] },
    },
    resolve: {
        alias: {
            '@': path.resolve(__dirname, 'src/admin'),
            '@ml': path.resolve(__dirname, 'src/media-library'),
            '@shared': path.resolve(__dirname, 'src/shared'),
        },
    },
    build: {
        outDir: 'assets',
        manifest: 'manifest.json',
        rollupOptions: {
            input: {
                admin: 'src/admin/main.js',
                'media-library': 'src/media-library/main.js',
                'media-modal': 'src/media-library/media-modal.js',
                'attachment-actions': 'src/media-library/attachment-actions.js',
                // Not "gallery": the lazy Gallery admin page's chunk is named that.
                'public-gallery': 'src/public/scss/gallery.scss',
                lightbox: 'src/public/lightbox.js',
                'gallery-filters': 'src/public/gallery-filters.js',
            },
            output: {
                entryFileNames: (chunk) => `js/${chunkName(chunk)}.js`,
                chunkFileNames: (chunk) => `js/${chunkName(chunk)}.js`,
                assetFileNames: (assetInfo) => {
                    const name = assetInfo.names?.[0] || assetInfo.name || '';
                    const ext = path.extname(name).slice(1);

                    if (ext === 'css') {
                        return `css/${kebab(name)}[extname]`;
                    }

                    return `assets/${kebab(name)}[extname]`;
                },
            },
        },
    },
    server: {
        port: 5173,
        strictPort: true,
        cors: true,
    },
});
