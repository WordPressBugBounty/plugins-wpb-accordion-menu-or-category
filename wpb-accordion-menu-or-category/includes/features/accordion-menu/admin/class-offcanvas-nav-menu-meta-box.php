<?php

if (! defined('ABSPATH')) exit;

/**
 * Adds an "Off-Canvas Buttons" box to the Appearance > Menus screen sidebar,
 * listing every published accordion that has Off-Canvas enabled, so its
 * trigger button can be dropped into any menu at any position/depth.
 *
 * Same technique as WPBean_ME_Login_Logout_Nav_Menu_Meta_Box: the checkbox
 * markup is a hand-written copy of Walker_Nav_Menu_Checklist's output, so
 * core's own nav-menu.js "Add to Menu" AJAX flow adds the items with no
 * custom JS. Each item is saved as a `type=custom` item (URL `#`) tagged with
 * a marker class (self::CLASS_PREFIX . <accordion id>); maybe_tag_item()
 * persists that id as post meta (self::META_KEY) on save so the item keeps
 * its identity even if the class is later edited out.
 *
 * Frontend rendering lives in WPBean_ME_OffCanvas_ShortCode
 * (prepare_menu_item_triggers() / render_menu_item_trigger()).
 */
class WPBean_ME_OffCanvas_Nav_Menu_Meta_Box
{
    const META_KEY     = '_wpbean_me_offcanvas_id';
    const CLASS_PREFIX = 'wpbean-me-offcanvas-item--';

    public function __construct()
    {
        add_action('admin_head-nav-menus.php', [$this, 'register_meta_box']);
        add_action('wp_update_nav_menu_item', [$this, 'maybe_tag_item'], 10, 3);
    }

    public function register_meta_box()
    {
        add_meta_box(
            'wpbean-me-offcanvas-buttons',
            __('Off-Canvas Buttons', 'wpb-accordion-menu-or-category'),
            [$this, 'render_meta_box'],
            'nav-menus',
            'side',
            'default'
        );
    }

    /**
     * Published accordions with Off-Canvas enabled.
     */
    private function items(): array
    {
        $repo   = new WPBean_ME_Accordions_Repository();
        $result = $repo->get_accordions(['per_page' => 500, 'status' => 'publish']);

        $items = [];
        foreach ($result['items'] ?? [] as $row) {
            if (empty($row['config']['offCanvas'])) {
                continue;
            }
            $btn_title = trim((string) ($row['config']['offCanvasBtnTitle'] ?? ''));
            $items[]   = [
                'id'        => (int) $row['id'],
                /* translators: %d: accordion ID */
                'title'     => $row['title'] !== '' ? $row['title'] : sprintf(__('Accordion #%d', 'wpb-accordion-menu-or-category'), $row['id']),
                'btn_title' => $btn_title !== '' ? $btn_title : __('Menu', 'wpb-accordion-menu-or-category'),
            ];
        }

        return $items;
    }

