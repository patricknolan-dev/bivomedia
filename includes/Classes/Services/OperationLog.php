<?php

namespace BivoMedia\Classes\Services;

use BivoMedia\Classes\Core\PostTypeSupport;
use BivoMedia\Classes\Helpers\Helper;
use BivoMedia\Classes\Helpers\Result;
use BivoMedia\Classes\Models\FolderItemModel;
use BivoMedia\Classes\Models\FolderModel;
use BivoMedia\Classes\Models\OperationLogModel;

if (!defined('ABSPATH')) exit;

/**
 * Records destructive and bulk media operations in the database, so undo
 * survives reloads and sessions, and undoes the reversible ones.
 */
class OperationLog
{
    public const FOLDER_MOVE   = 'folder_move';
    public const MEDIA_DELETE  = 'media_delete';
    public const MEDIA_REPLACE = 'media_replace';
    public const FOLDER_DELETE = 'folder_delete';

    /**
     * Above this an operation is logged but not undoable (20,000 move records
     * is about 1 MB of JSON). Public for callers whose one item holds a list.
     */
    public const MAX_REVERSIBLE_ITEMS = 20000;

    /** Names listed before an entry falls back to "and N more". */
    private const MAX_NAMES = 3;

    /** Holds off the write-path prune between passes. */
    private const PRUNE_THROTTLE_KEY = 'bivomedia_operation_log_pruned';

    private OperationLogModel $model;

    public function __construct(?OperationLogModel $model = null)
    {
        $this->model = $model ?? new OperationLogModel();
    }

    /**
     * @param  string               $operation A class constant, or a slug a reverter is registered for.
     * @param  array<int, mixed>    $items     Undo data, one entry per affected object.
     * @param  array<string, mixed> $meta      object_type, reversible, and context
     *                                         (what History needs to name it).
     * @return int The log entry's ID, or 0 if it could not be written.
     */
    public function record(string $operation, array $items, array $meta = []): int
    {
        $count      = count($items);
        $reversible = ($meta['reversible'] ?? true) && $count > 0 && $count <= self::MAX_REVERSIBLE_ITEMS;
        $context    = (array) ($meta['context'] ?? []);

        $entry = [
            'operation'   => $operation,
            'object_type' => (string) ($meta['object_type'] ?? FolderItemModel::TYPE_MEDIA),
            'user_id'     => get_current_user_id(),
            'item_count'  => $count,
            'reversible'  => $reversible,
            'summary'     => (string) wp_json_encode($this->summarize($items, $context)),
            // Only revert() reads the items, and it refuses irreversible entries.
            'payload'     => (string) wp_json_encode($reversible
                ? ['items' => $items, 'context' => $context]
                : ['context' => $context]),
        ];

        /** @filter bivomedia/operation_log_entry Filters an operation log entry before it is written. Return an empty array to skip logging it. Params: (array $entry, array $items). */
        $entry = apply_filters('bivomedia/operation_log_entry', $entry, $items);

        if (empty($entry)) {
            return 0;
        }

        $id = $this->model->insert($entry);

        if ($id) {
            $this->maybePrune();

            /** @action bivomedia/operation_logged Fires after an operation is written to the log. Params: (int $log_id, string $operation, array $items). */
            do_action('bivomedia/operation_logged', $id, $operation, $items);
        }

        return $id;
    }

