<?php

if (! defined('ABSPATH')) {
    exit;
}

class WPBean_ME_Categories_Icon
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
        $base = WPBean_ME_PATH . '/includes/features/categories-icon';

        include_once $base . '/admin/class-taxonomy-icon-fields.php';
        include_once $base . '/admin/class-categories-icon-dependency-notice.php';
        include_once $base . '/admin/rest/class-rest-categories-icon-settings-controller.php';
        include_once $base . '/frontend/class-categories-icon-auto-render.php';
    }

    private function classes_initializer()
    {
        new WPBean_ME_Taxonomy_Icon_Fields();
        WPBean_ME_Categories_Icon_Dependency_Notice::init();
        new WPBean_ME_Categories_Icon_Auto_Render();

        add_action('rest_api_init', function () {
            (new WPBean_ME_REST_Categories_Icon_Settings_Controller())->register_routes();
        });
    }
}
