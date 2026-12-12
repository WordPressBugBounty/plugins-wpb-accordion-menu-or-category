<?php

if (! defined('ABSPATH')) exit;

/**
 * Adds a "Login Logout Menu" box to the Appearance > Menus screen sidebar,
 * next to core's own Pages/Categories/Custom Links boxes, offering 5 fixed
 * checkboxes (Log In, Log Out, Log In | Log Out, Register, Profile).
 *
 * The checkbox/hidden-input markup below is a hand-written copy of what
 * Walker_Nav_Menu_Checklist::start_el() outputs for a real post-type item
 * (see wp-admin/includes/class-walker-nav-menu-checklist.php) — same
 * `menu-item[<placeholder>][menu-item-*]` field names, same `.categorychecklist`
 * / `.tabs-panel-active` wrapper classes, same `submit-<container-id>` /
 * `id="<container-id>"` pairing. Core's own wp-admin/js/nav-menu.js "Add to
 * Menu" handler is generic over that markup shape, so these 5 items are
 * added via WordPress's existing AJAX flow (wp_ajax_add_menu_item) with zero
 * custom JS or REST endpoint of our own.
 *
 * Each item is saved as an ordinary `type=custom` nav menu item tagged with
 * a marker CSS class (self::CLASS_PREFIX . <type>) in its hidden
 * `menu-item-classes` field. maybe_tag_item() below hooks the
 * `wp_update_nav_menu_item` action — which fires after every save, including
 * this initial AJAX add — to read that marker once and persist it as real
 * post meta (self::META_KEY), so WPBean_ME_Login_Logout_Auto_Render can
 * identify the item on the frontend even if the marker class is later
 * edited/removed via the menu item's own CSS Classes field.
 */
class WPBean_ME_Login_Logout_Nav_Menu_Meta_Box
{
    const META_KEY    = '_wpbean_me_login_logout_type';
    const CLASS_PREFIX = 'wpbean-me-login-logout-item--';
    const TYPES = ['login', 'logout', 'toggle', 'register', 'profile'];

    public function __construct()
    {
        add_action('admin_head-nav-menus.php', [$this, 'register_meta_box']);
        add_action('wp_update_nav_menu_item', [$this, 'maybe_tag_item'], 10, 3);
    }

    public function register_meta_box()
    {
        add_meta_box(
            'login-logout-menu-link',
            __('Login Logout Menu', 'wpb-accordion-menu-or-category'),
            [$this, 'render_meta_box'],
            'nav-menus',
            'side',
            'default'
        );
    }

    /**
     * The 5 fixed items offered in the box. `url` is only ever used as the
     * value initially saved on the menu item — WPBean_ME_Login_Logout_Auto_Render
     * always recomputes the real URL on every frontend render, so this is
     * purely an inert fallback (e.g. if the feature is later disabled).
     */
    private function items(): array
    {
        return [
            [
                'type'  => 'login',
                'label' => __('Log In', 'wpb-accordion-menu-or-category'),
                'url'   => wp_login_url(),
            ],
            [
                'type'  => 'logout',
                'label' => __('Log Out', 'wpb-accordion-menu-or-category'),
                'url'   => wp_logout_url(),
            ],
            [
                'type'  => 'toggle',
                'label' => __('Log In | Log Out', 'wpb-accordion-menu-or-category'),
                'url'   => wp_login_url(),
            ],
            [
                'type'  => 'register',
                'label' => __('Register', 'wpb-accordion-menu-or-category'),
                'url'   => wp_registration_url(),
            ],
            [
                'type'  => 'profile',
                'label' => __('Profile', 'wpb-accordion-menu-or-category'),
                'url'   => WPBean_ME_Login_Logout_Auto_Render::resolve_account_url(),
            ],
        ];
    }

