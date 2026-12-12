<?php
defined('ABSPATH') || exit;

/**
 * REST controller for Floating Menu items. Each item is one independent
 * floating action-button menu (custom item repeater OR an existing nav menu
 * with one shared button style). CRUD shape mirrors
 * WPBean_ME_REST_Sticky_Items_Controller; the config sanitizer follows the
 * same pattern: every field is typed/clamped, then PRO_ONLY_KEYS are reset to
 * their defaults whenever wpbean_me_is_pro() is false, so a direct REST call
 * can't persist Pro-only behaviour on a free site. Also exposes a
 * /floating-menus/preview endpoint (mirrors the Accordion Menu's
 * /accordions/preview) so the admin editor's live preview panel can render
 * unsaved, in-progress config edits.
 */
class WPBean_ME_REST_Floating_Menus_Controller extends WP_REST_Controller
{

    protected $namespace = 'wpbean-menu-extender/v1';
    protected $rest_base = 'floating-menus';
    private $repository;

    /**
     * Config fields that only take effect on a paying/trial licence.
     */
    private const PRO_ONLY_KEYS = [
        // Devices tab
        'hideOnMobile',
        'hideOnDesktop',
        'mobileBreakpoint',
        'testMode',
        // Effects + Conditions tabs
        'trigger',
        'animation',
        'scroll',
        'conditions',
        'schedule',
        // Sidebar skin (skin = 'rail') — the skin itself is downgraded to
        // 'dock' in sanitize_config() on a free licence.
        'railHeight',
        'railReveal',
        'railWidth',
        'railExpandedWidth',
        'railBgColor',
        'railBgColor2',
        'railAccentColor',
        'railLogo',
        'railLogoImage',
        'railLogoIcon',
        'railLogoHeight',
        'railPinBottom',
    ];

    private const DEFAULTS = [
        // Free
        'mode'             => 'custom',
        // A config saved before skins existed has no `skin` key and keeps
        // rendering as 'classic'; the editor's DEFAULT_CONFIG gives brand-new
        // menus 'dock'.
        'skin'             => 'classic',
        'dockBgColor'      => '#18181b',
        'dockAccentColor'  => '#f4511e',
        'dockStyle'        => 'solid',
        'dockGlassOpacity' => 82,
        'dockGlassBlur'    => 30,
        // Sidebar skin (Pro) — see PRO_ONLY_KEYS.
        'railHeight'        => 'full',
        'railReveal'        => 'expand',
        'railWidth'         => 76,
        'railExpandedWidth' => 240,
        'railBgColor'       => '#070826',
        'railBgColor2'      => '#1c2496',
        'railAccentColor'   => '#3f4cf6',
        'railLogo'          => 'site',
        'railLogoImage'     => ['id' => 0, 'url' => ''],
        'railLogoIcon'      => ['id' => 0, 'url' => ''],
        'railLogoHeight'    => 32,
        'railPinBottom'     => 0,
        'displayMode'      => 'icon',
        'navMenuId'        => '',
        'sharedItemStyle'  => [
            'bgColor'          => '#18181b',
            'bgColorHover'     => '#2b2b31',
            'iconColor'        => '#f4f4f5',
            'iconColorHover'   => '#ffffff',
            'tooltipBgColor'   => '#18181b',
            'tooltipTextColor' => '#f4f4f5',
        ],
        'items'            => [],
        'position'         => 'bottom-right',
        'offsetX'          => 20,
        'offsetY'          => 20,
        'orientation'      => 'vertical',
        'shape'            => 'round',
        'buttonSize'       => 50,
        'iconSize'         => 20,
        'spacing'          => 10,
        'shadow'           => true,
        'zIndex'           => 999,
        'labelFontSize'      => 14,
        'labelFontWeight'    => '600',
        'labelLetterSpacing' => 0.1,
        'labelTextTransform' => 'none',
        'labelPaddingX'      => 18,
        'labelPaddingY'      => 12,
        'labelIconGap'       => 12,
        'borderRadius'       => 12,
        'hideOnMobile'     => false,
        'hideOnDesktop'    => false,
        'mobileBreakpoint' => 767,
        'testMode'         => false,
        'customClass'      => '',
        // Pro
        'trigger'          => [
            'enabled'        => false,
            'icon'           => 'plus',      // built-in SVG slug (see WPBean_ME_Floating_Menu_Auto_Render::TRIGGER_ICONS)
            'closeIcon'      => '',          // '' = turn the open icon 45deg ("+" -> "x"); else an SVG slug
            'defaultState'   => 'collapsed',
            'size'           => 60,
            'iconSize'       => 22,
            'shape'          => 'circle',    // circle | inherit (match the menu's button shape)
            'bgColor'        => '#18181b',
            'bgColorHover'   => '#2b2b31',
            'iconColor'      => '#ffffff',
            'closeOnOutside' => true,
            'tooltip'        => '',          // hover tooltip while collapsed; '' = none
        ],
        'animation'        => ['entrance' => 'none', 'hover' => 'none', 'speed' => 300],
        'scroll'           => ['showAfter' => 0, 'hideOnScrollDown' => false],
        'conditions'       => ['conditionMode' => 'exclude', 'postTypes' => [], 'pages' => [], 'posts' => [], 'categories' => [], 'tags' => [], 'woocommercePages' => [], 'userRoles' => [], 'loginStatus' => 'any', 'devices' => []],
        'schedule'         => ['enabled' => false, 'start' => '', 'end' => '', 'weekdays' => []],
    ];

