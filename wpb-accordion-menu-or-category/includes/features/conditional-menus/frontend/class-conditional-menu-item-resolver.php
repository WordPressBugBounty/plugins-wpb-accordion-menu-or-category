<?php
defined('ABSPATH') || exit;

/**
 * Owns the `wp_nav_menu_objects` filter — runs once per wp_nav_menu() call,
 * after items are fetched/sorted but before the walker renders them. Hides
 * individual items whose saved conditions (Pro, see
 * admin/rest/class-rest-menu-item-conditions-controller.php) don't match the
 * current request, and — since a hidden item can't sensibly keep visible
 * children — cascades that hiding down to descendants too.
 */
class WPBean_ME_Conditional_Menu_Item_Resolver
{
    const META_KEY = '_wpbean_me_item_conditions';

    /** @var array<int, bool>|null Request-scoped memo: item ID => matches current request. */
    private static $matches_cache = null;

    public static function init()
    {
        add_filter('wp_nav_menu_objects', [__CLASS__, 'filter_items']);
    }

    public static function filter_items($items)
    {
        if (empty($items)) {
            return $items;
        }

        if (null === self::$matches_cache) {
            self::$matches_cache = [];
        }

        $hidden_ids = [];

        foreach ($items as $item) {
            if (! self::item_matches($item->ID)) {
                $hidden_ids[$item->db_id ?? $item->ID] = true;
            }
        }

        if (empty($hidden_ids)) {
            return $items;
        }

        // Cascade: a hidden item's children must disappear too, rather than
        // becoming orphaned top-level items. Fixed-point loop since item
        // order in $items doesn't guarantee parents appear before children.
        $changed = true;
        while ($changed) {
            $changed = false;
            foreach ($items as $item) {
                $id     = $item->db_id ?? $item->ID;
                $parent = (int) ($item->menu_item_parent ?? 0);

                if (! isset($hidden_ids[$id]) && $parent && isset($hidden_ids[$parent])) {
                    $hidden_ids[$id] = true;
                    $changed         = true;
                }
            }
        }

        return array_values(array_filter($items, function ($item) use ($hidden_ids) {
            return ! isset($hidden_ids[$item->db_id ?? $item->ID]);
        }));
    }

    private static function item_matches(int $post_id): bool
    {
        if (isset(self::$matches_cache[$post_id])) {
            return self::$matches_cache[$post_id];
        }

        $raw  = get_post_meta($post_id, self::META_KEY, true);
        $data = $raw ? json_decode($raw, true) : null;

        if (! is_array($data) || empty($data['conditions'])) {
            // No conditions saved for this item — unconditionally visible.
            return self::$matches_cache[$post_id] = true;
        }

        $match_type = in_array($data['matchType'] ?? 'all', ['all', 'any'], true) ? $data['matchType'] : 'all';

        return self::$matches_cache[$post_id] = WPBean_ME_Conditional_Menu_Evaluator::matches($data['conditions'], $match_type);
    }
}
