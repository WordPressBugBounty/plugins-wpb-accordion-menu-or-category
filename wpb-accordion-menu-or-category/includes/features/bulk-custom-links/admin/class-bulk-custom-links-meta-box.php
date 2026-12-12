<?php

if (! defined('ABSPATH')) {
    exit;
}

/**
 * Adds a "Bulk Custom Links" box to the Appearance > Menus screen sidebar,
 * next to core's own Custom Links box. The user types one link per line:
 *
 *     Home | https://example.com/
 *     Shop | /shop/
 *     - Hoodies | /shop/hoodies/      (leading "-" = sub-item, "--" = deeper)
 *     https://example.com/contact/    (URL only → the URL is the label)
 *     About                           (label only → URL "#")
 *
 * No REST endpoint or custom AJAX of our own: bulk-custom-links.js parses
 * the textarea and hands every line to core's own
 * `wpNavMenu.addItemToMenu()` (the exact function core's Custom Links box
 * uses via addLinkToMenu()), which posts to `wp_ajax_add_menu_item`. Items
 * are therefore created as ordinary `type=custom` nav menu items, with the
 * same capability/nonce checks and the same "unsaved until Save Menu"
 * behaviour as core. Nesting is applied client-side afterwards with core's
 * own `moveHorizontally()` jQuery helper, so the parent IDs are written by
 * core when the user clicks Save Menu.
 */
class WPBean_ME_Bulk_Custom_Links_Meta_Box
{
    const HANDLE = 'wpbean-me-bulk-custom-links';

    public function __construct()
    {
        add_action('admin_head-nav-menus.php', [$this, 'register_meta_box']);
        add_action('admin_enqueue_scripts', [$this, 'maybe_enqueue']);
    }

    public function register_meta_box()
    {
        add_meta_box(
            'wpbean-me-bulk-custom-links',
            __('Bulk Custom Links', 'wpb-accordion-menu-or-category'),
            [$this, 'render_meta_box'],
            'nav-menus',
            'side',
            'default'
        );
    }

    public function render_meta_box()
    {
        global $nav_menu_selected_id;

        $placeholder = implode("\n", [
            'Home | https://example.com/',
            'Shop | /shop/',
            '- Hoodies | /shop/hoodies/',
            '- T-Shirts | /shop/t-shirts/',
            'Contact | /contact/',
        ]);
        ?>
        <div class="wpbean-me-wrapper">
            <div id="wpbean-me-bulk-custom-links" class="wpbean-me-bcl">
                <p class="wpbean-me-bcl-help">
                    <?php
                    printf(
                        /* translators: 1: example "Label | URL" syntax, 2: example "-" prefix */
                        esc_html__('One link per line as %1$s. Start a line with %2$s to make it a sub-item of the line above.', 'wpb-accordion-menu-or-category'),
                        '<code>Label | URL</code>', // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static trusted markup.
                        '<code>-</code>' // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static trusted markup.
                    );
                    ?>
                </p>

                <label class="screen-reader-text" for="wpbean-me-bcl-input"><?php esc_html_e('Links, one per line', 'wpb-accordion-menu-or-category'); ?></label>
                <textarea
                    id="wpbean-me-bcl-input"
                    class="wpbean-me-bcl-input code"
                    rows="8"
                    spellcheck="false"
                    placeholder="<?php echo esc_attr($placeholder); ?>"
                    <?php wp_nav_menu_disabled_check($nav_menu_selected_id); ?>
                ></textarea>

                <p class="wpbean-me-bcl-count" aria-live="polite"></p>
                <div class="wpbean-me-bcl-error notice notice-error inline" role="alert" hidden></div>

                <p class="wpbean-me-bcl-option">
                    <label>
                        <input type="checkbox" id="wpbean-me-bcl-new-tab" <?php wp_nav_menu_disabled_check($nav_menu_selected_id); ?> />
                        <?php esc_html_e('Open links in a new tab', 'wpb-accordion-menu-or-category'); ?>
                    </label>
                </p>

                <p class="button-controls wp-clearfix">
                    <span class="add-to-menu">
                        <input type="button" <?php wp_nav_menu_disabled_check($nav_menu_selected_id); ?> class="button submit-add-to-menu right" value="<?php esc_attr_e('Add to Menu', 'wpb-accordion-menu-or-category'); ?>" name="wpbean-me-bcl-submit" id="wpbean-me-bcl-submit" />
                        <span class="spinner"></span>
                    </span>
                </p>
            </div>
        </div>
        <?php
    }

    /**
     * Only the Edit Menus tab of nav-menus.php renders meta boxes —
     * Manage Locations has none, so don't load anything there.
     */
    public function maybe_enqueue(string $hook_suffix): void
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only GET param used only to detect which tab is showing.
        $is_locations = isset($_GET['action']) && 'locations' === $_GET['action'];

        if ('nav-menus.php' !== $hook_suffix || $is_locations) {
            return;
        }

        $assets_path = WPBean_ME_PATH . '/includes/features/bulk-custom-links/admin/assets/build';
        $assets_url  = WPBean_ME_URL . '/includes/features/bulk-custom-links/admin/assets/build';
        $asset_file  = $assets_path . '/bulk-custom-links.asset.php';

        if (! file_exists($assets_path . '/bulk-custom-links.js')) {
            return;
        }

        $asset = file_exists($asset_file) ? include $asset_file : [
            'dependencies' => [],
            'version'      => WPBean_ME_VERSION,
        ];

        // Calls into core's window.wpNavMenu (nav-menu.js) and its jQuery
        // helpers, neither of which is imported, so force them as deps.
        $dependencies = array_unique(array_merge($asset['dependencies'], ['jquery', 'nav-menu']));

        wp_enqueue_script(
            self::HANDLE,
            $assets_url . '/bulk-custom-links.js',
            $dependencies,
            $asset['version'],
            ['in_footer' => true]
        );

        wp_localize_script(self::HANDLE, 'WPBean_ME_Bulk_Custom_Links', [
            'i18n' => [
                'empty'        => __('Please enter at least one link.', 'wpb-accordion-menu-or-category'),
                /* translators: %s: comma-separated list of line numbers */
                'invalidLines' => __('These lines don\'t have a valid URL: %s. Use a full URL (https://…), a path (/page/), #anchor, ?query or mailto:/tel: link.', 'wpb-accordion-menu-or-category'),
                /* translators: %d: number of links */
                'countOne'     => __('%d link ready to add', 'wpb-accordion-menu-or-category'),
                /* translators: %d: number of links */
                'countMany'    => __('%d links ready to add', 'wpb-accordion-menu-or-category'),
                /* translators: %d: number of links */
                'added'        => __('%d links added. Click Save Menu to keep them.', 'wpb-accordion-menu-or-category'),
                'failed'       => __('Some links could not be added. Please reload the page and try again.', 'wpb-accordion-menu-or-category'),
            ],
        ]);

        if (file_exists($assets_path . '/bulk-custom-links.css')) {
            wp_enqueue_style(self::HANDLE, $assets_url . '/bulk-custom-links.css', [], $asset['version']);
        }
    }
}
