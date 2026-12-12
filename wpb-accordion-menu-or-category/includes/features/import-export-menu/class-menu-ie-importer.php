<?php

if (! defined('ABSPATH')) {
    exit;
}

/**
 * Validates, previews and applies an export document (see
 * WPBean_ME_Menu_IE_Exporter for the format). Used for file imports,
 * backup restores and Undo.
 *
 * Security model:
 *  - The document is JSON decoded by the caller; nothing is ever
 *    unserialize()d. normalize() rebuilds the document from scratch,
 *    whitelisting every field and sanitizing it for its purpose, so the rest
 *    of this class only ever sees clean data.
 *  - Only allowlisted meta keys are written as plugin data; "other plugins'
 *    meta" (Pro, opt-in) must be JSON-safe and is kses-filtered for users
 *    without unfiltered_html.
 *  - Remote images are only fetched when explicitly requested (Pro), via
 *    core's media_sideload_image(), which uses wp_safe_remote_get() and only
 *    accepts image file extensions.
 */
class WPBean_ME_Menu_IE_Importer
{
    const MAX_MENUS = 200;
    const MAX_ITEMS = 5000;

    const ITEM_TYPES = ['post_type', 'taxonomy', 'post_type_archive', 'custom'];

    /** @var array Normalized document. */
    private $doc = [];

    /** @var array */
    private $options = [];

    /** @var bool */
    private $same_site = false;

    /** @var array */
    private $cache = ['post' => [], 'term' => [], 'media' => []];

    /** @var array<int,int> Source menu ID => new menu ID. */
    private $menu_map = [];

    /** @var array<string,int> */
    private $counters = [];

    /* ------------------------------------------------------------------ *
     * Validation
     * ------------------------------------------------------------------ */

    /**
     * Rebuilds a decoded document with only known, sanitized fields.
     *
     * @param mixed $raw json_decode(..., true) output.
     * @return array|WP_Error
     */
    public static function normalize($raw)
    {
        if (! is_array($raw) || WPBean_ME_Menu_IE_Exporter::FORMAT !== ($raw['format'] ?? '')) {
            return new WP_Error('invalid_format', __('This file is not a Menu Extender menu export.', 'wpb-accordion-menu-or-category'), ['status' => 400]);
        }

        $version = absint($raw['version'] ?? 0);
        if ($version < 1 || $version > WPBean_ME_Menu_IE_Exporter::VERSION) {
            return new WP_Error('unsupported_version', __('This export was made with a newer version of Menu Extender. Please update the plugin and try again.', 'wpb-accordion-menu-or-category'), ['status' => 400]);
        }

        $raw_menus = is_array($raw['menus'] ?? null) ? array_values($raw['menus']) : [];
        if (! $raw_menus) {
            return new WP_Error('no_menus', __('The file does not contain any menus.', 'wpb-accordion-menu-or-category'), ['status' => 400]);
        }
        if (count($raw_menus) > self::MAX_MENUS) {
            return new WP_Error('too_many_menus', __('The file contains too many menus.', 'wpb-accordion-menu-or-category'), ['status' => 400]);
        }

        $menus    = [];
        $seen_ids = [];
        foreach ($raw_menus as $raw_menu) {
            $menu = self::normalize_menu($raw_menu);
            if (is_wp_error($menu)) {
                return $menu;
            }
            if (isset($seen_ids[$menu['id']])) {
                return new WP_Error('invalid_menu', __('The file contains duplicate menus.', 'wpb-accordion-menu-or-category'), ['status' => 400]);
            }
            $seen_ids[$menu['id']] = true;
            $menus[] = $menu;
        }

        $refs  = is_array($raw['refs'] ?? null) ? $raw['refs'] : [];
        $posts = [];
        foreach ((array) ($refs['posts'] ?? []) as $id => $ref) {
            if (absint($id) && is_array($ref)) {
                $posts[absint($id)] = [
                    'type'  => sanitize_key($ref['type'] ?? ''),
                    'slug'  => sanitize_title((string) ($ref['slug'] ?? '')),
                    'title' => sanitize_text_field((string) ($ref['title'] ?? '')),
                ];
            }
        }
        $terms = [];
        foreach ((array) ($refs['terms'] ?? []) as $id => $ref) {
            if (absint($id) && is_array($ref)) {
                $terms[absint($id)] = [
                    'taxonomy' => sanitize_key($ref['taxonomy'] ?? ''),
                    'slug'     => sanitize_title((string) ($ref['slug'] ?? '')),
                    'name'     => sanitize_text_field((string) ($ref['name'] ?? '')),
                ];
            }
        }

        $media = [];
        foreach ((array) ($raw['media'] ?? []) as $id => $file) {
            if (absint($id) && is_array($file)) {
                $media[absint($id)] = [
                    'url'      => esc_url_raw((string) ($file['url'] ?? ''), ['http', 'https']),
                    'filename' => sanitize_file_name((string) ($file['filename'] ?? '')),
                    'mime'     => sanitize_mime_type((string) ($file['mime'] ?? '')),
                ];
            }
        }

        $rules = [];
        foreach ((array) ($raw['rules'] ?? []) as $rule) {
            if (! is_array($rule) || ! absint($rule['target_menu_id'] ?? 0)) {
                continue;
            }
            $rules[] = [
                'title'           => sanitize_text_field((string) ($rule['title'] ?? '')),
                'status'          => 'publish' === ($rule['status'] ?? '') ? 'publish' : 'draft',
                'target_location' => sanitize_key($rule['target_location'] ?? ''),
                'target_menu_id'  => absint($rule['target_menu_id']),
                'match_type'      => 'any' === ($rule['match_type'] ?? '') ? 'any' : 'all',
                'priority'        => absint($rule['priority'] ?? 10),
                'config'          => WPBean_ME_Conditional_Menu_Config_Sanitizer::sanitize($rule['config'] ?? []),
            ];
        }

        $labels = [];
        foreach ((array) ($raw['location_labels'] ?? []) as $slug => $label) {
            $labels[sanitize_key((string) $slug)] = sanitize_text_field((string) $label);
        }

        $includes = is_array($raw['includes'] ?? null) ? $raw['includes'] : [];

        $theme_locations = [];
        foreach ((array) ($raw['theme_locations'] ?? []) as $slug => $menu_id) {
            $slug = sanitize_key((string) $slug);
            if ('' !== $slug && is_numeric($menu_id)) {
                $theme_locations[$slug] = absint($menu_id);
            }
        }

        return [
            'format'          => WPBean_ME_Menu_IE_Exporter::FORMAT,
            'version'         => $version,
            'plugin_version'  => sanitize_text_field((string) ($raw['plugin_version'] ?? '')),
            'site_url'        => esc_url_raw((string) ($raw['site_url'] ?? ''), ['http', 'https']),
            'generated_at'    => sanitize_text_field((string) ($raw['generated_at'] ?? '')),
            'includes'        => [
                'meta'             => ! empty($includes['meta']),
                'locations'        => ! empty($includes['locations']),
                'rules'            => ! empty($includes['rules']),
                'third_party_meta' => ! empty($includes['third_party_meta']),
            ],
            'location_labels' => $labels,
            'menus'           => $menus,
            'refs'            => ['posts' => $posts, 'terms' => $terms],
            'media'           => $media,
            'rules'           => $rules,
            // Only present in backups — the full location map at backup time.
            'theme_locations' => $theme_locations,
        ];
    }

