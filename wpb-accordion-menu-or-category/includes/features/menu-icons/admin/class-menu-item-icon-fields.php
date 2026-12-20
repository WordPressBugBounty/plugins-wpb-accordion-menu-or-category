<?php

if (! defined('ABSPATH')) {
    exit;
}

/**
 * Adds a per-menu-item icon field (Font Awesome/Themify class picker, and a
 * PNG/SVG upload) to the classic menu editor (nav-menus.php). Only
 * instantiated when the Menu Icons feature is enabled (see
 * WPBean_ME_Menu_Icons::init(), only called for enabled features — see
 * class-feature-registry.php), so no separate enable check is needed here.
 * Each menu item independently chooses which type it uses via
 * menu-item-icon-type; both fields are always rendered so switching a single
 * item's type never loses the other type's saved value. The stored post meta
 * (menu-item-icon / menu-item-png-icon / menu-item-icon-type) is what
 * WPBean_ME_NavWalker::start_el() already reads at render time.
 */
class WPBean_ME_Menu_Item_Icon_Fields
{
    /**
     * True once the picker assets were enqueued for this request — on
     * nav-menus.php, or on a block editor screen via
     * WPBean_ME_Navigation_Block_Icons. Gates the footer markup (icon grid,
     * SVG editor mount) so it is only printed where the picker runs.
     *
     * @var bool
     */
    private $picker_loaded = false;

    public function __construct()
    {
        add_action('wp_nav_menu_item_custom_fields', array($this, 'add_custom_fields'), 10, 2);
        add_action('wp_update_nav_menu_item', array($this, 'save_meta'), 10, 2);
        add_filter('manage_nav-menus_columns', array($this, 'columns'), 99);

        add_action('admin_enqueue_scripts', array($this, 'admin_enqueue_assets'));
        add_action('admin_footer', array($this, 'print_icon_picker_markup'));
        add_action('admin_footer', array($this, 'print_svg_editor_root'));
    }

    /**
     * Registers and, on the classic menu editor, enqueues the icon picker assets.
     */
    public function admin_enqueue_assets()
    {
        $this->register_assets();

        if ($this->is_nav_menus_screen()) {
            $this->enqueue_picker_assets();
        }
    }

    /**
     * Registers the picker scripts/styles (idempotent). Separate from
     * admin_enqueue_assets() because enqueue_block_editor_assets fires
     * before admin_enqueue_scripts on the block editor screens.
     */
    private function register_assets()
    {
        if (wp_script_is('wpbean_me_iconpicker_init', 'registered')) {
            return;
        }

        $base_url  = WPBean_ME_URL . '/includes/features/menu-icons/admin/assets/vendor/icon-picker';
        $base_path = WPBean_ME_PATH . '/includes/features/menu-icons/admin/assets/vendor/icon-picker';

        wp_register_script(
            'wpbean_me_iconpicker_script',
            $base_url . '/icon-picker.min.js',
            array('jquery'),
            filemtime($base_path . '/icon-picker.min.js'),
            true
        );

        wp_register_script(
            'wpbean_me_iconpicker_init',
            $base_url . '/icon-picker-init.js',
            array('jquery', 'wp-i18n', 'wpbean_me_iconpicker_script'),
            filemtime($base_path . '/icon-picker-init.js'),
            true
        );

        wp_register_style(
            'wpbean_me_iconpicker_style',
            $base_url . '/icon-picker.min.css',
            array(),
            filemtime($base_path . '/icon-picker.min.css')
        );

        wp_register_style(
            'wpbean_me_taxonomy_icon_fields_style',
            $base_url . '/taxonomy-icon-fields.css',
            array(),
            filemtime($base_path . '/taxonomy-icon-fields.css')
        );
    }

