<?php

if (! defined('ABSPATH')) {
    exit;
}

/**
 * Elementor widgets for the Accordion Menu feature.
 *
 * Visible in the Elementor panel (category "Menu Extender"):
 *  - "WPB Accordion Menu"     name wpb-accordion-menu-or-category-pro    (same name as the legacy free/Pro widget)
 *  - "WPB Off-Canvas Button"  name wpb-accordion-menu-off-canvas-trigger (same name as the legacy Pro widget)
 *
 * Hidden (only so pages built with the legacy plugins keep rendering —
 * Elementor stores the widget name in _elementor_data and renders nothing
 * for an unknown one):
 *  - wpb_accordion_menu_pro, wpb_accordion_categories_pro (Pro, deprecated)
 *  - wpb-accordion-menu, wpb-accordion-categories          (free, deprecated)
 *
 * Every widget keeps the legacy control IDs and defaults: Elementor saves
 * only values that differ from a control's default, so changing a default
 * would silently change existing pages.
 */
class WPBean_ME_Elementor_Integration
{
    const CATEGORY = 'wpbean-menu-extender';

    /** @var WPBean_ME_Accordions_ShortCode */
    public static $accordion;
    /** @var WPBean_ME_OffCanvas_ShortCode */
    public static $offcanvas;
    /** @var WPBean_ME_Menu_ShortCode */
    public static $menu;
    /** @var WPBean_ME_Category_ShortCode */
    public static $category;

    const WIDGET_NAMES = [
        'wpb-accordion-menu-or-category-pro',
        'wpb-accordion-menu-off-canvas-trigger',
        'wpb_accordion_menu_pro',
        'wpb_accordion_categories_pro',
        'wpb-accordion-menu',
        'wpb-accordion-categories',
    ];

    public static function init(
        WPBean_ME_Accordions_ShortCode $accordion,
        WPBean_ME_OffCanvas_ShortCode $offcanvas,
        WPBean_ME_Menu_ShortCode $menu,
        WPBean_ME_Category_ShortCode $category
    ) {
        self::$accordion = $accordion;
        self::$offcanvas = $offcanvas;
        self::$menu      = $menu;
        self::$category  = $category;

        if (did_action('elementor/loaded')) {
            self::hook();
        } else {
            add_action('elementor/loaded', [__CLASS__, 'hook']);
        }
    }

    public static function hook()
    {
        add_action('elementor/elements/categories_registered', [__CLASS__, 'register_category']);
        add_action('elementor/widgets/register', [__CLASS__, 'register_widgets']);
        add_action('elementor/frontend/after_enqueue_scripts', [__CLASS__, 'enqueue_editor_refresh']);
    }

    public static function register_category($elements_manager)
    {
        $elements_manager->add_category(self::CATEGORY, [
            'title' => __('Menu Extender', 'wpb-accordion-menu-or-category'),
            'icon'  => 'eicon-nav-menu',
        ]);
    }

    public static function register_widgets($widgets_manager)
    {
        $dir = __DIR__ . '/widgets/';
        require_once $dir . 'class-widget-base.php';
        require_once $dir . 'class-accordion-widget.php';
        require_once $dir . 'class-offcanvas-button-widget.php';
        require_once $dir . 'class-legacy-widgets.php';

        $widgets_manager->register(new WPBean_ME_Elementor_Accordion_Widget());
        $widgets_manager->register(new WPBean_ME_Elementor_OffCanvas_Button_Widget());
        $widgets_manager->register(new WPBean_ME_Elementor_Legacy_Pro_Menu_Widget());
        $widgets_manager->register(new WPBean_ME_Elementor_Legacy_Pro_Categories_Widget());
        $widgets_manager->register(new WPBean_ME_Elementor_Legacy_Free_Menu_Widget());
        $widgets_manager->register(new WPBean_ME_Elementor_Legacy_Free_Categories_Widget());
    }

    /**
     * The editor re-renders a widget over AJAX after every change; boot any
     * accordion it contains (accordion.js only scans the page on load).
     */
    public static function enqueue_editor_refresh()
    {
        $names  = wp_json_encode(self::WIDGET_NAMES);
        $script = <<<JS
jQuery(window).on('elementor/frontend/init', function () {
	if (!window.elementorFrontend || !elementorFrontend.hooks) { return; }
	{$names}.forEach(function (name) {
		elementorFrontend.hooks.addAction('frontend/element_ready/' + name + '.default', function () {
			if (typeof window.wpbeanMeAccordionRefresh === 'function') { window.wpbeanMeAccordionRefresh(); }
		});
	});
});
JS;
        wp_add_inline_script('elementor-frontend', $script);
    }

    /**
     * Published accordions as [id => "Title (#id)"], for selects.
     *
     * @param bool $offcanvas_only Only accordions with Off-Canvas enabled.
     * @return array<int,string>
     */
    public static function get_accordion_options(bool $offcanvas_only = false): array
    {
        static $cache = [];
        $key = $offcanvas_only ? 'offcanvas' : 'all';
        if (isset($cache[$key])) {
            return $cache[$key];
        }

        $options = [];
        if (class_exists('WPBean_ME_Accordions_Repository')) {
            $repo   = new WPBean_ME_Accordions_Repository();
            $result = $repo->get_accordions(['status' => 'publish', 'per_page' => 500]);

            foreach ($result['items'] ?? [] as $row) {
                if ($offcanvas_only && empty($row['config']['offCanvas'])) {
                    continue;
                }
                $title = html_entity_decode((string) $row['title'], ENT_QUOTES, get_bloginfo('charset'));
                $options[(int) $row['id']] = sprintf('%s (#%d)', '' !== $title ? $title : __('(no title)', 'wpb-accordion-menu-or-category'), (int) $row['id']);
            }
        }

        return $cache[$key] = $options;
    }
}
