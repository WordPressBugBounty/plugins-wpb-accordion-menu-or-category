<?php

/**
 * Plugin Name: WPBean Menu Extender
 * Description: A powerful tool for extending and customizing WordPress menus with advanced features and options.
 * Version: 5.0.3
 * Author: WPBean
 * Author URI: https://wpbean.com
 * Text Domain: wpb-accordion-menu-or-category
 * Domain Path: /languages
 * Requires at least: 5.8
 * Tested up to: 7.2
 * Requires PHP: 7.4
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 *
 * @package WPBean Menu Extender
 */

if (!defined('ABSPATH')) {
    exit;
}

if (function_exists('wpbean_me_fs')) {
    wpbean_me_fs()->set_basename(true, __FILE__);
} else {
    /**
     * DO NOT REMOVE THIS IF, IT IS ESSENTIAL FOR THE
     * `function_exists` CALL ABOVE TO PROPERLY WORK.
     */
    if (!function_exists('wpbean_me_fs')) {
        require_once __DIR__ . '/includes/freemius.php';
    }

    /**
     * The main plugin class
     */
    if (! class_exists('WPBean_ME_Plugin')) {
        final class WPBean_ME_Plugin
        {
            /**
             * Plugin version
             *
             * @var string
             */
            const version = '5.0.3';

            /**
             * Class construcotr
             */
            private function __construct()
            {
                $this->define_constants();

                include_once ABSPATH . 'wp-admin/includes/plugin.php';

                register_activation_hook(__FILE__, array($this, 'activate'));
                add_action('plugins_loaded', array($this, 'init_plugin'));
                add_action('init', array($this, 'init_hook'), apply_filters('wpbean_me_plugin_init_hook_priotity', 9));
            }

            /**
             * Initializes a singleton instance
             *
             * @return \WPBean_ME_Plugin
             */
            public static function init()
            {
                static $instance = false;

                if (! $instance) {
                    $instance = new self();
                }

                return $instance;
            }

            /**
             * Define the required plugin constants
             *
             * @return void
             */
            public function define_constants()
            {
                define('WPBean_ME_DB_VERSION', '1.1');
                // Separate DB-version constant so bumping one feature's schema
                // never retriggers dbDelta() for another feature's table.
                define('WPBean_ME_CONDITIONAL_MENUS_DB_VERSION', '1.0');
                define('WPBean_ME_VERSION', self::version);
                define('WPBean_ME_FILE', __FILE__);
                define('WPBean_ME_PATH', __DIR__);
                define('WPBean_ME_URL', plugins_url('', WPBean_ME_FILE));
                define('WPBean_ME_ASSETS', WPBean_ME_URL . '/assets');
                define('WPBean_ME_PREMIUM', plugin_basename(__FILE__));
                // 10% Pro-upgrade discount code shown in the admin discount notice.
                define('WPBean_ME_DISCOUNT_CODE', 'WPBEAN10');
                define('WPBean_ME_PRO_PLUGIN_PATH', trailingslashit(plugin_dir_path(__FILE__)));
                define('WPBean_ME_PRO_TEMPLATE_PATH', WPBean_ME_PRO_PLUGIN_PATH . '/includes/features/accordion-menu/templates/');
                define('WPBean_ME_PRO_THEME_DIR_PATH', 'wpb-accordion-menu/');

                // Hook-suffix / <body> class prefix for every submenu page under
                // the top-level "WPBean Menu Extender" menu. WordPress would
                // normally derive it from the (translatable) menu title, so it's
                // pinned in WPBean_ME_AdminPages::admin_pages_menu() instead —
                // stays stable across renames and non-English locales.
                define('WPBean_ME_ADMIN_HOOK_PREFIX', 'wpbean-menu-extender_page_');
            }

            /**
             * Add plugin action links
             *
             * @return array
             */
            public function plugin_actions($links)
            {
                $links[] = '<a href="' . esc_url(admin_url('/admin.php?page=wpbean_menu_extender', false)) . '">' . esc_html__('Settings', 'wpb-accordion-menu-or-category') . '</a>';
                $links[] = '<a href="https://wpbean.com/support/" target="_blank">' . esc_html__('Support', 'wpb-accordion-menu-or-category') . '</a>';
                $links[] = '<a href="https://docs.wpbean.com/docs/wpbean-menu-extender/" target="_blank">' . esc_html__('Documentation', 'wpb-accordion-menu-or-category') . '</a>';

                return $links;
            }

            /**
             * Load the plugin's text domain for translations.
             */
            public function load_textdomain()
            {
                load_plugin_textdomain( // phpcs:ignore PluginCheck.CodeAnalysis.DiscouragedFunctions.load_plugin_textdomainFound
                    'wpb-accordion-menu-or-category',
                    false,
                    dirname(plugin_basename(__FILE__)) . '/languages'
                );
            }

            /**
             * Initialize the plugin
             *
             * @return void
             */
            public function init_plugin()
            {
                add_action('init', array($this, 'load_textdomain'));
                $this->file_includes();
                $this->classes_initializer();
            }

            /**
             * Init Hook
             *
             * @return void
             */
            public function init_hook()
            {
                add_filter('plugin_action_links_' . plugin_basename(__FILE__), array($this, 'plugin_actions'));
            }

            /**
             * Do stuff upon plugin activation
             *
             * @return void
             */
            public function activate()
            {
                $installed = get_option('wpbean_me_installed');
                if (! $installed) {
                    update_option('wpbean_me_installed', time());
                }
                update_option('WPBean_ME_VERSION', self::version);

                // Switch off the legacy "WPB Accordion Menu or Category" (free/Pro)
                // plugins this one replaces. plugins_loaded has already fired in
                // the activation request, so load the class directly.
                include_once __DIR__ . '/includes/legacy/class-legacy-plugins.php';
                WPBean_ME_Legacy_Plugins::on_activation();
            }

            public function file_includes()
            {
                // Shared utility functions (admin + frontend)
                include_once __DIR__ . '/includes/functions.php';

                // Hand-over from the legacy WPB Accordion Menu or Category (free/Pro) plugins
                include_once __DIR__ . '/includes/legacy/class-legacy-plugins.php';

                // Feature registry — the single list of switchable features
                include_once __DIR__ . '/includes/class-feature-registry.php';

                // Classic menu editor support for block/FSE themes that don't declare it
                include_once __DIR__ . '/includes/class-classic-menus-support.php';

                // Admin-specific classes
                include_once __DIR__ . '/includes/admin/class-menu-extender-admin.php';
                include_once __DIR__ . '/includes/admin/class-admin-notices.php';
                include_once __DIR__ . '/includes/admin/class-system-status.php';
                include_once __DIR__ . '/includes/admin/class-nav-menus-branding.php';

                // REST API controllers
                include_once __DIR__ . '/includes/admin/rest/class-rest-plugin-settings-controller.php';
                include_once __DIR__ . '/includes/admin/rest/class-rest-search-controller.php';
                include_once __DIR__ . '/includes/admin/rest/class-rest-system-status-controller.php';

                // Each feature's bootstrap class (class definitions only — cheap to load;
                // whether a feature actually activates is decided in classes_initializer()).
                foreach (WPBean_ME_Feature_Registry::all() as $feature) {
                    if ($feature['bootstrap_path']) {
                        include_once __DIR__ . '/' . $feature['bootstrap_path'];
                    }
                    if (is_admin() && $feature['admin_pages_path']) {
                        include_once __DIR__ . '/' . $feature['admin_pages_path'];
                    }
                }
            }

            /**
             * Plugin classes initializer
             *
             * @return void
             */
            public function classes_initializer()
            {
                // First, so a still-active legacy plugin is switched off before
                // any feature registers its (shared) shortcodes/widgets/blocks.
                WPBean_ME_Legacy_Plugins::init();

                WPBean_ME_Classic_Menus_Support::init();

                foreach (WPBean_ME_Feature_Registry::all() as $key => $feature) {
                    if (
                        $feature['bootstrap_class']
                        && class_exists($feature['bootstrap_class'])
                        && WPBean_ME_Feature_Registry::is_enabled($key)
                    ) {
                        call_user_func([$feature['bootstrap_class'], 'init']);
                    }
                }

                if (is_admin()) {
                    new WPBean_ME_AdminPages();
                    WPBean_ME_Admin_Notices::init();
                    WPBean_ME_System_Status::init();
                    WPBean_ME_Nav_Menus_Branding::init();
                }

                add_action('rest_api_init', function () {
                    (new WPBean_ME_REST_Plugin_Settings_Controller())->register_routes();
                    (new WPBean_ME_REST_Search_Controller())->register_routes();
                    (new WPBean_ME_REST_System_Status_Controller())->register_routes();
                });
            }
        }
    }

    /**
     * Initializes the main plugin
     *
     * @return \WPBean_ME_Plugin
     */
    if (!function_exists('wpbean_me_plugin_init')) {
        function wpbean_me_plugin_init()
        {
            return WPBean_ME_Plugin::init();
        }
    }
    wpbean_me_plugin_init();
}
