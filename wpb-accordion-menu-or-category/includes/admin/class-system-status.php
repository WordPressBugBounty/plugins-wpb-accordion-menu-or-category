<?php

if (! defined('ABSPATH')) exit;

/**
 * System Status — a "copy for support" report (WooCommerce Status-style).
 *
 * Cross-feature and always on (not in the feature registry): it has to work
 * even when every feature is switched off, since that's often exactly what a
 * support ticket is about. It therefore reads every feature's table/option
 * directly (read-only) instead of going through the feature repositories,
 * which are only loaded when their feature is enabled.
 *
 * Delivery is built to survive hostile hosting/caching setups:
 *  - The page render embeds the full report as inline JSON, so the first
 *    view needs no network request at all (works even with the REST API
 *    disabled by a security plugin).
 *  - "Regenerate" uses a POST (never cached by page caches/CDNs/REST-cache
 *    plugins) to the REST route, and falls back to admin-ajax if REST fails.
 *  - Both endpoints send no-cache headers.
 *
 * Every section is an array of rows: { label, value, status?, type? } where
 * status is 'ok' | 'warning' | 'error' and type 'json' marks a config blob.
 * The React app (src/admin/systemStatus/) renders these and also builds the
 * plain-text report from them, so both always agree.
 */
class WPBean_ME_System_Status
{
    const PAGE_SLUG   = 'wpb-system-status';
    const AJAX_ACTION = 'wpbean_me_system_status';

    /** Max records listed per table / shortcode-usage scan. */
    const ROW_LIMIT = 100;

    /** Keys whose values are replaced with [redacted] anywhere in the report. */
    const SENSITIVE_KEY_PATTERN = '/(api[_-]?key|secret|token|password|passwd|license|licence|auth|private)/i';

    public static function init(): void
    {
        add_action('admin_menu', [__CLASS__, 'register_menu'], 99);
        add_action('wp_ajax_' . self::AJAX_ACTION, [__CLASS__, 'ajax_report']);
    }

    /**
     * Registered late (priority 99) so it lands last in the Menu Extender
     * submenu, after every feature's own pages.
     */
    public static function register_menu(): void
    {
        add_submenu_page(
            'wpbean_menu_extender',
            esc_html__('System Status', 'wpb-accordion-menu-or-category'),
            esc_html__('System Status', 'wpb-accordion-menu-or-category'),
            'manage_options',
            self::PAGE_SLUG,
            [__CLASS__, 'render_page']
        );
    }

    public static function render_page(): void
    {
        $report = self::get_report();

        echo '<div class="wrap wpbean-me-wrapper" id="wpbean-me-system-status-app"></div>';

        // JSON_HEX_* keeps "</script>" and quotes inside option values from
        // breaking out of the tag.
        echo '<script type="application/json" id="wpbean-me-system-status-data">'
            . wp_json_encode($report, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_PARTIAL_OUTPUT_ON_ERROR)
            . '</script>';
    }

    /**
     * admin-ajax fallback for "Regenerate" when the REST API is blocked.
     */
    public static function ajax_report(): void
    {
        check_ajax_referer(self::AJAX_ACTION, 'nonce');

        if (! current_user_can('manage_options')) {
            wp_send_json_error(['message' => __('You are not allowed to do this.', 'wpb-accordion-menu-or-category')], 403);
        }

        nocache_headers();
        wp_send_json_success(self::get_report());
    }

    /*--------------------------------------------------------------
    # REPORT
    --------------------------------------------------------------*/

