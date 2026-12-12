<?php

use Elementor\Controls_Manager;

if (! defined('ABSPATH')) {
    exit;
}

/**
 * "WPB Accordion Menu" Elementor widget — places one of the plugin's
 * accordions. Same widget name and control IDs (`shortcode_id`,
 * `show_in_popup`) as the legacy free/Pro "WPB Accordion" widget, so pages
 * built with it keep working (migrated accordions keep their legacy IDs).
 */
class WPBean_ME_Elementor_Accordion_Widget extends WPBean_ME_Elementor_Widget_Base
{
    public function get_name()
    {
        return 'wpb-accordion-menu-or-category-pro';
    }

    public function get_title()
    {
        return esc_html__('WPB Accordion Menu', 'wpb-accordion-menu-or-category');
    }

    public function get_keywords()
    {
        return ['accordion', 'category', 'menu', 'posts', 'products', 'accordion menu', 'list', 'taxonomy', 'wpbean', 'wpb'];
    }

    protected function register_controls()
    {
        $this->start_controls_section('section_content', [
            'label' => esc_html__('Accordion', 'wpb-accordion-menu-or-category'),
        ]);

        $this->add_control('shortcode_id', [
            'label'   => esc_html__('Select an Accordion', 'wpb-accordion-menu-or-category'),
            'type'    => Controls_Manager::SELECT,
            'options' => ['' => esc_html__('— Select —', 'wpb-accordion-menu-or-category')] + WPBean_ME_Elementor_Integration::get_accordion_options(),
            'default' => '',
        ]);

        $this->add_control('shortcode_skin', [
            'label'       => esc_html__('Skin', 'wpb-accordion-menu-or-category'),
            'description' => esc_html__('Leave on "Accordion\'s saved skin" to use the skin set in the accordion editor.', 'wpb-accordion-menu-or-category'),
            'type'        => Controls_Manager::SELECT,
            'options'     => ['' => esc_html__('Accordion\'s saved skin', 'wpb-accordion-menu-or-category')] + WPBean_ME_Accordion_Block::get_skins(),
            'default'     => '',
        ]);

        // Legacy control (default kept): marks the wrapper for accordions
        // placed inside an Elementor Popup.
        $this->add_control('show_in_popup', [
            'label'        => esc_html__('Using in Elementor Popup', 'wpb-accordion-menu-or-category'),
            'description'  => esc_html__('Turn on if this accordion is placed in an Elementor popup.', 'wpb-accordion-menu-or-category'),
            'type'         => Controls_Manager::SWITCHER,
            'label_on'     => esc_html__('Yes', 'wpb-accordion-menu-or-category'),
            'label_off'    => esc_html__('No', 'wpb-accordion-menu-or-category'),
            'return_value' => 'yes',
            'default'      => 'yes',
        ]);

        $this->add_control('manage_link', [
            'type' => Controls_Manager::RAW_HTML,
            'raw'  => sprintf(
                '<a href="%s" target="_blank">%s</a>',
                esc_url(admin_url('admin.php?page=wpb-accordions')),
                esc_html__('Create or edit accordions', 'wpb-accordion-menu-or-category')
            ),
        ]);

        $this->end_controls_section();
    }

    protected function render()
    {
        $settings = $this->get_settings_for_display();
        $id       = absint($settings['shortcode_id'] ?? 0);

        if (! $id) {
            $this->editor_placeholder(__('Select an accordion in the widget settings.', 'wpb-accordion-menu-or-category'));
            return;
        }

        $atts = ['id' => $id];
        $skin = (string) ($settings['shortcode_skin'] ?? '');
        if ('' !== $skin && array_key_exists($skin, WPBean_ME_Accordion_Block::get_skins())) {
            $atts['shortcode_skin'] = $skin;
        }

        $markup = WPBean_ME_Elementor_Integration::$accordion->render_accordion_shortcode($atts);
        if ('' === trim($markup)) {
            $this->editor_placeholder(__('This accordion has nothing to show (it may be unpublished or have no data source).', 'wpb-accordion-menu-or-category'));
            return;
        }

        printf(
            '<div class="wpb-wamc-elementor-widget wpbean-me-elementor-accordion%s">%s</div>',
            'yes' === ($settings['show_in_popup'] ?? '') ? ' wpb-wamc-elementor-widget-show-in-popup' : '',
            $markup // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- renderer output
        );
    }
}
