<?php

if (! defined('ABSPATH')) {
    exit;
}

/**
 * Automatically appends a WooCommerce cart item to every registered nav menu
 * location selected in the Menu Cart settings modal (see
 * WPBean_ME_REST_Menu_Cart_Settings_Controller), the same "automatic
 * injection" approach WPBean_ME_Menu_Icons_Auto_Render uses — no shortcode,
 * no manual menu-item placement.
 *
 * Bails out entirely when WooCommerce isn't active (wpbean_me_is_woocommerce_active()).
 * Pro-only behaviour (dropdown flyout, live AJAX updates, custom icon,
 * content template, text/link overrides, advanced CSS classes) is re-checked
 * here against wpbean_me_is_pro() as a second gate, since
 * WPBean_ME_REST_Menu_Cart_Settings_Controller::sanitize() already resets
 * those keys to their defaults for a free licence on save — this just
 * protects settings saved while the site was still on a Pro licence.
 */
class WPBean_ME_Menu_Cart_Auto_Render
{
    /** @var array|null Memoized settings for this request. */
    private $settings = null;

    /**
     * wp_nav_menu() args of the menu currently being rendered, so the
     * theme's own nav_menu_link_attributes/nav_menu_css_class callbacks see
     * the same $args they get for every other item. Null during
     * wc-cart-fragments AJAX refreshes (no menu render) — theme_classes()
     * then falls back to a minimal args object.
     *
     * @var object|null
     */
    private $current_args = null;

    public function __construct()
    {
        if (! wpbean_me_is_woocommerce_active()) {
            return;
        }

        add_action('wp_enqueue_scripts', array($this, 'register_assets'));
        // Priority 20: after WooCommerce's own wp_enqueue_scripts callback
        // (default priority 10) has registered 'wc-cart-fragments', so the
        // handle already exists by the time we try to force-enqueue it.
        add_action('wp_enqueue_scripts', array($this, 'maybe_force_cart_fragments'), 20);
        add_filter('wp_nav_menu_items', array($this, 'inject_cart_item'), 20, 2);
        add_filter('woocommerce_add_to_cart_fragments', array($this, 'add_cart_fragments'));

        // See namespace_fragment_cache_key() below for why these are needed.
        add_filter('woocommerce_cart_hash_key', array($this, 'namespace_fragment_cache_key'));
        add_filter('woocommerce_cart_fragment_name', array($this, 'namespace_fragment_cache_key'));
    }

    /**
     * wc-cart-fragments.js caches the last-fetched fragments HTML in
     * sessionStorage and, on every page load, reuses that cached copy
     * instead of asking the server again — *as long as the cart's contents
     * (its "cart hash") haven't changed*. That's the right call for
     * WooCommerce's own use case (a mini-cart widget that only ever changes
     * when the cart itself does), but our badge/flyout also change whenever
     * a Menu Cart *setting* changes (icon, display mode, custom template,
     * text overrides…) — something that cart hash knows nothing about. Net
     * effect: save a new icon in the modal, reload the page, and the badge
     * still shows the old one — not because the server rendered it wrong
     * (it never does — settings are read fresh from the DB on every
     * request), but because the client-side JS immediately overwrites that
     * correct markup with its stale sessionStorage copy right after the
     * page loads.
     *
     * Folding a short fingerprint of the current settings into both
     * sessionStorage key names WooCommerce uses (via these two filters)
     * means a settings change effectively changes the cache "namespace":
     * the old cached entry becomes unreachable, cart-fragments.js finds
     * nothing under the new key, and falls back to a fresh AJAX fetch —
     * which reflects the new settings, same as the server-rendered HTML
     * already did. Once fetched, that fresh copy is cached under the new
     * key and reused normally until the settings change again.
     */
    public function namespace_fragment_cache_key(string $key): string
    {
        return $key . '_wpbmcart' . $this->settings_fingerprint();
    }

    private function settings_fingerprint(): string
    {
        return substr(md5(wp_json_encode($this->settings())), 0, 8);
    }

