<?php

namespace BivoMedia\Classes\Services\Migration;

if (!defined('ABSPATH')) exit;

use BivoMedia\Classes\Models\AttachmentModel;

/**
 * Cross-site object matching for JSON import. Never matches by filename
 * alone; an ambiguous match is reported unresolved, not guessed.
 */
class AttachmentMatcher
{
    /**
     * @param array<int, array{path?: string, filename?: string, mime?: string, size?: int, id_hint?: int}> $items
     * @return array{ids: int[], unresolved: int}
     */
    public static function matchMediaItems(array $items): array
    {
        return self::matchMediaItemLists([$items])[0];
    }

    /**
     * matchMediaItems() for one list per folder, in one batched lookup.
     *
     * @param array<array-key, array> $lists Each a list of export items.
     * @return array<array-key, array{ids: int[], unresolved: int}> Keyed as $lists.
     */
    public static function matchMediaItemLists(array $lists): array
    {
        $model = new AttachmentModel();
        $paths = [];

        foreach ($lists as $key => $items) {
            $lists[$key] = array_map(static fn($item) => is_array($item) ? $item : [], (array) $items);
            foreach ($lists[$key] as $item) {
                $paths[] = (string) ($item['path'] ?? '');
            }
        }

        // Items this misses fall back to the filename search.
        $by_path = $model->idsByAttachedFile($paths);

        $path_ids = [];
        $missed_names = [];
        foreach ($lists as $key => $items) {
            foreach ($items as $i => $item) {
                $path = (string) ($item['path'] ?? '');
                $id   = $path !== '' ? ($by_path[AttachmentModel::matchKey($path)] ?? 0) : 0;

                if ($id) {
                    $path_ids[$key][$i] = $id;
                } else {
                    $missed_names[] = (string) ($item['filename'] ?? '');
                }
            }
        }

        // One pass, not a LIKE per name, which rescans every path and can't
        // match a composed "é" to a decomposed one.
        $by_name = $missed_names ? $model->attachmentsByBasename($missed_names) : [];

        $results = [];
        foreach ($lists as $key => $items) {
            $ids = [];
            $unresolved = 0;

            foreach ($items as $i => $item) {
                $id = $path_ids[$key][$i] ?? self::matchByFilename($item, $by_name);

                if ($id) {
                    $ids[] = $id;
                } else {
                    $unresolved++;
                }
            }

            $results[$key] = ['ids' => $ids, 'unresolved' => $unresolved];
        }

        return $results;
    }

    /**
     * @param array<string, object[]> $byName From AttachmentModel::attachmentsByBasename().
     */
    private static function matchByFilename(array $item, array $byName): int
    {
        $filename = isset($item['filename']) ? (string) $item['filename'] : '';
        if ($filename === '') {
            return 0;
        }

        $mime = isset($item['mime']) ? (string) $item['mime'] : '';
        $size = isset($item['size']) ? (int) $item['size'] : 0;

        // Mime and byte size narrow the candidates; only a single survivor counts.
        $candidates = $byName[AttachmentModel::matchKey($filename)] ?? [];

        $matches = [];
        foreach ($candidates as $candidate) {
            if ($mime !== '' && (string) $candidate->mime !== $mime) {
                continue;
            }

            if ($size > 0) {
                $real_path = self::absolutePath((string) $candidate->path);
                if ($real_path === '' || !file_exists($real_path) || (int) filesize($real_path) !== $size) {
                    continue;
                }
            }

            $matches[] = (int) $candidate->post_id;
        }

        return count($matches) === 1 ? $matches[0] : 0;
    }

    /**
     * @param array<int, array{slug?: string, id_hint?: int}> $items
     * @return array{ids: int[], unresolved: int}
     */
    public static function matchPostItems(array $items, string $postType): array
    {
        $slugs = array_map(
            static fn($item) => is_array($item) && isset($item['slug']) ? sanitize_title((string) $item['slug']) : '',
            $items
        );
        $by_slug = (new AttachmentModel())->idsBySlug($slugs, $postType);

        $ids = [];
        $unresolved = 0;

        foreach ($slugs as $slug) {
            $matches = $slug !== '' ? ($by_slug[mb_strtolower($slug)] ?? []) : [];

            if (count($matches) === 1) {
                $ids[] = (int) $matches[0];
            } else {
                $unresolved++;
            }
        }

        return ['ids' => $ids, 'unresolved' => $unresolved];
    }

    private static function absolutePath(string $relative): string
    {
        if ($relative === '') {
            return '';
        }

        return trailingslashit(wp_get_upload_dir()['basedir']) . $relative;
    }
}
