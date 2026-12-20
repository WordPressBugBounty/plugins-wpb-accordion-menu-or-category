<?php

if (! defined('ABSPATH')) exit;

// ─────────────────────────────────────────────────────────────────────────────
// Backward-compatible helpers (replaces the old wpb-accordion-menu-or-category-pro functions)
// ─────────────────────────────────────────────────────────────────────────────

if (! function_exists('wpbean_me_accordion_settings_defaults')) {
    /**
     * Defaults of Menu Extender → Accordion Settings (wpbean_me_accordion_settings).
     * Shared by WPBean_ME_REST_Accordion_Settings_Controller (admin screen) and
     * wpbean_me_get_option() (free licence: the whole page is Pro-only).
     */
    function wpbean_me_accordion_settings_defaults(): array
    {
        return [
            // Category
            'cat_parent_open'                       => false,
            'all_cats_open'                         => false,
            'current_cat_open'                      => true,
            'current_cats_at_top'                   => false,
            'cat_expand_method'                     => 'icon',
            'cat_desc_for_title_attr'               => false,
            'cat_force_admin_scripts'               => false,
            // Menu
            'menu_parent_open'                      => false,
            'all_level_menu_open'                   => false,
            'current_menu_open'                     => true,
            'menu_expand_method'                    => 'icon',
            'menu_term_count'                       => false,
            // Posts
            'posts_parent_open'                     => false,
            'current_post_open'                     => true,
            'posts_expand_method'                   => 'icon',
            // Style
            'wpbean_me_load_style'                  => true,
            'wpbean_me_font_family'                 => '',
            'wpbean_me_click_effect'                => true,
            // Others
            'wpbean_me_sub_menu_indicator_icon'     => 'plus',
            'wpbean_me_sub_menu_indicator_position' => 'right',
            'wpbean_me_indicator_open_rotate'       => 45,
            'wpbean_me_load_font_awesome'           => true,
            'wpbean_me_load_themify_icons'          => true,
            'wpbean_me_ajax_refresh_accordion'      => false,
            'wpbean_me_show_edit_shortcode'         => false,
            'wpbean_me_force_script_load'           => false,
        ];
    }
}

if (! function_exists('wpbean_me_accordion_settings_free_value')) {
    /**
     * On a free licence, the value a Pro-only Accordion Settings key resolves to:
     * its default, in the stored format callers compare against (switchers as
     * '1' / '0'). Returns null when the key isn't gated — not an Accordion
     * Settings key (e.g. the menu_icon_type / cat_icon_type legacy fallbacks), a
     * key no longer shown on the page (indicator icon/position/rotate, still read
     * as a fallback for old accordion configs), or a Pro licence is active.
     *
     * @param string $option Option key.
     * @return mixed|null
     */
    function wpbean_me_accordion_settings_free_value(string $option)
    {
        static $not_gated = [
            'wpbean_me_sub_menu_indicator_icon',
            'wpbean_me_sub_menu_indicator_position',
            'wpbean_me_indicator_open_rotate',
        ];

        $defaults = wpbean_me_accordion_settings_defaults();
        if (! array_key_exists($option, $defaults) || in_array($option, $not_gated, true) || wpbean_me_is_pro()) {
            return null;
        }

        $default = $defaults[$option];
        return is_bool($default) ? ($default ? '1' : '0') : $default;
    }
}

if (! function_exists('wpbean_me_get_option')) {
    /**
     * Reads a value from the accordion settings.
     * Checks the new plugin option (wpbean_me_accordion_settings) first, then transparently
     * falls back to the legacy option (wpb_accordion_menu_pro_) by translating the key prefix,
     * so settings survive the old plugin's deactivation without any manual data migration.
     */
    function wpbean_me_get_option(string $option = '', $default = null)
    {
        // Accordion Settings is Pro-only: free sites always get its defaults.
        $free_value = wpbean_me_accordion_settings_free_value($option);
        if (null !== $free_value) {
            return $free_value;
        }

        $new_options = get_option('wpbean_me_accordion_settings', []);
        if (is_array($new_options) && isset($new_options[$option])) {
            return $new_options[$option];
        }

        // Translate wpbean_me_ key to wpb_wmca_ to read from the legacy option storage.
        $legacy_key  = str_replace('wpbean_me_', 'wpb_wmca_', $option);
        $old_options = get_option('wpb_accordion_menu_pro_');
        return (is_array($old_options) && isset($old_options[$legacy_key])) ? $old_options[$legacy_key] : $default;
    }
}

if (! function_exists('wpbean_me_get_menu_icon_type')) {
    /**
     * Default icon type ('font' or 'png') offered when adding an icon to a
     * menu item — configured via the Menu Icons modal on the Plugin
     * Settings screen (wpbean_me_menu_icons_settings), not Accordion
     * Settings. Falls back to the old accordion-settings location so sites
     * that configured "Menu Icon Type" before it moved keep their value.
     */
    function wpbean_me_get_menu_icon_type(): string
    {
        $opts = get_option('wpbean_me_menu_icons_settings', []);
        if (is_array($opts) && isset($opts['icon_type'])) {
            return $opts['icon_type'];
        }

        return wpbean_me_get_option('menu_icon_type', 'font');
    }
}

if (! function_exists('wpbean_me_get_categories_icon_type')) {
    /**
     * Category-icon equivalent of wpbean_me_get_menu_icon_type() — backed by
     * wpbean_me_categories_icon_settings, falling back to the old
     * accordion-settings 'cat_icon_type' value.
     */
    function wpbean_me_get_categories_icon_type(): string
    {
        $opts = get_option('wpbean_me_categories_icon_settings', []);
        if (is_array($opts) && isset($opts['icon_type'])) {
            return $opts['icon_type'];
        }

        return wpbean_me_get_option('cat_icon_type', 'font');
    }
}

