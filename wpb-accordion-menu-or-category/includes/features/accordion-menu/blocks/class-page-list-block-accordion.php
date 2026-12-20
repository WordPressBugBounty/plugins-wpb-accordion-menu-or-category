<?php

if (! defined('ABSPATH')) {
    exit;
}

/**
 * Accordion Menu for the core Page List block (core/page-list).
 *
 * Twin of WPBean_ME_Terms_List_Block_Accordion. Adds `wpbeanMeAccordionEnabled`
 * + `wpbeanMeAccordionId` attributes to core/page-list (editor panel in
 * src/features/accordion-menu/blocks/page-list-accordion/). When enabled, the
 * block renders as a hierarchical-posts accordion: every setting of the
 * selected accordion (or a fresh accordion's defaults when none is selected)
 * applies, except the Data Source, which comes from the block:
 *
 * - postsPostType = page
 * - postsChildOf  ← the block's Parent Page (0 = all pages)
 *
 * The accordion's other posts options (order, include/exclude, depth, only
 * active child) are only kept when its own Data Source is already Pages;
 * otherwise they fall back to the defaults, with core's menu_order/title sort.
 *
 * A Page List inside a Navigation block is left alone: the Navigation block's
 * own "Accordion Menu" option (WPBean_ME_Navigation_Block_Accordion) covers it.
 *
 * Constructed from WPBean_ME_Accordion_Menu::classes_initializer(), so it is
 * only active when the Accordion Menu feature is enabled.
 */
class WPBean_ME_Page_List_Block_Accordion
{
    const BLOCK = 'core/page-list';

    const ATTRIBUTE = 'wpbeanMeAccordionId';

    /** On/off switch (default off): the accordion only renders when this is true. */
    const ENABLED_ATTRIBUTE = 'wpbeanMeAccordionEnabled';

    /** @var WPBean_ME_Accordions_ShortCode */
    private $shortcode;

    public function __construct(WPBean_ME_Accordions_ShortCode $shortcode)
    {
        $this->shortcode = $shortcode;

        add_filter('register_block_type_args', array($this, 'filter_block_args'), 10, 2);
        add_action('enqueue_block_editor_assets', array($this, 'enqueue_editor_assets'));
    }

    /**
     * Registers the attributes server-side (REST/block-renderer validation)
     * and wraps core's render callback.
     */
    public function filter_block_args($args, $block_name)
    {
        if (self::BLOCK !== $block_name) {
            return $args;
        }

        $args['attributes'] = isset($args['attributes']) && is_array($args['attributes']) ? $args['attributes'] : array();
        $args['attributes'][self::ATTRIBUTE]         = array('type' => 'number', 'default' => 0);
        $args['attributes'][self::ENABLED_ATTRIBUTE] = array('type' => 'boolean', 'default' => false);

        $original = $args['render_callback'] ?? null;

        $args['render_callback'] = function ($attributes, $content = '', $block = null) use ($original) {
            if (! empty($attributes[self::ENABLED_ATTRIBUTE]) && ! self::in_navigation($block)) {
                $markup = $this->render((array) $attributes);
                if ('' !== $markup) {
                    return $markup;
                }
            }

            return is_callable($original) ? call_user_func($original, $attributes, $content, $block) : $content;
        };

        return $args;
    }

    /**
     * Whether the Page List is rendered inside a Navigation block (which
     * provides the submenu context keys to its page list).
     */
    private static function in_navigation($block): bool
    {
        return $block instanceof WP_Block
            && is_array($block->context)
            && (array_key_exists('showSubmenuIcon', $block->context) || array_key_exists('openSubmenusOnClick', $block->context));
    }

