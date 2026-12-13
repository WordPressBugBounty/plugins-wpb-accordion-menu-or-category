<?php
defined('ABSPATH') || exit;

/**
 * REST controller for the Menu Icons feature's own settings — the default
 * icon type offered when adding an icon to a menu item, plus the Icon
 * Display Mode (automatic vs. manual) and, when automatic, the
 * position/size/gap/vertical-align/hide-label options WPBean_ME_Menu_Icons_Auto_Render
 * reads to inject icons into every wp_nav_menu() output on the site.
 * Exposed via a small modal on the Plugin Settings screen's "Menu Icons"
 * card (see IconSettingsModal.jsx) rather than a full settings page.
 */
class WPBean_ME_REST_Menu_Icons_Settings_Controller extends WP_REST_Controller
{
    protected $namespace = 'wpbean-menu-extender/v1';
    protected $rest_base = 'menu-icons-settings';

    private const OPTION_KEY = 'wpbean_me_menu_icons_settings';

    private const DEFAULTS = [
        'icon_type'      => 'font',
        'display_mode'   => 'automatic',
        'position'       => 'before',
        'size'           => 1,
        'size_unit'      => 'em',
        'gap'            => 0.35,
        'gap_unit'       => 'em',
        'vertical_align' => 'middle',
        'hide_label'     => false,
    ];

    /**
     * Every field in the Menu Icons Settings modal — the Icon Display Mode and its
     * display options. On a free licence a save keeps their stored values
     * (so they apply again once Pro is active) and
     * wpbean_me_get_*_display_settings() renders with the defaults.
     */
    private const PRO_ONLY_KEYS = [
        'display_mode',
        'position',
        'size',
        'size_unit',
        'gap',
        'gap_unit',
        'vertical_align',
        'hide_label',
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
        $saved = get_option(self::OPTION_KEY, null);

        // Sites that configured "Menu Icon Type" in Accordion Settings
        // before it moved here keep their value on first load.
        if (! is_array($saved)) {
            $saved = ['icon_type' => wpbean_me_get_option('menu_icon_type', 'font')];
        }

        return rest_ensure_response(wp_parse_args($saved, self::DEFAULTS));
    }

    public function update_settings(WP_REST_Request $request)
    {
        $body = $request->get_json_params();

        if (! is_array($body)) {
            return new WP_Error(
                'invalid_data',
                __('Invalid settings data.', 'wpb-accordion-menu-or-category'),
                ['status' => 400]
            );
        }

        $clean = $this->sanitize($body);

        if (! wpbean_me_is_pro()) {
            $current = $this->get_settings()->get_data();
            foreach (self::PRO_ONLY_KEYS as $key) {
                $clean[$key] = $current[$key];
            }
        }

        update_option(self::OPTION_KEY, $clean, false);

        return $this->get_settings();
    }

    /**
     * Sanitizes the icon_type/display_mode/position/size/vertical_align/
     * hide_label fields. WPBean_ME_REST_Categories_Icon_Settings_Controller
     * sanitizes the identical set of fields the same way (plus its own
     * taxonomies field) — kept as a separate method there since the two
     * controllers don't share a base class.
     */
    private function sanitize(array $body): array
    {
        $icon_type = isset($body['icon_type']) ? sanitize_key($body['icon_type']) : 'font';
        if (! in_array($icon_type, ['font', 'png'], true)) {
            $icon_type = 'font';
        }

        $display_mode = isset($body['display_mode']) ? sanitize_key($body['display_mode']) : 'automatic';
        if (! in_array($display_mode, ['automatic', 'manual'], true)) {
            $display_mode = 'automatic';
        }

        $position = isset($body['position']) ? sanitize_key($body['position']) : 'before';
        if (! in_array($position, ['before', 'after'], true)) {
            $position = 'before';
        }

        $vertical_align = isset($body['vertical_align']) ? sanitize_key($body['vertical_align']) : 'middle';
        if (! in_array($vertical_align, ['top', 'middle', 'bottom'], true)) {
            $vertical_align = 'middle';
        }

        $size = isset($body['size']) ? (float) $body['size'] : 1;
        $size = $size > 0 ? min(1000, $size) : 1;

        $size_unit = isset($body['size_unit']) ? sanitize_key($body['size_unit']) : 'em';
        if (! in_array($size_unit, ['em', 'rem', 'px', '%'], true)) {
            $size_unit = 'em';
        }

        $gap = isset($body['gap']) ? (float) $body['gap'] : 0.35;
        $gap = $gap >= 0 ? min(1000, $gap) : 0.35;

        $gap_unit = isset($body['gap_unit']) ? sanitize_key($body['gap_unit']) : 'em';
        if (! in_array($gap_unit, ['em', 'rem', 'px', '%'], true)) {
            $gap_unit = 'em';
        }

        return [
            'icon_type'      => $icon_type,
            'display_mode'   => $display_mode,
            'position'       => $position,
            'size'           => $size,
            'size_unit'      => $size_unit,
            'gap'            => $gap,
            'gap_unit'       => $gap_unit,
            'vertical_align' => $vertical_align,
            'hide_label'     => ! empty($body['hide_label']),
        ];
    }
}