if (! function_exists('wpbean_me_get_icon_supported_taxonomies')) {
    /**
     * Taxonomies that get an icon picker field on their term add/edit
     * screens — configured via the Categories Icon modal on the Plugin
     * Settings screen, falling back to the old accordion-settings
     * 'icon_supported_taxonomies' value.
     */
    function wpbean_me_get_icon_supported_taxonomies(): array
    {
        $opts = get_option('wpbean_me_categories_icon_settings', []);
        if (is_array($opts) && isset($opts['taxonomies'])) {
            return (array) $opts['taxonomies'];
        }

        return (array) wpbean_me_get_option('icon_supported_taxonomies', []);
    }
}

if (! function_exists('wpbean_me_resolve_menu_item_icon_type')) {
    /**
     * Resolves which icon type ('font' or 'png') a menu item uses.
     *
     * Content-driven, not meta-driven: if the item only has a value in one
     * of the two icon fields, that field's type wins outright — the
     * menu-item-icon-type meta is consulted only to disambiguate the rare
     * case where BOTH fields have a saved value (the admin switched types
     * more than once). An item with neither field filled in always follows
     * the site-wide default (Menu Icons Settings → Icon Type), so changing
     * that default takes effect immediately for every item that hasn't been
     * given real icon content yet.
     *
     * This intentionally does NOT check menu-item-icon-type first: classic
     * menu-editor saves resubmit every item's (always-rendered) type <select>
     * on every "Save Menu" click, whether or not that item was touched, so
     * meta-first resolution would permanently pin every item to whatever
     * default was active the first time the menu was ever saved.
     */
    function wpbean_me_resolve_menu_item_icon_type(int $item_id): string
    {
        $has_font = ! empty(get_post_meta($item_id, 'menu-item-icon', true));
        $has_png  = ! empty(get_post_meta($item_id, 'menu-item-png-icon', true));

        if ($has_font && ! $has_png) {
            return 'font';
        }

        if ($has_png && ! $has_font) {
            return 'png';
        }

        if ($has_font && $has_png) {
            $explicit = get_post_meta($item_id, 'menu-item-icon-type', true);
            if (in_array($explicit, ['font', 'png'], true)) {
                return $explicit;
            }
        }

        return wpbean_me_get_menu_icon_type();
    }
}

if (! function_exists('wpbean_me_resolve_term_icon_type')) {
    /**
     * Term-meta equivalent of wpbean_me_resolve_menu_item_icon_type() — see
     * that function's docblock for the resolution rule.
     */
    function wpbean_me_resolve_term_icon_type(int $term_id): string
    {
        $has_font = ! empty(get_term_meta($term_id, 'wpb_wcma_cat_icons', true));
        $has_png  = ! empty(get_term_meta($term_id, 'product_cat_png_icon_id', true));

        if ($has_font && ! $has_png) {
            return 'font';
        }

        if ($has_png && ! $has_font) {
            return 'png';
        }

        if ($has_font && $has_png) {
            $explicit = get_term_meta($term_id, 'wpb_wcma_cat_icon_type', true);
            if (in_array($explicit, ['font', 'png'], true)) {
                return $explicit;
            }
        }

        return wpbean_me_get_categories_icon_type();
    }
}

if (! function_exists('wpbean_me_get_menu_icons_display_settings')) {
    /**
     * Full Menu Icons display configuration — the 'automatic' vs 'manual'
     * mode plus the position/size/gap/vertical-align/hide-label options that
     * apply when 'automatic' is on. Backed by the same option as
     * wpbean_me_get_menu_icon_type() (wpbean_me_menu_icons_settings).
     */
    function wpbean_me_get_menu_icons_display_settings(): array
    {
        $defaults = array(
            'display_mode'   => 'automatic',
            'position'       => 'before',
            'size'           => 1,
            'size_unit'      => 'em',
            'gap'            => 0.35,
            'gap_unit'       => 'em',
            'vertical_align' => 'middle',
            'hide_label'     => false,
        );

        // Every display option is Pro-only: a free licence renders with the
        // defaults (saved values stay in the DB and apply again on Pro).
        if (! wpbean_me_is_pro()) {
            return $defaults;
        }

        $opts = get_option('wpbean_me_menu_icons_settings', array());

        return is_array($opts) ? wp_parse_args($opts, $defaults) : $defaults;
    }
}

if (! function_exists('wpbean_me_get_categories_icon_display_settings')) {
    /**
     * Categories Icon equivalent of wpbean_me_get_menu_icons_display_settings()
     * — backed by wpbean_me_categories_icon_settings.
     */
    function wpbean_me_get_categories_icon_display_settings(): array
    {
        $defaults = array(
            'display_mode'   => 'automatic',
            'position'       => 'before',
            'size'           => 1,
            'size_unit'      => 'em',
            'gap'            => 0.35,
            'gap_unit'       => 'em',
            'vertical_align' => 'middle',
            'hide_label'     => false,
        );

        // Every display option is Pro-only: a free licence renders with the
        // defaults (saved values stay in the DB and apply again on Pro).
        if (! wpbean_me_is_pro()) {
            return $defaults;
        }

        $opts = get_option('wpbean_me_categories_icon_settings', array());

        return is_array($opts) ? wp_parse_args($opts, $defaults) : $defaults;
    }
}

