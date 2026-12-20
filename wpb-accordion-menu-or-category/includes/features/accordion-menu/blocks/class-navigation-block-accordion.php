<?php

if (! defined('ABSPATH')) {
    exit;
}

/**
 * Accordion Menu for the core Navigation block.
 *
 * Adds `wpbeanMeAccordionEnabled` + `wpbeanMeAccordionId` attributes to
 * core/navigation (editor panel in
 * src/features/accordion-menu/blocks/navigation-accordion/). When enabled,
 * the Navigation block is rendered on the frontend as an accordion: every
 * setting of the selected accordion — or a fresh accordion's defaults when
 * none is selected — applies (skin, colors, animation,
 * hamburger, max height, …) except its Data Source — the items come from the
 * Navigation block itself (inline inner blocks, its wp_navigation post, or
 * core's fallback), not from the accordion's classic menu / taxonomy / posts.
 *
 * The block items are converted into nav-menu-item–shaped objects and walked
 * by the same WPBean_ME_NavWalker the Menu data source uses (see the
 * `wpbean_me_nav_items` branch in templates/menu.php), so the markup, CSS and
 * accordion.js behaviour are identical to a classic-menu accordion.
 *
 * Constructed from WPBean_ME_Accordion_Menu::classes_initializer(), so it is
 * only active when the Accordion Menu feature is enabled.
 */
class WPBean_ME_Navigation_Block_Accordion
{
    const ATTRIBUTE = 'wpbeanMeAccordionId';

    /** On/off switch (default off): the accordion only renders when this is true. */
    const ENABLED_ATTRIBUTE = 'wpbeanMeAccordionEnabled';

    /** @var WPBean_ME_Accordions_ShortCode */
    private $shortcode;

    /** Synthetic menu item ids start here, far above any real post ID. */
    const ID_BASE = 1000000000000;

    /** @var int Per-request counter, keeps item ids unique across navigations. */
    private static $instance = 0;

    public function __construct(WPBean_ME_Accordions_ShortCode $shortcode)
    {
        $this->shortcode = $shortcode;

        add_filter('register_block_type_args', array($this, 'add_attribute'), 10, 2);
        add_filter('pre_render_block', array($this, 'pre_render'), 10, 2);
        add_action('enqueue_block_editor_assets', array($this, 'enqueue_editor_assets'));
        add_action('rest_api_init', array($this, 'register_rest_routes'));
    }

    /**
     * Registers the attribute server-side so it passes REST/block-renderer
     * validation.
     */
    public function add_attribute($args, $block_name)
    {
        if ('core/navigation' !== $block_name) {
            return $args;
        }

        $args['attributes'] = isset($args['attributes']) && is_array($args['attributes']) ? $args['attributes'] : array();
        $args['attributes'][self::ATTRIBUTE]         = array('type' => 'number', 'default' => 0);
        $args['attributes'][self::ENABLED_ATTRIBUTE] = array('type' => 'boolean', 'default' => false);

        return $args;
    }

    /**
     * Short-circuits core/navigation rendering when the accordion is enabled,
     * so core's own markup and interactivity scripts are not output at all.
     *
     * @param string|null $pre_render   Null, or markup from an earlier filter.
     * @param array       $parsed_block Parsed core/navigation block.
     * @return string|null
     */
    public function pre_render($pre_render, $parsed_block)
    {
        if (null !== $pre_render || ! is_array($parsed_block) || 'core/navigation' !== ($parsed_block['blockName'] ?? '')) {
            return $pre_render;
        }

        $attrs = isset($parsed_block['attrs']) && is_array($parsed_block['attrs']) ? $parsed_block['attrs'] : array();
        if (empty($attrs[self::ENABLED_ATTRIBUTE])) {
            return $pre_render;
        }

        /**
         * Lets other features adjust the navigation before it is rendered as
         * an accordion. `pre_render_block` runs before `render_block_data`, so
         * filters on the latter (e.g. Conditional Menus swapping the menu)
         * would otherwise never see this block.
         *
         * @param array $parsed_block Parsed core/navigation block.
         */
        $parsed_block = apply_filters('wpbean_me_navigation_block_data', $parsed_block);
        $attrs        = isset($parsed_block['attrs']) && is_array($parsed_block['attrs']) ? $parsed_block['attrs'] : array();

        list($accordion_id, $resolved) = $this->resolve(absint($attrs[self::ATTRIBUTE] ?? 0));

        $markup = $this->render($accordion_id, $resolved, $attrs, $parsed_block);

        return '' === $markup ? $pre_render : $markup;
    }

