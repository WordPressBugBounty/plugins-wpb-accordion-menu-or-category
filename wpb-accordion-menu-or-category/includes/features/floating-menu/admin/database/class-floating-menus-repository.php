<?php
defined('ABSPATH') || exit;

class WPBean_ME_Floating_Menus_Repository
{

    private $table;
    private $cache_group       = 'WPBean_ME_floating_menus';
    private $cache_version_key = 'WPBean_ME_floating_menus_list_version';

    private const VALID_STATUSES = ['draft', 'publish', 'trash'];

    public function __construct()
    {
        $this->table = WPBean_ME_Floating_Menus_Schema::table_name();
    }

    /*--------------------------------------------------------------
    # CREATE
    --------------------------------------------------------------*/
    public function create($data)
    {
        global $wpdb;

        $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
            $this->table,
            [
                'title'          => sanitize_text_field($data['title']),
                'status'         => $this->sanitize_status($data['status'] ?? 'draft'),
                'config'         => wp_json_encode($this->sanitize_config($data['config'] ?? [])),
                'config_version' => 1,
                'created_at'     => current_time('mysql'),
                'updated_at'     => current_time('mysql'),
            ],
            ['%s', '%s', '%s', '%d', '%s', '%s']
        );

        $id = $wpdb->insert_id;
        $this->flush_list_cache();