    /**
     * @return array{success: bool, message?: string, reverted?: int, total?: int}
     */
    public function revert(int $id): array
    {
        $entry = $this->model->get($id);

        if (!$entry) {
            return Result::fail(__('That operation is not in the log.', 'bivomedia'), 404);
        }

        if ($entry->status === OperationLogModel::STATUS_REVERTED) {
            return Result::fail(__('That operation has already been undone.', 'bivomedia'), 409);
        }

        if (!$entry->reversible) {
            return Result::fail(__('That operation cannot be undone.', 'bivomedia'));
        }

        $reverter = $this->reverterFor($entry->operation);

        if (!$reverter) {
            return Result::fail(__('Nothing knows how to undo that operation.', 'bivomedia'));
        }

        $items = $this->itemsOf($entry);

        if ($items === []) {
            return Result::fail(__('The log entry has nothing to undo.', 'bivomedia'));
        }

        // Claim before the work so two concurrent Undos can't both apply.
        if (!$this->model->markReverted($id)) {
            return Result::fail(__('That operation has already been undone.', 'bivomedia'), 409);
        }

        try {
            $reverted = (int) call_user_func($reverter, $items, $entry);
        } catch (\Throwable $e) {
            $this->model->releaseRevert($id);

            // The exception may name paths or SQL, so it goes to the hook only.
            /** @action bivomedia/operation_revert_failed Fires when a reverter throws. Params: (int $log_id, \Throwable $e). */
            do_action('bivomedia/operation_revert_failed', $id, $e);

            return Result::fail(__('The undo could not be completed. Nothing was changed.', 'bivomedia'), 500);
        }

        // Reverters skip what is gone; if nothing came back, keep the entry open.
        if ($reverted === 0) {
            $this->model->releaseRevert($id);

            return Result::fail(__('Nothing could be restored: what this operation changed is no longer there.', 'bivomedia'));
        }

        $total = count($items);

        // A partial undo may have skipped what a newer entry changed.
        if ($reverted >= $total) {
            $this->markSuperseded($entry);
        }

        /** @action bivomedia/operation_reverted Fires after an operation is undone. Params: (int $log_id, string $operation, int $reverted). */
        do_action('bivomedia/operation_reverted', $id, $entry->operation, $reverted);

        $result = Result::ok(['reverted' => $reverted, 'total' => $total]);

        if ($reverted < $total) {
            $result['message'] = sprintf(
                /* translators: 1: items restored, 2: items the operation touched */
                __('Restored %1$d of %2$d items; the rest are no longer there.', 'bivomedia'),
                $reverted,
                $total
            );
        }

        return $result;
    }

    public function prune(): void
    {
        /** @filter bivomedia/operation_log_retention_days How long operation log entries are kept. Default 90. */
        $days = (int) apply_filters('bivomedia/operation_log_retention_days', 90);

        /** @filter bivomedia/operation_log_max_entries Hard ceiling on log entries, whatever their age. Default 5000. */
        $max = (int) apply_filters('bivomedia/operation_log_max_entries', 5000);

        $pruned = $this->model->prune($days) + $this->model->trimTo($max);

        // Backups no remaining entry can restore are just disk.
        if ($pruned > 0) {
            MediaReplaceService::sweepBackups();
        }
    }

    /** Prune from the write path, at most once an hour. */
    private function maybePrune(): void
    {
        if (get_transient(self::PRUNE_THROTTLE_KEY)) {
            return;
        }

        set_transient(self::PRUNE_THROTTLE_KEY, 1, HOUR_IN_SECONDS);

        $this->prune();
    }

    /**
     * What the History list needs, kept apart from the undo payload. Moves
     * store ids (names would go stale on rename); deletions store names, since
     * their posts are gone.
     *
     * @param  array<int, mixed>    $items
     * @param  array<string, mixed> $context
     * @return array{ids: int[], names: string[], extra: int, context: array<string, mixed>}
     */
    private function summarize(array $items, array $context): array
    {
        $ids   = [];
        $names = [];

        foreach (array_slice($items, 0, self::MAX_NAMES) as $item) {
            if (is_array($item) && isset($item['title'])) {
                $name = (string) ($item['title'] !== '' ? $item['title'] : ($item['file'] ?? ''));

                if ($name !== '') {
                    $names[] = $name;
                }

                continue;
            }

            $id = (int) (is_array($item) ? ($item[0] ?? 0) : $item);

            if ($id > 0) {
                $ids[] = $id;
            }
        }

        return [
            'ids'     => $ids,
            'names'   => $names,
            'extra'   => max(0, count($items) - max(count($ids), count($names))),
            'context' => $context,
        ];
    }

    /**
     * A page of the History list, plus the total for the same filters.
     *
     * @param  array{operation?: string, status?: string, limit?: int, offset?: int} $args
     * @return array{items: array<int, array<string, mixed>>, total: int}
     */
    public function listForHistory(array $args): array
    {
        return ['items' => $this->listItems($this->model->recent($args)), 'total' => $this->model->count($args)];
    }

