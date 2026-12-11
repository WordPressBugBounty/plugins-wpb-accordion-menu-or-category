<?php

if (!defined('ABSPATH')) {
    exit;
}

class WPBean_ME_Floating_Menu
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
        $base = WPBean_ME_PATH . '/includes/features/floating-menu';

        // Database classes
        include_once $base . '/admin/database/class-floating-menus-schema.php';
        include_once $base . '/admin/database/class-floating-menus-migrator.php';
        include_once $base . '/admin/database/class-floating-menus-repository.php';

        // Frontend auto-render (no shortcode — renders every applicable
        // published floating menu directly into wp_footer)
        include_once $base . '/frontend/class-floating-menu-auto-render.php';

        // REST API controller
        include_once $base . '/admin/rest/class-rest-floating-menus-controller.php';
    }

    private function classes_initializer()
    {
        WPBean_ME_Floating_Menus_Migrator::init();

        new WPBean_ME_Floating_Menu_Auto_Render();

        add_action('rest_api_init', function () {
            (new WPBean_ME_REST_Floating_Menus_Controller())->register_routes();
        });
    }
}