    /**
     * @return array|WP_Error
     */
    private static function normalize_menu($raw)
    {
        $invalid = new WP_Error('invalid_menu', __('The file contains a malformed menu.', 'wpb-accordion-menu-or-category'), ['status' => 400]);

        if (! is_array($raw) || ! absint($raw['id'] ?? 0)) {
            return $invalid;
        }

        $name = sanitize_text_field((string) ($raw['name'] ?? ''));
        if ('' === $name) {
            return $invalid;
        }

        $raw_items = is_array($raw['items'] ?? null) ? array_values($raw['items']) : [];
        if (count($raw_items) > self::MAX_ITEMS) {
            return new WP_Error('too_many_items', __('A menu in the file contains too many items.', 'wpb-accordion-menu-or-category'), ['status' => 400]);
        }

        $items = [];
        foreach ($raw_items as $raw_item) {
            if (! is_array($raw_item) || ! absint($raw_item['id'] ?? 0)) {
                return $invalid;
            }
            $item = self::normalize_item($raw_item);
            if (isset($items[$item['id']])) {
                return $invalid;
            }
            $items[$item['id']] = $item;
        }

        return [
            'id'          => absint($raw['id']),
            'name'        => $name,
            'slug'        => sanitize_title((string) ($raw['slug'] ?? '')),
            'description' => sanitize_textarea_field((string) ($raw['description'] ?? '')),
            'locations'   => array_values(array_filter(array_map('sanitize_key', (array) ($raw['locations'] ?? [])))),
            'items'       => array_values($items),
        ];
    }

    private static function normalize_item(array $raw): array
    {
        $type = sanitize_key($raw['type'] ?? 'custom');
        $type = in_array($type, self::ITEM_TYPES, true) ? $type : 'custom';

        $classes = array_values(array_filter(array_map('sanitize_html_class', array_map('strval', (array) ($raw['classes'] ?? [])))));

        $item = [
            'id'          => absint($raw['id']),
            'parent'      => absint($raw['parent'] ?? 0),
            'order'       => absint($raw['order'] ?? 0),
            'type'        => $type,
            'object'      => 'custom' === $type ? 'custom' : sanitize_key($raw['object'] ?? ''),
            'object_id'   => absint($raw['object_id'] ?? 0),
            'title'       => wp_kses_post((string) ($raw['title'] ?? '')),
            'label'       => wp_kses_post((string) ($raw['label'] ?? '')),
            'url'         => esc_url_raw((string) ($raw['url'] ?? '')),
            'description' => sanitize_textarea_field((string) ($raw['description'] ?? '')),
            'attr_title'  => sanitize_text_field((string) ($raw['attr_title'] ?? '')),
            'target'      => '_blank' === ($raw['target'] ?? '') ? '_blank' : '',
            'classes'     => $classes,
            'xfn'         => sanitize_text_field((string) ($raw['xfn'] ?? '')),
            'meta'        => self::normalize_own_meta(is_array($raw['meta'] ?? null) ? $raw['meta'] : []),
            'extra_meta'  => self::normalize_extra_meta(is_array($raw['extra_meta'] ?? null) ? $raw['extra_meta'] : []),
        ];

        return $item;
    }

