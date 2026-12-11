<?php

namespace BivoMedia\Classes\Models;

if (!defined('ABSPATH')) exit;

/**
 * The operation log table. Append-only: the only later change to a row is
 * marking it reverted.
 */
class OperationLogModel
{
    public const STATUS_RECORDED = 'recorded';
    public const STATUS_REVERTED = 'reverted';

    /** Per query, not cached: a switch_to_blog() after construction must reach the other site's table. */
    private function table(): string
    {
        global $wpdb;
        return $wpdb->prefix . 'bivomedia_operations';
    }

    /**
     * @param  array<string, mixed> $row
     * @return int The new row's ID, or 0 if it could not be written.
     */
    public function insert(array $row): int
    {
        global $wpdb;

        $written = $wpdb->insert(
            $this->table(),
            [
                'operation'   => $row['operation'],
                'object_type' => $row['object_type'],
                'user_id'     => $row['user_id'],
                'item_count'  => $row['item_count'],
                'reversible'  => $row['reversible'] ? 1 : 0,
                'status'      => self::STATUS_RECORDED,
                'summary'     => $row['summary'],
                'payload'     => $row['payload'],
                'created_at'  => current_time('mysql'),
            ],
            ['%s', '%s', '%d', '%d', '%d', '%s', '%s', '%s', '%s']
        );

        return $written ? (int) $wpdb->insert_id : 0;
    }

    public function get(int $id): ?object
    {
        global $wpdb;

        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM %i WHERE id = %d",
            $this->table(),
            $id
        ));

        return $row ?: null;
    }

    /**
     * Entries logged after $after_id that can still be undone, oldest first,
     * either the folder moves or everything else.
     *
     * @return object[] Full rows, payload included.
     */
    public function laterUndoable(int $after_id, string $object_type, bool $moves, int $limit = 100): array
    {
        global $wpdb;

        // phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Literal fragments; every value is bound.
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM %i
             WHERE id > %d AND status = %s AND reversible = 1 AND object_type = %s"
            . ($moves ? ' AND operation = %s' : ' AND operation <> %s')
            . " ORDER BY id ASC LIMIT %d",
            $this->table(),
            $after_id,
            self::STATUS_RECORDED,
            $object_type,
            'folder_move',
            $limit
        ));
        // phpcs:enable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber

        return $rows ?: [];
    }

    /**
     * Every payload logged for one operation.
     *
     * @return string[]
     */
    public function payloads(string $operation): array
    {
        global $wpdb;

        return $wpdb->get_col($wpdb->prepare(
            "SELECT payload FROM %i WHERE operation = %s",
            $this->table(),
            $operation
        )) ?: [];
    }

    /**
     * The optional WHERE fragment (literal SQL) shared by the filtered
     * queries, plus the values it binds, in placeholder order.
     *
     * @param  array{operation?: string, status?: string} $args
     * @return array{0: string, 1: array<int, string>}
     */
    private function filterClause(array $args): array
    {
        $clause = '';
        $values = [];

        if (!empty($args['operation'])) {
            $clause  .= ' AND operation = %s';
            $values[] = (string) $args['operation'];
        }

        if (!empty($args['status'])) {
            $clause  .= ' AND status = %s';
            $values[] = (string) $args['status'];
        }

        return [$clause, $values];
    }

    /**
     * Most recent operations first, without `payload`: it can run to 64 KB
     * per row and only an undo needs it.
     *
     * @param  array{limit?: int, offset?: int, operation?: string, status?: string} $args
     * @return object[]
     */
    public function recent(array $args = []): array
    {
        global $wpdb;

        $limit  = max(1, min(200, (int) ($args['limit'] ?? 50)));
        $offset = max(0, (int) ($args['offset'] ?? 0));

        [$filter, $values] = $this->filterClause($args);

        $params = array_merge([$this->table()], $values, [$limit, $offset]);

        // phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $filter is literal SQL from filterClause(); its values are bound.
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT id, operation, object_type, user_id, item_count, reversible,
                    status, summary, created_at, reverted_at
             FROM %i WHERE 1 = 1"
            . $filter
            . " ORDER BY id DESC LIMIT %d OFFSET %d",
            ...$params
        ));
        // phpcs:enable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter

        return $rows ?: [];
    }

    public function count(array $args = []): int
    {
        global $wpdb;

        [$filter, $values] = $this->filterClause($args);

        // phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $filter is literal SQL from filterClause(); its values are bound.
        return (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM %i WHERE 1 = 1" . $filter,
            ...array_merge([$this->table()], $values)
        ));
        // phpcs:enable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter
    }

    /**
     * Delete entries, optionally only those matching the list's filters.
     *
     * @param  array{operation?: string, status?: string} $args
     * @return int Rows removed.
     */
    public function clear(array $args = []): int
    {
        global $wpdb;

        [$filter, $values] = $this->filterClause($args);

        // phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $filter is literal SQL from filterClause(); its values are bound.
        return (int) $wpdb->query($wpdb->prepare(
            "DELETE FROM %i WHERE 1 = 1" . $filter,
            ...array_merge([$this->table()], $values)
        ));
        // phpcs:enable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter
    }

    /**
     * Mark an operation reverted if it is still `recorded`. The check is in
     * the UPDATE, so two clicks on Undo can't both claim it.
     *
     * @return bool True if this call is the one that claimed the revert.
     */
    public function markReverted(int $id): bool
    {
        global $wpdb;

        $updated = $wpdb->query($wpdb->prepare(
            "UPDATE %i SET status = %s, reverted_at = %s WHERE id = %d AND status = %s",
            $this->table(),
            self::STATUS_REVERTED,
            current_time('mysql'),
            $id,
            self::STATUS_RECORDED
        ));

        return $updated === 1;
    }

    /** Release a markReverted() claim whose revert then failed. */
    public function releaseRevert(int $id): void
    {
        global $wpdb;

        $wpdb->query($wpdb->prepare(
            "UPDATE %i SET status = %s, reverted_at = NULL WHERE id = %d",
            $this->table(),
            self::STATUS_RECORDED,
            $id
        ));
    }

    /** Drop entries older than $days. */
    public function prune(int $days, int $limit = 500): int
    {
        global $wpdb;

        if ($days < 1 || $limit < 1) {
            return 0;
        }

        // created_at is site time, so the cutoff must be too.
        $cutoff = gmdate('Y-m-d H:i:s', strtotime(current_time('mysql')) - ($days * DAY_IN_SECONDS));

        // LIMITed: this runs inside the request that wrote an entry, so a
        // large backlog drains over several writes.
        return (int) $wpdb->query($wpdb->prepare(
            "DELETE FROM %i WHERE created_at < %s LIMIT %d",
            $this->table(),
            $cutoff,
            $limit
        ));
    }

    /**
     * Keep only the newest $keep entries, a cap on top of time-based pruning.
     *
     * @return int Rows removed.
     */
    public function trimTo(int $keep): int
    {
        global $wpdb;

        if ($keep < 1) {
            return 0;
        }

        // Find the oldest id to keep, then a ranged delete on the primary key.
        $floor = $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM %i ORDER BY id DESC LIMIT 1 OFFSET %d",
            $this->table(),
            $keep - 1
        ));

        if (!$floor) {
            return 0;
        }

        return (int) $wpdb->query($wpdb->prepare(
            "DELETE FROM %i WHERE id < %d",
            $this->table(),
            (int) $floor
        ));
    }
}