    /**
     * WooCommerce only auto-enqueues its own 'wc-cart-fragments' script on
     * pages *other than* the Cart/Checkout pages — it assumes those pages
     * re-render their own totals and don't need a fragment refresh. But our
     * badge lives in the site's nav menu, which is still visible alongside
     * the Cart table on the Cart page itself, so without forcing this script
     * to load there too, removing/updating an item on the Cart page (an
     * AJAX action) never refreshes our badge — it's left showing the
     * pre-update count until a full page reload. Only needed when "Live
     * Updates" is actually on, to avoid loading it for nothing otherwise.
     *
     * Also force-enqueues 'wc-add-to-cart': that script (not
     * 'wc-cart-fragments') is what binds the click handler for the flyout's
     * per-item `.remove_from_cart_button` (see render_flyout()). WooCommerce
     * only auto-enqueues it when "Ajax add to cart buttons on archives" is
     * turned on, so without forcing it here the remove (×) icon would silently
     * do nothing on any page where that setting is off.
     *
     * 'wc-cart-fragments' is also forced whenever "Always Show" is off
     * (regardless of licence/Live Updates): with the item hidden until the
     * cart has something in it, add_cart_fragments() needs that script's
     * AJAX refresh to reveal (or re-hide) the `<li>` the moment the cart's
     * contents change — see the $needs_reveal branch there.
     */
    public function maybe_force_cart_fragments(): void
    {
        $settings = $this->settings();
        $live_updates = $this->is_pro() && $settings['live_updates'];

        if (! $live_updates && $settings['always_show']) {
            return;
        }

        wp_enqueue_script('wc-cart-fragments');

        if ($live_updates) {
            wp_enqueue_script('wc-add-to-cart');
        }
    }

    /**
     * Registers the frontend assets and, when at least one configured menu
     * location actually has a menu assigned, enqueues them right away.
     * Unlike the Accordion Menu shortcodes (which enqueue from their own
     * render callback), wp_nav_menu() typically runs in header.php *after*
     * wp_head() has already fired — enqueuing the stylesheet that late would
     * miss the standard wp_head print pass, so this decides eagerly instead.
     * inject_cart_item() still calls wp_enqueue_style()/_script() too, as a
     * harmless no-op safety net for setups where that isn't true.
     */
    public function register_assets(): void
    {
        $assets_url  = WPBean_ME_URL . '/includes/features/menu-cart/frontend/assets';
        $assets_path = WPBean_ME_PATH . '/includes/features/menu-cart/frontend/assets';

        $asset_file = $assets_path . '/menu-cart.asset.php';
        $asset      = file_exists($asset_file) ? include $asset_file : array(
            'dependencies' => array(),
            'version'      => WPBean_ME_VERSION,
        );

        wp_register_script(
            'wpbean_me_menu_cart_script',
            $assets_url . '/menu-cart.js',
            $asset['dependencies'],
            $asset['version'],
            true
        );

        wp_register_style(
            'wpbean_me_menu_cart_style',
            $assets_url . '/menu-cart.css',
            array(),
            $asset['version']
        );

        $settings = $this->settings();
        foreach ($settings['menu_locations'] as $location) {
            if (has_nav_menu($location)) {
                $this->enqueue_assets();
                break;
            }
        }
    }

    private function settings(): array
    {
        if ($this->settings === null) {
            $this->settings = WPBean_ME_REST_Menu_Cart_Settings_Controller::get_settings_option();
        }
        return $this->settings;
    }

    private function is_pro(): bool
    {
        return wpbean_me_is_pro();
    }

    /**
     * Builds a CSS `padding` shorthand value from the Style tab's
     * { top, right, bottom, left, unit } setting. Returns '' (omitted
     * entirely by wpbean_me_css_vars_style()) when every side is blank, so
     * sites that never touch the Style tab get no --wpbm-cart-padding
     * override and menu-cart.scss's own default takes over. Any side left
     * blank while another is set falls back to 0 for that side, matching
     * plain CSS `padding: <top> <right> <bottom> <left>` shorthand semantics.
     */
    private function padding_css(array $padding): string
    {
        $sides = array('top', 'right', 'bottom', 'left');
        $has_value = false;
        foreach ($sides as $side) {
            if (isset($padding[$side]) && '' !== $padding[$side]) {
                $has_value = true;
                break;
            }
        }

        if (! $has_value) {
            return '';
        }

        $unit = $padding['unit'] ?: 'px';
        $values = array_map(function ($side) use ($padding, $unit) {
            $v = $padding[$side] ?? '';
            return ('' !== $v ? $v : '0') . $unit;
        }, $sides);

        return implode(' ', $values);
    }

