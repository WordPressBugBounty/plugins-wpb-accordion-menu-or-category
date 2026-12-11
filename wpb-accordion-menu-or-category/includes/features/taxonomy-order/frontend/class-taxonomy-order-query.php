<?php

if (! defined('ABSPATH')) exit;

/**
 * Applies the saved custom term order to WP_Term_Query (get_terms(),
 * wp_list_categories(), widgets, get_the_terms(), the REST terms endpoints,
 * admin term list tables, WooCommerce listings, our own Category Accordion…).
 *
 * Only kicks in when ALL of:
 *  - every queried taxonomy has "Apply custom order" on and has been ordered at least once;
 *  - the query is sorting by 'name' (WordPress's default) — any other explicit
 *    orderby (count, slug, include, meta_value, term_id…) is respected;
 *  - WooCommerce isn't already doing the same sort natively (force_menu_order_sort);
 *  - the admin user didn't click a column header to sort a list table.
 *
 * Opt a single query out with `'wpbean_me_skip_order' => true`, or globally via
 * the `wpbean_me_taxonomy_order_apply` filter.
 *
 * Uses a correlated sub-select instead of a JOIN so a term with duplicate
 * 'order' meta rows can never duplicate result rows, and terms with no order
 * yet (e.g. created after the last save) simply sort last, alphabetically.
 */
class WPBean_ME_Taxonomy_Order_Query
{
    public function __construct()
    {
        // After WooCommerce's own wc_terms_clauses (priority 99).
        add_filter('terms_clauses', [$this, 'apply_order'], 100, 3);
    }

    /**
     * @param array    $clauses
     * @param string[] $taxonomies
     * @param array    $args
     */
    public function apply_order($clauses, $taxonomies, $args)
    {
        global $wpdb;

        if (! is_array($clauses) || empty($taxonomies) || ! is_array($args)) {
            return $clauses;
        }

        if (! empty($args['wpbean_me_skip_order'])) {
            return $clauses;
        }

        // Counting — no ordering involved.
        if (isset($clauses['fields']) && false !== stripos($clauses['fields'], 'COUNT(')) {
            return $clauses;
        }

        $orderby = isset($args['orderby']) && is_string($args['orderby']) ? strtolower($args['orderby']) : '';
        if ('name' !== $orderby || empty($clauses['orderby'])) {
            return $clauses;
        }

        // WooCommerce is already sorting by the same 'order' meta, or by numeric name.
        if (! empty($args['force_menu_order_sort']) || ! empty($args['force_numeric_name'])) {
            return $clauses;
        }

        // An admin explicitly sorted a list table by a column.
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only check of a list-table sort param
        if (is_admin() && ! wp_doing_ajax() && isset($_GET['orderby'])) {
            return $clauses;
        }

        foreach ((array) $taxonomies as $taxonomy) {
            $settings = WPBean_ME_Taxonomy_Order_Settings::get((string) $taxonomy);
            if (! $settings['auto_sort'] || ! $settings['ordered']) {
                return $clauses;
            }
        }

        if (! apply_filters('wpbean_me_taxonomy_order_apply', true, $taxonomies, $args)) {
            return $clauses;
        }

        $dir = (isset($clauses['order']) && 'DESC' === strtoupper(trim((string) $clauses['order']))) ? 'DESC' : 'ASC';
        $key = esc_sql(WPBean_ME_Taxonomy_Order_Settings::META_KEY);

        // $clauses['order'] is still appended after this by WP_Term_Query,
        // so it ends up applying to the t.name tiebreaker.
        $clauses['orderby'] = "ORDER BY COALESCE((SELECT CAST(wpbme_o.meta_value AS SIGNED) FROM {$wpdb->termmeta} AS wpbme_o WHERE wpbme_o.term_id = t.term_id AND wpbme_o.meta_key = '{$key}' LIMIT 1), 2147483647) {$dir}, t.name";

        return $clauses;
    }
}