    private static function normalize_own_meta(array $raw): array
    {
        $meta    = [];
        $allowed = WPBean_ME_Menu_IE_Exporter::own_meta_keys();

        foreach ($raw as $key => $value) {
            $key = (string) $key;
            if (! in_array($key, $allowed, true)) {
                continue;
            }

            switch ($key) {
                case WPBean_ME_Menu_IE_Exporter::META_FONT_ICON:
                    $clean = is_scalar($value) ? sanitize_text_field((string) $value) : '';
                    break;
                case WPBean_ME_Menu_IE_Exporter::META_ICON_TYPE:
                    $clean = in_array($value, ['font', 'png'], true) ? $value : '';
                    break;
                case WPBean_ME_Menu_IE_Exporter::META_PNG_ICON:
                case WPBean_ME_Menu_IE_Exporter::META_OFFCANVAS:
                    $clean = absint($value);
                    break;
                case WPBean_ME_Menu_IE_Exporter::META_LOGIN_LOGOUT:
                    $clean = in_array($value, ['login', 'logout', 'toggle', 'register', 'profile'], true) ? $value : '';
                    break;
                case WPBean_ME_Menu_IE_Exporter::META_CONDITIONS:
                    $clean = '';
                    if (is_array($value)) {
                        $config = WPBean_ME_Conditional_Menu_Config_Sanitizer::sanitize(['conditions' => $value['conditions'] ?? []]);
                        if ($config['conditions']) {
                            $clean = [
                                'matchType'  => 'any' === ($value['matchType'] ?? '') ? 'any' : 'all',
                                'conditions' => $config['conditions'],
                            ];
                        }
                    }
                    break;
                default:
                    /**
                     * Sanitizes a third-party plugin-owned meta value added via
                     * `wpbean_me_import_export_meta_keys`. Return '' to drop it.
                     *
                     * @param mixed  $value Raw value from the import file.
                     * @param string $key   Meta key.
                     */
                    $clean = apply_filters(
                        'wpbean_me_import_export_sanitize_meta',
                        is_scalar($value) ? sanitize_text_field((string) $value) : '',
                        $key,
                        $value
                    );
            }

            if ('' !== $clean && 0 !== $clean && null !== $clean) {
                $meta[$key] = $clean;
            }
        }

        return $meta;
    }

    private static function normalize_extra_meta(array $raw): array
    {
        $extra = [];

        foreach ($raw as $key => $values) {
            $key = (string) $key;

            if (
                ! preg_match('/^[A-Za-z0-9_\-.:]{1,191}$/', $key)
                || WPBean_ME_Menu_IE_Exporter::is_reserved_meta_key($key)
                || ! is_array($values)
            ) {
                continue;
            }

            $clean = [];
            foreach (array_slice(array_values($values), 0, 50) as $value) {
                if (WPBean_ME_Menu_IE_Exporter::is_json_safe($value)) {
                    $clean[] = self::sanitize_extra_value($value);
                }
            }

            if ($clean) {
                $extra[$key] = $clean;
            }
        }

        return $extra;
    }

    private static function sanitize_extra_value($value)
    {
        if (is_array($value)) {
            return array_map([__CLASS__, 'sanitize_extra_value'], $value);
        }
        if (is_string($value) && ! current_user_can('unfiltered_html')) {
            return wp_kses_post($value);
        }
        return $value;
    }

    /* ------------------------------------------------------------------ *
     * Preview
     * ------------------------------------------------------------------ */

