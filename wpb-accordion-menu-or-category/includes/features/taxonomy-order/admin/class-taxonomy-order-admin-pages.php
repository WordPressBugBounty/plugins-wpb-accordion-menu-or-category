<?php

if (! defined('ABSPATH')) exit;

/**
 * Registers the Taxonomy Order admin page and its React-app page config.
 * Called by WPBean_ME_AdminPages via the feature registry.
 */
class WPBean_ME_Taxonomy_Order_Admin_Pages
{
    public const PAGE_SLUG = 'wpb-taxonomy-order';

    public static function register_menu(string $parent_slug): void
    {
        add_submenu_page(
            $parent_slug,
            esc_html__('Taxonomy Order', 'wpb-accordion-menu-or-category'),
            esc_html__('Taxonomy Order', 'wpb-accordion-menu-or-category'),
            'manage_options',
            self::PAGE_SLUG,
            function () {
                // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only GET param passed to React as the initially selected taxonomy
                $taxonomy = isset($_GET['taxonomy']) ? sanitize_key(wp_unslash($_GET['taxonomy'])) : '';
                echo '<div class="wrap wpbean-me-wrapper" id="wpbean-me-taxonomy-order-app" data-taxonomy="' . esc_attr($taxonomy) . '"></div>';
            }
        );
    }

    public static function get_page_configs(): array
    {
        return [
            [
                'page_url'      => WPBean_ME_ADMIN_HOOK_PREFIX . self::PAGE_SLUG,
                'handle'        => 'wpbean-me-taxonomyOrder',
                'build_path'    => '../features/taxonomy-order/admin/assets/build/',
                'app_name'      => 'taxonomyOrder',
                'enqueue_media' => false,
                'enabled'       => true,
            ],
        ];
    }
}
