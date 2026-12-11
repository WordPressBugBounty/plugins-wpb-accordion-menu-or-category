<?php

if (! defined('ABSPATH')) {
    exit;
}

/**
 * Taxonomy Order — entirely free, no Pro tier.
 *
 * Drag-and-drop ordering (and re-parenting) of terms for any core, custom or
 * WooCommerce taxonomy, from WPBean Menu Extender → Taxonomy Order. The order is
 * stored as the 'order' term meta (WooCommerce's own key) and applied to
 * get_terms() site-wide per taxonomy. See:
 *  - class-taxonomy-order-settings.php             per-taxonomy settings + constants
 *  - frontend/class-taxonomy-order-query.php       applies the order to WP_Term_Query
 *  - admin/rest/class-rest-taxonomy-order-controller.php   load/save/reset API
 *  - src/features/taxonomy-order/admin/            React screen
 */
class WPBean_ME_Taxonomy_Order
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
        $base = WPBean_ME_PATH . '/includes/features/taxonomy-order';

        include_once $base . '/class-taxonomy-order-settings.php';
        include_once $base . '/frontend/class-taxonomy-order-query.php';
        include_once $base . '/admin/rest/class-rest-taxonomy-order-controller.php';
    }

    private function classes_initializer()
    {
        new WPBean_ME_Taxonomy_Order_Query();

        add_action('rest_api_init', function () {
            (new WPBean_ME_REST_Taxonomy_Order_Controller())->register_routes();
        });
    }
}