    /**
     * Enqueues the shared icon picker (Font Awesome/Themify grid), the media
     * uploader and the SVG icon editor, and flags the footer markup for
     * printing. Public so the Navigation block integration
     * (WPBean_ME_Navigation_Block_Icons) loads the exact same picker.
     */
    public function enqueue_picker_assets()
    {
        $this->register_assets();
        wpbean_me_register_icon_fonts();
        $this->picker_loaded = true;

        wp_enqueue_media();
        wp_enqueue_script('wpbean_me_iconpicker_script');
        wp_enqueue_script('wpbean_me_iconpicker_init');
        wp_enqueue_style('wpbean_me_iconpicker_style');
        wp_enqueue_style('wpbean_me_taxonomy_icon_fields_style');
        wp_enqueue_style('wpbean_me_font_awesome_five');

        if ((bool) wpbean_me_get_option('wpbean_me_load_themify_icons', true)) {
            wp_enqueue_style('wpbean_me_themify_icons');
        }

        wp_localize_script(
            'wpbean_me_iconpicker_init',
            'WPBean_ME_Admin_Vars',
            array(
                'load_themify_icons' => (bool) wpbean_me_get_option('wpbean_me_load_themify_icons', true) ? 1 : 0,
                'png_placeholder'    => WPBean_ME_URL . '/includes/features/menu-icons/admin/assets/images/placeholder.png',
            )
        );

        $this->enqueue_svg_editor();
    }

    /**
     * Registers/enqueues the React SVG icon editor bundle. Always loaded on
     * the nav-menus.php screen now — any item can switch to the SVG/PNG type.
     */
    private function enqueue_svg_editor()
    {
        $build_path = WPBean_ME_PATH . '/includes/features/menu-icons/admin/assets/build/termIconEditor';
        $build_url  = WPBean_ME_URL . '/includes/features/menu-icons/admin/assets/build/termIconEditor';
        $asset_file = $build_path . '.asset.php';

        if (! file_exists($asset_file)) {
            return;
        }

        $asset = include $asset_file;

        wp_enqueue_script(
            'wpbean_me_term_icon_editor',
            $build_url . '.js',
            $asset['dependencies'],
            $asset['version'],
            true
        );

        $css_path = WPBean_ME_PATH . '/includes/features/menu-icons/admin/assets/build/style-termIconEditor.css';
        if (file_exists($css_path)) {
            wp_enqueue_style(
                'wpbean_me_term_icon_editor',
                WPBean_ME_URL . '/includes/features/menu-icons/admin/assets/build/style-termIconEditor.css',
                array(),
                filemtime($css_path)
            );
        }

        wp_localize_script(
            'wpbean_me_term_icon_editor',
            'WPBean_ME_Term_Icon_Editor_Vars',
            array(
                'restUrl'    => esc_url_raw(rest_url('wpbean-menu-extender/v1/term-icon/svg')),
                'nonce'      => wp_create_nonce('wp_rest'),
                'is_premium' => wpbean_me_is_pro(),
                'upgradeUrl' => 'https://wpbean.com/wpbean-menu-extender/?utm_content=WPB+Menu+Extender&utm_campaign=adminlink&utm_medium=svg-icon-editor&utm_source=FreeVersion',
            )
        );
    }

    /**
     * Prints a single shared mount point that the SVG editor's React app
     * renders its (initially closed) modal into.
     */
    public function print_svg_editor_root()
    {
        if (! $this->picker_loaded) {
            return;
        }

        echo '<div id="wpbean-me-term-icon-editor-root" class="wpbean-me-wrapper"></div>';
    }

    private function is_nav_menus_screen(): bool
    {
        global $pagenow;

        return $pagenow === 'nav-menus.php';
    }