    public static function get_report(): array
    {
        $sections = [
            self::section_plugin(),
            self::section_features(),
            self::section_wordpress(),
            self::section_server(),
            self::section_database(),
            self::section_theme(),
            self::section_plugins(),
            self::section_nav_menus(),
            self::section_shortcode_usage(),
            self::section_feature_settings(),
            self::section_records('accordions', __('Accordions', 'wpb-accordion-menu-or-category'), 'wpb_me_accordions', [__CLASS__, 'summarize_accordion']),
            self::section_records('sticky_items', __('Sticky Items', 'wpb-accordion-menu-or-category'), 'wpb_me_sticky_items', [__CLASS__, 'summarize_sticky_item']),
            self::section_records('floating_menus', __('Floating Menus', 'wpb-accordion-menu-or-category'), 'wpb_me_floating_menus', [__CLASS__, 'summarize_floating_menu']),
            self::section_records('conditional_menus', __('Conditional Menus', 'wpb-accordion-menu-or-category'), 'wpb_me_conditional_menus', [__CLASS__, 'summarize_conditional_menu']),
        ];

        return [
            'generatedAt' => wp_date('Y-m-d H:i:s P'),
            'sections'    => array_values(array_filter($sections)),
        ];
    }

    /*--------------------------------------------------------------
    # SECTIONS
    --------------------------------------------------------------*/

    private static function section_plugin(): array
    {
        $plan = __('Free', 'wpb-accordion-menu-or-category');
        $license_rows = [];

        if (function_exists('wpbean_me_fs')) {
            $fs = wpbean_me_fs();
            if ($fs->is_trial()) {
                $plan = __('Pro (Trial)', 'wpb-accordion-menu-or-category');
            } elseif ($fs->is_paying()) {
                $plan = __('Pro', 'wpb-accordion-menu-or-category');
            }
            $license_rows[] = self::row(__('Premium Code Usable', 'wpb-accordion-menu-or-category'), self::yes_no($fs->can_use_premium_code()));
            $license_rows[] = self::row(__('Freemius Connected', 'wpb-accordion-menu-or-category'), self::yes_no($fs->is_registered()));
        }

        $installed = (int) get_option('wpbean_me_installed');

        return self::section('plugin', __('WPBean Menu Extender', 'wpb-accordion-menu-or-category'), array_merge(
            [
                self::row(__('Version', 'wpb-accordion-menu-or-category'), WPBean_ME_VERSION),
                self::row(__('Stored Version', 'wpb-accordion-menu-or-category'), (string) get_option('WPBean_ME_VERSION', '–')),
                self::row(__('Plan', 'wpb-accordion-menu-or-category'), $plan),
            ],
            $license_rows,
            [
                self::row(__('Installed On', 'wpb-accordion-menu-or-category'), $installed ? wp_date('Y-m-d H:i', $installed) : '–'),
                self::row(__('Plugin Path', 'wpb-accordion-menu-or-category'), plugin_basename(WPBean_ME_FILE)),
                self::row(__('Legacy Settings Migrated', 'wpb-accordion-menu-or-category'), self::yes_no((bool) get_option('wpb_wmca_pro_settings_migrated'))),
                self::row(__('Template Overrides in Theme', 'wpb-accordion-menu-or-category'), self::get_template_overrides()),
            ]
        ));
    }

    private static function section_features(): array
    {
        $rows = [];
        foreach (WPBean_ME_REST_Plugin_Settings_Controller::get_option() as $key => $enabled) {
            $rows[] = self::row(
                ucwords(str_replace('_', ' ', $key)),
                $enabled ? __('Enabled', 'wpb-accordion-menu-or-category') : __('Disabled', 'wpb-accordion-menu-or-category'),
                $enabled ? 'ok' : ''
            );
        }

        if (! class_exists('WooCommerce') && WPBean_ME_REST_Plugin_Settings_Controller::get_option('menu_cart')) {
            $rows[] = self::row(__('Menu Cart Dependency', 'wpb-accordion-menu-or-category'), __('WooCommerce is not active — Menu Cart will not render.', 'wpb-accordion-menu-or-category'), 'warning');
        }

        if (
            WPBean_ME_REST_Plugin_Settings_Controller::get_option('categories_icon')
            && ! WPBean_ME_REST_Plugin_Settings_Controller::get_option('menu_icons')
        ) {
            $rows[] = self::row(__('Categories Icon Dependency', 'wpb-accordion-menu-or-category'), __('Menu Icons is disabled — Categories Icon will not load.', 'wpb-accordion-menu-or-category'), 'warning');
        }

        return self::section('features', __('Features', 'wpb-accordion-menu-or-category'), $rows);
    }

