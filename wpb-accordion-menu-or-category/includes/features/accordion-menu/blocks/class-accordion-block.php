<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * "Accordion Menu" Gutenberg block (wpbean-menu-extender/accordion-menu).
 *
 * Dynamic block: it stores only the accordion id and renders through the same
 * WPBean_ME_Accordions_ShortCode renderer as [wpb_wmca_accordion_pro], both on
 * the frontend and in the editor (via the core block-renderer REST route).
 * Registered from WPBean_ME_Accordion_Menu, so it disappears when the
 * Accordion Menu feature is turned off.
 */
class WPBean_ME_Accordion_Block
{
    const BLOCK_NAME = 'wpbean-menu-extender/accordion-menu';

    /** Inserter category shared by the plugin's blocks (block.json `category`). */
    const CATEGORY = 'wpbean-menu-extender';

    /** @var WPBean_ME_Accordions_ShortCode */
    private $shortcode;

    /** @var WPBean_ME_Accordion_Menu */
    private $feature;

    public function __construct(WPBean_ME_Accordions_ShortCode $shortcode, WPBean_ME_Accordion_Menu $feature)
    {
        $this->shortcode = $shortcode;
        $this->feature   = $feature;

        add_action('init', array($this, 'register'));
        add_filter('block_categories_all', array($this, 'register_block_category'));
        add_action('enqueue_block_editor_assets', array($this, 'localize_editor_data'));
        add_action('enqueue_block_assets', array($this, 'enqueue_editor_canvas_assets'));
    }

    public function register()
    {
        $block_dir = WPBean_ME_PATH . '/includes/features/accordion-menu/blocks/accordion-menu';

        // Not built yet (`npm run build`).
        if (!file_exists($block_dir . '/block.json')) {
            return;
        }

        register_block_type($block_dir, array(
            'render_callback' => array($this, 'render'),
        ));

        // block.json has no `version`, so core registers editorStyle with
        // ?ver=<WP version> — browsers then keep serving a stale index.css
        // after a rebuild. Bust it with the file's mtime instead.
        $style_handle = generate_block_asset_handle(self::BLOCK_NAME, 'editorStyle');
        $style_file   = $block_dir . '/index.css';
        $styles       = wp_styles();
        if (isset($styles->registered[$style_handle]) && file_exists($style_file)) {
            $styles->registered[$style_handle]->ver = (string) filemtime($style_file);
        }
    }

    /**
     * Adds a "Menu Extender" section to the block inserter so the plugin's
     * blocks are grouped and visibly branded. The brand logo is swapped in
     * client-side (index.js → updateCategory) since PHP only accepts a dashicon.
     */
    public function register_block_category($categories)
    {
        foreach ($categories as $category) {
            if (isset($category['slug']) && self::CATEGORY === $category['slug']) {
                return $categories;
            }
        }

        $categories[] = array(
            'slug'  => self::CATEGORY,
            'title' => __('Menu Extender', 'wpb-accordion-menu-or-category'),
            'icon'  => 'menu-alt',
        );

        return $categories;
    }

    /**
     * Skins the block's "Skin" override can pick — the same presets as the
     * accordion editor's Style → Skin picker (StylePanel.jsx SKIN_OPTIONS),
     * each backed by a .wpbean_me_accordion_wrapper_theme_<slug> rule set
     * in accordion.css.
     *
     * @return array<string,string> slug => label
     */
    public static function get_skins()
    {
        return array(
            'dark'            => __('Dark', 'wpb-accordion-menu-or-category'),
            'new_one'         => __('New One', 'wpb-accordion-menu-or-category'),
            'transparent'     => __('Transparent', 'wpb-accordion-menu-or-category'),
            'minimal'         => __('Minimal', 'wpb-accordion-menu-or-category'),
            'material_design' => __('Material Design', 'wpb-accordion-menu-or-category'),
            'flat_design'     => __('Flat Design', 'wpb-accordion-menu-or-category'),
            'simple'          => __('Simple', 'wpb-accordion-menu-or-category'),
            'documentation'   => __('Documentation', 'wpb-accordion-menu-or-category'),
        );
    }

    /** @return string */
    public static function force_expanded_state()
    {
        return 'expanded';
    }

