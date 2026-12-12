<?php

if (! defined('ABSPATH')) exit;

/**
 * Registers the Accordion Menu feature's admin submenu pages and
 * React-app page configs. Called by WPBean_ME_AdminPages via the
 * feature registry — no other shared file needs accordion-specific code.
 */
class WPBean_ME_Accordion_Admin_Pages
{
    /**
     * Registers this feature's submenu pages under the given parent slug.
     */
    public static function register_menu(string $parent_slug): void
    {
        add_submenu_page(
            $parent_slug,
            esc_html__('Accordion Menus', 'wpb-accordion-menu-or-category'),
            esc_html__('Accordion Menus', 'wpb-accordion-menu-or-category'),
            'manage_options',
            'wpb-accordions',
            function () {
                echo '<div class="wrap wpbean-me-wrapper" id="wpbean-me-accordions-app"></div>';
            },
        );

        // Edit accordion — hidden submenu (no visible link needed)
        add_submenu_page(
            $parent_slug,
            esc_html__('Edit WPB Accordion Menu ShortCode', 'wpb-accordion-menu-or-category'),
            null,
            'manage_options',
            'wpb-accordion',
            function () {
                // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only GET param passed as a data attribute to React; no form data processed
                $id = isset($_GET['id']) ? absint($_GET['id']) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
                echo '<div class="wrap wpbean-me-wrapper" id="wpbean-me-edit-accordion-app" data-id="' . esc_attr($id) . '"></div>';
            }
        );

        // Accordion Settings — hidden submenu, reached via the "Manage Settings"
        // link on the Plugin Settings screen or the gear icon on the Accordions list.
        add_submenu_page(
            $parent_slug,
            esc_html__('Accordion Settings', 'wpb-accordion-menu-or-category'),
            null,
            'manage_options',
            'wpb-accordion-settings',
            function () {
                echo '<div class="wrap wpbean-me-wrapper" id="wpbean-me-accordion-settings-app"></div>';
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
                'page_url'      => WPBean_ME_ADMIN_HOOK_PREFIX . 'wpb-accordions',
                'handle'        => 'wpbean-me-accordionsCrud',
                'build_path'    => '../features/accordion-menu/admin/assets/build/',
                'app_name'      => 'accordionsCrud',
                'enqueue_media' => true,
                'enabled'       => true,
            ],
            [
                'page_url'          => WPBean_ME_ADMIN_HOOK_PREFIX . 'wpb-accordion',
                'handle'            => 'wpbean-me-accordionDetails',
                'build_path'        => '../features/accordion-menu/admin/assets/build/',
                'app_name'          => 'accordionDetails',
                'enqueue_media'     => true,
                'enqueue_quicktags' => true,
                'enabled'           => true,
            ],
            [
                'page_url'      => WPBean_ME_ADMIN_HOOK_PREFIX . 'wpb-accordion-settings',
                'handle'        => 'wpbean-me-accordionSettings',
                'build_path'    => '../features/accordion-menu/admin/assets/build/',
                'app_name'      => 'accordionSettings',
                'enqueue_media' => false,
                'enabled'       => true,
            ],
        ];
    }
}