    /**
     * Dry run: what will happen if this document is imported, without
     * writing anything.
     */
    public function preview(array $doc): array
    {
        $this->setup($doc, []);

        $registered  = get_registered_nav_menus();
        $source_host = $this->host($doc['site_url']);
        $menus       = [];
        $totals      = ['items' => 0, 'unresolved' => 0, 'images' => 0, 'old_domain_links' => 0, 'extra_meta' => 0];

        foreach ($doc['menus'] as $menu) {
            $existing   = get_term_by('name', $menu['name'], 'nav_menu');
            $unresolved = 0;
            $images     = 0;
            $old_links  = 0;
            $extra      = 0;

            foreach ($menu['items'] as $item) {
                if (! $this->resolve_item_object($item)) {
                    $unresolved++;
                    if (! $this->same_site && $this->host($item['url']) === $source_host) {
                        $old_links++;
                    }
                } elseif ('custom' === $item['type'] && ! $this->same_site && '' !== $source_host && $this->host($item['url']) === $source_host) {
                    $old_links++;
                }

                $png = (int) ($item['meta'][WPBean_ME_Menu_IE_Exporter::META_PNG_ICON] ?? 0);
                if ($png && ! $this->resolve_media($png, false)) {
                    $images++;
                }

                if ($item['extra_meta']) {
                    $extra++;
                }
            }

            $source_locations = [];
            foreach ($menu['locations'] as $slug) {
                $source_locations[] = [
                    'slug'   => $slug,
                    'label'  => $registered[$slug] ?? ($doc['location_labels'][$slug] ?? $slug),
                    'exists' => isset($registered[$slug]),
                ];
            }

            $menus[] = [
                'ref'              => $menu['id'],
                'name'             => $menu['name'],
                'item_count'       => count($menu['items']),
                'existing'         => $existing ? ['id' => (int) $existing->term_id, 'name' => $existing->name] : null,
                'source_locations' => $source_locations,
                // Locations pre-selected in the UI — only ones this theme has.
                'locations'        => array_values(array_filter($menu['locations'], static function ($slug) use ($registered) {
                    return isset($registered[$slug]);
                })),
                'unresolved'       => $unresolved,
                'images_missing'   => $images,
                'old_domain_links' => $old_links,
            ];

            $totals['items']            += count($menu['items']);
            $totals['unresolved']       += $unresolved;
            $totals['images']           += $images;
            $totals['old_domain_links'] += $old_links;
            $totals['extra_meta']       += $extra;
        }

        return [
            'source'  => [
                'site_url'       => $doc['site_url'],
                'generated_at'   => $doc['generated_at'],
                'plugin_version' => $doc['plugin_version'],
                'same_site'      => $this->same_site,
            ],
            'includes'    => $doc['includes'],
            'menus'       => $menus,
            'rules_count' => count($doc['rules']),
            'totals'      => $totals,
            'url_from'    => untrailingslashit($doc['site_url']),
            'url_to'      => untrailingslashit(home_url()),
        ];
    }

    /* ------------------------------------------------------------------ *
     * Import
     * ------------------------------------------------------------------ */

    /**
     * @param array $doc     Normalized document.
     * @param array $plan    [ { ref, action: create|replace|skip, name, target_id, locations: string[]|null } ]
     * @param array $options { missing: custom|skip, images: match|download, rewrite: bool,
     *                         url_from, url_to, meta: bool, third_party_meta: bool, rules: bool }
     */
    public function import(array $doc, array $plan, array $options): array
    {
        $this->setup($doc, $options);

        $by_id = [];
        foreach ($doc['menus'] as $menu) {
            $by_id[$menu['id']] = $menu;
        }

        $results  = [];
        $created  = [];
        $replaced = [];
        $warnings = [];

        foreach ($plan as $entry) {
            $src = $by_id[(int) ($entry['ref'] ?? 0)] ?? null;
            if (! $src || 'skip' === ($entry['action'] ?? '')) {
                continue;
            }

            $action  = $entry['action'];
            $menu_id = 0;

            if ('replace' === $action) {
                $target = get_term((int) ($entry['target_id'] ?? 0), 'nav_menu');
                if ($target && ! is_wp_error($target)) {
                    $menu_id = (int) $target->term_id;
                    $this->empty_menu($menu_id);
                    wp_update_nav_menu_object($menu_id, [
                        'menu-name'   => $target->name,
                        'description' => $src['description'],
                    ]);
                    $replaced[] = $menu_id;
                } else {
                    $action = 'create';
                }
            }

            if ('create' === $action) {
                $name    = $this->unique_menu_name('' !== trim((string) ($entry['name'] ?? '')) ? sanitize_text_field($entry['name']) : $src['name']);
                $menu_id = wp_create_nav_menu($name);

                if (is_wp_error($menu_id)) {
                    /* translators: 1: menu name, 2: error message */
                    $warnings[] = sprintf(__('"%1$s" could not be created: %2$s', 'wpb-accordion-menu-or-category'), $name, $menu_id->get_error_message());
                    continue;
                }

                $menu_id = (int) $menu_id;
                if ('' !== $src['description']) {
                    wp_update_nav_menu_object($menu_id, ['menu-name' => $name, 'description' => $src['description']]);
                }
                $created[] = $menu_id;
            }

            $stats = $this->import_items($menu_id, $src['items']);

            if (isset($entry['locations']) && is_array($entry['locations'])) {
                $this->assign_locations($menu_id, $entry['locations']);
            }

            $this->menu_map[$src['id']] = $menu_id;

            $menu_obj  = wp_get_nav_menu_object($menu_id);
            $results[] = [
                'name'     => $menu_obj ? $menu_obj->name : $src['name'],
                'action'   => $action,
                'menu_id'  => $menu_id,
                'items'    => $stats['created'],
                'skipped'  => $stats['skipped'],
                'edit_url' => admin_url('nav-menus.php?action=edit&menu=' . $menu_id),
            ];
        }

        $created_rules = ! empty($this->options['rules']) ? $this->import_rules($doc['rules']) : [];

        return [
            'menus'             => $results,
            'warnings'          => array_merge($warnings, $this->counter_warnings()),
            'created_menu_ids'  => $created,
            'replaced_menu_ids' => $replaced,
            'created_rule_ids'  => $created_rules,
        ];
    }