    /**
     * Newer undoable entries that undoing $id would also reverse. File changes
     * conflict on the attachment, folder moves on the objects moved.
     *
     * @return array<int, array<string, mixed>> In the History list's shape, oldest first.
     */
    public function laterConflicts(int $id): array
    {
        $entry = $this->model->get($id);

        if (!$entry || $entry->status !== OperationLogModel::STATUS_RECORDED || !$entry->reversible) {
            return [];
        }

        return $this->listItems(array_column($this->conflictsOf($entry), 'row'));
    }

    /**
     * @return array<int, array{row: object, whole: bool}> Oldest first; whole
     *         when $entry's undo reverses everything the row changed.
     */
    private function conflictsOf(object $entry): array
    {
        $touched = $this->touchedBy($entry);

        if ($touched === []) {
            return [];
        }

        $is_move   = $entry->operation === self::FOLDER_MOVE;
        $conflicts = [];

        foreach ($this->model->laterUndoable((int) $entry->id, (string) $entry->object_type, $is_move) as $row) {
            $theirs = $this->touchedBy($row);

            if (array_intersect_key($touched, $theirs) !== []) {
                $conflicts[] = ['row' => $row, 'whole' => array_diff_key($theirs, $touched) === []];
            }
        }

        return $conflicts;
    }

    /**
     * Mark undone the newer entries an undo fully reversed. One that also
     * changed other things keeps its Undo.
     */
    private function markSuperseded(object $entry): void
    {
        foreach ($this->conflictsOf($entry) as $conflict) {
            if ($conflict['whole']) {
                $this->model->markReverted((int) $conflict['row']->id);
            }
        }
    }

    /**
     * What an entry changed, as keys: the attachment for a file change, or
     * each object for a move.
     *
     * @return array<string, true>
     */
    private function touchedBy(object $entry): array
    {
        $payload = json_decode((string) ($entry->payload ?? ''), true);

        if (!is_array($payload)) {
            return [];
        }

        if ($entry->operation === self::FOLDER_MOVE) {
            $keys = [];

            foreach ((array) ($payload['items'] ?? []) as $item) {
                $object_id = (int) (is_array($item) ? ($item[0] ?? 0) : 0);

                if ($object_id > 0) {
                    $keys['object:' . $object_id] = true;
                }
            }

            return $keys;
        }

        $attachment_id = (int) ($payload['context']['attachment_id'] ?? 0);

        return $attachment_id > 0 ? ['file:' . $attachment_id => true] : [];
    }

    /**
     * @param  object[] $rows
     * @return array<int, array<string, mixed>>
     */
    private function listItems(array $rows): array
    {
        $items = [];

        // Also primes the user cache get_userdata() reads below.
        $described = $this->describeAll($rows);

        foreach ($rows as $row) {
            $user  = $row->user_id ? get_userdata((int) $row->user_id) : null;
            $about = $described[(int) $row->id];

            $items[] = [
                'names'       => $about['names'],
                'extraNames'  => $about['extra'],
                'target'      => $about['target'],
                'id'          => (int) $row->id,
                'operation'   => $row->operation,
                'objectType'  => $row->object_type,
                'itemCount'   => (int) $row->item_count,
                'reversible'  => (bool) $row->reversible,
                'status'      => $row->status,
                'user'        => $user ? $user->display_name : '',
                'createdAt'   => $row->created_at,
                'revertedAt'  => $row->reverted_at,
            ];
        }

        return $items;
    }

    /**
     * Delete the entries matching $args (all when empty), and the replaced-file
     * backups only those entries could have restored.
     *
     * @param  array{operation?: string, status?: string} $args
     * @return int Entries removed.
     */
    public function clear(array $args): int
    {
        $removed = $this->model->clear($args);

        if ($removed > 0) {
            MediaReplaceService::sweepBackups();
        }

        /** @action bivomedia/operation_log_cleared Fires after log entries are deleted. Params: (int $removed, array $args). */
        do_action('bivomedia/operation_log_cleared', $removed, $args);

        return $removed;
    }

