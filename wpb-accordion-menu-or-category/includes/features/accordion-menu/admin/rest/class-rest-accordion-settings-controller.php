<?php
defined('ABSPATH') || exit;

/**
 * REST controller for the Accordion Menu feature's global settings
 * (defaults applied across all accordions — as opposed to the per-accordion
 * config handled by WPBean_ME_REST_Settings_Controller).
 *
 * Stored as a single JSON blob in one wp_option, same shape as
 * WPBean_ME_REST_Plugin_Settings_Controller. Field keys match the legacy
 * wpb-accordion-menu-or-category-pro settings page one-to-one so
 * wpbean_me_get_option() keeps resolving values without any data migration.
 */
class WPBean_ME_REST_Accordion_Settings_Controller extends WP_REST_Controller
{
    protected $namespace = 'wpbean-menu-extender/v1';
    protected $rest_base = 'accordion-settings';

    private const OPTION_KEY = 'wpbean_me_accordion_settings';

    // Defaults live in wpbean_me_accordion_settings_defaults() (includes/functions.php),
    // shared with wpbean_me_get_option()'s free-licence fallback.

    /**
     * Fields the legacy frontend code reads with `=== '1'` string comparisons
     * (weDevs CSF's switcher storage format), so they must round-trip through
     * wp_options as the string '1' / '0' rather than a native bool.
     */
    private const SWITCHER_KEYS = [
        'cat_parent_open',
        'all_cats_open',
        'current_cat_open',
        'current_cats_at_top',
        'cat_desc_for_title_attr',
        'cat_force_admin_scripts',
        'menu_parent_open',
        'all_level_menu_open',
        'current_menu_open',
        'menu_term_count',
        'posts_parent_open',
        'current_post_open',
        'wpbean_me_load_style',
        'wpbean_me_click_effect',
        'wpbean_me_load_font_awesome',
        'wpbean_me_load_themify_icons',
        'wpbean_me_ajax_refresh_accordion',
        'wpbean_me_show_edit_shortcode',
        'wpbean_me_force_script_load',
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
        $settings = wp_parse_args(is_array($saved) ? $saved : [], wpbean_me_accordion_settings_defaults());

        foreach (self::SWITCHER_KEYS as $key) {
            $settings[$key] = (bool) $settings[$key];
        }

        return rest_ensure_response($settings);
    }

    public function update_settings(WP_REST_Request $request)
    {
        // The whole Accordion Settings page is Pro-only.
        if (! wpbean_me_is_pro()) {
            return new WP_Error(
                'wpbean_me_pro_required',
                __('Accordion Settings are available in the Pro version.', 'wpb-accordion-menu-or-category'),
                ['status' => 403]
            );
        }

        $body = $request->get_json_params();

        if (! is_array($body)) {
            return new WP_Error(
                'invalid_data',
                __('Invalid settings data.', 'wpb-accordion-menu-or-category'),
                ['status' => 400]
            );
        }

        $saved = [];
        foreach (wpbean_me_accordion_settings_defaults() as $key => $default) {
            if (! array_key_exists($key, $body)) {
                continue;
            }

            $value = $body[$key];

            if (in_array($key, self::SWITCHER_KEYS, true)) {
                $saved[$key] = $value ? '1' : '0';
            } elseif (is_array($default)) {
                $saved[$key] = array_map('sanitize_text_field', array_values((array) $value));
            } elseif (is_int($default)) {
                $saved[$key] = intval($value);
            } else {
                $saved[$key] = sanitize_text_field((string) $value);
            }
        }

        update_option(self::OPTION_KEY, $saved, false);

        return $this->get_settings();
    }
}
