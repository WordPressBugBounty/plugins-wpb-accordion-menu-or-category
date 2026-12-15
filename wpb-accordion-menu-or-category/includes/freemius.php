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
    /**
     * Sites upgrading from the legacy "WPB Accordion Menu or Category"
     * (free/Pro) plugins must keep working without any interaction: auto
     * updates run unattended, and while Freemius waits for an opt-in decision
     * it hides the plugin's admin pages ("Sorry, you are not allowed to access
     * this page") and shows the "Thank you for updating" screen. So skip the
     * opt-in silently on those sites (same as clicking "Skip" — the user can
     * still opt in later from the Plugins screen). Fresh installs still see
     * the normal opt-in.
     *
     * Runs once per site (marker option), before Freemius' admin_init
     * redirect to the opt-in page.
     */
    if ( !function_exists( 'wpbean_me_fs_maybe_skip_optin_for_legacy' ) ) {
        function wpbean_me_fs_maybe_skip_optin_for_legacy() {
            $marker = 'wpbean_me_fs_legacy_optin_skipped';
            if ( get_option( $marker ) ) {
                return;
            }
            $fs = wpbean_me_fs();
            // Already decided (opted in, skipped, or awaiting email confirmation).
            if ( $fs->is_registered() || $fs->is_anonymous() || $fs->is_pending_activation() ) {
                return;
            }
            include_once __DIR__ . '/legacy/class-legacy-plugins.php';
            if ( !class_exists( 'WPBean_ME_Legacy_Plugins' ) ) {
                return;
            }
            $is_legacy_upgrade = in_array( WPBean_ME_Legacy_Plugins::get_source(), ['pro', 'free'], true );
            if ( !$is_legacy_upgrade ) {
                // Leftover legacy accordions without the legacy options/meta.
                global $wpdb;
                $is_legacy_upgrade = (bool) $wpdb->get_var( 
                    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
                    "SELECT 1 FROM {$wpdb->posts} WHERE post_type = 'wpb_wmca_shortcodes' LIMIT 1"
                 );
            }
            if ( $is_legacy_upgrade ) {
                // true = every non-delegated site of a network activation.
                $fs->skip_connection( is_multisite() && $fs->is_network_active() );
            }
            update_option( $marker, ( $is_legacy_upgrade ? 'legacy' : 'fresh' ), true );
        }

        wpbean_me_fs_maybe_skip_optin_for_legacy();
    }
    // The wp.org listing still uses the plugin's original slug, so point
    // the "Support Forum" submenu there instead of the Freemius slug.
    wpbean_me_fs()->add_filter( 'support_forum_url', function () {
        return 'https://wordpress.org/support/plugin/wpb-accordion-menu-or-category/';
    } );
    // Signal that SDK was initiated.
    do_action( 'wpbean_me_fs_loaded' );
}