    /**
     * Names and move target for each entry, with the posts, users and folders
     * they mention loaded up front.
     *
     * @param  object[] $entries
     * @return array<int, array{names: string[], extra: int, target: string}> Keyed by entry id.
     */
    public function describeAll(array $entries): array
    {
        $post_ids = $folder_ids = $user_ids = [];
        $summaries = [];

        foreach ($entries as $entry) {
            $summary = json_decode((string) ($entry->summary ?? ''), true);
            $summaries[(int) $entry->id] = is_array($summary) ? $summary : null;

            if (is_array($summary)) {
                $post_ids = array_merge($post_ids, array_map('intval', (array) ($summary['ids'] ?? [])));
                if ($entry->operation === self::FOLDER_MOVE && isset($summary['context']['folder_id'])) {
                    $folder_ids[] = (int) $summary['context']['folder_id'];
                }
            }
            if (!empty($entry->user_id)) {
                $user_ids[] = (int) $entry->user_id;
            }
        }

        if ($post_ids) {
            _prime_post_caches(array_unique($post_ids), false, false);
        }
        if ($user_ids) {
            cache_users(array_unique($user_ids));
        }
        $folder_names = $folder_ids ? (new FolderModel())->getNames($folder_ids) : [];

        $out = [];
        foreach ($entries as $entry) {
            $out[(int) $entry->id] = $this->describeSummary($entry, $summaries[(int) $entry->id], $folder_names);
        }

        return $out;
    }

    /**
     * @param array<int, string>|null $folder_names Preloaded id => name; null looks the folder up.
     */
    private function describeSummary(object $entry, ?array $summary, ?array $folder_names): array
    {
        if ($summary === null) {
            return ['names' => [], 'extra' => 0, 'target' => ''];
        }

        $names = array_values(array_filter(
            (array) ($summary['names'] ?? []),
            static fn($name) => is_string($name) && $name !== ''
        ));

        // Resolved now, so renamed files show their current name.
        foreach ((array) ($summary['ids'] ?? []) as $id) {
            $title = (string) get_the_title((int) $id);

            if ($title !== '') {
                $names[] = $title;
            }
        }

        $listed = count((array) ($summary['ids'] ?? [])) + count((array) ($summary['names'] ?? []));

        return [
            'names'  => $names,
            // Unnamed items still count towards "and N more".
            'extra'  => (int) ($summary['extra'] ?? 0) + max(0, $listed - count($names)),
            'target' => $this->targetName($entry->operation, (array) ($summary['context'] ?? []), $folder_names),
        ];
    }

    /**
     * @param array<string, mixed>    $context
     * @param array<int, string>|null $folder_names
     */
    private function targetName(string $operation, array $context, ?array $folder_names = null): string
    {
        if ($operation !== self::FOLDER_MOVE || !array_key_exists('folder_id', $context)) {
            return '';
        }

        $folder_id = (int) $context['folder_id'];

        if ($folder_id <= 0) {
            return __('Uncategorized', 'bivomedia');
        }

        if ($folder_names !== null) {
            return $folder_names[$folder_id] ?? '';
        }

        $folder = (new FolderModel())->getFolder($folder_id);

        return $folder ? (string) $folder->name : '';
    }

    /**
     * Each item is [object_id, [folder ids it was in]]; an empty list puts the
     * object back in no folder.
     *
     * @param  array<int, array{0: int, 1: array<int, int>}> $items
     */
    public function revertFolderMove(array $items, object $entry): int
    {
        $model = new FolderItemModel();
        $type  = (string) $entry->object_type;

        // Skip deleted objects, or the undo would file a row with no post.
        $candidate_ids = array_filter(array_map(static fn($item) => (int) ($item[0] ?? 0), $items));
        _prime_post_caches($candidate_ids, false, false);
        $post_type   = PostTypeSupport::postTypeFor($type);
        $still_exist = array_flip(array_filter(
            $candidate_ids,
            static fn($id) => get_post_type($id) === $post_type
        ));

        $before = [];
        foreach ($items as $item) {
            $object_id = (int) ($item[0] ?? 0);

            if ($object_id > 0 && isset($still_exist[$object_id])) {
                $before[$object_id] = array_map('intval', (array) ($item[1] ?? []));
            }
        }

        // Nothing enforces the relation, so an object whose folder was deleted
        // since is left where it is; revert() reports the shortfall.
        $wanted   = array_filter(array_unique(array_merge(...array_values($before ?: [[]]))));
        $existing = $wanted ? (new FolderModel())->getNames($wanted) : [];

        $memberships = [];
        foreach ($before as $object_id => $folders) {
            $primary = (int) array_shift($folders);

            if ($primary > 0 && !isset($existing[$primary])) {
                continue;
            }

            $memberships[$object_id] = array_values(array_filter(
                array_merge([$primary], $folders),
                static fn($folder_id) => $folder_id > 0 && isset($existing[$folder_id])
            ));
        }

        $changed = $memberships && $model->replaceMemberships($memberships, $type) ? count($memberships) : 0;

        FolderService::clearCache($type);

        return $changed;
    }

