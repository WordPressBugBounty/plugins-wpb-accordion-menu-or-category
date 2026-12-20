<?php

if (! defined('ABSPATH')) exit;

/**
 * Appearance > Menus > "Conditional Menus" tab.
 *
 * nav-menus.php hardcodes its two tabs (Edit Menus / Manage Locations) and
 * offers no hook to add a third or to render a custom tab body, so this is
 * a page of its own (themes.php?page=wpb-conditional-menus, unlisted in the
 * admin menu) that reproduces the screen's heading + tab bar, keeps
 * Appearance > Menus highlighted, and has a small script add the matching
 * tab link to core's own tab bar on nav-menus.php.
 *
 * The React app (src/features/conditional-menus/admin/conditionalMenusTab/)
 * lists theme locations on the left and the selected location's rules on
 * the right; every change saves via the Conditional Menus REST controller.
 */
class WPBean_ME_Conditional_Menus_Tab
{
    const PAGE_SLUG = 'wpb-conditional-menus';
    const CAPABILITY = 'manage_options'; // Same as the REST controller.

    /** @var string */
    private $hook_suffix = '';

    public function __construct()
    {
        add_action('admin_menu', [$this, 'register_page']);
        add_filter('parent_file', [$this, 'highlight_parent']);
        add_filter('submenu_file', [$this, 'highlight_submenu']);
        add_filter('admin_title', [$this, 'admin_title'], 10, 2);
        add_action('admin_enqueue_scripts', [$this, 'maybe_enqueue']);
        add_action('admin_print_footer_scripts-nav-menus.php', [$this, 'print_core_tab_script']);
    }

    public static function url(array $args = []): string
    {
        return add_query_arg(array_merge(['page' => self::PAGE_SLUG], $args), admin_url('themes.php'));
    }