    private const POSITIONS   = ['bottom-right', 'bottom-left', 'bottom-center', 'top-right', 'top-left', 'top-center', 'middle-right', 'middle-left'];
    private const SHAPES      = ['square', 'round', 'rounded', 'rounded-out'];
    private const DISPLAY_MODES = ['icon', 'text', 'icon_text'];
    private const SKINS = ['classic', 'dock', 'rail'];
    private const LABEL_FONT_WEIGHTS = ['300', '400', '500', '600', '700', '800', '900'];
    private const LABEL_TEXT_TRANSFORMS = ['none', 'capitalize', 'uppercase', 'lowercase'];
    private const ANIMATIONS  = ['none', 'fade', 'slide', 'bounce', 'zoom'];
    private const HOVER_FX    = ['none', 'grow', 'shrink', 'pulse'];
    private const DEVICES     = ['mobile', 'tablet', 'desktop'];
    private const LOGIN_STATES = ['any', 'logged_in', 'logged_out'];
    private const WOOCOMMERCE_PAGES = ['shop', 'cart', 'checkout', 'my_account'];

    public function __construct()
    {
        $this->repository = new WPBean_ME_Floating_Menus_Repository();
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
            return new WP_Error('not_found', __('Floating menu not found.', 'wpb-accordion-menu-or-category'), ['status' => 404]);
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
            return new WP_Error('not_found', __('Floating menu not found.', 'wpb-accordion-menu-or-category'), ['status' => 404]);
        }

        $this->repository->update($request['id'], ['status' => 'trash']);

