<?php

if (! defined('ABSPATH')) {
    exit;
}

/**
 * Builds the portable export document for one or more nav menus.
 *
 * Linked objects are exported with both their ID and a "how to find it
 * again" reference (post type + slug + title, taxonomy + slug + name) in the
 * top-level `refs` map, so the importer can match them on a different site.
 * The same refs cover IDs used inside item-level Conditional Menus rules.
 *
 * Document shape (version 1):
 * {
 *   format, version, plugin_version, wp_version, site_url, generated_at,
 *   includes: { meta, locations, rules, third_party_meta },
 *   location_labels: { slug: label },
 *   menus: [ { id, name, slug, description, locations: [slug],
 *              items: [ { id, parent, order, type, object, object_id, title,
 *                         label, url, description, attr_title, target,
 *                         classes, xfn, meta: {}, extra_meta: { key: [values] } } ] } ],
 *   refs:  { posts: { id: {type, slug, title} }, terms: { id: {taxonomy, slug, name} } },
 *   media: { id: { url, filename, mime } },
 *   rules: [ conditional menus location rules ]
 * }
 */
class WPBean_ME_Menu_IE_Exporter
{
    const FORMAT  = 'wpbean-menu-extender-menus';
    const VERSION = 1;

    const META_CONDITIONS   = '_wpbean_me_item_conditions';
    const META_PNG_ICON     = 'menu-item-png-icon';
    const META_FONT_ICON    = 'menu-item-icon';
    const META_ICON_TYPE    = 'menu-item-icon-type';
    const META_LOGIN_LOGOUT = '_wpbean_me_login_logout_type';
    const META_OFFCANVAS    = '_wpbean_me_offcanvas_id';

    /** @var array */
    private $refs = ['posts' => [], 'terms' => []];

    /** @var array */
    private $media = [];

    /**
     * Menu item meta keys owned by this plugin — exported/imported as first
     * class data with per-key sanitization (see the importer).
     */
    public static function own_meta_keys(): array
    {
        /**
         * Filters the menu item meta keys treated as plugin-owned data by
         * Import Export Menu. Keys added here are exported with the free
         * "menu item meta" option and imported through
         * `wpbean_me_import_export_sanitize_meta`.
         *
         * @param string[] $keys
         */
        return (array) apply_filters('wpbean_me_import_export_meta_keys', [
            self::META_FONT_ICON,
            self::META_ICON_TYPE,
            self::META_PNG_ICON,
            self::META_CONDITIONS,
            self::META_LOGIN_LOGOUT,
            self::META_OFFCANVAS,
        ]);
    }

    /**
     * Meta keys never treated as "other plugins' meta": WordPress' own
     * menu item fields (written by wp_update_nav_menu_item()) and post
     * bookkeeping keys.
     */
    public static function is_reserved_meta_key(string $key): bool
    {
        return 0 === strpos($key, '_menu_item_')
            || 0 === strpos($key, '_edit_')
            || 0 === strpos($key, '_wp_')
            || in_array($key, self::own_meta_keys(), true);
    }