if (! function_exists('wpbean_me_register_icon_fonts')) {
    /**
     * Registers the bundled Font Awesome 5 / Themify Icons stylesheets
     * (idempotent). Lives here rather than in one feature's bootstrap so any
     * feature that prints a font icon — Menu Icons' auto mode, Categories
     * Icon, Floating Menu, Accordion Menu — can load them even when the
     * others are disabled.
     */
    function wpbean_me_register_icon_fonts(): void
    {
        $vendor_path = WPBean_ME_PATH . '/includes/features/menu-icons/frontend/assets/vendor';
        $vendor_url  = WPBean_ME_URL . '/includes/features/menu-icons/frontend/assets/vendor';

        $fonts = array(
            'wpbean_me_font_awesome_five' => '/fontawesome-free-5/css/all.min.css',
            'wpbean_me_themify_icons'     => '/themify-icons/css/themify-icons.css',
        );

        foreach ($fonts as $handle => $file) {
            if (wp_style_is($handle, 'registered') || ! file_exists($vendor_path . $file)) {
                continue;
            }
            wp_register_style($handle, $vendor_url . $file, array(), filemtime($vendor_path . $file));
        }
    }
}

if (! function_exists('wpbean_me_enqueue_icon_font_for_class')) {
    /**
     * Enqueues only the icon font a given icon class actually needs — called
     * wherever the plugin prints an `<i class="...">` icon, so a page loads
     * Themify / Font Awesome only when one of its icons is really rendered
     * (and loads nothing for a menu with no font icons).
     *
     * Detection is by class prefix: `ti-*` → Themify Icons; `fa`, `fas`,
     * `far`, `fab`, `fal`, `fad`, `fa-*` → Font Awesome. Any other class
     * (e.g. an icon font the theme ships itself) enqueues nothing. The
     * "Load Font Awesome" / "Load Themify Icons" settings still let sites
     * whose theme already bundles a font switch ours off.
     *
     * Called during page output, after wp_head has printed styles, so
     * WordPress prints the stylesheet via print_late_styles() in the footer.
     * The auto-icon wrapper is a fixed 1em box, so the late load causes no
     * layout shift.
     */
    function wpbean_me_enqueue_icon_font_for_class(string $classes): void
    {
        $handles = array();

        foreach (preg_split('/\s+/', trim($classes)) as $class) {
            if (0 === strpos($class, 'ti-')) {
                $handles['wpbean_me_themify_icons'] = 'wpbean_me_load_themify_icons';
            } elseif (preg_match('/^fa[srbld]?$|^fa-/', $class)) {
                $handles['wpbean_me_font_awesome_five'] = 'wpbean_me_load_font_awesome';
            }
        }

        if (empty($handles)) {
            return;
        }

        wpbean_me_register_icon_fonts();

        foreach ($handles as $handle => $option) {
            if (wpbean_me_get_option($option, '1') == '1' && ! wp_style_is($handle, 'enqueued')) {
                wp_enqueue_style($handle);
            }
        }
    }
}

if (! function_exists('wpbean_me_get_menu_item_icon_html')) {
    /**
     * Builds a menu item's icon markup from its resolved icon type (font
     * class or PNG/SVG attachment). Returns '' when the item has no icon
     * saved. Public so advanced users can call it directly from their own
     * custom nav walker when Menu Icons' display mode is set to Manual —
     * the same markup this feature's own 'automatic' mode injects via the
     * nav_menu_item_title filter (see WPBean_ME_Menu_Icons_Auto_Render).
     */
    function wpbean_me_get_menu_item_icon_html(int $item_id): string
    {
        if (! WPBean_ME_Feature_Registry::is_enabled('menu_icons')) {
            return '';
        }

        return wpbean_me_build_icon_html(
            wpbean_me_resolve_menu_item_icon_type($item_id),
            (string) get_post_meta($item_id, 'menu-item-icon', true),
            absint(get_post_meta($item_id, 'menu-item-png-icon', true))
        );
    }
}

if (! function_exists('wpbean_me_build_icon_html')) {
    /**
     * Icon markup for an already-resolved icon type: an `<i>` for a font
     * class (enqueuing the font it needs) or an `<img>` for a PNG/SVG
     * attachment. Returns '' when the chosen type has no value. Shared by
     * classic menu items (post meta) and Navigation block items (block
     * attributes) so both render identical markup.
     *
     * @param string $icon_type     'font' or 'png'.
     * @param string $font          Icon font class(es).
     * @param int    $attachment_id PNG/SVG attachment ID.
     */
    function wpbean_me_build_icon_html(string $icon_type, string $font, int $attachment_id): string
    {
        if ('font' === $icon_type) {
            if ('' === $font) {
                return '';
            }
            wpbean_me_enqueue_icon_font_for_class($font);
            return '<i class="' . esc_attr($font) . '" aria-hidden="true"></i>';
        }

        if ('png' === $icon_type && $attachment_id) {
            $url = wp_get_attachment_thumb_url($attachment_id);
            return $url
                ? '<img src="' . esc_url($url) . '" alt="" style="width:1em;height:1em;vertical-align:text-bottom;display:inline-block;" />'
                : '';
        }

        return '';
    }
}

if (! function_exists('wpbean_me_get_term_icon_html')) {
    /**
     * Term-meta equivalent of wpbean_me_get_menu_item_icon_html() — see that
     * function's docblock. Used by both WPBean_ME_Categories_Icon_Auto_Render
     * and, optionally, by advanced users' own custom category walkers.
     */
    function wpbean_me_get_term_icon_html(int $term_id): string
    {
        if (! WPBean_ME_Feature_Registry::is_enabled('categories_icon')) {
            return '';
        }

        $icon_type = wpbean_me_resolve_term_icon_type($term_id);

        if ('font' === $icon_type) {
            $font = get_term_meta($term_id, 'wpb_wcma_cat_icons', true);
            if (! $font) {
                return '';
            }
            wpbean_me_enqueue_icon_font_for_class((string) $font);
            return '<i class="' . esc_attr($font) . '" aria-hidden="true"></i>';
        }

        if ('png' === $icon_type) {
            $attachment_id = absint(get_term_meta($term_id, 'product_cat_png_icon_id', true));
            return $attachment_id
                ? '<img src="' . esc_url(wp_get_attachment_thumb_url($attachment_id)) . '" alt="" style="width:1em;height:1em;vertical-align:text-bottom;display:inline-block;" />'
                : '';
        }

        return '';
    }
}

