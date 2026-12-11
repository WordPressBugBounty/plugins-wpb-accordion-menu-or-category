<?php

if ( !defined( 'ABSPATH' ) ) {
    exit;
}
/**
 * Freemius SDK.
 *
 * @since 1.0.0
 */
if ( !function_exists( 'wpbean_me_fs' ) ) {
    // Create a helper function for easy SDK access.
    function wpbean_me_fs() {
        global $wpbean_me_fs;
        if ( !isset( $wpbean_me_fs ) ) {
            // Include Freemius SDK.
            require_once dirname( __FILE__ ) . '/../vendor/freemius/start.php';
            $wpbean_me_fs = fs_dynamic_init( array(
                'id'               => '32873',
                'slug'             => 'wpbean-menu-extender',
                'premium_slug'     => 'wpbean-menu-extender-premium',
                'type'             => 'plugin',
                'public_key'       => 'pk_3ab4cda70b3eff4f31af3a0d871f9',
                'is_premium'       => false,
                'premium_suffix'   => 'Pro',
                'has_addons'       => false,
                'has_paid_plans'   => true,
                'is_org_compliant' => true,
                'trial'            => array(
                    'days'               => 14,
                    'is_require_payment' => false,
                ),
                'menu'             => array(
                    'slug'       => 'wpbean_menu_extender',
                    'first-path' => 'admin.php?page=wpbean_menu_extender',
                ),
                'is_live'          => true,
            ) );
        }
        return $wpbean_me_fs;
    }

    // Init Freemius.
    wpbean_me_fs();
    // The wp.org listing still uses the plugin's original slug, so point
    // the "Support Forum" submenu there instead of the Freemius slug.
    wpbean_me_fs()->add_filter( 'support_forum_url', function () {
        return 'https://wordpress.org/support/plugin/wpb-accordion-menu-or-category/';
    } );
    // Signal that SDK was initiated.
    do_action( 'wpbean_me_fs_loaded' );
}