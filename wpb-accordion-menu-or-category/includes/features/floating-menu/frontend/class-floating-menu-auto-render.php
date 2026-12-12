<?php

if (! defined('ABSPATH')) {
    exit;
}

/**
 * Auto-injects every applicable published floating menu's markup into
 * wp_footer — no shortcode is involved, a floating menu is a global
 * page-fixture the same "no shortcode, automatic" shape as
 * WPBean_ME_Sticky_Auto_Render / WPBean_ME_Menu_Cart_Auto_Render.
 *
 * Also holds the shared render_markup() renderer, called both from
 * render_all() (real frontend output) and from
 * WPBean_ME_REST_Floating_Menus_Controller::preview_item() (admin live
 * preview) — mirrors WPBean_ME_Accordions_ShortCode::render_accordion_markup(),
 * one code path drives both surfaces so they never drift apart.
 */
class WPBean_ME_Floating_Menu_Auto_Render
{

    /** @var WPBean_ME_Floating_Menus_Repository */
    private $repository;

    private const POSITIONS = ['bottom-right', 'bottom-left', 'bottom-center', 'top-right', 'top-left', 'top-center', 'middle-right', 'middle-left'];
    // 'round' and 'rounded-out' are legacy-only — Layout's Shape control now offers just Square/Rounded,
    // but existing saved menus on either legacy value must keep rendering correctly.
    private const SHAPES     = ['square', 'round', 'rounded', 'rounded-out'];
    private const DISPLAY_MODES = ['icon', 'text', 'icon_text'];
    private const SKINS = ['classic', 'dock', 'rail'];

    /** @var bool Whether the menu being rendered uses the Sidebar (rail) skin. */
    private $is_rail = false;

    /** @var string|null Normalised current request URL, see is_current_url(). */
    private $current_url = null;
    private const LABEL_TEXT_TRANSFORMS = ['none', 'capitalize', 'uppercase', 'lowercase'];

    /**
     * Social Share networks a Custom Items button can use (item `action` =
     * 'share', `shareNetwork` = key). `{url}` / `{title}` are replaced with
     * the rawurlencode()d page URL / title. A null template means the button
     * is handled client-side by floating-menu.js (_onShareClick): 'copy'
     * copies the URL, 'native' opens the device share sheet (Web Share API,
     * falling back to copy). Mirrored by SHARE_NETWORKS in the admin's
     * constants/shareNetworks.js.
     */
    public const SHARE_NETWORKS = [
        'facebook'  => 'https://www.facebook.com/sharer/sharer.php?u={url}',
        'x'         => 'https://twitter.com/intent/tweet?url={url}&text={title}',
        'linkedin'  => 'https://www.linkedin.com/sharing/share-offsite/?url={url}',
        'whatsapp'  => 'https://api.whatsapp.com/send?text={title}%20{url}',
        'telegram'  => 'https://t.me/share/url?url={url}&text={title}',
        'pinterest' => 'https://pinterest.com/pin/create/button/?url={url}&description={title}',
        'reddit'    => 'https://www.reddit.com/submit?url={url}&title={title}',
        'email'     => 'mailto:?subject={title}&body={url}',
        'copy'      => null,
        'native'    => null,
    ];

    /** @var array|null {url, title} of the page being shared, see share_target(). */
    private $share_target = null;

    public function __construct()
    {
        $this->repository = new WPBean_ME_Floating_Menus_Repository();

        add_action('wp_enqueue_scripts', [$this, 'register_assets']);
        add_action('wp_footer', [$this, 'render_all']);
    }

    /**
     * A small, presentational SVG tag allowlist for the "upload/paste a
     * custom SVG icon" option on a custom item's icon picker. Public/static
     * so the REST controller's sanitizer can wp_kses() against the exact
     * same allowlist used here to build the actual output — one source of
     * truth instead of two allowlists that could drift out of sync.
     */
    public static function svg_allowed_html(): array
    {
        return [
            'svg' => [
                'xmlns' => true, 'viewbox' => true, 'width' => true, 'height' => true,
                'fill' => true, 'stroke' => true, 'stroke-width' => true,
                'stroke-linecap' => true, 'stroke-linejoin' => true,
                'class' => true, 'aria-hidden' => true,
            ],
            'path'     => ['d' => true, 'fill' => true, 'stroke' => true, 'stroke-width' => true, 'stroke-linecap' => true, 'stroke-linejoin' => true],
            'circle'   => ['cx' => true, 'cy' => true, 'r' => true, 'fill' => true, 'stroke' => true, 'stroke-width' => true],
            'rect'     => ['x' => true, 'y' => true, 'width' => true, 'height' => true, 'rx' => true, 'ry' => true, 'fill' => true, 'stroke' => true],
            'line'     => ['x1' => true, 'y1' => true, 'x2' => true, 'y2' => true, 'stroke' => true, 'stroke-width' => true],
            'polyline' => ['points' => true, 'fill' => true, 'stroke' => true, 'stroke-width' => true],
            'polygon'  => ['points' => true, 'fill' => true, 'stroke' => true],
            'g'        => ['fill' => true, 'stroke' => true],
        ];
    }

    public function register_assets()
    {
        $assets_url  = WPBean_ME_URL . '/includes/features/floating-menu/frontend/assets';
        $assets_path = WPBean_ME_PATH . '/includes/features/floating-menu/frontend/assets';

        $asset_file = $assets_path . '/floating-menu.asset.php';
        $asset      = file_exists($asset_file) ? include $asset_file : [
            'dependencies' => [],
            'version'      => WPBean_ME_VERSION,
        ];

        wp_register_script(
            'wpbean_me_floating_menu_script',
            $assets_url . '/floating-menu.js',
            $asset['dependencies'],
            $asset['version'],
            true
        );

        wp_register_style(
            'wpbean_me_floating_menu_style',
            $assets_url . '/floating-menu.css',
            [],
            $asset['version']
        );
    }

    /**
     * Echoes every applicable published floating menu's markup in the
     * footer, enqueuing assets only when at least one menu actually renders.
     */
    public function render_all()
    {
        $rows = $this->repository->get_published();

        if (empty($rows)) {
            return;
        }

        $rendered = '';

        foreach ($rows as $row) {
            $config = is_array($row['config']) ? $row['config'] : [];

            if (! $this->is_applicable($config)) {
                continue;
            }

            $markup = $this->render_markup((int) $row['id'], $config);

            if ('' === $markup) {
                continue;
            }

            $rendered .= $markup;
        }

        if ('' === $rendered) {
            return;
        }

        wp_enqueue_script('wpbean_me_floating_menu_script');

        if (wpbean_me_get_option('wpbean_me_load_style', '1') == '1') {
            wp_enqueue_style('wpbean_me_floating_menu_style');
        }

        // Icon fonts (Font Awesome / Themify) are enqueued by icon_html() /
        // wpbean_me_get_menu_item_icon_html() for exactly the icon classes
        // rendered above — see wpbean_me_enqueue_icon_font_for_class().

        echo $rendered; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- render_markup() escapes every dynamic value itself
    }

