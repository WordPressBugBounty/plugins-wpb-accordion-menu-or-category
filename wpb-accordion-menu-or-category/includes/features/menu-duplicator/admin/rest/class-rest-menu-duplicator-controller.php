<?php

if (! defined('ABSPATH')) {
    exit;
}

/**
 * REST controller backing the Menu Duplicator feature's two actions:
 * duplicating an entire menu under a new name, and duplicating a single
 * menu item in place. Both reuse wp_update_nav_menu_item() (core's own
 * nav-menu API) so duplicates behave exactly like menu items created by
 * hand — same validation, same post type, same meta keys.
 *
 * Any custom meta another feature stores on a menu item (a Menu Icons
 * assignment, a Conditional Menus item rule, etc.) is copied across too —
 * see copy_item_meta() — and both actions fire a
 * `wpbean_me_menu_item_duplicated` hook afterwards so a feature that stores
 * its per-item data outside post meta can extend the copy.
 */
class WPBean_ME_REST_Menu_Duplicator_Controller extends WP_REST_Controller
{
    protected $namespace = 'wpbean-menu-extender/v1';
    protected $rest_base = 'menu-duplicator';

    public function register_routes()
    {
        register_rest_route($this->namespace, '/' . $this->rest_base . '/duplicate-menu', [
            [
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => [$this, 'duplicate_menu'],
                'permission_callback' => [$this, 'permissions_check'],
                'args'                => [
                    'menu_id' => [
                        'required'          => true,
                        'type'              => 'integer',
                        'sanitize_callback' => 'absint',
                    ],
                    'name'    => [
                        'required'          => false,
                        'type'              => 'string',
                        'sanitize_callback' => 'sanitize_text_field',
                    ],
                ],
            ],
        ]);

        register_rest_route($this->namespace, '/' . $this->rest_base . '/duplicate-item', [
            [
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => [$this, 'duplicate_item'],
                'permission_callback' => [$this, 'permissions_check'],
                'args'                => [
                    'item_id' => [
                        'required'          => true,
                        'type'              => 'integer',
                        'sanitize_callback' => 'absint',
                    ],
                ],
            ],
        ]);
    }

    /**
     * Matches the capability nav-menus.php itself requires — narrower than
     * the manage_options used by the plugin's own settings screens, since
     * this acts on menu content rather than plugin configuration.
     */
    public function permissions_check()
    {
        return current_user_can('edit_theme_options');
    }