        return rest_ensure_response(['trashed' => true]);
    }

    public function restore_item($request)
    {
        $item = $this->repository->get($request['id']);

        if (! $item) {
            return new WP_Error('not_found', __('Floating menu not found.', 'wpb-accordion-menu-or-category'), ['status' => 404]);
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
     * Renders a floating menu's markup from an in-memory (possibly unsaved)
     * config, for the admin editor's live preview panel. Mirrors
     * WPBean_ME_Accordions_ShortCode::render_accordion_markup() /
     * WPBean_ME_REST_Settings_Controller::preview_item().
     */
    public function preview_item($request)
    {
        $config = $request->get_param('config');

        if (! is_array($config)) {
            return new WP_Error('invalid_config', __('Invalid config.', 'wpb-accordion-menu-or-category'), ['status' => 400]);
        }

        $id       = absint($request->get_param('id'));
        $renderer = new WPBean_ME_Floating_Menu_Auto_Render();
        $html     = $renderer->render_markup($id, $this->sanitize_config($config));

        return rest_ensure_response(['html' => $html]);
    }

    /*--------------------------------------------------------------
    # Config sanitize — typed + Pro-field enforcement
    --------------------------------------------------------------*/

    private function sanitize_config(array $body): array
    {
        $out = self::DEFAULTS;

        $color = static function ($value, string $fallback): string {
            if (! is_string($value) || '' === $value) {
                return $fallback;
            }
            return preg_match('/^(#[0-9a-fA-F]{3,8}|rgba?\([\d.,\s]+\))$/', $value) ? $value : $fallback;
        };

        $mode = isset($body['mode']) ? sanitize_key($body['mode']) : 'custom';
        $out['mode'] = in_array($mode, ['custom', 'nav_menu'], true) ? $mode : 'custom';

        $display_mode = isset($body['displayMode']) ? sanitize_key($body['displayMode']) : 'icon';
        $out['displayMode'] = in_array($display_mode, self::DISPLAY_MODES, true) ? $display_mode : 'icon';

        $skin = isset($body['skin']) ? sanitize_key($body['skin']) : 'classic';
        $out['skin'] = in_array($skin, self::SKINS, true) ? $skin : 'classic';
        $out['dockBgColor']     = $color($body['dockBgColor'] ?? '', self::DEFAULTS['dockBgColor']);
        $out['dockAccentColor'] = $color($body['dockAccentColor'] ?? '', self::DEFAULTS['dockAccentColor']);
        $out['dockStyle']        = isset($body['dockStyle']) && 'glass' === $body['dockStyle'] ? 'glass' : 'solid';
        $out['dockGlassOpacity'] = isset($body['dockGlassOpacity']) ? max(0, min(100, (int) $body['dockGlassOpacity'])) : self::DEFAULTS['dockGlassOpacity'];
        $out['dockGlassBlur']    = isset($body['dockGlassBlur']) ? max(0, min(60, (int) $body['dockGlassBlur'])) : self::DEFAULTS['dockGlassBlur'];

        $out['railHeight']        = isset($body['railHeight']) && 'auto' === $body['railHeight'] ? 'auto' : 'full';
        $out['railReveal']        = isset($body['railReveal']) && 'tooltip' === $body['railReveal'] ? 'tooltip' : 'expand';
        $out['railWidth']         = isset($body['railWidth']) ? max(56, min(120, (int) $body['railWidth'])) : self::DEFAULTS['railWidth'];
        $out['railExpandedWidth'] = isset($body['railExpandedWidth']) ? max(160, min(420, (int) $body['railExpandedWidth'])) : self::DEFAULTS['railExpandedWidth'];
        $out['railBgColor']       = $color($body['railBgColor'] ?? '', self::DEFAULTS['railBgColor']);
        // An empty gradient end is meaningful (solid background).
        $out['railBgColor2']      = isset($body['railBgColor2']) && '' === $body['railBgColor2'] ? '' : $color($body['railBgColor2'] ?? '', self::DEFAULTS['railBgColor2']);
        $out['railAccentColor']   = $color($body['railAccentColor'] ?? '', self::DEFAULTS['railAccentColor']);
        $out['railLogo']          = isset($body['railLogo']) && in_array($body['railLogo'], ['site', 'custom', 'none'], true) ? $body['railLogo'] : 'site';
        foreach (['railLogoImage', 'railLogoIcon'] as $image_key) {
            $image = is_array($body[$image_key] ?? null) ? $body[$image_key] : [];
            $out[$image_key] = [
                'id'  => absint($image['id'] ?? 0),
                'url' => isset($image['url']) ? esc_url_raw((string) $image['url']) : '',
            ];
        }
        $out['railLogoHeight']    = isset($body['railLogoHeight']) ? max(16, min(80, (int) $body['railLogoHeight'])) : self::DEFAULTS['railLogoHeight'];
        $out['railPinBottom']     = isset($body['railPinBottom']) ? max(0, min(5, (int) $body['railPinBottom'])) : 0;

        $out['navMenuId'] = isset($body['navMenuId']) && '' !== $body['navMenuId'] ? absint($body['navMenuId']) : '';

        $shared = is_array($body['sharedItemStyle'] ?? null) ? $body['sharedItemStyle'] : [];
        $out['sharedItemStyle'] = [
            'bgColor'          => $color($shared['bgColor'] ?? '', self::DEFAULTS['sharedItemStyle']['bgColor']),
            'bgColorHover'     => $color($shared['bgColorHover'] ?? '', self::DEFAULTS['sharedItemStyle']['bgColorHover']),
            'iconColor'        => $color($shared['iconColor'] ?? '', self::DEFAULTS['sharedItemStyle']['iconColor']),
            'iconColorHover'   => $color($shared['iconColorHover'] ?? '', self::DEFAULTS['sharedItemStyle']['iconColorHover']),
            'tooltipBgColor'   => $color($shared['tooltipBgColor'] ?? '', self::DEFAULTS['sharedItemStyle']['tooltipBgColor']),
            'tooltipTextColor' => $color($shared['tooltipTextColor'] ?? '', self::DEFAULTS['sharedItemStyle']['tooltipTextColor']),
        ];

        $out['items'] = $this->sanitize_items(is_array($body['items'] ?? null) ? $body['items'] : [], $color);

        $position = isset($body['position']) ? sanitize_key($body['position']) : 'bottom-right';
        $out['position'] = in_array($position, self::POSITIONS, true) ? $position : 'bottom-right';

        $out['offsetX'] = isset($body['offsetX']) ? max(-500, min(500, (int) $body['offsetX'])) : self::DEFAULTS['offsetX'];
        $out['offsetY'] = isset($body['offsetY']) ? max(-500, min(500, (int) $body['offsetY'])) : self::DEFAULTS['offsetY'];

        $orientation = isset($body['orientation']) ? sanitize_key($body['orientation']) : 'vertical';
        $out['orientation'] = in_array($orientation, ['vertical', 'horizontal'], true) ? $orientation : 'vertical';

        $shape = isset($body['shape']) ? sanitize_key($body['shape']) : 'round';
        $out['shape'] = in_array($shape, self::SHAPES, true) ? $shape : 'round';

        $out['buttonSize'] = isset($body['buttonSize']) ? max(24, min(120, (int) $body['buttonSize'])) : self::DEFAULTS['buttonSize'];
        $out['iconSize']   = isset($body['iconSize']) ? max(10, min(64, (int) $body['iconSize'])) : self::DEFAULTS['iconSize'];
        $out['spacing']    = isset($body['spacing']) ? max(0, min(60, (int) $body['spacing'])) : self::DEFAULTS['spacing'];

        $out['shadow'] = array_key_exists('shadow', $body) ? (bool) $body['shadow'] : self::DEFAULTS['shadow'];
        $out['zIndex'] = isset($body['zIndex']) ? max(0, min(2147483647, (int) $body['zIndex'])) : self::DEFAULTS['zIndex'];

        $out['labelFontSize'] = isset($body['labelFontSize']) ? max(10, min(40, (int) $body['labelFontSize'])) : self::DEFAULTS['labelFontSize'];

        $label_font_weight = isset($body['labelFontWeight']) ? sanitize_key((string) $body['labelFontWeight']) : self::DEFAULTS['labelFontWeight'];
        $out['labelFontWeight'] = in_array($label_font_weight, self::LABEL_FONT_WEIGHTS, true) ? $label_font_weight : self::DEFAULTS['labelFontWeight'];

        $out['labelLetterSpacing'] = isset($body['labelLetterSpacing']) ? max(-5, min(20, (float) $body['labelLetterSpacing'])) : self::DEFAULTS['labelLetterSpacing'];

        $label_transform = isset($body['labelTextTransform']) ? sanitize_key($body['labelTextTransform']) : self::DEFAULTS['labelTextTransform'];
        $out['labelTextTransform'] = in_array($label_transform, self::LABEL_TEXT_TRANSFORMS, true) ? $label_transform : self::DEFAULTS['labelTextTransform'];

        $out['labelPaddingX'] = isset($body['labelPaddingX']) ? max(0, min(80, (int) $body['labelPaddingX'])) : self::DEFAULTS['labelPaddingX'];
        $out['labelPaddingY'] = isset($body['labelPaddingY']) ? max(0, min(60, (int) $body['labelPaddingY'])) : self::DEFAULTS['labelPaddingY'];
        $out['labelIconGap']  = isset($body['labelIconGap']) ? max(0, min(40, (int) $body['labelIconGap'])) : self::DEFAULTS['labelIconGap'];

        $out['borderRadius'] = isset($body['borderRadius']) ? max(0, min(60, (int) $body['borderRadius'])) : self::DEFAULTS['borderRadius'];

        $out['hideOnMobile']  = ! empty($body['hideOnMobile']);
        $out['hideOnDesktop'] = ! empty($body['hideOnDesktop']);
        $out['mobileBreakpoint'] = isset($body['mobileBreakpoint']) ? max(320, min(1920, (int) $body['mobileBreakpoint'])) : self::DEFAULTS['mobileBreakpoint'];

        $out['testMode'] = ! empty($body['testMode']);

        // Pro-only fields — still typed/clamped even on a free site, so a
        // licence that later activates immediately has a valid config to
        // work with instead of raw DEFAULTS.
        $trigger = is_array($body['trigger'] ?? null) ? $body['trigger'] : [];
        $trigger_state = isset($trigger['defaultState']) ? sanitize_key($trigger['defaultState']) : 'collapsed';
        // Trigger icons are built-in SVG slugs; legacy Font Awesome classes
        // (and anything unknown) are mapped to the closest slug.
        $trigger_defaults = self::DEFAULTS['trigger'];
        $trigger_close    = trim((string) (is_string($trigger['closeIcon'] ?? null) ? $trigger['closeIcon'] : ''));
        $out['trigger'] = [
            'enabled'        => ! empty($trigger['enabled']),
            'icon'           => WPBean_ME_Floating_Menu_Auto_Render::trigger_icon_slug($trigger['icon'] ?? '', $trigger_defaults['icon']),
            'closeIcon'      => '' === $trigger_close ? '' : WPBean_ME_Floating_Menu_Auto_Render::trigger_icon_slug($trigger_close, 'close'),
            'defaultState'   => in_array($trigger_state, ['collapsed', 'expanded'], true) ? $trigger_state : 'collapsed',
            'size'           => isset($trigger['size']) ? max(32, min(120, (int) $trigger['size'])) : $trigger_defaults['size'],
            'iconSize'       => isset($trigger['iconSize']) ? max(10, min(60, (int) $trigger['iconSize'])) : $trigger_defaults['iconSize'],
            'shape'          => isset($trigger['shape']) && 'inherit' === $trigger['shape'] ? 'inherit' : 'circle',
            'bgColor'        => $color($trigger['bgColor'] ?? '', $trigger_defaults['bgColor']),
            'bgColorHover'   => $color($trigger['bgColorHover'] ?? '', $trigger_defaults['bgColorHover']),
            'iconColor'      => $color($trigger['iconColor'] ?? '', $trigger_defaults['iconColor']),
            'closeOnOutside' => ! array_key_exists('closeOnOutside', $trigger) || ! empty($trigger['closeOnOutside']),
            'tooltip'        => isset($trigger['tooltip']) && is_string($trigger['tooltip']) ? sanitize_text_field($trigger['tooltip']) : '',
        ];

        $animation = is_array($body['animation'] ?? null) ? $body['animation'] : [];
        $entrance  = isset($animation['entrance']) ? sanitize_key($animation['entrance']) : 'none';
        $hover_fx  = isset($animation['hover']) ? sanitize_key($animation['hover']) : 'none';
        $out['animation'] = [
            'entrance' => in_array($entrance, self::ANIMATIONS, true) ? $entrance : 'none',
            'hover'    => in_array($hover_fx, self::HOVER_FX, true) ? $hover_fx : 'none',
            'speed'    => isset($animation['speed']) ? max(0, min(3000, (int) $animation['speed'])) : self::DEFAULTS['animation']['speed'],
        ];

        $scroll = is_array($body['scroll'] ?? null) ? $body['scroll'] : [];
        $out['scroll'] = [
            'showAfter'        => isset($scroll['showAfter']) ? max(0, min(100000, (int) $scroll['showAfter'])) : self::DEFAULTS['scroll']['showAfter'],
            'hideOnScrollDown' => ! empty($scroll['hideOnScrollDown']),
        ];

        $conditions = is_array($body['conditions'] ?? null) ? $body['conditions'] : [];
        $ids = static function ($value) {
            return is_array($value) ? array_values(array_unique(array_map('absint', $value))) : [];
        };
        $login_status = isset($conditions['loginStatus']) ? sanitize_key($conditions['loginStatus']) : 'any';
        $devices = is_array($conditions['devices'] ?? null)
            ? array_values(array_intersect(array_unique(array_map('sanitize_key', $conditions['devices'])), self::DEVICES))
            : [];
        $out['conditions'] = [
            'conditionMode' => isset($conditions['conditionMode']) && 'include' === $conditions['conditionMode'] ? 'include' : 'exclude',
            'postTypes'   => is_array($conditions['postTypes'] ?? null)
                ? array_values(array_unique(array_map('sanitize_key', $conditions['postTypes'])))
                : [],
            'pages'       => $ids($conditions['pages'] ?? []),
            'posts'       => $ids($conditions['posts'] ?? []),
            'categories'  => $ids($conditions['categories'] ?? []),
            'tags'        => $ids($conditions['tags'] ?? []),
            'woocommercePages' => is_array($conditions['woocommercePages'] ?? null)
                ? array_values(array_intersect(array_unique(array_map('sanitize_key', $conditions['woocommercePages'])), self::WOOCOMMERCE_PAGES))
                : [],
            'userRoles'   => is_array($conditions['userRoles'] ?? null)
                ? array_values(array_unique(array_map('sanitize_key', $conditions['userRoles'])))
                : [],
            'loginStatus' => in_array($login_status, self::LOGIN_STATES, true) ? $login_status : 'any',
            'devices'     => $devices,
        ];

        $schedule = is_array($body['schedule'] ?? null) ? $body['schedule'] : [];
        $weekdays = is_array($schedule['weekdays'] ?? null)
            ? array_values(array_unique(array_filter(array_map('intval', $schedule['weekdays']), static function ($d) {
                return $d >= 0 && $d <= 6;
            })))
            : [];
        $out['schedule'] = [
            'enabled'  => ! empty($schedule['enabled']),
            'start'    => isset($schedule['start']) ? sanitize_text_field($schedule['start']) : '',
            'end'      => isset($schedule['end']) ? sanitize_text_field($schedule['end']) : '',
            'weekdays' => $weekdays,
        ];

        $out['customClass'] = isset($body['customClass']) ? sanitize_html_class($body['customClass']) : '';

        if (! wpbean_me_is_pro()) {
            foreach (self::PRO_ONLY_KEYS as $key) {
                $out[$key] = self::DEFAULTS[$key];
            }
            if ('rail' === $out['skin']) {
                $out['skin'] = 'dock';
            }
        }

        return $out;
    }

    /**
     * Sanitizes the custom-items repeater (icon/url/tooltip/colors per
     * button — matches the "Button" cards in the Floating Menu editor).
     */
    private function sanitize_items(array $items, callable $color): array
    {
        $out = [];

        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }

            // Action: 'link' (default — a button needs a URL) or 'share' (a
            // Social Share button — needs a known network; the URL it shares
            // is the current page unless shareUrl overrides it).
            $action  = isset($item['action']) && 'share' === $item['action'] ? 'share' : 'link';
            $network = isset($item['shareNetwork']) ? sanitize_key((string) $item['shareNetwork']) : '';
            if ('share' === $action && ! array_key_exists($network, WPBean_ME_Floating_Menu_Auto_Render::SHARE_NETWORKS)) {
                $network = 'facebook';
            }

            $url = isset($item['url']) ? esc_url_raw((string) $item['url']) : '';
            if ('link' === $action && '' === $url) {
                continue;
            }

            $icon = is_array($item['icon'] ?? null) ? $item['icon'] : [];
            $icon_type = isset($icon['type']) ? sanitize_key($icon['type']) : 'fa';
            $icon_type = in_array($icon_type, ['fa', 'svg'], true) ? $icon_type : 'fa';
            $icon_value_raw = $icon['value'] ?? '';

            if ('svg' === $icon_type) {
                // The "Custom SVG" tab uploads through the Media Library
                // (SvgIconUploadInput), which returns { id, url } — but also
                // accept a plain URL string or raw inline <svg> markup so the
                // field stays robust to either representation.
                if (is_array($icon_value_raw)) {
                    $icon_value = isset($icon_value_raw['url']) ? esc_url_raw((string) $icon_value_raw['url']) : '';
                } else {
                    $icon_value_raw = (string) $icon_value_raw;
                    $icon_value     = (false !== stripos($icon_value_raw, '<svg'))
                        ? wp_kses($icon_value_raw, WPBean_ME_Floating_Menu_Auto_Render::svg_allowed_html())
                        : esc_url_raw($icon_value_raw);
                }
            } else {
                $icon_value = $this->sanitize_fa_class(is_string($icon_value_raw) ? $icon_value_raw : '');
            }

            $out[] = [
                'id'               => isset($item['id']) && is_string($item['id']) && '' !== $item['id']
                    ? sanitize_text_field($item['id'])
                    : wp_generate_password(10, false),
                'icon'             => ['type' => $icon_type, 'value' => $icon_value],
                'label'            => isset($item['label']) ? sanitize_text_field($item['label']) : '',
                'action'           => $action,
                'shareNetwork'     => 'share' === $action ? $network : '',
                'shareUrl'         => isset($item['shareUrl']) ? esc_url_raw((string) $item['shareUrl']) : '',
                'url'              => $url,
                'openNewTab'       => ! empty($item['openNewTab']),
                'bgColor'          => $color($item['bgColor'] ?? '', '#18181b'),
                'bgColorHover'     => $color($item['bgColorHover'] ?? '', '#2b2b31'),
                'iconColor'        => $color($item['iconColor'] ?? '', '#f4f4f5'),
                'iconColorHover'   => $color($item['iconColorHover'] ?? '', '#ffffff'),
                'tooltipBgColor'   => $color($item['tooltipBgColor'] ?? '', '#18181b'),
                'tooltipTextColor' => $color($item['tooltipTextColor'] ?? '', '#f4f4f5'),
            ];
        }

        return $out;
    }

    /**
     * Sanitizes a space-separated icon-font class string (e.g. "fab
     * fa-facebook-f") — sanitize_html_class() alone would strip the space
     * and collapse it into one invalid class.
     */
    private function sanitize_fa_class(string $value): string
    {
        $classes = array_filter(array_map('sanitize_html_class', preg_split('/\s+/', trim($value))));
        return implode(' ', $classes);
    }
}