    /*--------------------------------------------------------------
    # Applicability — test mode + Pro conditions/schedule
    --------------------------------------------------------------*/

    private function is_applicable(array $config): bool
    {
        // Devices tab (incl. Test Mode), schedule and conditions are Pro —
        // a free licence shows the menu everywhere.
        if (! wpbean_me_is_pro()) {
            return true;
        }

        if (! empty($config['testMode']) && ! current_user_can('manage_options')) {
            return false;
        }

        if (! $this->passes_schedule($config['schedule'] ?? [])) {
            return false;
        }

        if (! $this->passes_conditions($config['conditions'] ?? [])) {
            return false;
        }

        return true;
    }

    private function passes_schedule($schedule): bool
    {
        if (! is_array($schedule) || empty($schedule['enabled'])) {
            return true;
        }

        $now = current_time('timestamp'); // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp.Requested

        if (! empty($schedule['start'])) {
            $start = strtotime((string) $schedule['start']);
            if ($start && $now < $start) {
                return false;
            }
        }

        if (! empty($schedule['end'])) {
            $end = strtotime((string) $schedule['end'] . ' 23:59:59');
            if ($end && $now > $end) {
                return false;
            }
        }

        if (! empty($schedule['weekdays']) && is_array($schedule['weekdays'])) {
            $today = (int) current_time('w'); // 0 (Sun) - 6 (Sat)
            if (! in_array($today, array_map('intval', $schedule['weekdays']), true)) {
                return false;
            }
        }

        return true;
    }

    /**
     * `loginStatus` is always an inclusion rule (which visitors may see the
     * menu at all). Every other list follows `conditionMode`:
     *  - exclude (default, the original behaviour): hide the menu when the
     *    current request matches any selected rule.
     *  - include: show the menu only where the request matches. Content rules
     *    (pages/posts/categories/tags/post types/WooCommerce pages) are OR-ed
     *    together; user roles and devices are separate dimensions, each of
     *    which must match when it has a selection. With nothing selected the
     *    menu shows everywhere, so flipping the mode alone never hides it.
     */
    private function passes_conditions($conditions): bool
    {
        if (! is_array($conditions)) {
            return true;
        }

        $login_status = $conditions['loginStatus'] ?? 'any';
        if ('logged_in' === $login_status && ! is_user_logged_in()) {
            return false;
        }
        if ('logged_out' === $login_status && is_user_logged_in()) {
            return false;
        }

        $has_content = false;
        foreach (['pages', 'posts', 'categories', 'tags', 'postTypes', 'woocommercePages'] as $key) {
            if (! empty($conditions[$key])) {
                $has_content = true;
                break;
            }
        }
        $has_roles   = ! empty($conditions['userRoles']) && is_array($conditions['userRoles']);
        $has_devices = ! empty($conditions['devices']) && is_array($conditions['devices']);

        $content_match = $has_content && $this->matches_content($conditions);
        $role_match    = $has_roles && $this->matches_roles($conditions['userRoles']);
        $device_match  = $has_devices && $this->matches_devices($conditions['devices']);

        if ('include' === ($conditions['conditionMode'] ?? 'exclude')) {
            return (! $has_content || $content_match)
                && (! $has_roles || $role_match)
                && (! $has_devices || $device_match);
        }

        return ! $content_match && ! $role_match && ! $device_match;
    }

    private function matches_content(array $conditions): bool
    {
        $post_id   = get_queried_object_id();
        $post_type = get_post_type();

        if (! empty($conditions['pages']) && is_page(array_map('absint', $conditions['pages']))) {
            return true;
        }

        if (! empty($conditions['posts']) && is_singular() && in_array($post_id, array_map('absint', $conditions['posts']), true)) {
            return true;
        }

        if (! empty($conditions['postTypes']) && $post_type && in_array($post_type, $conditions['postTypes'], true)) {
            return true;
        }

        if (! empty($conditions['categories']) && is_singular() && has_category(array_map('absint', $conditions['categories']), $post_id)) {
            return true;
        }

        if (! empty($conditions['tags']) && is_singular() && has_tag(array_map('absint', $conditions['tags']), $post_id)) {
            return true;
        }

        if (! empty($conditions['woocommercePages']) && is_array($conditions['woocommercePages']) && $this->is_woocommerce_page($conditions['woocommercePages'])) {
            return true;
        }

        return false;
    }

    private function matches_roles(array $roles): bool
    {
        $user_roles = is_user_logged_in() ? (array) wp_get_current_user()->roles : [];

        return (bool) array_intersect($roles, $user_roles);
    }

    /**
     * Server-side device detection can only tell mobile (wp_is_mobile(),
     * which includes tablets) from desktop.
     */
    private function matches_devices(array $devices): bool
    {
        $is_mobile = wp_is_mobile();

        return ($is_mobile && in_array('mobile', $devices, true))
            || (! $is_mobile && in_array('desktop', $devices, true));
    }

    private function is_woocommerce_page(array $pages): bool
    {
        if (! class_exists('WooCommerce')) {
            return false;
        }

        foreach ($pages as $page) {
            switch ($page) {
                case 'shop':
                    if (function_exists('is_shop') && is_shop()) {
                        return true;
                    }
                    break;
                case 'cart':
                    if (function_exists('is_cart') && is_cart()) {
                        return true;
                    }
                    break;
                case 'checkout':
                    if (function_exists('is_checkout') && is_checkout()) {
                        return true;
                    }
                    break;
                case 'my_account':
                    if (function_exists('is_account_page') && is_account_page()) {
                        return true;
                    }
                    break;
            }
        }

        return false;
    }

    /*--------------------------------------------------------------
    # Renderer — shared by real output and the admin preview endpoint
    --------------------------------------------------------------*/