    public function render($attributes)
    {
        $id = absint($attributes['accordionId'] ?? 0);
        if (!$id) {
            return '';
        }

        // Editor preview (core block-renderer REST route): drop the "Edit
        // ShortCode" link — the block sidebar already links to the editor —
        // and always render the hamburger panel expanded, so a "Collapsed"
        // initial state doesn't leave an empty block in the editor. The
        // frontend still follows the configured initial state.
        $is_editor_preview = defined('REST_REQUEST') && REST_REQUEST;
        if ($is_editor_preview) {
            add_filter('wpbean_me_show_accordion_edit_link', '__return_false');
            add_filter('wpbean_me_hamburger_default_state', array(__CLASS__, 'force_expanded_state'));
        }

        // Per-block skin override: passed as the shortcode's `shortcode_skin`
        // attribute, so only this block instance changes — the accordion's
        // saved config (and every other place showing it) is untouched.
        $skin = sanitize_key($attributes['skin'] ?? '');
        if (!array_key_exists($skin, self::get_skins())) {
            $skin = '';
        }

        $markup = $this->shortcode->render_accordion_shortcode(array(
            'id'             => $id,
            'shortcode_skin' => $skin,
        ));

        if ($is_editor_preview) {
            remove_filter('wpbean_me_show_accordion_edit_link', '__return_false');
            remove_filter('wpbean_me_hamburger_default_state', array(__CLASS__, 'force_expanded_state'));
        }
        if ('' === trim($markup)) {
            return '';
        }

        return sprintf('<div %s>%s</div>', get_block_wrapper_attributes(), $markup);
    }

    /**
     * Hands the editor script the list of published accordions for the
     * sidebar dropdown, so editors who can't reach the manage_options-gated
     * accordions REST route still get the list.
     */
    public function localize_editor_data()
    {
        $handle = generate_block_asset_handle(self::BLOCK_NAME, 'editorScript');

        $repository = new WPBean_ME_Accordions_Repository();
        $result     = $repository->get_accordions(array(
            'status'   => 'publish',
            'per_page' => 500,
        ));

        $accordions = array_map(function ($row) {
            return array(
                'id'    => (int) $row['id'],
                'title' => html_entity_decode($row['title'], ENT_QUOTES, get_bloginfo('charset')),
                'skin'  => sanitize_key($row['config']['skin'] ?? 'dark'),
            );
        }, $result['items'] ?? array());

        wp_add_inline_script(
            $handle,
            'window.wpbeanMeAccordionBlock = ' . wp_json_encode(array(
                'accordions' => $accordions,
                'skins'      => self::get_skins(),
                'listUrl'    => admin_url('admin.php?page=wpb-accordions'),
                'editUrl'    => admin_url('admin.php?page=wpb-accordion&id='),
            )) . ';',
            'before'
        );
    }

    /**
     * Loads the real frontend accordion.js/css (plus icon fonts) into the
     * editor canvas so the block preview looks and behaves exactly like the
     * frontend. enqueue_block_assets also fires on the frontend — skip it
     * there, the shortcode renderer enqueues what it needs itself.
     */
    public function enqueue_editor_canvas_assets()
    {
        if (!is_admin()) {
            return;
        }

        // The iframe assets can be collected before admin_enqueue_scripts
        // (where these handles are normally registered) has fired.
        if (!wp_script_is('wpbean_me_accordion_script', 'registered')) {
            $this->feature->register_assets();
        }

        wp_enqueue_script('wpbean_me_accordion_script');

        // Clicking a menu link focuses it inside the editor canvas, where the
        // editor/theme focus ring shows up. Hide it for mouse clicks; keep it
        // while keyboard-navigating (accordion.js adds wpbean_me_link_tabbed).
        wp_register_style('wpbean_me_accordion_block_editor', false, array(), WPBean_ME_VERSION);
        wp_add_inline_style(
            'wpbean_me_accordion_block_editor',
            '.wpbean_me_accordion_wrapper:not(.wpbean_me_link_tabbed) a:focus,'
            . '.wpbean_me_accordion_wrapper:not(.wpbean_me_link_tabbed) a:focus-visible'
            . '{outline:none !important;box-shadow:none !important;border-radius:0 !important;}'
        );
        wp_enqueue_style('wpbean_me_accordion_block_editor');

        if (wpbean_me_get_option('wpbean_me_load_style', '1') == '1') {
            wp_enqueue_style('wpbean_me_accordion_style');
        }

        if (wpbean_me_get_option('wpbean_me_load_font_awesome', '1') == '1') {
            wp_enqueue_style('wpbean_me_font_awesome_five');
        }

        if (wpbean_me_get_option('wpbean_me_load_themify_icons', '1') == '1') {
            wp_enqueue_style('wpbean_me_themify_icons');
        }
    }
}