    /**
     * @param int[] $menu_ids
     * @param array $opts { meta: bool, locations: bool, rules: bool, third_party_meta: bool }
     */
    public function export(array $menu_ids, array $opts): array
    {
        $this->refs  = ['posts' => [], 'terms' => []];
        $this->media = [];

        $opts = [
            'meta'             => ! empty($opts['meta']),
            'locations'        => ! empty($opts['locations']),
            'rules'            => ! empty($opts['rules']),
            'third_party_meta' => ! empty($opts['third_party_meta']),
        ];

        $assigned   = get_nav_menu_locations();
        $registered = get_registered_nav_menus();
        $menus      = [];
        $used_locs  = [];

        foreach (array_unique(array_map('absint', $menu_ids)) as $menu_id) {
            $menu = wp_get_nav_menu_object($menu_id);
            if (! $menu || is_wp_error($menu)) {
                continue;
            }

            $locations = [];
            if ($opts['locations']) {
                foreach ($assigned as $slug => $assigned_id) {
                    if ((int) $assigned_id === (int) $menu->term_id) {
                        $locations[] = (string) $slug;
                        if (isset($registered[$slug])) {
                            $used_locs[$slug] = $registered[$slug];
                        }
                    }
                }
            }

            $items = wp_get_nav_menu_items($menu->term_id, ['update_post_term_cache' => false]);
            $items = is_array($items) ? $items : [];

            $menus[] = [
                'id'          => (int) $menu->term_id,
                'name'        => (string) $menu->name,
                'slug'        => (string) $menu->slug,
                'description' => (string) $menu->description,
                'locations'   => $locations,
                'items'       => array_map(function ($item) use ($opts) {
                    return $this->export_item($item, $opts);
                }, $items),
            ];
        }

        $rules = $opts['rules'] ? $this->export_rules(array_column($menus, 'id')) : [];

        return [
            'format'          => self::FORMAT,
            'version'         => self::VERSION,
            'plugin_version'  => defined('WPBean_ME_VERSION') ? WPBean_ME_VERSION : '',
            'wp_version'      => get_bloginfo('version'),
            'site_url'        => home_url('/'),
            'generated_at'    => gmdate('c'),
            'includes'        => $opts,
            'location_labels' => $used_locs,
            'menus'           => $menus,
            'refs'            => $this->refs,
            'media'           => (object) $this->media,
            'rules'           => $rules,
        ];
    }

    /**
     * A suggested download filename, e.g. "my-site-menus-2026-11-25.json".
     */
    public static function filename(int $menu_count, string $single_name = ''): string
    {
        $base = 1 === $menu_count && '' !== $single_name
            ? sanitize_title($single_name) . '-menu'
            : sanitize_title(get_bloginfo('name')) . '-menus';

        return sanitize_file_name(($base ?: 'menus') . '-' . gmdate('Y-m-d') . '.json');
    }

    private function export_item($item, array $opts): array
    {
        $row = [
            'id'          => (int) $item->ID,
            'parent'      => (int) $item->menu_item_parent,
            'order'       => (int) $item->menu_order,
            'type'        => (string) $item->type,
            'object'      => (string) $item->object,
            'object_id'   => (int) $item->object_id,
            // Raw navigation label — empty means "use the linked object's title".
            'title'       => (string) $item->post_title,
            // Resolved label, used if the item has to become a custom link.
            'label'       => (string) $item->title,
            'url'         => (string) $item->url,
            'description' => (string) $item->post_content,
            'attr_title'  => (string) $item->post_excerpt,
            'target'      => (string) $item->target,
            'classes'     => array_values(array_filter(array_map('strval', (array) $item->classes))),
            'xfn'         => (string) $item->xfn,
        ];

        if ('post_type' === $row['type']) {
            $this->add_post_ref($row['object_id']);
        } elseif ('taxonomy' === $row['type']) {
            $this->add_term_ref($row['object_id']);
        }

        if ($opts['meta']) {
            $row['meta'] = $this->export_own_meta((int) $item->ID);
        }

        if ($opts['third_party_meta']) {
            $row['extra_meta'] = $this->export_extra_meta((int) $item->ID);
        }

        return $row;
    }

    private function export_own_meta(int $item_id): array
    {
        $meta = [];

        foreach (self::own_meta_keys() as $key) {
            $value = get_post_meta($item_id, $key, true);

            if ('' === $value || null === $value || false === $value) {
                continue;
            }

            if (self::META_PNG_ICON === $key) {
                $attachment_id = absint($value);
                if ($attachment_id) {
                    $this->add_media($attachment_id);
                    $meta[$key] = $attachment_id;
                }
                continue;
            }

            if (self::META_CONDITIONS === $key) {
                $decoded = is_string($value) ? json_decode($value, true) : $value;
                if (is_array($decoded) && ! empty($decoded['conditions'])) {
                    $this->collect_condition_refs((array) $decoded['conditions']);
                    $meta[$key] = $decoded;
                }
                continue;
            }

            if (is_scalar($value)) {
                $meta[$key] = $value;
            }
        }

        return $meta;
    }

