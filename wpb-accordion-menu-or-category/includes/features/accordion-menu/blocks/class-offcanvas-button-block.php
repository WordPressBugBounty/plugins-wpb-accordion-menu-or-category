<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * "Off-Canvas Button" Gutenberg block (wpbean-menu-extender/offcanvas-button).
 *
 * Block twin of [wpbean_me_offcanvas_button id="X"]: places the trigger button
 * of an accordion that has Off-Canvas enabled. Dynamic block — it stores only
 * the accordion id and renders through the same
 * WPBean_ME_OffCanvas_ShortCode::offcanvas_button_shortcode() as the
 * shortcode. The panel itself is printed in wp_footer for every off-canvas
 * accordion (offcanvas_enabled_shortcodes()), and accordion.js binds any
 * .wpbean_me_offcanvas_trigger[data-id] to it — nothing block-specific.
 *
 * The inserter category, editor-canvas assets (accordion.css) etc. are set
 * up by WPBean_ME_Accordion_Block, which is always constructed alongside
 * this class from WPBean_ME_Accordion_Menu::classes_initializer().
 */
class WPBean_ME_OffCanvas_Button_Block
{
    const BLOCK_NAME = 'wpbean-menu-extender/offcanvas-button';

    /** @var WPBean_ME_OffCanvas_ShortCode */
    private $shortcode;

    public function __construct(WPBean_ME_OffCanvas_ShortCode $shortcode)
    {
        $this->shortcode = $shortcode;

        add_action('init', array($this, 'register'));
        add_action('enqueue_block_editor_assets', array($this, 'localize_editor_data'));
    }

    public function register()
    {
        $block_dir = WPBean_ME_PATH . '/includes/features/accordion-menu/blocks/offcanvas-button';

        // Not built yet (`npm run build`).
        if (!file_exists($block_dir . '/block.json')) {
            return;
        }

        register_block_type($block_dir, array(
            'render_callback' => array($this, 'render'),
        ));

        // Same stale-editorStyle cache-bust as WPBean_ME_Accordion_Block::register().
        $style_handle = generate_block_asset_handle(self::BLOCK_NAME, 'editorStyle');
        $style_file   = $block_dir . '/index.css';
        $styles       = wp_styles();
        if (isset($styles->registered[$style_handle]) && file_exists($style_file)) {
            $styles->registered[$style_handle]->ver = (string) filemtime($style_file);
        }
    }

    public function render($attributes)
    {
        $id = absint($attributes['accordionId'] ?? 0);
        if (!$id) {
            return '';
        }

        // Returns '' unless the accordion has Off-Canvas enabled.
        $markup = $this->shortcode->offcanvas_button_shortcode(array('id' => $id));
        if ('' === trim($markup)) {
            return '';
        }

        return sprintf('<div %s>%s</div>', get_block_wrapper_attributes(), $markup);
    }

    /**
     * Hands the editor script the published off-canvas accordions (the only
     * ones this block can render), plus each one's Button Visibility so the
     * editor can say where the button actually shows.
     */
    public function localize_editor_data()
    {
        $handle = generate_block_asset_handle(self::BLOCK_NAME, 'editorScript');

        $repository = new WPBean_ME_Accordions_Repository();
        $result     = $repository->get_accordions(array(
            'status'   => 'publish',
            'per_page' => 500,
        ));

        $accordions = array();
        foreach ($result['items'] ?? array() as $row) {
            $config = is_array($row['config'] ?? null) ? $row['config'] : array();
            if (empty($config['offCanvas'])) {
                continue;
            }

            $visibility = $config['offCanvasBtnVisibility'] ?? array();

            $accordions[] = array(
                'id'         => (int) $row['id'],
                'title'      => html_entity_decode($row['title'], ENT_QUOTES, get_bloginfo('charset')),
                'visibility' => is_array($visibility) ? array_values(array_map('strval', $visibility)) : array(),
            );
        }

        wp_add_inline_script(
            $handle,
            'window.wpbeanMeOffCanvasBlock = ' . wp_json_encode(array(
                'accordions' => $accordions,
                'listUrl'    => admin_url('admin.php?page=wpb-accordions'),
                'editUrl'    => admin_url('admin.php?page=wpb-accordion&id='),
            )) . ';',
            'before'
        );
    }
}
