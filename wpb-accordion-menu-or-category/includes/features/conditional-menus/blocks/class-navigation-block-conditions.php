<?php

if (! defined('ABSPATH')) {
    exit;
}

/**
 * Conditional Menus for the core Navigation block — the block-editor twin
 * of the classic Appearance > Menus integrations.
 *
 * - Whole navigation (free): core/navigation gets a `wpbeanMeConditionalMenus`
 *   attribute, a list of rules `{id, ref, matchType, conditions}`. On render
 *   the first rule whose conditions match the current request swaps the
 *   block's menu for that rule's wp_navigation post (`ref`) — the block twin
 *   of a theme location's conditional menu rows (WPBean_ME_Conditional_Menu_Resolver).
 *   Rule order = priority. A rule with no menu, no conditions or a menu that
 *   is gone/unpublished is skipped.
 * - Per item (Pro): navigation items get a `wpbeanMeItemConditions`
 *   attribute `{matchType, conditions}`. An item whose conditions don't match
 *   renders nothing, so a submenu takes its children with it — the twin of
 *   WPBean_ME_Conditional_Menu_Item_Resolver. On a free licence the saved
 *   conditions are ignored (every item shows) and apply again on Pro.
 *
 * Conditions use the same shape, sanitizer and evaluator as the classic
 * rules. Editor UI: src/features/conditional-menus/admin/navBlockConditions/.
 *
 * The Accordion Menu option on the Navigation block short-circuits core's
 * render in `pre_render_block`, before `render_block_data` runs, so it asks
 * for the same treatment through the `wpbean_me_navigation_block_data` and
 * `wpbean_me_navigation_block_item_visible` filters.
 *
 * Constructed from WPBean_ME_Conditional_Menus::classes_initializer(), so
 * it is only active when the Conditional Menus feature is enabled.
 */
class WPBean_ME_Navigation_Block_Conditions
{
    const NAVIGATION = 'core/navigation';

    /** Rules attribute on core/navigation. */
    const RULES_ATTRIBUTE = 'wpbeanMeConditionalMenus';

    /** Conditions attribute on navigation items. */
    const ITEM_ATTRIBUTE = 'wpbeanMeItemConditions';

    /** @var array<string, bool> Request-scoped memo: conditions hash => matches. */
    private static $matches_cache = array();

    public function __construct()
    {
        add_filter('register_block_type_args', array($this, 'add_attributes'), 10, 2);
        add_action('enqueue_block_editor_assets', array($this, 'enqueue_editor_assets'));

        add_filter('render_block_data', array($this, 'apply_navigation_rules'), 10, 1);
        add_filter('wpbean_me_navigation_block_data', array($this, 'apply_navigation_rules'), 10, 1);

        add_filter('wpbean_me_navigation_block_item_visible', array($this, 'filter_item_visible'), 10, 2);

        foreach (self::item_blocks() as $block_name) {
            add_filter('render_block_' . $block_name, array($this, 'render_item'), 10, 2);
        }
    }

    /**
     * Blocks inside a Navigation that can carry per-item conditions.
     */
    public static function item_blocks(): array
    {
        $blocks = apply_filters('wpbean_me_conditional_nav_item_blocks', array(
            'core/navigation-link',
            'core/navigation-submenu',
            'core/home-link',
            'core/page-list',
            'core/loginout',
            'core/search',
            'core/social-links',
            'core/buttons',
            'core/site-logo',
            'core/site-title',
        ));

        return array_values(array_filter(array_map('strval', (array) $blocks)));
    }

    /**
     * Registers the attributes server-side so they pass REST/block-renderer
     * validation.
     */
    public function add_attributes($args, $block_name)
    {
        if (self::NAVIGATION === $block_name) {
            $args['attributes'] = isset($args['attributes']) && is_array($args['attributes']) ? $args['attributes'] : array();
            $args['attributes'][self::RULES_ATTRIBUTE] = array('type' => 'array', 'default' => array());
            return $args;
        }

        if (in_array($block_name, self::item_blocks(), true)) {
            $args['attributes'] = isset($args['attributes']) && is_array($args['attributes']) ? $args['attributes'] : array();
            $args['attributes'][self::ITEM_ATTRIBUTE] = array('type' => 'object', 'default' => array());
        }

        return $args;
    }

    /*--------------------------------------------------------------
    # Frontend — whole navigation (free)
    --------------------------------------------------------------*/

    /**
     * Swaps the Navigation block's menu for the first matching rule's
     * wp_navigation post. Runs on `render_block_data` (before the block
     * instance and its inner blocks are built) and on
     * `wpbean_me_navigation_block_data` (Accordion Menu option).
     *
     * @param array $parsed_block Parsed block.
     * @return array
     */
    public function apply_navigation_rules($parsed_block)
    {
        if (! is_array($parsed_block) || self::NAVIGATION !== ($parsed_block['blockName'] ?? '')) {
            return $parsed_block;
        }

        $rules = $parsed_block['attrs'][self::RULES_ATTRIBUTE] ?? null;
        if (empty($rules) || ! is_array($rules)) {
            return $parsed_block;
        }

        // Rules are resolved once; a second pass (render_block_data runs again
        // for the same block in some nested contexts) must not re-evaluate.
        unset($parsed_block['attrs'][self::RULES_ATTRIBUTE]);

        $target = self::resolve_target($rules);
        if (! $target) {
            return $parsed_block;
        }

        $parsed_block['attrs']['ref'] = $target;
        unset($parsed_block['attrs']['navigationMenuId'], $parsed_block['attrs']['__unstableLocation']);

        // Inline inner blocks would otherwise win over `ref` for the
        // Accordion Menu option and (when `ref` loads nothing) for core.
        $parsed_block['innerBlocks']  = array();
        $parsed_block['innerHTML']    = '';
        $parsed_block['innerContent'] = array();

        return $parsed_block;
    }

