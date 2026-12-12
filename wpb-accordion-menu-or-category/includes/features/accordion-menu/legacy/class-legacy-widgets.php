<?php

if (! defined('ABSPATH')) {
    exit;
}

/**
 * Classic widgets with the same id_base and instance shape as the legacy
 * "WPB Accordion Menu or Category" plugins' widgets, so widgets already placed
 * in sidebars (stored in widget_<id_base> + sidebars_widgets) keep rendering.
 * Hidden from the block widgets editor's inserter — new placements should use
 * the Accordion Menu block / widget — but existing instances stay editable.
 */
class WPBean_ME_Legacy_Widgets
{
    /** @var WPBean_ME_Accordions_ShortCode */
    public static $accordion;
    /** @var WPBean_ME_Menu_ShortCode */
    public static $menu;
    /** @var WPBean_ME_Category_ShortCode */
    public static $category;

    const ID_BASES = [
        'wpb_wmca_accordion_widget',
        'wpb_wmca_menu_accordion_widget',
        'wpb_wmca_category_accordion_widget',
    ];

    public static function register(
        WPBean_ME_Accordions_ShortCode $accordion,
        WPBean_ME_Menu_ShortCode $menu,
        WPBean_ME_Category_ShortCode $category
    ) {
        self::$accordion = $accordion;
        self::$menu      = $menu;
        self::$category  = $category;

        add_action('widgets_init', function () {
            register_widget('WPBean_ME_Legacy_Accordion_Widget');

            // The two deprecated Pro widgets are only registered where they
            // are actually in use, so they don't clutter the widget list.
            if (self::has_instances('wpb_wmca_menu_accordion_widget')) {
                register_widget('WPBean_ME_Legacy_Menu_Accordion_Widget');
            }
            if (self::has_instances('wpb_wmca_category_accordion_widget')) {
                register_widget('WPBean_ME_Legacy_Category_Accordion_Widget');
            }
        });

        add_filter('widget_types_to_hide_from_legacy_widget_block', function ($widget_types) {
            return array_merge((array) $widget_types, self::ID_BASES);
        });
    }

    /**
     * Whether any instance of a widget type is saved.
     */
    private static function has_instances(string $id_base): bool
    {
        $instances = get_option('widget_' . $id_base, []);
        if (! is_array($instances)) {
            return false;
        }
        unset($instances['_multiwidget']);
        return ! empty($instances);
    }

    /**
     * Shared before/after-widget + title wrapper.
     */
    public static function output(array $args, array $instance, string $id_base, string $markup)
    {
        if ('' === trim($markup)) {
            return;
        }

        $title = apply_filters('widget_title', $instance['title'] ?? '', $instance, $id_base);

        echo $args['before_widget']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        if ('' !== (string) $title) {
            echo $args['before_title'] . esc_html($title) . $args['after_title']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        }
        echo $markup; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- renderer output
        echo $args['after_widget']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
    }

    /**
     * Form for the deprecated widgets: title stays editable, every other
     * saved setting is kept as-is (see update()).
     */
    public static function deprecated_form(WP_Widget $widget, array $instance)
    {
        ?>
        <p>
            <label for="<?php echo esc_attr($widget->get_field_id('title')); ?>"><?php esc_html_e('Title:', 'wpb-accordion-menu-or-category'); ?></label>
            <input class="widefat" type="text"
                id="<?php echo esc_attr($widget->get_field_id('title')); ?>"
                name="<?php echo esc_attr($widget->get_field_name('title')); ?>"
                value="<?php echo esc_attr($instance['title'] ?? ''); ?>" />
        </p>
        <p class="description">
            <?php esc_html_e('This widget comes from the old WPB Accordion Menu or Category plugin. It keeps working with its saved settings. To change them, build an accordion under Menu Extender → Accordions and use the "Accordion Menu" widget instead.', 'wpb-accordion-menu-or-category'); ?>
        </p>
        <?php
    }
}

