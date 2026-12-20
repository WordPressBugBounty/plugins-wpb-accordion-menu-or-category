<?php

if (!defined('ABSPATH')) {
    exit;
}

class WPBean_ME_Accordion_Menu
{
    public static function init()
    {
        $instance = new self();
        $instance->file_includes();
        $instance->classes_initializer();
        return $instance;
    }

    private function file_includes()
    {
        $base = WPBean_ME_PATH . '/includes/features/accordion-menu';

        // Database classes
        include_once $base . '/admin/database/class-accordions-schema.php';
        include_once $base . '/admin/database/class-accordions-migrator.php';
        include_once $base . '/admin/database/class-accordions-repository.php';
        include_once $base . '/admin/database/class-cpt-migration.php';

        // Frontend helper classes
        include_once $base . '/frontend/helper/NavWalker.php';
        include_once $base . '/frontend/helper/CategoryWalker.php';
        include_once $base . '/frontend/helper/PostsWalker.php';

        // Frontend shortcode classes
        include_once $base . '/frontend/shortcodes/class-accordion-shortcode.php';
        include_once $base . '/frontend/shortcodes/class-category-shortcode.php';
        include_once $base . '/frontend/shortcodes/class-menu-shortcode.php';
        include_once $base . '/frontend/shortcodes/class-offcanvas-shortcode.php';

        // Appearance > Menus "Off-Canvas Buttons" box (always included: the
        // frontend reads its META_KEY / CLASS_PREFIX constants).
        include_once $base . '/admin/class-offcanvas-nav-menu-meta-box.php';

        // Gutenberg block
        include_once $base . '/blocks/class-accordion-block.php';
        include_once $base . '/blocks/class-hamburger-button-block.php';
        include_once $base . '/blocks/class-offcanvas-button-block.php';
        include_once $base . '/blocks/class-navigation-block-accordion.php';
        include_once $base . '/blocks/class-terms-list-block-accordion.php';
        include_once $base . '/blocks/class-page-list-block-accordion.php';

        // Classic widget
        include_once $base . '/widgets/class-accordion-widget.php';

        // Elementor widgets (widget classes themselves load on elementor/widgets/register)
        include_once $base . '/elementor/class-elementor-integration.php';

        // Compatibility with the legacy WPB Accordion Menu or Category (free/Pro) plugins
        include_once $base . '/legacy/class-legacy-widgets.php';
        include_once $base . '/legacy/class-legacy-compat.php';

        // REST API controllers
        include_once $base . '/admin/rest/class-rest-settings-controller.php';
        include_once $base . '/admin/rest/class-rest-accordion-settings-controller.php';
    }

    private function classes_initializer()
    {
        WPBean_ME_Accordions_Migrator::init();
        WPBean_ME_CPT_Migration::init();

        $accordion_shortcode = new WPBean_ME_Accordions_ShortCode();
        $category_shortcode  = new WPBean_ME_Category_ShortCode();
        $menu_shortcode      = new WPBean_ME_Menu_ShortCode();
        $offcanvas_shortcode = new WPBean_ME_OffCanvas_ShortCode();

        // Legacy shortcodes/widgets/blocks/Elementor/WPBakery + the Elementor widgets.
        WPBean_ME_Legacy_Compat::init($accordion_shortcode, $offcanvas_shortcode, $category_shortcode, $menu_shortcode);

        if (is_admin()) {
            new WPBean_ME_OffCanvas_Nav_Menu_Meta_Box();
        }

        new WPBean_ME_Accordion_Block($accordion_shortcode, $this);
        new WPBean_ME_Hamburger_Button_Block($accordion_shortcode);
        new WPBean_ME_OffCanvas_Button_Block($offcanvas_shortcode);
        new WPBean_ME_Navigation_Block_Accordion($accordion_shortcode);
        new WPBean_ME_Terms_List_Block_Accordion($accordion_shortcode);
        new WPBean_ME_Page_List_Block_Accordion($accordion_shortcode);
        WPBean_ME_Accordion_Widget::register($accordion_shortcode);

        add_action('wp_enqueue_scripts', array($this, 'register_assets'));
        add_action('wp_enqueue_scripts', array($this, 'force_enqueue_assets'), 99);
        add_action('admin_enqueue_scripts', array($this, 'register_assets'));

        add_action('rest_api_init', function () {
            (new WPBean_ME_REST_Settings_Controller())->register_routes();
            (new WPBean_ME_REST_Accordion_Settings_Controller())->register_routes();
        });
    }

    public function register_assets()
    {
        $assets_url  = WPBean_ME_URL . '/includes/features/accordion-menu/frontend/assets';
        $assets_path = WPBean_ME_PATH . '/includes/features/accordion-menu/frontend/assets';

        // Use the webpack-generated asset file for version hash + auto-detected dependencies.
        // Falls back to the plugin version when the build hasn't been run yet.
        $asset_file = $assets_path . '/accordion.asset.php';
        $asset      = file_exists($asset_file) ? include $asset_file : array(
            'dependencies' => array(),
            'version'      => WPBean_ME_VERSION,
        );

        wp_register_script(
            'wpbean_me_accordion_script',
            $assets_url . '/accordion.js',
            $asset['dependencies'],
            $asset['version'],
            true
        );

        wp_localize_script(
            'wpbean_me_accordion_script',
            'wpbean_me_Vars',
            array(
                'ajax_refresh_accordion' => wpbean_me_get_option('wpbean_me_ajax_refresh_accordion', '0'),
            )
        );

        wp_register_style(
            'wpbean_me_accordion_style',
            $assets_url . '/accordion.css',
            array(),
            $asset['version']
        );

        // Font Awesome / Themify Icons (bundled with the Menu Icons feature).
        // Normally enqueued on demand, per rendered icon class, by
        // wpbean_me_enqueue_icon_font_for_class(); registered here so the
        // Force Script Loading path below and the block editor can use them.
        wpbean_me_register_icon_fonts();
    }

    /**
     * "Force Script Loading" setting: normally the accordion script/style are
     * only enqueued from inside a shortcode's own render callback, so pages
     * that inject accordion markup dynamically (without WordPress ever
     * executing the shortcode) never get the assets. When this option is on,
     * force-enqueue them on every frontend page instead.
     */
    public function force_enqueue_assets()
    {
        if (wpbean_me_get_option('wpbean_me_force_script_load', '0') != '1') {
            return;
        }

        wp_enqueue_script('wpbean_me_accordion_script');

        if (wpbean_me_get_option('wpbean_me_load_style', '1') == '1') {
            wp_enqueue_style('wpbean_me_accordion_style');
        }

        if (wpbean_me_get_option('wpbean_me_load_font_awesome', '1') == '1') {
            wp_enqueue_style('wpbean_me_font_awesome_five');
        }

        if (wpbean_me_get_option('wpbean_me_load_themify_icons', '1') == '1') {
            wp_enqueue_style('wpbean_me_themify_icons');
        }
    }
}