    private function setup(array $doc, array $options): void
    {
        $this->doc      = $doc;
        $this->options  = wp_parse_args($options, [
            'missing'          => 'custom',
            'images'           => 'match',
            'rewrite'          => false,
            'url_from'         => '',
            'url_to'           => '',
            'meta'             => true,
            'third_party_meta' => false,
            'rules'            => false,
        ]);
        $this->same_site = '' !== $doc['site_url'] && $this->site_key($doc['site_url']) === $this->site_key(home_url('/'));
        $this->cache     = ['post' => [], 'term' => [], 'media' => []];
        $this->menu_map  = [];
        $this->counters  = [];
    }

    /**
     * Creates every item of a menu, parents before children. Items that are
     * skipped hand their children to their own parent.
     *
     * @return array{created:int, skipped:int}
     */
    private function import_items(int $menu_id, array $items): array
    {
        usort($items, static function ($a, $b) {
            return $a['order'] <=> $b['order'];
        });

        $known = [];
        foreach ($items as $item) {
            $known[$item['id']] = true;
        }

        $id_map    = [];
        $remaining = $items;
        $created   = 0;
        $skipped   = 0;
        $position  = 0;

        for ($pass = 0; $pass <= count($items) && $remaining; $pass++) {
            $next = [];

            foreach ($remaining as $item) {
                $parent = isset($known[$item['parent']]) ? $item['parent'] : 0;

                if ($parent && ! array_key_exists($parent, $id_map)) {
                    $next[] = $item;
                    continue;
                }

                $new_parent = $parent ? (int) $id_map[$parent] : 0;
                $args       = $this->build_item_args($item);

                if (null === $args) {
                    $id_map[$item['id']] = $new_parent;
                    $skipped++;
                    continue;
                }

                $args['menu-item-parent-id'] = $new_parent;
                $args['menu-item-position']  = ++$position;

                $new_id = wp_update_nav_menu_item($menu_id, 0, $args);

                if (is_wp_error($new_id) || ! $new_id) {
                    $id_map[$item['id']] = $new_parent;
                    $skipped++;
                    continue;
                }

                $id_map[$item['id']] = (int) $new_id;
                $created++;

                $this->import_item_meta((int) $new_id, $item);
            }

            // Nothing placed this pass: a parent cycle — attach the rest at top level.
            if (count($next) === count($remaining)) {
                foreach ($next as &$orphan) {
                    $orphan['parent'] = 0;
                }
                unset($orphan);
            }

            $remaining = $next;
        }

        return ['created' => $created, 'skipped' => $skipped];
    }

    /**
     * @return array|null wp_update_nav_menu_item() args, or null to skip.
     */
    private function build_item_args(array $item): ?array
    {
        $args = [
            'menu-item-title'       => $item['title'],
            'menu-item-description' => $item['description'],
            'menu-item-attr-title'  => $item['attr_title'],
            'menu-item-target'      => $item['target'],
            'menu-item-classes'     => implode(' ', $item['classes']),
            'menu-item-xfn'         => $item['xfn'],
            'menu-item-status'      => 'publish',
        ];

        $object_id = $this->resolve_item_object($item);

        if ($object_id) {
            $args['menu-item-type']   = $item['type'];
            $args['menu-item-object'] = $item['object'];

            if ('custom' === $item['type']) {
                $args['menu-item-url'] = $this->rewrite_url($item['url']);
            } elseif ('post_type_archive' !== $item['type']) {
                $args['menu-item-object-id'] = $object_id;
            }

            return $args;
        }

        if ('skip' === $this->options['missing']) {
            $this->count('unresolved_skipped');
            return null;
        }

        $this->count('unresolved_converted');

        $args['menu-item-type']   = 'custom';
        $args['menu-item-object'] = 'custom';
        $args['menu-item-url']    = $this->rewrite_url($item['url']);
        $args['menu-item-title']  = '' !== $item['title'] ? $item['title'] : $item['label'];

        return $args;
    }

    /**
     * The local object an item links to — a post/term ID, or 1 for items
     * that only need their type/object to exist (custom links, archives).
     * 0 means the linked object can't be found on this site.
     */
    private function resolve_item_object(array $item): int
    {
        switch ($item['type']) {
            case 'custom':
                return 1;
            case 'post_type_archive':
                return post_type_exists($item['object']) ? 1 : 0;
            case 'post_type':
                return post_type_exists($item['object']) ? $this->resolve_post($item['object_id'], $item['object']) : 0;
            case 'taxonomy':
                return taxonomy_exists($item['object']) ? $this->resolve_term($item['object_id'], $item['object']) : 0;
        }
        return 0;
    }

