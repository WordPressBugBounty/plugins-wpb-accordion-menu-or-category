<?php

if (! defined('ABSPATH')) exit;

/**
 * REST API for the Taxonomy Order screen.
 *
 *   GET  /wpbean-menu-extender/v1/taxonomy-order/taxonomies          Orderable taxonomies + counts + settings
 *   GET  /wpbean-menu-extender/v1/taxonomy-order/terms?taxonomy=x    Every term of a taxonomy, flat, in saved order
 *   POST /wpbean-menu-extender/v1/taxonomy-order/terms               Save order (+ optional re-parenting)
 *   POST /wpbean-menu-extender/v1/taxonomy-order/settings            Save one taxonomy's settings
 *   POST /wpbean-menu-extender/v1/taxonomy-order/reset               Delete the custom order (back to A→Z)
 *
 * Built for large taxonomies: terms are returned as compact tuples, the save
 * only rewrites terms whose position actually changed, and those writes go out
 * as chunked bulk SQL rather than one update_term_meta() per term.
 */
class WPBean_ME_REST_Taxonomy_Order_Controller extends WP_REST_Controller
{
    protected $namespace = 'wpbean-menu-extender/v1';
    protected $rest_base = 'taxonomy-order';

    private const CHUNK = 500;

    public function register_routes()
    {
        $taxonomy_arg = [
            'type'              => 'string',
            'required'          => true,
            'sanitize_callback' => 'sanitize_key',
        ];

        register_rest_route($this->namespace, '/' . $this->rest_base . '/taxonomies', [
            'methods'             => WP_REST_Server::READABLE,
            'callback'            => [$this, 'get_taxonomies'],
            'permission_callback' => [$this, 'permissions_check'],
        ]);

        register_rest_route($this->namespace, '/' . $this->rest_base . '/terms', [
            [
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => [$this, 'get_terms'],
                'permission_callback' => [$this, 'permissions_check'],
                'args'                => ['taxonomy' => $taxonomy_arg],
            ],
            [
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => [$this, 'save_terms'],
                'permission_callback' => [$this, 'permissions_check'],
                'args'                => [
                    'taxonomy' => $taxonomy_arg,
                    'groups'   => ['type' => 'array', 'default' => []],
                    'moves'    => ['type' => 'array', 'default' => []],
                ],
            ],
        ]);

        register_rest_route($this->namespace, '/' . $this->rest_base . '/settings', [
            'methods'             => WP_REST_Server::CREATABLE,
            'callback'            => [$this, 'save_settings'],
            'permission_callback' => [$this, 'permissions_check'],
            'args'                => ['taxonomy' => $taxonomy_arg],
        ]);

        register_rest_route($this->namespace, '/' . $this->rest_base . '/reset', [
            'methods'             => WP_REST_Server::CREATABLE,
            'callback'            => [$this, 'reset_order'],
            'permission_callback' => [$this, 'permissions_check'],
            'args'                => ['taxonomy' => $taxonomy_arg],
        ]);
    }

    public function permissions_check()
    {
        return current_user_can('manage_options');
    }

    /**
     * Returns the taxonomy object if it's orderable by the current user, else WP_Error.
     *
     * @return WP_Taxonomy|WP_Error
     */
    private function resolve_taxonomy(string $taxonomy)
    {
        $taxonomies = WPBean_ME_Taxonomy_Order_Settings::get_taxonomies();
        if (! isset($taxonomies[$taxonomy])) {
            return new WP_Error('invalid_taxonomy', __('This taxonomy cannot be ordered.', 'wpb-accordion-menu-or-category'), ['status' => 400]);
        }
        return $taxonomies[$taxonomy];
    }

    /*--------------------------------------------------------------
    # Taxonomies
    --------------------------------------------------------------*/