    public function duplicate_menu(WP_REST_Request $request)
    {
        $menu_id = (int) $request->get_param('menu_id');
        $menu    = wp_get_nav_menu_object($menu_id);

        if (! $menu) {
            return new WP_Error('invalid_menu', __('That menu could not be found.', 'wpb-accordion-menu-or-category'), ['status' => 404]);
        }

        $requested_name = trim((string) $request->get_param('name'));
        $base_name      = '' !== $requested_name
            ? $requested_name
            /* translators: %s: original menu name */
            : sprintf(__('%s (Copy)', 'wpb-accordion-menu-or-category'), $menu->name);

        $final_name = $this->unique_menu_name($base_name);

        $new_menu_id = wp_create_nav_menu($final_name);
        if (is_wp_error($new_menu_id)) {
            return $new_menu_id;
        }

        $items = wp_get_nav_menu_items($menu_id, ['orderby' => 'menu_order', 'order' => 'ASC']);
        $items = is_array($items) ? $items : [];

        $id_map = [];
        $remaining = $items;
        $max_passes = count($items) + 1;

        for ($pass = 0; $pass < $max_passes && ! empty($remaining); $pass++) {
            $next_remaining = [];

            foreach ($remaining as $item) {
                $parent = (int) $item->menu_item_parent;

                if (0 !== $parent && ! isset($id_map[$parent])) {
                    $next_remaining[] = $item;
                    continue;
                }

                $new_item_id = $this->create_duplicate_item(
                    $new_menu_id,
                    $item,
                    $parent ? $id_map[$parent] : 0,
                    $item->title,
                    (int) $item->menu_order
                );

                if (is_wp_error($new_item_id)) {
                    $this->rollback_menu($new_menu_id, $id_map);
                    return $new_item_id;
                }

                $id_map[$item->ID] = $new_item_id;
                $this->copy_item_meta($item->ID, $new_item_id);

                /**
                 * Fires after a menu item has been duplicated (either as part
                 * of a whole-menu duplicate, or a single-item duplicate).
                 *
                 * @param int $new_item_id The newly created menu item's ID.
                 * @param int $source_item_id The menu item it was copied from.
                 * @param int $menu_id The menu the new item belongs to.
                 */
                do_action('wpbean_me_menu_item_duplicated', $new_item_id, $item->ID, $new_menu_id);
            }

            $remaining = $next_remaining;
        }

        // Safety net: items whose parent never resolved (e.g. a corrupt
        // parent chain) are attached at the top level rather than dropped.
        foreach ($remaining as $item) {
            $new_item_id = $this->create_duplicate_item($new_menu_id, $item, 0, $item->title, (int) $item->menu_order);
            if (! is_wp_error($new_item_id)) {
                $id_map[$item->ID] = $new_item_id;
                $this->copy_item_meta($item->ID, $new_item_id);
                do_action('wpbean_me_menu_item_duplicated', $new_item_id, $item->ID, $new_menu_id);
            }
        }

        do_action('wpbean_me_menu_duplicated', $new_menu_id, $menu_id);

        return rest_ensure_response([
            'id'      => $new_menu_id,
            'name'    => $final_name,
            'editUrl' => admin_url('nav-menus.php?action=edit&menu=' . $new_menu_id),
        ]);
    }

    public function duplicate_item(WP_REST_Request $request)
    {
        $item_id = (int) $request->get_param('item_id');
        $item    = get_post($item_id);

        if (! $item || 'nav_menu_item' !== $item->post_type) {
            return new WP_Error('invalid_item', __('That menu item could not be found.', 'wpb-accordion-menu-or-category'), ['status' => 404]);
        }

        $menu_terms = wp_get_object_terms($item_id, 'nav_menu');
        if (is_wp_error($menu_terms) || empty($menu_terms)) {
            return new WP_Error('item_has_no_menu', __('That menu item is not attached to a menu.', 'wpb-accordion-menu-or-category'), ['status' => 400]);
        }

        $menu_id = (int) $menu_terms[0]->term_id;
        $setup   = wp_setup_nav_menu_item(clone $item);

        // Shift every item after this one down by one position, then insert
        // the duplicate right after the original — matches user expectation
        // ("duplicate" appears next to what it was duplicated from) instead
        // of always landing at the bottom of the menu.
        $original_order = (int) $item->menu_order;
        $siblings       = wp_get_nav_menu_items($menu_id, ['orderby' => 'menu_order', 'order' => 'ASC']);
        $siblings       = is_array($siblings) ? $siblings : [];

        foreach ($siblings as $sibling) {
            if ((int) $sibling->menu_order > $original_order) {
                wp_update_post(['ID' => $sibling->ID, 'menu_order' => (int) $sibling->menu_order + 1]);
            }
        }

        $title_suffix = ' ' . __('(Copy)', 'wpb-accordion-menu-or-category');
        $new_item_id  = $this->create_duplicate_item(
            $menu_id,
            $setup,
            (int) $setup->menu_item_parent,
            $setup->title,
            $original_order + 1,
            $title_suffix
        );

        if (is_wp_error($new_item_id)) {
            return $new_item_id;
        }

        $this->copy_item_meta($item_id, $new_item_id);
        do_action('wpbean_me_menu_item_duplicated', $new_item_id, $item_id, $menu_id);

        require_once ABSPATH . 'wp-admin/includes/nav-menu.php';
        require_once ABSPATH . 'wp-admin/includes/class-walker-nav-menu-edit.php';

        $new_post  = get_post($new_item_id);
        $menu_item = wp_setup_nav_menu_item($new_post);
        $menu_item->title = '' === $menu_item->title ? __('Menu Item', 'wpb-accordion-menu-or-category') : $menu_item->title;
        $menu_item->label = $menu_item->title;

        /** This filter is documented in wp-admin/includes/nav-menu.php */
        $walker_class_name = apply_filters('wp_edit_nav_menu_walker', 'Walker_Nav_Menu_Edit', $menu_id);
        if (! class_exists($walker_class_name)) {
            $walker_class_name = 'Walker_Nav_Menu_Edit';
        }

        $render_args = (object) [
            'after'       => '',
            'before'      => '',
            'link_after'  => '',
            'link_before' => '',
            'walker'      => new $walker_class_name(),
        ];

        $html = walk_nav_menu_tree([$menu_item], 0, $render_args);

        return rest_ensure_response([
            'id'   => $new_item_id,
            'html' => $html,
        ]);
    }