    private function import_item_meta(int $item_id, array $item): void
    {
        if (! empty($this->options['meta'])) {
            foreach ($item['meta'] as $key => $value) {
                switch ($key) {
                    case WPBean_ME_Menu_IE_Exporter::META_PNG_ICON:
                        $value = $this->resolve_media((int) $value, 'download' === $this->options['images']);
                        if (! $value) {
                            $this->count('images_missing');
                            continue 2;
                        }
                        break;

                    case WPBean_ME_Menu_IE_Exporter::META_OFFCANVAS:
                        if (! $this->accordion_exists((int) $value)) {
                            $this->count('offcanvas_dropped');
                            continue 2;
                        }
                        break;

                    case WPBean_ME_Menu_IE_Exporter::META_CONDITIONS:
                        $value = $this->remap_item_conditions($value);
                        if (null === $value) {
                            continue 2;
                        }
                        break;
                }

                update_post_meta($item_id, $key, is_string($value) ? wp_slash($value) : $value);
            }

            // An icon type only makes sense while both icon kinds are present.
            if (
                metadata_exists('post', $item_id, WPBean_ME_Menu_IE_Exporter::META_ICON_TYPE)
                && ! (get_post_meta($item_id, WPBean_ME_Menu_IE_Exporter::META_FONT_ICON, true) && get_post_meta($item_id, WPBean_ME_Menu_IE_Exporter::META_PNG_ICON, true))
            ) {
                delete_post_meta($item_id, WPBean_ME_Menu_IE_Exporter::META_ICON_TYPE);
            }
        }

        if (! empty($this->options['third_party_meta'])) {
            foreach ($item['extra_meta'] as $key => $values) {
                delete_post_meta($item_id, $key);
                foreach ($values as $value) {
                    add_post_meta($item_id, $key, wp_slash($value));
                }
            }
        }
    }

    /**
     * @return string|null JSON for the conditions meta, null if nothing is left.
     */
    private function remap_item_conditions(array $value): ?string
    {
        $conditions = $this->remap_conditions($value['conditions']);
        if (! $conditions) {
            return null;
        }

        return wp_json_encode([
            'version'    => 1,
            'matchType'  => $value['matchType'],
            'conditions' => $conditions,
        ]);
    }

    /**
     * Maps post/term IDs inside condition rows to this site's IDs.
     */
    private function remap_conditions(array $conditions): array
    {
        foreach ($conditions as &$condition) {
            $value = $condition['value'];

            switch ($condition['type']) {
                case 'page':
                    $condition['value'] = $this->map_ids((array) $value, function ($id) {
                        return $this->resolve_post($id, 'page');
                    });
                    break;
                case 'post':
                    $type                         = $value['postType'];
                    $condition['value']['postIds'] = $this->map_ids($value['postIds'], function ($id) use ($type) {
                        return $this->resolve_post($id, $type);
                    });
                    break;
                case 'term':
                case 'taxonomy_term':
                    $taxonomy                      = $value['taxonomy'];
                    $condition['value']['termIds'] = $this->map_ids($value['termIds'], function ($id) use ($taxonomy) {
                        return $this->resolve_term($id, $taxonomy);
                    });
                    break;
                case 'author':
                    if (! $this->same_site && ! empty($value['userIds'])) {
                        $condition['value']['userIds'] = [];
                        $this->count('condition_ids_dropped', count($value['userIds']));
                    }
                    break;
            }
        }
        unset($condition);

        return $conditions;
    }

    private function map_ids(array $ids, callable $resolve): array
    {
        $mapped = [];
        foreach ($ids as $id) {
            $new = (int) $resolve((int) $id);
            if ($new) {
                $mapped[] = $new;
            } else {
                $this->count('condition_ids_dropped');
            }
        }
        return array_values(array_unique($mapped));
    }

    /**
     * Recreates Conditional Menus location rules for imported menus, as
     * drafts so nothing changes on the live site until they're reviewed.
     *
     * @return int[] Created rule IDs.
     */
    private function import_rules(array $rules): array
    {
        if (! $rules) {
            return [];
        }

        if (! class_exists('WPBean_ME_Conditional_Menus_Repository')) {
            $this->count('rules_skipped', count($rules));
            return [];
        }

        $repo    = new WPBean_ME_Conditional_Menus_Repository();
        $created = [];

        foreach ($rules as $rule) {
            $menu_id = $this->menu_map[$rule['target_menu_id']] ?? 0;
            if (! $menu_id) {
                continue;
            }

            $rule['config']['conditions'] = $this->remap_conditions($rule['config']['conditions']);

            $id = $repo->create([
                'title'           => $rule['title'],
                'status'          => 'draft',
                'target_location' => $rule['target_location'],
                'target_menu_id'  => $menu_id,
                'match_type'      => $rule['match_type'],
                'priority'        => $rule['priority'],
                'config'          => $rule['config'],
            ]);

            if ($id) {
                $created[] = (int) $id;
            }
        }

        if ($created) {
            $this->count('rules_created', count($created));
        }

        return $created;
    }

    /* ------------------------------------------------------------------ *
     * Resolvers
     * ------------------------------------------------------------------ */