    /**
     * wp_nav_menu_items filter — $args->theme_location tells us which
     * registered location is currently rendering so we only append to the
     * ones selected in settings.
     *
     * Always renders the `<li>`, even when "Always Show" is off and the
     * cart is currently empty — render_menu_item() marks it hidden (CSS
     * `display: none` via .wpbean-me-cart-item--hidden) in that case rather
     * than omitting it outright. Keeping a hidden placeholder in the DOM is
     * what lets add_cart_fragments() reveal it via a normal wc-cart-fragments
     * AJAX refresh the moment the first item is added — an element that was
     * never rendered at all has nothing for that fragment swap to replace,
     * which is why it previously took a full page reload to appear.
     */
    public function inject_cart_item(string $items, $args): string
    {
        $settings = $this->settings();

        if (empty($args->theme_location) || ! in_array($args->theme_location, $settings['menu_locations'], true)) {
            return $items;
        }

        if (is_admin() && ! wp_doing_ajax()) {
            return $items;
        }

        $this->enqueue_assets();

        $this->current_args = $args;

        return $items . $this->render_menu_item($settings);
    }

    private function enqueue_assets(): void
    {
        wp_enqueue_style('wpbean_me_menu_cart_style');
        wp_enqueue_script('wpbean_me_menu_cart_script');
    }

