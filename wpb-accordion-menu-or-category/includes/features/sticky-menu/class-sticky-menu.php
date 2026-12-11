<?php

if (!defined('ABSPATH')) {
    exit;
}

class WPBean_ME_Sticky_Menu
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
        $base = WPBean_ME_PATH . '/includes/features/sticky-menu';

        // Database classes
        include_once $base . '/admin/database/class-sticky-items-schema.php';
        include_once $base . '/admin/database/class-sticky-items-migrator.php';
        include_once $base . '/admin/database/class-sticky-items-repository.php';

        // Frontend auto-render (no shortcode — pins an existing element)
        include_once $base . '/frontend/class-sticky-auto-render.php';

        // REST API controller
        include_once $base . '/admin/rest/class-rest-sticky-items-controller.php';
    }

    private function classes_initializer()
    {
        WPBean_ME_Sticky_Items_Migrator::init();

        new WPBean_ME_Sticky_Auto_Render();

        add_action('rest_api_init', function () {
            (new WPBean_ME_REST_Sticky_Items_Controller())->register_routes();
        });
    }
}
