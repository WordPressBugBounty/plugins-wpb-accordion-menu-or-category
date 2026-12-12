<?php

if (! defined('ABSPATH')) {
    exit;
}

/**
 * REST API for Import Export Menu (namespace wpbean-menu-extender/v1, base
 * import-export). Every route requires edit_theme_options — the capability
 * Appearance > Menus itself requires — plus the standard wp_rest nonce.
 * Pro-only options are forced off server-side on a free licence.
 *
 *   GET    menus                     Menus + locations + last import + settings
 *   GET    export                    Export document for ?menu_ids[]=…
 *   POST   preview                   Upload a .json file → validated preview + token
 *   POST   import                    Apply a previewed file (token + per-menu plan)
 *   POST   undo                      Revert the last import/restore
 *   GET    backups                   List backups
 *   POST   backups                   Create a manual backup
 *   GET    backups/<id>              One backup's menus (for the restore picker)
 *   GET    backups/<id>/download     Backup as an importable export document
 *   POST   backups/<id>/restore      Restore some/all menus from a backup
 *   DELETE backups/<id>              Delete a backup
 *   POST   settings                  Backup settings
 */
class WPBean_ME_REST_Import_Export_Controller extends WP_REST_Controller
{
    protected $namespace = 'wpbean-menu-extender/v1';
    protected $rest_base = 'import-export';

    const TOKEN_TTL = HOUR_IN_SECONDS;