    /**
     * Builds a floating menu's markup from a config array directly — a pure
     * function of $config (plus a wp_get_nav_menu_items() read for nav_menu
     * mode), no DB write, so it renders unsaved edits just as well as saved
     * ones.
     */
    public function render_markup(int $id, array $config): string
    {
        // Devices tab is Pro — ignore visibility settings left over from a
        // lapsed licence (render_all() and the admin preview both land here).
        if (! wpbean_me_is_pro()) {
            unset($config['hideOnMobile'], $config['hideOnDesktop'], $config['mobileBreakpoint']);
        }

        $mode         = 'nav_menu' === ($config['mode'] ?? 'custom') ? 'nav_menu' : 'custom';
        $display_mode = in_array($config['displayMode'] ?? '', self::DISPLAY_MODES, true) ? $config['displayMode'] : 'icon';

        $skin = in_array($config['skin'] ?? '', self::SKINS, true) ? $config['skin'] : 'classic';
        // Sidebar is a Pro skin — an expired licence falls back to Dock.
        if ('rail' === $skin && ! wpbean_me_is_pro()) {
            $skin = 'dock';
        }
        $this->is_rail = 'rail' === $skin;

        // The Sidebar always renders icon + label (the label is revealed on
        // hover) and keeps nav-menu dropdowns as a tree.
        if ($this->is_rail) {
            $display_mode = 'icon_text';
        }

        $resolved_items = 'nav_menu' === $mode
            ? $this->resolve_nav_menu_items($config, $display_mode)
            : $this->resolve_custom_items($config);

        if (empty($resolved_items)) {
            return '';
        }

        $position    = in_array($config['position'] ?? '', self::POSITIONS, true) ? $config['position'] : 'bottom-right';
        $orientation = ! $this->is_rail && 'horizontal' === ($config['orientation'] ?? '') ? 'horizontal' : 'vertical';
        $shape       = in_array($config['shape'] ?? '', self::SHAPES, true) ? $config['shape'] : 'rounded';

        // The legacy 'round' (50% — a capsule on a wide button) and 'rounded-out' shapes only
        // make sense on circular icon-only buttons. A Text / Icon + Text menu saved before Layout's
        // Shape control was narrowed to Square/Rounded should still pick up Rounded automatically.
        if ('icon' !== $display_mode && ! in_array($shape, ['square', 'rounded'], true)) {
            $shape = 'rounded';
        }

        // The Sidebar is always on screen, so it has no collapse trigger. The
        // trigger is Pro — a free licence never renders it, even if a config
        // saved under an expired licence still has it enabled.
        $trigger   = ! $this->is_rail && wpbean_me_is_pro() && is_array($config['trigger'] ?? null) ? $config['trigger'] : [];
        $has_trigger      = ! empty($trigger['enabled']);
        $trigger_expanded = $has_trigger && 'expanded' === ($trigger['defaultState'] ?? '');
        $animation = is_array($config['animation'] ?? null) ? $config['animation'] : [];
        $scroll    = is_array($config['scroll'] ?? null) ? $config['scroll'] : [];

        $wrapper_classes = [
            'wpbean_me_floating_menu_wrapper',
            'wpbean_me_floating_menu_wrapper_' . $id,
            'wpbean_me_floating_menu_position_' . $position,
            'wpbean_me_floating_menu_orientation_' . $orientation,
            'wpbean_me_floating_menu_shape_' . $shape,
            // The Sidebar gets its own display class so none of the Text /
            // Icon + Text button rules in floating-menu.css apply to it.
            'wpbean_me_floating_menu_display_' . ($this->is_rail ? 'rail' : $display_mode),
            'wpbean_me_floating_menu_skin_' . $skin,
        ];

        if ($this->is_rail) {
            $wrapper_classes[] = 'wpbean_me_floating_menu_rail_' . ('auto' === ($config['railHeight'] ?? '') ? 'auto' : 'full');
            $wrapper_classes[] = 'wpbean_me_floating_menu_rail_reveal_' . ('tooltip' === ($config['railReveal'] ?? '') ? 'tooltip' : 'expand');
            $wrapper_classes[] = 'wpbean_me_floating_menu_rail_side_' . (false !== strpos($position, 'right') ? 'right' : 'left');
        }

        if ('dock' === $skin && 'glass' === ($config['dockStyle'] ?? '')) {
            $wrapper_classes[] = 'wpbean_me_floating_menu_dock_glass';
        }

        // Added server-side (not only by floating-menu.js) so the collapsed
        // speed-dial layout is in place on first paint — no flash of the
        // full menu before the script runs.
        if ($has_trigger) {
            $wrapper_classes[] = 'wpbean_me_floating_menu_has_trigger';
            if ($trigger_expanded) {
                $wrapper_classes[] = 'wpbean_me_floating_menu_wrapper_open';
            }
        }

        if (! empty($config['hideOnMobile'])) {
            $wrapper_classes[] = 'wpbean_me_floating_menu_hide_mobile';
        }
        if (! empty($config['hideOnDesktop'])) {
            $wrapper_classes[] = 'wpbean_me_floating_menu_hide_desktop';
        }
        if (! empty($config['customClass']) && is_string($config['customClass'])) {
            $wrapper_classes[] = sanitize_html_class($config['customClass']);
        }

        $js_config = [
            'id'               => $id,
            'trigger'          => [
                'enabled'        => $has_trigger,
                'defaultState'   => $trigger_expanded ? 'expanded' : 'collapsed',
                'closeOnOutside' => ! array_key_exists('closeOnOutside', $trigger) || ! empty($trigger['closeOnOutside']),
            ],
            'animation'        => [
                'entrance' => $animation['entrance'] ?? 'none',
                'hover'    => $animation['hover'] ?? 'none',
                'speed'    => (int) ($animation['speed'] ?? 300),
            ],
            'scroll'           => [
                'showAfter'        => (int) ($scroll['showAfter'] ?? 0),
                'hideOnScrollDown' => ! empty($scroll['hideOnScrollDown']),
            ],
            'orientation'      => $orientation,
            'position'         => $position,
            'hideOnMobile'     => ! empty($config['hideOnMobile']),
            'hideOnDesktop'    => ! empty($config['hideOnDesktop']),
            'mobileBreakpoint' => (int) ($config['mobileBreakpoint'] ?? 767) ?: 767,
        ];

        $config_attr = wp_json_encode($js_config, JSON_HEX_QUOT | JSON_HEX_APOS);

        ob_start();

        echo '<div class="' . esc_attr(implode(' ', $wrapper_classes)) . '" data-wpbm-floating-config="' . esc_attr($config_attr) . '"' . $this->wrapper_style_attr($config) . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wrapper_style_attr() escapes its output.

        if ($has_trigger) {
            echo $this->trigger_html($id, $trigger, $trigger_expanded); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- trigger_html() escapes every dynamic value itself
        }

        if ($this->is_rail) {
            echo $this->rail_logo_html($config); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- rail_logo_html() escapes every dynamic value itself
        }

        echo '<ul class="wpbean_me_floating_menu_list" id="wpbean_me_floating_menu_list_' . (int) $id . '" style="--wpbm-fm-n:' . count($resolved_items) . '">';

        // Sidebar "Pin to Bottom": the first of the last N top-level items
        // takes the free space above it (margin-top: auto in the CSS).
        $count     = count($resolved_items);
        $pin       = $this->is_rail && 'auto' !== ($config['railHeight'] ?? '') ? max(0, min(5, (int) ($config['railPinBottom'] ?? 0))) : 0;
        $pin_index = $pin > 0 && $pin < $count ? $count - $pin : -1;

        foreach (array_values($resolved_items) as $index => $item) {
            echo $this->render_item_li($item, $display_mode, false, $index, $index === $pin_index); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- render_item_li() escapes every dynamic value itself
        }

        echo '</ul>';
        echo '</div>';

        return ob_get_clean();
    }

