<?php
defined('ABSPATH') || exit;

class WPBean_ME_REST_Plugin_Settings_Controller extends WP_REST_Controller
{
    protected $namespace = 'wpbean-menu-extender/v1';
    protected $rest_base = 'plugin-settings';

    private const OPTION_KEY = 'wpbean_me_plugin_settings';

    private const DEFAULTS = [
        'accordion_menu'    => true,
        'sticky_menu'       => false,
        'conditional_menus' => false,
        'menu_icons'        => false,
        'categories_icon'   => false,
        'menu_cart'         => false,
        'login_logout_menu' => false,
        'floating_menu'     => false,
        'menu_duplicator'   => false,
        'bulk_custom_links' => false,
        'taxonomy_order'    => false,
        'import_export_menu' => false,
    ];

    public function register_routes()
    {
        register_rest_route($this->namespace, '/' . $this->rest_base, [
            [
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => [$this, 'get_settings'],
                'permission_callback' => [$this, 'permissions_check'],
            ],
            [
                'methods'             => WP_REST_Server::EDITABLE,
                'callback'            => [$this, 'update_settings'],
                'permission_callback' => [$this, 'permissions_check'],
            ],
        ]);
    }

    public function permissions_check()
    {
        return current_user_can('manage_options');
    }

    public function get_settings()
    {
        $saved    = get_option(self::OPTION_KEY, []);
        $settings = wp_parse_args(is_array($saved) ? $saved : [], self::DEFAULTS);
        return rest_ensure_response($settings);
    }

    public function update_settings(WP_REST_Request $request)
    {
        $body = $request->get_json_params();

        if (empty($body) || ! is_array($body)) {
            return new WP_Error(
                'invalid_data',
                __('Invalid settings data.', 'wpb-accordion-menu-or-category'),
                ['status' => 400]
            );
        }

        $saved = [];
        foreach (self::DEFAULTS as $key => $default) {
            if (array_key_exists($key, $body)) {
                $saved[$key] = (bool) $body[$key];
            }
        }

        update_option(self::OPTION_KEY, $saved, false);

        $merged = wp_parse_args($saved, self::DEFAULTS);
        return rest_ensure_response($merged);
    }

    /**
     * Returns the saved feature settings merged with defaults.
     * Useful for other PHP code that needs to check if a feature is enabled.
     */
    public static function get_option(string $key = '')
    {
        $saved    = get_option(self::OPTION_KEY, []);
        $settings = wp_parse_args(is_array($saved) ? $saved : [], self::DEFAULTS);

        if ($key !== '') {
            return $settings[$key] ?? (self::DEFAULTS[$key] ?? null);
        }

        return $settings;
    }
}