if (! function_exists('wpbean_me_print_auto_icon_style')) {
    /**
     * Prints (once per request) the CSS that caps an automatically-injected
     * icon's rendered size to the wrapping span's font-size.
     *
     * This exists because our own markup for an image-based icon is just
     * `<img style="width:1em;height:1em;...">`, which the browser always
     * sizes correctly — but some themes post-process the page and swap that
     * `<img>` for the referenced file's raw inline `<svg>` markup (so its
     * fill/stroke can be styled via CSS). SVG files exported from icon
     * libraries like Flaticon almost always hardcode pixel `width`/`height`
     * attributes on the root `<svg>` (e.g. 800x800); once inlined, those
     * attributes render at native size instead of scaling with the icon,
     * since nothing on the page previously targeted a bare `<svg>` child.
     * A plain CSS rule beats those presentation attributes regardless of
     * specificity, so this alone is enough to fix it wherever it happens.
     */
    function wpbean_me_print_auto_icon_style(): void
    {
        static $printed = false;

        if ($printed) {
            return;
        }
        $printed = true;

        echo '<style>.wpbean-me-auto-icon>svg,.wpbean-me-auto-icon>img{width:1em!important;height:1em!important;max-width:100%!important;max-height:100%!important;}</style>';
    }
}

if (! function_exists('wpbean_me_render_auto_icon_markup')) {
    /**
     * Wraps a label with its icon per the Automatic-mode display settings
     * (position, size, vertical alignment, hide label). Shared by both the
     * Menu Icons and Categories Icon auto-render classes so the two features
     * stay visually consistent.
     *
     * @param string $icon_html  Icon markup from wpbean_me_get_*_icon_html(); '' returns $label_html untouched.
     * @param string $label_html The already-escaped/filtered label (menu item title or category name).
     * @param array  $display    display_mode/position/size/size_unit/gap/gap_unit/vertical_align/hide_label — see wpbean_me_get_*_display_settings().
     */
    function wpbean_me_render_auto_icon_markup(string $icon_html, string $label_html, array $display): string
    {
        if ('' === $icon_html) {
            return $label_html;
        }

        $position   = in_array($display['position'] ?? 'before', array('before', 'after'), true) ? $display['position'] : 'before';
        $valign     = in_array($display['vertical_align'] ?? 'middle', array('top', 'middle', 'bottom'), true) ? $display['vertical_align'] : 'middle';
        $size       = (float) ($display['size'] ?? 1);
        $size_unit  = in_array($display['size_unit'] ?? 'em', array('em', 'rem', 'px', '%'), true) ? $display['size_unit'] : 'em';
        $gap        = (float) ($display['gap'] ?? 0.35);
        $gap_unit   = in_array($display['gap_unit'] ?? 'em', array('em', 'rem', 'px', '%'), true) ? $display['gap_unit'] : 'em';
        $hide_label = ! empty($display['hide_label']);

        wpbean_me_print_auto_icon_style();

        // width/height:1em (not $size$size_unit) is deliberate: for the `width`/`height`
        // properties (unlike `font-size`), 1em always resolves against the element's own
        // computed font-size, so this pins the box to exactly one "icon size" regardless
        // of which unit was picked. Without a fixed box the span shrink-wraps to its
        // child's rendered width — for a font icon that's the glyph's advance width, which
        // differs between the pre-load fallback glyph and the real icon once the (often
        // self-hosted, font-display:block/auto) icon font swaps in, shifting the label
        // next to it; flex-centering keeps both font-icon and img/svg children stable
        // inside the same fixed box.
        $icon_wrap = sprintf(
            '<span class="wpbean-me-auto-icon" style="display:inline-flex;align-items:center;justify-content:center;flex:none;width:1em;height:1em;font-size:%1$s%2$s;line-height:1;vertical-align:%3$s;" aria-hidden="true">%4$s</span>',
            esc_attr($size),
            esc_attr($size_unit),
            esc_attr($valign),
            $icon_html
        );

        if ($hide_label) {
            return $icon_wrap . '<span class="screen-reader-text">' . $label_html . '</span>';
        }

        $label_wrap = '<span class="wpbean-me-auto-icon-label">' . $label_html . '</span>';

        $content = 'after' === $position
            ? $label_wrap . $icon_wrap
            : $icon_wrap . $label_wrap;

        return sprintf(
            '<span class="wpbean-me-auto-icon-group" style="display:inline-flex;align-items:center;gap:%1$s%2$s;">%3$s</span>',
            esc_attr($gap),
            esc_attr($gap_unit),
            $content
        );
    }
}

if (! function_exists('wpbean_me_get_child_categories')) {
    /**
     * Expands a comma-separated (or array) list of term IDs to include all of
     * their descendant term IDs for the given taxonomy.
     *
     * @param string|array $cat_ids  Comma-separated term IDs, or an array of term IDs.
     * @param string       $taxonomy Taxonomy name.
     * @return string|array Same shape as $cat_ids (string in, string out; array in, array out).
     */
    function wpbean_me_get_child_categories($cat_ids, string $taxonomy)
    {
        $ids = is_array($cat_ids)
            ? $cat_ids
            : array_filter(array_map('trim', explode(',', (string) $cat_ids)));

        $all_ids = array_map('intval', $ids);

        foreach ($all_ids as $term_id) {
            $children = get_term_children($term_id, $taxonomy);
            if (! is_wp_error($children)) {
                $all_ids = array_merge($all_ids, array_map('intval', $children));
            }
        }

        $all_ids = array_values(array_unique($all_ids));

        return is_array($cat_ids) ? $all_ids : implode(',', $all_ids);
    }
}

