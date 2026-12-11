<?php
defined('ABSPATH') || exit;

/**
 * Shared condition-config sanitizer. Extracted from
 * WPBean_ME_REST_Conditional_Menus_Controller so the location-level rules
 * endpoint and the item-level conditions endpoint (class-rest-menu-item-conditions-controller.php)
 * validate/whitelist condition rows identically instead of duplicating the
 * per-type switch statement.
 */
class WPBean_ME_Conditional_Menu_Config_Sanitizer
{
    /** Condition types the evaluator knows how to run — whitelist for incoming rows. */
    private const VALID_CONDITION_TYPES = [
        'entire_site', 'front_page', 'blog_page', 'all_pages', 'page', 'post',
        'post_type_archive', 'term', 'taxonomy_archive', 'taxonomy_term', 'author', 'date_archive',
        'search', '404', 'logged_in', 'logged_out', 'user_role', 'device',
        'schedule', 'woocommerce_page',
    ];

    public static function sanitize($config): array
    {
        $config     = is_array($config) ? $config : [];
        $conditions = is_array($config['conditions'] ?? null) ? $config['conditions'] : [];

        $clean = [];
        foreach ($conditions as $condition) {
            $type = sanitize_key($condition['type'] ?? '');

            if (! in_array($type, self::VALID_CONDITION_TYPES, true)) {
                continue;
            }

            $clean[] = [
                'id'    => sanitize_key($condition['id'] ?? ('cond_' . wp_generate_password(8, false))),
                'type'  => $type,
                'value' => self::sanitize_condition_value($type, $condition['value'] ?? null),
            ];
        }

        return ['version' => 1, 'conditions' => $clean];
    }

    /**
     * Per-type value sanitization. Unrecognised/malformed shapes degrade to
     * an empty/neutral value rather than erroring — the evaluator already
     * treats an empty value as "never matches" for ID-based condition types.
     */
    private static function sanitize_condition_value(string $type, $value)
    {
        $value = is_array($value) ? $value : [];

        switch ($type) {
            case 'page':
                return array_values(array_filter(array_map('absint', is_array($value) ? $value : [])));

            case 'post':
                return [
                    'postType' => sanitize_key($value['postType'] ?? 'post'),
                    'postIds'  => array_values(array_filter(array_map('absint', (array) ($value['postIds'] ?? [])))),
                ];

            case 'post_type_archive':
                return array_values(array_filter(array_map('sanitize_key', (array) $value)));

            case 'term':
                return [
                    'taxonomy' => sanitize_key($value['taxonomy'] ?? 'category'),
                    'termIds'  => array_values(array_filter(array_map('absint', (array) ($value['termIds'] ?? [])))),
                ];

            case 'taxonomy_archive':
                return array_values(array_filter(array_map('sanitize_key', (array) $value)));

            case 'taxonomy_term':
                return [
                    'taxonomy' => sanitize_key($value['taxonomy'] ?? 'category'),
                    'termIds'  => array_values(array_filter(array_map('absint', (array) ($value['termIds'] ?? [])))),
                ];

            case 'author':
                return [
                    'mode'    => ('specific' === ($value['mode'] ?? 'any')) ? 'specific' : 'any',
                    'userIds' => array_values(array_filter(array_map('absint', (array) ($value['userIds'] ?? [])))),
                ];

            case 'user_role':
                return ['roles' => array_values(array_filter(array_map('sanitize_key', (array) ($value['roles'] ?? []))))];

            case 'device':
                return ['device' => ('mobile' === ($value['device'] ?? 'desktop')) ? 'mobile' : 'desktop'];

            case 'schedule':
                return [
                    'start' => sanitize_text_field($value['start'] ?? ''),
                    'end'   => sanitize_text_field($value['end'] ?? ''),
                ];

            case 'woocommerce_page':
                $page = sanitize_key($value['page'] ?? '');
                return ['page' => in_array($page, ['shop', 'cart', 'checkout', 'my_account'], true) ? $page : ''];

            default:
                return null;
        }
    }
}