    /**
     * The accordion whose settings the navigation uses. No accordion selected
     * (or one that no longer exists) means a fresh accordion's defaults, with
     * id 0.
     *
     * @return array{0:int,1:array} [accordion id, ['canonical_id' => int, 'config' => array]]
     */
    private function resolve(int $accordion_id): array
    {
        if ($accordion_id) {
            $resolved = wpbean_me_resolve_accordion($accordion_id);
            if (! empty($resolved['config'])) {
                return array($accordion_id, $resolved);
            }
        }

        return array(0, array('canonical_id' => 0, 'config' => self::default_config()));
    }

    /**
     * A fresh accordion's settings: default-settings.json, a JSON copy of the
     * editor's DEFAULT_SETTINGS (src/features/accordion-menu/admin/
     * accordionDetails/constants/defaultSettings.js). Keep the two in sync.
     */
    public static function default_config(): array
    {
        static $config = null;

        if (null === $config) {
            $file   = WPBean_ME_PATH . '/includes/features/accordion-menu/default-settings.json';
            $json   = is_readable($file) ? json_decode((string) file_get_contents($file), true) : null; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
            $config = is_array($json) ? $json : array('dataSource' => 'menu');
        }

        return $config;
    }

    /**
     * POST wpbean-menu-extender/v1/navigation-accordion/preview — the block
     * editor's "Preview" mode. Takes the navigation's current (possibly
     * unsaved) inner blocks as serialized markup, so the preview always
     * matches what's being edited.
     */
    public function register_rest_routes()
    {
        register_rest_route('wpbean-menu-extender/v1', '/navigation-accordion/preview', array(
            'methods'             => WP_REST_Server::CREATABLE,
            'callback'            => array($this, 'rest_preview'),
            'permission_callback' => static function () {
                return current_user_can('edit_posts');
            },
            'args'                => array(
                'accordionId' => array('type' => 'integer', 'default' => 0),
                'content'     => array('type' => 'string', 'default' => ''),
                'ref'         => array('type' => 'integer', 'default' => 0),
                'className'   => array('type' => 'string', 'default' => ''),
            ),
        ));
    }

    /**
     * @param WP_REST_Request $request
     * @return WP_REST_Response|WP_Error
     */
    public function rest_preview($request)
    {
        list($accordion_id, $resolved) = $this->resolve(absint($request->get_param('accordionId')));

        $attrs = array(
            self::ATTRIBUTE         => $accordion_id,
            self::ENABLED_ATTRIBUTE => true,
            'ref'                   => absint($request->get_param('ref')),
            'className'             => sanitize_text_field((string) $request->get_param('className')),
        );

        $parsed_block = array(
            'blockName'   => 'core/navigation',
            'attrs'       => $attrs,
            'innerBlocks' => $this->filter_empty_blocks(parse_blocks((string) $request->get_param('content'))),
        );

        // Same editor treatment as the Accordion Menu block: no "Edit
        // Accordion" link, hamburger panel always expanded.
        add_filter('wpbean_me_show_accordion_edit_link', '__return_false');
        add_filter('wpbean_me_hamburger_default_state', array('WPBean_ME_Accordion_Block', 'force_expanded_state'));

        $html = $this->render($accordion_id, $resolved, $attrs, $parsed_block);

        remove_filter('wpbean_me_show_accordion_edit_link', '__return_false');
        remove_filter('wpbean_me_hamburger_default_state', array('WPBean_ME_Accordion_Block', 'force_expanded_state'));

        return rest_ensure_response(array('html' => $html));
    }