if (! function_exists('wpbean_me_get_term_parents_list')) {
    /**
     * Builds the "active category parents" breadcrumb trail as accordion <li> markup
     * (cat-item / wpb-wmca-current-cat-parent classes, optional back-icon span) so it can
     * be merged into the same <ul> as the rest of the accordion's category items.
     */
    function wpbean_me_get_term_parents_list(int $term_id, string $taxonomy, array $args = []): string
    {
        $term = get_term($term_id, $taxonomy);

        if (is_wp_error($term) || ! $term) {
            return '';
        }

        $defaults = array(
            'format'    => 'name',
            'separator' => '',
            'link'      => true,
            'inclusive' => true,
            'back_icon' => false,
        );
        $args = wp_parse_args($args, $defaults);

        $link      = wp_validate_boolean($args['link']);
        $inclusive = wp_validate_boolean($args['inclusive']);
        // A single inline SVG (no icon-font dependency) — accordion.scss mirrors it
        // for RTL via `transform: scaleX(-1)`, and flexbox row reversal on the <a>
        // already repositions it to the correct side, so no is_rtl() branching is needed here.
        $back_icon = $args['back_icon']
            ? '<span class="wpb-back-to-parent-item" aria-hidden="true"><svg xmlns="http://www.w3.org/2000/svg" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="15 18 9 12 15 6"></polyline></svg></span>'
            : '';

        $parents = get_ancestors($term->term_id, $taxonomy, 'taxonomy');

        if ($inclusive) {
            array_unshift($parents, $term->term_id);
        }

        $queried_object  = get_queried_object();
        $current_term_id = ($queried_object instanceof WP_Term) ? $queried_object->term_id : 0;

        $list = '';

        foreach (array_reverse($parents) as $parent_id) {
            $parent = get_term($parent_id, $taxonomy);

            if (is_wp_error($parent) || ! $parent) {
                continue;
            }

            $name           = ('slug' === $args['format']) ? $parent->slug : esc_attr($parent->name);
            $term_link      = esc_url(get_term_link($parent->term_id, $taxonomy));
            $item_back_icon = $back_icon;
            $term_classes   = array('cat-item', 'cat-item-' . $parent->term_id);

            if ($current_term_id === $parent->term_id) {
                $term_classes[] = 'current-cat';
                $item_back_icon = '';
            } else {
                $term_classes[] = 'wpb-wmca-current-cat-parent';
            }

            if ($link) {
                $list .= '<li class="' . esc_attr(implode(' ', $term_classes)) . '"><a href="' . $term_link . '">' . $item_back_icon . $name . '</a></li>' . $args['separator'];
            } else {
                $list .= $name . $args['separator'];
            }
        }

        return $list;
    }
}

if (! function_exists('wpbean_me_data_atts')) {
    /** Converts an associative array into an HTML data-attribute string. */
    function wpbean_me_data_atts(array $array): string
    {
        $output = [];
        foreach ($array as $key => $value) {
            if (isset($value) && $value !== '') {
                $output[] = 'data-' . $key . '="' . esc_attr($value) . '"';
            }
        }
        return implode(' ', $output);
    }
}

if (! function_exists('wpbean_me_is_current_template_override')) {
    /**
     * Whether a theme template override was written for this plugin's
     * template contract (it receives a `$config` array) rather than copied
     * from the legacy plugin (reads `$args['id']` / `$id` post meta and uses
     * WPB_WCMA_* walker classes). Filterable for unusual overrides.
     */
    function wpbean_me_is_current_template_override(string $template): bool
    {
        static $checked = [];

        if (! isset($checked[$template])) {
            $source = is_readable($template) ? (string) file_get_contents($template) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents

            $is_legacy = false === strpos($source, '$config')
                || false !== strpos($source, 'WPB_WCMA_')
                || false !== strpos($source, "get_post_meta(\$id, 'wpb_wmca_")
                || false !== strpos($source, "get_post_meta(\$args['id'], 'wpb_wmca_");

            $checked[$template] = (bool) apply_filters('wpbean_me_is_current_template_override', ! $is_legacy, $template);
        }

        return $checked[$template];
    }
}

if (! function_exists('wpbean_me_get_template')) {
    /**
     * Loads a template file, checking the active theme first.
     * Extracted variables from $args are available inside the template.
     */
    function wpbean_me_get_template(string $template_name, array $args = []): void
    {
        if (! empty($args)) {
            extract($args, EXTR_SKIP); // phpcs:ignore WordPress.PHP.DontExtract.extract_extract
        }

        $template = locate_template([WPBean_ME_PRO_THEME_DIR_PATH . $template_name]);

        // Themes may still hold overrides copied from the legacy WPB Accordion
        // Menu or Category plugin (same yourtheme/wpb-accordion-menu/ folder).
        // Those read legacy post meta and call walker classes that no longer
        // exist — a fatal error. Use the plugin's template for them instead.
        if ($template && ! wpbean_me_is_current_template_override($template)) {
            $template = '';
        }

        if (! $template) {
            $template = WPBean_ME_PRO_TEMPLATE_PATH . $template_name;
        }

        if (file_exists($template)) {
            include $template;
        }
    }
}

