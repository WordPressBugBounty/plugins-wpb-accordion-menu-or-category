<?php
defined('ABSPATH') || exit;

class WPBean_ME_Conditional_Menus_Repository
{

    private $table;
    private $cache_group       = 'WPBean_ME_conditional_menus';
    private $cache_version_key = 'WPBean_ME_conditional_menus_list_version';

    private const VALID_STATUSES    = ['draft', 'publish', 'trash'];
    private const VALID_MATCH_TYPES = ['all', 'any'];

    public function __construct()
    {
        $this->table = WPBean_ME_Conditional_Menus_Schema::table_name();
    }

    /*--------------------------------------------------------------
    # CREATE
    --------------------------------------------------------------*/
    public function create($data)
    {
        global $wpdb;

        $config = $this->sanitize_config($data['config'] ?? []);

        $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
            $this->table,
            [
                'title'           => sanitize_text_field($data['title'] ?? ''),
                'status'          => $this->sanitize_status($data['status'] ?? 'publish'),
                'target_location' => sanitize_key($data['target_location'] ?? ''),
                'target_menu_id'  => absint($data['target_menu_id'] ?? 0),
                'match_type'      => $this->sanitize_match_type($data['match_type'] ?? 'all'),
                'priority'        => absint($data['priority'] ?? 10),
                'config'          => wp_json_encode($config),
                'config_version'  => 1,
                'created_at'      => current_time('mysql'),
                'updated_at'      => current_time('mysql'),
            ],
            ['%s', '%s', '%s', '%d', '%s', '%d', '%s', '%d', '%s', '%s']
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
        $cache_key = 'conditional_menu_' . $id;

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
            $row['config'] = json_decode($row['config'], true) ?: [];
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

        if (array_key_exists('target_location', $data)) {
            $fields['target_location'] = sanitize_key($data['target_location']);
            $formats[]                 = '%s';
        }

        if (array_key_exists('target_menu_id', $data)) {
            $fields['target_menu_id'] = absint($data['target_menu_id']);
            $formats[]                = '%d';
        }

        if (array_key_exists('match_type', $data)) {
            $fields['match_type'] = $this->sanitize_match_type($data['match_type']);
            $formats[]            = '%s';
        }

        if (array_key_exists('priority', $data)) {
            $fields['priority'] = absint($data['priority']);
            $formats[]          = '%d';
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

        wp_cache_delete('conditional_menu_' . $id, $this->cache_group);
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

        wp_cache_delete('conditional_menu_' . $id, $this->cache_group);
        $this->flush_list_cache();

        return $deleted;
    }

    /*--------------------------------------------------------------
    # LIST (admin CRUD screen)
    --------------------------------------------------------------*/
    public function get_conditional_menus($args = [])
    {
        global $wpdb;

        $defaults = [
            'page'     => 1,
            'per_page' => 20,
            'search'   => '',
            'status'   => '',
        ];

        $args = wp_parse_args($args, $defaults);

        $version = $this->get_cache_version();
        $cache_key = 'conditional_menus_v' . $version . '_' . md5(wp_json_encode($args));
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
        $count_query = $params ? $wpdb->prepare($count_query, $params) : $count_query; // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
        $total       = (int) $wpdb->get_var($count_query); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- prepared above when it has params; otherwise only literal SQL

        $items_query = "
            SELECT id, title, status, target_location, target_menu_id, match_type, priority, created_at, config
            FROM {$this->table}
            {$where}
            ORDER BY priority ASC, created_at DESC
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
    # LIST (frontend resolver — hot path, run on every page load)
    --------------------------------------------------------------*/

    /**
     * Every published rule, ordered so the first match wins on ties.
     * Cached as a whole (not per-request-conditions, since the match
     * result itself always depends on the current request and must
     * never be cached).
     */
    public function get_active_rules(): array
    {
        global $wpdb;

        $version   = $this->get_cache_version();
        $cache_key = 'conditional_menus_active_v' . $version;
        $cached    = wp_cache_get($cache_key, $this->cache_group);

        if (false !== $cached) {
            return $cached;
        }

        // Table name is our own; no user input. Result is cached below.
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $rows = $wpdb->get_results(
            "SELECT id, target_location, target_menu_id, match_type, config
             FROM {$this->table}
             WHERE status = 'publish'
             ORDER BY priority ASC, id ASC",
            ARRAY_A
        );
        // phpcs:enable

        $rules = array_map(function ($row) {
            $config             = json_decode($row['config'] ?? '{}', true) ?: [];
            $row['target_menu_id'] = (int) $row['target_menu_id'];
            $row['conditions']  = $config['conditions'] ?? [];
            unset($row['config']);
            return $row;
        }, $rows ?: []);

        wp_cache_set($cache_key, $rules, $this->cache_group);

        return $rules;
    }

    /*--------------------------------------------------------------
    # PRIVATE HELPERS
    --------------------------------------------------------------*/

    private function get_cache_version()
    {
        $version = wp_cache_get($this->cache_version_key, $this->cache_group);
        if (false === $version) {
            $version = 1;
            wp_cache_set($this->cache_version_key, $version, $this->cache_group);
        }
        return $version;
    }

    private function sanitize_status(string $status): string
    {
        $status = sanitize_key($status);
        return in_array($status, self::VALID_STATUSES, true) ? $status : 'draft';
    }

    private function sanitize_match_type(string $match_type): string
    {
        $match_type = sanitize_key($match_type);
        return in_array($match_type, self::VALID_MATCH_TYPES, true) ? $match_type : 'all';
    }

    private function flush_list_cache()
    {
        $version     = wp_cache_get($this->cache_version_key, $this->cache_group);
        $new_version = (false === $version) ? 2 : $version + 1;
        wp_cache_set($this->cache_version_key, $new_version, $this->cache_group);
    }

    public static function flush_all_caches()
    {
        $group = 'WPBean_ME_conditional_menus';
        $key   = 'WPBean_ME_conditional_menus_list_version';

        $v = wp_cache_get($key, $group);
        wp_cache_set($key, (false === $v) ? 2 : $v + 1, $group);
    }

    private function sanitize_config($config)
    {
        if (! is_array($config)) {
            return [];
        }

        if (! isset($config['version'])) {
            $config['version'] = 1;
        }

        if (isset($config['conditions']) && is_array($config['conditions'])) {
            $config['conditions'] = array_values(array_map(function ($condition) {
                return [
                    'id'    => sanitize_key($condition['id'] ?? ('cond_' . wp_generate_password(8, false))),
                    'type'  => sanitize_key($condition['type'] ?? ''),
                    'value' => $condition['value'] ?? null,
                ];
            }, $config['conditions']));
        } else {
            $config['conditions'] = [];
        }

        return $config;
    }
}