    /**
     * The wp_navigation post ID of the first rule that matches the current
     * request, or 0 to keep the block's own menu.
     */
    public static function resolve_target(array $rules): int
    {
        foreach ($rules as $rule) {
            if (! is_array($rule)) {
                continue;
            }

            $ref = absint($rule['ref'] ?? 0);
            if (! $ref || ! self::conditions_match($rule)) {
                continue;
            }

            $post = get_post($ref);
            if (! $post || 'wp_navigation' !== $post->post_type || 'publish' !== $post->post_status) {
                // Menu deleted/unpublished after the rule was saved: fall
                // through to the next rule instead of blanking the block.
                continue;
            }

            return (int) $post->ID;
        }

        return 0;
    }

    /*--------------------------------------------------------------
    # Frontend — per item (Pro)
    --------------------------------------------------------------*/

    /**
     * Drops a navigation item whose conditions don't match. Core renders
     * navigation items by calling WP_Block::render() directly (no
     * `pre_render_block`), so the item's rendered output is discarded here;
     * core only adds an `<li>` wrapper around non-empty output.
     *
     * @param string $block_content Rendered block HTML.
     * @param array  $block         Parsed block.
     */
    public function render_item($block_content, $block)
    {
        return self::item_visible($block) ? $block_content : '';
    }

    /**
     * `wpbean_me_navigation_block_item_visible` — used by the Accordion Menu
     * option while converting navigation blocks into menu items.
     */
    public function filter_item_visible($visible, $block)
    {
        // The block editor's accordion preview (REST) shows every item: the
        // conditions describe frontend visitors, not the editing request.
        if (defined('REST_REQUEST') && REST_REQUEST) {
            return $visible;
        }

        return $visible && self::item_visible($block);
    }

    /**
     * Whether a navigation item block should render for the current request.
     * Always true on a free licence.
     */
    public static function item_visible($block): bool
    {
        if (! is_array($block)) {
            return true;
        }

        $data = $block['attrs'][self::ITEM_ATTRIBUTE] ?? null;
        if (! is_array($data) || empty($data['conditions']) || ! wpbean_me_is_pro()) {
            return true;
        }

        return self::conditions_match($data);
    }

    /**
     * Evaluates one `{matchType, conditions}` set through the shared
     * sanitizer + evaluator. An empty set never matches (same as classic
     * rules: "always" is the explicit Entire Site condition).
     */
    private static function conditions_match(array $data): bool
    {
        $match_type = 'any' === ($data['matchType'] ?? 'all') ? 'any' : 'all';
        $raw        = is_array($data['conditions'] ?? null) ? $data['conditions'] : array();

        if (empty($raw)) {
            return false;
        }

        $key = md5($match_type . wp_json_encode($raw));
        if (isset(self::$matches_cache[$key])) {
            return self::$matches_cache[$key];
        }

        $config = WPBean_ME_Conditional_Menu_Config_Sanitizer::sanitize(array('conditions' => $raw));

        return self::$matches_cache[$key] = WPBean_ME_Conditional_Menu_Evaluator::matches($config['conditions'], $match_type);
    }

    /*--------------------------------------------------------------
    # Editor
    --------------------------------------------------------------*/

    public function enqueue_editor_assets()
    {
        $build_path = WPBean_ME_PATH . '/includes/features/conditional-menus/admin/assets/build/';
        $build_url  = WPBean_ME_URL . '/includes/features/conditional-menus/admin/assets/build/';
        $asset_file = $build_path . 'navBlockConditions.asset.php';

        if (! file_exists($asset_file)) {
            return;
        }

        $asset  = include $asset_file;
        $handle = 'wpbean-me-conditional-nav-block';

        wp_enqueue_script($handle, $build_url . 'navBlockConditions.js', $asset['dependencies'], $asset['version'], true);

        // The conditions modal's pickers search through the manage_options
        // `search` REST route, the same as on Appearance > Menus.
        $can_manage = current_user_can('manage_options');

        // Own global (not WPBean_ME_Options, which other bundles may already
        // define in the block editor); the bundle merges it in for the
        // shared ConditionsModal before that module is evaluated.
        wp_localize_script($handle, 'WPBean_ME_Conditional_Nav_Block', array(
            'navigationAttribute' => self::RULES_ATTRIBUTE,
            'itemAttribute'       => self::ITEM_ATTRIBUTE,
            'itemBlocks'          => self::item_blocks(),
            'canManage'           => $can_manage,
            'isPremium'           => wpbean_me_is_pro(),
            'upgradeUrl'          => 'https://wpbean.com/wpbean-menu-extender/?utm_content=WPB+Menu+Extender&utm_campaign=conditional-menu-items&utm_medium=nav-block-conditions&utm_source=FreeVersion',
            'options'             => $can_manage ? array(
                'taxonomies'        => WPBean_ME_Conditional_Menu_Admin_Options::taxonomies(),
                'postTypes'         => WPBean_ME_Conditional_Menu_Admin_Options::post_types(),
                'userRoles'         => WPBean_ME_Conditional_Menu_Admin_Options::user_roles(),
                'wooCommerceActive' => WPBean_ME_Conditional_Menu_Admin_Options::woocommerce_active(),
            ) : array(),
        ));

        wp_set_script_translations($handle, 'wpb-accordion-menu-or-category', WPBean_ME_PATH . '/languages');

        foreach (array('style-navBlockConditions.css', 'navBlockConditions.css') as $file) {
            if (file_exists($build_path . $file)) {
                wp_enqueue_style($handle . '-' . sanitize_key($file), $build_url . $file, array('wp-components'), $asset['version']);
            }
        }
    }
}