    private static function section_wordpress(): array
    {
        global $wp_version;

        $memory     = self::to_bytes(WP_MEMORY_LIMIT);
        $permalinks = get_option('permalink_structure');

        return self::section('wordpress', __('WordPress Environment', 'wpb-accordion-menu-or-category'), [
            self::row(__('Home URL', 'wpb-accordion-menu-or-category'), home_url()),
            self::row(__('Site URL', 'wpb-accordion-menu-or-category'), site_url()),
            self::row(__('WordPress Version', 'wpb-accordion-menu-or-category'), $wp_version, version_compare($wp_version, '5.8', '<') ? 'error' : 'ok'),
            self::row(__('Multisite', 'wpb-accordion-menu-or-category'), self::yes_no(is_multisite())),
            self::row(__('WP Memory Limit', 'wpb-accordion-menu-or-category'), $memory < 0 ? __('Unlimited', 'wpb-accordion-menu-or-category') : size_format($memory), ($memory >= 0 && $memory < 64 * MB_IN_BYTES) ? 'warning' : 'ok'),
            self::row(__('WP Max Memory Limit', 'wpb-accordion-menu-or-category'), defined('WP_MAX_MEMORY_LIMIT') ? size_format(self::to_bytes(WP_MAX_MEMORY_LIMIT)) : '–'),
            self::row(__('WP Debug Mode', 'wpb-accordion-menu-or-category'), self::yes_no(defined('WP_DEBUG') && WP_DEBUG)),
            self::row(__('WP Debug Log', 'wpb-accordion-menu-or-category'), self::yes_no(defined('WP_DEBUG_LOG') && WP_DEBUG_LOG)),
            self::row(__('Script Debug', 'wpb-accordion-menu-or-category'), self::yes_no(defined('SCRIPT_DEBUG') && SCRIPT_DEBUG)),
            self::row(__('WP Cron', 'wpb-accordion-menu-or-category'), (defined('DISABLE_WP_CRON') && DISABLE_WP_CRON) ? __('Disabled', 'wpb-accordion-menu-or-category') : __('Enabled', 'wpb-accordion-menu-or-category')),
            self::row(__('Page Cache Constant (WP_CACHE)', 'wpb-accordion-menu-or-category'), self::yes_no(defined('WP_CACHE') && WP_CACHE)),
            self::row(__('External Object Cache', 'wpb-accordion-menu-or-category'), self::yes_no(wp_using_ext_object_cache())),
            self::row(__('Language', 'wpb-accordion-menu-or-category'), get_locale()),
            self::row(__('Timezone', 'wpb-accordion-menu-or-category'), wp_timezone_string()),
            self::row(__('Permalink Structure', 'wpb-accordion-menu-or-category'), $permalinks ? $permalinks : __('Plain', 'wpb-accordion-menu-or-category')),
            self::row(__('HTTPS', 'wpb-accordion-menu-or-category'), self::yes_no(is_ssl())),
            self::row(__('REST API URL', 'wpb-accordion-menu-or-category'), rest_url()),
            self::row(__('Classic Menus Screen', 'wpb-accordion-menu-or-category'), self::yes_no(current_theme_supports('menus') || current_theme_supports('widgets'))),
        ]);
    }

