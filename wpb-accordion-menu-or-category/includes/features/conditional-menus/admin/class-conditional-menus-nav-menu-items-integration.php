<?php

if (! defined('ABSPATH')) exit;

/**
 * Embeds the per-menu-item conditions UI (Pro) into the native
 * Appearance > Menus > Edit Menus screen. WordPress gives us no PHP hook
 * inside a menu item's row (see Walker_Nav_Menu_Edit::start_el() in core),
 * so the React app mounted here does its own DOM work — it watches
 * #menu-to-edit for menu items (present on load and appended via the
 * "Add to Menu" ajax action) and injects a hover-reveal trigger button plus
 * a "has conditions" badge into each one. See
 * src/features/conditional-menus/admin/navMenuItems/App.jsx.
 *
 * Pro-gated: this entire integration (enqueue + REST permission) is a no-op
 * on non-premium sites — see is_available().
 */
class WPBean_ME_Conditional_Menus_Nav_Menu_Items_Integration
{
    public function __construct()
    {
        add_action('admin_enqueue_scripts', [$this, 'maybe_enqueue']);
        add_action('admin_footer', [$this, 'maybe_print_mount_point']);
        add_action('admin_notices', [$this, 'maybe_render_pro_notice']);
    }

    private function is_available(): bool
    {
        return function_exists('wpbean_me_fs') && wpbean_me_fs()->is_paying_or_trial();
    }

    /**
     * Whether the free-version upsell notice below should render. Normally
     * that's just "not a paying/trial site", but WPBean_ME_Admin_Notices::DEBUG_MODE
     * also forces it on (in addition to the real Pro UI, which keeps mounting
     * as normal) so it can be previewed on a Pro/trial test site too.
     */
    private function should_show_pro_notice(): bool
    {
        return $this->is_edit_menus_screen()
            && (WPBean_ME_Admin_Notices::DEBUG_MODE || ! $this->is_available());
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

        if ($this->should_show_pro_notice()) {
            WPBean_ME_Admin_Notices::enqueue_notice_assets();
        }

        if (! $this->is_available()) {
            // Free version: no per-item conditions UI to mount, just the
            // upsell notice above — reuse the shared notice styles.
            return;
        }

        $build_path = WPBean_ME_PATH . '/includes/features/conditional-menus/admin/assets/build/';
        $build_url  = WPBean_ME_URL . '/includes/features/conditional-menus/admin/assets/build/';
        $asset_file = $build_path . 'navMenuItems.asset.php';

        if (! file_exists($asset_file)) {
            return;
        }

        $asset  = include $asset_file;
        $handle = 'wpbean-me-conditionalMenuItems';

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
            'is_premium'         => true,
            'menuItemConditions' => $this->get_all_item_conditions(),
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
        if (! $this->is_edit_menus_screen() || ! $this->is_available()) {
            return;
        }

        $screen = get_current_screen();
        if (! $screen || 'nav-menus' !== $screen->id) {
            return;
        }

        echo '<div id="wpbean-me-conditional-menu-items-root"></div>';
    }

    /**
     * Free-version upsell: item-level conditions are entirely Pro (see
     * is_available()), so free sites get no UI from this integration today —
     * show a notice pointing at the capability instead.
     */
    public function maybe_render_pro_notice(): void
    {
        if (! $this->should_show_pro_notice()) {
            return;
        }

        $screen = get_current_screen();
        if (! $screen || 'nav-menus' !== $screen->id) {
            return;
        }

        $upgrade_url = 'https://wpbean.com/wpbean-menu-extender/?utm_content=WPB+Menu+Extender&utm_campaign=conditional-menu-items&utm_medium=nav-menus-notice&utm_source=FreeVersion';
        ?>
        <div class="notice notice-info is-dismissible wpbean-me-notice wpbean-me-conditional-items-notice">
            <div class="wpbean-me-notice__body">
                <p class="wpbean-me-notice__title"><?php esc_html_e('Conditional Menus Pro: control every menu item individually', 'wpb-accordion-menu-or-category'); ?></p>
                <p><?php esc_html_e('Go further than whole-menu conditions — Pro lets you set conditions (page, user role, login status, device, or schedule) on each individual menu item, right here on this screen.', 'wpb-accordion-menu-or-category'); ?></p>
                <p class="wpbean-me-notice__actions">
                    <a href="<?php echo esc_url($upgrade_url); ?>" class="button button-primary" target="_blank" rel="noopener noreferrer">
                        <?php esc_html_e('Upgrade to Pro', 'wpb-accordion-menu-or-category'); ?>
                    </a>
                </p>
            </div>
        </div>
        <?php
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