    private function resolve_post(int $old_id, string $type = ''): int
    {
        $key = $old_id . '|' . $type;
        if (isset($this->cache['post'][$key])) {
            return $this->cache['post'][$key];
        }

        $found = 0;

        if ($this->same_site && $old_id) {
            $post = get_post($old_id);
            if ($post && 'trash' !== $post->post_status && ('' === $type || $post->post_type === $type)) {
                $found = (int) $post->ID;
            }
        }

        $ref = $this->doc['refs']['posts'][$old_id] ?? null;
        if (! $found && $ref) {
            $type = '' !== $type ? $type : $ref['type'];

            if (post_type_exists($type)) {
                $base = [
                    'post_type'      => $type,
                    'post_status'    => ['publish', 'private', 'future', 'draft', 'pending'],
                    'posts_per_page' => 1,
                    'fields'         => 'ids',
                    'no_found_rows'  => true,
                ];

                if ('' !== $ref['slug']) {
                    $ids   = get_posts($base + ['name' => $ref['slug']]);
                    $found = $ids ? (int) $ids[0] : 0;
                }
                if (! $found && '' !== $ref['title']) {
                    $ids   = get_posts($base + ['title' => $ref['title']]);
                    $found = $ids ? (int) $ids[0] : 0;
                }
            }
        }

        return $this->cache['post'][$key] = $found;
    }

    private function resolve_term(int $old_id, string $taxonomy = ''): int
    {
        $key = $old_id . '|' . $taxonomy;
        if (isset($this->cache['term'][$key])) {
            return $this->cache['term'][$key];
        }

        $found = 0;

        if ($this->same_site && $old_id) {
            $term = get_term($old_id);
            if ($term && ! is_wp_error($term) && ('' === $taxonomy || $term->taxonomy === $taxonomy)) {
                $found = (int) $term->term_id;
            }
        }

        $ref = $this->doc['refs']['terms'][$old_id] ?? null;
        if (! $found && $ref) {
            $taxonomy = '' !== $taxonomy ? $taxonomy : $ref['taxonomy'];

            if (taxonomy_exists($taxonomy)) {
                $term = '' !== $ref['slug'] ? get_term_by('slug', $ref['slug'], $taxonomy) : false;
                if (! $term && '' !== $ref['name']) {
                    $term = get_term_by('name', $ref['name'], $taxonomy);
                }
                $found = $term ? (int) $term->term_id : 0;
            }
        }

        return $this->cache['term'][$key] = $found;
    }

    /**
     * Same site: the original attachment. Otherwise a Media Library file
     * with the same filename, or (Pro, $download) a fresh sideload.
     */
    private function resolve_media(int $old_id, bool $download): int
    {
        $key = $old_id . '|' . (int) $download;
        if (isset($this->cache['media'][$key])) {
            return $this->cache['media'][$key];
        }

        $found = 0;

        if ($this->same_site) {
            $post = get_post($old_id);
            if ($post && 'attachment' === $post->post_type) {
                $found = (int) $post->ID;
            }
        }

        $file = $this->doc['media'][$old_id] ?? null;

        if (! $found && $file && '' !== $file['filename']) {
            $candidates = get_posts([
                'post_type'      => 'attachment',
                'post_status'    => 'inherit',
                'posts_per_page' => 10,
                'fields'         => 'ids',
                'no_found_rows'  => true,
                'meta_query'     => [ // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
                    [
                        'key'     => '_wp_attached_file',
                        'value'   => $file['filename'],
                        'compare' => 'LIKE',
                    ],
                ],
            ]);

            foreach ($candidates as $candidate) {
                if (wp_basename((string) get_post_meta($candidate, '_wp_attached_file', true)) === $file['filename']) {
                    $found = (int) $candidate;
                    break;
                }
            }
        }

        if (! $found && $download && $file && '' !== $file['url']) {
            require_once ABSPATH . 'wp-admin/includes/media.php';
            require_once ABSPATH . 'wp-admin/includes/file.php';
            require_once ABSPATH . 'wp-admin/includes/image.php';

            $id = media_sideload_image($file['url'], 0, null, 'id');
            if (! is_wp_error($id) && $id) {
                $found = (int) $id;
                $this->count('images_downloaded');
            }
        }

        return $this->cache['media'][$key] = $found;
    }

    private function accordion_exists(int $id): bool
    {
        if (! $id || ! class_exists('WPBean_ME_Accordions_Repository')) {
            return false;
        }

        if (! $this->same_site) {
            return false;
        }

        $accordion = (new WPBean_ME_Accordions_Repository())->get($id);
        return ! empty($accordion);
    }

    /* ------------------------------------------------------------------ *
     * Helpers
     * ------------------------------------------------------------------ */

    /**
     * Replaces the old site's base URL with the new one at the start of a
     * URL (http, https and protocol-relative forms all match).
     */
    private function rewrite_url(string $url): string
    {
        if (empty($this->options['rewrite']) || '' === $url) {
            return $url;
        }

        $from = untrailingslashit(preg_replace('#^https?:#i', '', (string) $this->options['url_from']));
        $to   = untrailingslashit((string) $this->options['url_to']);

        if ('' === $from || '' === $to || 0 !== strpos($from, '//')) {
            return $url;
        }

        $bare = preg_replace('#^https?:#i', '', $url);
        if (0 !== stripos($bare, $from)) {
            return $url;
        }

        $rest = (string) substr($bare, strlen($from));
        if ('' !== $rest && ! in_array($rest[0], ['/', '?', '#'], true)) {
            return $url; // "//old.com" must not match "//old.com.au".
        }

        $this->count('urls_rewritten');

        return esc_url_raw($to . $rest);
    }

