<?php

defined('ABSPATH') || exit;

/**
 * Visually brands WPBean Menu Extender's meta boxes on Appearance > Menus
 * (Off-Canvas Buttons, Login Logout Menu, Bulk Custom Links, …) so users can
 * tell them apart from core's Pages / Posts / Custom Links boxes.
 *
 * Cross-feature and always on: it only styles boxes that are actually
 * registered (each feature registers its own box only when enabled), so the
 * ID list below can safely include boxes from disabled features.
 *
 * Core's do_accordion_sections() escapes the box title and applies no
 * per-box filterable class to the <li>, so the styling targets each box's
 * `#<id>` and the badge text is injected via a CSS custom property.
 */
class WPBean_ME_Nav_Menus_Branding
{
    const HANDLE = 'wpbean-me-nav-menus-branding';

    public static function init(): void
    {
        add_action('admin_enqueue_scripts', [__CLASS__, 'enqueue']);
    }

    /**
     * Meta box IDs (add_meta_box() first arg) owned by this plugin.
     * Third-party add-ons can append their own via the filter.
     */
    public static function box_ids(): array
    {
        $ids = [
            'wpbean-me-offcanvas-buttons',
            'login-logout-menu-link',
            'wpbean-me-bulk-custom-links',
        ];

        $ids = (array) apply_filters('wpbean_me_nav_menus_branded_boxes', $ids);

        return array_values(array_filter(array_map('sanitize_html_class', $ids)));
    }

    public static function enqueue($hook): void
    {
        if ('nav-menus.php' !== $hook) {
            return;
        }

        $ids = self::box_ids();
        if (!$ids) {
            return;
        }

        $css_file = WPBean_ME_PATH . '/includes/admin/assets/css/nav-menus-branding.css';
        wp_enqueue_style(
            self::HANDLE,
            WPBean_ME_URL . '/includes/admin/assets/css/nav-menus-branding.css',
            [],
            file_exists($css_file) ? (string) filemtime($css_file) : WPBean_ME_VERSION
        );

        // The stylesheet styles `.wpbean-me-branded-box`; map each box ID onto
        // that selector here so the CSS file never needs to know the IDs.
        $selector = static function (string $suffix) use ($ids): string {
            return implode(',', array_map(static function ($id) use ($suffix) {
                return '#nav-menu-meta li#' . $id . $suffix;
            }, $ids));
        };

        $badge = str_replace(['\\', '"', "\n", '<'], ['\\\\', '\\"', ' ', ''], __('Menu Extender', 'wpb-accordion-menu-or-category'));

        $inline  = ':root{--wpbean-me-badge-text:"' . $badge . '";}';
        $inline .= self::rules($selector);

        wp_add_inline_style(self::HANDLE, $inline);

        self::enqueue_header_button();
    }

    /**
     * Adds a "WPBean Menu Extender" button next to core's "Manage with Live
     * Preview" in the page heading, linking to the plugin's main admin page.
     * Core prints that heading with no hook, so a tiny inline script places it.
     */
    private static function enqueue_header_button(): void
    {
        if (!current_user_can('manage_options')) {
            return;
        }

        $data = [
            'url'   => admin_url('admin.php?page=wpbean_menu_extender'),
            'label' => __('WPBean Menu Extender', 'wpb-accordion-menu-or-category'),
        ];

        $handle = self::HANDLE . '-header';
        wp_register_script($handle, false, [], WPBean_ME_VERSION, true);
        wp_enqueue_script($handle);
        wp_add_inline_script($handle, 'window.wpbeanMeNavHeader=' . wp_json_encode($data) . ';' . <<<'JS'
(function(){var d=window.wpbeanMeNavHeader,w=document.querySelector('#wpbody-content .wrap');if(!d||!w||w.querySelector('.wpbean-me-nav-header-btn'))return;
var a=document.createElement('a');a.className='page-title-action wpbean-me-nav-header-btn';a.href=d.url;a.textContent=d.label;
var ref=w.querySelector('.page-title-action')||w.querySelector('.wp-heading-inline');if(!ref)return;ref.insertAdjacentElement('afterend',a);ref.insertAdjacentText('afterend',' ');})();
JS
        );
    }

    /**
     * Rules are generated against the real box IDs (specificity beats core's
     * `#nav-menu-meta .accordion-section-title` rules without !important).
     */
    private static function rules(callable $sel): string
    {
        return $sel('') . '{border-left:3px solid var(--wpbean-me-accent);}'
            . $sel(' .accordion-section-title') . '{background:var(--wpbean-me-accent-light);}'
            . $sel(' .accordion-section-title:hover') . ',' . $sel(' .accordion-section-title:focus-within') . '{background:var(--wpbean-me-accent-hover);}'
            . $sel(' .accordion-title') . '{display:flex;align-items:center;flex-wrap:wrap;gap:6px;padding-right:28px;}'
            . $sel(' .accordion-title::before') . '{content:"";flex:0 0 16px;width:16px;height:16px;background-color:var(--wpbean-me-accent);-webkit-mask:var(--wpbean-me-logo) center/contain no-repeat;mask:var(--wpbean-me-logo) center/contain no-repeat;}'
            . $sel(' .accordion-title::after') . '{content:var(--wpbean-me-badge-text);order:1;font-size:10px;font-weight:600;line-height:1;letter-spacing:.02em;text-transform:uppercase;color:var(--wpbean-me-accent-dark);background:#fff;border:1px solid var(--wpbean-me-accent-ring);border-radius:999px;padding:3px 7px;white-space:nowrap;}';
    }
}
