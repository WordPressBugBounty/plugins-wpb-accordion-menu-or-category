<?php

if (! defined('ABSPATH')) {
    exit;
}

/**
 * Shared bits of the plugin's Elementor widgets. Loaded only from
 * WPBean_ME_Elementor_Integration::register_widgets(), when Elementor's
 * Widget_Base exists.
 */
abstract class WPBean_ME_Elementor_Widget_Base extends \Elementor\Widget_Base
{
    public function get_categories()
    {
        return [WPBean_ME_Elementor_Integration::CATEGORY];
    }

    public function get_icon()
    {
        return 'eicon-accordion';
    }

    public function get_script_depends()
    {
        return ['wpbean_me_accordion_script'];
    }

    public function get_style_depends()
    {
        return ['wpbean_me_accordion_style'];
    }

    /**
     * Output depends on the current page (open/active items), so Elementor's
     * element cache must not store it.
     */
    public function is_dynamic_content(): bool
    {
        return true;
    }

    /**
     * Editor-only hint shown instead of empty output.
     */
    protected function editor_placeholder(string $message)
    {
        if (class_exists('\Elementor\Plugin') && \Elementor\Plugin::$instance->editor && \Elementor\Plugin::$instance->editor->is_edit_mode()) {
            printf(
                '<div class="wpbean-me-elementor-placeholder" style="padding:16px;border:1px dashed #5b6af0;border-radius:4px;background:#f6f7fe;font-size:13px;">%s</div>',
                esc_html($message)
            );
        }
    }
}

/**
 * Base for the hidden compatibility widgets: never offered in the panel,
 * but existing instances render and stay editable.
 */
abstract class WPBean_ME_Elementor_Legacy_Widget_Base extends WPBean_ME_Elementor_Widget_Base
{
    public function show_in_panel()
    {
        return false;
    }

    public function get_categories()
    {
        return ['general'];
    }
}