/**
 * Resolves an accordion's config from the new DB table, then by legacy CPT post ID,
 * then falls back to reading CPT post meta directly (pre-migration).
 *
 * @param  int   $id  The id attribute from the shortcode (new table ID or old CPT post ID).
 * @return array      { canonical_id: int, config: array (camelCase keys) }
 */
function wpbean_me_resolve_accordion(int $id): array
{
    $repo = new WPBean_ME_Accordions_Repository();

    $row = $repo->get($id);

    // Migrated legacy accordions keep their old post ID as row ID, so a
    // legacy shortcode normally resolves above. If that ID was already taken
    // when the accordion was migrated, it lives under another ID with
    // legacy_post_id set — prefer it over an empty placeholder row (e.g. the
    // seeded sample accordion) that never had a data source.
    if ($row && empty($row['legacy_post_id']) && empty($row['config']['dataSource'])) {
        $legacy_row = $repo->get_by_legacy_id($id);
        if ($legacy_row) {
            $row = $legacy_row;
        }
    }

    if (! $row) {
        $row = $repo->get_by_legacy_id($id);
    }

    if ($row) {
        return [
            'canonical_id' => (int) $row['id'],
            'config'       => is_array($row['config']) ? $row['config'] : [],
        ];
    }

    // Not migrated yet (the background migration is still running): build
    // the config on the fly from the legacy accordion's post meta.
    if ($id && WPBean_ME_CPT_Migration::CPT_SLUG === get_post_type($id)) {
        return [
            'canonical_id' => $id,
            'config'       => WPBean_ME_CPT_Migration::build_config($id),
        ];
    }

    return [
        'canonical_id' => $id,
        'config'       => [],
    ];
}

/**
 * Resolves the active skin, honouring the shortcode attribute, config, and ?skin= param.
 */
function wpbean_me_resolve_skin(array $config, string $shortcode_skin = ''): string
{
    if ($shortcode_skin !== '') {
        return $shortcode_skin;
    }
    $skin = $config['skin'] ?? 'dark';
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    return isset($_GET['skin']) ? sanitize_text_field(wp_unslash($_GET['skin'])) : $skin;
}

/**
 * Renders the admin "Edit Accordion" link shared by all accordion templates.
 * Uses the new plugin's accordion editor URL.
 *
 * @param int    $canonical_id New table row ID (from wpbean_me_resolve_accordion).
 * @param string $textdomain   Unused; kept so theme template overrides that still pass it keep working.
 */
function wpbean_me_accordion_edit_link(int $canonical_id, string $textdomain = 'wpb-accordion-menu-or-category'): void
{
    if (wpbean_me_get_option('wpbean_me_show_edit_shortcode') !== '1' || ! current_user_can('manage_options')) {
        return;
    }
    if (! apply_filters('wpbean_me_show_accordion_edit_link', true, $canonical_id)) {
        return;
    }
    printf(
        '<a class="wpb-wcma-edit-shortcode-link" href="%s">%s</a>',
        esc_url(admin_url('admin.php?page=wpb-accordion&id=' . absint($canonical_id))),
        esc_html__('Edit Accordion', 'wpb-accordion-menu-or-category')
    );
}

// ─────────────────────────────────────────────────────────────────────────────

/**
 * Returns the plugin's settings option, or a specific key within it.
 *
 * @param string|null $key     Dot-notation key, e.g. 'general.enable_feature'. Null returns full array.
 * @param mixed       $default Fallback when the key is missing.
 * @return mixed
 */
function wpbean_me_get_setting($key = null, $default = null)
{
    $settings = get_option('wpbean_me_settings', []);

    if ($key === null) {
        return $settings;
    }

    $parts = explode('.', $key);
    $value = $settings;

    foreach ($parts as $part) {
        if (! is_array($value) || ! array_key_exists($part, $value)) {
            return $default;
        }
        $value = $value[$part];
    }

    return $value;
}

/**
 * Returns true when the plugin is running its Pro/premium build.
 *
 * @return bool
 */
function wpbean_me_is_pro()
{
    return function_exists('wpbean_me_fs') && wpbean_me_fs()->can_use_premium_code();
}

/**
 * Returns the full URL to a plugin asset file.
 *
 * @param string $relative_path Path relative to the plugin's /assets directory, e.g. 'css/style.css'.
 * @return string
 */
function wpbean_me_asset_url($relative_path)
{
    return WPBean_ME_ASSETS . '/' . ltrim($relative_path, '/');
}

/**
 * Sanitizes and returns a value from $_POST by key.
 *
 * @param string $key     The $_POST key to retrieve.
 * @param string $type    Sanitization type: 'text' | 'textarea' | 'email' | 'int' | 'url' | 'key'.
 * @param mixed  $default Fallback when the key is absent.
 * @return mixed
 */
/**
 * Returns the full indicator icon HTML (span + inline SVG) for the given slug.
 * The value is used directly as caretHtml in the navgoco initialisation.
 * Icons with 'rotate' type rotate 90° when the submenu is open.
 * Icons with 'toggle' type rotate 45° (plus → ×) when the submenu is open.
 * Icons with 'flip' type rotate 180° when the submenu is open.
 *
 * @param string $slug  One of the supported icon keys; falls back to 'chevron'.
 * @return string  Safe HTML — svg uses only presentational attributes.
 */
