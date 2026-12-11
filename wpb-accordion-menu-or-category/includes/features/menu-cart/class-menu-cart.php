<?php

if (! defined('ABSPATH')) {
    exit;
}

class WPBean_ME_Menu_Cart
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
        $base = WPBean_ME_PATH . '/includes/features/menu-cart';

        include_once $base . '/admin/class-menu-cart-dependency-notice.php';
        include_once $base . '/admin/rest/class-rest-menu-cart-settings-controller.php';
        include_once $base . '/frontend/class-menu-cart-auto-render.php';

        // Custom Icon (Content & Text tab) reuses the Menu Icons feature's SVG
        // color/size editor and its save-to-media-library endpoint — see
        // SvgIconUploadInput.jsx. That endpoint is generic (no menu-icons-
        // specific logic), so Menu Cart loads it directly here rather than
        // requiring the whole Menu Icons feature to be enabled too.
        include_once WPBean_ME_PATH . '/includes/features/menu-icons/admin/helper/class-svg-sanitizer.php';
        include_once WPBean_ME_PATH . '/includes/features/menu-icons/admin/rest/class-rest-term-icon-controller.php';
    }

    private function classes_initializer()
    {
        if (is_admin()) {
            WPBean_ME_Menu_Cart_Dependency_Notice::init();
        }

        new WPBean_ME_Menu_Cart_Auto_Render();

        add_action('rest_api_init', function () {
            (new WPBean_ME_REST_Menu_Cart_Settings_Controller())->register_routes();

            // Re-registering the same route when Menu Icons is also enabled
            // is harmless (identical handler/permission callback), so no
            // guard is needed here.
            (new WPBean_ME_REST_Term_Icon_Controller())->register_routes();
        });
    }
}