/**
 * "WPB Accordion" — free + Pro (id_base wpb_wmca_accordion_widget, instance title + id).
 */
class WPBean_ME_Legacy_Accordion_Widget extends WP_Widget
{
    public function __construct()
    {
        parent::__construct(
            'wpb_wmca_accordion_widget',
            esc_html__('WPB Accordion (Legacy)', 'wpb-accordion-menu-or-category'),
            [
                'classname'                   => 'wpbean_me_accordion_widget',
                'description'                 => esc_html__('Kept for widgets added with the old WPB Accordion Menu or Category plugin. Use "Accordion Menu" for new ones.', 'wpb-accordion-menu-or-category'),
                'customize_selective_refresh' => true,
            ]
        );
    }

    public function widget($args, $instance)
    {
        $id = absint($instance['id'] ?? 0);
        if (! $id || ! WPBean_ME_Legacy_Widgets::$accordion) {
            return;
        }

        WPBean_ME_Legacy_Widgets::output(
            (array) $args,
            (array) $instance,
            $this->id_base,
            WPBean_ME_Legacy_Widgets::$accordion->render_accordion_shortcode(['id' => $id])
        );
    }

    public function form($instance)
    {
        $title = $instance['title'] ?? '';
        $id    = absint($instance['id'] ?? 0);
        ?>
        <p>
            <label for="<?php echo esc_attr($this->get_field_id('title')); ?>"><?php esc_html_e('Title:', 'wpb-accordion-menu-or-category'); ?></label>
            <input class="widefat" type="text"
                id="<?php echo esc_attr($this->get_field_id('title')); ?>"
                name="<?php echo esc_attr($this->get_field_name('title')); ?>"
                value="<?php echo esc_attr($title); ?>" />
        </p>
        <p>
            <label for="<?php echo esc_attr($this->get_field_id('id')); ?>"><?php esc_html_e('Accordion:', 'wpb-accordion-menu-or-category'); ?></label>
            <select class="widefat"
                id="<?php echo esc_attr($this->get_field_id('id')); ?>"
                name="<?php echo esc_attr($this->get_field_name('id')); ?>">
                <option value="0"><?php esc_html_e('— Select an accordion —', 'wpb-accordion-menu-or-category'); ?></option>
                <?php foreach (WPBean_ME_Elementor_Integration::get_accordion_options() as $option_id => $label) : ?>
                    <option value="<?php echo esc_attr($option_id); ?>" <?php selected($id, $option_id); ?>><?php echo esc_html($label); ?></option>
                <?php endforeach; ?>
            </select>
        </p>
        <?php
    }

    public function update($new_instance, $old_instance)
    {
        return [
            'title' => sanitize_text_field($new_instance['title'] ?? ''),
            'id'    => absint($new_instance['id'] ?? 0),
        ];
    }
}

/**
 * "WPB Menu Accordion [ Deprecated ]" — Pro (id_base wpb_wmca_menu_accordion_widget).
 */
class WPBean_ME_Legacy_Menu_Accordion_Widget extends WP_Widget
{
    public function __construct()
    {
        parent::__construct(
            'wpb_wmca_menu_accordion_widget',
            esc_html__('WPB Menu Accordion (Legacy)', 'wpb-accordion-menu-or-category'),
            ['description' => esc_html__('Kept for widgets added with the old WPB Accordion Menu or Category plugin.', 'wpb-accordion-menu-or-category')]
        );
    }