function wpbean_me_get_indicator_icon_html(string $slug = 'chevron'): string
{
    $icons = array(
        'chevron' => array(
            'type' => 'rotate',
            'svg'  => '<svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="9 18 15 12 9 6"></polyline></svg>',
        ),
        'chevron-down' => array(
            'type' => 'flip',
            'svg'  => '<svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="6 9 12 15 18 9"></polyline></svg>',
        ),
        'caret' => array(
            'type' => 'rotate',
            'svg'  => '<svg xmlns="http://www.w3.org/2000/svg" width="12" height="12" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M8 5l8 7-8 7V5z"/></svg>',
        ),
        'arrow' => array(
            'type' => 'rotate',
            'svg'  => '<svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="5" y1="12" x2="19" y2="12"></line><polyline points="12 5 19 12 12 19"></polyline></svg>',
        ),
        'plus' => array(
            'type' => 'toggle',
            'svg'  => '<svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="12" y1="5" x2="12" y2="19"></line><line x1="5" y1="12" x2="19" y2="12"></line></svg>',
        ),
        'plus-bold' => array(
            'type' => 'toggle',
            'svg'  => '<svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="12" y1="4" x2="12" y2="20"></line><line x1="4" y1="12" x2="20" y2="12"></line></svg>',
        ),
        'plus-circle' => array(
            'type' => 'toggle',
            'svg'  => '<svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"></circle><line x1="12" y1="8" x2="12" y2="16"></line><line x1="8" y1="12" x2="16" y2="12"></line></svg>',
        ),
        'plus-square' => array(
            'type' => 'toggle',
            'svg'  => '<svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="2" ry="2"></rect><line x1="12" y1="8" x2="12" y2="16"></line><line x1="8" y1="12" x2="16" y2="12"></line></svg>',
        ),
    );

    $icon = isset($icons[$slug]) ? $icons[$slug] : $icons['chevron'];
    return '<span class="wpb-submenu-indicator-icon wpb-icon-type-' . esc_attr($icon['type']) . '">' . $icon['svg'] . '</span>';
}

/**
 * Returns the full expand-button icon HTML (span + inline SVG) for the given
 * slug, used by the "Control Accordion Max Height" show-more/show-less button.
 * All icons point downward at rest; accordion.css rotates the wrapping span
 * 180° when the button is in its expanded state, so any slug here works with
 * that single CSS rule without extra per-icon "type" bookkeeping.
 *
 * @param string $slug  One of the supported icon keys; falls back to 'chevron'.
 * @return string  Safe HTML — svg uses only presentational attributes.
 */
function wpbean_me_get_expand_icon_html(string $slug = 'chevron'): string
{
    $icons = array(
        'chevron' => '<svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="6 9 12 15 18 9"></polyline></svg>',
        'double-chevron' => '<svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="7 6 12 11 17 6"></polyline><polyline points="7 13 12 18 17 13"></polyline></svg>',
        'caret' => '<svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M6 9l6 7 6-7H6z"></path></svg>',
        'circle-chevron' => '<svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"></circle><polyline points="8 10 12 14 16 10"></polyline></svg>',
        'arrow' => '<svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="12" y1="5" x2="12" y2="19"></line><polyline points="6 13 12 19 18 13"></polyline></svg>',
    );

    $svg = isset($icons[$slug]) ? $icons[$slug] : $icons['chevron'];
    return '<span class="wpb-wmca-expand-full-height-icon">' . $svg . '</span>';
}

/**
 * Builds a `style="--wpbm-x:v;--wpbm-y:v;"` attribute from a map of CSS custom
 * property names (without the `--wpbm-` prefix) to values. Empty/null/false
 * values are skipped so accordion.scss's var(--wpbm-x, fallback) keeps using
 * its built-in skin default. Shared by the accordion wrapper and the
 * off-canvas shortcode so both the frontend and the admin live preview (which
 * renders through the same PHP + accordion.css) stay in sync automatically.
 *
 * @param array $vars  Map of unprefixed custom-property name => value.
 * @param array $extra Raw CSS declarations to prepend (e.g. ['display:none']).
 * @return string Empty string, or a leading-space-prefixed style="" attribute.
 */
function wpbean_me_css_vars_style(array $vars, array $extra = array()): string
{
    $declarations = $extra;

    foreach ($vars as $name => $value) {
        if ($value === null || $value === '' || $value === false) {
            continue;
        }
        $declarations[] = '--wpbm-' . $name . ':' . $value;
    }

    if (empty($declarations)) {
        return '';
    }

    return ' style="' . esc_attr(implode(';', $declarations)) . '"';
}

/**
 * Builds the class attribute value for a hamburger `<button>` — shared by the
 * accordion_top button and the standalone [wpbean_me_hamburger_button]
 * shortcode so both stay in sync. The alignment class only applies to the
 * icon_only label style; icon_text buttons already stretch full width via
 * accordion.scss's `justify-content: space-between`, so left/right alignment
 * has no visual meaning there.
 *
 * @param string $btn_type  'icon_only' or 'icon_text'.
 * @param string $btn_align 'left' or 'right'.
 * @return string Space-separated class list (unescaped).
 */
function wpbean_me_hamburger_btn_classes(string $btn_type, string $btn_align = 'left'): string
{
    $classes = array('wpb-wmca-hamburger-button', 'wpb-wmca-hamburger-button-type-' . $btn_type);

    if ('icon_only' === $btn_type && 'right' === $btn_align) {
        $classes[] = 'wpb-wmca-hamburger-button-align-right';
    }

    return implode(' ', $classes);
}

/**
 * Converts a {top,right,bottom,left,unit} box-model config field (as saved by
 * the spacing/margin customizer fields) into a CSS shorthand value string,
 * e.g. "10px 15px 10px 15px", or '' when every side is empty.
 *
 * @param mixed $box
 * @return string
 */
