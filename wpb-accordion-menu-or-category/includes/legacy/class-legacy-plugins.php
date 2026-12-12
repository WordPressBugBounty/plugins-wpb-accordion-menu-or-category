<?php

if (! defined('ABSPATH')) {
    exit;
}

/**
 * Hand-over from the legacy "WPB Accordion Menu or Category" plugins.
 *
 * WPBean Menu Extender replaces both:
 *  - the free plugin  (wordpress.org slug wpb-accordion-menu-or-category, main file main.php)
 *  - the Pro plugin   (wpb-accordion-menu-or-category-pro[-premium], main file wpb-category-and-menu-accordion.php)
 *
 * Running either next to this plugin would register the same shortcodes,
 * widgets, blocks and Elementor widgets twice, so whenever one of them is
 * active it is deactivated (silently — its own deactivation hooks are not
 * run, nothing is deleted, its data stays where it is). Its accordions keep
 * rendering through this plugin: see WPBean_ME_CPT_Migration (data) and
 * WPBean_ME_Legacy_Compat (shortcodes, widgets, blocks, Elementor, WPBakery).
 *
 * Always on (cross-feature): loaded before the feature registry so it works
 * even if a feature is switched off.
 */
class WPBean_ME_Legacy_Plugins
{
    /** Option: names of legacy plugins deactivated and not yet announced to an admin. */
    const NOTICE_OPT = 'wpbean_me_legacy_deactivated_notice';

    /** Option: which legacy edition the site came from — 'pro', 'free' or 'none'. */
    const SOURCE_OPT = 'wpbean_me_legacy_source';

    /** Main file names of the legacy plugins (folder names vary: wp.org, Freemius "-premium" builds, renamed zips). */
    const PRO_MAIN_FILE  = 'wpb-category-and-menu-accordion.php';
    const FREE_DIR_PREFIX = 'wpb-accordion-menu-or-category';
    const FREE_MAIN_FILE  = 'main.php';

    public static function init()
    {
        self::maybe_deactivate();

        if (is_admin()) {
            add_action('admin_notices', [__CLASS__, 'render_notice']);
            add_action('network_admin_notices', [__CLASS__, 'render_notice']);
            add_filter('plugin_action_links', [__CLASS__, 'filter_plugin_action_links'], 10, 2);
            add_filter('network_admin_plugin_action_links', [__CLASS__, 'filter_plugin_action_links'], 10, 2);
        }
    }

    /**
     * Whether a legacy plugin's code is loaded in the current request (it was
     * active when WordPress loaded plugins, or it's network-active and could
     * not be switched off). While that's the case the compat layer must not
     * register the same shortcode/widget/block/Elementor names.
     */
    public static function legacy_loaded(): bool
    {
        return defined('WPB_WAMC_PRO_VERSION') || defined('WPB_WAMC_FREE_VERSION');
    }

    /**
     * Basenames of legacy plugins currently active, keyed by basename, value
     * 'pro' or 'free'. Checks both the active-plugin lists and the constants
     * the legacy plugins define (which hold their real basename, whatever
     * folder they were installed in).
     *
     * @return array<string,string>
     */
    public static function get_active_legacy_plugins(): array
    {
        $found = [];

        $candidates = (array) get_option('active_plugins', []);
        if (is_multisite()) {
            $candidates = array_merge($candidates, array_keys((array) get_site_option('active_sitewide_plugins', [])));
        }

        foreach ($candidates as $basename) {
            $edition = self::edition_of($basename);
            if ($edition) {
                $found[$basename] = $edition;
            }
        }

        if (defined('WPB_WAMC_PREMIUM') && is_string(WPB_WAMC_PREMIUM)) {
            $found[WPB_WAMC_PREMIUM] = 'pro';
        }
        if (defined('WPB_WAMC_FREE_INIT') && is_string(WPB_WAMC_FREE_INIT)) {
            $found[WPB_WAMC_FREE_INIT] = 'free';
        }

        // Never touch ourselves.
        if (defined('WPBean_ME_PREMIUM')) {
            unset($found[WPBean_ME_PREMIUM]);
        }

        return $found;
    }

    /**
     * 'pro', 'free' or '' for a plugin basename.
     */
    private static function edition_of(string $basename): string
    {
        static $cache = [];
        if (isset($cache[$basename])) {
            return $cache[$basename];
        }

        $file    = basename($basename);
        $dir     = dirname($basename);
        $edition = '';

        // Our own main file is also main.php — when this plugin is installed
        // in the legacy free folder (wp.org upgrade path) it must never count
        // as the legacy plugin.
        if (defined('WPBean_ME_PREMIUM') && WPBean_ME_PREMIUM === $basename) {
            // Not legacy.
        } elseif (self::PRO_MAIN_FILE === $file) {
            $edition = 'pro';
        } elseif (self::FREE_MAIN_FILE === $file && self::FREE_DIR_PREFIX === $dir) {
            $edition = 'free';
        } elseif (self::FREE_MAIN_FILE === $file && 0 === strpos($dir, self::FREE_DIR_PREFIX . '-')) {
            // A renamed folder (e.g. "…-1" from a re-upload) — but WPBean also
            // shipped site-specific add-ons named "wpb-accordion-menu-or-category-pro-patch-…"
            // with a main.php: only the real plugin's header name counts.
            $path = WP_PLUGIN_DIR . '/' . $basename;
            if (is_readable($path)) {
                $headers = get_file_data($path, ['name' => 'Plugin Name']);
                if ('WPB Accordion Menu or Category' === trim((string) $headers['name'])) {
                    $edition = 'free';
                }
            }
        }

        return $cache[$basename] = $edition;
    }

