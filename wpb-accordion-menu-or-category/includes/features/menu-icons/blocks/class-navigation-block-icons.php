<?php

if (! defined('ABSPATH')) {
    exit;
}

/**
 * Menu Icons for the core Navigation block — the block-editor twin of
 * WPBean_ME_Menu_Item_Icon_Fields (classic Appearance > Menus).
 *
 * - Adds three attributes to core/navigation-link and core/navigation-submenu
 *   (server side here, editor side in src/features/menu-icons/admin/navBlockIcons/):
 *     wpbeanMeIconType  'font' | 'png' | '' (only consulted when both values are set)
 *     wpbeanMeIcon      icon font class, e.g. "fas fa-home"
 *     wpbeanMeIconImage PNG/SVG attachment ID
 *   They mirror the classic post meta (menu-item-icon-type / menu-item-icon /
 *   menu-item-png-icon) and resolve the same way, including the Menu Icons
 *   Settings default Icon Type.
 * - Loads the same jQuery icon picker, media uploader and SVG icon editor
 *   (Pro-locked editing) the classic screen uses, into every block editor.
 * - On render, injects the icon into the item's label using the global
 *   Menu Icons display settings (automatic/manual, position, size, gap,
 *   vertical align, hide label) via wpbean_me_render_auto_icon_markup().
 * - Pro: each core/navigation block can override those display settings
 *   for its own items (attribute wpbeanMeIconDisplay, passed down to the
 *   items as block context of the same name — see
 *   wpbean_me_get_nav_block_icon_display_settings()), and each item can
 *   override them again for itself (attribute wpbeanMeItemIconDisplay).
 *
 * Constructed from WPBean_ME_Menu_Icons::classes_initializer(), so it is
 * only active when the Menu Icons feature is enabled.
 */
class WPBean_ME_Navigation_Block_Icons
{
    const BLOCKS = array('core/navigation-link', 'core/navigation-submenu');

    /**
     * Attribute on core/navigation and block context name its items read.
     * The two names must match: core/navigation builds its inner blocks
     * with its raw attributes as the available context
     * (new WP_Block_List($blocks, $attributes)) when they come from a
     * wp_navigation post or a fallback, bypassing providesContext.
     */
    const DISPLAY_KEY = 'wpbeanMeIconDisplay';

    /**
     * Per-item override on core/navigation-link / core/navigation-submenu
     * (Pro), applied on top of the Navigation block's override.
     */
    const ITEM_DISPLAY_KEY = 'wpbeanMeItemIconDisplay';

    /**
     * @var WPBean_ME_Menu_Item_Icon_Fields
     */
    private $fields;

    public function __construct(WPBean_ME_Menu_Item_Icon_Fields $fields)
    {
        $this->fields = $fields;

        add_filter('register_block_type_args', array($this, 'add_attributes'), 10, 2);
        add_action('enqueue_block_editor_assets', array($this, 'enqueue_editor_assets'));
        add_action('enqueue_block_assets', array($this, 'enqueue_canvas_assets'));

        foreach (self::BLOCKS as $block_name) {
            add_filter('render_block_' . $block_name, array($this, 'render'), 10, 3);
        }
    }

    /**
     * Registers the icon attributes server-side so they pass block-renderer
     * / REST validation and reach render callbacks as declared attributes.
     */
    public function add_attributes($args, $block_name)
    {
        if ('core/navigation' === $block_name) {
            $args['attributes'] = isset($args['attributes']) && is_array($args['attributes']) ? $args['attributes'] : array();
            $args['attributes'][self::DISPLAY_KEY] = array('type' => 'object', 'default' => array());

            $args['provides_context'] = isset($args['provides_context']) && is_array($args['provides_context']) ? $args['provides_context'] : array();
            $args['provides_context'][self::DISPLAY_KEY] = self::DISPLAY_KEY;

            return $args;
        }

        if (! in_array($block_name, self::BLOCKS, true)) {
            return $args;
        }

        $args['uses_context']   = isset($args['uses_context']) && is_array($args['uses_context']) ? $args['uses_context'] : array();
        $args['uses_context'][] = self::DISPLAY_KEY;

        $args['attributes'] = array_merge(
            isset($args['attributes']) && is_array($args['attributes']) ? $args['attributes'] : array(),
            array(
                'wpbeanMeIconType'  => array('type' => 'string', 'default' => ''),
                'wpbeanMeIcon'      => array('type' => 'string', 'default' => ''),
                'wpbeanMeIconImage' => array('type' => 'number', 'default' => 0),
                self::ITEM_DISPLAY_KEY => array('type' => 'object', 'default' => array()),
            )
        );

        return $args;
    }