    /**
     * Restore deleted folders under their old ids, with their children and
     * surviving items. Pro's locks, access rules and shares do not come back.
     *
     * @param array<int, array<string, mixed>> $items
     */
    public function revertFolderDelete(array $items, object $entry): int
    {
        $folders  = new FolderModel();
        $type     = (string) $entry->object_type;
        $restored = 0;

        foreach ($items as $item) {
            $id = (int) ($item['id'] ?? 0);

            // An id taken again (only after the table was emptied) cannot be reused.
            if ($id <= 0 || $folders->getFolder($id)) {
                continue;
            }

            $old_parent = (int) ($item['parent_id'] ?? 0);
            $parent     = $old_parent > 0 && $folders->getFolder($old_parent) ? $old_parent : 0;
            $name       = (string) ($item['title'] ?? '');

            if ($name === '') {
                continue;
            }

            // A folder made since may hold the name, and "(restored)" can
            // collide too, so try numbered suffixes.
            if ($folders->duplicateExists($name, $parent, 0, $type)) {
                /* translators: %s: folder name */
                $base = sprintf(__('%s (restored)', 'bivomedia'), $name);
                $name = mb_substr($base, 0, 255);

                for ($suffix = 2; $folders->duplicateExists($name, $parent, 0, $type) && $suffix <= 20; $suffix++) {
                    /* translators: 1: folder name, 2: number */
                    $name = mb_substr(sprintf(__('%1$s (%2$d)', 'bivomedia'), $base, $suffix), 0, 255);
                }
            }

            // One transaction per folder. The models return counts, so a
            // failure shows only in last_error.
            $restored_ok = Helper::transaction(function () use ($folders, $item, $id, $name, $parent, $old_parent, $type) {
                global $wpdb;

                $created = $folders->restoreFolder([
                    'id'          => $id,
                    'name'        => $name,
                    'parent_id'   => $parent,
                    'object_type' => $type,
                    'color'       => (string) ($item['color'] ?? FolderModel::DEFAULT_COLOR),
                    'created_at'  => (string) ($item['created_at'] ?? current_time('mysql')),
                ]);

                if (!$created) {
                    return false;
                }

                $folders->reparentFrom((array) ($item['children'] ?? []), $old_parent, $id);
                if ($wpdb->last_error !== '') {
                    return false;
                }

                (new FolderItemModel())->addMany($id, (array) ($item['objects'] ?? []), $type);

                return $wpdb->last_error === '';
            });

            if (!$restored_ok) {
                continue;
            }

            /** @action bivomedia/folder_restored Fires after a deleted folder is restored from History. Param: (int $folder_id). */
            do_action('bivomedia/folder_restored', $id);

            $restored++;
        }

        FolderService::clearCache($type);

        return $restored;
    }

    /**
     * @return callable|null
     */
    private function reverterFor(string $operation)
    {
        $reverters = [
            self::FOLDER_MOVE   => [$this, 'revertFolderMove'],
            self::MEDIA_REPLACE => [new MediaReplaceService(), 'revertReplace'],
            self::FOLDER_DELETE => [$this, 'revertFolderDelete'],
        ];

        /** @filter bivomedia/operation_reverters Filters the map of operation slug => callable that undoes it. Params: (array $reverters). */
        $reverters = apply_filters('bivomedia/operation_reverters', $reverters);

        $reverter = $reverters[$operation] ?? null;

        return is_callable($reverter) ? $reverter : null;
    }

    /**
     * @return array<int, mixed>
     */
    private function itemsOf(object $entry): array
    {
        $payload = json_decode((string) $entry->payload, true);

        return is_array($payload) && is_array($payload['items'] ?? null) ? $payload['items'] : [];
    }
}
