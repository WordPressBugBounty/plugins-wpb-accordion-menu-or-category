<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Conditional Menus bootstrap. Two independent mechanisms live here:
 *  - Location-level: swaps which whole menu renders at a theme_location, via
 *    a `wp_nav_menu_args` filter (frontend/class-conditional-menu-resolver.php).
 *    Admin UI lives inside Appearance > Menus > Manage Locations
 *    (admin/class-conditional-menus-nav-menus-integration.php).
 *  - Item-level (Pro): hides/shows individual menu items, via a
 *    `wp_nav_menu_objects` filter (frontend/class-conditional-menu-item-resolver.php).
 *    Admin UI lives inside Appearance > Menus > Edit Menus
 *    (admin/class-conditional-menus-nav-menu-items-integration.php).
 * Neither has a standalone admin page — both are embedded directly into
 * WordPress's own nav-menus.php screen.
 */
class WPBean_ME_Conditional_Menus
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
        $base = WPBean_ME_PATH . '/includes/features/conditional-menus';

        // Shared
        include_once $base . '/class-conditional-menu-config-sanitizer.php';

        // Database classes
        include_once $base . '/admin/database/class-conditional-menus-schema.php';
        include_once $base . '/admin/database/class-conditional-menus-migrator.php';
        include_once $base . '/admin/database/class-conditional-menus-repository.php';

        // Frontend classes
        include_once $base . '/frontend/class-conditional-menu-evaluator.php';
        include_once $base . '/frontend/class-conditional-menu-resolver.php';
        include_once $base . '/frontend/class-conditional-menu-item-resolver.php';
        include_once $base . '/frontend/shortcodes/class-conditional-menu-shortcode.php';

        // REST API controllers
        include_once $base . '/admin/rest/class-rest-conditional-menus-controller.php';
        include_once $base . '/admin/rest/class-rest-menu-item-conditions-controller.php';

        if (is_admin()) {
            include_once $base . '/admin/class-conditional-menu-admin-options.php';
            include_once $base . '/admin/class-conditional-menus-nav-menus-integration.php';
            include_once $base . '/admin/class-conditional-menus-nav-menu-items-integration.php';
        }
    }

    private function classes_initializer()
    {
        WPBean_ME_Conditional_Menus_Migrator::init();

        new WPBean_ME_Conditional_Menu_Shortcode();

        WPBean_ME_Conditional_Menu_Resolver::init();
        WPBean_ME_Conditional_Menu_Item_Resolver::init();

        add_action('rest_api_init', function () {
            (new WPBean_ME_REST_Conditional_Menus_Controller())->register_routes();
            (new WPBean_ME_REST_Menu_Item_Conditions_Controller())->register_routes();
        });

        if (is_admin()) {
            new WPBean_ME_Conditional_Menus_Nav_Integration();
            new WPBean_ME_Conditional_Menus_Nav_Menu_Items_Integration();
        }
    }
}