    /**
     * Every other non-core meta key on the item. Only JSON-safe values
     * (scalars / arrays of scalars) are exported — anything containing an
     * object is skipped, so serialized PHP objects can never round-trip.
     */
    private function export_extra_meta(int $item_id): array
    {
        $all   = get_post_meta($item_id);
        $extra = [];

        foreach ((array) $all as $key => $values) {
            $key = (string) $key;
            if (self::is_reserved_meta_key($key)) {
                continue;
            }

            $clean = [];
            foreach ((array) $values as $value) {
                $value = maybe_unserialize($value);
                if (self::is_json_safe($value)) {
                    $clean[] = $value;
                }
            }

            if ($clean) {
                $extra[$key] = $clean;
            }
        }

        return $extra;
    }

    public static function is_json_safe($value, int $depth = 0): bool
    {
        if ($depth > 8) {
            return false;
        }
        if (null === $value || is_scalar($value)) {
            return true;
        }
        if (is_array($value)) {
            foreach ($value as $k => $v) {
                if (! is_scalar($k) || ! self::is_json_safe($v, $depth + 1)) {
                    return false;
                }
            }
            return true;
        }
        return false;
    }

    /**
     * Conditional Menus location rules whose target menu is being exported.
     */
    private function export_rules(array $menu_ids): array
    {
        if (! class_exists('WPBean_ME_Conditional_Menus_Repository') || ! $menu_ids) {
            return [];
        }

        $repo   = new WPBean_ME_Conditional_Menus_Repository();
        $result = $repo->get_conditional_menus(['per_page' => 500]);
        $rules  = [];

        foreach ((array) ($result['items'] ?? []) as $row) {
            if (! in_array((int) $row['target_menu_id'], array_map('intval', $menu_ids), true)) {
                continue;
            }

            $config = is_array($row['config']) ? $row['config'] : [];
            $this->collect_condition_refs((array) ($config['conditions'] ?? []));

            $rules[] = [
                'title'           => (string) $row['title'],
                'status'          => (string) $row['status'],
                'target_location' => (string) $row['target_location'],
                'target_menu_id'  => (int) $row['target_menu_id'],
                'match_type'      => (string) $row['match_type'],
                'priority'        => (int) $row['priority'],
                'config'          => $config,
            ];
        }

        return $rules;
    }

    private function collect_condition_refs(array $conditions): void
    {
        foreach ($conditions as $condition) {
            $value = $condition['value'] ?? null;

            switch ($condition['type'] ?? '') {
                case 'page':
                    foreach ((array) $value as $id) {
                        $this->add_post_ref((int) $id);
                    }
                    break;
                case 'post':
                    foreach ((array) ($value['postIds'] ?? []) as $id) {
                        $this->add_post_ref((int) $id);
                    }
                    break;
                case 'term':
                case 'taxonomy_term':
                    foreach ((array) ($value['termIds'] ?? []) as $id) {
                        $this->add_term_ref((int) $id);
                    }
                    break;
            }
        }
    }

    private function add_post_ref(int $id): void
    {
        if (! $id || isset($this->refs['posts'][$id])) {
            return;
        }
        $post = get_post($id);
        if ($post) {
            $this->refs['posts'][$id] = [
                'type'  => $post->post_type,
                'slug'  => $post->post_name,
                'title' => $post->post_title,
            ];
        }
    }

    private function add_term_ref(int $id): void
    {
        if (! $id || isset($this->refs['terms'][$id])) {
            return;
        }
        $term = get_term($id);
        if ($term && ! is_wp_error($term)) {
            $this->refs['terms'][$id] = [
                'taxonomy' => $term->taxonomy,
                'slug'     => $term->slug,
                'name'     => $term->name,
            ];
        }
    }

    private function add_media(int $attachment_id): void
    {
        if (isset($this->media[$attachment_id])) {
            return;
        }
        $url = wp_get_attachment_url($attachment_id);
        if ($url) {
            $file = get_attached_file($attachment_id);
            $this->media[$attachment_id] = [
                'url'      => $url,
                'filename' => $file ? wp_basename($file) : wp_basename((string) wp_parse_url($url, PHP_URL_PATH)),
                'mime'     => (string) get_post_mime_type($attachment_id),
            ];
        }
    }
}
