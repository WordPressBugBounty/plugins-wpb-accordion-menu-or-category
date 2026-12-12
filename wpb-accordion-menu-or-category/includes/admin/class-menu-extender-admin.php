<?php

if (! defined('ABSPATH')) exit;

/**
 * Plugin admin pages class
 */
class WPBean_ME_AdminPages
{
    /**
     * Class constructor
     */
    public function __construct()
    {
        add_action('admin_head', array($this, 'admin_custom_styles'));
        add_action('admin_menu', array($this, 'admin_pages_menu'));
        add_action('admin_enqueue_scripts', array($this, 'admin_pages_scripts'), 999);
        add_filter('parent_file', function ($parent_file) {
            global $submenu_file, $pagenow;

            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only GET param used only for menu highlighting, no data processing
            if ('admin.php' === $pagenow && isset($_GET['page'])) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
                $page = sanitize_key($_GET['page']); // phpcs:ignore WordPress.Security.NonceVerification.Recommended

                // Maps each hidden child page slug to the visible submenu it
                // should highlight — a flat list can't do this once more than
                // one feature has a hidden "edit" page, since they'd all need
                // to highlight different visible parents.
                $parent_map = [
                    'wpb-accordion'          => 'wpb-accordions',
                    'wpb-accordion-settings' => 'wpb-accordions',
                    'wpb-sticky-item'        => 'wpb-sticky-items',
                    'wpb-floating-menu'      => 'wpb-floating-menus',
                ];

                if (isset($parent_map[$page])) {
                    $parent_file  = 'wpbean_menu_extender';
                    $submenu_file = $parent_map[$page];
                }
            }

            return $parent_file;
        });
    }

    /**
     * Returns true when a feature is enabled in plugin settings.
     */
    private function is_feature_enabled(string $key): bool
    {
        return (bool) WPBean_ME_REST_Plugin_Settings_Controller::get_option($key);
    }

    /**
     * Admin Menus
     */
    public function admin_pages_menu()
    {
        add_menu_page(
            esc_html__('Menu Extender Features', 'wpb-accordion-menu-or-category'),
            esc_html__('WPBean Menu Extender', 'wpb-accordion-menu-or-category'),
            'manage_options',
            'wpbean_menu_extender',
            function () {
                echo '<div class="wrap wpbean-me-wrapper" id="wpbean-me-settings-app"></div>';
            },
            'data:image/svg+xml;base64,' . base64_encode('<svg fill="#f3f1f1" version="1.1" id="Layer_1" xmlns:x="&amp;ns_extend;" xmlns:i="&amp;ns_ai;" xmlns:graph="&amp;ns_graphs;" xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" viewBox="0 0 24 24" enable-background="new 0 0 24 24" xml:space="preserve"><g id="SVGRepo_bgCarrier" stroke-width="0"></g><g id="SVGRepo_tracerCarrier" stroke-linecap="round" stroke-linejoin="round"></g><g id="SVGRepo_iconCarrier"> <metadata> <sfw xmlns="&amp;ns_sfw;"> <slices> </slices> <slicesourcebounds width="505" height="984" bottomleftorigin="true" x="0" y="-552"> </slicesourcebounds> </sfw> </metadata> <g> <g> <g> <path d="M12,24C5.4,24,0,18.6,0,12S5.4,0,12,0s12,5.4,12,12S18.6,24,12,24z M12,2C6.5,2,2,6.5,2,12s4.5,10,10,10s10-4.5,10-10 S17.5,2,12,2z"></path> </g> </g> <g> <g> <path d="M16,9H8C7.4,9,7,8.6,7,8s0.4-1,1-1h8c0.6,0,1,0.4,1,1S16.6,9,16,9z"></path> </g> </g> <g> <g> <path d="M16,13H8c-0.6,0-1-0.4-1-1s0.4-1,1-1h8c0.6,0,1,0.4,1,1S16.6,13,16,13z"></path> </g> </g> <g> <g> <path d="M16,17H8c-0.6,0-1-0.4-1-1s0.4-1,1-1h8c0.6,0,1,0.4,1,1S16.6,17,16,17z"></path> </g> </g> </g> </g></svg>'),
            60
        );

        // WordPress builds every submenu's hook suffix and admin <body> class
        // from sanitize_title() of the menu title above, so translating or
        // renaming "WPBean Menu Extender" would silently change them (and
        // break every page_url match + body.<prefix>_page_* style). Pin it.
        // Must run before any add_submenu_page() call below.
        global $admin_page_hooks;
        $admin_page_hooks['wpbean_menu_extender'] = substr(WPBean_ME_ADMIN_HOOK_PREFIX, 0, -strlen('_page_'));

        // Rename the auto-generated first submenu item (which would otherwise
        // repeat "WPBean Menu Extender") to match the page's own "Features" heading.
        add_submenu_page(
            'wpbean_menu_extender',
            esc_html__('Menu Extender Features', 'wpb-accordion-menu-or-category'),
            esc_html__('Features', 'wpb-accordion-menu-or-category'),
            'manage_options',
            'wpbean_menu_extender',
        );

        // ── Per-feature admin pages ────────────────────────────────────────────
        // Each enabled feature's own admin-pages class registers its submenu items here.
        // Add a new feature to includes/class-feature-registry.php — nothing in this
        // method needs to change.
        foreach (WPBean_ME_Feature_Registry::all() as $key => $feature) {
            if (
                $feature['admin_pages_class']
                && class_exists($feature['admin_pages_class'])
                && $this->is_feature_enabled($key)
            ) {
                call_user_func([$feature['admin_pages_class'], 'register_menu'], 'wpbean_menu_extender');
            }
        }
    }

    /**
     * Defines every admin page as a config entry.
     * The top-level Plugin Settings page is defined here since it isn't tied to
     * any one feature; every other feature contributes its own pages via its
     * admin-pages class (see includes/class-feature-registry.php) — no other
     * method needs to change when a feature is added.
     *
     * Keys:
     *   page_url          – value of $hook_suffix passed to admin_enqueue_scripts
     *   handle            – wp_enqueue_script handle
     *   build_path        – path relative to this file's directory (includes/admin/)
     *   app_name          – JS/CSS bundle filename stem (e.g. "accordionsCrud")
     *   enqueue_media     – whether to call wp_enqueue_media()
     *   enqueue_quicktags – optional: loads core 'quicktags'/'buttons' for a Quicktags-enabled textarea
     *   enabled           – whether to load scripts / show the page
     */
    private function get_page_configs(): array
    {
        $configs = [
            [
                'page_url'      => 'toplevel_page_wpbean_menu_extender',
                'handle'        => 'wpbean-me-pluginSettings',
                'build_path'    => 'assets/build/plugin-settings/',
                'app_name'      => 'pluginSettings',
                // Needed for the real wp.media library — Menu Cart's Custom
                // Icon field (and any future image/SVG picker on this page)
                // otherwise falls back to a bare window.prompt() for the URL.
                'enqueue_media' => true,
                'enabled'       => true,
            ],
            // Cross-feature "copy for support" report — see class-system-status.php.
            [
                'page_url'      => WPBean_ME_ADMIN_HOOK_PREFIX . WPBean_ME_System_Status::PAGE_SLUG,
                'handle'        => 'wpbean-me-systemStatus',
                'build_path'    => 'assets/build/system-status/',
                'app_name'      => 'systemStatus',
                'enqueue_media' => false,
                'enabled'       => true,
            ],
        ];

        foreach (WPBean_ME_Feature_Registry::all() as $key => $feature) {
            if (
                $feature['admin_pages_class']
                && class_exists($feature['admin_pages_class'])
                && $this->is_feature_enabled($key)
            ) {
                $configs = array_merge($configs, call_user_func([$feature['admin_pages_class'], 'get_page_configs']));
            }
        }

        return $configs;
    }

    /**
     * Returns nav menus as [{ value, label }] for the React data panel.
     */
    private function get_nav_menus_options(): array
    {
        $menus = get_terms(['taxonomy' => 'nav_menu', 'hide_empty' => false]);
        if (is_wp_error($menus)) {
            return [];
        }
        $options = [];
        foreach ($menus as $menu) {
            $options[] = ['value' => (string) $menu->term_id, 'label' => $menu->name];
        }
        return $options;
    }

    /**
     * Returns public taxonomies as [{ value, label }].
     */
    private function get_taxonomies_options(): array
    {
        $taxonomies = get_taxonomies(['public' => true, 'show_ui' => true], 'objects');
        $options    = [];
        foreach ($taxonomies as $tax) {
            $options[] = ['value' => $tax->name, 'label' => $tax->label];
        }
        return $options;
    }

    /**
     * Returns public post types (excluding attachment/elementor_library) as [{ value, label }].
     */
    private function get_post_types_options(): array
    {
        $post_types = get_post_types(['public' => true], 'objects');
        $exclude    = ['attachment', 'elementor_library'];
        $options    = [];
        foreach ($post_types as $pt) {
            if (in_array($pt->name, $exclude, true)) {
                continue;
            }
            $options[] = ['value' => $pt->name, 'label' => $pt->label];
        }
        return $options;
    }

    /**
     * Same as get_post_types_options() but restricted to hierarchical post
     * types (e.g. Page) — used by the accordion's "Posts" data source, which
     * relies on parent/child relationships and won't display flat post types.
     */
    private function get_hierarchical_post_types_options(): array
    {
        $post_types = get_post_types(['public' => true, 'hierarchical' => true], 'objects');
        $exclude    = ['attachment', 'elementor_library'];
        $options    = [];
        foreach ($post_types as $pt) {
            if (in_array($pt->name, $exclude, true)) {
                continue;
            }
            $options[] = ['value' => $pt->name, 'label' => $pt->label];
        }
        return $options;
    }

    /**
     * Maps each public taxonomy to the post type slugs it's registered for
     * (taxonomy->object_type), so the React "Post Query Settings" panel can
     * narrow its Post Type select down to only the types the selected
     * taxonomy actually applies to (e.g. product_cat → product).
     */
    private function get_taxonomy_post_types_map(): array
    {
        $taxonomies = get_taxonomies(['public' => true, 'show_ui' => true], 'objects');
        $map        = [];
        foreach ($taxonomies as $tax) {
            $map[$tax->name] = array_values($tax->object_type);
        }
        return $map;
    }

    /**
     * URLs (with filemtime-based cache-busting) for the accordion feature's
     * vanilla frontend accordion.js/accordion.css, so the admin editor's live
     * preview panel can load the exact same files the frontend uses — any
     * edit to those files is reflected on the next preview without a manual
     * version bump.
     */
    private function get_accordion_frontend_assets(): array
    {
        $base_path = WPBean_ME_PATH . '/includes/features/accordion-menu/frontend/assets';
        $base_url  = WPBean_ME_URL . '/includes/features/accordion-menu/frontend/assets';

        $css_path = $base_path . '/accordion.css';
        $js_path  = $base_path . '/accordion.js';

        $assets = [
            'js' => $base_url . '/accordion.js?ver=' . (file_exists($js_path) ? filemtime($js_path) : WPBean_ME_VERSION),
        ];

        if (wpbean_me_get_option('wpbean_me_load_style', '1') == '1') {
            $assets['css'] = $base_url . '/accordion.css?ver=' . (file_exists($css_path) ? filemtime($css_path) : WPBean_ME_VERSION);
        }

        // Also expose Font Awesome / Themify, respecting the same global load
        // toggles the frontend shortcodes use, so the preview iframe's isolated
        // srcDoc — which inherits nothing from the real admin page — can still
        // render menu/category icons that use those font classes. These now
        // ship with the Menu Icons feature (shared by both icon pickers).
        $vendor_path = WPBean_ME_PATH . '/includes/features/menu-icons/frontend/assets/vendor';
        $vendor_url  = WPBean_ME_URL . '/includes/features/menu-icons/frontend/assets/vendor';

        if (wpbean_me_get_option('wpbean_me_load_font_awesome', '1') == '1') {
            $fa_path = $vendor_path . '/fontawesome-free-5/css/all.min.css';
            $assets['fontAwesomeCss'] = $vendor_url . '/fontawesome-free-5/css/all.min.css?ver=' . (file_exists($fa_path) ? filemtime($fa_path) : WPBean_ME_VERSION);
        }

        if (wpbean_me_get_option('wpbean_me_load_themify_icons', '1') == '1') {
            $ti_path = $vendor_path . '/themify-icons/css/themify-icons.css';
            $assets['themifyCss'] = $vendor_url . '/themify-icons/css/themify-icons.css?ver=' . (file_exists($ti_path) ? filemtime($ti_path) : WPBean_ME_VERSION);
        }

        return $assets;
    }

    /**
     * URLs (with filemtime-based cache-busting) for the Floating Menu
     * feature's vanilla frontend floating-menu.js/floating-menu.css, so the
     * admin editor's live preview panel can load the exact same files the
     * frontend uses — mirrors get_accordion_frontend_assets() above.
     */
    private function get_floating_menu_frontend_assets(): array
    {
        $base_path = WPBean_ME_PATH . '/includes/features/floating-menu/frontend/assets';
        $base_url  = WPBean_ME_URL . '/includes/features/floating-menu/frontend/assets';

        $css_path = $base_path . '/floating-menu.css';
        $js_path  = $base_path . '/floating-menu.js';

        $assets = [
            'js' => $base_url . '/floating-menu.js?ver=' . (file_exists($js_path) ? filemtime($js_path) : WPBean_ME_VERSION),
        ];

        if (wpbean_me_get_option('wpbean_me_load_style', '1') == '1') {
            $assets['css'] = $base_url . '/floating-menu.css?ver=' . (file_exists($css_path) ? filemtime($css_path) : WPBean_ME_VERSION);
        }

        $vendor_path = WPBean_ME_PATH . '/includes/features/menu-icons/frontend/assets/vendor';
        $vendor_url  = WPBean_ME_URL . '/includes/features/menu-icons/frontend/assets/vendor';

        if (wpbean_me_get_option('wpbean_me_load_font_awesome', '1') == '1') {
            $fa_path = $vendor_path . '/fontawesome-free-5/css/all.min.css';
            $assets['fontAwesomeCss'] = $vendor_url . '/fontawesome-free-5/css/all.min.css?ver=' . (file_exists($fa_path) ? filemtime($fa_path) : WPBean_ME_VERSION);
        }

        return $assets;
    }

    /**
     * Registered theme menu locations as [{ value, label }], for the
     * Conditional Menus "Target Location" picker.
     */
    private function get_nav_menu_locations_options(): array
    {
        $options = [];
        foreach (get_registered_nav_menus() as $slug => $label) {
            $options[] = ['value' => $slug, 'label' => $label];
        }
        return $options;
    }

    /**
     * Every registered user role as [{ value, label }], for the Conditional
     * Menus "User Role" condition picker.
     */
    private function get_user_roles_options(): array
    {
        $options = [];
        foreach (wp_roles()->get_names() as $slug => $label) {
            $options[] = ['value' => $slug, 'label' => translate_user_role($label)];
        }
        return $options;
    }

    /**
     * Admin Pages Scripts
     */
    public function admin_pages_scripts($admin_page)
    {
        // var_dump(get_post_meta(2525));
        $shared_localize = array(
            'rest_root'     => esc_url_raw(rest_url()),
            'nonce'         => wp_create_nonce('wp_rest'),
            'adminUrl'      => admin_url(),
            'homeUrl'       => home_url('/'),
            'is_premium'    => wpbean_me_fs()->is_paying_or_trial(),
            'upgradeUrl'    => 'https://wpbean.com/wpbean-menu-extender/?utm_content=WPB+Menu+Extender&utm_campaign=adminlink&utm_medium=dash-settings&utm_source=FreeVersion',
            'version'       => WPBean_ME_VERSION,
            'menus'         => $this->get_nav_menus_options(),
            'taxonomies'    => $this->get_taxonomies_options(),
            'postTypes'     => $this->get_post_types_options(),
            'hierarchicalPostTypes' => $this->get_hierarchical_post_types_options(),
            'taxonomyPostTypes' => $this->get_taxonomy_post_types_map(),
            'accordionFrontendAssets' => $this->get_accordion_frontend_assets(),
            'floatingMenuFrontendAssets' => $this->get_floating_menu_frontend_assets(),
            'navMenuLocations' => $this->get_nav_menu_locations_options(),
            'userRoles'        => $this->get_user_roles_options(),
            'wooCommerceActive' => class_exists('WooCommerce'),
            'enabledFeatures'  => WPBean_ME_REST_Plugin_Settings_Controller::get_option(),
            'systemStatusUrl'  => admin_url('admin.php?page=' . WPBean_ME_System_Status::PAGE_SLUG),
            'ajaxUrl'          => admin_url('admin-ajax.php'),
            'systemStatusNonce' => wp_create_nonce(WPBean_ME_System_Status::AJAX_ACTION),
        );

        foreach ($this->get_page_configs() as $config) {
            if ($config['page_url'] !== $admin_page || ! $config['enabled']) {
                continue;
            }

            $this->enqueue_react_app($config, $shared_localize);
            break;
        }
    }

    /**
     * Enqueues a compiled React app bundle (JS + CSS) for a single admin page.
     *
     * @param array $config       One entry from get_page_configs().
     * @param array $localize     Data passed to wp_localize_script as WPBean_ME_Options.
     */
    private function enqueue_react_app(array $config, array $localize): void
    {
        $build_path = $config['build_path'];
        $asset_file = plugin_dir_path(__FILE__) . $build_path . $config['app_name'] . '.asset.php';

        if (! file_exists($asset_file)) {
            return;
        }

        $asset  = include $asset_file;
        $handle = $config['handle'];

        if ($config['enqueue_media']) {
            wp_enqueue_media();
        }

        // Icon fonts an admin app renders directly (e.g. the Floating Menu
        // icon picker's <i class="fab fa-…"> grid). Nothing enqueues these
        // globally any more — see wpbean_me_enqueue_icon_font_for_class().
        if (! empty($config['icon_fonts'])) {
            wpbean_me_register_icon_fonts();
            foreach ((array) $config['icon_fonts'] as $font_handle) {
                wp_enqueue_style($font_handle);
            }
        }

        if (! empty($config['enqueue_quicktags'])) {
            wp_enqueue_script('quicktags');
            wp_enqueue_style('buttons');
        }

        wp_enqueue_script(
            $handle,
            plugins_url($build_path . $config['app_name'] . '.js', __FILE__),
            $asset['dependencies'],
            $asset['version'],
            array('in_footer' => true)
        );

        wp_localize_script($handle, 'WPBean_ME_Options', $localize);

        wp_set_script_translations(
            $handle,
            'wpb-accordion-menu-or-category',
            plugin_dir_path(__FILE__) . 'languages'
        );

        $style_handle = $handle . '-style';
        $style_file   = 'style-' . $config['app_name'] . '.css';

        // $asset['version'] is a hash of the JS bundle only — a CSS-only
        // change (e.g. renamed body-class selectors) keeps the same ?ver=
        // and the browser keeps serving the stale stylesheet. Version the
        // CSS by its own content instead.
        $style_path    = plugin_dir_path(__FILE__) . $build_path . $style_file;
        $style_version = file_exists($style_path)
            ? substr(md5_file($style_path), 0, 20)
            : $asset['version'];

        wp_enqueue_style(
            $style_handle,
            plugins_url($build_path . $style_file, __FILE__),
            array('common', 'wp-components'),
            $style_version
        );

        wp_style_add_data($style_handle, 'rtl', 'replace');
        wp_style_add_data($style_handle, 'suffix', '-rtl');
    }

    public function admin_custom_styles()
    {
        echo '<style>
            /* Hide the default submenu item that duplicates the parent menu */
            li.toplevel_page_wpbean_menu_extender .wp-submenu li:has(> a:empty) {
                display: none;
            }
        </style>';
    }
}