    private function empty_menu(int $menu_id): void
    {
        $items = wp_get_nav_menu_items($menu_id, ['post_status' => 'any', 'update_post_term_cache' => false]);
        foreach ((array) $items as $item) {
            wp_delete_post((int) $item->ID, true);
        }
    }

    private function assign_locations(int $menu_id, array $slugs): void
    {
        $registered = get_registered_nav_menus();
        $locations  = (array) get_theme_mod('nav_menu_locations', []);
        $changed    = false;

        foreach ($slugs as $slug) {
            $slug = sanitize_key($slug);
            if (isset($registered[$slug])) {
                $locations[$slug] = $menu_id;
                $changed          = true;
            }
        }

        if ($changed) {
            set_theme_mod('nav_menu_locations', $locations);
        }
    }

    public function unique_menu_name(string $base): string
    {
        $base = '' !== trim($base) ? $base : __('Imported Menu', 'wpb-accordion-menu-or-category');
        $name = $base;
        $i    = 2;

        while (get_term_by('name', $name, 'nav_menu') && $i < 1000) {
            $name = sprintf('%s (%d)', $base, $i++);
        }

        return $name;
    }

    private function host(string $url): string
    {
        $host = wp_parse_url($url, PHP_URL_HOST);
        return $host ? strtolower((string) $host) : '';
    }

    private function site_key(string $url): string
    {
        $parts = wp_parse_url($url);
        return strtolower((string) ($parts['host'] ?? '')) . untrailingslashit((string) ($parts['path'] ?? ''));
    }

    private function count(string $key, int $by = 1): void
    {
        $this->counters[$key] = ($this->counters[$key] ?? 0) + $by;
    }

    private function counter_warnings(): array
    {
        $c        = $this->counters;
        $warnings = [];

        if (! empty($c['unresolved_converted'])) {
            /* translators: %d: number of menu items */
            $warnings[] = sprintf(_n('%d item linked to content that doesn\'t exist on this site and was kept as a custom link.', '%d items linked to content that doesn\'t exist on this site and were kept as custom links.', $c['unresolved_converted'], 'wpb-accordion-menu-or-category'), $c['unresolved_converted']);
        }
        if (! empty($c['unresolved_skipped'])) {
            /* translators: %d: number of menu items */
            $warnings[] = sprintf(_n('%d item linked to content that doesn\'t exist on this site and was skipped.', '%d items linked to content that doesn\'t exist on this site and were skipped.', $c['unresolved_skipped'], 'wpb-accordion-menu-or-category'), $c['unresolved_skipped']);
        }
        if (! empty($c['images_missing'])) {
            /* translators: %d: number of icons */
            $warnings[] = sprintf(_n('%d image icon wasn\'t found in the Media Library and was left out.', '%d image icons weren\'t found in the Media Library and were left out.', $c['images_missing'], 'wpb-accordion-menu-or-category'), $c['images_missing']);
        }
        if (! empty($c['images_downloaded'])) {
            /* translators: %d: number of images */
            $warnings[] = sprintf(_n('%d image icon was downloaded into the Media Library.', '%d image icons were downloaded into the Media Library.', $c['images_downloaded'], 'wpb-accordion-menu-or-category'), $c['images_downloaded']);
        }
        if (! empty($c['offcanvas_dropped'])) {
            /* translators: %d: number of menu items */
            $warnings[] = sprintf(_n('%d off-canvas button lost its link because its accordion doesn\'t exist on this site.', '%d off-canvas buttons lost their link because their accordion doesn\'t exist on this site.', $c['offcanvas_dropped'], 'wpb-accordion-menu-or-category'), $c['offcanvas_dropped']);
        }
        if (! empty($c['condition_ids_dropped'])) {
            /* translators: %d: number of references */
            $warnings[] = sprintf(_n('%d page, term or user referenced in item conditions couldn\'t be matched and was removed from its rule.', '%d pages, terms or users referenced in item conditions couldn\'t be matched and were removed from their rules.', $c['condition_ids_dropped'], 'wpb-accordion-menu-or-category'), $c['condition_ids_dropped']);
        }
        if (! empty($c['urls_rewritten'])) {
            /* translators: %d: number of links */
            $warnings[] = sprintf(_n('%d link was updated to this site\'s address.', '%d links were updated to this site\'s address.', $c['urls_rewritten'], 'wpb-accordion-menu-or-category'), $c['urls_rewritten']);
        }
        if (! empty($c['rules_created'])) {
            /* translators: %d: number of rules */
            $warnings[] = sprintf(_n('%d Conditional Menus rule was imported as a draft. Review it in Appearance → Menus → Manage Locations.', '%d Conditional Menus rules were imported as drafts. Review them in Appearance → Menus → Manage Locations.', $c['rules_created'], 'wpb-accordion-menu-or-category'), $c['rules_created']);
        }
        if (! empty($c['rules_skipped'])) {
            /* translators: %d: number of rules */
            $warnings[] = sprintf(_n('%d Conditional Menus rule was skipped because the Conditional Menus feature is turned off.', '%d Conditional Menus rules were skipped because the Conditional Menus feature is turned off.', $c['rules_skipped'], 'wpb-accordion-menu-or-category'), $c['rules_skipped']);
        }

        return $warnings;
    }
}
