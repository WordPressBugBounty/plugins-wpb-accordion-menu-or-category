<?php
defined('ABSPATH') || exit;

class WPBean_ME_REST_Conditional_Menus_Controller extends WP_REST_Controller
{

    protected $namespace = 'wpbean-menu-extender/v1';
    protected $rest_base = 'conditional-menus';

    /** @var WPBean_ME_Conditional_Menus_Repository */
    private $repository;

    public function __construct()
    {
        $this->repository = new WPBean_ME_Conditional_Menus_Repository();
    }

    public function register_routes()
    {
        register_rest_route($this->namespace, '/' . $this->rest_base, [
            [
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => [$this, 'get_items'],
                'permission_callback' => [$this, 'permissions_check'],
            ],
            [
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => [$this, 'create_item'],
                'permission_callback' => [$this, 'permissions_check'],
            ],
        ]);

        register_rest_route($this->namespace, '/' . $this->rest_base . '/(?P<id>\d+)', [
            [
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => [$this, 'get_item'],
                'permission_callback' => [$this, 'permissions_check'],
            ],
            [
                'methods'             => WP_REST_Server::EDITABLE,
                'callback'            => [$this, 'update_item'],
                'permission_callback' => [$this, 'permissions_check'],
            ],
            [
                'methods'             => WP_REST_Server::DELETABLE,
                'callback'            => [$this, 'delete_item'],
                'permission_callback' => [$this, 'permissions_check'],
            ],
        ]);

        register_rest_route($this->namespace, '/' . $this->rest_base . '/(?P<id>\d+)/trash', [
            'methods'             => WP_REST_Server::CREATABLE,
            'callback'            => [$this, 'trash_item'],
            'permission_callback' => [$this, 'permissions_check'],
        ]);

        register_rest_route($this->namespace, '/' . $this->rest_base . '/(?P<id>\d+)/restore', [
            'methods'             => WP_REST_Server::CREATABLE,
            'callback'            => [$this, 'restore_item'],
            'permission_callback' => [$this, 'permissions_check'],
        ]);
    }

    public function permissions_check()
    {
        return current_user_can('manage_options');
    }

    /*--------------------------------------------------------------
    # Conditional Menu CRUD
    --------------------------------------------------------------*/

    public function get_items($request)
    {
        $data = $this->repository->get_conditional_menus([
            'page'     => $request['page']     ? absint($request['page'])     : 1,
            'per_page' => $request['per_page'] ? absint($request['per_page']) : 20,
            'search'   => sanitize_text_field($request['search'] ?? ''),
            'status'   => sanitize_key($request['status'] ?? ''),
        ]);

        return rest_ensure_response($data);
    }

    public function get_item($request)
    {
        $rule = $this->repository->get($request['id']);

        if (! $rule) {
            return new WP_Error('not_found', __('Conditional menu not found.', 'wpb-accordion-menu-or-category'), ['status' => 404]);
        }

        return rest_ensure_response($rule);
    }

    public function create_item($request)
    {
        $fields = $this->sanitize_fields($request->get_json_params());

        if (is_wp_error($fields)) {
            return $fields;
        }

        $id = $this->repository->create($fields);

        return rest_ensure_response(['id' => $id]);
    }

    public function update_item($request)
    {
        $fields = $this->sanitize_fields($request->get_json_params(), true);

        if (is_wp_error($fields)) {
            return $fields;
        }

        if (empty($fields)) {
            return new WP_Error('no_fields', __('No fields to update.', 'wpb-accordion-menu-or-category'), ['status' => 400]);
        }

        $this->repository->update($request['id'], $fields);

        return rest_ensure_response(['updated' => true]);
    }

    public function trash_item($request)
    {
        $rule = $this->repository->get($request['id']);

        if (! $rule) {
            return new WP_Error('not_found', __('Conditional menu not found.', 'wpb-accordion-menu-or-category'), ['status' => 404]);
        }

        if ($rule['status'] !== 'trash') {
            $this->repository->update($request['id'], ['status' => 'trash']);
        }

        return rest_ensure_response(['trashed' => true]);
    }

    public function restore_item($request)
    {
        $rule = $this->repository->get($request['id']);

        if (! $rule) {
            return new WP_Error('not_found', __('Conditional menu not found.', 'wpb-accordion-menu-or-category'), ['status' => 404]);
        }

        if ($rule['status'] !== 'trash') {
            return new WP_Error('not_trashed', __('Conditional menu is not in trash.', 'wpb-accordion-menu-or-category'), ['status' => 400]);
        }

        $this->repository->update($request['id'], ['status' => 'draft']);

        return rest_ensure_response(['restored' => true]);
    }

    public function delete_item($request)
    {
        $this->repository->delete($request['id']);

        return rest_ensure_response(['deleted' => true]);
    }

    /*--------------------------------------------------------------
    # Sanitization
    --------------------------------------------------------------*/

    /**
     * Builds the field set to pass to the repository, validating
     * target_menu_id against real menus and each condition row's `type`
     * against the evaluator's known type list. `$partial` = true (update)
     * only includes keys actually present in the request body.
     *
     * @return array|WP_Error
     */
    private function sanitize_fields(?array $body, bool $partial = false)
    {
        $body   = $body ?? [];
        $fields = [];

        if (! $partial || array_key_exists('title', $body)) {
            $fields['title'] = sanitize_text_field($body['title'] ?? '');
        }

        if (! $partial || array_key_exists('status', $body)) {
            // Default 'publish', not 'draft': the only admin UI for this
            // feature (Manage Locations) saves every change live and has no
            // concept of drafts, so a rule created without an explicit
            // status here would otherwise be silently invisible to
            // WPBean_ME_Conditional_Menus_Repository::get_active_rules().
            $fields['status'] = sanitize_key($body['status'] ?? 'publish');
        }

        if (! $partial || array_key_exists('target_location', $body)) {
            $fields['target_location'] = sanitize_key($body['target_location'] ?? '');
        }

        if (! $partial || array_key_exists('target_menu_id', $body)) {
            $menu_id = absint($body['target_menu_id'] ?? 0);

            if ($menu_id && ! wp_get_nav_menu_object($menu_id)) {
                return new WP_Error(
                    'invalid_menu',
                    __('The selected menu no longer exists.', 'wpb-accordion-menu-or-category'),
                    ['status' => 400]
                );
            }

            $fields['target_menu_id'] = $menu_id;
        }

        if (! $partial || array_key_exists('match_type', $body)) {
            $match_type          = sanitize_key($body['match_type'] ?? 'all');
            $fields['match_type'] = in_array($match_type, ['all', 'any'], true) ? $match_type : 'all';
        }

        if (! $partial || array_key_exists('priority', $body)) {
            $fields['priority'] = absint($body['priority'] ?? 10);
        }

        if (! $partial || array_key_exists('config', $body)) {
            $fields['config'] = WPBean_ME_Conditional_Menu_Config_Sanitizer::sanitize($body['config'] ?? []);
        }

        return $fields;
    }
}
