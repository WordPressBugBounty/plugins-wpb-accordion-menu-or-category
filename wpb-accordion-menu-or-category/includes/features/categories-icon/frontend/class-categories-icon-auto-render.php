<?php

if (! defined('ABSPATH')) {
    exit;
}

/**
 * Automatically injects each term's saved icon into every category listing
 * on the site (wp_list_categories(), the core Categories widget/block,
 * any theme walker extending Walker_Category) for the taxonomies selected
 * in the Categories Icon modal, when its display mode is set to
 * "Automatic". Hooks 'list_cats', the filter Walker_Category::start_el()
 * runs each category's label through.
 *
 * Our own WPBean_ME_CategoryWalker (Accordion Menu/Category shortcodes)
 * also runs its labels through 'list_cats' — see the class docblock there —
 * but it already builds its own $wpb_wmca_cat_icon directly, so this class
 * skips it via WPBean_ME_CategoryWalker::$rendering to avoid a double icon;
 * that walker's output stays exactly as it was.
 *
 * In "Manual" mode this class is a no-op — advanced users instead call
 * wpbean_me_get_term_icon_html() themselves from a custom category walker.
 */
class WPBean_ME_Categories_Icon_Auto_Render
{
    public function __construct()
    {
        add_filter('list_cats', array($this, 'inject_icon'), 10, 2);
    }

    public function inject_icon($cat_name, $category = null)
    {
        if (class_exists('WPBean_ME_CategoryWalker') && WPBean_ME_CategoryWalker::$rendering) {
            return $cat_name;
        }

        if (! is_object($category) || ! isset($category->taxonomy)) {
            return $cat_name;
        }

        $settings = wpbean_me_get_categories_icon_display_settings();

        if ('automatic' !== $settings['display_mode']) {
            return $cat_name;
        }

        if (! in_array($category->taxonomy, wpbean_me_get_icon_supported_taxonomies(), true)) {
            return $cat_name;
        }

        $icon_html = wpbean_me_get_term_icon_html($category->term_id);

        if ('' === $icon_html) {
            return $cat_name;
        }

        return wpbean_me_render_auto_icon_markup($icon_html, $cat_name, $settings);
    }
}
