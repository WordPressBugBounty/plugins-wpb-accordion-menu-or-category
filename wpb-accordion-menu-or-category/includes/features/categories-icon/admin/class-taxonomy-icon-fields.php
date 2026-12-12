<?php

if (! defined('ABSPATH')) {
    exit;
}

/**
 * Adds a per-term icon field (Font Awesome/Themify class picker, and a
 * PNG/SVG upload) to every taxonomy selected in the "Taxonomies" field of
 * the Categories Icon modal on the Plugin Settings screen. Each term
 * independently chooses which type it uses via
 * wpb_wcma_cat_icon_type; both fields are always rendered so switching a
 * single term's type never loses the other type's saved value. The stored
 * term meta (wpb_wcma_cat_icons / product_cat_png_icon_id /
 * wpb_wcma_cat_icon_type) is what WPBean_ME_CategoryWalker::start_el()
 * already reads at render time.
 *
 * Hard dependency: the vendor icon-picker JS/CSS, the SVG editor React
 * bundle, the SVG sanitizer, and the term-icon REST route all live in the
 * Menu Icons feature. This class only wires up its hooks when Menu Icons is
 * enabled — see the constructor guard below.
 */
class WPBean_ME_Taxonomy_Icon_Fields
{
    public function __construct()
    {
        if (! WPBean_ME_Feature_Registry::is_enabled('menu_icons')) {
            return; // Shared picker/SVG-editor assets and the term-icon REST
                    // route all live in Menu Icons — bail rather than
                    // half-render a picker with no backing assets/route.
                    // Saved term meta is left untouched.
        }

        $icon_supported_taxonomies = wpbean_me_get_icon_supported_taxonomies();

        if (! empty($icon_supported_taxonomies)) {
            foreach ($icon_supported_taxonomies as $taxonomy) {
                add_action($taxonomy . '_add_form_fields', array($this, 'add_fields'), 20);
                add_action($taxonomy . '_edit_form_fields', array($this, 'edit_fields'), 20);
                add_action('created_' . $taxonomy, array($this, 'save_taxonomy_meta'), 10, 2);
                add_action('edited_' . $taxonomy, array($this, 'update_taxonomy_meta'), 10, 2);
                add_filter('manage_edit-' . $taxonomy . '_columns', array($this, 'taxonomy_column_head'));
                add_filter('manage_' . $taxonomy . '_custom_column', array($this, 'taxonomy_column_content'), 10, 3);
            }
        }

        add_action('admin_enqueue_scripts', array($this, 'admin_enqueue_assets'));
        add_action('admin_footer', array($this, 'print_icon_picker_markup'));
        add_action('admin_footer', array($this, 'print_svg_editor_root'));
    }

