<?php
defined('ABSPATH') || exit;

/**
 * Per-menu-item conditions (Pro). Unlike the location-level rules table,
 * each menu item can only ever have one condition set, stored directly on
 * the nav_menu_item post as postmeta (see META_KEY) — no separate CRUD
 * concept, just get/replace for one item.
 */
class WPBean_ME_REST_Menu_Item_Conditions_Controller extends WP_REST_Controller
{
    protected $namespace = 'wpbean-menu-extender/v1';
    protected $rest_base = 'menu-item-conditions';

    const META_KEY = '_wpbean_me_item_conditions';

    public function register_routes()
    {
        register_rest_route($this->namespace, '/' . $this->rest_base . '/(?P<id>\d+)', [
            [
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => [$this, 'get_item'],
                'permission_callback' => [$this, 'permissions_check'],
            ],
            [
                'methods'             => WP_REST_Server::EDITABLE,
                'callback'            => [$this, 'update_item'],
                'permission_callback' => [$this, 'permissions_check'],
            ],
        ]);
    }

    /**
     * Pro-only, enforced server-side regardless of what the client sends —
     * the admin UI that talks to this endpoint is never even enqueued for
     * non-premium sites (see class-conditional-menus-nav-menu-items-integration.php),
     * but this is the actual gate.
     */
    public function permissions_check()
    {
        if (! current_user_can('manage_options')) {
            return false;
        }

        return function_exists('wpbean_me_fs') && wpbean_me_fs()->is_paying_or_trial();
    }

    private function get_menu_item($id)
    {
        $post = get_post(absint($id));

        if (! $post || 'nav_menu_item' !== $post->post_type) {
            return null;
        }

        return $post;
    }

    public function get_item($request)
    {
        $item = $this->get_menu_item($request['id']);

        if (! $item) {
            return new WP_Error('not_found', __('Menu item not found.', 'wpb-accordion-menu-or-category'), ['status' => 404]);
        }

        return rest_ensure_response($this->read_conditions($item->ID));
    }

    public function update_item($request)
    {
        $item = $this->get_menu_item($request['id']);

        if (! $item) {
            return new WP_Error('not_found', __('Menu item not found.', 'wpb-accordion-menu-or-category'), ['status' => 404]);
        }

        $body       = $request->get_json_params() ?? [];
        $match_type = sanitize_key($body['match_type'] ?? 'all');
        $match_type = in_array($match_type, ['all', 'any'], true) ? $match_type : 'all';
        $config     = WPBean_ME_Conditional_Menu_Config_Sanitizer::sanitize($body['config'] ?? []);

        if (empty($config['conditions'])) {
            delete_post_meta($item->ID, self::META_KEY);
        } else {
            update_post_meta($item->ID, self::META_KEY, wp_json_encode([
                'version'    => 1,
                'matchType'  => $match_type,
                'conditions' => $config['conditions'],
            ]));
        }

        return rest_ensure_response($this->read_conditions($item->ID));
    }

    private function read_conditions(int $item_id): array
    {
        $raw = get_post_meta($item_id, self::META_KEY, true);
        $data = $raw ? json_decode($raw, true) : null;

        if (! is_array($data)) {
            $data = ['version' => 1, 'matchType' => 'all', 'conditions' => []];
        }

        return [
            'id'         => $item_id,
            'match_type' => in_array($data['matchType'] ?? 'all', ['all', 'any'], true) ? $data['matchType'] : 'all',
            'config'     => ['version' => 1, 'conditions' => $data['conditions'] ?? []],
        ];
    }
}