    public function widget($args, $instance)
    {
        if (! WPBean_ME_Legacy_Widgets::$menu) {
            return;
        }

        $instance = (array) $instance;
        $atts     = [
            'theme_location' => (string) ($instance['theme_location'] ?? ''),
            'menu'           => (string) ($instance['menu'] ?? ''),
            'theme'          => (string) ($instance['theme'] ?? '') ?: 'dark',
            'accordion'      => 'on' === ($instance['accordion'] ?? '') ? 'yes' : 'no',
            'depth'          => (string) ($instance['depth'] ?? '0'),
            'xclass'         => (string) ($instance['xclass'] ?? ''),
            'jc_submenu'     => 'on' === ($instance['jc_submenu'] ?? '') ? 'yes' : 'no',
        ];

        WPBean_ME_Legacy_Widgets::output((array) $args, $instance, $this->id_base, WPBean_ME_Legacy_Widgets::$menu->render_shortcode($atts));
    }

    public function form($instance)
    {
        WPBean_ME_Legacy_Widgets::deprecated_form($this, (array) $instance);
    }

    public function update($new_instance, $old_instance)
    {
        $instance          = (array) $old_instance;
        $instance['title'] = sanitize_text_field($new_instance['title'] ?? '');
        return $instance;
    }
}

/**
 * "WPB Category Accordion [ Deprecated ]" — Pro (id_base wpb_wmca_category_accordion_widget).
 */
class WPBean_ME_Legacy_Category_Accordion_Widget extends WP_Widget
{
    public function __construct()
    {
        parent::__construct(
            'wpb_wmca_category_accordion_widget',
            esc_html__('WPB Category Accordion (Legacy)', 'wpb-accordion-menu-or-category'),
            ['description' => esc_html__('Kept for widgets added with the old WPB Accordion Menu or Category plugin.', 'wpb-accordion-menu-or-category')]
        );
    }

    public function widget($args, $instance)
    {
        if (! WPBean_ME_Legacy_Widgets::$category) {
            return;
        }

        $instance = (array) $instance;
        $on       = function ($key) use ($instance) {
            return 'on' === ($instance[$key] ?? '') ? 'yes' : 'no';
        };
        $ids      = function ($key) use ($instance) {
            $value = $instance[$key] ?? [];
            return is_array($value) ? implode(', ', array_filter(array_map('absint', $value))) : (string) $value;
        };

        $atts = [
            'taxonomy'                 => (string) ($instance['taxonomy'] ?? 'category'),
            'post_type'                => (string) ($instance['post_type'] ?? 'post') ?: 'post',
            'theme'                    => (string) ($instance['theme'] ?? '') ?: 'dark',
            'child_of'                 => (string) ($instance['child_of'] ?? ''),
            'orderby'                  => (string) ($instance['orderby'] ?? 'name'),
            'order'                    => (string) ($instance['order'] ?? 'ASC'),
            'show_count'               => $on('show_count'),
            'hide_empty'               => $on('hide_empty'),
            'show_icon'                => $on('show_icon'),
            'only_child'               => $on('only_child'),
            'hierarchical'             => $on('hierarchical'),
            'number'                   => (string) ($instance['number'] ?? '0'),
            'numberposts'              => (string) ($instance['numberposts'] ?? '3'),
            'post_orderby'             => (string) ($instance['post_orderby'] ?? 'date'),
            'post_order'               => (string) ($instance['post_order'] ?? 'DESC'),
            'depth'                    => (string) ($instance['depth'] ?? '0'),
            'accordion'                => $on('accordion'),
            'show_posts'               => $on('show_posts'),
            'only_top_cats_with_posts' => $on('only_top_cats_with_posts'),
            'xclass'                   => (string) ($instance['xclass'] ?? ''),
            'include'                  => $ids('include'),
            'exclude'                  => $ids('exclude'),
        ];

        WPBean_ME_Legacy_Widgets::output((array) $args, $instance, $this->id_base, WPBean_ME_Legacy_Widgets::$category->render_shortcode($atts));
    }

    public function form($instance)
    {
        WPBean_ME_Legacy_Widgets::deprecated_form($this, (array) $instance);
    }

    public function update($new_instance, $old_instance)
    {
        $instance          = (array) $old_instance;
        $instance['title'] = sanitize_text_field($new_instance['title'] ?? '');
        return $instance;
    }
}
