<?php
defined('ABSPATH') || exit;

/**
 * REST controller for the Menu Cart feature's settings — which registered
 * nav menu location(s) get the cart, its display options, and the Pro-only
 * dropdown/AJAX/customization options. Exposed via a small modal on the
 * Plugin Settings screen's "Menu Cart" card (see MenuCartSettingsModal.jsx)
 * rather than a full settings page, the same shape as
 * WPBean_ME_REST_Menu_Icons_Settings_Controller.
 */
class WPBean_ME_REST_Menu_Cart_Settings_Controller extends WP_REST_Controller
{
    protected $namespace = 'wpbean-menu-extender/v1';
    protected $rest_base = 'menu-cart-settings';

    private const OPTION_KEY = 'wpbean_me_menu_cart_settings';

    /**
     * Settings that only take effect on a paying/trial licence. Enforced
     * server-side (reset to their default below) in addition to the modal
     * UI disabling them, since the REST route can be hit directly.
     */
    /**
     * Cart skins — keep in sync with SKINS in
     * src/features/menu-cart/admin/CartSkinPicker.jsx and the
     * `.wpbean-me-cart-skin-*` rules in menu-cart.scss.
     */
    public const SKINS = ['minimal', 'bubble', 'pill', 'outline', 'button', 'stacked'];

    /** Skins that need a paying/trial licence; fall back to 'minimal' otherwise. */
    public const PRO_SKINS = ['button', 'stacked'];

    private const PRO_ONLY_KEYS = [
        'cart_padding',
        'cart_border_style',
        'cart_border_width',
        'cart_border_color',
        'cart_border_hover_color',
        'cart_border_radius',
        'cart_bg_color',
        'cart_hover_bg_color',
        'cart_text_color',
        'cart_hover_text_color',
        'enable_flyout',
        'flyout_max_items',
        'flyout_item_truncate',
        'live_updates',
        'primary_color',
        'item_border_color',
        'custom_icon',
        'content_template',
        'empty_cart_text',
        'view_cart_text',
        'item_singular',
        'item_plural',
        'cart_page_id',
        'shop_page_id',
        'class_li',
        'class_link',
        'class_flyout_list',
        'class_flyout_item',
        'item_name_font_size',
        'item_name_font_weight',
        'item_name_color',
        'item_meta_font_size',
        'item_meta_color',
    ];

    /**
     * Inline tags allowed inside `content_template` — it's a display-only
     * badge string (icon/count/price/items placeholders), not rich content,
     * so only basic inline formatting + class/id hooks are permitted.
     */
    private const CONTENT_TEMPLATE_ALLOWED_HTML = [
        'span'   => ['class' => true, 'id' => true],
        'b'      => ['class' => true, 'id' => true],
        'strong' => ['class' => true, 'id' => true],
        'i'      => ['class' => true, 'id' => true],
        'em'     => ['class' => true, 'id' => true],
        'small'  => ['class' => true, 'id' => true],
        'mark'   => ['class' => true, 'id' => true],
        'br'     => [],
    ];

    private const DEFAULTS = [
        // Free
        'menu_locations'       => [],
        'always_show'          => true,
        'show_icon'            => true,
        'icon'                 => 'cart',
        'display_content'      => 'count',
        'alignment'            => 'inherit',
        'custom_class'         => '',
        'skin'                 => 'minimal',
        'skin_color'           => '',
        'match_theme_links'    => true,
        'spacing_before'       => 0,
        'spacing_after'        => 0,
        // Pro — Style
        'cart_padding'          => ['top' => '', 'right' => '', 'bottom' => '', 'left' => '', 'unit' => 'px'],
        'cart_border_style'     => 'solid',
        'cart_border_width'     => 0,
        'cart_border_color'     => '',
        'cart_border_hover_color' => '',
        'cart_border_radius'    => 0,
        'cart_bg_color'         => '',
        'cart_hover_bg_color'   => '',
        'cart_text_color'       => '',
        'cart_hover_text_color' => '',
        // Pro
        'enable_flyout'        => false,
        'flyout_max_items'     => 0,
        'flyout_item_truncate' => 0,
        'live_updates'         => false,
        'primary_color'        => '',
        'item_border_color'    => '',
        'custom_icon'          => ['id' => null, 'url' => ''],
        'content_template'     => '',
        'empty_cart_text'      => '',
        'view_cart_text'       => '',
        'item_singular'        => '',
        'item_plural'          => '',
        'cart_page_id'         => 0,
        'shop_page_id'         => 0,
        'class_li'             => '',
        'class_link'           => '',
        'class_flyout_list'    => '',
        'class_flyout_item'    => '',
        // Dropdown item typography
        'item_name_font_size'   => 0,
        'item_name_font_weight' => '',
        'item_name_color'       => '',
        'item_meta_font_size'   => 0,
        'item_meta_color'       => '',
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
        return rest_ensure_response(self::get_settings_option());
    }