    /**
     * Renders the full `<li>` menu item: badge link + (Pro) flyout dropdown.
     *
     * When "Always Show" is off and the cart is currently empty, the `<li>`
     * is still rendered but marked hidden (see inject_cart_item()) so it can
     * be revealed in place via wc-cart-fragments once an item is added.
     */
    private function render_menu_item(array $settings): string
    {
        $is_pro = $this->is_pro();
        $cart = WC()->cart;
        $has_items = $cart && ! $cart->is_empty();
        $hidden = ! $settings['always_show'] && ! $has_items;

        $li_classes = array('menu-item', 'wpbean-me-cart-item');
        if ($hidden) {
            $li_classes[] = 'wpbean-me-cart-item--hidden';
        }
        if ('left' === $settings['alignment']) {
            $li_classes[] = 'wpbean-me-cart-align-left';
        } elseif ('right' === $settings['alignment']) {
            $li_classes[] = 'wpbean-me-cart-align-right';
        }
        if ($settings['custom_class']) {
            $li_classes[] = $settings['custom_class'];
        }
        if ($is_pro && $settings['class_li']) {
            $li_classes[] = $settings['class_li'];
        }

        $skin = $this->effective_skin($settings);
        $li_classes[] = 'wpbean-me-cart-skin-' . $skin;

        $theme = $settings['match_theme_links'] ? $this->theme_classes() : array('li' => array(), 'link' => array());
        $li_classes = array_merge($li_classes, $theme['li']);

        $spaced = $settings['spacing_before'] > 0 || $settings['spacing_after'] > 0;
        if ($spaced) {
            $li_classes[] = 'wpbean-me-cart-item--spaced';
        } elseif (empty($theme['link'])) {
            // The theme gave its menu links no class of its own (or matching
            // is off), so nothing guarantees the cart doesn't sit flush
            // against its neighbour — e.g. an Off-Canvas button right before
            // it. Add a small default gap; any explicit Spacing value above
            // replaces it.
            $li_classes[] = 'wpbean-me-cart-item--auto-space';
        }

        $has_flyout = $is_pro && $settings['enable_flyout'];

        $link_classes = array_merge(array('wpbean-me-cart-link'), $theme['link']);
        if ($is_pro && $settings['class_link']) {
            $link_classes[] = $settings['class_link'];
        }
        $padding_css = $is_pro ? $this->padding_css($settings['cart_padding']) : '';
        if ('' !== $padding_css) {
            // Only override the link's padding when one is actually set, so
            // the theme's own menu-link padding (the spacing every other
            // item gets) is kept by default.
            $link_classes[] = 'wpbean-me-cart-link--padded';
        }

        $cart_page_url = ($is_pro && $settings['cart_page_id']) ? get_permalink($settings['cart_page_id']) : false;
        $cart_url = $cart_page_url ?: wc_get_cart_url();
        $view_cart_text = ($is_pro && $settings['view_cart_text']) ? $settings['view_cart_text'] : __('View your cart', 'wpb-accordion-menu-or-category');

        // Overrides the flyout's default --wpbm-cart-accent (set in
        // menu-cart.scss) for this menu item only. --wpbm-cart-accent-dark is
        // derived here rather than picked separately — one color field is
        // simpler for the user than a matching hover-shade field, and a
        // computed shade is guaranteed to actually match.
        //
        // Dropdown item typography (name/meta font size, weight, color) is
        // folded into the same style attribute — wpbean_me_css_vars_style()
        // already skips empty/zero values, so a field left at its default
        // (0 / '') simply omits that custom property and menu-cart.scss's
        // own var() fallback takes over.
        $free_vars = array(
            'cart-skin'         => $settings['skin_color'],
            'cart-skin-dark'    => $settings['skin_color'] ? wpbean_me_darken_hex_color($settings['skin_color'], 0.15) : '',
            'cart-space-before' => $spaced ? $settings['spacing_before'] . 'px' : '',
            'cart-space-after'  => $spaced ? $settings['spacing_after'] . 'px' : '',
        );

        $style_attr = wpbean_me_css_vars_style($free_vars);
        if ($is_pro) {
            $style_attr = wpbean_me_css_vars_style($free_vars + array(
                'cart-accent'           => $settings['primary_color'],
                'cart-accent-dark'      => $settings['primary_color'] ? wpbean_me_darken_hex_color($settings['primary_color'], 0.15) : '',
                'cart-item-name-size'   => $settings['item_name_font_size'] ? $settings['item_name_font_size'] . 'px' : '',
                'cart-item-name-weight' => $settings['item_name_font_weight'],
                'cart-item-name-color'  => $settings['item_name_color'],
                'cart-item-meta-size'   => $settings['item_meta_font_size'] ? $settings['item_meta_font_size'] . 'px' : '',
                'cart-item-meta-color'  => $settings['item_meta_color'],
                'cart-item-border-color' => $settings['item_border_color'],
                'cart-padding'          => $padding_css,
                'cart-border-width'     => $settings['cart_border_width'] ? $settings['cart_border_width'] . 'px' : '',
                'cart-border-style'     => ('none' !== $settings['cart_border_style']) ? $settings['cart_border_style'] : '',
                'cart-border-color'     => $settings['cart_border_color'],
                'cart-border-hover-color' => $settings['cart_border_hover_color'],
                'cart-border-radius'    => $settings['cart_border_radius'] ? $settings['cart_border_radius'] . 'px' : '',
                'cart-bg-color'         => $settings['cart_bg_color'],
                'cart-hover-bg-color'   => $settings['cart_hover_bg_color'],
                'cart-text-color'       => $settings['cart_text_color'],
                'cart-hover-text-color' => $settings['cart_hover_text_color'],
            ));
        }

        $html  = '<li class="' . esc_attr(implode(' ', $li_classes)) . '"' . ($has_flyout ? ' data-wpbm-cart-flyout="1"' : '') . ($hidden ? ' aria-hidden="true"' : '') . $style_attr . '>';
        $html .= '<a href="' . esc_url($cart_url) . '" class="' . esc_attr(implode(' ', $link_classes)) . '" aria-label="' . esc_attr($view_cart_text) . '">';
        $html .= $this->render_badge($settings);
        $html .= '</a>';

        if ($has_flyout) {
            $html .= $this->render_flyout($settings);
        }

        $html .= '</li>';

        return $html;
    }

    /**
     * The skin actually rendered: Pro skins drop back to 'minimal' on a free
     * licence (the REST controller already does this on save — this covers
     * settings saved while the site was still Pro).
     */
    private function effective_skin(array $settings): string
    {
        $skin = $settings['skin'] ?? 'minimal';

        if (! in_array($skin, WPBean_ME_REST_Menu_Cart_Settings_Controller::SKINS, true)) {
            return 'minimal';
        }

        if (in_array($skin, WPBean_ME_REST_Menu_Cart_Settings_Controller::PRO_SKINS, true) && ! $this->is_pro()) {
            return 'minimal';
        }

        return $skin;
    }

