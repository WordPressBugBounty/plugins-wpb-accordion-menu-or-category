<?php

if (! defined('ABSPATH')) exit;

/**
 * Single source of truth for the plugin's switchable features.
 *
 * To add a new feature, add one entry below pointing at its bootstrap class
 * (the class that has an init() method and registers shortcodes/scripts) and,
 * if it ships admin pages, its admin-pages class (register_menu()/get_page_configs()).
 * Everything else (bootstrapping, admin menu registration, enable/disable) is
 * driven from this list — no other shared file needs a per-feature edit.
 */
class WPBean_ME_Feature_Registry
{
    /**
     * @var array<string, array{
     *     bootstrap_class: string|null,
     *     bootstrap_path: string|null,
     *     admin_pages_class: string|null,
     *     admin_pages_path: string|null,
     * }>
     */
    private static $features = [
        'accordion_menu' => [
            'bootstrap_class'   => 'WPBean_ME_Accordion_Menu',
            'bootstrap_path'    => 'includes/features/accordion-menu/class-accordion-menu.php',
            'admin_pages_class' => 'WPBean_ME_Accordion_Admin_Pages',
            'admin_pages_path'  => 'includes/features/accordion-menu/admin/class-accordion-admin-pages.php',
        ],
        'sticky_menu' => [
            'bootstrap_class'   => 'WPBean_ME_Sticky_Menu',
            'bootstrap_path'    => 'includes/features/sticky-menu/class-sticky-menu.php',
            'admin_pages_class' => 'WPBean_ME_Sticky_Admin_Pages',
            'admin_pages_path'  => 'includes/features/sticky-menu/admin/class-sticky-admin-pages.php',
        ],
        // Conditional Menus has no admin page of its own — its UI is embedded
        // directly into Appearance > Menus > Manage Locations (see
        // includes/features/conditional-menus/admin/class-conditional-menus-nav-menus-integration.php),
        // which is wired up from the feature's own bootstrap, not from here.
        'conditional_menus' => [
            'bootstrap_class'   => 'WPBean_ME_Conditional_Menus',
            'bootstrap_path'    => 'includes/features/conditional-menus/class-conditional-menus.php',
            'admin_pages_class' => null,
            'admin_pages_path'  => null,
        ],
        'menu_icons' => [
            'bootstrap_class'   => 'WPBean_ME_Menu_Icons',
            'bootstrap_path'    => 'includes/features/menu-icons/class-menu-icons.php',
            'admin_pages_class' => null,
            'admin_pages_path'  => null,
        ],
        // Categories Icon has a hard runtime dependency on Menu Icons — see
        // WPBean_ME_Taxonomy_Icon_Fields's constructor guard, which bails
        // out unless is_enabled('menu_icons') is also true.
        'categories_icon' => [
            'bootstrap_class'   => 'WPBean_ME_Categories_Icon',
            'bootstrap_path'    => 'includes/features/categories-icon/class-categories-icon.php',
            'admin_pages_class' => null,
            'admin_pages_path'  => null,
        ],
        // Menu Cart has a hard runtime dependency on WooCommerce — see
        // WPBean_ME_Menu_Cart_Auto_Render's guard, which bails out unless
        // wpbean_me_is_woocommerce_active() is also true. No admin page of
        // its own — configured via a modal on the Plugin Settings screen
        // (see IconSettingsModal-style MenuCartSettingsModal.jsx).
        'menu_cart' => [
            'bootstrap_class'   => 'WPBean_ME_Menu_Cart',
            'bootstrap_path'    => 'includes/features/menu-cart/class-menu-cart.php',
            'admin_pages_class' => null,
            'admin_pages_path'  => null,
        ],
        // Login Logout Menu has no admin page of its own — free tier is a
        // meta box on Appearance > Menus (see
        // class-login-logout-nav-menu-meta-box.php), Pro settings are a
        // modal on the Plugin Settings screen (LoginLogoutSettingsModal.jsx),
        // same shape as Menu Cart/Menu Icons.
        'login_logout_menu' => [
            'bootstrap_class'   => 'WPBean_ME_Login_Logout_Menu',
            'bootstrap_path'    => 'includes/features/login-logout-menu/class-login-logout-menu.php',
            'admin_pages_class' => null,
            'admin_pages_path'  => null,
        ],
        // Floating Menu — multiple independent floating action-button menus
        // (from a custom item repeater or an existing nav menu), rule-based
        // display like Sticky Menu. See includes/features/floating-menu/.
        'floating_menu' => [
            'bootstrap_class'   => 'WPBean_ME_Floating_Menu',
            'bootstrap_path'    => 'includes/features/floating-menu/class-floating-menu.php',
            'admin_pages_class' => 'WPBean_ME_Floating_Menu_Admin_Pages',
            'admin_pages_path'  => 'includes/features/floating-menu/admin/class-floating-menu-admin-pages.php',
        ],
        // Menu Duplicator has no admin page of its own — it's entirely free
        // and embedded directly into Appearance > Menus (Edit Menus screen):
        // a "Duplicate Menu" button next to Delete Menu, and a "Duplicate"
        // action on every individual menu item next to Remove/Cancel. See
        // includes/features/menu-duplicator/admin/class-menu-duplicator-admin.php.
        'menu_duplicator' => [
            'bootstrap_class'   => 'WPBean_ME_Menu_Duplicator',
            'bootstrap_path'    => 'includes/features/menu-duplicator/class-menu-duplicator.php',
            'admin_pages_class' => null,
            'admin_pages_path'  => null,
        ],
        // Bulk Custom Links — entirely free, no admin page of its own. A
        // "Bulk Custom Links" meta box on Appearance > Menus that adds many
        // custom links (with optional nesting) in one go via core's own
        // add-menu-item AJAX. See
        // includes/features/bulk-custom-links/admin/class-bulk-custom-links-meta-box.php.
        'bulk_custom_links' => [
            'bootstrap_class'   => 'WPBean_ME_Bulk_Custom_Links',
            'bootstrap_path'    => 'includes/features/bulk-custom-links/class-bulk-custom-links.php',
            'admin_pages_class' => null,
            'admin_pages_path'  => null,
        ],
        // Import Export Menu — no admin page of its own. Export/import/backups
        // live in a modal on the Plugin Settings screen (ImportExportModal.jsx),
        // with "Export menu" / "Import / Backups" shortcuts injected into
        // Appearance > Menus. Free: export, import (preview + Undo), manual
        // backups; Pro: before-delete backups, image-icon download, other
        // plugins' meta, Conditional Menus rules, old-domain URL replacement.
        // See includes/features/import-export-menu/.
        'import_export_menu' => [
            'bootstrap_class'   => 'WPBean_ME_Import_Export_Menu',
            'bootstrap_path'    => 'includes/features/import-export-menu/class-import-export-menu.php',
            'admin_pages_class' => null,
            'admin_pages_path'  => null,
        ],
        // Taxonomy Order — entirely free. Drag-and-drop term ordering (with
        // re-parenting / depth limits) for any core, custom or WooCommerce
        // taxonomy, stored as WooCommerce-compatible 'order' term meta and
        // applied to get_terms() site-wide. See includes/features/taxonomy-order/.
        'taxonomy_order' => [
            'bootstrap_class'   => 'WPBean_ME_Taxonomy_Order',
            'bootstrap_path'    => 'includes/features/taxonomy-order/class-taxonomy-order.php',
            'admin_pages_class' => 'WPBean_ME_Taxonomy_Order_Admin_Pages',
            'admin_pages_path'  => 'includes/features/taxonomy-order/admin/class-taxonomy-order-admin-pages.php',
        ],
    ];

    /**
     * Returns every registered feature, keyed by its plugin-settings toggle key.
     *
     * @return array<string, array>
     */
    public static function all(): array
    {
        return self::$features;
    }

    /**
     * Whether a feature's toggle is enabled in Plugin Settings.
     */
    public static function is_enabled(string $key): bool
    {
        return (bool) WPBean_ME_REST_Plugin_Settings_Controller::get_option($key);
    }
}
