<?php
defined('ABSPATH') || exit;

/**
 * POST /wpbean-menu-extender/v1/system-status — regenerates the support report.
 *
 * POST rather than GET on purpose: page caches, CDNs and REST-cache plugins
 * never cache POST responses, so "Regenerate" always returns fresh data.
 * See WPBean_ME_System_Status for the admin-ajax fallback.
 */
class WPBean_ME_REST_System_Status_Controller extends WP_REST_Controller
{
    protected $namespace = 'wpbean-menu-extender/v1';
    protected $rest_base = 'system-status';

    public function register_routes()
    {
        register_rest_route($this->namespace, '/' . $this->rest_base, [
            [
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => [$this, 'get_report'],
                'permission_callback' => [$this, 'permissions_check'],
            ],
        ]);
    }

    public function permissions_check()
    {
        return current_user_can('manage_options');
    }

    public function get_report()
    {
        $response = rest_ensure_response(WPBean_ME_System_Status::get_report());
        foreach (wp_get_nocache_headers() as $name => $value) {
            if ($value) {
                $response->header($name, (string) $value);
            }
        }
        return $response;
    }
}