    /**
     * Asks the active theme which classes it puts on its own menu `<li>`s and
     * `<a>`s, by running the same nav_menu_css_class / nav_menu_link_attributes
     * filters Walker_Nav_Menu runs for every real item, against a synthetic
     * custom-link item. Themes hang their menu-link padding/typography on
     * those classes (Astra's `menu-link`, for instance) — without them the
     * injected cart got none of it and sat flush against the item before it.
     *
     * Only `class` is taken from the results; every other attribute a
     * callback might add is ignored. Any callback that chokes on the
     * synthetic item is caught, and the cart simply renders without theme
     * classes.
     *
     * @return array{li: string[], link: string[]}
     */
    private function theme_classes(): array
    {
        static $cache = array();

        $args = is_object($this->current_args)
            ? $this->current_args
            : (object) array('theme_location' => '', 'menu' => '', 'walker' => '', 'before' => '', 'after' => '', 'link_before' => '', 'link_after' => '');
        $key = isset($args->theme_location) ? (string) $args->theme_location : '';

        if (isset($cache[$key])) {
            return $cache[$key];
        }

        $result = array('li' => array(), 'link' => array());
        $base_li = array('menu-item', 'menu-item-type-custom', 'menu-item-object-custom');

        try {
            $item = new WP_Post((object) array(
                'ID'                    => 0,
                'db_id'                 => 0,
                'post_type'             => 'nav_menu_item',
                'menu_item_parent'      => '0',
                'object_id'             => '0',
                'object'                => 'custom',
                'type'                  => 'custom',
                'type_label'            => '',
                'title'                 => __('Cart', 'wpb-accordion-menu-or-category'),
                'url'                   => '#',
                'target'                => '',
                'attr_title'            => '',
                'description'           => '',
                'classes'               => array(''),
                'xfn'                   => '',
                'current'               => false,
                'current_item_ancestor' => false,
                'current_item_parent'   => false,
            ));

            $li = apply_filters('nav_menu_css_class', $base_li, $item, $args, 0);
            if (is_array($li)) {
                $result['li'] = array_values(array_diff(array_filter(array_map('strval', $li)), $base_li));
            }

            $atts = apply_filters('nav_menu_link_attributes', array('href' => '#'), $item, $args, 0);
            if (is_array($atts) && ! empty($atts['class']) && is_string($atts['class'])) {
                $result['link'] = array_values(array_filter(preg_split('/\s+/', $atts['class'])));
            }
        } catch (\Throwable $e) {
            $result = array('li' => array(), 'link' => array());
        }

        // Never inherit state classes that don't apply to the cart.
        $strip = '/^(current[-_]|menu-item-has-children$|page_item_has_children$|menu-item-\d+$)/';
        foreach ($result as $k => $classes) {
            $result[$k] = array_values(array_filter($classes, function ($c) use ($strip) {
                return ! preg_match($strip, $c) && preg_match('/^[A-Za-z_-][A-Za-z0-9_-]*$/', $c);
            }));
        }

        $cache[$key] = $result;

        return $result;
    }

    /**
     * Renders just the `.wpbean-me-cart-badge` element — the icon + count/
     * price/custom-template content — reused both for the initial page
     * render and the woocommerce_add_to_cart_fragments live-update payload.
     */
    private function render_badge(array $settings): string
    {
        $is_pro = $this->is_pro();
        $cart   = WC()->cart;
        $count  = $cart ? $cart->get_cart_contents_count() : 0;
        $price  = $cart ? wp_strip_all_tags($cart->get_cart_subtotal()) : '';

        $icon_html = '';
        if ($settings['show_icon']) {
            if ($is_pro && ! empty($settings['custom_icon']['url'])) {
                $icon_html = '<img class="wpbean-me-cart-icon wpbean-me-cart-icon--custom" src="' . esc_url($settings['custom_icon']['url']) . '" alt="" />';
            } else {
                $icon_html = wpbean_me_get_cart_icon_html($settings['icon']);
            }
        }

        if ($is_pro && $settings['content_template']) {
            $items_label = $count === 1
                ? ($settings['item_singular'] ?: __('item', 'wpb-accordion-menu-or-category'))
                : ($settings['item_plural'] ?: __('items', 'wpb-accordion-menu-or-category'));

            $content = strtr($settings['content_template'], array(
                '{{icon}}'  => $icon_html,
                '{{count}}' => (string) $count,
                '{{price}}' => $price,
                '{{items}}' => $items_label,
            ));

            return '<span class="wpbean-me-cart-badge">' . $content . '</span>';
        }

        $items_label = $count === 1
            ? ($settings['item_singular'] ?: __('item', 'wpb-accordion-menu-or-category'))
            : ($settings['item_plural'] ?: __('items', 'wpb-accordion-menu-or-category'));

        $skin = $this->effective_skin($settings);
        $badge_class = 'wpbean-me-cart-badge' . (0 === $count ? ' is-empty' : '');

        // Bubble / Stacked put the count in a small badge on the icon, so they
        // need the icon; without one they fall through to the inline layout.
        if ('' !== $icon_html && in_array($skin, array('bubble', 'stacked'), true)) {
            $icon_wrap = '<span class="wpbean-me-cart-icon-wrap">' . $icon_html
                . '<span class="wpbean-me-cart-bubble">' . esc_html((string) $count) . '</span></span>';

            if ('stacked' === $skin) {
                return '<span class="' . $badge_class . '">' . $icon_wrap
                    . '<span class="wpbean-me-cart-meta">'
                    . '<span class="wpbean-me-cart-meta-label">' . esc_html($count . ' ' . $items_label) . '</span>'
                    . '<span class="wpbean-me-cart-meta-value">' . esc_html($price) . '</span>'
                    . '</span></span>';
            }

            $after = '';
            if ('count' !== $settings['display_content']) {
                $after = '<span class="wpbean-me-cart-count">' . esc_html($price) . '</span>';
            }

            return '<span class="' . $badge_class . '">' . $icon_wrap . $after . '</span>';
        }

        $text = '';
        if ('price' === $settings['display_content']) {
            $text = $price;
        } elseif ('both' === $settings['display_content']) {
            $text = $count . ' ' . $items_label . ' <span class="wpbean-me-cart-price">(' . $price . ')</span>';
        } else {
            $text = $count . ' ' . $items_label;
        }

        return '<span class="' . $badge_class . '">' . $icon_html . '<span class="wpbean-me-cart-count">' . $text . '</span></span>';
    }

