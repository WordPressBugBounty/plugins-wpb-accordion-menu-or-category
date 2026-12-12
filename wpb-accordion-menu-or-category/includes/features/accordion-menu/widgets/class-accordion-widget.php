<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * "Accordion Menu" classic widget.
 *
 * Classic-widget counterpart of the wpbean-menu-extender/accordion-menu block:
 * stores only a title + accordion id and renders through the same
 * WPBean_ME_Accordions_ShortCode renderer as [wpb_wmca_accordion_pro].
 * Registered from WPBean_ME_Accordion_Menu, so it disappears when the
 * Accordion Menu feature is turned off. Hidden from the block-based widgets
 * editor's inserter, where the block covers the same job.
 */
class WPBean_ME_Accordion_Widget extends WP_Widget
{
    const ID_BASE = 'wpbean_me_accordion_menu';

    /** @var WPBean_ME_Accordions_ShortCode|null */
    private static $shortcode;

    public static function register(WPBean_ME_Accordions_ShortCode $shortcode)
    {
        self::$shortcode = $shortcode;

        add_action('widgets_init', function () {
            register_widget(__CLASS__);
        });

        // The block widgets editor already offers the Accordion Menu block;
        // listing this widget there too (as a Legacy Widget) shows two
        // look-alike "Accordion Menu" entries. Hide it from that inserter,
        // like core does for its own widgets — existing instances still work.
        add_filter('widget_types_to_hide_from_legacy_widget_block', function ($widget_types) {
            $widget_types[] = self::ID_BASE;
            return $widget_types;
        });
    }

    public function __construct()
    {
        parent::__construct(
            self::ID_BASE,
            esc_html__('Accordion Menu (Classic)', 'wpb-accordion-menu-or-category'),
            array(
                'classname'                   => 'wpbean_me_accordion_widget',
                'description'                 => esc_html__('Display one of your WPBean Menu Extender accordion menus.', 'wpb-accordion-menu-or-category'),
                'customize_selective_refresh' => true,
                'show_instance_in_rest'       => true,
            )
        );
    }

    public function widget($args, $instance)
    {
        $id = absint($instance['accordion_id'] ?? 0);
        if (!$id || !self::$shortcode) {
            return;
        }

        $markup = self::$shortcode->render_accordion_shortcode(array('id' => $id));
        if ('' === trim($markup)) {
            return;
        }

        $title = apply_filters('widget_title', $instance['title'] ?? '', $instance, $this->id_base);

        echo $args['before_widget']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

        if ('' !== $title) {
            echo $args['before_title'] . esc_html($title) . $args['after_title']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        }

        echo $markup; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- renderer output

        echo $args['after_widget']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
    }

    public function form($instance)
    {
        $title        = $instance['title'] ?? '';
        $accordion_id = absint($instance['accordion_id'] ?? 0);
        $accordions   = self::get_accordions();
        $list_url     = admin_url('admin.php?page=wpb-accordions');
        ?>
        <p>
            <label for="<?php echo esc_attr($this->get_field_id('title')); ?>"><?php esc_html_e('Title:', 'wpb-accordion-menu-or-category'); ?></label>
            <input class="widefat" type="text"
                id="<?php echo esc_attr($this->get_field_id('title')); ?>"
                name="<?php echo esc_attr($this->get_field_name('title')); ?>"
                value="<?php echo esc_attr($title); ?>" />
        </p>

        <?php if (empty($accordions)) : ?>
            <p>
                <?php
                printf(
                    /* translators: %s: link to the accordion list screen */
                    esc_html__('No published accordions yet. %s', 'wpb-accordion-menu-or-category'),
                    '<a href="' . esc_url($list_url) . '">' . esc_html__('Create one', 'wpb-accordion-menu-or-category') . '</a>'
                );
                ?>
            </p>
        <?php else : ?>
            <p>
                <label for="<?php echo esc_attr($this->get_field_id('accordion_id')); ?>"><?php esc_html_e('Accordion:', 'wpb-accordion-menu-or-category'); ?></label>
                <select class="widefat"
                    id="<?php echo esc_attr($this->get_field_id('accordion_id')); ?>"
                    name="<?php echo esc_attr($this->get_field_name('accordion_id')); ?>">
                    <option value="0"><?php esc_html_e('— Select an accordion —', 'wpb-accordion-menu-or-category'); ?></option>
                    <?php foreach ($accordions as $accordion) : ?>
                        <option value="<?php echo esc_attr($accordion['id']); ?>" <?php selected($accordion_id, $accordion['id']); ?>>
                            <?php echo esc_html(sprintf('%s (#%d)', $accordion['title'] !== '' ? $accordion['title'] : __('(no title)', 'wpb-accordion-menu-or-category'), $accordion['id'])); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </p>
            <p>
                <?php if ($accordion_id) : ?>
                    <a href="<?php echo esc_url(admin_url('admin.php?page=wpb-accordion&id=' . $accordion_id)); ?>" target="_blank"><?php esc_html_e('Edit this accordion', 'wpb-accordion-menu-or-category'); ?></a> |
                <?php endif; ?>
                <a href="<?php echo esc_url($list_url); ?>" target="_blank"><?php esc_html_e('Manage accordions', 'wpb-accordion-menu-or-category'); ?></a>
            </p>
        <?php endif; ?>
        <?php
    }

    public function update($new_instance, $old_instance)
    {
        return array(
            'title'        => sanitize_text_field($new_instance['title'] ?? ''),
            'accordion_id' => absint($new_instance['accordion_id'] ?? 0),
        );
    }

    /**
     * Published accordions for the dropdown — same query the block uses.
     */
    private static function get_accordions()
    {
        $repository = new WPBean_ME_Accordions_Repository();
        $result     = $repository->get_accordions(array(
            'status'   => 'publish',
            'per_page' => 500,
        ));

        return array_map(function ($row) {
            return array(
                'id'    => (int) $row['id'],
                'title' => html_entity_decode($row['title'], ENT_QUOTES, get_bloginfo('charset')),
            );
        }, $result['items'] ?? array());
    }
}
