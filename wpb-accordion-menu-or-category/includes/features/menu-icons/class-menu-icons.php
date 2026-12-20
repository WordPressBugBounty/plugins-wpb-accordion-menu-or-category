<?php

if (! defined('ABSPATH')) {
    exit;
}

class WPBean_ME_Menu_Icons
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
        $base = WPBean_ME_PATH . '/includes/features/menu-icons';

        include_once $base . '/admin/class-menu-item-icon-fields.php';
        include_once $base . '/admin/helper/class-svg-sanitizer.php';
        include_once $base . '/admin/rest/class-rest-term-icon-controller.php';
        include_once $base . '/admin/rest/class-rest-menu-icons-settings-controller.php';
        include_once $base . '/frontend/class-menu-icons-auto-render.php';
        include_once $base . '/blocks/class-navigation-block-icons.php';
    }

    private function classes_initializer()
    {
        $icon_fields = new WPBean_ME_Menu_Item_Icon_Fields();
        new WPBean_ME_Navigation_Block_Icons($icon_fields);
        new WPBean_ME_Menu_Icons_Auto_Render();

        add_action('rest_api_init', function () {
            (new WPBean_ME_REST_Term_Icon_Controller())->register_routes();
            (new WPBean_ME_REST_Menu_Icons_Settings_Controller())->register_routes();
        });
    }
}
