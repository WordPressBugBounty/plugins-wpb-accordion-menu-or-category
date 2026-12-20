<?php

if (! defined('ABSPATH')) {
    exit;
}

/**
 * Accordion Menu for the core Terms List block (core/categories).
 *
 * Adds `wpbeanMeAccordionEnabled` + `wpbeanMeAccordionId` attributes to
 * core/categories (editor panel in
 * src/features/accordion-menu/blocks/terms-list-accordion/). When enabled,
 * the block renders as a taxonomy accordion: every setting of the selected
 * accordion (or a fresh accordion's defaults when none is selected) applies,
 * except the Data Source, which comes from the block:
 *
 * - taxonomy          ← the block's Taxonomy
 * - taxShowCount      ← "Show post counts"
 * - taxHideEmpty      ← !"Show empty terms"
 * - taxDepth = 1      ← "Show only top level terms"
 * - taxHierarchical   ← always on (an accordion needs the hierarchy)
 *
 * The accordion's other taxonomy options (order, include/exclude, show posts,
 * term icons, active-term filtering, …) are only kept when the accordion's
 * own Data Source is the same taxonomy; otherwise they fall back to the
 * defaults, since term IDs and post-type settings wouldn't match.
 *
 * Rendering wraps core's render_callback (not pre_render_block), so
 * get_block_wrapper_attributes() keeps the block's colors/spacing/typography.
 *
 * Constructed from WPBean_ME_Accordion_Menu::classes_initializer(), so it is
 * only active when the Accordion Menu feature is enabled.
 */
class WPBean_ME_Terms_List_Block_Accordion
{
    const BLOCK = 'core/categories';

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
            if (! empty($attributes[self::ENABLED_ATTRIBUTE])) {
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
     * Renders the accordion for the block's attributes. Returns '' when there
     * is nothing to render, so core's own output is used instead.
     */
    private function render(array $attrs): string
    {
        $taxonomy = sanitize_key((string) ($attrs['taxonomy'] ?? 'category'));
        if ('' === $taxonomy || ! taxonomy_exists($taxonomy)) {
            return '';
        }

        $accordion_id = absint($attrs[self::ATTRIBUTE] ?? 0);
        $resolved     = $accordion_id ? wpbean_me_resolve_accordion($accordion_id) : array();
        if (empty($resolved['config'])) {
            $accordion_id = 0;
            $resolved     = array('canonical_id' => 0, 'config' => WPBean_ME_Navigation_Block_Accordion::default_config());
        }

        $config = $this->build_config((array) $resolved['config'], $taxonomy, $attrs);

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

        if ('' === trim($markup)) {
            return '';
        }

        return sprintf(
            '<div %1$s>%2$s</div>',
            get_block_wrapper_attributes(array('class' => 'wpbean-me-terms-list-accordion')),
            $markup
        );
    }

    /**
     * The accordion's config with the Data Source taken from the block.
     */
    private function build_config(array $config, string $taxonomy, array $attrs): array
    {
        $same_source = 'taxonomy' === ($config['dataSource'] ?? '')
            && $taxonomy === ($config['taxonomy'] ?? '');

        if (! $same_source) {
            foreach (WPBean_ME_Navigation_Block_Accordion::default_config() as $key => $value) {
                if (0 === strpos($key, 'tax')) {
                    $config[$key] = $value;
                }
            }
        }

        $config['dataSource']      = 'taxonomy';
        $config['taxonomy']        = $taxonomy;
        $config['taxHierarchical'] = true;
        $config['taxShowCount']    = ! empty($attrs['showPostCounts']);
        $config['taxHideEmpty']    = empty($attrs['showEmpty']);

        if (! empty($attrs['showOnlyTopLevel'])) {
            $config['taxDepth'] = 1;
        }

        return $config;
    }

    /**
     * Editor panel: "Accordion Display" in the Terms List block's Settings tab,
     * plus the live accordion preview in the canvas.
     */
    public function enqueue_editor_assets()
    {
        $build_path = WPBean_ME_PATH . '/includes/features/accordion-menu/blocks/terms-list-accordion/index';
        $build_url  = WPBean_ME_URL . '/includes/features/accordion-menu/blocks/terms-list-accordion/index';

        if (! file_exists($build_path . '.asset.php')) {
            return;
        }

        $asset = include $build_path . '.asset.php';

        wp_enqueue_script(
            'wpbean_me_terms_list_accordion',
            $build_url . '.js',
            $asset['dependencies'],
            $asset['version'],
            true
        );

        wp_set_script_translations('wpbean_me_terms_list_accordion', 'wpb-accordion-menu-or-category');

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
            'wpbean_me_terms_list_accordion',
            'window.wpbeanMeTermsListAccordion = ' . wp_json_encode(array(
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
