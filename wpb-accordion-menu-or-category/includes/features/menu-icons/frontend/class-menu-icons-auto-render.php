<?php

if (! defined('ABSPATH')) {
    exit;
}

/**
 * Automatically injects each menu item's saved icon into every
 * wp_nav_menu() output on the site — any theme location, not just our own
 * Accordion Menu — when Menu Icons' display mode is set to "Automatic"
 * (see the Icon Display Mode control in IconSettingsModal.jsx). Hooks
 * 'nav_menu_item_title', the filter core's Walker_Nav_Menu::start_el() runs
 * the item title through; our own WPBean_ME_NavWalker never calls this
 * filter (it builds its icon markup directly), so Accordion Menu output is
 * unaffected either way.
 *
 * In "Manual" mode this class is a no-op — advanced users instead call
 * wpbean_me_get_menu_item_icon_html() themselves from a custom nav walker.
 */
class WPBean_ME_Menu_Icons_Auto_Render
{
    public function __construct()
    {
        add_filter('nav_menu_item_title', array($this, 'inject_icon'), 10, 2);
    }

    public function inject_icon($title, $item)
    {
        $settings = wpbean_me_get_menu_icons_display_settings();

        if ('automatic' !== $settings['display_mode']) {
            return $title;
        }

        $icon_html = wpbean_me_get_menu_item_icon_html($item->ID);

        if ('' === $icon_html) {
            return $title;
        }

        return wpbean_me_render_auto_icon_markup($icon_html, $title, $settings);
    }
}
