<?php

if (! defined('ABSPATH')) exit;

/**
 * Embeds the per-menu-item conditions UI (Pro) into the native
 * Appearance > Menus > Edit Menus screen. WordPress gives us no PHP hook
 * inside a menu item's row (see Walker_Nav_Menu_Edit::start_el() in core),
 * so the React app mounted here does its own DOM work — it watches
 * #menu-to-edit for menu items (present on load and appended via the
 * "Add to Menu" ajax action) and injects a "Visibility Conditions" card into
 * each item's settings, plus a conditions pill and a hover-reveal shortcut
 * into its header. See src/features/conditional-menus/admin/navMenuItems/App.jsx.
 *
 * Pro: free sites get the same card, locked with an upgrade link (no pill,
 * no shortcut, no saved conditions sent); the REST route itself is gated in
 * WPBean_ME_REST_Menu_Item_Conditions_Controller::permissions_check().
 */
class WPBean_ME_Conditional_Menus_Nav_Menu_Items_Integration
{
    public function __construct()
    {
        add_action('admin_enqueue_scripts', [$this, 'maybe_enqueue']);
        add_action('admin_footer', [$this, 'maybe_print_mount_point']);
    }

    private function is_available(): bool
    {
        return function_exists('wpbean_me_fs') && wpbean_me_fs()->is_paying_or_trial();
    }

    /**
     * True on the default "Edit Menus" tab of nav-menus.php — i.e. every
     * state of that screen except Manage Locations, which
     * WPBean_ME_Conditional_Menus_Nav_Integration already owns.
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

        $build_path = WPBean_ME_PATH . '/includes/features/conditional-menus/admin/assets/build/';
        $build_url  = WPBean_ME_URL . '/includes/features/conditional-menus/admin/assets/build/';
        $asset_file = $build_path . 'navMenuItems.asset.php';

        if (! file_exists($asset_file)) {
            return;
        }

        $asset      = include $asset_file;
        $handle     = 'wpbean-me-conditionalMenuItems';
        $is_premium = $this->is_available();

        wp_enqueue_script(
            $handle,
            $build_url . 'navMenuItems.js',
            $asset['dependencies'],
            $asset['version'],
            ['in_footer' => true]
        );

        wp_localize_script($handle, 'WPBean_ME_Options', [
            'rest_root'          => esc_url_raw(rest_url()),
            'nonce'              => wp_create_nonce('wp_rest'),
            'taxonomies'         => WPBean_ME_Conditional_Menu_Admin_Options::taxonomies(),
            'postTypes'          => WPBean_ME_Conditional_Menu_Admin_Options::post_types(),
            'userRoles'          => WPBean_ME_Conditional_Menu_Admin_Options::user_roles(),
            'wooCommerceActive'  => WPBean_ME_Conditional_Menu_Admin_Options::woocommerce_active(),
            'is_premium'         => $is_premium,
            'upgradeUrl'         => 'https://wpbean.com/wpbean-menu-extender/?utm_content=WPB+Menu+Extender&utm_campaign=conditional-menu-items&utm_medium=nav-menus-item-panel&utm_source=FreeVersion',
            'menuItemConditions' => $is_premium ? $this->get_all_item_conditions() : [],
        ]);

        wp_set_script_translations($handle, 'wpb-accordion-menu-or-category', WPBean_ME_PATH . '/languages');

        $style_handle = $handle . '-style';

        wp_enqueue_style(
            $style_handle,
            $build_url . 'style-navMenuItems.css',
            ['common', 'wp-components'],
            $asset['version']
        );

        wp_style_add_data($style_handle, 'rtl', 'replace');
        wp_style_add_data($style_handle, 'suffix', '-rtl');
    }

    public function maybe_print_mount_point(): void
    {
        if (! $this->is_edit_menus_screen()) {
            return;
        }

        $screen = get_current_screen();
        if (! $screen || 'nav-menus' !== $screen->id) {
            return;
        }

        echo '<div id="wpbean-me-conditional-menu-items-root"></div>';
    }

    /**
     * Every menu item that currently has saved conditions, pre-fetched so
     * the screen renders with no extra REST round trip — same pattern as
     * WPBean_ME_Conditional_Menus_Nav_Integration::get_all_rules().
     */
    private function get_all_item_conditions(): array
    {
        $item_ids = get_posts([
            'post_type'      => 'nav_menu_item',
            'post_status'    => 'any',
            'meta_key'       => WPBean_ME_REST_Menu_Item_Conditions_Controller::META_KEY, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
            'posts_per_page' => -1,
            'fields'         => 'ids',
        ]);

        $map = [];

        foreach ($item_ids as $item_id) {
            $raw  = get_post_meta($item_id, WPBean_ME_REST_Menu_Item_Conditions_Controller::META_KEY, true);
            $data = $raw ? json_decode($raw, true) : null;

            if (! is_array($data) || empty($data['conditions'])) {
                continue;
            }

            $map[$item_id] = [
                'match_type' => in_array($data['matchType'] ?? 'all', ['all', 'any'], true) ? $data['matchType'] : 'all',
                'config'     => ['version' => 1, 'conditions' => $data['conditions']],
            ];
        }

        return $map;
    }
}
