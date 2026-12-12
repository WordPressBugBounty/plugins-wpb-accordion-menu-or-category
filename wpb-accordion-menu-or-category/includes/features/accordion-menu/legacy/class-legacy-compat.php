<?php

if (! defined('ABSPATH')) {
    exit;
}

/**
 * Keeps everything the legacy "WPB Accordion Menu or Category" free and Pro
 * plugins put on a site rendering through this plugin, unchanged:
 *
 *  Shortcodes   [wpb_wmca_accordion_pro], [wpb_wmca_hamburger_button],
 *               [wpb_category_accordion], [wpb_menu_accordion] — already
 *               registered by the feature; [wpb_wmca_offcanvas_button] (Pro)
 *               is aliased here. Free-only sites get the free plugin's
 *               defaults for the two deprecated shortcodes.
 *  Widgets      wpb_wmca_accordion_widget (free + Pro),
 *               wpb_wmca_menu_accordion_widget / wpb_wmca_category_accordion_widget (Pro)
 *               — see class-legacy-widgets.php.
 *  Blocks       wpb-accordion-menu-or-category-pro/wpb-wmca-shortcode-selector (free + Pro),
 *               …/wpb-wmca-offcanvas-trigger-shortcode-selector (Pro) — static
 *               blocks whose saved HTML is the shortcode, so they already render
 *               on the front end; registered again so the editor doesn't show
 *               "unsupported block", with a one-click convert to the new blocks.
 *  Elementor    every legacy widget name — see elementor/class-elementor-integration.php.
 *  WPBakery     the "WPB Accordion" element (base wpb_wmca_accordion_pro).
 *
 * Stays out of the way while a legacy plugin's code is still loaded in the
 * current request (WPBean_ME_Legacy_Plugins switches it off, but it was
 * loaded before that, or it's network-active and can't be switched off).
 */
class WPBean_ME_Legacy_Compat
{
    const BLOCK_ACCORDION = 'wpb-accordion-menu-or-category-pro/wpb-wmca-shortcode-selector';
    const BLOCK_OFFCANVAS = 'wpb-accordion-menu-or-category-pro/wpb-wmca-offcanvas-trigger-shortcode-selector';
    const SCRIPT_HANDLE   = 'wpbean-me-legacy-blocks';

    /** @var WPBean_ME_Accordions_ShortCode */
    private static $accordion;
    /** @var WPBean_ME_OffCanvas_ShortCode */
    private static $offcanvas;
    /** @var WPBean_ME_Category_ShortCode */
    private static $category;
    /** @var WPBean_ME_Menu_ShortCode */
    private static $menu;

    public static function init(
        WPBean_ME_Accordions_ShortCode $accordion,
        WPBean_ME_OffCanvas_ShortCode $offcanvas,
        WPBean_ME_Category_ShortCode $category,
        WPBean_ME_Menu_ShortCode $menu
    ) {
        self::$accordion = $accordion;
        self::$offcanvas = $offcanvas;
        self::$category  = $category;
        self::$menu      = $menu;

        if (WPBean_ME_Legacy_Plugins::legacy_loaded()) {
            return;
        }

        self::register_shortcodes();

        WPBean_ME_Legacy_Widgets::register($accordion, $menu, $category);

        add_action('init', [__CLASS__, 'register_blocks']);

        WPBean_ME_Elementor_Integration::init($accordion, $offcanvas, $menu, $category);

        // WPBakery maps its elements on vc_before_init (or later, if this
        // plugin loaded after WPBakery initialised).
        add_action('vc_before_init', [__CLASS__, 'register_wpbakery_element']);
        add_action('vc_after_mapping', [__CLASS__, 'register_wpbakery_element']);
    }

    /*--------------------------------------------------------------
    # SHORTCODES
    --------------------------------------------------------------*/

    private static function register_shortcodes()
    {
        // Pro's off-canvas trigger shortcode.
        add_shortcode('wpb_wmca_offcanvas_button', [self::$offcanvas, 'offcanvas_button_shortcode']);

        // The free plugin's deprecated [wpb_category_accordion] / [wpb_menu_accordion]
        // didn't collapse siblings unless asked and had no icons; Pro (whose
        // defaults the feature's handlers use) differs. Only sites that never
        // ran Pro get the free defaults. (Both always nested sub-categories:
        // Pro's — inverted — `hierarchical="no"` default already means nested.)
        if ('free' === WPBean_ME_Legacy_Plugins::get_source()) {
            add_shortcode('wpb_category_accordion', function ($atts) {
                $atts = is_array($atts) ? $atts : [];
                $atts += [
                    'accordion' => 'no',
                    'show_icon' => 'no',
                ];
                return self::$category->render_shortcode($atts);
            });

            add_shortcode('wpb_menu_accordion', function ($atts) {
                $atts = is_array($atts) ? $atts : [];
                $atts += ['accordion' => 'no'];
                return self::$menu->render_shortcode($atts);
            });
        }
    }