    /**
     * Renders the accordion markup for the navigation's items.
     */
    private function render(int $accordion_id, array $resolved, array $attrs, array $parsed_block): string
    {
        $blocks = $this->get_navigation_blocks($attrs, $parsed_block);

        self::$instance++;
        $counter = 0;
        $items   = array();
        $this->collect_items($blocks, 0, $items, $counter);

        if (empty($items)) {
            return '';
        }

        $this->apply_current_classes($items);

        $config = $resolved['config'];

        // Everything comes from the selected accordion except the Data Source.
        $config['dataSource'] = 'menu';
        $config['menuId']     = 'navigation_block';

        $ref    = absint($attrs['ref'] ?? 0);
        $list_id = $ref
            ? 'wpbean-me-navigation-' . $ref
            : 'wpbean-me-navigation-' . substr(md5(wp_json_encode($blocks)), 0, 10);

        $this->shortcode->enqueue_scripts($config);

        // Default settings (no accordion): there is no accordion to edit.
        $hide_edit_link = 0 === $accordion_id;
        if ($hide_edit_link) {
            add_filter('wpbean_me_show_accordion_edit_link', '__return_false');
        }

        $markup = $this->shortcode->render_accordion_markup(
            $accordion_id,
            $config,
            '',
            (int) $resolved['canonical_id'],
            array(
                'wpbean_me_nav_items'   => $items,
                'wpbean_me_nav_list_id' => $list_id,
            )
        );

        if ($hide_edit_link) {
            remove_filter('wpbean_me_show_accordion_edit_link', '__return_false');
        }

        if ('' === trim($markup)) {
            return '';
        }

        $classes = array('wp-block-navigation', 'wpbean-me-navigation-accordion');
        if (! empty($attrs['className'])) {
            $classes[] = $attrs['className'];
        }
        if (! empty($attrs['align'])) {
            $classes[] = 'align' . $attrs['align'];
        }

        $label = $ref ? get_the_title($ref) : '';

        return sprintf(
            '<nav class="%1$s"%2$s%3$s>%4$s</nav>',
            esc_attr(implode(' ', array_map('sanitize_html_class', $classes))),
            ! empty($attrs['anchor']) ? ' id="' . esc_attr($attrs['anchor']) . '"' : '',
            '' !== $label ? ' aria-label="' . esc_attr(wp_strip_all_tags($label)) . '"' : '',
            $markup
        );
    }

    /**
     * The navigation's inner blocks, resolved the way core/navigation does:
     * inline inner blocks, else the referenced wp_navigation post, else
     * core's fallback navigation.
     */
    private function get_navigation_blocks(array $attrs, array $parsed_block): array
    {
        $inner = isset($parsed_block['innerBlocks']) && is_array($parsed_block['innerBlocks']) ? $parsed_block['innerBlocks'] : array();
        if (! empty($inner)) {
            return $inner;
        }

        $ref = absint($attrs['ref'] ?? 0);
        if ($ref) {
            $post = get_post($ref);
            if (! $post || 'wp_navigation' !== $post->post_type || 'publish' !== $post->post_status) {
                return array();
            }
            return $this->filter_empty_blocks(parse_blocks($post->post_content));
        }

        if (function_exists('block_core_navigation_get_fallback_blocks')) {
            $fallback = block_core_navigation_get_fallback_blocks();
            return is_array($fallback) ? $this->filter_empty_blocks($fallback) : array();
        }

        return array();
    }

    private function filter_empty_blocks(array $blocks): array
    {
        return array_values(array_filter($blocks, static function ($block) {
            return is_array($block) && ! empty($block['blockName']);
        }));
    }

    /**
     * Flattens navigation blocks into nav-menu-item–shaped objects
     * (ID/db_id/menu_item_parent, title, url, type/object/object_id, …).
     * Blocks that aren't links (search, social icons, spacer, …) are skipped.
     *
     * @param array  $blocks  Parsed blocks.
     * @param int    $parent  Parent item id (0 at the top level).
     * @param array  $items   Collected items (by reference).
     * @param int    $counter Running item counter (by reference).
     */
    private function collect_items(array $blocks, int $parent, array &$items, int &$counter): void
    {
        foreach ($blocks as $block) {
            /**
             * Whether a navigation item block becomes an accordion item
             * (e.g. Conditional Menus per-item conditions). Returning false
             * also drops its children.
             *
             * @param bool  $visible Default true.
             * @param array $block   Parsed item block.
             */
            if (! apply_filters('wpbean_me_navigation_block_item_visible', true, $block)) {
                continue;
            }

            $name  = $block['blockName'] ?? '';
            $attrs = isset($block['attrs']) && is_array($block['attrs']) ? $block['attrs'] : array();
            $inner = isset($block['innerBlocks']) && is_array($block['innerBlocks']) ? $block['innerBlocks'] : array();

            switch ($name) {
                case 'core/navigation-link':
                case 'core/navigation-submenu':
                    $item = $this->link_item($attrs, $parent, $counter);
                    if (! $item) {
                        break;
                    }
                    $items[] = $item;
                    $this->collect_items($inner, $item->db_id, $items, $counter);
                    break;

                case 'core/home-link':
                    $label = (string) ($attrs['label'] ?? '');
                    $item  = $this->make_item(
                        $parent,
                        $counter,
                        '' !== $label ? $label : __('Home', 'wpb-accordion-menu-or-category'),
                        home_url('/'),
                        'custom',
                        'custom',
                        0,
                        $attrs
                    );
                    $item->wpbean_me_is_home = true;
                    $items[] = $item;
                    break;

                case 'core/page-list':
                    $this->collect_pages(absint($attrs['parentPageID'] ?? 0), $parent, $items, $counter, $attrs);
                    break;

                case 'core/page-list-item':
                    $item = $this->make_item(
                        $parent,
                        $counter,
                        (string) ($attrs['label'] ?? ''),
                        (string) ($attrs['link'] ?? ''),
                        'post_type',
                        'page',
                        absint($attrs['id'] ?? 0),
                        $attrs
                    );
                    $items[] = $item;
                    $this->collect_items($inner, $item->db_id, $items, $counter);
                    break;
            }
        }
    }

