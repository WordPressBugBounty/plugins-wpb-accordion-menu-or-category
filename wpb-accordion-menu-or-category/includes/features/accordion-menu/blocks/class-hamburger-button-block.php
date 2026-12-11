<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * "Hamburger Button" Gutenberg block (wpbean-menu-extender/hamburger-button).
 *
 * Block twin of [wpb_wmca_hamburger_button id="X"]: places the standalone
 * hamburger trigger of an accordion whose Hamburger Button Placement is
 * "Custom Location" (hamburgerType = custom_locations). Dynamic block — it
 * stores only the accordion id and renders through the same
 * WPBean_ME_Accordions_ShortCode::render_hamburger_button_shortcode() as the
 * shortcode. accordion.js binds it via [data-wpbm-id], same as the shortcode.
 *
 * The inserter category, editor-canvas assets (accordion.css) etc. are set
 * up by WPBean_ME_Accordion_Block, which is always constructed alongside
 * this class from WPBean_ME_Accordion_Menu::classes_initializer().
 */
class WPBean_ME_Hamburger_Button_Block
{
    const BLOCK_NAME = 'wpbean-menu-extender/hamburger-button';

    /** @var WPBean_ME_Accordions_ShortCode */
    private $shortcode;

    public function __construct(WPBean_ME_Accordions_ShortCode $shortcode)
    {
        $this->shortcode = $shortcode;

        add_action('init', array($this, 'register'));
        add_action('enqueue_block_editor_assets', array($this, 'localize_editor_data'));
    }

    public function register()
    {
        $block_dir = WPBean_ME_PATH . '/includes/features/accordion-menu/blocks/hamburger-button';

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

        // Returns '' unless the accordion's hamburger is enabled with
        // Button Placement = Custom Location.
        $markup = $this->shortcode->render_hamburger_button_shortcode(array('id' => $id));
        if ('' === trim($markup)) {
            return '';
        }

        return sprintf('<div %s>%s</div>', get_block_wrapper_attributes(), $markup);
    }

    /**
     * Whether an accordion config places its hamburger button via shortcode/block.
     */
    public static function uses_custom_location_button(array $config): bool
    {
        return !empty($config['hamburger']) && 'custom_locations' === ($config['hamburgerType'] ?? '');
    }

    /**
     * Hands the editor script the published accordions that have a
     * custom-location hamburger button (the only ones this block can render).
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
            if (!self::uses_custom_location_button(is_array($row['config'] ?? null) ? $row['config'] : array())) {
                continue;
            }
            $accordions[] = array(
                'id'    => (int) $row['id'],
                'title' => html_entity_decode($row['title'], ENT_QUOTES, get_bloginfo('charset')),
            );
        }

        wp_add_inline_script(
            $handle,
            'window.wpbeanMeHamburgerBlock = ' . wp_json_encode(array(
                'accordions' => $accordions,
                'listUrl'    => admin_url('admin.php?page=wpb-accordions'),
                'editUrl'    => admin_url('admin.php?page=wpb-accordion&id='),
            )) . ';',
            'before'
        );
    }
}
