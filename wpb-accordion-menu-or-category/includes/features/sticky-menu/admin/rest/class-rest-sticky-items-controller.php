<?php
defined('ABSPATH') || exit;

/**
 * REST controller for Sticky Menu & Sticky Elements items. Each item is a
 * single "pin this CSS selector to the viewport on scroll" rule; CRUD shape
 * mirrors WPBean_ME_REST_Settings_Controller (Accordion Menu), but the
 * per-item config sanitizer follows WPBean_ME_REST_Menu_Cart_Settings_Controller's
 * pattern: every field is typed/clamped, then PRO_ONLY_KEYS are reset to
 * their defaults whenever wpbean_me_is_pro() is false, so a direct REST call
 * can't persist Pro-only behaviour on a free site.
 */
class WPBean_ME_REST_Sticky_Items_Controller extends WP_REST_Controller
{

    protected $namespace = 'wpbean-menu-extender/v1';
    protected $rest_base = 'sticky-items';
    private $repository;

    /**
     * Config fields that only take effect on a paying/trial licence.
     */
    private const PRO_ONLY_KEYS = [
        'devices',
        'opacity',
        'scroll_range',
        'min_screen_width',
        'max_screen_width',
        'push_up_selector',
        'scroll_direction_reveal',
        'custom_class',
        'style',
        'condition_mode',
        'exclude',
    ];

    private const DEFAULTS = [
        // Free
        'target_selector'      => '',
        'position'              => 'top',
        'offset'                => 0,
        'check_admin_toolbar'   => true,
        'z_index'               => 9999,
        'effect'                => 'none',
        'effect_speed'          => 300,
        // Pro
        'devices'                 => ['small' => true, 'medium' => true, 'large' => true, 'xlarge' => true],
        'opacity'                 => 100,
        'scroll_range'            => ['start' => 0, 'end' => 100],
        'min_screen_width'        => '',
        'max_screen_width'        => '',
        'push_up_selector'        => '',
        'scroll_direction_reveal' => false,
        'custom_class'            => '',
        'style'                   => [
            'full_width' => false,
            'bg_color'   => '',
            'padding'    => ['top' => '', 'right' => '', 'bottom' => '', 'left' => '', 'unit' => 'px'],
            'text_align' => '',
            'box_shadow' => 'none',
        ],
        'condition_mode'          => 'exclude',
        'exclude'                 => ['pages' => [], 'posts' => [], 'categories' => [], 'tags' => [], 'post_types' => [], 'woocommerce_pages' => []],
    ];