    /**
     * Icon field markup on the menu item edit box. Both the font-class field
     * and the PNG/SVG upload field are always printed; a type <select>
     * decides which one is visible (icon-picker-init.js toggles this on
     * change), so switching a single item's type never discards the other
     * type's already-entered value.
     *
     * @param int    $item_id Menu item post ID.
     * @param object $item    Menu item data object.
     */
    public function add_custom_fields($item_id, $item)
    {
        $item_type     = wpbean_me_resolve_menu_item_icon_type($item_id);
        $font_value    = get_post_meta($item_id, 'menu-item-icon', true);
        $attachment_id = absint(get_post_meta($item_id, 'menu-item-png-icon', true));
        $image         = $attachment_id
            ? wp_get_attachment_thumb_url($attachment_id)
            : WPBean_ME_URL . '/includes/features/menu-icons/admin/assets/images/placeholder.png';
        $is_svg_icon   = $attachment_id && get_post_mime_type($attachment_id) === 'image/svg+xml';
?>
        <p class="field-icon-type description description-wide">
            <label for="edit-menu-item-icon-type-<?php echo esc_attr($item_id); ?>">
                <?php esc_html_e('Icon Type', 'wpb-accordion-menu-or-category'); ?><br />
                <select class="wpb-icon-type-select" id="edit-menu-item-icon-type-<?php echo esc_attr($item_id); ?>" name="menu-item-icon-type[<?php echo esc_attr($item_id); ?>]">
                    <option value="font" <?php selected($item_type, 'font'); ?>><?php esc_html_e('Icon Font', 'wpb-accordion-menu-or-category'); ?></option>
                    <option value="png" <?php selected($item_type, 'png'); ?>><?php esc_html_e('SVG / Image', 'wpb-accordion-menu-or-category'); ?></option>
                </select>
            </label>
        </p>
        <p class="field-icon description description-wide wpb-icon-type-panel" data-type="font" <?php echo 'font' !== $item_type ? 'style="display:none;"' : ''; ?>>
            <label for="edit-menu-item-icon-<?php echo esc_attr($item_id); ?>">
                <?php esc_html_e('Icon', 'wpb-accordion-menu-or-category'); ?><br />
                <span class="wpb-icon-picker wpb-icon-picker--no-class-field">
                    <input type="text"
                        id="edit-menu-item-icon-<?php echo esc_attr($item_id); ?>"
                        class="widefat"
                        name="menu-item-icon[<?php echo esc_attr($item_id); ?>]"
                        value="<?php echo esc_attr($font_value); ?>" />
                </span>
            </label>
        </p>
        <p class="field-png-icon description description-wide menu-png-icon-upload-wrap wpb-icon-type-panel" data-type="png" <?php echo 'png' !== $item_type ? 'style="display:none;"' : ''; ?>>
            <label><?php esc_html_e('PNG/SVG Icon', 'wpb-accordion-menu-or-category'); ?></label>
            <span class="png-icon-controls">
                <span class="png-icon-preview">
                    <img src="<?php echo esc_url($image); ?>" width="60" height="60" />
                </span>
                <span class="upload_png_buttons_wrapper">
                    <input type="hidden"
                        class="png_icon_id_input"
                        name="menu-item-png-icon[<?php echo esc_attr($item_id); ?>]"
                        value="<?php echo esc_attr($attachment_id); ?>" />
                    <button type="button" class="upload_png_button"><span class="dashicons dashicons-plus"></span> <?php esc_html_e('Add', 'wpb-accordion-menu-or-category'); ?></button>
                    <button type="button" class="edit_svg_icon_button" style="<?php echo $is_svg_icon ? '' : 'display:none;'; ?>"><span class="dashicons dashicons-edit"></span> <?php esc_html_e('Edit Icon', 'wpb-accordion-menu-or-category'); ?></button>
                    <button type="button" class="remove_png_button"><span class="dashicons dashicons-no"></span> <?php esc_html_e('Remove', 'wpb-accordion-menu-or-category'); ?></button>
                </span>
            </span>
        </p>
<?php
    }