    /**
     * Renders one `<li>` — a plain button for a leaf item, or (Text / Icon +
     * Text only, see resolve_nav_menu_items()) an accordion branch for an
     * item carrying `children`: the parent expands its submenu in place on
     * click instead of the children being flattened into separate top-level
     * buttons, mirroring the Accordion Menu feature's own expand-in-place
     * pattern (see accordion.js). A parent with a real URL keeps that as a
     * normal link and gets a small adjoining caret button to toggle the
     * submenu; a placeholder parent (empty or "#" URL — the common WP
     * convention for a dropdown-only menu item) becomes one combined
     * icon+label+caret toggle button instead, so it isn't a dead link.
     *
     * @param array $item {url, label, openNewTab, icon_html, ...color keys, children?}
     * @param bool  $is_subitem Whether $item sits inside another item's submenu — adds
     *                          wpbean_me_floating_menu_subitem so it picks up the seamless-card
     *                          row styling in floating-menu.css instead of a top-level button's
     *                          own shadow/full radius. Always true for every recursive call.
     */
    private function render_item_li(array $item, string $display_mode, bool $is_subitem = false, int $index = -1, bool $pin_start = false): string
    {
        $show_icon  = 'text' !== $display_mode;
        $show_label = 'icon' !== $display_mode;
        $has_kids   = 'icon' !== $display_mode && ! empty($item['children']);
        $url        = trim((string) ($item['url'] ?? ''));
        $is_placeholder = $has_kids && ('' === $url || '#' === $url);
        $target_attr = $item['openNewTab'] ? ' target="_blank" rel="noopener noreferrer"' : '';

        $inner = '';
        $label = trim((string) ($item['label'] ?? ''));
        if ($show_icon && '' !== ($item['icon_html'] ?? '')) {
            $inner .= '<span class="wpbean_me_floating_menu_icon">' . $item['icon_html'] . '</span>';
        } elseif ($this->is_rail && ! $is_subitem) {
            // A collapsed Sidebar shows only icons — an item without one gets
            // its label's first letter so it never renders as an empty tile.
            $initial = '' !== $label ? (function_exists('mb_substr') ? mb_substr($label, 0, 1) : substr($label, 0, 1)) : '•';
            $inner  .= '<span class="wpbean_me_floating_menu_icon"><span class="wpbean_me_floating_menu_icon_initial" aria-hidden="true">' . esc_html(function_exists('mb_strtoupper') ? mb_strtoupper($initial) : strtoupper($initial)) . '</span></span>';
        }
        if ('' !== $label) {
            $inner .= $show_label
                ? '<span class="wpbean_me_floating_menu_label">' . esc_html($label) . '</span>'
                : '<span class="wpbean_me_floating_menu_tooltip">' . esc_html($label) . '</span>';
        }

        $item_classes = ['wpbean_me_floating_menu_item'];
        if ($is_subitem) {
            $item_classes[] = 'wpbean_me_floating_menu_subitem';
        }

        // Current page (or, for a parent, any page in its dropdown) — the Dock
        // skin marks it with its accent dot.
        $is_current   = $this->is_current_url($url);
        $aria_current = $is_current ? ' aria-current="page"' : '';
        if ($is_current || ($has_kids && $this->branch_has_current($item['children']))) {
            $item_classes[] = 'wpbean_me_floating_menu_item_current';
        }
        if ($pin_start) {
            $item_classes[] = 'wpbean_me_floating_menu_item_pin_start';
        }

        // Top-level position: staggers the Sidebar's label reveal and the
        // trigger's speed-dial pop-out.
        $li_style = $index >= 0 ? ' style="--wpbm-fm-i:' . (int) $index . '"' : '';

        if (! empty($item['share'])) {
            return $this->render_share_li($item['share'], $item, $inner, $item_classes, $li_style);
        }

        ob_start();

        if (! $has_kids) {
            echo '<li class="' . esc_attr(implode(' ', $item_classes)) . '"' . $li_style . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $li_style holds only an (int) cast.
            echo '<a href="' . esc_url($item['url']) . '" class="wpbean_me_floating_menu_btn"' . $target_attr . $aria_current . $this->item_style_attr($item) . '>' . $inner . '</a>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $inner built from esc_html()/icon_html(), both pre-escaped
            echo '</li>';

            return ob_get_clean();
        }

        $item_classes[] = 'wpbean_me_floating_menu_item_has_children';
        echo '<li class="' . esc_attr(implode(' ', $item_classes)) . '"' . $li_style . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $li_style holds only an (int) cast.

        $row_class = 'wpbean_me_floating_menu_item_row' . ($is_placeholder ? '' : ' wpbean_me_floating_menu_item_row_split');
        echo '<span class="' . esc_attr($row_class) . '">';

        if ($is_placeholder) {
            $inner .= '<span class="wpbean_me_floating_menu_caret" aria-hidden="true">' . $this->icon_html(['type' => 'fa', 'value' => 'fas fa-chevron-down']) . '</span>';
            echo '<button type="button" class="wpbean_me_floating_menu_btn wpbean_me_floating_menu_toggle" aria-expanded="false"' . $this->item_style_attr($item) . '>' . $inner . '</button>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $inner is pre-escaped
        } else {
            echo '<a href="' . esc_url($item['url']) . '" class="wpbean_me_floating_menu_btn"' . $target_attr . $aria_current . $this->item_style_attr($item) . '>' . $inner . '</a>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $inner is pre-escaped
            echo '<button type="button" class="wpbean_me_floating_menu_caret_toggle" aria-expanded="false" aria-label="' . esc_attr__('Toggle submenu', 'wpb-accordion-menu-or-category') . '"' . $this->item_style_attr($item) . '>' . $this->icon_html(['type' => 'fa', 'value' => 'fas fa-chevron-down']) . '</button>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- icon_html() returns pre-escaped safe markup
        }

        echo '</span>';
        echo '<ul class="wpbean_me_floating_menu_submenu">';
        foreach ($item['children'] as $child) {
            echo $this->render_item_li($child, $display_mode, true); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- recursive call, same pre-escaped guarantees
        }
        echo '</ul>';
        echo '</li>';

        return ob_get_clean();
    }

    /**
     * A Social Share button. Network links open the share dialog (in a popup
     * window when JS is available, otherwise a new tab); Copy Link / Share
     * (native) are <button>s handled by floating-menu.js. The data-* URL and
     * title let the JS work without re-deriving the page.
     */
    private function render_share_li(array $share, array $item, string $inner, array $item_classes, string $li_style): string
    {
        $item_classes[] = 'wpbean_me_floating_menu_item_share';
        $data = ' data-wpbm-fm-share="' . esc_attr($share['network']) . '"'
            . ' data-wpbm-fm-share-url="' . esc_attr($share['url']) . '"'
            . ' data-wpbm-fm-share-title="' . esc_attr($share['title']) . '"';

        $out = '<li class="' . esc_attr(implode(' ', $item_classes)) . '"' . $li_style . '>';
        if ('' === $share['href']) {
            $data .= ' data-wpbm-fm-copied="' . esc_attr__('Link copied!', 'wpb-accordion-menu-or-category') . '"';
            $out  .= '<button type="button" class="wpbean_me_floating_menu_btn wpbean_me_floating_menu_btn_share"' . $data . $this->item_style_attr($item) . '>' . $inner . '</button>';
        } else {
            $target = 'email' === $share['network'] ? '' : ' target="_blank" rel="noopener noreferrer nofollow"';
            $out   .= '<a href="' . esc_url($share['href'], ['http', 'https', 'mailto']) . '" class="wpbean_me_floating_menu_btn wpbean_me_floating_menu_btn_share"' . $target . $data . $this->item_style_attr($item) . '>' . $inner . '</a>';
        }
        $out .= '</li>';

        return $out;
    }