    public function render_meta_box()
    {
        global $nav_menu_selected_id;

        $items = $this->items();
        ?>
        <div id="login-logout-menu" class="posttypediv">
            <div class="tabs-panel tabs-panel-active" role="region" aria-label="<?php esc_attr_e('Login Logout Menu', 'wpb-accordion-menu-or-category'); ?>" tabindex="0">
                <ul class="categorychecklist form-no-clear">
                    <?php foreach ($items as $index => $item) :
                        $placeholder = -1 - $index;
                    ?>
                        <li>
                            <label class="menu-item-title">
                                <input type="checkbox"<?php wp_nav_menu_disabled_check($nav_menu_selected_id); ?> class="menu-item-checkbox" name="menu-item[<?php echo esc_attr($placeholder); ?>][menu-item-object-id]" value="<?php echo esc_attr($placeholder); ?>" />
                                <?php echo esc_html($item['label']); ?>
                            </label>
                            <input type="hidden" class="menu-item-db-id" name="menu-item[<?php echo esc_attr($placeholder); ?>][menu-item-db-id]" value="0" />
                            <input type="hidden" class="menu-item-object" name="menu-item[<?php echo esc_attr($placeholder); ?>][menu-item-object]" value="custom" />
                            <input type="hidden" class="menu-item-parent-id" name="menu-item[<?php echo esc_attr($placeholder); ?>][menu-item-parent-id]" value="0" />
                            <input type="hidden" class="menu-item-type" name="menu-item[<?php echo esc_attr($placeholder); ?>][menu-item-type]" value="custom" />
                            <input type="hidden" class="menu-item-title" name="menu-item[<?php echo esc_attr($placeholder); ?>][menu-item-title]" value="<?php echo esc_attr($item['label']); ?>" />
                            <input type="hidden" class="menu-item-url" name="menu-item[<?php echo esc_attr($placeholder); ?>][menu-item-url]" value="<?php echo esc_url($item['url']); ?>" />
                            <input type="hidden" class="menu-item-target" name="menu-item[<?php echo esc_attr($placeholder); ?>][menu-item-target]" value="" />
                            <input type="hidden" class="menu-item-attr-title" name="menu-item[<?php echo esc_attr($placeholder); ?>][menu-item-attr-title]" value="" />
                            <input type="hidden" class="menu-item-classes" name="menu-item[<?php echo esc_attr($placeholder); ?>][menu-item-classes]" value="<?php echo esc_attr(self::CLASS_PREFIX . $item['type']); ?>" />
                            <input type="hidden" class="menu-item-xfn" name="menu-item[<?php echo esc_attr($placeholder); ?>][menu-item-xfn]" value="" />
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
            <p class="button-controls" data-items-type="login-logout-menu">
                <span class="list-controls hide-if-no-js">
                    <input type="checkbox"<?php wp_nav_menu_disabled_check($nav_menu_selected_id); ?> id="login-logout-menu-tab" class="select-all" />
                    <label for="login-logout-menu-tab"><?php esc_html_e('Select All', 'wpb-accordion-menu-or-category'); ?></label>
                </span>
                <span class="add-to-menu">
                    <input type="submit"<?php wp_nav_menu_disabled_check($nav_menu_selected_id); ?> class="button submit-add-to-menu right" value="<?php esc_attr_e('Add to Menu', 'wpb-accordion-menu-or-category'); ?>" name="add-login-logout-menu-item" id="submit-login-logout-menu" />
                    <span class="spinner"></span>
                </span>
            </p>
        </div>
        <?php
    }

    /**
     * By the time `wp_update_nav_menu_item` fires, core has already
     * rewritten $args['menu-item-classes'] from the raw string we submitted
     * into an array (`array_map('sanitize_html_class', explode(' ', ...))`
     * in wp_update_nav_menu_item() — see wp-includes/nav-menu.php) — so this
     * must read it as an array, not a string.
     */
    public function maybe_tag_item($menu_id, $menu_item_db_id, $args)
    {
        $classes = isset($args['menu-item-classes']) ? (array) $args['menu-item-classes'] : [];

        foreach ($classes as $class) {
            $class = (string) $class;

            if (0 !== strpos($class, self::CLASS_PREFIX)) {
                continue;
            }

            $type = substr($class, strlen(self::CLASS_PREFIX));

            if (in_array($type, self::TYPES, true)) {
                update_post_meta($menu_item_db_id, self::META_KEY, $type);
            }

            return;
        }
    }
}
