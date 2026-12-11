<?php

if (! defined('ABSPATH')) {
    exit;
}

class WPBean_ME_WooCommerce
{
    /**
     * Class constructor.
     */
    public function __construct()
    {
        add_filter('wpb_wcma_wp_list_categories_args', array($this, 'filter_out_of_stock'), 10);
    }

    /**
     * Filter out of stock categories.
     *
     * @param array $args Arguments for wp_list_categories.
     *
     * @return array
     */

    public function filter_out_of_stock($args)
    {
        if (!isset($args) || empty($args)) {
            return;
        }

        if (!array_key_exists('shortcode_id', $args) || !array_key_exists('taxonomy', $args)) {
            return $args;
        }

        if ('product_cat' !== $args['taxonomy']) {
            return $args;
        }

        $tax_hide_out_of_stock = get_post_meta($args['shortcode_id'], 'wpb_wmca_tax_hide_out_of_stock', true);

        if ('1' !== $tax_hide_out_of_stock) {
            return $args;
        }

        $terms = get_terms(array(
            'taxonomy'   => 'product_cat',
            'hide_empty' => false,
        ));

        $exclude_ids = array();

        foreach ($terms as $term) {
            $products = wc_get_products(array(
                'status'       => 'publish',
                'stock_status' => 'instock',
                'limit'        => 1,
                'category'     => array($term->slug),
            ));

            // If no in-stock products, exclude this category
            if (empty($products)) {
                $exclude_ids[] = $term->term_id;
            }
        }

        if (! empty($exclude_ids)) {
            $args['exclude'] = $exclude_ids;
        }

        return $args;
    }
}