        return $id;
    }

    /*--------------------------------------------------------------
    # READ SINGLE
    --------------------------------------------------------------*/
    public function get($id)
    {
        global $wpdb;

        $id        = absint($id);
        $cache_key = 'floating_menu_' . $id;

        $cached = wp_cache_get($cache_key, $this->cache_group);
        if (false !== $cached) {
            return $cached;
        }

        $row = $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
            $wpdb->prepare(
                "SELECT * FROM {$this->table} WHERE id = %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                $id
            ),
            ARRAY_A
        );

        if ($row) {
            $row['config'] = json_decode($row['config'], true);
            wp_cache_set($cache_key, $row, $this->cache_group);
        }

        return $row;
    }

    /*--------------------------------------------------------------
    # UPDATE
    --------------------------------------------------------------*/
    public function update($id, $data)
    {
        global $wpdb;

        $id      = absint($id);
        $fields  = [];
        $formats = [];

        if (array_key_exists('title', $data)) {
            $fields['title'] = sanitize_text_field($data['title']);
            $formats[]       = '%s';
        }

        if (array_key_exists('status', $data)) {
            $fields['status'] = $this->sanitize_status($data['status']);
            $formats[]        = '%s';
        }

        if (array_key_exists('config', $data)) {
            $fields['config'] = wp_json_encode($this->sanitize_config($data['config']));
            $formats[]        = '%s';
        }

        if (empty($fields)) {
            return 0;
        }

        $fields['updated_at'] = current_time('mysql');
        $formats[]            = '%s';

        $updated = $wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
            $this->table,
            $fields,
            ['id' => $id],
            $formats,
            ['%d']
        );

        wp_cache_delete('floating_menu_' . $id, $this->cache_group);
        $this->flush_list_cache();

        return $updated;
    }

    /*--------------------------------------------------------------
    # DELETE
    --------------------------------------------------------------*/
    public function delete($id)
    {
        global $wpdb;

        $id = absint($id);

        $deleted = $wpdb->delete( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
            $this->table,
            ['id' => $id],
            ['%d']
        );

        wp_cache_delete('floating_menu_' . $id, $this->cache_group);
        $this->flush_list_cache();

        return $deleted;
    }

    /*--------------------------------------------------------------
    # COUNT
    --------------------------------------------------------------*/
    public function count_non_trash(): int
    {
        global $wpdb;
        return (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
            "SELECT COUNT(id) FROM {$this->table} WHERE status != 'trash'" // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        );
    }

    /*--------------------------------------------------------------
    # LIST (admin — paginated/searchable/all statuses)
    --------------------------------------------------------------*/
    public function get_items($args = [])
    {
        global $wpdb;

        $defaults = [
            'page'     => 1,
            'per_page' => 20,
            'search'   => '',
            'status'   => '',
        ];

        $args = wp_parse_args($args, $defaults);

        $version = wp_cache_get($this->cache_version_key, $this->cache_group);
        if (false === $version) {
            $version = 1;
            wp_cache_set($this->cache_version_key, $version, $this->cache_group);
        }

        $cache_key = 'floating_menus_v' . $version . '_' . md5(wp_json_encode($args));
        $cached    = wp_cache_get($cache_key, $this->cache_group);

        if (false !== $cached) {
            return $cached;
        }

        $where  = 'WHERE 1=1';
        $params = [];

        if ($args['search']) {
            $where   .= ' AND title LIKE %s';
            $params[] = '%' . $wpdb->esc_like($args['search']) . '%';
        }

        if ($args['status']) {
            $where   .= ' AND status = %s';
            $params[] = sanitize_key($args['status']);
        } else {
            $where .= " AND status != 'trash'";
        }

        $limit  = absint($args['per_page']);
        $offset = (absint($args['page']) - 1) * $limit;

        $count_query = "SELECT COUNT(id) FROM {$this->table} {$where}";
        $total       = (int) $wpdb->get_var($wpdb->prepare($count_query, $params)); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,PluginCheck.Security.DirectDB.UnescapedDBParameter

        $items_query = "
            SELECT id, title, status, created_at, config
            FROM {$this->table}
            {$where}
            ORDER BY created_at DESC
            LIMIT %d OFFSET %d
        ";

        $items = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,PluginCheck.Security.DirectDB.UnescapedDBParameter
            $wpdb->prepare($items_query, array_merge($params, [$limit, $offset])), // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
            ARRAY_A
        );

        $items = array_map(function ($row) {
            $row['config'] = json_decode($row['config'] ?? '{}', true) ?: [];
            return $row;
        }, $items ?: []);

        $result = ['items' => $items, 'total' => $total];

        wp_cache_set($cache_key, $result, $this->cache_group);

        return $result;
    }

    /*--------------------------------------------------------------
    # LIST (frontend — every publish item, uncached-per-request is fine
    # since object-cache backs get_published() the same as the admin list)
    --------------------------------------------------------------*/
    public function get_published()
    {
        global $wpdb;

        $cache_key = 'floating_menus_published';
        $cached    = wp_cache_get($cache_key, $this->cache_group);
        if (false !== $cached) {
            return $cached;
        }

        $rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
            "SELECT id, title, config FROM {$this->table} WHERE status = 'publish' ORDER BY id ASC" // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            ,
            ARRAY_A
        );

        $rows = array_map(function ($row) {
            $row['config'] = json_decode($row['config'] ?? '{}', true) ?: [];
            return $row;
        }, $rows ?: []);

        wp_cache_set($cache_key, $rows, $this->cache_group);

        return $rows;
    }

    /*--------------------------------------------------------------
    # PRIVATE HELPERS
    --------------------------------------------------------------*/

    private function sanitize_status(string $status): string
    {
        $status = sanitize_key($status);
        return in_array($status, self::VALID_STATUSES, true) ? $status : 'draft';
    }

    private function flush_list_cache()
    {
        $version     = wp_cache_get($this->cache_version_key, $this->cache_group);
        $new_version = (false === $version) ? 2 : $version + 1;
        wp_cache_set($this->cache_version_key, $new_version, $this->cache_group);
        wp_cache_delete('floating_menus_published', $this->cache_group);
    }

    public static function flush_all_caches()
    {
        $group = 'WPBean_ME_floating_menus';
        $key   = 'WPBean_ME_floating_menus_list_version';

        $v = wp_cache_get($key, $group);
        wp_cache_set($key, (false === $v) ? 2 : $v + 1, $group);
        wp_cache_delete('floating_menus_published', $group);
    }

    /**
     * The REST controller (create_item/update_item) already runs the full
     * typed sanitize/Pro-field-strip pass before calling into this
     * repository — this is just a defensive guard against a malformed
     * array ever reaching wp_json_encode().
     */
    private function sanitize_config($config)
    {
        return is_array($config) ? $config : [];
    }
}
