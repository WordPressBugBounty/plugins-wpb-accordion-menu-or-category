<?php

if (! defined('ABSPATH')) {
    exit;
}

class WPBean_ME_Login_Logout_Menu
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
        $base = WPBean_ME_PATH . '/includes/features/login-logout-menu';

        include_once $base . '/admin/class-login-logout-nav-menu-meta-box.php';
        include_once $base . '/admin/rest/class-rest-login-logout-settings-controller.php';
        include_once $base . '/frontend/class-login-logout-auto-render.php';
    }

    private function classes_initializer()
    {
        if (is_admin()) {
            new WPBean_ME_Login_Logout_Nav_Menu_Meta_Box();
        }

        new WPBean_ME_Login_Logout_Auto_Render();

        add_action('rest_api_init', function () {
            (new WPBean_ME_REST_Login_Logout_Settings_Controller())->register_routes();
        });
    }
}