    /*--------------------------------------------------------------
    # BLOCKS
    --------------------------------------------------------------*/

    public static function register_blocks()
    {
        if (! function_exists('register_block_type')) {
            return;
        }

        $registry = WP_Block_Type_Registry::get_instance();
        if ($registry->is_registered(self::BLOCK_ACCORDION) || $registry->is_registered(self::BLOCK_OFFCANVAS)) {
            return;
        }

        $path = WPBean_ME_PATH . '/includes/features/accordion-menu/legacy/assets/legacy-blocks.js';

        wp_register_script(
            self::SCRIPT_HANDLE,
            WPBean_ME_URL . '/includes/features/accordion-menu/legacy/assets/legacy-blocks.js',
            ['wp-blocks', 'wp-element', 'wp-i18n', 'wp-components', 'wp-block-editor', 'wp-data'],
            file_exists($path) ? (string) filemtime($path) : WPBean_ME_VERSION,
            true
        );
        wp_set_script_translations(self::SCRIPT_HANDLE, 'wpb-accordion-menu-or-category', WPBean_ME_PATH . '/languages');

        $attributes = [
            'id'    => ['type' => 'integer'],
            'title' => ['type' => 'string'],
        ];

        // Static blocks: their saved HTML (<div>[shortcode id=".." title=".."]</div>)
        // is what renders on the front end, so no render_callback.
        register_block_type(self::BLOCK_ACCORDION, [
            'editor_script' => self::SCRIPT_HANDLE,
            'attributes'    => $attributes,
        ]);
        register_block_type(self::BLOCK_OFFCANVAS, [
            'editor_script' => self::SCRIPT_HANDLE,
            'attributes'    => $attributes,
        ]);

        add_action('enqueue_block_editor_assets', [__CLASS__, 'localize_block_data']);
    }

    /**
     * The legacy blocks' save() fell back to the first accordion in these
     * lists when the block had no attributes yet — same globals, same shape,
     * so their saved markup still validates.
     */
    public static function localize_block_data()
    {
        $all       = [];
        $offcanvas = [];

        $repo   = new WPBean_ME_Accordions_Repository();
        $result = $repo->get_accordions(['status' => 'publish', 'per_page' => 500]);

        foreach ($result['items'] ?? [] as $row) {
            $item  = [
                'id'    => (int) $row['id'],
                'title' => html_entity_decode((string) $row['title'], ENT_QUOTES, get_bloginfo('charset')),
            ];
            $all[] = $item;
            if (! empty($row['config']['offCanvas'])) {
                $offcanvas[] = $item;
            }
        }

        wp_add_inline_script(
            self::SCRIPT_HANDLE,
            sprintf(
                'window.wpbwmca = window.wpbwmca || {ShortCodes:%1$s}; window.wpbwmcaoffcanvastrigger = window.wpbwmcaoffcanvastrigger || {ShortCodes:%2$s};',
                wp_json_encode($all),
                wp_json_encode($offcanvas)
            ),
            'before'
        );
    }

    /*--------------------------------------------------------------
    # WPBAKERY
    --------------------------------------------------------------*/

    public static function register_wpbakery_element()
    {
        static $done = false;
        if ($done || ! function_exists('vc_map')) {
            return;
        }
        $done = true;

        $options = [__('Select an accordion', 'wpb-accordion-menu-or-category') => ''];
        foreach (WPBean_ME_Elementor_Integration::get_accordion_options() as $id => $label) {
            $options[$label] = (string) $id;
        }

        vc_map([
            'name'        => __('WPB Accordion', 'wpb-accordion-menu-or-category'),
            'base'        => 'wpb_wmca_accordion_pro',
            'icon'        => 'icon-wpb-ui-accordion',
            'category'    => __('Content', 'wpb-accordion-menu-or-category'),
            'description' => __('WPBean Menu Extender accordion menu, categories or posts.', 'wpb-accordion-menu-or-category'),
            'params'      => [
                [
                    'type'        => 'dropdown',
                    'heading'     => __('Accordion', 'wpb-accordion-menu-or-category'),
                    'param_name'  => 'id',
                    'value'       => $options,
                    'admin_label' => true,
                ],
            ],
        ]);
    }
}