    /**
     * Saves the icon meta for a menu item. Guarded against DOING_AJAX so the
     * Customizer's menu-save flow (which posts core fields only) doesn't wipe
     * out icon meta that isn't part of its request.
     *
     * menu-item-icon-type is only persisted when the item has content in
     * BOTH the font and PNG/SVG fields — that's the only case
     * wpbean_me_resolve_menu_item_icon_type() needs it to disambiguate.
     * The type <select> is always present in the form and gets resubmitted
     * on every "Save Menu" click for every item (not just edited ones), so
     * persisting it unconditionally would permanently pin every item to
     * whatever type was resolved the first time the menu was ever saved —
     * silently overriding the Menu Icons Settings default for good.
     *
     * @param int $menu_id           Nav menu term ID (unused).
     * @param int $menu_item_db_id   Menu item post ID.
     */
    public function save_meta($menu_id, $menu_item_db_id)
    {
        if (defined('DOING_AJAX') && DOING_AJAX) {
            return;
        }

        // Only act on the Appearance > Menus form submit, which carries core's
        // own nonce. wp_update_nav_menu_item also fires for programmatic saves
        // (import, duplicate, REST), and those must not wipe icon meta here.
        if (
            ! isset($_POST['update-nav-menu-nonce'])
            || ! wp_verify_nonce(sanitize_key(wp_unslash($_POST['update-nav-menu-nonce'])), 'update-nav_menu')
            || ! current_user_can('edit_theme_options')
        ) {
            return;
        }

        $font_value    = ! empty($_POST['menu-item-icon'][$menu_item_db_id])
            ? sanitize_text_field(wp_unslash($_POST['menu-item-icon'][$menu_item_db_id]))
            : '';
        $attachment_id = ! empty($_POST['menu-item-png-icon'][$menu_item_db_id])
            ? absint($_POST['menu-item-png-icon'][$menu_item_db_id])
            : 0;

        if ('' !== $font_value) {
            update_post_meta($menu_item_db_id, 'menu-item-icon', $font_value);
        } else {
            delete_post_meta($menu_item_db_id, 'menu-item-icon');
        }

        if ($attachment_id) {
            update_post_meta($menu_item_db_id, 'menu-item-png-icon', $attachment_id);
        } else {
            delete_post_meta($menu_item_db_id, 'menu-item-png-icon');
        }

        if ('' !== $font_value && $attachment_id) {
            $type = isset($_POST['menu-item-icon-type'][$menu_item_db_id])
                ? sanitize_key(wp_unslash($_POST['menu-item-icon-type'][$menu_item_db_id]))
                : '';

            if (! in_array($type, array('font', 'png'), true)) {
                $type = wpbean_me_resolve_menu_item_icon_type($menu_item_db_id);
            }

            update_post_meta($menu_item_db_id, 'menu-item-icon-type', $type);
        } else {
            delete_post_meta($menu_item_db_id, 'menu-item-icon-type');
        }
    }

    /**
     * Adds the Icon / PNG-SVG Icon checkboxes to the "Show advanced menu
     * properties" Screen Options panel — required for WP core to reveal the
     * matching .field-icon / .field-png-icon rows above. Both are always
     * available since any item can independently be either type.
     */
    public function columns($columns)
    {
        $columns['icon']     = esc_html__('Icon', 'wpb-accordion-menu-or-category');
        $columns['png-icon'] = esc_html__('PNG/SVG Icon', 'wpb-accordion-menu-or-category');

        return $columns;
    }

    /**
     * Prints the Font Awesome (+ optional Themify) icon grid the picker draws from.
     */
    public function print_icon_picker_markup()
    {
        if (! $this->picker_loaded) {
            return;
        }
?>
        <div class="wpb-fa-set wpb-icon-set">
            <div class="wpb_wmca_icon_search_box">
                <label for="wpb-wmca-icon-search"><?php esc_html_e('Search Icon:', 'wpb-accordion-menu-or-category'); ?></label>
                <input type="text" name="wpb-wmca-icon-search" value="">
            </div>
            <ul class="wpb_wmca_icons_list">
                <?php require WPBean_ME_PATH . '/includes/features/menu-icons/frontend/helper/fontawesome.php'; ?>
            </ul>
        </div>
<?php
        if ((bool) wpbean_me_get_option('wpbean_me_load_themify_icons', true)) {
            $this->print_themify_icon_grid();
        }
    }

    /**
     * Prints the Themify Icons grid by parsing its bundled CSS file.
     */
    private function print_themify_icon_grid()
    {
        $css_file = WPBean_ME_PATH . '/includes/features/menu-icons/frontend/assets/vendor/themify-icons/css/themify-icons.css';
        $lines    = file_exists($css_file) ? file($css_file) : array();

        $icons = array();
        foreach ($lines as $line) {
            if (stripos($line, '.ti-') === 0) {
                $class   = str_replace('.', '', explode(':', $line)[0]);
                $icons[] = trim($class);
            }
        }

        if (empty($icons)) {
            return;
        }
?>
        <div class="wpb-ti-set wpb-icon-set">
            <div class="wpb_wmca_icon_search_box">
                <label for="wpb-wmca-icon-search"><?php esc_html_e('Search Icon:', 'wpb-accordion-menu-or-category'); ?></label>
                <input type="text" name="wpb-wmca-icon-search" value="">
            </div>
            <ul class="wpb_wmca_icons_list">
                <?php foreach ($icons as $icon) : ?>
                    <li data-class="<?php echo esc_attr($icon); ?>" class="<?php echo esc_attr($icon); ?>"></li>
                <?php endforeach; ?>
            </ul>
        </div>
<?php
    }
}