    private static function section_server(): array
    {
        global $wpdb;

        $php_memory   = self::to_bytes((string) ini_get('memory_limit'));
        $db_version   = method_exists($wpdb, 'db_server_info') ? $wpdb->db_server_info() : $wpdb->db_version();
        $curl_version = function_exists('curl_version') ? curl_version() : null;

        $extensions = [];
        foreach (['json', 'mbstring', 'dom', 'libxml', 'curl', 'gd', 'imagick', 'zip'] as $ext) {
            $extensions[] = $ext . (extension_loaded($ext) ? ' ✓' : ' ✗');
        }

        return self::section('server', __('Server Environment', 'wpb-accordion-menu-or-category'), [
            self::row(__('Server Info', 'wpb-accordion-menu-or-category'), isset($_SERVER['SERVER_SOFTWARE']) ? sanitize_text_field(wp_unslash($_SERVER['SERVER_SOFTWARE'])) : '–'),
            self::row(__('Operating System', 'wpb-accordion-menu-or-category'), PHP_OS),
            self::row(__('PHP Version', 'wpb-accordion-menu-or-category'), PHP_VERSION, version_compare(PHP_VERSION, '7.4', '<') ? 'error' : 'ok'),
            self::row(__('PHP SAPI', 'wpb-accordion-menu-or-category'), PHP_SAPI),
            self::row(__('PHP Memory Limit', 'wpb-accordion-menu-or-category'), $php_memory > 0 ? size_format($php_memory) : __('Unlimited', 'wpb-accordion-menu-or-category')),
            self::row(__('PHP Max Execution Time', 'wpb-accordion-menu-or-category'), (string) ini_get('max_execution_time')),
            self::row(__('PHP Post Max Size', 'wpb-accordion-menu-or-category'), size_format(self::to_bytes((string) ini_get('post_max_size')))),
            self::row(__('PHP Max Input Vars', 'wpb-accordion-menu-or-category'), (string) ini_get('max_input_vars'), (int) ini_get('max_input_vars') < 1000 ? 'warning' : 'ok'),
            self::row(__('Max Upload Size', 'wpb-accordion-menu-or-category'), size_format(wp_max_upload_size())),
            self::row(__('Database Server', 'wpb-accordion-menu-or-category'), (string) $db_version),
            self::row(__('Database Charset', 'wpb-accordion-menu-or-category'), $wpdb->charset . ' / ' . $wpdb->collate),
            self::row(__('Table Prefix', 'wpb-accordion-menu-or-category'), $wpdb->prefix),
            self::row(__('cURL Version', 'wpb-accordion-menu-or-category'), $curl_version ? $curl_version['version'] . ', ' . $curl_version['ssl_version'] : __('Not available', 'wpb-accordion-menu-or-category')),
            self::row(__('PHP Extensions', 'wpb-accordion-menu-or-category'), implode(', ', $extensions)),
            self::row(__('Default Timezone is UTC', 'wpb-accordion-menu-or-category'), self::yes_no('UTC' === date_default_timezone_get()), 'UTC' === date_default_timezone_get() ? 'ok' : 'warning'),
        ]);
    }

    private static function section_database(): array
    {
        // [table suffix, version option, expected version]
        $tables = [
            'wpb_me_accordions'        => ['WPBean_ME_DB_VERSION', defined('WPBean_ME_DB_VERSION') ? WPBean_ME_DB_VERSION : ''],
            'wpb_me_sticky_items'      => ['WPBean_ME_STICKY_DB_VERSION', class_exists('WPBean_ME_Sticky_Items_Schema') ? WPBean_ME_Sticky_Items_Schema::DB_VERSION : ''],
            'wpb_me_floating_menus'    => ['WPBean_ME_FLOATING_MENU_DB_VERSION', class_exists('WPBean_ME_Floating_Menus_Schema') ? WPBean_ME_Floating_Menus_Schema::DB_VERSION : ''],
            'wpb_me_conditional_menus' => ['WPBean_ME_CONDITIONAL_MENUS_DB_VERSION', defined('WPBean_ME_CONDITIONAL_MENUS_DB_VERSION') ? WPBean_ME_CONDITIONAL_MENUS_DB_VERSION : ''],
            // Import Export Menu backups — row count only, never the backup data.
            'wpb_me_menu_backups'      => ['WPBean_ME_MENU_BACKUPS_DB_VERSION', class_exists('WPBean_ME_Menu_Backups_Schema') ? WPBean_ME_Menu_Backups_Schema::DB_VERSION : ''],
        ];

        $rows = [];
        foreach ($tables as $suffix => [$option, $expected]) {
            $table   = self::table($suffix);
            $exists  = self::table_exists($table);
            $stored  = (string) get_option($option, '');
            $value   = $exists
                ? sprintf(
                    /* translators: 1: row count, 2: stored schema version */
                    __('%1$d rows · schema v%2$s', 'wpb-accordion-menu-or-category'),
                    self::count_rows($table),
                    '' !== $stored ? $stored : '?'
                )
                : __('Not created (created when the feature is first enabled)', 'wpb-accordion-menu-or-category');
            $status  = ! $exists ? 'warning' : (($expected && $stored && version_compare($stored, $expected, '<')) ? 'warning' : 'ok');

            $rows[] = self::row($table, $value, $status);
        }

        return self::section('database', __('Plugin Database', 'wpb-accordion-menu-or-category'), $rows);
    }

