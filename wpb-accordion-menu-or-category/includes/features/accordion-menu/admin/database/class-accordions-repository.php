<?php
defined('ABSPATH') || exit;

class WPBean_ME_Accordions_Repository
{

    private $table;
    private $cache_group       = 'WPBean_ME_accordions';
    private $cache_version_key = 'WPBean_ME_accordions_list_version';

    private const VALID_STATUSES = ['draft', 'publish', 'trash'];

    public function __construct()
    {
        $this->table = WPBean_ME_Accordions_Schema::table_name();
    }

    /*--------------------------------------------------------------
    # CREATE
    --------------------------------------------------------------*/
    public function create($data)
    {
        global $wpdb;

        $config = $this->sanitize_config($data['config']);

        $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
            $this->table,
            [
                'title'          => sanitize_text_field($data['title']),
                'status'         => $this->sanitize_status($data['status'] ?? 'draft'),
                'config'         => wp_json_encode($config),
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
        $cache_key = 'accordion_' . $id;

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
    # READ BY LEGACY POST ID
    --------------------------------------------------------------*/
    public function get_by_legacy_id( int $legacy_post_id ): ?array
    {
        global $wpdb;

        $legacy_post_id = absint($legacy_post_id);
        $cache_key      = 'accordion_legacy_' . $legacy_post_id;

        $found  = null;
        $cached = wp_cache_get($cache_key, $this->cache_group, false, $found);
        if ($found) {
            // Some persistent object cache backends (Redis/Memcached) don't round-trip
            // a cached `null` faithfully and may return "" instead — guard against that
            // so we never violate the ?array return type.
            return is_array($cached) ? $cached : null;
        }

        $row = $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
            $wpdb->prepare(
                "SELECT * FROM {$this->table} WHERE legacy_post_id = %d LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                $legacy_post_id
            ),
            ARRAY_A
        );

        if ($row) {
            $row['config'] = json_decode($row['config'], true);
            wp_cache_set($cache_key, $row, $this->cache_group);
            return $row;
        }

        wp_cache_set($cache_key, null, $this->cache_group);
        return null;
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

        wp_cache_delete('accordion_' . $id, $this->cache_group);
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

        wp_cache_delete('accordion_' . $id, $this->cache_group);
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
    # LIST
    --------------------------------------------------------------*/
    public function get_accordions($args = [])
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

        $cache_key = 'accordions_v' . $version . '_' . md5(wp_json_encode($args));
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
    }

    public static function flush_all_caches()
    {
        $group = 'WPBean_ME_accordions';
        $key   = 'WPBean_ME_accordions_list_version';

        $v = wp_cache_get($key, $group);
        wp_cache_set($key, (false === $v) ? 2 : $v + 1, $group);
    }

    private function sanitize_config($config)
    {
        if (! is_array($config)) {
            return [];
        }

        unset($config['selectedId'], $config['inspTab']);

        if (! isset($config['version'])) {
            $config['version'] = 1;
        }

        return $config;
    }
}