    /**
     * Returns the saved Menu Cart settings merged with defaults. Used by
     * WPBean_ME_Menu_Cart_Auto_Render so the frontend renderer and this
     * REST controller share one definition of the settings shape/defaults.
     */
    public static function get_settings_option(): array
    {
        $saved = get_option(self::OPTION_KEY, []);
        return self::with_defaults(is_array($saved) ? $saved : []);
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

        update_option(self::OPTION_KEY, $this->sanitize($body), false);

        return $this->get_settings();
    }

    private static function with_defaults(array $saved): array
    {
        $merged = wp_parse_args($saved, self::DEFAULTS);

        if (! is_array($merged['custom_icon'])) {
            $merged['custom_icon'] = self::DEFAULTS['custom_icon'];
        }

        if (! is_array($merged['cart_padding'])) {
            $merged['cart_padding'] = self::DEFAULTS['cart_padding'];
        }

        return $merged;
    }

    /**
     * Sanitizes every field, then — for a free/non-trial licence — resets
     * every Pro-only key back to its default so a direct REST call can't
     * persist Pro behaviour on a free site.
     */
    private function sanitize(array $body): array
    {
        $out = self::DEFAULTS;

        $out['menu_locations'] = isset($body['menu_locations']) && is_array($body['menu_locations'])
            ? array_values(array_unique(array_map('sanitize_key', $body['menu_locations'])))
            : [];

        $out['always_show'] = ! empty($body['always_show']);
        $out['show_icon']   = ! empty($body['show_icon']);

        $icon = isset($body['icon']) ? sanitize_key($body['icon']) : 'cart';
        $out['icon'] = in_array($icon, ['cart', 'bag', 'basket', 'package'], true) ? $icon : 'cart';

        $display_content = isset($body['display_content']) ? sanitize_key($body['display_content']) : 'count';
        $out['display_content'] = in_array($display_content, ['count', 'price', 'both'], true) ? $display_content : 'count';

        $alignment = isset($body['alignment']) ? sanitize_key($body['alignment']) : 'inherit';
        $out['alignment'] = in_array($alignment, ['inherit', 'left', 'right'], true) ? $alignment : 'inherit';

        $out['custom_class'] = isset($body['custom_class']) ? sanitize_text_field($body['custom_class']) : '';

        $skin = isset($body['skin']) ? sanitize_key($body['skin']) : 'minimal';
        $out['skin'] = in_array($skin, self::SKINS, true) ? $skin : 'minimal';
        if (in_array($out['skin'], self::PRO_SKINS, true) && ! wpbean_me_is_pro()) {
            $out['skin'] = 'minimal';
        }

        $skin_color = isset($body['skin_color']) ? sanitize_hex_color($body['skin_color']) : '';
        $out['skin_color'] = $skin_color ? $skin_color : '';

        $out['match_theme_links'] = ! empty($body['match_theme_links']);
        $out['spacing_before']    = isset($body['spacing_before']) ? max(0, min(100, (int) $body['spacing_before'])) : 0;
        $out['spacing_after']     = isset($body['spacing_after']) ? max(0, min(100, (int) $body['spacing_after'])) : 0;

        $out['cart_padding'] = self::sanitize_spacing($body['cart_padding'] ?? null);

        $border_style = isset($body['cart_border_style']) ? sanitize_key($body['cart_border_style']) : 'solid';
        $out['cart_border_style'] = in_array($border_style, ['none', 'solid', 'dashed', 'dotted'], true) ? $border_style : 'solid';

        $out['cart_border_width']  = isset($body['cart_border_width']) ? max(0, min(20, (int) $body['cart_border_width'])) : self::DEFAULTS['cart_border_width'];
        $out['cart_border_radius'] = isset($body['cart_border_radius']) ? max(0, min(50, (int) $body['cart_border_radius'])) : self::DEFAULTS['cart_border_radius'];

        $cart_border_color = isset($body['cart_border_color']) ? sanitize_hex_color($body['cart_border_color']) : '';
        $out['cart_border_color'] = $cart_border_color ? $cart_border_color : '';

        $cart_border_hover_color = isset($body['cart_border_hover_color']) ? sanitize_hex_color($body['cart_border_hover_color']) : '';
        $out['cart_border_hover_color'] = $cart_border_hover_color ? $cart_border_hover_color : '';

        $cart_bg_color = isset($body['cart_bg_color']) ? sanitize_hex_color($body['cart_bg_color']) : '';
        $out['cart_bg_color'] = $cart_bg_color ? $cart_bg_color : '';

        $cart_hover_bg_color = isset($body['cart_hover_bg_color']) ? sanitize_hex_color($body['cart_hover_bg_color']) : '';
        $out['cart_hover_bg_color'] = $cart_hover_bg_color ? $cart_hover_bg_color : '';

        $cart_text_color = isset($body['cart_text_color']) ? sanitize_hex_color($body['cart_text_color']) : '';
        $out['cart_text_color'] = $cart_text_color ? $cart_text_color : '';

        $cart_hover_text_color = isset($body['cart_hover_text_color']) ? sanitize_hex_color($body['cart_hover_text_color']) : '';
        $out['cart_hover_text_color'] = $cart_hover_text_color ? $cart_hover_text_color : '';

        $out['enable_flyout'] = ! empty($body['enable_flyout']);
        $out['live_updates']  = ! empty($body['live_updates']);

        $out['flyout_max_items'] = isset($body['flyout_max_items']) ? max(0, min(50, (int) $body['flyout_max_items'])) : self::DEFAULTS['flyout_max_items'];
        $out['flyout_item_truncate'] = isset($body['flyout_item_truncate']) ? max(0, min(200, (int) $body['flyout_item_truncate'])) : self::DEFAULTS['flyout_item_truncate'];

        $primary_color = isset($body['primary_color']) ? sanitize_hex_color($body['primary_color']) : '';
        $out['primary_color'] = $primary_color ? $primary_color : '';

        $item_border_color = isset($body['item_border_color']) ? sanitize_hex_color($body['item_border_color']) : '';
        $out['item_border_color'] = $item_border_color ? $item_border_color : '';

        if (isset($body['custom_icon']) && is_array($body['custom_icon'])) {
            $out['custom_icon'] = [
                'id'  => isset($body['custom_icon']['id']) ? absint($body['custom_icon']['id']) : null,
                'url' => isset($body['custom_icon']['url']) ? esc_url_raw($body['custom_icon']['url']) : '',
            ];
        }

        $out['content_template'] = isset($body['content_template']) ? wp_kses($body['content_template'], self::CONTENT_TEMPLATE_ALLOWED_HTML) : '';
        $out['empty_cart_text']  = isset($body['empty_cart_text']) ? sanitize_text_field($body['empty_cart_text']) : '';
        $out['view_cart_text']   = isset($body['view_cart_text']) ? sanitize_text_field($body['view_cart_text']) : '';
        $out['item_singular']    = isset($body['item_singular']) ? sanitize_text_field($body['item_singular']) : '';
        $out['item_plural']      = isset($body['item_plural']) ? sanitize_text_field($body['item_plural']) : '';
        $out['cart_page_id']     = isset($body['cart_page_id']) ? absint($body['cart_page_id']) : 0;
        $out['shop_page_id']     = isset($body['shop_page_id']) ? absint($body['shop_page_id']) : 0;

        $out['class_li']          = isset($body['class_li']) ? sanitize_text_field($body['class_li']) : '';
        $out['class_link']        = isset($body['class_link']) ? sanitize_text_field($body['class_link']) : '';
        $out['class_flyout_list'] = isset($body['class_flyout_list']) ? sanitize_text_field($body['class_flyout_list']) : '';
        $out['class_flyout_item'] = isset($body['class_flyout_item']) ? sanitize_text_field($body['class_flyout_item']) : '';

        $out['item_name_font_size'] = isset($body['item_name_font_size']) ? max(0, min(72, (int) $body['item_name_font_size'])) : self::DEFAULTS['item_name_font_size'];
        $out['item_meta_font_size'] = isset($body['item_meta_font_size']) ? max(0, min(72, (int) $body['item_meta_font_size'])) : self::DEFAULTS['item_meta_font_size'];

        $item_name_font_weight = isset($body['item_name_font_weight']) ? sanitize_key($body['item_name_font_weight']) : '';
        $out['item_name_font_weight'] = in_array($item_name_font_weight, ['', '300', '400', '500', '600', '700', '800'], true) ? $item_name_font_weight : '';

        $item_name_color = isset($body['item_name_color']) ? sanitize_hex_color($body['item_name_color']) : '';
        $out['item_name_color'] = $item_name_color ? $item_name_color : '';

        $item_meta_color = isset($body['item_meta_color']) ? sanitize_hex_color($body['item_meta_color']) : '';
        $out['item_meta_color'] = $item_meta_color ? $item_meta_color : '';

        if (! wpbean_me_is_pro()) {
            foreach (self::PRO_ONLY_KEYS as $key) {
                $out[$key] = self::DEFAULTS[$key];
            }
        }

        return $out;
    }

    /**
     * Sanitizes a SpacingInput-shaped { top, right, bottom, left, unit }
     * value from the Style tab's Padding field. Each side is either '' (not
     * set — the CSS side falls back to 0, see wpbean_me_css_vars_style()'s
     * caller) or a clamped non-negative number as a string, since the React
     * side always sends numeric strings from a <input type="number">.
     */
    private static function sanitize_spacing($value): array
    {
        $defaults = self::DEFAULTS['cart_padding'];

        if (! is_array($value)) {
            return $defaults;
        }

        $side = static function ($v) {
            if ('' === $v || null === $v) {
                return '';
            }
            $num = max(0, min(500, (float) $v));
            return rtrim(rtrim(sprintf('%.3f', $num), '0'), '.');
        };

        $unit = isset($value['unit']) ? sanitize_key($value['unit']) : 'px';

        return [
            'top'    => $side($value['top'] ?? ''),
            'right'  => $side($value['right'] ?? ''),
            'bottom' => $side($value['bottom'] ?? ''),
            'left'   => $side($value['left'] ?? ''),
            'unit'   => in_array($unit, ['px', 'em', 'rem', '%'], true) ? $unit : 'px',
        ];
    }
}