    private static function section_theme(): array
    {
        $theme  = wp_get_theme();
        $parent = $theme->parent();

        $locations = [];
        $assigned  = get_nav_menu_locations();
        foreach (get_registered_nav_menus() as $slug => $label) {
            $menu        = ! empty($assigned[$slug]) ? wp_get_nav_menu_object($assigned[$slug]) : null;
            $locations[] = $slug . ' → ' . ($menu ? $menu->name . ' (#' . $menu->term_id . ')' : __('none', 'wpb-accordion-menu-or-category'));
        }

        return self::section('theme', __('Theme', 'wpb-accordion-menu-or-category'), [
            self::row(__('Name', 'wpb-accordion-menu-or-category'), $theme->get('Name')),
            self::row(__('Version', 'wpb-accordion-menu-or-category'), $theme->get('Version')),
            self::row(__('Author URL', 'wpb-accordion-menu-or-category'), $theme->get('AuthorURI')),
            self::row(__('Child Theme', 'wpb-accordion-menu-or-category'), $parent ? sprintf('%s (%s %s)', __('Yes', 'wpb-accordion-menu-or-category'), $parent->get('Name'), $parent->get('Version')) : __('No', 'wpb-accordion-menu-or-category')),
            self::row(__('Block (FSE) Theme', 'wpb-accordion-menu-or-category'), self::yes_no(function_exists('wp_is_block_theme') && wp_is_block_theme())),
            self::row(__('Menu Locations', 'wpb-accordion-menu-or-category'), $locations ? implode("\n", $locations) : __('None registered', 'wpb-accordion-menu-or-category')),
        ]);
    }

    private static function section_plugins(): array
    {
        if (! function_exists('get_plugins')) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }

        $all    = get_plugins();
        $active = (array) get_option('active_plugins', []);
        if (is_multisite()) {
            $active = array_merge($active, array_keys((array) get_site_option('active_sitewide_plugins', [])));
        }

        $rows = [];
        foreach (array_unique($active) as $file) {
            if (! isset($all[$file])) {
                continue;
            }
            $data   = $all[$file];
            $rows[] = self::row(
                wp_strip_all_tags($data['Name']),
                sprintf(
                    /* translators: 1: version, 2: author */
                    __('v%1$s by %2$s', 'wpb-accordion-menu-or-category'),
                    $data['Version'],
                    wp_strip_all_tags($data['AuthorName'] ?? $data['Author'])
                )
            );
        }

        foreach (get_mu_plugins() as $data) {
            $rows[] = self::row('[MU] ' . wp_strip_all_tags($data['Name']), 'v' . $data['Version']);
        }

        foreach (array_keys(get_dropins()) as $dropin) {
            $rows[] = self::row('[Drop-in] ' . $dropin, __('Installed', 'wpb-accordion-menu-or-category'));
        }