    /**
     * Editor UI: the shared icon picker + SVG editor (main document, where
     * the block inspector lives) and the "Menu Icon" panel bundle.
     */
    public function enqueue_editor_assets()
    {
        $build_path = WPBean_ME_PATH . '/includes/features/menu-icons/admin/assets/build/navBlockIcons';
        $build_url  = WPBean_ME_URL . '/includes/features/menu-icons/admin/assets/build/navBlockIcons';

        if (! file_exists($build_path . '.asset.php')) {
            return;
        }

        $this->fields->enqueue_picker_assets();

        $asset = include $build_path . '.asset.php';

        wp_enqueue_script(
            'wpbean_me_nav_block_icons',
            $build_url . '.js',
            array_merge($asset['dependencies'], array('wpbean_me_iconpicker_init')),
            $asset['version'],
            true
        );

        if (file_exists($build_path . '.css')) {
            wp_enqueue_style(
                'wpbean_me_nav_block_icons',
                $build_url . '.css',
                array('wpbean_me_taxonomy_icon_fields_style'),
                $asset['version']
            );
        }

        wp_set_script_translations('wpbean_me_nav_block_icons', 'wpb-accordion-menu-or-category');

        wp_localize_script(
            'wpbean_me_nav_block_icons',
            'WPBean_ME_Nav_Block_Icons',
            array(
                'blocks'      => self::BLOCKS,
                'defaultType' => wpbean_me_get_menu_icon_type() === 'png' ? 'png' : 'font',
                'display'     => wpbean_me_get_menu_icons_display_settings(),
                'isPremium'   => wpbean_me_is_pro(),
                'upgradeUrl'  => 'https://wpbean.com/wpbean-menu-extender/?utm_content=WPB+Menu+Extender&utm_campaign=adminlink&utm_medium=nav-block-icon-display&utm_source=FreeVersion',
                'placeholder' => WPBean_ME_URL . '/includes/features/menu-icons/admin/assets/images/placeholder.png',
                'settingsUrl' => admin_url('admin.php?page=wpbean_menu_extender&wpbm_modal=menu_icons'),
            )
        );
    }

    /**
     * Editor canvas (iframe): icon fonts for the live preview of font icons
     * inside the navigation items, plus the image/SVG sizing rule the
     * frontend prints via wpbean_me_print_auto_icon_style(). Admin only —
     * enqueue_block_assets also fires on the frontend, where the fonts are
     * enqueued per rendered icon instead.
     */
    public function enqueue_canvas_assets()
    {
        if (! is_admin()) {
            return;
        }

        wpbean_me_register_icon_fonts();

        if (wpbean_me_get_option('wpbean_me_load_font_awesome', '1') == '1') {
            wp_enqueue_style('wpbean_me_font_awesome_five');
        }

        if (wpbean_me_get_option('wpbean_me_load_themify_icons', '1') == '1') {
            wp_enqueue_style('wpbean_me_themify_icons');
        }

        wp_register_style('wpbean_me_nav_block_icons_canvas', false, array(), WPBean_ME_VERSION);
        wp_enqueue_style('wpbean_me_nav_block_icons_canvas');
        wp_add_inline_style(
            'wpbean_me_nav_block_icons_canvas',
            '.wpbean-me-auto-icon>svg,.wpbean-me-auto-icon>img{width:1em!important;height:1em!important;max-width:100%!important;max-height:100%!important;}'
            . '.wpbean-me-nav-block-icon-preview{pointer-events:none;}'
        );
    }

