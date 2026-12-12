<?php
defined('ABSPATH') || exit;

class WPBean_ME_REST_Settings_Controller extends WP_REST_Controller
{

    protected $namespace = 'wpbean-menu-extender/v1';
    protected $rest_base = 'accordions';
    private $repository;

    public function __construct()
    {
        $this->repository = new WPBean_ME_Accordions_Repository();
    }

    public function register_routes()
    {
        // ── Collection ────────────────────────────────────────────────────────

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

        // ── Single item ───────────────────────────────────────────────────────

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

        // ── Trash / Restore ───────────────────────────────────────────────────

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

        // ── Live preview ──────────────────────────────────────────────────────
        // Renders unsaved, in-progress config edits with the real frontend
        // template/walkers, for the admin editor's preview panel.

        register_rest_route($this->namespace, '/' . $this->rest_base . '/preview', [
            'methods'             => WP_REST_Server::CREATABLE,
            'callback'            => [$this, 'preview_item'],
            'permission_callback' => [$this, 'permissions_check'],
        ]);
    }

    public function permissions_check()
    {
        return current_user_can('manage_options');
    }

    /*--------------------------------------------------------------
    # Accordion CRUD
    --------------------------------------------------------------*/

    public function get_items($request)
    {
        $data = $this->repository->get_accordions([
            'page'     => $request['page']     ? absint($request['page'])     : 1,
            'per_page' => $request['per_page'] ? absint($request['per_page']) : 20,
            'search'   => sanitize_text_field($request['search'] ?? ''),
            'status'   => sanitize_key($request['status'] ?? ''),
        ]);

        $is_premium = wpbean_me_fs()->is_paying_or_trial();
        $data['free_tier_limit_reached'] = ! $is_premium && $this->repository->count_non_trash() >= 1;

        return rest_ensure_response($data);
    }

    public function get_item($request)
    {
        $accordion = $this->repository->get($request['id']);

        if (! $accordion) {
            return new WP_Error('not_found', __('Accordion not found.', 'wpb-accordion-menu-or-category'), ['status' => 404]);
        }

        return rest_ensure_response($accordion);
    }

    public function create_item($request)
    {
        if (! wpbean_me_fs()->is_paying_or_trial() && $this->repository->count_non_trash() >= 1) {
            return new WP_Error(
                'free_tier_limit',
                __('Free plan allows only 1 accordion. Please upgrade to Pro for unlimited accordions.', 'wpb-accordion-menu-or-category'),
                ['status' => 403]
            );
        }

        $id = $this->repository->create([
            'title'  => $request['title'],
            'status' => $request['status'],
            'config' => $request['config'],
        ]);

        return rest_ensure_response(['id' => $id]);
    }

    public function update_item($request)
    {
        $fields = [];

        if (isset($request['title']))  $fields['title']  = sanitize_text_field($request['title']);
        if (isset($request['status'])) $fields['status'] = sanitize_key($request['status']);
        if (isset($request['config'])) $fields['config'] = $request['config'];

        if (empty($fields)) {
            return new WP_Error('no_fields', __('No fields to update.', 'wpb-accordion-menu-or-category'), ['status' => 400]);
        }

        $this->repository->update($request['id'], $fields);

        return rest_ensure_response(['updated' => true]);
    }

    public function trash_item($request)
    {
        $accordion = $this->repository->get($request['id']);

        if (! $accordion) {
            return new WP_Error('not_found', __('Accordion not found.', 'wpb-accordion-menu-or-category'), ['status' => 404]);
        }

        if ($accordion['status'] === 'trash') {
            return rest_ensure_response(['trashed' => true]);
        }

        $this->repository->update($request['id'], ['status' => 'trash']);

        return rest_ensure_response(['trashed' => true]);
    }

    public function restore_item($request)
    {
        $accordion = $this->repository->get($request['id']);

        if (! $accordion) {
            return new WP_Error('not_found', __('Accordion not found.', 'wpb-accordion-menu-or-category'), ['status' => 404]);
        }

        if ($accordion['status'] !== 'trash') {
            return new WP_Error('not_trashed', __('Accordion is not in trash.', 'wpb-accordion-menu-or-category'), ['status' => 400]);
        }

        $this->repository->update($request['id'], ['status' => 'draft']);

        return rest_ensure_response(['restored' => true]);
    }

    public function delete_item($request)
    {
        $this->repository->delete($request['id']);

        return rest_ensure_response(['deleted' => true]);
    }

    /**
     * Renders the accordion markup for the given (possibly unsaved) config,
     * using the same PHP walkers/templates as the real shortcode. Powers the
     * admin editor's live preview panel.
     */
    public function preview_item(WP_REST_Request $request)
    {
        $config = $request->get_param('config');

        if (! is_array($config)) {
            return new WP_Error(
                'invalid_config',
                __('Invalid preview config.', 'wpb-accordion-menu-or-category'),
                ['status' => 400]
            );
        }

        $id = absint($request->get_param('id'));

        // The "Edit Accordion" link is pointless inside the editor's own preview.
        add_filter('wpbean_me_show_accordion_edit_link', '__return_false');

        $shortcode = new WPBean_ME_Accordions_ShortCode();
        $html      = $shortcode->render_accordion_markup($id, $config);

        // When Off-Canvas is enabled, preview the accordion the way it actually
        // appears on the frontend: closed behind a trigger button by default,
        // sliding open (with its darkened curtain) when that button is clicked.
        // accordion.js's initOffCanvas() wires the click purely off matching
        // data-id/class values, so the same click-to-open interaction works
        // unmodified inside the preview iframe.
        //
        // `offCanvasOpen` (preview-only, not a saved config field) lets the
        // editor re-render the panel already open — it tracks, client-side,
        // whether the user had the panel open in the iframe before a
        // structural setting change (e.g. header logo size) forced this fresh
        // re-render, so that state survives instead of resetting to closed.
        if (! empty($config['offCanvas'])) {
            $offcanvas  = new WPBean_ME_OffCanvas_ShortCode();
            $force_open = (bool) $request->get_param('offCanvasOpen');
            $html       = $offcanvas->render_offcanvas_trigger_button($id, $config, $force_open)
                . $offcanvas->render_offcanvas_panel($id, $config, $html, $force_open);
        }

        remove_filter('wpbean_me_show_accordion_edit_link', '__return_false');

        return rest_ensure_response(['html' => $html]);
    }
}