    /**
     * Whether $url points at the page being viewed (host + path, trailing
     * slash and fragment ignored; a link's query string must match too when
     * it has one). Empty / "#" links never match. Always false during REST
     * (the admin live preview), where the request URL is the REST route.
     */
    private function is_current_url(string $url): bool
    {
        if ('' === $url || '#' === $url[0] || (defined('REST_REQUEST') && REST_REQUEST)) {
            return false;
        }

        if (null === $this->current_url) {
            $host = isset($_SERVER['HTTP_HOST']) ? sanitize_text_field(wp_unslash($_SERVER['HTTP_HOST'])) : '';
            $uri  = isset($_SERVER['REQUEST_URI']) ? esc_url_raw(wp_unslash($_SERVER['REQUEST_URI'])) : '';
            $this->current_url = $host . $uri;
        }

        $normalise = static function (string $value, bool $keep_query): string {
            $parts = wp_parse_url($value);
            if (false === $parts) {
                return '';
            }
            $out = strtolower($parts['host'] ?? '') . '/' . trim($parts['path'] ?? '', '/');
            if ($keep_query && ! empty($parts['query'])) {
                $out .= '?' . $parts['query'];
            }
            return $out;
        };

        $link_parts = wp_parse_url($url);
        if (false === $link_parts) {
            return false;
        }
        // Relative link → resolve against this site.
        if (empty($link_parts['host'])) {
            $url = home_url('/' . ltrim($url, '/'));
        }

        $has_query = ! empty($link_parts['query']);

        return $normalise($url, $has_query) === $normalise('//' . $this->current_url, $has_query);
    }

    private function branch_has_current(array $children): bool
    {
        foreach ($children as $child) {
            if ($this->is_current_url(trim((string) ($child['url'] ?? '')))) {
                return true;
            }
            if (! empty($child['children']) && $this->branch_has_current($child['children'])) {
                return true;
            }
        }

        return false;
    }

    /*--------------------------------------------------------------
    # Item resolution
    --------------------------------------------------------------*/

    private function resolve_custom_items(array $config): array
    {
        $items    = is_array($config['items'] ?? null) ? $config['items'] : [];
        $resolved = [];

        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }

            $share = null;
            if ('share' === ($item['action'] ?? 'link')) {
                $share = $this->resolve_share($item);
                if (null === $share) {
                    continue;
                }
            } elseif (empty($item['url'])) {
                continue;
            }

            $icon = is_array($item['icon'] ?? null) ? $item['icon'] : [];

