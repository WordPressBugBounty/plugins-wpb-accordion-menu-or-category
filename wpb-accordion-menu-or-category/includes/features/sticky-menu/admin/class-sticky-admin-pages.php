<?php

if (! defined('ABSPATH')) exit;

/**
 * Registers the Sticky Menu feature's admin submenu pages and React-app
 * page configs. Called by WPBean_ME_AdminPages via the feature registry —
 * mirrors class-accordion-admin-pages.php.
 */
class WPBean_ME_Sticky_Admin_Pages
{
    /**
     * Registers this feature's submenu pages under the given parent slug.
     */
    public static function register_menu(string $parent_slug): void
    {
        add_submenu_page(
            $parent_slug,
            esc_html__('WPB Sticky Menu & Elements', 'wpb-accordion-menu-or-category'),
            esc_html__('Sticky Menu', 'wpb-accordion-menu-or-category'),
            'manage_options',
            'wpb-sticky-items',
            function () {
                echo '<div class="wrap wpbean-me-wrapper" id="wpbean-me-sticky-items-app"></div>';
            },
        );

        // Edit sticky item — hidden submenu (no visible link needed)
        add_submenu_page(
            $parent_slug,
            esc_html__('Edit Sticky Item', 'wpb-accordion-menu-or-category'),
            null,
            'manage_options',
            'wpb-sticky-item',
            function () {
                // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only GET param passed as a data attribute to React; no form data processed
                $id = isset($_GET['id']) ? absint($_GET['id']) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
                echo '<div class="wrap wpbean-me-wrapper" id="wpbean-me-sticky-item-app" data-id="' . esc_attr($id) . '"></div>';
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
                'page_url'      => WPBean_ME_ADMIN_HOOK_PREFIX . 'wpb-sticky-items',
                'handle'        => 'wpbean-me-stickyItemsCrud',
                'build_path'    => '../features/sticky-menu/admin/assets/build/',
                'app_name'      => 'stickyItemsCrud',
                'enqueue_media' => false,
                'enabled'       => true,
            ],
            [
                'page_url'      => WPBean_ME_ADMIN_HOOK_PREFIX . 'wpb-sticky-item',
                'handle'        => 'wpbean-me-stickyItemDetails',
                'build_path'    => '../features/sticky-menu/admin/assets/build/',
                'app_name'      => 'stickyItemDetails',
                'enqueue_media' => false,
                'enabled'       => true,
            ],
        ];
    }
}
