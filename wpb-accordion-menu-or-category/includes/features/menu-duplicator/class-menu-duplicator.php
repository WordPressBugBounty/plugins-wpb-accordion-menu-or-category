<?php

if (! defined('ABSPATH')) {
    exit;
}

class WPBean_ME_Menu_Duplicator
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
        $base = WPBean_ME_PATH . '/includes/features/menu-duplicator';

        include_once $base . '/admin/class-menu-duplicator-admin.php';
        include_once $base . '/admin/rest/class-rest-menu-duplicator-controller.php';
    }

    private function classes_initializer()
    {
        new WPBean_ME_Menu_Duplicator_Admin();

        add_action('rest_api_init', function () {
            (new WPBean_ME_REST_Menu_Duplicator_Controller())->register_routes();
        });
    }
}
