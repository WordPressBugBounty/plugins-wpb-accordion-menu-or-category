<?php
defined('ABSPATH') || exit;

/**
 * Companion to the wp_nav_menu_args-based resolver, for themes/situations
 * that don't route a menu location through wp_nav_menu(). Delegates to
 * wp_nav_menu() itself, so the very same filter in
 * WPBean_ME_Conditional_Menu_Resolver applies transparently — no separate
 * evaluation path to keep in sync.
 */
class WPBean_ME_Conditional_Menu_Shortcode
{
    public function __construct()
    {
        add_shortcode('wpb_conditional_menu', [$this, 'render']);
    }

    public function render($atts)
    {
        $atts = shortcode_atts(
            [
                'location'        => '',
                'container'       => 'div',
                'container_class' => 'wpbean_me_conditional_menu',
                'menu_class'      => 'menu',
            ],
            $atts,
            'wpb_conditional_menu'
        );

        $location = sanitize_key($atts['location']);

        if ('' === $location || ! array_key_exists($location, get_registered_nav_menus())) {
            return '';
        }

        $html = wp_nav_menu([
            'theme_location'  => $location,
            'container'       => $atts['container'] !== '' ? sanitize_key($atts['container']) : false,
            'container_class' => sanitize_html_class($atts['container_class']),
            'menu_class'      => sanitize_html_class($atts['menu_class']),
            'echo'            => false,
            'fallback_cb'     => false,
        ]);

        return (string) $html;
    }
}
