<?php

if (! defined('ABSPATH')) {
    exit;
}

/**
 * Auto-injects every published sticky item's config into sticky.js — no
 * shortcode is involved, a sticky item pins an *existing* element (found via
 * CSS selector) rather than generating new markup, the same "no shortcode,
 * automatic" shape as WPBean_ME_Menu_Cart_Auto_Render.
 *
 * Include/exclude condition matching (pages/posts/categories/tags/post types) is
 * evaluated here, server-side, against the current request — deliberately
 * NOT via WPBean_ME_Conditional_Menu_Evaluator, which is built around
 * Conditional Menus' richer role/schedule/device condition schema; reusing
 * it would make Sticky Menu runtime-depend on that feature being enabled,
 * which isn't warranted for a plain page/post/taxonomy exclude list.
 */
class WPBean_ME_Sticky_Auto_Render
{

    /** @var WPBean_ME_Sticky_Items_Repository */
    private $repository;

    public function __construct()
    {
        $this->repository = new WPBean_ME_Sticky_Items_Repository();

        add_action('wp_enqueue_scripts', array($this, 'register_assets'));
        add_action('wp_enqueue_scripts', array($this, 'maybe_enqueue'), 20);
    }

    public function register_assets()
    {
        $assets_url  = WPBean_ME_URL . '/includes/features/sticky-menu/frontend/assets';
        $assets_path = WPBean_ME_PATH . '/includes/features/sticky-menu/frontend/assets';

        $asset_file = $assets_path . '/sticky.asset.php';
        $asset      = file_exists($asset_file) ? include $asset_file : array(
            'dependencies' => array(),
            'version'      => WPBean_ME_VERSION,
        );

        wp_register_script(
            'wpbean_me_sticky_script',
            $assets_url . '/sticky.js',
            $asset['dependencies'],
            $asset['version'],
            true
        );

        wp_register_style(
            'wpbean_me_sticky_style',
            $assets_url . '/sticky.css',
            array(),
            $asset['version']
        );
    }

    public function maybe_enqueue()
    {
        $items = $this->applicable_items();

        if (empty($items)) {
            return;
        }

        wp_enqueue_script('wpbean_me_sticky_script');
        wp_enqueue_style('wpbean_me_sticky_style');

        wp_localize_script('wpbean_me_sticky_script', 'wpbean_me_sticky_items', $items);
    }

    /**
     * Published items, minus any whose include/exclude conditions reject the current
     * request, minus (as a second gate — see class docblock) any Pro-only
     * config left over from a licence that has since lapsed.
     */
    private function applicable_items(): array
    {
        $items      = $this->repository->get_published();
        $is_pro     = wpbean_me_is_pro();
        $applicable = [];

        foreach ($items as $item) {
            $config = is_array($item['config']) ? $item['config'] : [];

            if (empty($config['target_selector'])) {
                continue;
            }

            if ($is_pro && ! $this->passes_conditions($config)) {
                continue;
            }

            if (! $is_pro) {
                unset(
                    $config['devices'],
                    $config['opacity'],
                    $config['scroll_range'],
                    $config['min_screen_width'],
                    $config['max_screen_width'],
                    $config['push_up_selector'],
                    $config['scroll_direction_reveal'],
                    $config['custom_class'],
                    $config['style'],
                    $config['condition_mode'],
                    $config['exclude']
                );
            }

            $config['id'] = (int) $item['id'];

            $applicable[] = $config;
        }

        return $applicable;
    }

    /**
     * `exclude` holds the rule lists (key kept for backward compatibility);
     * `condition_mode` decides how they apply:
     *  - exclude (default): stick everywhere except where a rule matches.
     *  - include: stick only where a rule matches. With no rules selected
     *    the item sticks everywhere, so switching the mode on its own never
     *    silently hides an item.
     */
    private function passes_conditions(array $config): bool
    {
        $rules   = is_array($config['exclude'] ?? null) ? $config['exclude'] : [];
        $matches = $this->matches_rules($rules);

        if ('include' === ($config['condition_mode'] ?? 'exclude')) {
            return $matches || ! $this->has_rules($rules);
        }

        return ! $matches;
    }

    private function has_rules(array $rules): bool
    {
        foreach (['pages', 'posts', 'categories', 'tags', 'post_types', 'woocommerce_pages'] as $key) {
            if (! empty($rules[$key])) {
                return true;
            }
        }

        return false;
    }

    private function matches_rules(array $exclude): bool
    {

        $post_id   = get_queried_object_id();
        $post_type = get_post_type();

        if (! empty($exclude['pages']) && is_page($exclude['pages'])) {
            return true;
        }

        if (! empty($exclude['posts']) && is_singular() && in_array($post_id, array_map('absint', $exclude['posts']), true)) {
            return true;
        }

        if (! empty($exclude['post_types']) && $post_type && in_array($post_type, $exclude['post_types'], true)) {
            return true;
        }

        if (! empty($exclude['categories']) && is_singular() && has_category(array_map('absint', $exclude['categories']), $post_id)) {
            return true;
        }

        if (! empty($exclude['tags']) && is_singular() && has_tag(array_map('absint', $exclude['tags']), $post_id)) {
            return true;
        }

        if (! empty($exclude['woocommerce_pages']) && $this->is_woocommerce_page($exclude['woocommerce_pages'])) {
            return true;
        }

        return false;
    }

    private function is_woocommerce_page(array $pages): bool
    {
        if (! class_exists('WooCommerce')) {
            return false;
        }

        foreach ($pages as $page) {
            switch ($page) {
                case 'shop':
                    if (function_exists('is_shop') && is_shop()) {
                        return true;
                    }
                    break;
                case 'cart':
                    if (function_exists('is_cart') && is_cart()) {
                        return true;
                    }
                    break;
                case 'checkout':
                    if (function_exists('is_checkout') && is_checkout()) {
                        return true;
                    }
                    break;
                case 'my_account':
                    if (function_exists('is_account_page') && is_account_page()) {
                        return true;
                    }
                    break;
            }
        }

        return false;
    }
}
