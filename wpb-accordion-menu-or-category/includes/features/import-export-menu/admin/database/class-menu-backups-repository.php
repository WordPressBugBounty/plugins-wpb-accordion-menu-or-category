<?php

defined('ABSPATH') || exit;

/**
 * CRUD for the menu backups table. `data` holds an export document (same
 * format as a downloaded export file, plus `theme_locations`), stored as JSON.
 */
class WPBean_ME_Menu_Backups_Repository
{
    const TYPES = ['manual', 'pre_import', 'pre_delete'];

    /** @var string */
    private $table;

    public function __construct()
    {
        $this->table = WPBean_ME_Menu_Backups_Schema::table_name();
    }

    /**
     * @param array $doc   Export document.
     * @param string $type One of self::TYPES.
     * @return int Inserted ID, 0 on failure.
     */
    public function create(array $doc, string $type, string $label = ''): int
    {
        global $wpdb;

        $type  = in_array($type, self::TYPES, true) ? $type : 'manual';
        $menus = isset($doc['menus']) && is_array($doc['menus']) ? $doc['menus'] : [];
        $names = array_map(static function ($menu) {
            return (string) ($menu['name'] ?? '');
        }, $menus);
        $items = array_sum(array_map(static function ($menu) {
            return isset($menu['items']) && is_array($menu['items']) ? count($menu['items']) : 0;
        }, $menus));

        $inserted = $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
            $this->table,
            [
                'label'      => sanitize_text_field($label),
                'type'       => $type,
                'menu_names' => wp_json_encode(array_values($names)),
                'menu_count' => count($menus),
                'item_count' => (int) $items,
                'data'       => wp_json_encode($doc),
                'created_by' => get_current_user_id(),
                'created_at' => current_time('mysql', true),
            ],
            ['%s', '%s', '%s', '%d', '%d', '%s', '%d', '%s']
        );

        return $inserted ? (int) $wpdb->insert_id : 0;
    }

    /**
     * Lists backups without their (potentially large) data column.
     */
    public function list(): array
    {
        global $wpdb;

        $rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
            "SELECT id, label, type, menu_names, menu_count, item_count, created_by, created_at, CHAR_LENGTH(data) AS size FROM {$this->table} ORDER BY created_at DESC, id DESC LIMIT 200", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            ARRAY_A
        );

        return array_map([$this, 'format_row'], $rows ?: []);
    }

    /**
     * @return array|null Row with `data` decoded to an array.
     */
    public function get(int $id): ?array
    {
        global $wpdb;

        $row = $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
            $wpdb->prepare("SELECT * FROM {$this->table} WHERE id = %d", $id), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            ARRAY_A
        );

        if (! $row) {
            return null;
        }

        $data            = json_decode((string) $row['data'], true);
        $row['size']     = strlen((string) $row['data']);
        $formatted       = $this->format_row($row);
        $formatted['data'] = is_array($data) ? $data : [];

        return $formatted;
    }

    public function delete(int $id): bool
    {
        global $wpdb;

        return (bool) $wpdb->delete($this->table, ['id' => $id], ['%d']); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
    }

    /**
     * Keeps only the newest $keep automatic backups (pre_import / pre_delete).
     * Manual backups are never pruned — the user deletes those themselves.
     */
    public function prune_automatic(int $keep, int $protect_id = 0): void
    {
        global $wpdb;

        $keep = max(1, $keep);

        $ids = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
            $wpdb->prepare(
                "SELECT id FROM {$this->table} WHERE type IN ('pre_import','pre_delete') ORDER BY created_at DESC, id DESC LIMIT 1000 OFFSET %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                $keep
            )
        );

        foreach ((array) $ids as $id) {
            if ((int) $id !== $protect_id) {
                $this->delete((int) $id);
            }
        }
    }

    private function format_row(array $row): array
    {
        $names = json_decode((string) ($row['menu_names'] ?? '[]'), true);
        $user  = ! empty($row['created_by']) ? get_userdata((int) $row['created_by']) : false;

        return [
            'id'         => (int) $row['id'],
            'label'      => (string) $row['label'],
            'type'       => (string) $row['type'],
            'menu_names' => is_array($names) ? array_values(array_map('strval', $names)) : [],
            'menu_count' => (int) $row['menu_count'],
            'item_count' => (int) $row['item_count'],
            'size'       => (int) ($row['size'] ?? 0),
            'created_by' => $user ? $user->display_name : '',
            // Stored in GMT; ISO 8601 with offset so the browser localises it.
            'created_at' => gmdate('c', (int) strtotime((string) $row['created_at'] . ' UTC')),
        ];
    }
}