    /**
     * Pro only. Renders the `.wpbean-me-cart-flyout` dropdown listing the
     * cart's contents.
     */
    private function render_flyout(array $settings): string
    {
        $cart = WC()->cart;

        $list_classes = array('wpbean-me-cart-flyout');
        if ($settings['class_flyout_list']) {
            $list_classes[] = $settings['class_flyout_list'];
        }

        $html = '<div class="' . esc_attr(implode(' ', $list_classes)) . '">';

        if (! $cart || $cart->is_empty()) {
            $empty_text = $settings['empty_cart_text'] ?: __('Your cart is currently empty', 'wpb-accordion-menu-or-category');
            $html .= '<p class="wpbean-me-cart-flyout-empty">' . esc_html($empty_text) . '</p>';
            $html .= '</div>';
            return $html;
        }

        $html .= '<ul class="wpbean-me-cart-flyout-items">';

        $shown = 0;
        foreach ($cart->get_cart() as $cart_item_key => $cart_item) {
            if ($settings['flyout_max_items'] > 0 && $shown >= $settings['flyout_max_items']) {
                break;
            }

            $product = $cart_item['data'];
            if (! $product) {
                continue;
            }

            $name = $product->get_name();
            if ($settings['flyout_item_truncate'] > 0 && mb_strlen($name) > $settings['flyout_item_truncate']) {
                $name = mb_substr($name, 0, $settings['flyout_item_truncate']) . '…';
            }

            $item_classes = array('wpbean-me-cart-flyout-item');
            if ($settings['class_flyout_item']) {
                $item_classes[] = $settings['class_flyout_item'];
            }

            $thumbnail = $product->get_image('thumbnail', array('class' => 'wpbean-me-cart-flyout-item-thumb'));
            $qty       = (int) $cart_item['quantity'];
            $subtotal  = wp_strip_all_tags($cart->get_product_subtotal($product, $qty));

            // Reuses WooCommerce core's own `.remove_from_cart_button` handler
            // (wired up by the 'wc-add-to-cart' script — see
            // maybe_force_cart_fragments()) so removal is a plain AJAX call
            // with zero custom JS: it fires 'remove_from_cart', WC replaces
            // the '.wpbean-me-cart-flyout'/'.wpbean-me-cart-badge' fragments
            // we register in add_cart_fragments() with fresh server-rendered
            // markup, and degrades to a normal page-reloading link (the
            // ?remove_item= query var in wc_get_cart_remove_url()) with JS off.
            //
            // Deliberately omits WooCommerce core's own `remove` class:
            // themes/WC ship a global `.woocommerce a.remove` skin (oversized
            // bold red circle) that out-specifies our own button styling
            // since it carries an extra element selector. `remove_from_cart_button`
            // alone is all the core JS click handler actually binds to.
            $remove_label = sprintf(
                /* translators: %s is the product name */
                __('Remove %s from cart', 'wpb-accordion-menu-or-category'),
                wp_strip_all_tags($name)
            );
            $remove_icon = '<svg class="wpbean-me-cart-flyout-item-remove-icon" viewBox="0 0 24 24" fill="none" aria-hidden="true" focusable="false"><path d="M6 6L18 18M18 6L6 18" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>';
            $remove_html = sprintf(
                '<a role="button" href="%s" class="wpbean-me-cart-flyout-item-remove remove_from_cart_button" aria-label="%s" data-product_id="%s" data-cart_item_key="%s" data-product_sku="%s">%s</a>',
                esc_url(wc_get_cart_remove_url($cart_item_key)),
                esc_attr($remove_label),
                esc_attr($product->get_id()),
                esc_attr($cart_item_key),
                esc_attr($product->get_sku()),
                $remove_icon
            );

            $html .= '<li class="' . esc_attr(implode(' ', $item_classes)) . '">';
            $html .= '<span class="wpbean-me-cart-flyout-item-thumb-wrap">' . $thumbnail . '</span>';
            $html .= '<span class="wpbean-me-cart-flyout-item-details">';
            $html .= '<span class="wpbean-me-cart-flyout-item-name">' . esc_html($name) . '</span>';
            $html .= '<span class="wpbean-me-cart-flyout-item-meta">' . esc_html($qty) . ' &times; ' . $subtotal . '</span>';
            $html .= '</span>';
            $html .= $remove_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- already escaped above.
            $html .= '</li>';

            $shown++;
        }

        $html .= '</ul>';

        $shop_page_url = $settings['shop_page_id'] ? get_permalink($settings['shop_page_id']) : false;
        $shop_url = $shop_page_url ?: wc_get_page_permalink('shop');
        $view_cart_text = $settings['view_cart_text'] ?: __('View your cart', 'wpb-accordion-menu-or-category');

        $html .= '<div class="wpbean-me-cart-flyout-footer">';
        $html .= '<a href="' . esc_url(wc_get_cart_url()) . '" class="wpbean-me-cart-flyout-view-cart">' . esc_html($view_cart_text) . '</a>';
        if ($shop_url) {
            $html .= '<a href="' . esc_url($shop_url) . '" class="wpbean-me-cart-flyout-shop">' . esc_html__('Continue shopping', 'wpb-accordion-menu-or-category') . '</a>';
        }
        $html .= '</div>';

        $html .= '</div>';

        return $html;
    }

