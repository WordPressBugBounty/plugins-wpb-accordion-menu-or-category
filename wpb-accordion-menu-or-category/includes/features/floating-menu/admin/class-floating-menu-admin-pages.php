<?php

if (! defined('ABSPATH')) exit;

/**
 * Registers the Floating Menu feature's admin submenu pages and React-app
 * page configs. Called by WPBean_ME_AdminPages via the feature registry —
 * mirrors class-sticky-admin-pages.php.
 */
class WPBean_ME_Floating_Menu_Admin_Pages
{
    /**
     * Registers this feature's submenu pages under the given parent slug.
     */
    public static function register_menu(string $parent_slug): void
    {
        add_submenu_page(
            $parent_slug,
            esc_html__('WPB Floating Menus', 'wpb-accordion-menu-or-category'),
            esc_html__('Floating Menu', 'wpb-accordion-menu-or-category'),
            'manage_options',
            'wpb-floating-menus',
            function () {
                echo '<div class="wrap wpbean-me-wrapper" id="wpbean-me-floating-menus-app"></div>';
            },
        );

        // Edit floating menu — hidden submenu (no visible link needed)
        add_submenu_page(
            $parent_slug,
            esc_html__('Edit Floating Menu', 'wpb-accordion-menu-or-category'),
            null,
            'manage_options',
            'wpb-floating-menu',
            function () {
                // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only GET param passed as a data attribute to React; no form data processed
                $id = isset($_GET['id']) ? absint($_GET['id']) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
                echo '<div class="wrap wpbean-me-wrapper" id="wpbean-me-floating-menu-app" data-id="' . esc_attr($id) . '"></div>';
            }
        );
    }

    /**
     * Returns this feature's admin-page configs, consumed by
     * WPBean_ME_AdminPages::enqueue_react_app().
     */
    public static function get_page_configs(): array
    {
        return [
            [
                'page_url'      => WPBean_ME_ADMIN_HOOK_PREFIX . 'wpb-floating-menus',
                'handle'        => 'wpbean-me-floatingMenusCrud',
                'build_path'    => '../features/floating-menu/admin/assets/build/',
                'app_name'      => 'floatingMenusCrud',
                'enqueue_media' => false,
                'enabled'       => true,
            ],
            [
                'page_url'      => WPBean_ME_ADMIN_HOOK_PREFIX . 'wpb-floating-menu',
                'handle'        => 'wpbean-me-floatingMenuDetails',
                'build_path'    => '../features/floating-menu/admin/assets/build/',
                'app_name'      => 'floatingMenuDetails',
                // The custom-item icon picker's "upload a custom SVG" path
                // opens the real Media Library.
                'enqueue_media' => true,
                // The icon picker grid renders Font Awesome classes.
                'icon_fonts'    => ['wpbean_me_font_awesome_five'],
                'enabled'       => true,
            ],
        ];
    }
}
