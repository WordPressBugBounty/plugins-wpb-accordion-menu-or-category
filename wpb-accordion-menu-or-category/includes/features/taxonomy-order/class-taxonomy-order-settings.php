<?php

if (! defined('ABSPATH')) exit;

/**
 * Per-taxonomy settings + shared constants for the Taxonomy Order feature.
 *
 * Settings live in one small autoloaded option (read on every front-end
 * get_terms() call by WPBean_ME_Taxonomy_Order_Query), keyed by taxonomy:
 *
 *   [ 'product_cat' => [ 'auto_sort' => true, 'max_depth' => 0, 'lock_hierarchy' => false, 'ordered' => true ], ... ]
 *
 * The order itself is NOT stored here — it's term meta under META_KEY, the
 * same key WooCommerce uses for product categories and attribute terms, so
 * WooCommerce's native "custom ordering" and ours stay in sync.
 */
class WPBean_ME_Taxonomy_Order_Settings
{
    public const OPTION_KEY = 'wpbean_me_taxonomy_order_settings';
    public const META_KEY   = 'order';

    public const DEFAULTS = [
        // Apply the custom order to get_terms() & friends site-wide.
        'auto_sort'      => true,
        // Maximum number of levels (1 = flat, 0 = unlimited).
        'max_depth'      => 0,
        // Reorder among siblings only — never change a term's parent.
        'lock_hierarchy' => false,
        // Set the first time an order is saved; until then the taxonomy is
        // left completely untouched on the front end (no extra SQL).
        'ordered'        => false,
    ];

    /** @var array|null */
    private static $cache = null;

    /**
     * Every saved taxonomy's settings, raw (not merged with defaults).
     */
    public static function all(): array
    {
        if (null === self::$cache) {
            $saved       = get_option(self::OPTION_KEY, []);
            self::$cache = is_array($saved) ? $saved : [];
        }
        return self::$cache;
    }

    /**
     * One taxonomy's settings merged with defaults.
     */
    public static function get(string $taxonomy): array
    {
        $all   = self::all();
        $saved = isset($all[$taxonomy]) && is_array($all[$taxonomy]) ? $all[$taxonomy] : [];
        return self::sanitize(wp_parse_args($saved, self::DEFAULTS));
    }

    /**
     * Merges $values into a taxonomy's settings and persists them.
     */
    public static function update(string $taxonomy, array $values): array
    {
        $all            = self::all();
        $current        = self::get($taxonomy);
        $next           = self::sanitize(array_merge($current, array_intersect_key($values, self::DEFAULTS)));
        $all[$taxonomy] = $next;

        update_option(self::OPTION_KEY, $all, true);
        self::$cache = $all;

        return $next;
    }

    private static function sanitize(array $s): array
    {
        return [
            'auto_sort'      => (bool) $s['auto_sort'],
            'max_depth'      => max(0, min(50, (int) $s['max_depth'])),
            'lock_hierarchy' => (bool) $s['lock_hierarchy'],
            'ordered'        => (bool) $s['ordered'],
        ];
    }

    /**
     * Taxonomies that make no sense to order (internal/UI-less ones are
     * already dropped by the show_ui check in get_taxonomies()).
     */
    private static function excluded(): array
    {
        return (array) apply_filters('wpbean_me_taxonomy_order_excluded_taxonomies', [
            'nav_menu',
            'link_category',
            'post_format',
            'wp_theme',
            'wp_template_part_area',
            'product_type',
            'product_visibility',
        ]);
    }

    /**
     * Orderable taxonomies the current user may manage, keyed by name.
     *
     * @return WP_Taxonomy[]
     */
    public static function get_taxonomies(): array
    {
        $out      = [];
        $excluded = self::excluded();

        foreach (get_taxonomies(['show_ui' => true], 'objects') as $name => $tax) {
            if (in_array($name, $excluded, true)) {
                continue;
            }
            if (! current_user_can($tax->cap->manage_terms)) {
                continue;
            }
            $out[$name] = $tax;
        }

        return (array) apply_filters('wpbean_me_taxonomy_order_taxonomies', $out);
    }

    /**
     * Whether WooCommerce itself already sorts this taxonomy by the 'order'
     * term meta (product categories always; attributes when their
     * "Default sort order" is "Custom ordering").
     */
    public static function is_woocommerce_native(string $taxonomy): bool
    {
        if (! class_exists('WooCommerce')) {
            return false;
        }
        if (function_exists('taxonomy_is_product_attribute') && taxonomy_is_product_attribute($taxonomy)) {
            return function_exists('wc_attribute_orderby') && 'menu_order' === wc_attribute_orderby($taxonomy);
        }
        return in_array($taxonomy, (array) apply_filters('woocommerce_sortable_taxonomies', ['product_cat']), true);
    }
}