    /**
     * Renders the accordion for the block's attributes. Returns '' when there
     * is nothing to render, so core's own output is used instead.
     */
    private function render(array $attrs): string
    {
        $accordion_id = absint($attrs[self::ATTRIBUTE] ?? 0);
        $resolved     = $accordion_id ? wpbean_me_resolve_accordion($accordion_id) : array();
        if (empty($resolved['config'])) {
            $accordion_id = 0;
            $resolved     = array('canonical_id' => 0, 'config' => WPBean_ME_Navigation_Block_Accordion::default_config());
        }

        $config = $this->build_config((array) $resolved['config'], absint($attrs['parentPageID'] ?? 0));

        $this->shortcode->enqueue_scripts($config);

        // Editor preview (core block-renderer REST route): no "Edit Accordion"
        // link and the hamburger panel always expanded, as for the Accordion
        // Menu block. Default settings (no accordion): nothing to edit either.
        $is_editor_preview = defined('REST_REQUEST') && REST_REQUEST;
        $hide_edit_link    = $is_editor_preview || 0 === $accordion_id;

        if ($hide_edit_link) {
            add_filter('wpbean_me_show_accordion_edit_link', '__return_false');
        }
        if ($is_editor_preview) {
            add_filter('wpbean_me_hamburger_default_state', array('WPBean_ME_Accordion_Block', 'force_expanded_state'));
        }

        $markup = $this->shortcode->render_accordion_markup(
            $accordion_id,
            $config,
            '',
            (int) ($resolved['canonical_id'] ?? 0)
        );

        if ($hide_edit_link) {
            remove_filter('wpbean_me_show_accordion_edit_link', '__return_false');
        }
        if ($is_editor_preview) {
            remove_filter('wpbean_me_hamburger_default_state', array('WPBean_ME_Accordion_Block', 'force_expanded_state'));
        }

        // The posts template always prints its container: no <li> = no pages.
        if (false === strpos($markup, '<li')) {
            return '';
        }

        return sprintf(
            '<div %1$s>%2$s</div>',
            get_block_wrapper_attributes(array('class' => 'wpbean-me-page-list-accordion')),
            $markup
        );
    }

    /**
     * The accordion's config with the Data Source taken from the block.
     */
    private function build_config(array $config, int $parent_page_id): array
    {
        $same_source = 'posts' === ($config['dataSource'] ?? '')
            && 'page' === ($config['postsPostType'] ?? '');

        if (! $same_source) {
            foreach (WPBean_ME_Navigation_Block_Accordion::default_config() as $key => $value) {
                if (0 === strpos($key, 'posts')) {
                    $config[$key] = $value;
                }
            }
            // Core's Page List order.
            $config['postsOrderby'] = 'menu_order, post_title';
        }

        $config['dataSource']    = 'posts';
        $config['postsPostType'] = 'page';
        $config['postsChildOf']  = $parent_page_id ? (string) $parent_page_id : '';

        return $config;
    }

    /**
     * Editor panel: "Accordion Display" in the Page List block's Settings tab,
     * plus the live accordion preview in the canvas.
     */
    public function enqueue_editor_assets()
    {
        $build_path = WPBean_ME_PATH . '/includes/features/accordion-menu/blocks/page-list-accordion/index';
        $build_url  = WPBean_ME_URL . '/includes/features/accordion-menu/blocks/page-list-accordion/index';

        if (! file_exists($build_path . '.asset.php')) {
            return;
        }

        $asset = include $build_path . '.asset.php';

        wp_enqueue_script(
            'wpbean_me_page_list_accordion',
            $build_url . '.js',
            $asset['dependencies'],
            $asset['version'],
            true
        );

        wp_set_script_translations('wpbean_me_page_list_accordion', 'wpb-accordion-menu-or-category');

        $repository = new WPBean_ME_Accordions_Repository();
        $result     = $repository->get_accordions(array(
            'status'   => 'publish',
            'per_page' => 500,
        ));

        $accordions = array_map(function ($row) {
            return array(
                'id'    => (int) $row['id'],
                'title' => html_entity_decode($row['title'], ENT_QUOTES, get_bloginfo('charset')),
            );
        }, $result['items'] ?? array());

        wp_add_inline_script(
            'wpbean_me_page_list_accordion',
            'window.wpbeanMePageListAccordion = ' . wp_json_encode(array(
                'attribute'        => self::ATTRIBUTE,
                'enabledAttribute' => self::ENABLED_ATTRIBUTE,
                'accordions'       => $accordions,
                'listUrl'          => admin_url('admin.php?page=wpb-accordions'),
                'editUrl'          => admin_url('admin.php?page=wpb-accordion&id='),
            )) . ';',
            'before'
        );
    }
}
