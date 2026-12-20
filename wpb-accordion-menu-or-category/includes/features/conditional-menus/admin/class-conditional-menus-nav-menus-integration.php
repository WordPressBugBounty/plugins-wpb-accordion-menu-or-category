<?php

if (! defined('ABSPATH')) exit;

/**
 * Appearance > Menus > Manage Locations: one compact line under each
 * location's <select> ("3 conditional menus · Manage" / "Add conditional
 * menu") linking to the Conditional Menus tab
 * (WPBean_ME_Conditional_Menus_Tab), where rules are actually edited.
 * WordPress core gives no per-row hook on that screen, so a small script
 * (src/features/conditional-menus/admin/navMenuLocations/index.js) adds the
 * lines; this class only enqueues it with the per-location counts.
 */
class WPBean_ME_Conditional_Menus_Nav_Integration
{
    public function __construct()
    {
        add_action('admin_enqueue_scripts', [$this, 'maybe_enqueue']);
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
        if ('nav-menus.php' !== $hook_suffix || ! $this->is_manage_locations_screen() || ! current_user_can(WPBean_ME_Conditional_Menus_Tab::CAPABILITY)) {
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

        wp_localize_script($handle, 'WPBean_ME_Conditional_Locations', [
            'counts' => $this->rule_counts(),
            'tabUrl' => WPBean_ME_Conditional_Menus_Tab::url(),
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

    /** Per location: { total, active } — active = published, with a menu and conditions. */
    private function rule_counts(): array
    {
        $repository = new WPBean_ME_Conditional_Menus_Repository();
        $counts     = [];

        foreach ($repository->get_conditional_menus(['per_page' => 500])['items'] as $rule) {
            $location = (string) ($rule['target_location'] ?? '');
            if ('' === $location) {
                continue;
            }

            $counts[$location] = $counts[$location] ?? ['total' => 0, 'active' => 0];
            $counts[$location]['total']++;

            if ('publish' === ($rule['status'] ?? '') && ! empty($rule['target_menu_id']) && ! empty($rule['config']['conditions'])) {
                $counts[$location]['active']++;
            }
        }

        return $counts;
    }
}
