<?php
defined('ABSPATH') || exit;

/**
 * REST controller for the Login Logout Menu feature's own settings — the
 * Pro-only login/logout redirect pages, account/profile page override, and
 * per-item-type additional CSS classes. Exposed via a small modal on the
 * Plugin Settings screen's "Login Logout Menu" card (see
 * LoginLogoutSettingsModal.jsx) rather than a full settings page, the same
 * shape as WPBean_ME_REST_Menu_Cart_Settings_Controller.
 */
class WPBean_ME_REST_Login_Logout_Settings_Controller extends WP_REST_Controller
{
    protected $namespace = 'wpbean-menu-extender/v1';
    protected $rest_base = 'login-logout-settings';

    private const OPTION_KEY = 'wpbean_me_login_logout_settings';

    /**
     * Every setting this controller exposes is Pro-only — the free tier's
     * behaviour (add items to a menu, sensible URL/redirect defaults) needs
     * no configuration at all. Enforced here (reset to default below) in
     * addition to the modal UI disabling them, since the REST route can be
     * hit directly.
     */
    private const PRO_ONLY_KEYS = [
        'login_redirect_page',
        'logout_redirect_page',
        'account_page',
        'class_login',
        'class_logout',
        'class_toggle',
        'class_register',
        'class_profile',
    ];

    private const DEFAULTS = [
        'login_redirect_page'  => 0,
        'logout_redirect_page' => 0,
        'account_page'         => 0,
        'class_login'          => '',
        'class_logout'         => '',
        'class_toggle'         => '',
        'class_register'       => '',
        'class_profile'        => '',
    ];

    public function register_routes()
    {
        register_rest_route($this->namespace, '/' . $this->rest_base, [
            [
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => [$this, 'get_settings'],
                'permission_callback' => [$this, 'permissions_check'],
            ],
            [
                'methods'             => WP_REST_Server::EDITABLE,
                'callback'            => [$this, 'update_settings'],
                'permission_callback' => [$this, 'permissions_check'],
            ],
        ]);
    }

    public function permissions_check()
    {
        return current_user_can('manage_options');
    }

    public function get_settings()
    {
        return rest_ensure_response(self::get_settings_option());
    }

    /**
     * Returns the saved Login Logout Menu settings merged with defaults.
     * Used by WPBean_ME_Login_Logout_Auto_Render so the frontend resolver
     * and this REST controller share one definition of the settings shape.
     */
    public static function get_settings_option(): array
    {
        $saved = get_option(self::OPTION_KEY, []);
        return wp_parse_args(is_array($saved) ? $saved : [], self::DEFAULTS);
    }

    public function update_settings(WP_REST_Request $request)
    {
        $body = $request->get_json_params();

        if (! is_array($body)) {
            return new WP_Error(
                'invalid_data',
                __('Invalid settings data.', 'wpb-accordion-menu-or-category'),
                ['status' => 400]
            );
        }

        update_option(self::OPTION_KEY, $this->sanitize($body), false);

        return $this->get_settings();
    }

    /**
     * Sanitizes every field, then — for a free/non-trial licence — resets
     * every Pro-only key back to its default so a direct REST call can't
     * persist Pro behaviour on a free site.
     */
    private function sanitize(array $body): array
    {
        $out = self::DEFAULTS;

        $out['login_redirect_page']  = isset($body['login_redirect_page']) ? absint($body['login_redirect_page']) : 0;
        $out['logout_redirect_page'] = isset($body['logout_redirect_page']) ? absint($body['logout_redirect_page']) : 0;
        $out['account_page']         = isset($body['account_page']) ? absint($body['account_page']) : 0;

        foreach (['class_login', 'class_logout', 'class_toggle', 'class_register', 'class_profile'] as $key) {
            $out[$key] = isset($body[$key]) ? sanitize_text_field($body[$key]) : '';
        }

        if (! wpbean_me_is_pro()) {
            foreach (self::PRO_ONLY_KEYS as $key) {
                $out[$key] = self::DEFAULTS[$key];
            }
        }

        return $out;
    }
}