    public function __construct()
    {
        $this->repository = new WPBean_ME_Sticky_Items_Repository();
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
    # CRUD
    --------------------------------------------------------------*/

    public function get_items($request)
    {
        $data = $this->repository->get_items([
            'page'     => $request['page']     ? absint($request['page'])     : 1,
            'per_page' => $request['per_page'] ? absint($request['per_page']) : 20,
            'search'   => sanitize_text_field($request['search'] ?? ''),
            'status'   => sanitize_key($request['status'] ?? ''),
        ]);

        return rest_ensure_response($data);
    }

    public function get_item($request)
    {
        $item = $this->repository->get($request['id']);

        if (! $item) {
            return new WP_Error('not_found', __('Sticky item not found.', 'wpb-accordion-menu-or-category'), ['status' => 404]);
        }

        return rest_ensure_response($item);
    }

    public function create_item($request)
    {
        $id = $this->repository->create([
            'title'  => $request['title'],
            'status' => $request['status'],
            'config' => $this->sanitize_config((array) $request['config']),
        ]);

        return rest_ensure_response(['id' => $id]);
    }

    public function update_item($request)
    {
        $fields = [];

        if (isset($request['title']))  $fields['title']  = sanitize_text_field($request['title']);
        if (isset($request['status'])) $fields['status'] = sanitize_key($request['status']);
        if (isset($request['config'])) $fields['config'] = $this->sanitize_config((array) $request['config']);

        if (empty($fields)) {
            return new WP_Error('no_fields', __('No fields to update.', 'wpb-accordion-menu-or-category'), ['status' => 400]);
        }

        $this->repository->update($request['id'], $fields);

        return rest_ensure_response(['updated' => true]);
    }

    public function trash_item($request)
    {
        $item = $this->repository->get($request['id']);

        if (! $item) {
            return new WP_Error('not_found', __('Sticky item not found.', 'wpb-accordion-menu-or-category'), ['status' => 404]);
        }

        $this->repository->update($request['id'], ['status' => 'trash']);

        return rest_ensure_response(['trashed' => true]);
    }

    public function restore_item($request)
    {
        $item = $this->repository->get($request['id']);

        if (! $item) {
            return new WP_Error('not_found', __('Sticky item not found.', 'wpb-accordion-menu-or-category'), ['status' => 404]);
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
    # Config sanitize — typed + Pro-field enforcement
    --------------------------------------------------------------*/

    private function sanitize_config(array $body): array
    {
        $out = self::DEFAULTS;

        $out['target_selector'] = isset($body['target_selector']) ? sanitize_text_field($body['target_selector']) : '';

        $position = isset($body['position']) ? sanitize_key($body['position']) : 'top';
        $out['position'] = in_array($position, ['top', 'bottom'], true) ? $position : 'top';

        $out['offset'] = isset($body['offset']) ? max(0, min(2000, (int) $body['offset'])) : self::DEFAULTS['offset'];

        $out['check_admin_toolbar'] = ! empty($body['check_admin_toolbar']);

        $devices = is_array($body['devices'] ?? null) ? $body['devices'] : [];
        $out['devices'] = [
            'small'  => array_key_exists('small', $devices) ? (bool) $devices['small'] : true,
            'medium' => array_key_exists('medium', $devices) ? (bool) $devices['medium'] : true,
            'large'  => array_key_exists('large', $devices) ? (bool) $devices['large'] : true,
            'xlarge' => array_key_exists('xlarge', $devices) ? (bool) $devices['xlarge'] : true,
        ];

        $out['z_index'] = isset($body['z_index']) ? max(0, min(2147483647, (int) $body['z_index'])) : self::DEFAULTS['z_index'];

        $effect = isset($body['effect']) ? sanitize_key($body['effect']) : 'none';
        $out['effect'] = in_array($effect, ['none', 'fade', 'slide', 'slide_up'], true) ? $effect : 'none';

        $out['effect_speed'] = isset($body['effect_speed']) ? max(0, min(3000, (int) $body['effect_speed'])) : self::DEFAULTS['effect_speed'];

        $out['opacity'] = isset($body['opacity']) ? max(0, min(100, (int) $body['opacity'])) : self::DEFAULTS['opacity'];

        $scroll_range = is_array($body['scroll_range'] ?? null) ? $body['scroll_range'] : [];
        $range_start  = isset($scroll_range['start']) ? max(0, min(100, (int) $scroll_range['start'])) : 0;
        $range_end    = isset($scroll_range['end']) ? max(0, min(100, (int) $scroll_range['end'])) : 100;
        $out['scroll_range'] = [
            'start' => min($range_start, $range_end),
            'end'   => max($range_start, $range_end),
        ];

        $out['min_screen_width'] = isset($body['min_screen_width']) && '' !== $body['min_screen_width']
            ? max(0, min(10000, (int) $body['min_screen_width']))
            : '';
        $out['max_screen_width'] = isset($body['max_screen_width']) && '' !== $body['max_screen_width']
            ? max(0, min(10000, (int) $body['max_screen_width']))
            : '';

        $out['push_up_selector'] = isset($body['push_up_selector']) ? sanitize_text_field($body['push_up_selector']) : '';

        $out['scroll_direction_reveal'] = ! empty($body['scroll_direction_reveal']);

        $out['custom_class'] = isset($body['custom_class']) ? sanitize_html_class($body['custom_class']) : '';

        $style        = is_array($body['style'] ?? null) ? $body['style'] : [];
        $padding      = is_array($style['padding'] ?? null) ? $style['padding'] : [];
        $padding_unit = isset($padding['unit']) ? sanitize_key($padding['unit']) : 'px';
        $padding_side = static function ($v) {
            return '' === $v || null === $v ? '' : max(0, min(500, (float) $v));
        };
        $align        = isset($style['text_align']) ? sanitize_key($style['text_align']) : '';
        $shadow       = isset($style['box_shadow']) ? sanitize_key($style['box_shadow']) : 'none';
        $color        = isset($style['bg_color']) ? sanitize_text_field($style['bg_color']) : '';
        $out['style'] = [
            'full_width' => ! empty($style['full_width']),
            'bg_color'   => preg_match('/^(#[0-9a-fA-F]{3,8}|rgba?\([\d.,\s]+\))$/', $color) ? $color : '',
            'padding'    => [
                'top'    => $padding_side($padding['top'] ?? ''),
                'right'  => $padding_side($padding['right'] ?? ''),
                'bottom' => $padding_side($padding['bottom'] ?? ''),
                'left'   => $padding_side($padding['left'] ?? ''),
                'unit'   => in_array($padding_unit, ['px', 'em', 'rem', '%'], true) ? $padding_unit : 'px',
            ],
            'text_align' => in_array($align, ['left', 'center', 'right'], true) ? $align : '',
            'box_shadow' => in_array($shadow, ['none', 'sm', 'md', 'lg'], true) ? $shadow : 'none',
        ];

        $out['condition_mode'] = isset($body['condition_mode']) && 'include' === $body['condition_mode'] ? 'include' : 'exclude';

        $exclude = is_array($body['exclude'] ?? null) ? $body['exclude'] : [];
        $ids     = static function ($v) {
            return is_array($v) ? array_values(array_unique(array_map('absint', $v))) : [];
        };
        $out['exclude'] = [
            'pages'      => $ids($exclude['pages'] ?? []),
            'posts'      => $ids($exclude['posts'] ?? []),
            'categories' => $ids($exclude['categories'] ?? []),
            'tags'       => $ids($exclude['tags'] ?? []),
            'post_types' => is_array($exclude['post_types'] ?? null)
                ? array_values(array_unique(array_map('sanitize_key', $exclude['post_types'])))
                : [],
            'woocommerce_pages' => is_array($exclude['woocommerce_pages'] ?? null)
                ? array_values(array_intersect(array_unique(array_map('sanitize_key', $exclude['woocommerce_pages'])), ['shop', 'cart', 'checkout', 'my_account']))
                : [],
        ];

        if (! wpbean_me_is_pro()) {
            foreach (self::PRO_ONLY_KEYS as $key) {
                $out[$key] = self::DEFAULTS[$key];
            }
        }

        return $out;
    }
}
