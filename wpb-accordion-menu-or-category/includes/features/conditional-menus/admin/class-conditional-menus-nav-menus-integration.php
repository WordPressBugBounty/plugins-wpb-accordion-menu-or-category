<?php

if (! defined('ABSPATH')) exit;

/**
 * Embeds the Conditional Menus UI directly into the native
 * Appearance > Menus > Manage Locations screen, replacing the feature's old
 * standalone admin pages. WordPress core gives us exactly one hook on that
 * screen — `after_menu_locations_table` — so the React app mounts there and
 * does its own DOM work to add a row under each location's existing
 * <select>; every mutation (add/edit/remove a rule, save conditions) talks
 * straight to the existing Conditional Menus REST controller.
 */
class WPBean_ME_Conditional_Menus_Nav_Integration
{
    public function __construct()
    {
        add_action('admin_enqueue_scripts', [$this, 'maybe_enqueue']);
        add_action('after_menu_locations_table', [$this, 'print_mount_point']);
    }

    /**
     * True only on Appearance > Menus > Manage Locations — mirrors the exact
     * check WordPress core itself uses to pick that tab in nav-menus.php.
     */
    private function is_manage_locations_screen(): bool
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only GET param used only to detect which tab is showing, no data processing
        return isset($_GET['action']) && 'locations' === $_GET['action']; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    }

    public function maybe_enqueue(string $hook_suffix): void
    {
        if ('nav-menus.php' !== $hook_suffix || ! $this->is_manage_locations_screen()) {
            return;
        }

        $build_path = WPBean_ME_PATH . '/includes/features/conditional-menus/admin/assets/build/';
        $build_url  = WPBean_ME_URL . '/includes/features/conditional-menus/admin/assets/build/';
        $asset_file = $build_path . 'navMenuLocations.asset.php';

        if (! file_exists($asset_file)) {
            return;
        }

        $asset  = include $asset_file;
        $handle = 'wpbean-me-conditionalMenuLocations';

        wp_enqueue_script(
            $handle,
            $build_url . 'navMenuLocations.js',
            $asset['dependencies'],
            $asset['version'],
            ['in_footer' => true]
        );

        wp_localize_script($handle, 'WPBean_ME_Options', [
            'rest_root'          => esc_url_raw(rest_url()),
            'nonce'               => wp_create_nonce('wp_rest'),
            'menus'               => WPBean_ME_Conditional_Menu_Admin_Options::nav_menus(),
            'navMenuLocations'    => WPBean_ME_Conditional_Menu_Admin_Options::nav_menu_locations(),
            'taxonomies'          => WPBean_ME_Conditional_Menu_Admin_Options::taxonomies(),
            'postTypes'           => WPBean_ME_Conditional_Menu_Admin_Options::post_types(),
            'userRoles'           => WPBean_ME_Conditional_Menu_Admin_Options::user_roles(),
            'wooCommerceActive'   => WPBean_ME_Conditional_Menu_Admin_Options::woocommerce_active(),
            'conditionalMenuRules' => $this->get_all_rules(),
        ]);

        wp_set_script_translations($handle, 'wpb-accordion-menu-or-category', WPBean_ME_PATH . '/languages');

        $style_handle = $handle . '-style';

        wp_enqueue_style(
            $style_handle,
            $build_url . 'style-navMenuLocations.css',
            ['common', 'wp-components'],
            $asset['version']
        );

        wp_style_add_data($style_handle, 'rtl', 'replace');
        wp_style_add_data($style_handle, 'suffix', '-rtl');
    }

    public function print_mount_point(): void
    {
        if (! $this->is_manage_locations_screen()) {
            return;
        }

        echo '<div id="wpbean-me-conditional-menu-locations-root"></div>';
    }

    /** All non-trashed rules, pre-fetched so the screen renders with no extra REST round trip. */
    private function get_all_rules(): array
    {
        $repository = new WPBean_ME_Conditional_Menus_Repository();
        return $repository->get_conditional_menus(['per_page' => 500])['items'];
    }
}