    /**
     * Registers and, on relevant screens, enqueues the icon picker assets
     * (all of which live under the Menu Icons feature — see class docblock).
     */
    public function admin_enqueue_assets()
    {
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

        if (! $this->should_load_assets()) {
            return;
        }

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
     * Registers/enqueues the React SVG icon editor bundle (compiled under
     * the Menu Icons feature). Always loaded on supported taxonomy screens
     * now — any term can switch to the SVG/PNG type.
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
                $asset['version']
            );
        }

        wp_localize_script(
            'wpbean_me_term_icon_editor',
            'WPBean_ME_Term_Icon_Editor_Vars',
            array(
                'restUrl'    => esc_url_raw(rest_url('wpbean-menu-extender/v1/term-icon/svg')),
                'nonce'      => wp_create_nonce('wp_rest'),
                'is_premium' => wpbean_me_fs()->is_paying_or_trial(),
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
        if (! $this->should_load_assets()) {
            return;
        }

        echo '<div id="wpbean-me-term-icon-editor-root" class="wpbean-me-wrapper"></div>';
    }

    /**
     * True on a term add/edit screen for a supported taxonomy, or when
     * "Force Admin Scripts" is on (the old plugin's fallback for screens
     * where get_current_screen()->taxonomy detection doesn't line up).
     */
    private function should_load_assets(): bool
    {
        if ((bool) wpbean_me_get_option('cat_force_admin_scripts', false)) {
            return true;
        }

        global $pagenow;

        if ($pagenow !== 'edit-tags.php' && $pagenow !== 'term.php') {
            return false;
        }

        $screen = get_current_screen();
        if (! $screen || empty($screen->taxonomy)) {
            return false;
        }

        $icon_supported_taxonomies = wpbean_me_get_icon_supported_taxonomies();

        return ! empty($icon_supported_taxonomies) && in_array($screen->taxonomy, $icon_supported_taxonomies, true);
    }

    /**
     * Icon field markup on the "Add new term" screen. Both the font-class
     * field and the PNG/SVG upload field are always printed; a type
     * <select> decides which one is visible.
     */
    public function add_fields()
    {
        $default_type = wpbean_me_get_categories_icon_type();
        wp_nonce_field('wpbean_me_taxonomy_icon_create', '_wpbean_me_taxonomy_icon_create_nonce');
?>
        <div class="form-field">
            <label for="wpb_wcma_cat_icon_type"><?php esc_html_e('Icon Type', 'wpb-accordion-menu-or-category'); ?></label>
            <select class="wpb-icon-type-select" name="wpb_wcma_cat_icon_type" id="wpb_wcma_cat_icon_type">
                <option value="font" <?php selected($default_type, 'font'); ?>><?php esc_html_e('Icon Font', 'wpb-accordion-menu-or-category'); ?></option>
                <option value="png" <?php selected($default_type, 'png'); ?>><?php esc_html_e('SVG / Image', 'wpb-accordion-menu-or-category'); ?></option>
            </select>
        </div>
        <div class="form-field wpb-icon-type-panel" data-type="font" <?php echo 'font' !== $default_type ? 'style="display:none;"' : ''; ?>>
            <label for="wpb_wcma_cat_icons"><?php esc_html_e('Icon', 'wpb-accordion-menu-or-category'); ?></label>
            <div class="wpb-icon-picker">
                <input type="text" name="wpb_wcma_cat_icons" id="wpb_wcma_cat_icons" value="">
            </div>
            <p class="description"><?php esc_html_e('Choose an icon for this term.', 'wpb-accordion-menu-or-category'); ?></p>
        </div>
        <div class="form-field term-png-icon-upload-wrap wpb-icon-type-panel" data-type="png" <?php echo 'png' !== $default_type ? 'style="display:none;"' : ''; ?>>
            <label><?php esc_html_e('PNG/SVG Icon', 'wpb-accordion-menu-or-category'); ?></label>
            <div class="png-icon-controls">
                <div class="png-icon-preview">
                    <img src="<?php echo esc_url(WPBean_ME_URL . '/includes/features/menu-icons/admin/assets/images/placeholder.png'); ?>" width="60" height="60" />
                </div>
                <div class="upload_png_buttons_wrapper">
                    <input type="hidden" class="png_icon_id_input" name="product_cat_png_icon_id" />
                    <button type="button" class="upload_png_button"><span class="dashicons dashicons-plus"></span> <?php esc_html_e('Add', 'wpb-accordion-menu-or-category'); ?></button>
                    <button type="button" class="edit_svg_icon_button" style="display:none;"><span class="dashicons dashicons-edit"></span> <?php esc_html_e('Edit Icon', 'wpb-accordion-menu-or-category'); ?></button>
                    <button type="button" class="remove_png_button"><span class="dashicons dashicons-no"></span> <?php esc_html_e('Remove', 'wpb-accordion-menu-or-category'); ?></button>
                </div>
            </div>
        </div>
<?php
    }

    /**
     * Icon field markup on the "Edit term" screen. Both fields are always
     * printed; a type <select> (defaulting to the term's resolved type)
     * decides which one is visible.
     */
    public function edit_fields($term)
    {
        $t_id                    = $term->term_id;
        $item_type               = wpbean_me_resolve_term_icon_type($t_id);
        $product_cat_png_icon_id = absint(get_term_meta($t_id, 'product_cat_png_icon_id', true));
        $image                   = $product_cat_png_icon_id
            ? wp_get_attachment_thumb_url($product_cat_png_icon_id)
            : WPBean_ME_URL . '/includes/features/menu-icons/admin/assets/images/placeholder.png';
        $is_svg_icon             = $product_cat_png_icon_id && get_post_mime_type($product_cat_png_icon_id) === 'image/svg+xml';

        wp_nonce_field('wpbean_me_taxonomy_icon_edit_' . $t_id, '_wpbean_me_taxonomy_icon_edit_nonce');
?>
        <tr class="form-field">
            <th scope="row" valign="top"><label for="wpb_wcma_cat_icon_type"><?php esc_html_e('Icon Type', 'wpb-accordion-menu-or-category'); ?></label></th>
            <td>
                <select class="wpb-icon-type-select" name="wpb_wcma_cat_icon_type" id="wpb_wcma_cat_icon_type">
                    <option value="font" <?php selected($item_type, 'font'); ?>><?php esc_html_e('Icon Font', 'wpb-accordion-menu-or-category'); ?></option>
                    <option value="png" <?php selected($item_type, 'png'); ?>><?php esc_html_e('SVG / Image', 'wpb-accordion-menu-or-category'); ?></option>
                </select>
            </td>
        </tr>
        <tr class="form-field wpb-icon-type-panel" data-type="font" <?php echo 'font' !== $item_type ? 'style="display:none;"' : ''; ?>>
            <th scope="row" valign="top"><label for="wpb_wcma_cat_icons"><?php esc_html_e('Icon', 'wpb-accordion-menu-or-category'); ?></label></th>
            <td>
                <div class="wpb-icon-picker">
                    <input type="text" name="wpb_wcma_cat_icons" id="wpb_wcma_cat_icons" value="<?php echo esc_attr(get_term_meta($t_id, 'wpb_wcma_cat_icons', true)); ?>">
                </div>
                <p class="description"><?php esc_html_e('Choose an icon for this term.', 'wpb-accordion-menu-or-category'); ?></p>
            </td>
        </tr>
        <tr class="form-field term-png-icon-upload-wrap wpb-icon-type-panel" data-type="png" <?php echo 'png' !== $item_type ? 'style="display:none;"' : ''; ?>>
            <th scope="row" valign="top"><label><?php esc_html_e('PNG/SVG Icon', 'wpb-accordion-menu-or-category'); ?></label></th>
            <td>
                <div class="png-icon-controls">
                    <div class="png-icon-preview">
                        <img src="<?php echo esc_url($image); ?>" width="60" height="60" />
                    </div>
                    <div class="upload_png_buttons_wrapper">
                        <input type="hidden" class="png_icon_id_input" name="product_cat_png_icon_id" value="<?php echo esc_attr($product_cat_png_icon_id); ?>" />
                        <button type="button" class="upload_png_button"><span class="dashicons dashicons-plus"></span> <?php esc_html_e('Add', 'wpb-accordion-menu-or-category'); ?></button>
                        <button type="button" class="edit_svg_icon_button" style="<?php echo $is_svg_icon ? '' : 'display:none;'; ?>"><span class="dashicons dashicons-edit"></span> <?php esc_html_e('Edit Icon', 'wpb-accordion-menu-or-category'); ?></button>
                        <button type="button" class="remove_png_button"><span class="dashicons dashicons-no"></span> <?php esc_html_e('Remove', 'wpb-accordion-menu-or-category'); ?></button>
                    </div>
                </div>
            </td>
        </tr>
<?php
    }

    /**
     * Saves the icon meta for a newly created term.
     *
     * wpb_wcma_cat_icon_type is only persisted when the term has content in
     * BOTH the font and PNG/SVG fields — see the matching note on
     * update_taxonomy_meta() below, and wpbean_me_resolve_term_icon_type()'s
     * docblock.
     */
    public function save_taxonomy_meta($term_id)
    {
        if (! current_user_can('edit_term', $term_id)) {
            return;
        }

        if (empty($_POST['_wpbean_me_taxonomy_icon_create_nonce']) || ! wp_verify_nonce(sanitize_key(wp_unslash($_POST['_wpbean_me_taxonomy_icon_create_nonce'])), 'wpbean_me_taxonomy_icon_create')) {
            return;
        }

        $font_value    = ! empty($_POST['wpb_wcma_cat_icons']) ? sanitize_text_field(wp_unslash($_POST['wpb_wcma_cat_icons'])) : '';
        $attachment_id = ! empty($_POST['product_cat_png_icon_id']) ? absint($_POST['product_cat_png_icon_id']) : 0;

        if ('' !== $font_value) {
            add_term_meta($term_id, 'wpb_wcma_cat_icons', $font_value, true);
        }

        if ($attachment_id) {
            add_term_meta($term_id, 'product_cat_png_icon_id', $attachment_id, true);
        }

        if ('' !== $font_value && $attachment_id) {
            $type = isset($_POST['wpb_wcma_cat_icon_type']) ? sanitize_key(wp_unslash($_POST['wpb_wcma_cat_icon_type'])) : '';

            if (! in_array($type, array('font', 'png'), true)) {
                $type = wpbean_me_resolve_term_icon_type($term_id);
            }

            add_term_meta($term_id, 'wpb_wcma_cat_icon_type', $type, true);
        }
    }

    /**
     * Saves the icon meta for an edited term.
     *
     * wpb_wcma_cat_icon_type is only persisted when the term has content in
     * BOTH the font and PNG/SVG fields — that's the only case
     * wpbean_me_resolve_term_icon_type() needs it to disambiguate. The type
     * <select> is always present in the form and gets resubmitted on every
     * term save whether or not it was touched, so persisting it
     * unconditionally would permanently pin every term to whatever type was
     * resolved the first time it was ever saved — silently overriding the
     * Categories Icon Settings default for good.
     */
    public function update_taxonomy_meta($term_id)
    {
        if (! current_user_can('edit_term', $term_id)) {
            return;
        }

        if (empty($_POST['_wpbean_me_taxonomy_icon_edit_nonce']) || ! wp_verify_nonce(sanitize_key(wp_unslash($_POST['_wpbean_me_taxonomy_icon_edit_nonce'])), 'wpbean_me_taxonomy_icon_edit_' . $term_id)) {
            return;
        }

        $font_value    = isset($_POST['wpb_wcma_cat_icons']) ? sanitize_text_field(wp_unslash($_POST['wpb_wcma_cat_icons'])) : '';
        $attachment_id = isset($_POST['product_cat_png_icon_id']) && '' !== $_POST['product_cat_png_icon_id']
            ? absint($_POST['product_cat_png_icon_id'])
            : 0;

        if ('' !== $font_value) {
            update_term_meta($term_id, 'wpb_wcma_cat_icons', $font_value);
        } else {
            delete_term_meta($term_id, 'wpb_wcma_cat_icons');
        }

        if ($attachment_id) {
            update_term_meta($term_id, 'product_cat_png_icon_id', $attachment_id);
        } else {
            delete_term_meta($term_id, 'product_cat_png_icon_id');
        }

        if ('' !== $font_value && $attachment_id) {
            $type = isset($_POST['wpb_wcma_cat_icon_type']) ? sanitize_key(wp_unslash($_POST['wpb_wcma_cat_icon_type'])) : '';

            if (! in_array($type, array('font', 'png'), true)) {
                $type = wpbean_me_resolve_term_icon_type($term_id);
            }

            update_term_meta($term_id, 'wpb_wcma_cat_icon_type', $type);
        } else {
            delete_term_meta($term_id, 'wpb_wcma_cat_icon_type');
        }
    }

    /**
     * Adds Icon / PNG-SVG Icon columns to the taxonomy term list table.
     */
    public function taxonomy_column_head($columns)
    {
        $columns['wpb_wcma_cat_icons']     = esc_html__('Icon', 'wpb-accordion-menu-or-category');
        $columns['wpb_wcma_cat_png_icons'] = esc_html__('PNG/SVG Icon', 'wpb-accordion-menu-or-category');

        return $columns;
    }

    /**
     * Renders the Icon / PNG-SVG Icon column content for a term row.
     */
    public function taxonomy_column_content($content, $column_name, $term_id)
    {
        if ($column_name === 'wpb_wcma_cat_icons') {
            $cat_icon = get_term_meta($term_id, 'wpb_wcma_cat_icons', true);
            if ($cat_icon) {
                $content .= '<i class="fa-2x ' . esc_attr($cat_icon) . '"></i>';
            }
        }

        if ($column_name === 'wpb_wcma_cat_png_icons') {
            $product_cat_png_icon_id = absint(get_term_meta($term_id, 'product_cat_png_icon_id', true));
            $src                     = $product_cat_png_icon_id
                ? wp_get_attachment_thumb_url($product_cat_png_icon_id)
                : WPBean_ME_URL . '/includes/features/menu-icons/admin/assets/images/placeholder.png';
            $content .= '<span class="png-icon-preview png-icon-preview-sm"><img src="' . esc_url($src) . '" alt=""></span>';
        }

        return $content;
    }

    /**
     * Prints the Font Awesome (+ optional Themify) icon grid the picker draws from.
     */
    public function print_icon_picker_markup()
    {
        if (! $this->should_load_assets()) {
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