    public function get_taxonomies()
    {
        global $wpdb;

        $counts = [];
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- one cheap aggregate instead of a wp_count_terms() per taxonomy
        foreach ((array) $wpdb->get_results("SELECT taxonomy, COUNT(*) AS c FROM {$wpdb->term_taxonomy} GROUP BY taxonomy") as $row) {
            $counts[$row->taxonomy] = (int) $row->c;
        }

        $out = [];
        foreach (WPBean_ME_Taxonomy_Order_Settings::get_taxonomies() as $name => $tax) {
            $object_types = array_values(array_filter((array) $tax->object_type, 'post_type_exists'));
            $group_slug   = $object_types[0] ?? '';
            $group_obj    = $group_slug ? get_post_type_object($group_slug) : null;

            $is_attribute = function_exists('taxonomy_is_product_attribute') && taxonomy_is_product_attribute($name);

            $out[] = [
                'name'           => $name,
                'label'          => wp_specialchars_decode($tax->labels->name ?? $tax->label, ENT_QUOTES),
                'singular'       => wp_specialchars_decode($tax->labels->singular_name ?? $tax->label, ENT_QUOTES),
                'hierarchical'   => (bool) $tax->hierarchical,
                'count'          => $counts[$name] ?? 0,
                'group'          => $group_obj ? wp_specialchars_decode($group_obj->labels->name, ENT_QUOTES) : __('Other', 'wpb-accordion-menu-or-category'),
                'groupSlug'      => $group_slug,
                'isWoo'          => in_array('product', $object_types, true),
                'isAttribute'    => $is_attribute,
                'wooNative'      => WPBean_ME_Taxonomy_Order_Settings::is_woocommerce_native($name),
                'manageUrl'      => admin_url('edit-tags.php?taxonomy=' . $name . ($group_slug && 'post' !== $group_slug ? '&post_type=' . $group_slug : '')),
                'settings'       => $this->settings_for_js($name),
            ];
        }

        return rest_ensure_response($out);
    }

    private function settings_for_js(string $taxonomy): array
    {
        $s = WPBean_ME_Taxonomy_Order_Settings::get($taxonomy);
        return [
            'autoSort'      => $s['auto_sort'],
            'maxDepth'      => $s['max_depth'],
            'lockHierarchy' => $s['lock_hierarchy'],
            'ordered'       => $s['ordered'],
        ];
    }

    /*--------------------------------------------------------------
    # Load terms
    --------------------------------------------------------------*/

    /**
     * Returns every term of the taxonomy as compact tuples
     * [id, parent, name, slug, count], sorted by saved order then name.
     *
     * Uses get_terms() (not raw SQL) so multilingual plugins (WPML/Polylang)
     * still scope the list to the current admin language.
     */
    public function get_terms(WP_REST_Request $request)
    {
        global $wpdb;

        $taxonomy = $request['taxonomy'];
        $tax      = $this->resolve_taxonomy($taxonomy);
        if (is_wp_error($tax)) {
            return $tax;
        }

        $terms = get_terms([
            'taxonomy'               => $taxonomy,
            'hide_empty'             => false,
            'orderby'                => 'none',
            'update_term_meta_cache' => false,
            'wpbean_me_skip_order'   => true,
        ]);

        if (is_wp_error($terms)) {
            return $terms;
        }

        // All 'order' values for the taxonomy in one query.
        $orders = [];
        $rows   = $wpdb->get_results($wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            "SELECT tm.term_id, tm.meta_value FROM {$wpdb->termmeta} tm
             INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_id = tm.term_id
             WHERE tt.taxonomy = %s AND tm.meta_key = %s",
            $taxonomy,
            WPBean_ME_Taxonomy_Order_Settings::META_KEY
        ));
        foreach ((array) $rows as $row) {
            if (! isset($orders[(int) $row->term_id])) {
                $orders[(int) $row->term_id] = (int) $row->meta_value;
            }
        }

        $hierarchical = (bool) $tax->hierarchical;
        $list         = [];
        foreach ($terms as $term) {
            $list[] = [
                (int) $term->term_id,
                $hierarchical ? (int) $term->parent : 0,
                wp_specialchars_decode($term->name, ENT_QUOTES),
                urldecode($term->slug),
                (int) $term->count,
                $orders[(int) $term->term_id] ?? PHP_INT_MAX,
            ];
        }
        unset($terms);