    /**
     * Appends " (2)", " (3)"… until the name is free. wp_create_nav_menu()
     * itself rejects an exact duplicate name, so this avoids that round trip
     * failing in the common case (duplicating the same menu twice).
     */
    private function unique_menu_name(string $base_name): string
    {
        $candidate = $base_name;
        $suffix    = 2;

        while (wp_get_nav_menu_object($candidate) && $suffix < 100) {
            $candidate = $base_name . ' (' . $suffix . ')';
            $suffix++;
        }

        return $candidate;
    }

    /**
     * @param object $source Either a WP_Post (menu_order present as a native
     *                        field) or a wp_setup_nav_menu_item()-decorated
     *                        object — both expose object_id/object/type/url/
     *                        description/attr_title/target/classes/xfn.
     */
    private function create_duplicate_item($new_menu_id, $source, int $new_parent_id, string $title, int $position, string $title_suffix = '')
    {
        $args = [
            'menu-item-object-id'   => $source->object_id,
            'menu-item-object'      => $source->object,
            'menu-item-parent-id'   => $new_parent_id,
            'menu-item-position'    => $position,
            'menu-item-type'        => $source->type,
            'menu-item-title'       => $title . $title_suffix,
            'menu-item-url'         => $source->url,
            'menu-item-description' => $source->description,
            'menu-item-attr-title'  => $source->attr_title,
            'menu-item-target'      => $source->target,
            'menu-item-classes'     => implode(' ', array_filter((array) $source->classes)),
            'menu-item-xfn'         => $source->xfn,
            'menu-item-status'      => 'publish',
        ];

        return wp_update_nav_menu_item((int) $new_menu_id, 0, $args);
    }

    /**
     * Copies every non-core meta key from one menu item to another. Core's
     * own `_menu_item_*` keys are already written by wp_update_nav_menu_item()
     * from the args passed to it, so re-copying them here would just repeat
     * that write (harmlessly, but pointlessly) — skipped for clarity.
     */
    private function copy_item_meta(int $from_id, int $to_id): void
    {
        $meta = get_post_meta($from_id);

        if (! is_array($meta)) {
            return;
        }

        foreach ($meta as $key => $values) {
            if (0 === strpos($key, '_menu_item_') || in_array($key, ['_edit_lock', '_edit_last'], true)) {
                continue;
            }

            foreach ((array) $values as $value) {
                add_post_meta($to_id, $key, maybe_unserialize($value));
            }
        }
    }

    /**
     * Cleans up a partially-duplicated menu after a mid-loop failure so a
     * failed duplicate doesn't leave an empty menu + orphaned items behind.
     *
     * @param array<int,int> $id_map source item ID => created item ID
     */
    private function rollback_menu(int $new_menu_id, array $id_map): void
    {
        foreach ($id_map as $new_item_id) {
            wp_delete_post($new_item_id, true);
        }

        wp_delete_nav_menu($new_menu_id);
    }
}
