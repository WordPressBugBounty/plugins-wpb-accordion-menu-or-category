<?php
defined('ABSPATH') || exit;

/**
 * Pure condition-matching logic — no hooks, no DB access. Takes the
 * decoded `conditions` array from a rule's config and the rule's
 * match_type ('all'/'any') and answers whether the CURRENT request
 * (current main query, current user, current time) satisfies it.
 */
class WPBean_ME_Conditional_Menu_Evaluator
{
    /**
     * A rule with no condition rows never matches — an empty repeater
     * is a half-finished draft, not "match everywhere". Authors express
     * "always active" explicitly via the `entire_site` condition type.
     */
    public static function matches(array $conditions, string $match_type): bool
    {
        if (empty($conditions)) {
            return false;
        }

        foreach ($conditions as $condition) {
            $result = self::evaluate_condition((array) $condition);

            if ('any' === $match_type) {
                if ($result) {
                    return true;
                }
            } elseif (! $result) {
                return false;
            }
        }

        return 'any' !== $match_type;
    }

    private static function evaluate_condition(array $condition): bool
    {
        $type  = $condition['type'] ?? '';
        $value = is_array($condition['value'] ?? null) ? $condition['value'] : [];

        switch ($type) {
            case 'entire_site':
                return true;

            case 'front_page':
                return is_front_page();

            case 'blog_page':
                return is_home();

            case 'all_pages':
                return is_page();

            case 'page':
                $ids = self::int_list($condition['value'] ?? []);
                return $ids ? is_page($ids) : false;

            case 'post':
                $ids = self::int_list($value['postIds'] ?? []);
                return $ids && is_singular() && in_array(get_queried_object_id(), $ids, true);

            case 'post_type_archive':
                $types = self::string_list($condition['value'] ?? []);
                return $types ? is_post_type_archive($types) : false;

            case 'term':
                return self::term_matches($value['taxonomy'] ?? '', self::int_list($value['termIds'] ?? []));

            case 'taxonomy_archive':
                $taxonomies = self::string_list($condition['value'] ?? []);
                foreach ($taxonomies as $taxonomy) {
                    if (self::term_matches($taxonomy, [])) {
                        return true;
                    }
                }
                return false;

            case 'taxonomy_term':
                return self::term_matches($value['taxonomy'] ?? '', self::int_list($value['termIds'] ?? []));

            case 'author':
                if (($value['mode'] ?? 'any') === 'specific') {
                    $ids = self::int_list($value['userIds'] ?? []);
                    return $ids ? is_author($ids) : false;
                }
                return is_author();

            case 'date_archive':
                return is_date();

            case 'search':
                return is_search();

            case '404':
                return is_404();

            case 'logged_in':
                return is_user_logged_in();

            case 'logged_out':
                return ! is_user_logged_in();

            case 'user_role':
                if (! is_user_logged_in()) {
                    return false;
                }
                $roles = self::string_list($value['roles'] ?? []);
                return (bool) array_intersect($roles, (array) wp_get_current_user()->roles);

            case 'device':
                $device = $value['device'] ?? 'desktop';
                return 'mobile' === $device ? wp_is_mobile() : ! wp_is_mobile();

            case 'schedule':
                return self::schedule_matches($value);

            case 'woocommerce_page':
                return self::woocommerce_matches($value['page'] ?? '');

            default:
                return false;
        }
    }

    private static function term_matches(string $taxonomy, array $ids): bool
    {
        if ('' === $taxonomy) {
            return false;
        }

        if ('category' === $taxonomy) {
            return $ids ? is_category($ids) : is_category();
        }

        if ('post_tag' === $taxonomy) {
            return $ids ? is_tag($ids) : is_tag();
        }

        return $ids ? is_tax($taxonomy, $ids) : is_tax($taxonomy);
    }

    private static function schedule_matches(array $value): bool
    {
        $now   = current_time('timestamp'); // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp.Requested -- site-timezone-aware comparison against admin-entered local datetimes
        $start = ! empty($value['start']) ? strtotime((string) $value['start']) : false;
        $end   = ! empty($value['end']) ? strtotime((string) $value['end']) : false;

        if ($start && $now < $start) {
            return false;
        }

        if ($end && $now > $end) {
            return false;
        }

        return true;
    }

    private static function woocommerce_matches(string $page): bool
    {
        switch ($page) {
            case 'shop':
                return function_exists('is_shop') && is_shop();
            case 'cart':
                return function_exists('is_cart') && is_cart();
            case 'checkout':
                return function_exists('is_checkout') && is_checkout();
            case 'my_account':
                return function_exists('is_account_page') && is_account_page();
            default:
                return false;
        }
    }

    private static function int_list($value): array
    {
        return array_values(array_filter(array_map('absint', (array) $value)));
    }

    private static function string_list($value): array
    {
        return array_values(array_filter(array_map('sanitize_key', (array) $value)));
    }
}
