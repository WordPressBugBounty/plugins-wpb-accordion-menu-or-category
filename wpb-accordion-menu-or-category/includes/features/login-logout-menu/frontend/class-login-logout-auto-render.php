<?php

if (! defined('ABSPATH')) {
    exit;
}

/**
 * Owns the `wp_nav_menu_objects` filter (the same hook
 * WPBean_ME_Conditional_Menu_Item_Resolver uses) — runs once per
 * wp_nav_menu() call, after items are fetched/sorted but before the walker
 * renders them. For every item tagged by
 * WPBean_ME_Login_Logout_Nav_Menu_Meta_Box (identified via that class's
 * META_KEY post meta), this rewrites the item's URL/label for the current
 * visitor's login state and removes it outright when it doesn't apply
 * (e.g. hides "Log In" from a logged-in visitor).
 */
class WPBean_ME_Login_Logout_Auto_Render
{
    public function __construct()
    {
        add_filter('wp_nav_menu_objects', [$this, 'filter_items']);
    }

    public function filter_items($items)
    {
        if (empty($items)) {
            return $items;
        }

        $settings    = WPBean_ME_REST_Login_Logout_Settings_Controller::get_settings_option();
        $logged_in   = is_user_logged_in();
        $current_url = $this->current_url();

        $kept = [];

        foreach ($items as $item) {
            $type = get_post_meta($item->ID, WPBean_ME_Login_Logout_Nav_Menu_Meta_Box::META_KEY, true);

            if (! $type || ! in_array($type, WPBean_ME_Login_Logout_Nav_Menu_Meta_Box::TYPES, true)) {
                $kept[] = $item;
                continue;
            }

            $resolved = $this->resolve($type, $item, $settings, $logged_in, $current_url);

            if (null !== $resolved) {
                $kept[] = $resolved;
            }
        }

        return $kept;
    }

    /**
     * Returns the item with its url/title (and any configured extra CSS
     * class) resolved for the current visitor, or null when the item
     * shouldn't be shown at all for the current login state.
     *
     * Only the `toggle` item ever has its title overwritten — it must
     * reflect the current state. Every other type keeps whatever label the
     * user typed in the menu editor, exactly like a normal Custom Link.
     */
    private function resolve(string $type, $item, array $settings, bool $logged_in, string $current_url)
    {
        switch ($type) {
            case 'login':
                if ($logged_in) {
                    return null;
                }
                $item->url = wp_login_url($this->redirect_url($settings['login_redirect_page'], $current_url));
                break;

            case 'logout':
                if (! $logged_in) {
                    return null;
                }
                $item->url = wp_logout_url($this->redirect_url($settings['logout_redirect_page'], $current_url));
                break;

            case 'toggle':
                if ($logged_in) {
                    $item->url   = wp_logout_url($this->redirect_url($settings['logout_redirect_page'], $current_url));
                    $item->title = __('Log Out', 'wpb-accordion-menu-or-category');
                } else {
                    $item->url   = wp_login_url($this->redirect_url($settings['login_redirect_page'], $current_url));
                    $item->title = __('Log In', 'wpb-accordion-menu-or-category');
                }
                break;

            case 'register':
                if ($logged_in || (! get_option('users_can_register') && ! is_multisite())) {
                    return null;
                }
                $item->url = wp_registration_url();
                break;

            case 'profile':
                if (! $logged_in) {
                    return null;
                }
                $item->url = self::resolve_account_url((int) $settings['account_page']);
                break;

            default:
                return $item;
        }

        $extra_class = trim((string) ($settings['class_' . $type] ?? ''));
        if ('' !== $extra_class) {
            $item->classes = array_merge((array) $item->classes, preg_split('/\s+/', $extra_class));
        }

        return $item;
    }

    private function redirect_url(int $page_id, string $current_url): string
    {
        if ($page_id > 0) {
            $permalink = get_permalink($page_id);
            if ($permalink) {
                return $permalink;
            }
        }

        return $current_url;
    }

    /**
     * Resolves the Profile link's destination: the configured Pro
     * `account_page` if set, else the WooCommerce My Account page when
     * WooCommerce is active (mirrors wpbean_me_is_woocommerce_active() in
     * includes/functions.php), else wp-admin's own profile screen — the
     * only frontend-reachable profile editor WordPress core ships with.
     *
     * Also used by WPBean_ME_Login_Logout_Nav_Menu_Meta_Box as the initial
     * fallback URL saved on a new "Profile" menu item.
     */
    public static function resolve_account_url(int $account_page_id = 0): string
    {
        if ($account_page_id > 0) {
            $permalink = get_permalink($account_page_id);
            if ($permalink) {
                return $permalink;
            }
        }

        if (wpbean_me_is_woocommerce_active() && function_exists('wc_get_page_id')) {
            $wc_page_id = (int) wc_get_page_id('myaccount');
            if ($wc_page_id > 0) {
                $permalink = get_permalink($wc_page_id);
                if ($permalink) {
                    return $permalink;
                }
            }
        }

        return admin_url('profile.php');
    }

    private function current_url(): string
    {
        $host   = isset($_SERVER['HTTP_HOST']) ? sanitize_text_field(wp_unslash($_SERVER['HTTP_HOST'])) : '';
        $uri    = isset($_SERVER['REQUEST_URI']) ? sanitize_text_field(wp_unslash($_SERVER['REQUEST_URI'])) : '';
        $scheme = is_ssl() ? 'https://' : 'http://';

        return esc_url_raw($scheme . $host . $uri);
    }
}