        return self::section('plugins', __('Active Plugins', 'wpb-accordion-menu-or-category'), $rows);
    }

    private static function section_nav_menus(): array
    {
        $menus = wp_get_nav_menus();
        $rows  = [];

        foreach ($menus as $menu) {
            $rows[] = self::row($menu->name . ' (#' . $menu->term_id . ')', sprintf(
                /* translators: %d: item count */
                _n('%d item', '%d items', (int) $menu->count, 'wpb-accordion-menu-or-category'),
                (int) $menu->count
            ));
        }

        $rows[] = self::row(__('Items with Icons', 'wpb-accordion-menu-or-category'), (string) self::count_meta('menu-item-icon'));
        $rows[] = self::row(__('Items with Image Icons', 'wpb-accordion-menu-or-category'), (string) self::count_meta('menu-item-png-icon'));
        $rows[] = self::row(__('Items with Conditions', 'wpb-accordion-menu-or-category'), (string) self::count_meta('_wpbean_me_item_conditions'));
        $rows[] = self::row(__('Login/Logout Items', 'wpb-accordion-menu-or-category'), (string) self::count_meta('_wpbean_me_login_logout_type'));
        $rows[] = self::row(__('Keep-Open Items', 'wpb-accordion-menu-or-category'), (string) self::count_meta('menu-item-keep-open'));

        return self::section('nav_menus', __('Navigation Menus', 'wpb-accordion-menu-or-category'), $rows);
    }

    /**
     * Where the plugin's shortcodes/block/widget are actually placed — the
     * question support asks most often ("which page is it on?").
     */
    private static function section_shortcode_usage(): array
    {
        global $wpdb;

        $needles = [
            '[wpb_wmca_accordion_pro',
            '[wpb_wmca_hamburger_button',
            '[wpbean_me_offcanvas_button',
            '[wpb_menu_accordion',
            '[wpb_category_accordion',
            '[wpb_conditional_menu',
            'wp:wpbean-menu-extender/',
        ];

        $where  = [];
        $params = [];
        foreach ($needles as $needle) {
            $where[]  = 'post_content LIKE %s';
            $params[] = '%' . $wpdb->esc_like($needle) . '%';
        }

        // Read-only diagnostic scan; $where holds only literal "post_content LIKE %s" fragments and every value is a placeholder.
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
        $posts = $wpdb->get_results($wpdb->prepare(
            "SELECT ID, post_title, post_type, post_status, post_content FROM {$wpdb->posts}
             WHERE post_status NOT IN ('trash', 'auto-draft', 'inherit') AND (" . implode(' OR ', $where) . ")
             ORDER BY ID DESC LIMIT %d",
            array_merge($params, [self::ROW_LIMIT])
        ));
        // phpcs:enable

        $rows = [];
        foreach ((array) $posts as $post) {
            $rows[] = self::row(
                sprintf('%s #%d "%s" (%s)', $post->post_type, $post->ID, wp_strip_all_tags($post->post_title ?: __('(no title)', 'wpb-accordion-menu-or-category')), $post->post_status),
                implode("\n", self::extract_usages($post->post_content, $needles))
            );
        }

        // Classic widgets + block widgets + Text/HTML widgets.
        $widget_hits = [];
        $classic     = (array) get_option('widget_wpbean_me_accordion_menu', []);
        foreach ($classic as $n => $instance) {
            if (is_array($instance) && isset($instance['accordion_id'])) {
                $widget_hits[] = sprintf('wpbean_me_accordion_menu-%d → accordion #%d', $n, (int) $instance['accordion_id']);
            }
        }
        foreach (['widget_block' => 'content', 'widget_text' => 'text', 'widget_custom_html' => 'content'] as $option => $field) {
            foreach ((array) get_option($option, []) as $n => $instance) {
                if (is_array($instance) && ! empty($instance[$field])) {
                    foreach (self::extract_usages((string) $instance[$field], $needles) as $usage) {
                        $widget_hits[] = str_replace('widget_', '', $option) . '-' . $n . ' → ' . $usage;
                    }
                }
            }
        }

        $sidebars = get_option('sidebars_widgets', []);
        $rows[]   = self::row(__('Widgets', 'wpb-accordion-menu-or-category'), $widget_hits ? implode("\n", $widget_hits) : __('None', 'wpb-accordion-menu-or-category'));
        $rows[]   = self::row(__('Sidebars', 'wpb-accordion-menu-or-category'), (string) count(array_diff(array_keys((array) $sidebars), ['wp_inactive_widgets', 'array_version'])));

        if (count($rows) === 2 && empty($posts)) {
            array_unshift($rows, self::row(__('Posts / Pages', 'wpb-accordion-menu-or-category'), __('No shortcode or block usage found in content.', 'wpb-accordion-menu-or-category')));
        }

        return self::section('usage', __('Shortcode & Block Usage', 'wpb-accordion-menu-or-category'), $rows);
    }

    private static function section_feature_settings(): array
    {
        $options = [
            'wpbean_me_plugin_settings',
            'wpbean_me_accordion_settings',
            'wpbean_me_settings',
            'wpbean_me_menu_icons_settings',
            'wpbean_me_categories_icon_settings',
            'wpbean_me_menu_cart_settings',
            'wpbean_me_login_logout_settings',
            'wpbean_me_taxonomy_order_settings',
            'wpb_accordion_menu_pro_',
        ];

        $rows = [];
        foreach ($options as $option) {
            $value = get_option($option, null);
            $rows[] = null === $value || '' === $value || [] === $value
                ? self::row($option, __('Not saved (defaults)', 'wpb-accordion-menu-or-category'))
                : self::json_row($option, $value);
        }

        return self::section('settings', __('Settings', 'wpb-accordion-menu-or-category'), $rows);
    }

    /**
     * Lists every row of one of the plugin's own tables with a one-line
     * summary plus its full (redacted) config.
     */
    private static function section_records(string $id, string $title, string $suffix, callable $summarize): array
    {
        global $wpdb;

        $table = self::table($suffix);
        if (! self::table_exists($table)) {
            return self::section($id, $title, [self::row(__('Status', 'wpb-accordion-menu-or-category'), __('Table not created', 'wpb-accordion-menu-or-category'))]);
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- read-only diagnostic, table name is our own constant
        $records = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$table} ORDER BY id ASC LIMIT %d", self::ROW_LIMIT), ARRAY_A);

        if (empty($records)) {
            return self::section($id, $title, [self::row(__('Records', 'wpb-accordion-menu-or-category'), __('None', 'wpb-accordion-menu-or-category'))]);
        }

        $rows = [];
        foreach ($records as $record) {
            $config = json_decode((string) ($record['config'] ?? ''), true);
            $config = is_array($config) ? $config : [];
            $name   = trim((string) ($record['title'] ?? ''));
            $label  = sprintf('#%d %s', $record['id'], '' !== $name ? $name : __('(untitled)', 'wpb-accordion-menu-or-category'));
            $meta   = array_filter([
                'status'  => $record['status'] ?? '',
                'summary' => call_user_func($summarize, $config, $record),
                'updated' => $record['updated_at'] ?? '',
            ]);

            $rows[] = self::row($label, implode(' · ', $meta), 'trash' === ($record['status'] ?? '') ? 'warning' : '');
            $rows[] = self::json_row($label . ' config', $config);
        }

        return self::section($id, $title, $rows);
    }

    /*--------------------------------------------------------------
    # RECORD SUMMARIES
    --------------------------------------------------------------*/

    public static function summarize_accordion(array $config, array $record): string
    {
        $parts = ['[wpb_wmca_accordion_pro id="' . (int) $record['id'] . '"]'];
        $parts[] = 'source: ' . ($config['dataSource'] ?? '?');
        if (! empty($record['legacy_post_id'])) {
            $parts[] = 'legacy post #' . (int) $record['legacy_post_id'];
        }
        return implode(' · ', $parts);
    }

    public static function summarize_sticky_item(array $config, array $record): string
    {
        return 'selector: ' . ($config['target_selector'] ?? '?');
    }

    public static function summarize_floating_menu(array $config, array $record): string
    {
        $parts = ['mode: ' . ($config['mode'] ?? '?')];
        if (! empty($config['navMenuId'])) {
            $parts[] = 'menu #' . (int) $config['navMenuId'];
        }
        if (isset($config['items']) && is_array($config['items'])) {
            $parts[] = count($config['items']) . ' items';
        }
        return implode(' · ', $parts);
    }

    public static function summarize_conditional_menu(array $config, array $record): string
    {
        return sprintf(
            'location: %s → menu #%d · match %s · priority %d · %d conditions',
            $record['target_location'] ?? '?',
            (int) ($record['target_menu_id'] ?? 0),
            $record['match_type'] ?? 'all',
            (int) ($record['priority'] ?? 10),
            isset($config['conditions']) && is_array($config['conditions']) ? count($config['conditions']) : 0
        );
    }

    /*--------------------------------------------------------------
    # HELPERS
    --------------------------------------------------------------*/

    private static function section(string $id, string $title, array $rows): array
    {
        return ['id' => $id, 'title' => $title, 'rows' => array_values($rows)];
    }

    private static function row(string $label, string $value, string $status = ''): array
    {
        $row = ['label' => $label, 'value' => $value];
        if ($status) {
            $row['status'] = $status;
        }
        return $row;
    }

    private static function json_row(string $label, $value): array
    {
        return [
            'label' => $label,
            'value' => (string) wp_json_encode(self::redact($value), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR),
            'type'  => 'json',
        ];
    }

    /**
     * Recursively blanks out anything that looks like a credential so a
     * pasted report never leaks license or API keys.
     */
    private static function redact($value)
    {
        if (is_object($value)) {
            $value = (array) $value;
        }
        if (! is_array($value)) {
            return $value;
        }
        foreach ($value as $key => $item) {
            if (is_string($key) && preg_match(self::SENSITIVE_KEY_PATTERN, $key) && ! is_array($item) && '' !== $item && null !== $item) {
                $value[$key] = '[redacted]';
            } else {
                $value[$key] = self::redact($item);
            }
        }
        return $value;
    }

    private static function extract_usages(string $content, array $needles): array
    {
        $found = [];
        // Shortcodes with their attributes, e.g. [wpb_wmca_accordion_pro id="3"].
        if (preg_match_all('/\[(wpb_wmca_accordion_pro|wpb_wmca_hamburger_button|wpbean_me_offcanvas_button|wpb_menu_accordion|wpb_category_accordion|wpb_conditional_menu)\b[^\]]*\]/', $content, $m)) {
            $found = array_merge($found, $m[0]);
        }
        // Blocks with their attributes, e.g. <!-- wp:wpbean-menu-extender/accordion-menu {"accordionId":3} /-->.
        if (preg_match_all('/<!--\s*wp:wpbean-menu-extender\/[a-z0-9-]+(\s+\{[^}]*\})?/', $content, $m)) {
            foreach ($m[0] as $block) {
                $found[] = trim(preg_replace('/^<!--\s*/', '', $block));
            }
        }
        return array_slice(array_values(array_unique($found)), 0, 20);
    }

    private static function get_template_overrides(): string
    {
        $found = [];
        foreach (array_unique([get_stylesheet_directory(), get_template_directory()]) as $dir) {
            $path = trailingslashit($dir) . WPBean_ME_PRO_THEME_DIR_PATH;
            if (is_dir($path)) {
                foreach ((array) glob($path . '*.php') as $file) {
                    $found[] = basename($dir) . '/' . WPBean_ME_PRO_THEME_DIR_PATH . basename($file);
                }
            }
        }
        return $found ? implode("\n", $found) : __('None', 'wpb-accordion-menu-or-category');
    }

    private static function table(string $suffix): string
    {
        global $wpdb;
        return $wpdb->prefix . $suffix;
    }

    private static function table_exists(string $table): bool
    {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        return $table === $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table)));
    }

    private static function count_rows(string $table): int
    {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- table name is our own constant
        return (int) $wpdb->get_var("SELECT COUNT(*) FROM {$table}");
    }

    private static function count_meta(string $meta_key): int
    {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        return (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value != ''",
            $meta_key
        ));
    }

    private static function yes_no(bool $value): string
    {
        return $value ? __('Yes', 'wpb-accordion-menu-or-category') : __('No', 'wpb-accordion-menu-or-category');
    }

    private static function to_bytes(string $size): int
    {
        if ('-1' === trim($size)) {
            return -1;
        }
        return (int) wp_convert_hr_to_bytes($size);
    }
}