    /**
     * Deactivate any active legacy plugin. Cheap when there is none (two
     * array scans over already-loaded options).
     */
    public static function maybe_deactivate(): void
    {
        $legacy = self::get_active_legacy_plugins();
        if (empty($legacy)) {
            return;
        }

        if (! function_exists('deactivate_plugins')) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }

        // Remember which edition the site used before it goes away — the
        // compat layer uses it to reproduce free-plugin shortcode defaults.
        self::remember_source(in_array('pro', $legacy, true) ? 'pro' : 'free');

        $we_are_network_active = is_multisite()
            && defined('WPBean_ME_PREMIUM')
            && is_plugin_active_for_network(WPBean_ME_PREMIUM);

        $deactivated = [];

        foreach ($legacy as $basename => $edition) {
            if (! is_plugin_active($basename)) {
                continue;
            }

            if (is_multisite() && is_plugin_active_for_network($basename)) {
                // A network-wide legacy plugin can only be switched off
                // network-wide, and only if we cover the whole network too.
                if (! $we_are_network_active) {
                    continue;
                }
                deactivate_plugins($basename, true, true);
            } else {
                deactivate_plugins($basename, true, false);
            }

            $deactivated[] = 'pro' === $edition
                ? 'WPB Accordion Menu or Category PRO'
                : 'WPB Accordion Menu or Category';
        }

        if ($deactivated) {
            $pending = (array) get_option(self::NOTICE_OPT, []);
            update_option(self::NOTICE_OPT, array_values(array_unique(array_merge($pending, $deactivated))), false);

            /**
             * Fires after WPBean Menu Extender switched off legacy plugins.
             *
             * @param string[] $deactivated Human-readable plugin names.
             */
            do_action('wpbean_me_legacy_plugins_deactivated', $deactivated);
        }
    }

    /**
     * Called from the plugin's activation hook — the feature classes aren't
     * loaded yet at that point, so this only needs this file.
     */
    public static function on_activation(): void
    {
        self::maybe_deactivate();
        self::get_source(); // detect + store while the legacy data is certainly untouched
    }

    private static function remember_source(string $source): void
    {
        $current = get_option(self::SOURCE_OPT, '');
        // 'pro' wins: a Pro site may still hold free-format accordions, but
        // its shortcodes were rendered by Pro's handlers and defaults.
        if ('pro' === $current) {
            return;
        }
        if ($current !== $source) {
            update_option(self::SOURCE_OPT, $source, true);
        }
    }

    /**
     * Which legacy edition this site used: 'pro', 'free' or 'none'.
     * Detected once (from leftover options/meta when the legacy plugin was
     * already removed before this one was installed) and stored.
     */
    public static function get_source(): string
    {
        $source = get_option(self::SOURCE_OPT, '');
        if (in_array($source, ['pro', 'free', 'none'], true)) {
            return $source;
        }

        global $wpdb;

        $has_pro_option = false !== get_option('wpb_accordion_menu_pro_', false)
            || false !== get_option('wpb_wmca_pro_settings_migrated', false);

        $has_pro_meta = (bool) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
            "SELECT 1 FROM {$wpdb->postmeta} WHERE meta_key = 'wpb_wmca_skin' LIMIT 1"
        );

        if ($has_pro_option || $has_pro_meta) {
            $source = 'pro';
        } else {
            $has_free = false !== get_option('wpb_wmca_install_date', false)
                || (bool) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
                    "SELECT 1 FROM {$wpdb->postmeta} WHERE meta_key = 'wpb_wmca_accordion_skin' LIMIT 1"
                );
            $source = $has_free ? 'free' : 'none';
        }

        update_option(self::SOURCE_OPT, $source, true);
        return $source;
    }

    /**
     * One-time notice after a legacy plugin was switched off.
     */
    public static function render_notice(): void
    {
        if (! current_user_can('activate_plugins')) {
            return;
        }

        $names = (array) get_option(self::NOTICE_OPT, []);
        if (empty($names)) {
            return;
        }
        delete_option(self::NOTICE_OPT);
        ?>
        <div class="notice notice-success is-dismissible">
            <p>
                <strong><?php esc_html_e('WPBean Menu Extender', 'wpb-accordion-menu-or-category'); ?>:</strong>
                <?php
                printf(
                    /* translators: %s: plugin name(s) */
                    esc_html__('%s has been deactivated automatically — WPBean Menu Extender replaces it.', 'wpb-accordion-menu-or-category'),
                    '<strong>' . esc_html(implode(', ', $names)) . '</strong>'
                );
                ?>
                <?php esc_html_e('Your existing accordions, shortcodes, widgets, blocks and Elementor widgets keep working. Nothing was deleted; you can remove the old plugin whenever you like.', 'wpb-accordion-menu-or-category'); ?>
            </p>
        </div>
        <?php
    }

    /**
     * On the Plugins screen, replace the legacy plugin's "Activate" link with
     * an explanation — activating it would only be undone on the next load.
     */
    public static function filter_plugin_action_links($actions, $plugin_file)
    {
        if (! is_array($actions) || ! is_string($plugin_file) || '' === self::edition_of($plugin_file)) {
            return $actions;
        }

        if (isset($actions['activate'])) {
            unset($actions['activate']);
            $actions['wpbean_me_replaced'] = '<span style="color:#646970">' . esc_html__('Replaced by WPBean Menu Extender', 'wpb-accordion-menu-or-category') . '</span>';
        }

        return $actions;
    }
}