    public function register_routes()
    {
        $base = '/' . $this->rest_base;
        $perm = [$this, 'permissions_check'];
        $id   = ['id' => ['type' => 'integer', 'required' => true, 'sanitize_callback' => 'absint']];

        register_rest_route($this->namespace, $base . '/menus', [
            'methods'             => WP_REST_Server::READABLE,
            'callback'            => [$this, 'get_menus'],
            'permission_callback' => $perm,
        ]);

        register_rest_route($this->namespace, $base . '/export', [
            'methods'             => WP_REST_Server::READABLE,
            'callback'            => [$this, 'export'],
            'permission_callback' => $perm,
            'args'                => [
                'menu_ids'            => [
                    'type'     => 'array',
                    'items'    => ['type' => 'integer'],
                    'required' => true,
                ],
                'include_meta'        => ['type' => 'boolean', 'default' => true],
                'include_locations'   => ['type' => 'boolean', 'default' => true],
                'include_rules'       => ['type' => 'boolean', 'default' => false],
                'include_third_party' => ['type' => 'boolean', 'default' => false],
            ],
        ]);

        register_rest_route($this->namespace, $base . '/preview', [
            'methods'             => WP_REST_Server::CREATABLE,
            'callback'            => [$this, 'preview'],
            'permission_callback' => $perm,
        ]);

        register_rest_route($this->namespace, $base . '/import', [
            'methods'             => WP_REST_Server::CREATABLE,
            'callback'            => [$this, 'import'],
            'permission_callback' => $perm,
            'args'                => [
                'token'   => ['type' => 'string', 'required' => true, 'sanitize_callback' => 'sanitize_key'],
                'menus'   => ['type' => 'array', 'required' => true],
                'options' => ['type' => 'object', 'default' => []],
            ],
        ]);

        register_rest_route($this->namespace, $base . '/undo', [
            'methods'             => WP_REST_Server::CREATABLE,
            'callback'            => [$this, 'undo'],
            'permission_callback' => $perm,
        ]);

        register_rest_route($this->namespace, $base . '/backups', [
            [
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => [$this, 'list_backups'],
                'permission_callback' => $perm,
            ],
            [
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => [$this, 'create_backup'],
                'permission_callback' => $perm,
                'args'                => [
                    'label'    => ['type' => 'string', 'default' => '', 'sanitize_callback' => 'sanitize_text_field'],
                    'menu_ids' => ['type' => 'array', 'items' => ['type' => 'integer'], 'default' => []],
                ],
            ],
        ]);

        register_rest_route($this->namespace, $base . '/backups/(?P<id>\d+)', [
            [
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => [$this, 'get_backup'],
                'permission_callback' => $perm,
                'args'                => $id,
            ],
            [
                'methods'             => WP_REST_Server::DELETABLE,
                'callback'            => [$this, 'delete_backup'],
                'permission_callback' => $perm,
                'args'                => $id,
            ],
        ]);

        register_rest_route($this->namespace, $base . '/backups/(?P<id>\d+)/download', [
            'methods'             => WP_REST_Server::READABLE,
            'callback'            => [$this, 'download_backup'],
            'permission_callback' => $perm,
            'args'                => $id,
        ]);

        register_rest_route($this->namespace, $base . '/backups/(?P<id>\d+)/restore', [
            'methods'             => WP_REST_Server::CREATABLE,
            'callback'            => [$this, 'restore_backup'],
            'permission_callback' => $perm,
            'args'                => $id + [
                'menu_ids'  => ['type' => 'array', 'items' => ['type' => 'integer'], 'default' => []],
                'locations' => ['type' => 'boolean', 'default' => true],
            ],
        ]);

        register_rest_route($this->namespace, $base . '/settings', [
            'methods'             => WP_REST_Server::CREATABLE,
            'callback'            => [$this, 'update_settings'],
            'permission_callback' => $perm,
            'args'                => [
                'retention'            => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50],
                'backup_before_delete' => ['type' => 'boolean'],
            ],
        ]);
    }

    public function permissions_check()
    {
        return current_user_can('edit_theme_options');
    }

    /* ------------------------------------------------------------------ */

    public function get_menus()
    {
        $registered = get_registered_nav_menus();
        $assigned   = get_nav_menu_locations();
        $menus      = [];

        foreach (wp_get_nav_menus() as $menu) {
            $locations = [];
            foreach ($assigned as $slug => $menu_id) {
                if ((int) $menu_id === (int) $menu->term_id && isset($registered[$slug])) {
                    $locations[] = ['slug' => $slug, 'label' => $registered[$slug]];
                }
            }

            $menus[] = [
                'id'        => (int) $menu->term_id,
                'name'      => $menu->name,
                'count'     => (int) $menu->count,
                'locations' => $locations,
                'edit_url'  => admin_url('nav-menus.php?action=edit&menu=' . (int) $menu->term_id),
            ];
        }

        $locations = [];
        foreach ($registered as $slug => $label) {
            $locations[] = ['value' => $slug, 'label' => $label];
        }

        return rest_ensure_response([
            'menus'               => $menus,
            'locations'           => $locations,
            'last_import'         => WPBean_ME_Menu_IE_Backups::get_last_import(),
            'settings'            => WPBean_ME_Menu_IE_Backups::get_settings(),
            'conditional_enabled' => class_exists('WPBean_ME_Conditional_Menus_Repository'),
            'max_file_size'       => $this->max_file_size(),
        ]);
    }

    public function export(WP_REST_Request $request)
    {
        $menu_ids = array_values(array_filter(array_map('absint', (array) $request->get_param('menu_ids'))));
        if (! $menu_ids) {
            return new WP_Error('no_menus', __('Select at least one menu to export.', 'wpb-accordion-menu-or-category'), ['status' => 400]);
        }

        $is_pro = wpbean_me_is_pro();
        $doc    = (new WPBean_ME_Menu_IE_Exporter())->export($menu_ids, [
            'meta'             => (bool) $request->get_param('include_meta'),
            'locations'        => (bool) $request->get_param('include_locations'),
            'rules'            => $is_pro && (bool) $request->get_param('include_rules'),
            'third_party_meta' => $is_pro && (bool) $request->get_param('include_third_party'),
        ]);

        if (! $doc['menus']) {
            return new WP_Error('no_menus', __('None of the selected menus exist anymore.', 'wpb-accordion-menu-or-category'), ['status' => 404]);
        }

        return rest_ensure_response([
            'filename' => WPBean_ME_Menu_IE_Exporter::filename(count($doc['menus']), $doc['menus'][0]['name']),
            'data'     => $doc,
        ]);
    }

    public function preview(WP_REST_Request $request)
    {
        $files = $request->get_file_params();
        $file  = $files['file'] ?? null;

        if (! is_array($file) || ! isset($file['tmp_name'], $file['name'], $file['size'], $file['error'])) {
            return new WP_Error('no_file', __('Please choose an export file to import.', 'wpb-accordion-menu-or-category'), ['status' => 400]);
        }
        if (UPLOAD_ERR_OK !== (int) $file['error'] || ! is_uploaded_file($file['tmp_name'])) {
            return new WP_Error('upload_failed', __('The file could not be uploaded. Please try again.', 'wpb-accordion-menu-or-category'), ['status' => 400]);
        }
        if ('json' !== strtolower(pathinfo(sanitize_file_name($file['name']), PATHINFO_EXTENSION))) {
            return new WP_Error('invalid_type', __('Please choose a .json export file.', 'wpb-accordion-menu-or-category'), ['status' => 400]);
        }
        if ((int) $file['size'] > $this->max_file_size()) {
            return new WP_Error('too_large', sprintf(
                /* translators: %s: maximum file size, e.g. "5 MB" */
                __('The file is too large. The maximum size is %s.', 'wpb-accordion-menu-or-category'),
                size_format($this->max_file_size())
            ), ['status' => 413]);
        }

        // Read straight from PHP's temporary upload — the file is never moved
        // into uploads/ or kept on disk.
        $json = file_get_contents($file['tmp_name']); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
        $json = is_string($json) ? preg_replace('/^\xEF\xBB\xBF/', '', $json) : '';
        $raw  = json_decode((string) $json, true, 64);

        if (null === $raw) {
            return new WP_Error('invalid_json', __('The file could not be read. Make sure it is an unmodified Menu Extender export.', 'wpb-accordion-menu-or-category'), ['status' => 400]);
        }

        $doc = WPBean_ME_Menu_IE_Importer::normalize($raw);
        if (is_wp_error($doc)) {
            return $doc;
        }

        $token = strtolower(wp_generate_password(24, false));
        set_transient($this->token_key($token), $doc, self::TOKEN_TTL);

        $preview          = (new WPBean_ME_Menu_IE_Importer())->preview($doc);
        $preview['token'] = $token;
        $preview['file']  = sanitize_file_name($file['name']);

        return rest_ensure_response($preview);
    }

    public function import(WP_REST_Request $request)
    {
        $token = (string) $request->get_param('token');
        $doc   = $token ? get_transient($this->token_key($token)) : false;

        if (! is_array($doc)) {
            return new WP_Error('expired', __('This upload has expired. Please choose the file again.', 'wpb-accordion-menu-or-category'), ['status' => 410]);
        }

        $plan = [];
        foreach ((array) $request->get_param('menus') as $entry) {
            if (! is_array($entry)) {
                continue;
            }
            $action = sanitize_key($entry['action'] ?? 'create');
            $plan[] = [
                'ref'       => absint($entry['ref'] ?? 0),
                'action'    => in_array($action, ['create', 'replace', 'skip'], true) ? $action : 'create',
                'target_id' => absint($entry['target_id'] ?? 0),
                'name'      => sanitize_text_field((string) ($entry['name'] ?? '')),
                'locations' => array_values(array_filter(array_map('sanitize_key', (array) ($entry['locations'] ?? [])))),
            ];
        }

        $plan = array_values(array_filter($plan, static function ($entry) {
            return 'skip' !== $entry['action'];
        }));

        if (! $plan) {
            return new WP_Error('nothing_selected', __('Select at least one menu to import.', 'wpb-accordion-menu-or-category'), ['status' => 400]);
        }

        $raw_options = (array) $request->get_param('options');
        $is_pro      = wpbean_me_is_pro();

        $options = [
            'missing'          => 'skip' === ($raw_options['missing'] ?? '') ? 'skip' : 'custom',
            'meta'             => ! isset($raw_options['meta']) || ! empty($raw_options['meta']),
            // Pro-only options.
            'images'           => $is_pro && 'download' === ($raw_options['images'] ?? '') ? 'download' : 'match',
            'rewrite'          => $is_pro && ! empty($raw_options['rewrite']),
            'url_from'         => esc_url_raw((string) ($raw_options['url_from'] ?? ''), ['http', 'https']),
            'url_to'           => esc_url_raw((string) ($raw_options['url_to'] ?? ''), ['http', 'https']),
            'third_party_meta' => $is_pro && ! empty($raw_options['third_party_meta']),
            'rules'            => $is_pro && ! empty($raw_options['rules']),
        ];

        $result = WPBean_ME_Menu_IE_Backups::run_import($doc, $plan, $options, __('Before import', 'wpb-accordion-menu-or-category'));

        delete_transient($this->token_key($token));

        return rest_ensure_response($result);
    }

    public function undo()
    {
        $result = WPBean_ME_Menu_IE_Backups::undo_last_import();
        return is_wp_error($result) ? $result : rest_ensure_response($result);
    }

    /* ------------------------------------------------------------------ */

    public function list_backups()
    {
        return rest_ensure_response([
            'backups'     => (new WPBean_ME_Menu_Backups_Repository())->list(),
            'settings'    => WPBean_ME_Menu_IE_Backups::get_settings(),
            'last_import' => WPBean_ME_Menu_IE_Backups::get_last_import(),
        ]);
    }

    public function create_backup(WP_REST_Request $request)
    {
        $menu_ids = array_values(array_filter(array_map('absint', (array) $request->get_param('menu_ids'))));
        if (! $menu_ids) {
            $menu_ids = wp_list_pluck(wp_get_nav_menus(), 'term_id');
        }
        if (! $menu_ids) {
            return new WP_Error('no_menus', __('There are no menus to back up yet.', 'wpb-accordion-menu-or-category'), ['status' => 400]);
        }

        $id = WPBean_ME_Menu_IE_Backups::snapshot($menu_ids, 'manual', (string) $request->get_param('label'));
        if (! $id) {
            return new WP_Error('backup_failed', __('The backup could not be saved.', 'wpb-accordion-menu-or-category'), ['status' => 500]);
        }

        return $this->list_backups();
    }

    public function get_backup(WP_REST_Request $request)
    {
        $backup = (new WPBean_ME_Menu_Backups_Repository())->get((int) $request['id']);
        if (! $backup) {
            return new WP_Error('not_found', __('That backup no longer exists.', 'wpb-accordion-menu-or-category'), ['status' => 404]);
        }

        $registered = get_registered_nav_menus();
        $menus      = [];
        foreach ((array) ($backup['data']['menus'] ?? []) as $menu) {
            $menu_id = absint($menu['id'] ?? 0);
            $exists  = $menu_id ? get_term($menu_id, 'nav_menu') : null;

            $menus[] = [
                'id'         => $menu_id,
                'name'       => sanitize_text_field((string) ($menu['name'] ?? '')),
                'item_count' => count((array) ($menu['items'] ?? [])),
                'exists'     => $exists && ! is_wp_error($exists),
                'locations'  => array_values(array_map(static function ($slug) use ($registered) {
                    $slug = sanitize_key($slug);
                    return $registered[$slug] ?? $slug;
                }, (array) ($menu['locations'] ?? []))),
            ];
        }

        unset($backup['data']);
        $backup['menus'] = $menus;

        return rest_ensure_response($backup);
    }

    public function download_backup(WP_REST_Request $request)
    {
        $backup = (new WPBean_ME_Menu_Backups_Repository())->get((int) $request['id']);
        if (! $backup) {
            return new WP_Error('not_found', __('That backup no longer exists.', 'wpb-accordion-menu-or-category'), ['status' => 404]);
        }

        $date = gmdate('Y-m-d', (int) strtotime($backup['created_at']));

        return rest_ensure_response([
            'filename' => sanitize_file_name(sanitize_title(get_bloginfo('name')) . '-menus-backup-' . $date . '.json'),
            'data'     => $backup['data'],
        ]);
    }

    public function restore_backup(WP_REST_Request $request)
    {
        $result = WPBean_ME_Menu_IE_Backups::restore(
            (int) $request['id'],
            (array) $request->get_param('menu_ids'),
            (bool) $request->get_param('locations')
        );

        return is_wp_error($result) ? $result : rest_ensure_response($result);
    }

    public function delete_backup(WP_REST_Request $request)
    {
        $id = (int) $request['id'];

        if (! (new WPBean_ME_Menu_Backups_Repository())->delete($id)) {
            return new WP_Error('not_found', __('That backup no longer exists.', 'wpb-accordion-menu-or-category'), ['status' => 404]);
        }

        // Undo depends on its pre-import backup.
        $last = WPBean_ME_Menu_IE_Backups::get_last_import();
        if ($last && $last['backup_id'] === $id) {
            delete_option(WPBean_ME_Menu_IE_Backups::LAST_IMPORT_OPTION);
        }

        return $this->list_backups();
    }

    public function update_settings(WP_REST_Request $request)
    {
        return rest_ensure_response(WPBean_ME_Menu_IE_Backups::update_settings((array) $request->get_json_params()));
    }

    /* ------------------------------------------------------------------ */

    private function token_key(string $token): string
    {
        return 'wpbean_me_ie_' . md5(get_current_user_id() . '|' . $token);
    }

    private function max_file_size(): int
    {
        /**
         * Filters the largest menu export file (in bytes) accepted for import.
         *
         * @param int $bytes Default 5 MB.
         */
        $limit = (int) apply_filters('wpbean_me_import_max_file_size', 5 * MB_IN_BYTES);

        return (int) min($limit, wp_max_upload_size());
    }
}