    /**
     * Wraps the item's label with its icon, following the global Menu Icons
     * display settings. Manual display mode leaves the markup untouched —
     * the same as classic menus; themes can then call
     * wpbean_me_get_nav_block_icon_html() themselves.
     *
     * @param string        $block_content Rendered block HTML.
     * @param array         $block         Parsed block (name, attrs, ...).
     * @param WP_Block|null $instance      Block instance (carries the parent Navigation's context).
     */
    public function render($block_content, $block, $instance = null)
    {
        if ('' === $block_content || empty($block['attrs'])) {
            return $block_content;
        }

        $settings = wpbean_me_get_nav_block_icon_display_settings(
            $instance instanceof WP_Block && isset($instance->context[self::DISPLAY_KEY]) ? $instance->context[self::DISPLAY_KEY] : array(),
            $block['attrs'][self::ITEM_DISPLAY_KEY] ?? array()
        );

        if ('automatic' !== $settings['display_mode']) {
            return $block_content;
        }

        $icon_html = wpbean_me_get_nav_block_icon_html($block['attrs']);

        if ('' === $icon_html) {
            return $block_content;
        }

        $range = self::find_label_inner_range($block_content);

        if (null === $range) {
            return $block_content;
        }

        list($start, $length) = $range;

        // wpbean_me_render_auto_icon_markup() echoes its (once per request)
        // sizing <style>. Block templates are rendered into a string before
        // wp_head, so a direct echo would land before <!DOCTYPE>; capture it
        // and keep it with the block markup instead.
        ob_start();
        $wrapped = wpbean_me_render_auto_icon_markup($icon_html, substr($block_content, $start, $length), $settings);
        $style   = ob_get_clean();

        return $style . substr_replace($block_content, $wrapped, $start, $length);
    }

    /**
     * Locates the inner HTML of the item's own label span (the first
     * `.wp-block-navigation-item__label`; a submenu's nested children come
     * after it). Counts nested <span>s so a label containing inline
     * formatting is wrapped whole.
     *
     * @return array{0:int,1:int}|null [offset, length] of the inner HTML.
     */
    private static function find_label_inner_range(string $html)
    {
        $open = '<span class="wp-block-navigation-item__label">';
        $pos  = strpos($html, $open);

        if (false === $pos) {
            return null;
        }

        $start  = $pos + strlen($open);
        $offset = $start;
        $depth  = 1;

        while (preg_match('#<span[\s>]|</span>#i', $html, $m, PREG_OFFSET_CAPTURE, $offset)) {
            $offset = $m[0][1] + strlen($m[0][0]);

            if ('</span>' === strtolower($m[0][0])) {
                $depth--;
                if (0 === $depth) {
                    return array($start, $m[0][1] - $start);
                }
            } else {
                $depth++;
            }
        }

        return null;
    }
}

if (! function_exists('wpbean_me_resolve_nav_block_icon_type')) {
    /**
     * Navigation-block equivalent of wpbean_me_resolve_menu_item_icon_type()
     * — same rule: whichever value is set wins, the saved type only breaks a
     * tie when both are set, and an item with neither follows the Menu Icons
     * Settings default.
     *
     * @param array $attributes core/navigation-link or core/navigation-submenu attributes.
     */
    function wpbean_me_resolve_nav_block_icon_type(array $attributes): string
    {
        $has_font = ! empty($attributes['wpbeanMeIcon']);
        $has_png  = ! empty($attributes['wpbeanMeIconImage']);

        if ($has_font && ! $has_png) {
            return 'font';
        }

        if ($has_png && ! $has_font) {
            return 'png';
        }

        if ($has_font && $has_png && in_array($attributes['wpbeanMeIconType'] ?? '', array('font', 'png'), true)) {
            return $attributes['wpbeanMeIconType'];
        }

        return wpbean_me_get_menu_icon_type();
    }
}

