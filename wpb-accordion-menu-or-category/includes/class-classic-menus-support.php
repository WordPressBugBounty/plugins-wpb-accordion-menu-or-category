<?php

/**
 * Classic (nav-menus.php) menu support for themes that don't declare it.
 *
 * WordPress only shows Appearance > Menus — and the admin-bar "Menus" link —
 * when the active theme supports 'menus' or 'widgets' (see
 * wp-admin/menu.php). Most block/FSE themes declare neither, which leaves
 * every feature built on the classic menu editor (Login Logout meta box,
 * Menu Icons, Conditional Menus, Menu Cart, Menu Duplicator, menu-type
 * accordions) with no screen to manage menus from. This class adds the
 * support only when the theme hasn't, so classic themes are untouched.
 *
 * Cross-feature infrastructure, not a switchable feature — it is always on,
 * but can be turned off with the `wpbean_me_enable_classic_menus` filter.
 *
 * @package WPBean Menu Extender
 */

defined('ABSPATH') || exit;

if (! class_exists('WPBean_ME_Classic_Menus_Support')) {
    class WPBean_ME_Classic_Menus_Support
    {
        /**
         * Hooks in late on after_setup_theme so the theme's own
         * add_theme_support()/register_nav_menus() calls have already run.
         *
         * @return void
         */
        public static function init()
        {
            add_action('after_setup_theme', [__CLASS__, 'add_menus_support'], 100);
        }

        /**
         * Declares 'menus' theme support when the active theme hasn't.
         *
         * @return void
         */
        public static function add_menus_support()
        {
            if (current_theme_supports('menus')) {
                return;
            }

            /**
             * Filters whether WPBean Menu Extender enables the classic menu
             * editor (Appearance > Menus) for themes that don't support it.
             *
             * @param bool $enable         Whether to add 'menus' theme support. Default true.
             * @param bool $is_block_theme Whether the active theme is a block theme.
             */
            $is_block_theme = function_exists('wp_is_block_theme') && wp_is_block_theme();
            if (! apply_filters('wpbean_me_enable_classic_menus', true, $is_block_theme)) {
                return;
            }

            add_theme_support('menus');
        }
    }
}