        usort($list, static function ($a, $b) {
            if ($a[5] !== $b[5]) {
                return $a[5] < $b[5] ? -1 : 1;
            }
            return strnatcasecmp($a[2], $b[2]);
        });

        foreach ($list as &$item) {
            array_pop($item); // drop the sort key — order is the array position
        }
        unset($item);

        return rest_ensure_response([
            'taxonomy' => $taxonomy,
            'terms'    => $list,
            'settings' => $this->settings_for_js($taxonomy),
        ]);
    }

    /*--------------------------------------------------------------
    # Save
    --------------------------------------------------------------*/

    /**
     * Body:
     *   groups: [{ parent: int, ids: int[] }]   full ordered child list of every changed sibling group
     *   moves:  [{ id: int, parent: int }]      terms whose parent changed
     */
    public function save_terms(WP_REST_Request $request)
    {
        global $wpdb;

        $taxonomy = $request['taxonomy'];
        $tax      = $this->resolve_taxonomy($taxonomy);
        if (is_wp_error($tax)) {
            return $tax;
        }

        $settings = WPBean_ME_Taxonomy_Order_Settings::get($taxonomy);
        $groups   = is_array($request['groups']) ? $request['groups'] : [];
        $moves    = is_array($request['moves']) ? $request['moves'] : [];

        // Current parent of every term in the taxonomy (term_id => parent).
        $parent_of = [];
        $rows      = $wpdb->get_results($wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            "SELECT term_id, parent FROM {$wpdb->term_taxonomy} WHERE taxonomy = %s",
            $taxonomy
        ));
        foreach ((array) $rows as $row) {
            $parent_of[(int) $row->term_id] = (int) $row->parent;
        }

        /* ── Validate re-parenting ─────────────────────────────────── */
        $final = $parent_of;
        $moved = [];

        foreach ($moves as $move) {
            $id     = isset($move['id']) ? absint($move['id']) : 0;
            $parent = isset($move['parent']) ? absint($move['parent']) : 0;

            if (! isset($parent_of[$id]) || $parent_of[$id] === $parent) {
                continue;
            }
            if (! $tax->hierarchical || $settings['lock_hierarchy']) {
                return new WP_Error('hierarchy_locked', __('Changing parents is not allowed for this taxonomy.', 'wpb-accordion-menu-or-category'), ['status' => 400]);
            }
            if ($parent === $id || ($parent && ! isset($parent_of[$parent]))) {
                return new WP_Error('invalid_parent', __('Invalid parent term.', 'wpb-accordion-menu-or-category'), ['status' => 400]);
            }
            $final[$id] = $parent;
            $moved[]    = $id;
        }

        if ($moved) {
            $error = $this->validate_tree($final, $moved, (int) $settings['max_depth']);
            if (is_wp_error($error)) {
                return $error;
            }

            // Two-phase re-parent: detach to the root first, then attach to the
            // final parent. Every intermediate state is then a subset of the
            // (acyclic) final tree, so core's hierarchy-loop guard never fires
            // and silently rewrites a parent mid-save.
            foreach ($moved as $id) {
                if (0 !== $final[$id]) {
                    $r = wp_update_term($id, $taxonomy, ['parent' => 0]);
                    if (is_wp_error($r)) {
                        return $r;
                    }
                }
            }
            foreach ($moved as $id) {
                $r = wp_update_term($id, $taxonomy, ['parent' => $final[$id]]);
                if (is_wp_error($r)) {
                    return $r;
                }
            }
        }

        /* ── Order ─────────────────────────────────────────────────── */
        $new_order = [];
        foreach ($groups as $group) {
            $ids = isset($group['ids']) && is_array($group['ids']) ? $group['ids'] : [];
            $i   = 0;
            foreach ($ids as $id) {
                $id = absint($id);
                if (isset($parent_of[$id]) && ! isset($new_order[$id])) {
                    $new_order[$id] = $i++;
                }
            }
        }

        $changed = [];
        if ($new_order) {
            $existing = [];
            $dupes    = [];
            $rows     = $wpdb->get_results($wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
                "SELECT tm.term_id, tm.meta_value FROM {$wpdb->termmeta} tm
                 INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_id = tm.term_id
                 WHERE tt.taxonomy = %s AND tm.meta_key = %s",
                $taxonomy,
                WPBean_ME_Taxonomy_Order_Settings::META_KEY
            ));
            foreach ((array) $rows as $row) {
                $tid = (int) $row->term_id;
                if (isset($existing[$tid])) {
                    $dupes[$tid] = true;
                }
                $existing[$tid] = (string) $row->meta_value;
            }

            foreach ($new_order as $id => $order) {
                if (! isset($existing[$id]) || isset($dupes[$id]) || $existing[$id] !== (string) $order) {
                    $changed[$id] = $order;
                }
            }

            $this->bulk_write_order($changed);
        }

        if ($groups || $moved) {
            WPBean_ME_Taxonomy_Order_Settings::update($taxonomy, ['ordered' => true]);
        }

        wp_cache_set_terms_last_changed();

        /**
         * Fires after a taxonomy's term order was saved from the Taxonomy Order screen.
         *
         * @param string $taxonomy
         * @param int[]  $changed_ids Terms whose 'order' meta was rewritten.
         * @param int[]  $moved_ids   Terms whose parent changed.
         */
        do_action('wpbean_me_taxonomy_order_saved', $taxonomy, array_keys($changed), $moved);

        return rest_ensure_response([
            'updated'  => count($changed),
            'moved'    => count($moved),
            'settings' => $this->settings_for_js($taxonomy),
        ]);
    }

    /**
     * Rejects cycles and (when a max depth is set) moves that would push any
     * term in a moved branch deeper than allowed.
     *
     * @param array<int,int> $final term_id => parent after the moves
     * @param int[]          $moved
     * @return true|WP_Error
     */
    private function validate_tree(array $final, array $moved, int $max_depth)
    {
        $limit = count($final) + 1;

        // Depth (root = 1) of a node, walking up; detects cycles.
        $depth_of = static function (int $id) use ($final, $limit) {
            $depth = 1;
            $seen  = [$id => true];
            while (! empty($final[$id])) {
                $id = $final[$id];
                if (isset($seen[$id]) || ++$depth > $limit) {
                    return -1;
                }
                $seen[$id] = true;
            }
            return $depth;
        };

        $children = [];
        if ($max_depth > 0) {
            foreach ($final as $id => $parent) {
                $children[$parent][] = $id;
            }
        }

        foreach ($moved as $id) {
            $depth = $depth_of($id);
            if ($depth < 0) {
                return new WP_Error('hierarchy_loop', __('A term cannot be moved inside its own sub-terms.', 'wpb-accordion-menu-or-category'), ['status' => 400]);
            }

            if ($max_depth > 0) {
                // Height of the moved branch (iterative BFS).
                $height = 0;
                $level  = [$id];
                while ($level && $height <= $limit) {
                    $height++;
                    $next = [];
                    foreach ($level as $node) {
                        if (! empty($children[$node])) {
                            array_push($next, ...$children[$node]);
                        }
                    }
                    $level = $next;
                }
                if ($depth + $height - 1 > $max_depth) {
                    return new WP_Error(
                        'max_depth',
                        /* translators: %d: maximum number of levels */
                        sprintf(__('This move exceeds the maximum depth of %d levels.', 'wpb-accordion-menu-or-category'), $max_depth),
                        ['status' => 400]
                    );
                }
            }
        }

        return true;
    }

    /**
     * Replaces the 'order' meta of the given terms with chunked bulk
     * DELETE + multi-row INSERT, then invalidates each term's meta cache.
     *
     * @param array<int,int> $orders term_id => order
     */
    private function bulk_write_order(array $orders): void
    {
        global $wpdb;

        if (! $orders) {
            return;
        }

        $key = WPBean_ME_Taxonomy_Order_Settings::META_KEY;

        foreach (array_chunk($orders, self::CHUNK, true) as $chunk) {
            $ids          = array_map('intval', array_keys($chunk));
            $placeholders = implode(',', array_fill(0, count($ids), '%d'));

            // $placeholders is only "%d,%d,..."; every value goes through prepare().
            // phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQLPlaceholders, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $wpdb->query($wpdb->prepare(
                "DELETE FROM {$wpdb->termmeta} WHERE meta_key = %s AND term_id IN ($placeholders)",
                array_merge([$key], $ids)
            ));
            // phpcs:enable

            $values = [];
            $params = [];
            foreach ($chunk as $id => $order) {
                $values[] = '(%d, %s, %s)';
                array_push($params, (int) $id, $key, (string) (int) $order);
            }

            // $values is only "(%d, %s, %s)" groups; every value goes through prepare().
            // phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQLPlaceholders, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
            $wpdb->query($wpdb->prepare(
                "INSERT INTO {$wpdb->termmeta} (term_id, meta_key, meta_value) VALUES " . implode(',', $values),
                $params
            ));
            // phpcs:enable

            foreach ($ids as $id) {
                wp_cache_delete($id, 'term_meta');
            }
        }
    }

    /*--------------------------------------------------------------
    # Settings / reset
    --------------------------------------------------------------*/

    public function save_settings(WP_REST_Request $request)
    {
        $taxonomy = $request['taxonomy'];
        $tax      = $this->resolve_taxonomy($taxonomy);
        if (is_wp_error($tax)) {
            return $tax;
        }

        $map    = ['autoSort' => 'auto_sort', 'maxDepth' => 'max_depth', 'lockHierarchy' => 'lock_hierarchy'];
        $values = [];
        foreach ($map as $js => $php) {
            if (null !== $request->get_param($js)) {
                $values[$php] = $request->get_param($js);
            }
        }

        WPBean_ME_Taxonomy_Order_Settings::update($taxonomy, $values);
        wp_cache_set_terms_last_changed();

        return rest_ensure_response($this->settings_for_js($taxonomy));
    }

    public function reset_order(WP_REST_Request $request)
    {
        global $wpdb;

        $taxonomy = $request['taxonomy'];
        $tax      = $this->resolve_taxonomy($taxonomy);
        if (is_wp_error($tax)) {
            return $tax;
        }

        $key = WPBean_ME_Taxonomy_Order_Settings::META_KEY;
        $ids = array_map('intval', (array) $wpdb->get_col($wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            "SELECT DISTINCT tm.term_id FROM {$wpdb->termmeta} tm
             INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_id = tm.term_id
             WHERE tt.taxonomy = %s AND tm.meta_key = %s",
            $taxonomy,
            $key
        )));

        foreach (array_chunk($ids, self::CHUNK) as $chunk) {
            $placeholders = implode(',', array_fill(0, count($chunk), '%d'));
            // $placeholders is only "%d,%d,..."; every value goes through prepare().
            // phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQLPlaceholders, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $wpdb->query($wpdb->prepare(
                "DELETE FROM {$wpdb->termmeta} WHERE meta_key = %s AND term_id IN ($placeholders)",
                array_merge([$key], $chunk)
            ));
            // phpcs:enable
            foreach ($chunk as $id) {
                wp_cache_delete($id, 'term_meta');
            }
        }

        WPBean_ME_Taxonomy_Order_Settings::update($taxonomy, ['ordered' => false]);
        wp_cache_set_terms_last_changed();

        do_action('wpbean_me_taxonomy_order_reset', $taxonomy);

        return rest_ensure_response([
            'reset'    => count($ids),
            'settings' => $this->settings_for_js($taxonomy),
        ]);
    }
}