function wpbean_me_css_box_value($box): string
{
    if (! is_array($box)) {
        return '';
    }

    $unit      = $box['unit'] ?? 'px';
    $sides     = array('top', 'right', 'bottom', 'left');
    $has_value = false;
    $values    = array();

    foreach ($sides as $side) {
        $value = $box[$side] ?? '';
        if ('' === $value) {
            $values[] = '0';
            continue;
        }
        $has_value = true;
        $values[]  = $value . $unit;
    }

    return $has_value ? implode(' ', $values) : '';
}

/**
 * Converts a {width, unit} config field into a CSS length string, or '' when empty.
 *
 * Also accepts a plain scalar for backward compatibility with pre-5.1 configs
 * (typography fields used to store a bare number, px implied) — treated the
 * same way the old `! empty($value) ? $value . 'px' : ''` checks did, so
 * accordions saved before the unit selector existed keep rendering unchanged.
 *
 * @param mixed $field
 * @return string
 */
function wpbean_me_css_length_value($field): string
{
    if (is_array($field)) {
        if (! isset($field['width']) || '' === $field['width']) {
            return '';
        }

        return $field['width'] . ($field['unit'] ?? 'px');
    }

    if (empty($field)) {
        return '';
    }

    return $field . 'px';
}

function wpbean_me_get_post_var($key, $type = 'text', $default = null)
{
    if (! isset($_POST[$key])) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
        return $default;
    }

    // Sanitized per $type below; callers verify the nonce before reading.
    $raw = wp_unslash($_POST[$key]); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

    switch ($type) {
        case 'textarea':
            return sanitize_textarea_field($raw);
        case 'email':
            return sanitize_email($raw);
        case 'int':
            return (int) $raw;
        case 'url':
            return esc_url_raw($raw);
        case 'key':
            return sanitize_key($raw);
        default:
            return sanitize_text_field($raw);
    }
}

/**
 * Whether WooCommerce is active. The Menu Cart feature has a hard runtime
 * dependency on it (mirrors how Categories Icon depends on Menu Icons — see
 * WPBean_ME_Categories_Icon_Dependency_Notice) since there's no cart to read
 * without it.
 *
 * @return bool
 */
function wpbean_me_is_woocommerce_active(): bool
{
    return class_exists('WooCommerce');
}

/**
 * Returns the full cart icon HTML (span + inline SVG) for the given slug,
 * used by the Menu Cart feature's frontend badge. Paths are copied verbatim
 * from the matching lucide-react icon (see IconPicker's CART_ICONS in
 * MenuCartSettingsModal.jsx) so the admin picker preview and the real
 * frontend icon are pixel-identical.
 *
 * @param string $slug One of the supported icon keys; falls back to 'cart'.
 * @return string
 */
function wpbean_me_get_cart_icon_html(string $slug = 'cart'): string
{
    $icons = array(
        'cart' => '<svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="8" cy="21" r="1"></circle><circle cx="19" cy="21" r="1"></circle><path d="M2.05 2.05h2l2.66 12.42a2 2 0 0 0 2 1.58h9.78a2 2 0 0 0 1.95-1.57l1.65-7.43H5.12"></path></svg>',
        'bag' => '<svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M16 10a4 4 0 0 1-8 0"></path><path d="M3.103 6.034h17.794"></path><path d="M3.4 5.467a2 2 0 0 0-.4 1.2V20a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6.667a2 2 0 0 0-.4-1.2l-2-2.667A2 2 0 0 0 17 2H7a2 2 0 0 0-1.6.8z"></path></svg>',
        'basket' => '<svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m15 11-1 9"></path><path d="m19 11-4-7"></path><path d="M2 11h20"></path><path d="m3.5 11 1.6 7.4a2 2 0 0 0 2 1.6h9.8a2 2 0 0 0 2-1.6l1.7-7.4"></path><path d="M4.5 15.5h15"></path><path d="m5 11 4-7"></path><path d="m9 11 1 9"></path></svg>',
        'package' => '<svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M11 21.73a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73z"></path><path d="M12 22V12"></path><polyline points="3.29 7 12 12 20.71 7"></polyline><path d="m7.5 4.27 9 5.15"></path></svg>',
    );

    $svg = isset($icons[$slug]) ? $icons[$slug] : $icons['cart'];
    return '<span class="wpbean-me-cart-icon">' . $svg . '</span>';
}

/**
 * Darkens a `#rrggbb`/`#rgb` hex color by a percentage, for deriving a
 * hover/focus shade from a single admin-picked "primary color" (e.g. the
 * Menu Cart flyout's Pro `primary_color` setting) without asking for a
 * second color field. Scales each RGB channel toward black rather than
 * blending with a fixed dark color, so the result stays recognizably the
 * same hue at any brightness.
 *
 * @param string $hex     `#rrggbb` or `#rgb`. Invalid input is returned unchanged.
 * @param float  $percent 0–1 fraction to darken by. Default 0.15 (15% darker).
 * @return string `#rrggbb`, or the original string if it isn't a valid hex color.
 */
function wpbean_me_darken_hex_color(string $hex, float $percent = 0.15): string
{
    $stripped = ltrim($hex, '#');

    if (3 === strlen($stripped)) {
        $stripped = $stripped[0] . $stripped[0] . $stripped[1] . $stripped[1] . $stripped[2] . $stripped[2];
    }

    if (! preg_match('/^[0-9a-fA-F]{6}$/', $stripped)) {
        return $hex;
    }

    $percent = max(0, min(1, $percent));
    $channels = str_split($stripped, 2);

    $rgb = array_map(
        function ($channel) use ($percent) {
            $value = (int) round(hexdec($channel) * (1 - $percent));
            return str_pad(dechex(max(0, min(255, $value))), 2, '0', STR_PAD_LEFT);
        },
        $channels
    );

    return '#' . implode('', $rgb);
}