    /**
     * WooCommerce's own cart-fragments script (auto-enqueued by WooCommerce
     * on the frontend) replaces any DOM node matching these selectors after
     * every add-to-cart AJAX call — no custom AJAX/JS needed on our side.
     *
     * Two independent reasons to hook in here:
     *
     * - $needs_reveal (any licence): "Always Show" is off, so the `<li>`
     *   itself may need to appear/disappear as the cart goes from empty to
     *   non-empty (or back). That requires replacing the whole `<li>` — not
     *   just its badge/flyout content — so its hidden state (computed fresh
     *   in render_menu_item()) is re-evaluated on every cart change. This
     *   naturally keeps the badge/flyout content itself current too, which
     *   is why it takes priority over the Pro-only branch below.
     * - $live_updates (Pro + "Live Updates" only): "Always Show" is on, so
     *   the `<li>` never disappears — only its badge/flyout content needs
     *   refreshing.
     */
    public function add_cart_fragments(array $fragments): array
    {
        $settings = $this->settings();
        $live_updates = $this->is_pro() && $settings['live_updates'];
        $needs_reveal = ! $settings['always_show'];

        if (! $live_updates && ! $needs_reveal) {
            return $fragments;
        }

        if ($needs_reveal) {
            ob_start();
            echo $this->render_menu_item($settings); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
            $fragments['.wpbean-me-cart-item'] = ob_get_clean();

            return $fragments;
        }

        ob_start();
        echo $this->render_badge($settings); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        $fragments['.wpbean-me-cart-badge'] = ob_get_clean();

        if ($settings['enable_flyout']) {
            ob_start();
            echo $this->render_flyout($settings); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
            $fragments['.wpbean-me-cart-flyout'] = ob_get_clean();
        }

        return $fragments;
    }
}