    private function is_current_page(): bool
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only screen detection
        return is_admin() && isset($_GET['page']) && self::PAGE_SLUG === $_GET['page'];
    }

    public function register_page(): void
    {
        $this->hook_suffix = (string) add_submenu_page(
            'themes.php',
            __('Conditional Menus', 'wpb-accordion-menu-or-category'),
            __('Conditional Menus', 'wpb-accordion-menu-or-category'),
            self::CAPABILITY,
            self::PAGE_SLUG,
            [$this, 'render']
        );

        // Reachable as a tab of Appearance > Menus only — not its own menu entry.
        remove_submenu_page('themes.php', self::PAGE_SLUG);

        if ($this->hook_suffix) {
            add_action('load-' . $this->hook_suffix, [$this, 'add_help_tabs']);
        }
    }

    /**
     * Same Help tab as the other Menus tabs — it also puts the page heading at
     * the same height as on nav-menus.php (the Help toggle shifts it down).
     */
    public function add_help_tabs(): void
    {
        $screen = get_current_screen();
        if (! $screen) {
            return;
        }

        $screen->add_help_tab([
            'id'      => 'overview',
            'title'   => __('Overview', 'wpb-accordion-menu-or-category'),
            'content' =>
                '<p>' . esc_html__('Conditional menus swap the menu shown in a theme location for specific visitors or pages, for example a members menu for logged-in users or a shorter menu on phones.', 'wpb-accordion-menu-or-category') . '</p>' .
                '<p>' . esc_html__('Pick a location, then add rules. Each rule pairs conditions with a menu. Rules are checked from top to bottom and the first match is shown; if none match, the location\'s default menu from Manage Locations is shown.', 'wpb-accordion-menu-or-category') . '</p>' .
                '<p>' . esc_html__('Use the switch to pause a rule without deleting it. Changes save automatically.', 'wpb-accordion-menu-or-category') . '</p>',
        ]);
    }

    public function highlight_parent($parent_file)
    {
        return $this->is_current_page() ? 'themes.php' : $parent_file;
    }

    public function highlight_submenu($submenu_file)
    {
        return $this->is_current_page() ? 'nav-menus.php' : $submenu_file;
    }

    /** Unlisted pages get no title from core's menu lookup. */
    public function admin_title($admin_title, $title)
    {
        if (! $this->is_current_page() || '' !== trim((string) $title)) {
            return $admin_title;
        }

        /* translators: 1: page title, 2: site name */
        return sprintf(__('%1$s &lsaquo; %2$s &#8212; WordPress', 'wpb-accordion-menu-or-category'), __('Conditional Menus', 'wpb-accordion-menu-or-category'), get_bloginfo('name'));
    }

    /** Core's "Manage Locations" tab only exists when there are locations and menus. */
    private function has_locations_tab(): bool
    {
        return count(get_registered_nav_menus()) > 0 && count(wp_get_nav_menus()) > 0;
    }

    public function render(): void
    {
        ?>
        <div class="wrap">
            <h1 class="wp-heading-inline"><?php esc_html_e('Menus', 'wpb-accordion-menu-or-category'); ?></h1>
            <?php if (current_user_can('customize')) : ?>
                <a class="page-title-action hide-if-no-customize" href="<?php echo esc_url(add_query_arg(['autofocus' => ['section' => 'menu_locations'], 'return' => rawurlencode(self::url())], admin_url('customize.php'))); ?>"><?php esc_html_e('Manage with Live Preview', 'wpb-accordion-menu-or-category'); ?></a>
            <?php endif; ?>
            <a class="page-title-action wpbean-me-nav-header-btn" href="<?php echo esc_url(admin_url('admin.php?page=wpbean_menu_extender')); ?>"><?php esc_html_e('WPBean Menu Extender', 'wpb-accordion-menu-or-category'); ?></a>
            <hr class="wp-header-end">

            <nav class="nav-tab-wrapper wp-clearfix" aria-label="<?php esc_attr_e('Secondary menu', 'wpb-accordion-menu-or-category'); ?>">
                <a href="<?php echo esc_url(admin_url('nav-menus.php')); ?>" class="nav-tab"><?php esc_html_e('Edit Menus', 'wpb-accordion-menu-or-category'); ?></a>
                <?php if ($this->has_locations_tab()) : ?>
                    <a href="<?php echo esc_url(add_query_arg(['action' => 'locations'], admin_url('nav-menus.php'))); ?>" class="nav-tab"><?php esc_html_e('Manage Locations', 'wpb-accordion-menu-or-category'); ?></a>
                <?php endif; ?>
                <a href="<?php echo esc_url(self::url()); ?>" class="nav-tab nav-tab-active" aria-current="page"><?php esc_html_e('Conditional Menus', 'wpb-accordion-menu-or-category'); ?></a>
            </nav>

            <div id="wpbean-me-conditional-menus-tab-root" class="wpbean-me-wrapper"></div>
        </div>
        <?php
    }

    public function maybe_enqueue(string $hook_suffix): void
    {
        if (! $this->hook_suffix || $hook_suffix !== $this->hook_suffix) {
            return;
        }

        $build_path = WPBean_ME_PATH . '/includes/features/conditional-menus/admin/assets/build/';
        $build_url  = WPBean_ME_URL . '/includes/features/conditional-menus/admin/assets/build/';
        $asset_file = $build_path . 'conditionalMenusTab.asset.php';

        if (! file_exists($asset_file)) {
            return;
        }

        $asset  = include $asset_file;
        $handle = 'wpbean-me-conditionalMenusTab';

        wp_enqueue_script($handle, $build_url . 'conditionalMenusTab.js', $asset['dependencies'], $asset['version'], ['in_footer' => true]);

        $repository = new WPBean_ME_Conditional_Menus_Repository();

        wp_localize_script($handle, 'WPBean_ME_Options', [
            'rest_root'            => esc_url_raw(rest_url()),
            'nonce'                => wp_create_nonce('wp_rest'),
            'menus'                => WPBean_ME_Conditional_Menu_Admin_Options::nav_menus(),
            'locations'            => $this->locations(),
            'taxonomies'           => WPBean_ME_Conditional_Menu_Admin_Options::taxonomies(),
            'postTypes'            => WPBean_ME_Conditional_Menu_Admin_Options::post_types(),
            'userRoles'            => WPBean_ME_Conditional_Menu_Admin_Options::user_roles(),
            'wooCommerceActive'    => WPBean_ME_Conditional_Menu_Admin_Options::woocommerce_active(),
            'conditionalMenuRules' => $repository->get_conditional_menus(['per_page' => 500])['items'],
            'urls'                 => [
                'editMenus'       => admin_url('nav-menus.php'),
                'manageLocations' => add_query_arg(['action' => 'locations'], admin_url('nav-menus.php')),
            ],
            'isBlockTheme'         => function_exists('wp_is_block_theme') && wp_is_block_theme(),
        ]);

        wp_set_script_translations($handle, 'wpb-accordion-menu-or-category', WPBean_ME_PATH . '/languages');

        $style_handle = $handle . '-style';
        wp_enqueue_style($style_handle, $build_url . 'style-conditionalMenusTab.css', ['common', 'wp-components'], $asset['version']);
        wp_style_add_data($style_handle, 'rtl', 'replace');
        wp_style_add_data($style_handle, 'suffix', '-rtl');

        // Heading button style shared with nav-menus.php (WPBean_ME_Nav_Menus_Branding).
        $branding_css = WPBean_ME_PATH . '/includes/admin/assets/css/nav-menus-branding.css';
        if (file_exists($branding_css)) {
            wp_enqueue_style('wpbean-me-nav-menus-branding', WPBean_ME_URL . '/includes/admin/assets/css/nav-menus-branding.css', [], (string) filemtime($branding_css));
        }
    }

    /** Registered theme locations with the menu currently assigned to each. */
    private function locations(): array
    {
        $assigned = get_nav_menu_locations();
        $out      = [];

        foreach (get_registered_nav_menus() as $slug => $label) {
            $menu_id = (int) ($assigned[$slug] ?? 0);
            $menu    = $menu_id ? wp_get_nav_menu_object($menu_id) : false;

            $out[] = [
                'value'        => $slug,
                'label'        => $label,
                'assignedId'   => $menu ? (int) $menu->term_id : 0,
                'assignedName' => $menu ? $menu->name : '',
            ];
        }

        return $out;
    }

    /**
     * Adds the "Conditional Menus" link to core's tab bar on nav-menus.php
     * (core prints that bar with no hook to extend it).
     */
    public function print_core_tab_script(): void
    {
        if (! current_user_can(self::CAPABILITY)) {
            return;
        }

        $label = wp_json_encode(__('Conditional Menus', 'wpb-accordion-menu-or-category'));
        $url   = wp_json_encode(self::url());
        ?>
        <script>
            (function () {
                var nav = document.querySelector('.wrap > .nav-tab-wrapper');
                if (!nav || nav.querySelector('.wpbean-me-cm-tab')) return;
                var a = document.createElement('a');
                a.className = 'nav-tab wpbean-me-cm-tab';
                a.href = <?php echo $url; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_json_encode ?>;
                a.textContent = <?php echo $label; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_json_encode ?>;
                nav.appendChild(a);
            })();
        </script>
        <?php
    }
}