            $resolved[] = [
                'url'              => $share ? $share['href'] : $item['url'],
                'share'            => $share,
                'label'            => $item['label'] ?? '',
                'openNewTab'       => $share ? false : ! empty($item['openNewTab']),
                'icon_html'        => $this->icon_html($icon),
                'bgColor'          => $item['bgColor'] ?? '#18181b',
                'bgColorHover'     => $item['bgColorHover'] ?? '#2b2b31',
                'iconColor'        => $item['iconColor'] ?? '#f4f4f5',
                'iconColorHover'   => $item['iconColorHover'] ?? '#ffffff',
                'tooltipBgColor'   => $item['tooltipBgColor'] ?? '#18181b',
                'tooltipTextColor' => $item['tooltipTextColor'] ?? '#f4f4f5',
            ];
        }

        return $resolved;
    }

    /**
     * Builds a Social Share button's target. Returns null for an unknown
     * network so the button is skipped rather than rendered dead.
     *
     * @return array|null {network, href, url, title} — href is the network's
     *                    share link ('' for the JS-handled copy/native).
     */
    private function resolve_share(array $item): ?array
    {
        $network = (string) ($item['shareNetwork'] ?? '');
        if (! array_key_exists($network, self::SHARE_NETWORKS)) {
            return null;
        }

        $target = $this->share_target();
        $custom = trim((string) ($item['shareUrl'] ?? ''));
        $url    = '' !== $custom ? $custom : $target['url'];
        $title  = $target['title'];

        $template = self::SHARE_NETWORKS[$network];
        $href     = null === $template ? '' : strtr($template, [
            '{url}'   => rawurlencode($url),
            '{title}' => rawurlencode($title),
        ]);

        return [
            'network' => $network,
            'href'    => $href,
            'url'     => $url,
            'title'   => $title,
        ];
    }

    /**
     * The page a Social Share button shares: the queried post's permalink
     * and title on singular views, otherwise the requested URL and document
     * title. The admin live preview (REST) has no page, so it uses the home
     * page. Filter: wpbean_me_floating_menu_share_target.
     */
    private function share_target(): array
    {
        if (null !== $this->share_target) {
            return $this->share_target;
        }

        if (defined('REST_REQUEST') && REST_REQUEST) {
            $url   = home_url('/');
            $title = get_bloginfo('name');
        } elseif (is_singular()) {
            $url   = (string) get_permalink();
            $title = wp_strip_all_tags(get_the_title());
        } else {
            $uri   = isset($_SERVER['REQUEST_URI']) ? esc_url_raw(wp_unslash($_SERVER['REQUEST_URI'])) : '/';
            $url   = home_url(remove_query_arg(['replytocom'], $uri));
            $title = wp_get_document_title();
        }

        $target = apply_filters('wpbean_me_floating_menu_share_target', [
            'url'   => $url,
            'title' => html_entity_decode((string) $title, ENT_QUOTES, get_bloginfo('charset')),
        ]);

        return $this->share_target = [
            'url'   => esc_url_raw((string) ($target['url'] ?? $url)),
            'title' => (string) ($target['title'] ?? $title),
        ];
    }

    /**
     * "Use an existing nav menu" mode — every item shares one style
     * (sharedItemStyle) and, when available, reuses the icon already
     * configured on that menu item via the Menu Icons feature
     * (wpbean_me_get_menu_item_icon_html()) — Icon Only mode falls back to a
     * generic link icon when none is set (a button needs something to show),
     * Text / Icon + Text modes simply omit the icon and rely on the label.
     *
     * Icon Only flattens every item (parents and children alike) into one
     * top-level list in menu_order, same as before — a stack of unlabeled
     * icon buttons has no room for a nested dropdown. Text / Icon + Text
     * instead builds a real parent → children tree from each item's
     * `menu_item_parent`, so a menu item with a WP dropdown renders as an
     * accordion branch (see render_item_li()) rather than spilling its
     * children out as separate top-level buttons.
     */
    private function resolve_nav_menu_items(array $config, string $display_mode): array
    {
        $menu_id = absint($config['navMenuId'] ?? 0);
        if (! $menu_id) {
            return [];
        }

        $menu_items = wp_get_nav_menu_items($menu_id);
        if (empty($menu_items) || is_wp_error($menu_items)) {
            return [];
        }

        usort($menu_items, static function ($a, $b) {
            return (int) $a->menu_order <=> (int) $b->menu_order;
        });

        $shared = is_array($config['sharedItemStyle'] ?? null) ? $config['sharedItemStyle'] : [];

        if ('icon' === $display_mode) {
            $resolved = [];
            foreach ($menu_items as $menu_item) {
                $resolved_item = $this->build_nav_menu_item($menu_item, $shared, $display_mode);
                if (null !== $resolved_item) {
                    $resolved[] = $resolved_item;
                }
            }

            return $resolved;
        }

        $by_parent = [];
        foreach ($menu_items as $menu_item) {
            $by_parent[(int) $menu_item->menu_item_parent][] = $menu_item;
        }

        $build_branch = function (int $parent_id) use (&$build_branch, $by_parent, $shared, $display_mode) {
            $branch = [];
            foreach ($by_parent[$parent_id] ?? [] as $menu_item) {
                $resolved_item = $this->build_nav_menu_item($menu_item, $shared, $display_mode);
                if (null === $resolved_item) {
                    continue;
                }
                $resolved_item['children'] = $build_branch((int) $menu_item->ID);
                $branch[] = $resolved_item;
            }

            return $branch;
        };

        return $build_branch(0);
    }

    /**
     * Resolves one wp_get_nav_menu_items() row into the item shape
     * render_item_li() expects, or null when it has no URL to link to
     * (mirrors the previous inline skip in resolve_nav_menu_items()).
     *
     * The generic "fa-link" fallback only applies in Icon Only mode, where a
     * button with no icon would otherwise render empty — Text / Icon + Text
     * modes always show the label, so an item with no Menu Icons icon set
     * simply renders without an icon (render_item_li() skips the icon span
     * when icon_html is '').
     */
    private function build_nav_menu_item($menu_item, array $shared, string $display_mode): ?array
    {
        if (empty($menu_item->url)) {
            return null;
        }

        $icon_html = function_exists('wpbean_me_get_menu_item_icon_html')
            ? wpbean_me_get_menu_item_icon_html((int) $menu_item->ID)
            : '';

        if ('' === $icon_html) {
            $icon_html = 'icon' === $display_mode
                ? $this->icon_html(['type' => 'fa', 'value' => 'fas fa-link'])
                : '';
        } else {
            $icon_html = wp_kses_post($icon_html);
        }

        return [
            'url'              => $menu_item->url,
            'label'            => $menu_item->title,
            'openNewTab'       => false,
            'icon_html'        => $icon_html,
            'bgColor'          => $shared['bgColor'] ?? '#18181b',
            'bgColorHover'     => $shared['bgColorHover'] ?? '#2b2b31',
            'iconColor'        => $shared['iconColor'] ?? '#f4f4f5',
            'iconColorHover'   => $shared['iconColorHover'] ?? '#ffffff',
            'tooltipBgColor'   => $shared['tooltipBgColor'] ?? '#18181b',
            'tooltipTextColor' => $shared['tooltipTextColor'] ?? '#f4f4f5',
        ];
    }

    /**
     * @param array $icon {type: 'fa'|'svg', value: string}
     * @return string Pre-escaped safe HTML, ready for a raw echo.
     */
    private function icon_html(array $icon): string
    {
        $type  = $icon['type'] ?? 'fa';
        $value = $icon['value'] ?? '';

        if ('' === $value || ! is_string($value)) {
            return '';
        }

        if ('svg' === $type) {
            // The stored value is either raw inline <svg> markup or a Media
            // Library URL (the "Custom SVG" picker uploads a file and stores
            // its URL) — render whichever it is.
            if (false !== stripos($value, '<svg')) {
                return wp_kses($value, self::svg_allowed_html());
            }

            return '<img src="' . esc_url($value) . '" alt="" class="wpbean_me_floating_menu_svg_icon" loading="lazy" />';
        }

        wpbean_me_enqueue_icon_font_for_class($value);

        return '<i class="' . esc_attr($value) . '" aria-hidden="true"></i>';
    }

    /**
     * Built-in Expand / Collapse button icons (24x24, currentColor).
     * Mirrored by src/features/floating-menu/admin/floatingMenuDetails/constants/triggerIcons.jsx.
     */
    private const TRIGGER_ICONS = [
        'plus'         => '<path class="s" d="M12 5v14M5 12h14"/>',
        'close'        => '<path class="s" d="M6.5 6.5l11 11M17.5 6.5l-11 11"/>',
        'minus'        => '<path class="s" d="M5 12h14"/>',
        'menu'         => '<path class="s" d="M4 7h16M4 12h16M4 17h16"/>',
        'menu-alt'     => '<path class="s" d="M4 7h16M4 12h11M4 17h7"/>',
        'grid'         => '<rect class="f" x="4" y="4" width="6.5" height="6.5" rx="2"/><rect class="f" x="13.5" y="4" width="6.5" height="6.5" rx="2"/><rect class="f" x="4" y="13.5" width="6.5" height="6.5" rx="2"/><rect class="f" x="13.5" y="13.5" width="6.5" height="6.5" rx="2"/>',
        'dots'         => '<circle class="f" cx="5" cy="12" r="2"/><circle class="f" cx="12" cy="12" r="2"/><circle class="f" cx="19" cy="12" r="2"/>',
        'share'        => '<circle class="s" cx="18" cy="5.5" r="2.5"/><circle class="s" cx="6" cy="12" r="2.5"/><circle class="s" cx="18" cy="18.5" r="2.5"/><path class="s" d="M8.2 10.8l7.6-4.1M8.2 13.2l7.6 4.1"/>',
        'chat'         => '<path class="s" d="M20 11.5a8 8 0 0 1-11.6 7.1L4 20l1.4-4.2A8 8 0 1 1 20 11.5z"/>',
        'sparkle'      => '<path class="s" d="M11 4l1.8 4.7L17.5 10.5l-4.7 1.8L11 17l-1.8-4.7L4.5 10.5l4.7-1.8z"/><path class="s" d="M18.5 15.5v4M16.5 17.5h4"/>',
        'chevron-up'   => '<path class="s" d="M6 15l6-6 6 6"/>',
        'chevron-down' => '<path class="s" d="M6 9l6 6 6-6"/>',
    ];

    /**
     * Normalises a stored trigger icon to a built-in slug. Configs saved
     * before the SVG set hold a Font Awesome class ("fas fa-plus") — map it
     * to the closest shape. Mirrors triggerIconSlug() in triggerIcons.jsx.
     */
    public static function trigger_icon_slug($value, string $fallback): string
    {
        if (! is_string($value) || '' === $value) {
            return $fallback;
        }
        if (isset(self::TRIGGER_ICONS[$value])) {
            return $value;
        }

        $map = [
            '/times|xmark|close/'                   => 'close',
            '/minus/'                               => 'minus',
            '/plus/'                                => 'plus',
            '/bars|navicon|hamburger/'              => 'menu',
            '/ellipsis/'                            => 'dots',
            '/grip|th-large|\bfa-th\b|table-cells/' => 'grid',
            '/share/'                               => 'share',
            '/comment|message/'                     => 'chat',
            '/(chevron|angle|caret)-up/'            => 'chevron-up',
            '/(chevron|angle|caret)-down/'          => 'chevron-down',
            '/star|magic|wand/'                     => 'sparkle',
        ];
        foreach ($map as $pattern => $slug) {
            if (preg_match($pattern, $value)) {
                return $slug;
            }
        }

        return $fallback;
    }

    private static function trigger_icon_svg(string $slug): string
    {
        $body = self::TRIGGER_ICONS[$slug] ?? self::TRIGGER_ICONS['plus'];
        $body = str_replace(
            ['class="s"', 'class="f"'],
            ['fill="none" stroke="currentColor" stroke-width="2.25" stroke-linecap="round" stroke-linejoin="round"', 'fill="currentColor"'],
            $body
        );

        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="24" height="24" class="wpbean_me_floating_menu_trigger_svg" aria-hidden="true" focusable="false">' . $body . '</svg>';
    }

    /*--------------------------------------------------------------
    # Inline style attributes
    --------------------------------------------------------------*/

    /**
     * Trigger (Pro): the expand/collapse button. Its own size/colors are set
     * as the same --wpbm-fm-* custom properties the item buttons read, scoped
     * to the button, so every existing button/shape/hover rule applies as-is.
     * With a Close Icon both icons are printed and crossfade; without one the
     * open icon turns 45deg (a "+" becomes an "x").
     */
    private function trigger_html(int $id, array $trigger, bool $expanded): string
    {
        $hex   = '/^(#[0-9a-fA-F]{3,8}|rgba?\([\d.,\s]+\))$/';
        $color = static function ($value, string $fallback) use ($hex): string {
            return is_string($value) && preg_match($hex, $value) ? $value : $fallback;
        };

        $style = [
            '--wpbm-fm-size:' . max(32, min(120, (int) ($trigger['size'] ?? 60))) . 'px',
            '--wpbm-fm-icon-size:' . max(10, min(60, (int) ($trigger['iconSize'] ?? 22))) . 'px',
            '--wpbm-fm-bg:' . $color($trigger['bgColor'] ?? '', '#18181b'),
            '--wpbm-fm-bg-hover:' . $color($trigger['bgColorHover'] ?? '', '#2b2b31'),
            '--wpbm-fm-icon-color:' . $color($trigger['iconColor'] ?? '', '#ffffff'),
            '--wpbm-fm-icon-hover:' . $color($trigger['iconColor'] ?? '', '#ffffff'),
        ];

        $classes = ['wpbean_me_floating_menu_trigger'];
        if ('inherit' !== ($trigger['shape'] ?? 'circle')) {
            $classes[] = 'wpbean_me_floating_menu_trigger_circle';
        }

        // Built-in inline SVGs — never an icon font, so a menu whose items
        // all use uploaded SVG icons doesn't pull in Font Awesome just for
        // the trigger. Legacy FA class values are mapped to the nearest slug.
        $open_icon  = self::trigger_icon_svg(self::trigger_icon_slug($trigger['icon'] ?? '', 'plus'));
        $close_raw  = trim((string) ($trigger['closeIcon'] ?? ''));
        $icons      = '<span class="wpbean_me_floating_menu_trigger_icon wpbean_me_floating_menu_trigger_icon_open">' . $open_icon . '</span>';
        if ('' !== $close_raw) {
            $classes[] = 'wpbean_me_floating_menu_trigger_has_close';
            $icons    .= '<span class="wpbean_me_floating_menu_trigger_icon wpbean_me_floating_menu_trigger_icon_close" aria-hidden="true">' . self::trigger_icon_svg(self::trigger_icon_slug($close_raw, 'close')) . '</span>';
        }

        // Optional hover tooltip — shown only while collapsed (see the
        // trigger tooltip rule in floating-menu.scss); doubles as the
        // button's accessible name.
        $tooltip = trim((string) ($trigger['tooltip'] ?? ''));
        if ('' !== $tooltip) {
            $icons .= '<span class="wpbean_me_floating_menu_tooltip wpbean_me_floating_menu_trigger_tooltip" aria-hidden="true">' . esc_html($tooltip) . '</span>';
        }

        return '<button type="button" class="' . esc_attr(implode(' ', $classes)) . '"'
            . ' aria-expanded="' . ($expanded ? 'true' : 'false') . '"'
            . ' aria-controls="wpbean_me_floating_menu_list_' . (int) $id . '"'
            . ' aria-label="' . esc_attr('' !== $tooltip ? $tooltip : __('Toggle menu', 'wpb-accordion-menu-or-category')) . '"'
            . ' style="' . esc_attr(implode(';', $style)) . '">'
            . $icons
            . '</button>';
    }

    /**
     * Gap between buttons. An icon-only Classic speed dial gets a roomier gap
     * that scales with Button Size (at least half a button), so the popped-out
     * items breathe like a FAB menu; the Spacing setting still acts as the
     * minimum. Dock bars and Text / Icon + Text lists keep Spacing as-is.
     */
    private function spacing_px(array $config): int
    {
        $spacing = (int) ($config['spacing'] ?? 10);
        $dial    = ! $this->is_rail
            && wpbean_me_is_pro()
            && ! empty($config['trigger']['enabled'])
            && 'dock' !== ($config['skin'] ?? '')
            && 'icon' === ($config['displayMode'] ?? 'icon');

        return $dial ? max($spacing, (int) round((int) ($config['buttonSize'] ?? 50) * 0.5)) : $spacing;
    }

    private function wrapper_style_attr(array $config): string
    {
        $declarations = [
            '--wpbm-fm-offset-x:' . (int) ($config['offsetX'] ?? 20) . 'px',
            '--wpbm-fm-offset-y:' . (int) ($config['offsetY'] ?? 20) . 'px',
            '--wpbm-fm-size:' . (int) ($config['buttonSize'] ?? 50) . 'px',
            '--wpbm-fm-icon-size:' . (int) ($config['iconSize'] ?? 20) . 'px',
            '--wpbm-fm-spacing:' . $this->spacing_px($config) . 'px',
            '--wpbm-fm-zindex:' . (int) ($config['zIndex'] ?? 999),
            '--wpbm-fm-label-size:' . (int) ($config['labelFontSize'] ?? 14) . 'px',
            '--wpbm-fm-label-weight:' . (int) ($config['labelFontWeight'] ?? 600),
            '--wpbm-fm-label-spacing:' . (is_numeric($config['labelLetterSpacing'] ?? null) ? (float) $config['labelLetterSpacing'] : 0.1) . 'px',
            '--wpbm-fm-label-transform:' . (in_array($config['labelTextTransform'] ?? '', self::LABEL_TEXT_TRANSFORMS, true) ? $config['labelTextTransform'] : 'none'),
            '--wpbm-fm-label-padding-x:' . (int) ($config['labelPaddingX'] ?? 18) . 'px',
            '--wpbm-fm-label-padding-y:' . (int) ($config['labelPaddingY'] ?? 12) . 'px',
            '--wpbm-fm-label-gap:' . (int) ($config['labelIconGap'] ?? 12) . 'px',
            '--wpbm-fm-radius:' . (int) ($config['borderRadius'] ?? 12) . 'px',
            // Read by the speed-dial list (min-width/height) so items line up
            // with the trigger's centre.
            '--wpbm-fm-trigger-size:' . max(32, min(120, (int) ($config['trigger']['size'] ?? 60))) . 'px',
        ];

        if ('dock' === ($config['skin'] ?? '')) {
            $hex = '/^(#[0-9a-fA-F]{3,8}|rgba?\([\d.,\s]+\))$/';
            $bg     = is_string($config['dockBgColor'] ?? null) && preg_match($hex, $config['dockBgColor']) ? $config['dockBgColor'] : '#18181b';
            $accent = is_string($config['dockAccentColor'] ?? null) && preg_match($hex, $config['dockAccentColor']) ? $config['dockAccentColor'] : '#f4511e';
            $declarations[] = '--wpbm-fm-dock-bg:' . $bg;
            $declarations[] = '--wpbm-fm-dock-accent:' . $accent;
            if ('glass' === ($config['dockStyle'] ?? '')) {
                $declarations[] = '--wpbm-fm-dock-tint:' . max(0, min(100, (int) ($config['dockGlassOpacity'] ?? 82))) . '%';
                $declarations[] = '--wpbm-fm-dock-blur:' . max(0, min(60, (int) ($config['dockGlassBlur'] ?? 30))) . 'px';
            }
        }

        if ($this->is_rail) {
            $hex    = '/^(#[0-9a-fA-F]{3,8}|rgba?\([\d.,\s]+\))$/';
            $bg     = is_string($config['railBgColor'] ?? null) && preg_match($hex, $config['railBgColor']) ? $config['railBgColor'] : '#070826';
            $bg2    = is_string($config['railBgColor2'] ?? null) && preg_match($hex, $config['railBgColor2']) ? $config['railBgColor2'] : $bg;
            $accent = is_string($config['railAccentColor'] ?? null) && preg_match($hex, $config['railAccentColor']) ? $config['railAccentColor'] : '#3f4cf6';
            $width  = max(56, min(120, (int) ($config['railWidth'] ?? 76)));
            $declarations[] = '--wpbm-fm-rail-bg:' . $bg;
            $declarations[] = '--wpbm-fm-rail-bg-2:' . $bg2;
            $declarations[] = '--wpbm-fm-rail-accent:' . $accent;
            $declarations[] = '--wpbm-fm-rail-w:' . $width . 'px';
            $declarations[] = '--wpbm-fm-rail-w-open:' . max($width, min(420, (int) ($config['railExpandedWidth'] ?? 240))) . 'px';
            $declarations[] = '--wpbm-fm-rail-logo-h:' . max(16, min(80, (int) ($config['railLogoHeight'] ?? 32))) . 'px';
        }

        if (array_key_exists('shadow', $config) && empty($config['shadow'])) {
            $declarations[] = '--wpbm-fm-shadow:none';
            $declarations[] = '--wpbm-fm-dock-shadow:none';
        }

        return ' style="' . esc_attr(implode(';', $declarations)) . '"';
    }

    /**
     * Sidebar logo: a compact mark shown while the sidebar is collapsed and,
     * when it expands, either a wide wordmark image (crossfades in over the
     * mark) or the site name beside the mark.
     *
     * - site:   mark = Site Icon, wordmark = the theme's Custom Logo.
     * - custom: mark = Collapsed Logo upload (falls back to the main upload),
     *           wordmark = Logo upload.
     * With no image at all the mark is the site name's first letter.
     */
    private function rail_logo_html(array $config): string
    {
        $source = $config['railLogo'] ?? 'site';
        if ('none' === $source) {
            return '';
        }

        $site_name = (string) get_bloginfo('name');
        $mark_url  = '';
        $full_url  = '';

        if ('custom' === $source) {
            $full_url = (string) ($config['railLogoImage']['url'] ?? '');
            $mark_url = (string) ($config['railLogoIcon']['url'] ?? '');
        } else {
            $logo_id  = (int) get_theme_mod('custom_logo');
            $full_url = $logo_id ? (string) wp_get_attachment_image_url($logo_id, 'medium') : '';
            $mark_url = (string) get_site_icon_url(96);
        }

        $has_wordmark = '' !== $full_url && '' !== $mark_url && $full_url !== $mark_url;
        if ('' === $mark_url) {
            $mark_url = $full_url; // one image does both jobs, scaled to fit
        }

        if ('' !== $mark_url) {
            $mark = '<img src="' . esc_url($mark_url) . '" alt="" loading="lazy" />';
        } else {
            $initial = '' !== $site_name ? (function_exists('mb_substr') ? mb_substr($site_name, 0, 1) : substr($site_name, 0, 1)) : 'W';
            $mark    = '<span class="wpbean_me_floating_menu_logo_initial">' . esc_html(function_exists('mb_strtoupper') ? mb_strtoupper($initial) : strtoupper($initial)) . '</span>';
        }

        $classes = 'wpbean_me_floating_menu_logo' . ($has_wordmark ? ' wpbean_me_floating_menu_logo_has_wordmark' : '');

        $out  = '<a class="' . esc_attr($classes) . '" href="' . esc_url(home_url('/')) . '" aria-label="' . esc_attr($site_name) . '">';
        $out .= '<span class="wpbean_me_floating_menu_logo_mark">' . $mark . '</span>';
        $out .= $has_wordmark
            ? '<span class="wpbean_me_floating_menu_logo_full"><img src="' . esc_url($full_url) . '" alt="" loading="lazy" /></span>'
            : '<span class="wpbean_me_floating_menu_logo_text">' . esc_html($site_name) . '</span>';
        $out .= '</a>';

        return $out;
    }

    private function item_style_attr(array $item): string
    {
        $declarations = [
            '--wpbm-fm-bg:' . ($item['bgColor'] ?? '#18181b'),
            '--wpbm-fm-bg-hover:' . ($item['bgColorHover'] ?? '#2b2b31'),
            '--wpbm-fm-icon-color:' . ($item['iconColor'] ?? '#f4f4f5'),
            '--wpbm-fm-icon-hover:' . ($item['iconColorHover'] ?? '#ffffff'),
            '--wpbm-fm-tooltip-bg:' . ($item['tooltipBgColor'] ?? '#18181b'),
            '--wpbm-fm-tooltip-color:' . ($item['tooltipTextColor'] ?? '#f4f4f5'),
        ];

        return ' style="' . esc_attr(implode(';', $declarations)) . '"';
    }
}
