<?php

if (! defined('ABSPATH')) {
    exit;
}

/**
 * Shortcuts on Appearance > Menus (Edit Menus tab): an "Export menu" button
 * that downloads the menu being edited, and an "Import / Backups" link that
 * opens the Import Export modal on the Features screen. Injected by a small
 * vanilla-JS bundle into core's ".manage-menus" bar (core has no PHP hook
 * there) — same approach as the Menu Duplicator's buttons.
 */
class WPBean_ME_Import_Export_Nav_Menus
{
    public function __construct()
    {
        add_action('admin_enqueue_scripts', [$this, 'maybe_enqueue']);
    }

    public function maybe_enqueue(string $hook_suffix): void
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only GET param used only to detect which tab is showing
        $is_locations = isset($_GET['action']) && 'locations' === $_GET['action'];

        if ('nav-menus.php' !== $hook_suffix || $is_locations || ! current_user_can('edit_theme_options')) {
            return;
        }

        $path  = WPBean_ME_PATH . '/includes/features/import-export-menu/admin/assets/build';
        $url   = WPBean_ME_URL . '/includes/features/import-export-menu/admin/assets/build';
        $asset = $path . '/import-export-nav-menus.asset.php';

        if (! file_exists($path . '/import-export-nav-menus.js')) {
            return;
        }

        $asset = file_exists($asset) ? include $asset : ['dependencies' => [], 'version' => WPBean_ME_VERSION];

        wp_enqueue_script(
            'wpbean-me-import-export-nav-menus',
            $url . '/import-export-nav-menus.js',
            $asset['dependencies'],
            $asset['version'],
            ['in_footer' => true]
        );

        wp_localize_script('wpbean-me-import-export-nav-menus', 'WPBean_ME_Import_Export_Nav', [
            'restUrl'   => esc_url_raw(rest_url('wpbean-menu-extender/v1/import-export')),
            'nonce'     => wp_create_nonce('wp_rest'),
            // The Features screen needs manage_options; editors who can only
            // edit menus still get the Export button.
            'manageUrl' => current_user_can('manage_options')
                ? esc_url_raw(admin_url('admin.php?page=wpbean_menu_extender&wpbm_modal=import_export_menu&wpbm_tab=import'))
                : '',
            'i18n'      => [
                'export'       => __('Export menu', 'wpb-accordion-menu-or-category'),
                'exporting'    => __('Exporting…', 'wpb-accordion-menu-or-category'),
                'exportTitle'  => __('Download this menu, its items and their settings as a JSON file', 'wpb-accordion-menu-or-category'),
                'manage'       => __('Import / Backups', 'wpb-accordion-menu-or-category'),
                'genericError' => __('The export failed. Please try again.', 'wpb-accordion-menu-or-category'),
            ],
        ]);

        if (file_exists($path . '/import-export-nav-menus.css')) {
            wp_enqueue_style('wpbean-me-import-export-nav-menus', $url . '/import-export-nav-menus.css', [], $asset['version']);
        }
    }
}