    /**
     * Item for core/navigation-link / core/navigation-submenu. Returns null
     * for items core wouldn't render (no label, unpublished linked post).
     */
    private function link_item(array $attrs, int $parent, int &$counter)
    {
        $label = (string) ($attrs['label'] ?? '');
        if ('' === trim(wp_strip_all_tags($label))) {
            return null;
        }

        $kind      = str_replace('-', '_', (string) ($attrs['kind'] ?? 'custom'));
        $object    = sanitize_key((string) ($attrs['type'] ?? 'custom'));
        $object_id = absint($attrs['id'] ?? 0);
        $url       = (string) ($attrs['url'] ?? '');

        if ('post_type' === $kind && $object_id) {
            $post = get_post($object_id);
            if ($post) {
                if ('publish' !== $post->post_status && ! current_user_can('read_post', $object_id)) {
                    return null;
                }
                $permalink = get_permalink($post);
                if ($permalink) {
                    $url = $permalink;
                }
            }
        } elseif ('taxonomy' === $kind && $object_id) {
            $taxonomy = 'tag' === $object ? 'post_tag' : $object;
            $link     = get_term_link($object_id, $taxonomy);
            if (! is_wp_error($link)) {
                $url = $link;
            }
            $object = $taxonomy;
        } else {
            $kind      = 'custom';
            $object    = 'custom';
            $object_id = 0;
        }

        $item = $this->make_item($parent, $counter, $label, $url, $kind, $object, $object_id, $attrs);

        if (! empty($attrs['opensInNewTab'])) {
            $item->target = '_blank';
        }
        $item->attr_title  = (string) ($attrs['title'] ?? '');
        $item->xfn         = (string) ($attrs['rel'] ?? '');
        $item->description = (string) ($attrs['description'] ?? '');

        return $item;
    }

    /**
     * Expands core/page-list into page items (nested by post_parent).
     */
    private function collect_pages(int $root, int $parent, array &$items, int &$counter, array $attrs): void
    {
        $pages = get_pages(array(
            'sort_column' => 'menu_order,post_title',
            'post_status' => 'publish',
            'child_of'    => $root,
        ));

        if (empty($pages)) {
            return;
        }

        $by_parent = array();
        foreach ($pages as $page) {
            $by_parent[(int) $page->post_parent][] = $page;
        }

        $add = function (int $page_parent, int $item_parent) use (&$add, &$by_parent, &$items, &$counter, $attrs) {
            foreach ($by_parent[$page_parent] ?? array() as $page) {
                $item = $this->make_item(
                    $item_parent,
                    $counter,
                    esc_html(get_the_title($page)),
                    (string) get_permalink($page),
                    'post_type',
                    'page',
                    (int) $page->ID,
                    array('className' => $attrs['className'] ?? '')
                );
                $items[] = $item;
                $add((int) $page->ID, $item->db_id);
            }
        };

        $add($root, $parent);
    }

    /**
     * Builds one nav-menu-item–shaped object.
     *
     * Ids are integers (nav_menu_* filter callbacks may type-hint int) far
     * above any real post ID, and their post meta cache is primed empty, so
     * NavWalker's / other plugins' meta lookups (keep-open, classic icons)
     * find nothing without querying the database.
     */
    private function make_item(int $parent, int &$counter, string $label, string $url, string $type, string $object, int $object_id, array $attrs)
    {
        $counter++;
        $id = self::ID_BASE + self::$instance * 100000 + $counter;
        wp_cache_add($id, array(), 'post_meta');

        $classes = array('menu-item', 'menu-item-type-' . $type, 'menu-item-object-' . $object);
        if (! empty($attrs['className'])) {
            $classes = array_merge($classes, preg_split('/\s+/', trim((string) $attrs['className'])));
        }

        $item                   = new stdClass();
        $item->ID               = $id;
        $item->db_id            = $id;
        $item->menu_item_parent = $parent;
        $item->post_parent      = 0;
        $item->title            = wp_kses_post($label);
        $item->url              = $url;
        $item->target           = '';
        $item->attr_title       = '';
        $item->xfn              = '';
        $item->description      = '';
        $item->classes          = array_values(array_filter(array_map('sanitize_html_class', $classes)));
        $item->type             = $type;
        $item->object           = $object;
        $item->object_id        = $object_id;
        $item->current          = false;
        $item->post_type        = 'nav_menu_item';

        // Icons set on the block item (Menu Icons feature), used by NavWalker
        // instead of the classic menu item post meta.
        $item->wpbean_me_icon_html = function_exists('wpbean_me_get_nav_block_icon_html')
            ? wpbean_me_get_nav_block_icon_html($attrs)
            : '';

        return $item;
    }

