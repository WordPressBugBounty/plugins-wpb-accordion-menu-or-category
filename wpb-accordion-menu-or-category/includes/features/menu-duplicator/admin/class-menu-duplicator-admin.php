<?php

if (! defined('ABSPATH')) {
    exit;
}

/**
 * Embeds Menu Duplicator directly into the native Appearance > Menus > Edit
 * Menus screen — no admin page of its own. WordPress gives no PHP hook for
 * either "next to Delete Menu" or "inside a menu item's Remove/Cancel row"
 * (see Walker_Nav_Menu_Edit::start_el() in core), so a small vanilla-JS
 * bundle does its own DOM work: it injects a "Duplicate Menu" button beside
 * Delete Menu (present once at page load) and a "Duplicate" action into
 * every menu item's action row (present on load and appended by core's own
 * "Add to Menu" ajax action, watched via MutationObserver) — same technique
 * as WPBean_ME_Conditional_Menus_Nav_Menu_Items_Integration.
 *
 * Plain JS rather than a React app on purpose: this screen doesn't already
 * load React for free installs, and the widget has no cross-item state to
 * share, so pulling in the framework here would be pure overhead.
 */
class WPBean_ME_Menu_Duplicator_Admin
{
    public function __construct()
    {
        add_action('admin_enqueue_scripts', [$this, 'maybe_enqueue']);
    }

    /**
     * True on every state of nav-menus.php except Manage Locations, which
     * has no menu-edit form (no "Delete Menu" button, no menu items) for
     * this feature to attach to.
     */
    private function is_edit_menus_screen(): bool
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only GET param used only to detect which tab is showing, no data processing
        return ! isset($_GET['action']) || 'locations' !== $_GET['action']; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    }

    public function maybe_enqueue(string $hook_suffix): void
    {
        if ('nav-menus.php' !== $hook_suffix || ! $this->is_edit_menus_screen()) {
            return;
        }

        $assets_path = WPBean_ME_PATH . '/includes/features/menu-duplicator/admin/assets/build';
        $assets_url  = WPBean_ME_URL . '/includes/features/menu-duplicator/admin/assets/build';
        $asset_file  = $assets_path . '/menu-duplicator.asset.php';

        if (! file_exists($assets_path . '/menu-duplicator.js')) {
            return;
        }

        $asset = file_exists($asset_file) ? include $asset_file : [
            'dependencies' => [],
            'version'      => WPBean_ME_VERSION,
        ];

        // jquery isn't imported (so the dependency-extraction build step
        // can't auto-detect it), but nav-menus.php's own click/dropdown
        // helpers (updateParentDropdown, updateOrderDropdown, …) are jQuery
        // plugins this script calls into after a duplicate — force the
        // dependency so the script loader still guarantees load order.
        $dependencies = array_unique(array_merge($asset['dependencies'], ['jquery']));

        wp_enqueue_script(
            'wpbean-me-menu-duplicator',
            $assets_url . '/menu-duplicator.js',
            $dependencies,
            $asset['version'],
            ['in_footer' => true]
        );

        wp_localize_script('wpbean-me-menu-duplicator', 'WPBean_ME_Menu_Duplicator', [
            'restUrl' => esc_url_raw(rest_url('wpbean-menu-extender/v1/menu-duplicator')),
            'nonce'   => wp_create_nonce('wp_rest'),
            'i18n'    => [
                'duplicateMenu'      => __('Duplicate Menu', 'wpb-accordion-menu-or-category'),
                'duplicateMenuTitle' => __('Duplicate Menu', 'wpb-accordion-menu-or-category'),
                'duplicateMenuDesc'  => __('Create an exact copy of this menu — including all of its items — under a new name.', 'wpb-accordion-menu-or-category'),
                'newMenuName'        => __('New Menu Name', 'wpb-accordion-menu-or-category'),
                /* translators: %s: original menu name */
                'copyOf'             => __('%s (Copy)', 'wpb-accordion-menu-or-category'),
                'cancel'             => __('Cancel', 'wpb-accordion-menu-or-category'),
                'duplicate'          => __('Duplicate', 'wpb-accordion-menu-or-category'),
                'duplicating'        => __('Duplicating…', 'wpb-accordion-menu-or-category'),
                'duplicateItem'      => __('Duplicate', 'wpb-accordion-menu-or-category'),
                'nameRequired'       => __('Please enter a name for the new menu.', 'wpb-accordion-menu-or-category'),
                'genericError'       => __('Something went wrong. Please try again.', 'wpb-accordion-menu-or-category'),
            ],
        ]);

        if (file_exists($assets_path . '/menu-duplicator.css')) {
            wp_enqueue_style(
                'wpbean-me-menu-duplicator',
                $assets_url . '/menu-duplicator.css',
                [],
                $asset['version']
            );
        }
    }
}
