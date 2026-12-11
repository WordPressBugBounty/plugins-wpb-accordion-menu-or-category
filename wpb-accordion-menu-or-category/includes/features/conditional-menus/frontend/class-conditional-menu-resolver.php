<?php
defined('ABSPATH') || exit;

/**
 * Owns the `wp_nav_menu_args` filter — the WP-idiomatic hook point for
 * swapping which menu renders at a theme_location, run once per
 * wp_nav_menu() call. Rules are fetched once per request (request-scoped
 * memo below) no matter how many menu locations a page renders.
 */
class WPBean_ME_Conditional_Menu_Resolver
{
    /** @var array<string, array>|null */
    private static $rules_by_location = null;

    public static function init()
    {
        add_filter('wp_nav_menu_args', [__CLASS__, 'filter_args']);
    }

    /**
     * @param array $args wp_nav_menu()'s $args, pre-object-cast.
     */
    public static function filter_args($args)
    {
        // An explicit `menu` argument is author intent that outranks
        // theme_location resolution in core itself — never override it.
        if (! empty($args['menu'])) {
            return $args;
        }

        $location = $args['theme_location'] ?? '';
        if ('' === $location) {
            return $args;
        }

        $menu_id = self::resolve_menu_id_for_location($location);
        if ($menu_id) {
            $args['menu'] = $menu_id;
        }

        return $args;
    }

    /**
     * The nav menu term_id that should render at $location for the current
     * request (current main query / user / time), or 0 when no rule
     * matches and the theme's own default should stand.
     */
    public static function resolve_menu_id_for_location(string $location): int
    {
        foreach (self::get_rules_for_location($location) as $rule) {
            if (! WPBean_ME_Conditional_Menu_Evaluator::matches($rule['conditions'], $rule['match_type'])) {
                continue;
            }

            $menu = wp_get_nav_menu_object($rule['target_menu_id']);
            if (! $menu) {
                // Target menu was deleted after the rule was saved — skip to
                // the next rule in priority order instead of blanking the location.
                continue;
            }

            return (int) $menu->term_id;
        }

        return 0;
    }

    private static function get_rules_for_location(string $location): array
    {
        if (null === self::$rules_by_location) {
            self::$rules_by_location = [];

            if (class_exists('WPBean_ME_Conditional_Menus_Repository')) {
                $repository = new WPBean_ME_Conditional_Menus_Repository();
                foreach ($repository->get_active_rules() as $rule) {
                    self::$rules_by_location[$rule['target_location']][] = $rule;
                }
            }
        }

        return self::$rules_by_location[$location] ?? [];
    }
}
