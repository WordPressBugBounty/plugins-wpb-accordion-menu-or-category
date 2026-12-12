<?php

if (! defined('ABSPATH')) {
    exit;
}

/**
 * Categories Icon has a hard runtime dependency on the Menu Icons feature
 * (see WPBean_ME_Taxonomy_Icon_Fields's constructor guard) — the shared
 * vendor picker JS/CSS, the SVG editor bundle, the sanitizer, and the
 * term-icon REST route all live there. This notice tells the admin why
 * category icon fields aren't appearing when that dependency isn't met.
 */
class WPBean_ME_Categories_Icon_Dependency_Notice
{
    public static function init()
    {
        add_action('admin_notices', array(__CLASS__, 'render'));
    }

    public static function render()
    {
        if (! current_user_can('manage_options')) {
            return;
        }

        if (WPBean_ME_Feature_Registry::is_enabled('menu_icons')) {
            return;
        }

        $screen = get_current_screen();
        if (! $screen) {
            return;
        }

        $relevant = in_array($screen->base, array('edit-tags', 'term'), true)
            || strpos($screen->id, 'wpb-accordion-settings') !== false
            || strpos($screen->id, 'wpbean_menu_extender') !== false;

        if (! $relevant) {
            return;
        }

        printf(
            '<div class="notice notice-warning"><p>%s <a href="%s">%s</a></p></div>',
            esc_html__('Categories Icon requires the Menu Icons feature to be enabled in order to edit category icons.', 'wpb-accordion-menu-or-category'),
            esc_url(admin_url('admin.php?page=wpbean_menu_extender')),
            esc_html__('Enable Menu Icons in WPBean Menu Extender → Features', 'wpb-accordion-menu-or-category')
        );
    }
}