    public function render_meta_box()
    {
        global $nav_menu_selected_id;

        $items = $this->items();
        ?>
        <div id="wpbean-me-offcanvas-buttons" class="posttypediv">
            <?php if (empty($items)) : ?>
                <p>
                    <?php esc_html_e('No off-canvas menus found. Enable Off-Canvas on a published accordion to add its trigger button here.', 'wpb-accordion-menu-or-category'); ?>
                    <a href="<?php echo esc_url(admin_url('admin.php?page=wpb-accordions')); ?>"><?php esc_html_e('Manage Accordions', 'wpb-accordion-menu-or-category'); ?></a>
                </p>
            <?php else : ?>
                <div class="tabs-panel tabs-panel-active" role="region" aria-label="<?php esc_attr_e('Off-Canvas Buttons', 'wpb-accordion-menu-or-category'); ?>" tabindex="0">
                    <ul class="categorychecklist form-no-clear">
                        <?php foreach ($items as $index => $item) :
                            $placeholder = -1 - $index;
                        ?>
                            <li>
                                <label class="menu-item-title">
                                    <input type="checkbox"<?php wp_nav_menu_disabled_check($nav_menu_selected_id); ?> class="menu-item-checkbox" name="menu-item[<?php echo esc_attr($placeholder); ?>][menu-item-object-id]" value="<?php echo esc_attr($placeholder); ?>" />
                                    <?php echo esc_html($item['title']); ?>
                                    <span class="description">(#<?php echo esc_html($item['id']); ?>)</span>
                                </label>
                                <input type="hidden" class="menu-item-db-id" name="menu-item[<?php echo esc_attr($placeholder); ?>][menu-item-db-id]" value="0" />
                                <input type="hidden" class="menu-item-object" name="menu-item[<?php echo esc_attr($placeholder); ?>][menu-item-object]" value="custom" />
                                <input type="hidden" class="menu-item-parent-id" name="menu-item[<?php echo esc_attr($placeholder); ?>][menu-item-parent-id]" value="0" />
                                <input type="hidden" class="menu-item-type" name="menu-item[<?php echo esc_attr($placeholder); ?>][menu-item-type]" value="custom" />
                                <input type="hidden" class="menu-item-title" name="menu-item[<?php echo esc_attr($placeholder); ?>][menu-item-title]" value="<?php echo esc_attr($item['btn_title']); ?>" />
                                <input type="hidden" class="menu-item-url" name="menu-item[<?php echo esc_attr($placeholder); ?>][menu-item-url]" value="#" />
                                <input type="hidden" class="menu-item-target" name="menu-item[<?php echo esc_attr($placeholder); ?>][menu-item-target]" value="" />
                                <input type="hidden" class="menu-item-attr-title" name="menu-item[<?php echo esc_attr($placeholder); ?>][menu-item-attr-title]" value="" />
                                <input type="hidden" class="menu-item-classes" name="menu-item[<?php echo esc_attr($placeholder); ?>][menu-item-classes]" value="<?php echo esc_attr(self::CLASS_PREFIX . $item['id']); ?>" />
                                <input type="hidden" class="menu-item-xfn" name="menu-item[<?php echo esc_attr($placeholder); ?>][menu-item-xfn]" value="" />
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
                <p class="howto" style="clear:both;margin:8px 0 0;">
                    <?php esc_html_e('The item\'s Navigation Label is used as the button text (Text Only / Icon + Text button types).', 'wpb-accordion-menu-or-category'); ?>
                </p>
                <p class="button-controls" data-items-type="wpbean-me-offcanvas-buttons">
                    <span class="list-controls hide-if-no-js">
                        <input type="checkbox"<?php wp_nav_menu_disabled_check($nav_menu_selected_id); ?> id="wpbean-me-offcanvas-buttons-tab" class="select-all" />
                        <label for="wpbean-me-offcanvas-buttons-tab"><?php esc_html_e('Select All', 'wpb-accordion-menu-or-category'); ?></label>
                    </span>
                    <span class="add-to-menu">
                        <input type="submit"<?php wp_nav_menu_disabled_check($nav_menu_selected_id); ?> class="button submit-add-to-menu right" value="<?php esc_attr_e('Add to Menu', 'wpb-accordion-menu-or-category'); ?>" name="add-wpbean-me-offcanvas-buttons-item" id="submit-wpbean-me-offcanvas-buttons" />
                        <span class="spinner"></span>
                    </span>
                </p>
            <?php endif; ?>
        </div>
        <?php
    }

    /**
     * Persists the marker class's accordion id as post meta. Core has already
     * turned $args['menu-item-classes'] into an array by the time this fires.
     */
    public function maybe_tag_item($menu_id, $menu_item_db_id, $args)
    {
        $classes = isset($args['menu-item-classes']) ? (array) $args['menu-item-classes'] : [];

        foreach ($classes as $class) {
            $class = (string) $class;
            if (0 !== strpos($class, self::CLASS_PREFIX)) {
                continue;
            }

            $id = absint(substr($class, strlen(self::CLASS_PREFIX)));
            if ($id) {
                update_post_meta($menu_item_db_id, self::META_KEY, $id);
            }
            return;
        }
    }
}
