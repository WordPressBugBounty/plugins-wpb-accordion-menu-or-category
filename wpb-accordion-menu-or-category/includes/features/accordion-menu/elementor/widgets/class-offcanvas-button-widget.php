<?php

use Elementor\Controls_Manager;

if (! defined('ABSPATH')) {
    exit;
}

/**
 * "WPB Off-Canvas Button" Elementor widget — the trigger for an off-canvas
 * accordion (the panel itself is printed in wp_footer). Same widget name and
 * `shortcode_id` control as the legacy Pro "Off-Canvas Trigger" widget.
 */
class WPBean_ME_Elementor_OffCanvas_Button_Widget extends WPBean_ME_Elementor_Widget_Base
{
    public function get_name()
    {
        return 'wpb-accordion-menu-off-canvas-trigger';
    }

    public function get_title()
    {
        return esc_html__('WPB Off-Canvas Button', 'wpb-accordion-menu-or-category');
    }

    public function get_icon()
    {
        return 'eicon-menu-bar';
    }

    public function get_keywords()
    {
        return ['off-canvas', 'offcanvas', 'hamburger', 'menu', 'button', 'trigger', 'wpbean', 'wpb'];
    }

    protected function register_controls()
    {
        $this->start_controls_section('section_content', [
            'label' => esc_html__('Off-Canvas Button', 'wpb-accordion-menu-or-category'),
        ]);

        $this->add_control('shortcode_id', [
            'label'       => esc_html__('Select an Off-Canvas Accordion', 'wpb-accordion-menu-or-category'),
            'description' => esc_html__('Only accordions with Off-Canvas turned on are listed.', 'wpb-accordion-menu-or-category'),
            'type'        => Controls_Manager::SELECT,
            'options'     => ['' => esc_html__('— Select —', 'wpb-accordion-menu-or-category')] + WPBean_ME_Elementor_Integration::get_accordion_options(true),
            'default'     => '',
        ]);

        $this->end_controls_section();
    }

    protected function render()
    {
        $settings = $this->get_settings_for_display();
        $id       = absint($settings['shortcode_id'] ?? 0);

        if (! $id) {
            $this->editor_placeholder(__('Select an off-canvas accordion in the widget settings.', 'wpb-accordion-menu-or-category'));
            return;
        }

        $markup = WPBean_ME_Elementor_Integration::$offcanvas->offcanvas_button_shortcode(['id' => $id]);
        if ('' === trim($markup)) {
            $this->editor_placeholder(__('This accordion has Off-Canvas turned off.', 'wpb-accordion-menu-or-category'));
            return;
        }

        echo '<div class="wpb-wamc-offcanvas-trigger-elementor-widget">' . $markup . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- renderer output
    }
}