    /**
     * Adds the current-menu-* / has-children classes wp_nav_menu() would add,
     * which accordion.js reads to open the active branch on load.
     */
    private function apply_current_classes(array $items): void
    {
        $by_id        = array();
        $has_children = array();
        foreach ($items as $item) {
            $by_id[$item->db_id] = $item;
            if (0 !== $item->menu_item_parent) {
                $has_children[$item->menu_item_parent] = true;
            }
        }

        $queried     = get_queried_object();
        $queried_id  = (int) get_queried_object_id();
        $request     = isset($GLOBALS['wp']) && is_object($GLOBALS['wp']) ? (string) $GLOBALS['wp']->request : '';
        $current_url = untrailingslashit(set_url_scheme(home_url($request)));

        foreach ($items as $item) {
            if (isset($has_children[$item->db_id])) {
                $item->classes[] = 'menu-item-has-children';
            }

            $is_current = false;
            if ('post_type' === $item->type && $item->object_id) {
                $is_current = $queried instanceof WP_Post && $queried_id === $item->object_id;
                if (! $is_current && is_home() && (int) get_option('page_for_posts') === $item->object_id) {
                    $is_current = true;
                }
            } elseif ('taxonomy' === $item->type && $item->object_id) {
                $is_current = $queried instanceof WP_Term && $queried_id === $item->object_id;
            } elseif (! empty($item->wpbean_me_is_home)) {
                $is_current = is_front_page();
            } elseif ('' !== $item->url && '#' !== $item->url) {
                $is_current = untrailingslashit(set_url_scheme($item->url)) === $current_url;
            }

            if (! $is_current) {
                continue;
            }

            $item->current   = true;
            $item->classes[] = 'current-menu-item';
            if ('page' === $item->object) {
                $item->classes[] = 'current_page_item';
            }

            $parent_id = $item->menu_item_parent;
            $direct    = true;
            while (0 !== $parent_id && isset($by_id[$parent_id])) {
                $ancestor            = $by_id[$parent_id];
                $ancestor->classes[] = 'current-menu-ancestor';
                if ($direct) {
                    $ancestor->classes[] = 'current-menu-parent';
                }
                $direct    = false;
                $parent_id = $ancestor->menu_item_parent;
            }
        }

        foreach ($items as $item) {
            $item->classes = array_values(array_unique($item->classes));
        }
    }

    /**
     * Editor panel: "Accordion Menu" select in the Navigation block's
     * Settings tab.
     */
    public function enqueue_editor_assets()
    {
        $build_path = WPBean_ME_PATH . '/includes/features/accordion-menu/blocks/navigation-accordion/index';
        $build_url  = WPBean_ME_URL . '/includes/features/accordion-menu/blocks/navigation-accordion/index';

        if (! file_exists($build_path . '.asset.php')) {
            return;
        }

        $asset = include $build_path . '.asset.php';

        wp_enqueue_script(
            'wpbean_me_navigation_accordion',
            $build_url . '.js',
            $asset['dependencies'],
            $asset['version'],
            true
        );

        wp_set_script_translations('wpbean_me_navigation_accordion', 'wpb-accordion-menu-or-category');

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
            'wpbean_me_navigation_accordion',
            'window.wpbeanMeNavigationAccordion = ' . wp_json_encode(array(
                'attribute'  => self::ATTRIBUTE,
                'enabledAttribute' => self::ENABLED_ATTRIBUTE,
                'accordions' => $accordions,
                'listUrl'    => admin_url('admin.php?page=wpb-accordions'),
                'editUrl'    => admin_url('admin.php?page=wpb-accordion&id='),
            )) . ';',
            'before'
        );
    }
}
