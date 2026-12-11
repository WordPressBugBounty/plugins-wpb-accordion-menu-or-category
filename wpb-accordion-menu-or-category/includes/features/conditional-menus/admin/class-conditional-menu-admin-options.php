<?php
defined('ABSPATH') || exit;

/**
 * Shared admin-side option lists for Conditional Menus screens. Extracted
 * from WPBean_ME_Conditional_Menus_Nav_Integration so both the Manage
 * Locations screen and the Edit Menus (per-item conditions) screen build
 * these `{value,label}` lists identically instead of duplicating them.
 */
class WPBean_ME_Conditional_Menu_Admin_Options
{
    public static function nav_menus(): array
    {
        $menus = get_terms(['taxonomy' => 'nav_menu', 'hide_empty' => false]);
        if (is_wp_error($menus)) {
            return [];
        }
        $options = [];
        foreach ($menus as $menu) {
            $options[] = ['value' => (string) $menu->term_id, 'label' => $menu->name];
        }
        return $options;
    }

    public static function nav_menu_locations(): array
    {
        $options = [];
        foreach (get_registered_nav_menus() as $slug => $label) {
            $options[] = ['value' => $slug, 'label' => $label];
        }
        return $options;
    }

    public static function taxonomies(): array
    {
        $taxonomies = get_taxonomies(['public' => true, 'show_ui' => true], 'objects');
        $options    = [];
        foreach ($taxonomies as $tax) {
            $options[] = ['value' => $tax->name, 'label' => $tax->label];
        }
        return $options;
    }

    public static function post_types(): array
    {
        $post_types = get_post_types(['public' => true], 'objects');
        $exclude    = ['attachment', 'elementor_library'];
        $options    = [];
        foreach ($post_types as $pt) {
            if (in_array($pt->name, $exclude, true)) {
                continue;
            }
            $options[] = ['value' => $pt->name, 'label' => $pt->label];
        }
        return $options;
    }

    public static function user_roles(): array
    {
        $options = [];
        foreach (wp_roles()->get_names() as $slug => $label) {
            $options[] = ['value' => $slug, 'label' => translate_user_role($label)];
        }
        return $options;
    }

    public static function woocommerce_active(): bool
    {
        return class_exists('WooCommerce');
    }
}
