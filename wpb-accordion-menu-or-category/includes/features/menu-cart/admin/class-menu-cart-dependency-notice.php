<?php

if (! defined('ABSPATH')) {
    exit;
}

/**
 * Menu Cart has a hard runtime dependency on WooCommerce (see
 * WPBean_ME_Menu_Cart_Auto_Render's guard). This notice tells the admin why
 * enabling the feature isn't showing a cart on the frontend when WooCommerce
 * isn't active.
 */
class WPBean_ME_Menu_Cart_Dependency_Notice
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

        if (wpbean_me_is_woocommerce_active()) {
            return;
        }

        if (! WPBean_ME_Feature_Registry::is_enabled('menu_cart')) {
            return;
        }

        $screen = get_current_screen();
        if (! $screen || strpos($screen->id, 'wpbean_menu_extender') === false) {
            return;
        }

        printf(
            '<div class="notice notice-warning"><p>%s</p></div>',
            esc_html__('Menu Cart is enabled but requires WooCommerce to be installed and active — it will not appear on the frontend until then.', 'wpb-accordion-menu-or-category')
        );
    }
}