if (! function_exists('wpbean_me_get_nav_block_icon_html')) {
    /**
     * Icon markup for a Navigation block item — the block twin of
     * wpbean_me_get_menu_item_icon_html(). Returns '' when the item has no
     * icon or Menu Icons is disabled.
     *
     * @param array $attributes core/navigation-link or core/navigation-submenu attributes.
     */
    function wpbean_me_get_nav_block_icon_html(array $attributes): string
    {
        if (! WPBean_ME_Feature_Registry::is_enabled('menu_icons')) {
            return '';
        }

        return wpbean_me_build_icon_html(
            wpbean_me_resolve_nav_block_icon_type($attributes),
            sanitize_text_field((string) ($attributes['wpbeanMeIcon'] ?? '')),
            absint($attributes['wpbeanMeIconImage'] ?? 0)
        );
    }
}

if (! function_exists('wpbean_me_apply_nav_block_icon_display_override')) {
    /**
     * Applies one display override (a core/navigation block's
     * wpbeanMeIconDisplay or an item's wpbeanMeItemIconDisplay) on top of
     * $settings. Only valid values are taken; anything else keeps the value
     * from $settings. A no-op unless the override has "custom" on.
     *
     * @param array $settings Display settings to start from.
     * @param mixed $override The override attribute.
     */
    function wpbean_me_apply_nav_block_icon_display_override(array $settings, $override): array
    {
        if (! is_array($override) || empty($override['custom'])) {
            return $settings;
        }

        $units = array('em', 'rem', 'px', '%');

        if (isset($override['position']) && in_array($override['position'], array('before', 'after'), true)) {
            $settings['position'] = $override['position'];
        }

        if (isset($override['vertical_align']) && in_array($override['vertical_align'], array('top', 'middle', 'bottom'), true)) {
            $settings['vertical_align'] = $override['vertical_align'];
        }

        if (isset($override['size']) && is_numeric($override['size']) && (float) $override['size'] > 0) {
            $settings['size'] = min(1000, (float) $override['size']);
        }

        if (isset($override['size_unit']) && in_array($override['size_unit'], $units, true)) {
            $settings['size_unit'] = $override['size_unit'];
        }

        if (isset($override['gap']) && is_numeric($override['gap']) && (float) $override['gap'] >= 0) {
            $settings['gap'] = min(1000, (float) $override['gap']);
        }

        if (isset($override['gap_unit']) && in_array($override['gap_unit'], $units, true)) {
            $settings['gap_unit'] = $override['gap_unit'];
        }

        if (array_key_exists('hide_label', $override)) {
            $settings['hide_label'] = ! empty($override['hide_label']);
        }

        return $settings;
    }
}

if (! function_exists('wpbean_me_get_nav_block_icon_display_settings')) {
    /**
     * Display settings for one Navigation block item, in three layers: the
     * global Menu Icons display settings, then the parent Navigation
     * block's override (wpbeanMeIconDisplay), then the item's own override
     * (wpbeanMeItemIconDisplay). Each override only applies while its
     * "custom" flag is on. Both overrides are Pro only. display_mode always
     * stays global. On a free licence the overrides are ignored, but stay
     * saved in the blocks and apply again on Pro.
     *
     * @param mixed $override      The Navigation block's wpbeanMeIconDisplay attribute.
     * @param mixed $item_override The item's wpbeanMeItemIconDisplay attribute.
     */
    function wpbean_me_get_nav_block_icon_display_settings($override, $item_override = null): array
    {
        $settings = wpbean_me_get_menu_icons_display_settings();

        if (! wpbean_me_is_pro()) {
            return $settings;
        }

        $settings = wpbean_me_apply_nav_block_icon_display_override($settings, $override);

        return wpbean_me_apply_nav_block_icon_display_override($settings, $item_override);
    }
}
