<?php

if (! defined('ABSPATH')) {
    exit;
}

/**
 * Backups, restore, Undo and the (Pro) "back up before a menu is deleted"
 * safety net.
 *
 * A backup is an export document (all meta, locations and other plugins'
 * meta, since it is this site's own data) plus `theme_locations` — the full
 * location map at the time — so Undo can put locations back exactly.
 *
 * Every import and every restore first snapshots the menus it is about to
 * replace (type "pre_import") and records itself as the "last import", which
 * is what the Undo button reverts.
 */
class WPBean_ME_Menu_IE_Backups
{
    const SETTINGS_OPTION    = 'wpbean_me_import_export_settings';
    const LAST_IMPORT_OPTION = 'wpbean_me_menu_last_import';

    const DEFAULT_SETTINGS = [
        'retention'            => 10,
        'backup_before_delete' => false,
    ];

    /** @var bool Set while Undo deletes menus, so they aren't backed up again. */
    private static $suspend_delete_backup = false;

    /** @var array<int,bool> Menus already snapshotted in this request. */
    private static $snapshotted = [];

    public static function init()
    {
        add_action('load-nav-menus.php', [__CLASS__, 'maybe_backup_before_core_delete']);
        add_filter('rest_pre_dispatch', [__CLASS__, 'maybe_backup_before_rest_delete'], 10, 3);
    }

    /* ------------------------------------------------------------------ *
     * Settings
     * ------------------------------------------------------------------ */

    public static function get_settings(): array
    {
        $saved    = get_option(self::SETTINGS_OPTION, []);
        $settings = wp_parse_args(is_array($saved) ? $saved : [], self::DEFAULT_SETTINGS);

        $settings['retention']            = min(50, max(1, absint($settings['retention'])));
        $settings['backup_before_delete'] = wpbean_me_is_pro() && ! empty($settings['backup_before_delete']);

        return $settings;
    }

    public static function update_settings(array $input): array
    {
        $current = self::get_settings();

        $settings = [
            'retention'            => isset($input['retention']) ? min(50, max(1, absint($input['retention']))) : $current['retention'],
            // Pro-only: always stored false on a free licence.
            'backup_before_delete' => wpbean_me_is_pro() && ! empty($input['backup_before_delete']),
        ];

        update_option(self::SETTINGS_OPTION, $settings, false);

        return self::get_settings();
    }

    /* ------------------------------------------------------------------ *
     * Snapshots
     * ------------------------------------------------------------------ */

    /**
     * @param int[] $menu_ids Menus to include (may be empty: locations only).
     * @return int Backup ID, 0 on failure.
     */
    public static function snapshot(array $menu_ids, string $type, string $label = ''): int
    {
        $doc = (new WPBean_ME_Menu_IE_Exporter())->export($menu_ids, [
            'meta'             => true,
            'locations'        => true,
            'rules'            => false,
            'third_party_meta' => true,
        ]);

        $doc['theme_locations'] = (object) get_nav_menu_locations();

        $repo = new WPBean_ME_Menu_Backups_Repository();
        $id   = $repo->create($doc, $type, $label);

        if ($id && 'manual' !== $type) {
            $repo->prune_automatic(self::get_settings()['retention'], $id);
        }

        return $id;
    }

    /* ------------------------------------------------------------------ *
     * Import / restore / undo
     * ------------------------------------------------------------------ */

    /**
     * Runs an import (from a file or a backup) behind a pre-import snapshot
     * and records it for Undo.
     */
    public static function run_import(array $doc, array $plan, array $options, string $label = ''): array
    {
        $replace_ids = [];
        foreach ($plan as $entry) {
            if ('replace' === ($entry['action'] ?? '') && ! empty($entry['target_id'])) {
                $replace_ids[] = (int) $entry['target_id'];
            }
        }

        $backup_id = self::snapshot($replace_ids, 'pre_import', $label);
        $result    = (new WPBean_ME_Menu_IE_Importer())->import($doc, $plan, $options);

        update_option(self::LAST_IMPORT_OPTION, [
            'backup_id'         => $backup_id,
            'created_menu_ids'  => $result['created_menu_ids'],
            'replaced_menu_ids' => $result['replaced_menu_ids'],
            'created_rule_ids'  => $result['created_rule_ids'],
            'menu_names'        => wp_list_pluck($result['menus'], 'name'),
            'label'             => $label,
            'time'              => time(),
            'user_id'           => get_current_user_id(),
        ], false);

        $result['backup_id']   = $backup_id;
        $result['last_import'] = self::get_last_import();

        return $result;
    }

    /**
     * @param int[] $menu_refs Menu IDs (as stored in the backup) to restore; empty = all.
     * @return array|WP_Error
     */
    public static function restore(int $backup_id, array $menu_refs, bool $restore_locations)
    {
        $backup = (new WPBean_ME_Menu_Backups_Repository())->get($backup_id);
        if (! $backup) {
            return new WP_Error('not_found', __('That backup no longer exists.', 'wpb-accordion-menu-or-category'), ['status' => 404]);
        }

        $doc = WPBean_ME_Menu_IE_Importer::normalize($backup['data']);
        if (is_wp_error($doc)) {
            return $doc;
        }

        $menu_refs = array_map('absint', $menu_refs);
        $plan      = [];

        foreach ($doc['menus'] as $menu) {
            if ($menu_refs && ! in_array($menu['id'], $menu_refs, true)) {
                continue;
            }

            $exists = get_term($menu['id'], 'nav_menu');
            $plan[] = [
                'ref'       => $menu['id'],
                'action'    => ($exists && ! is_wp_error($exists)) ? 'replace' : 'create',
                'target_id' => $menu['id'],
                'name'      => $menu['name'],
                'locations' => $restore_locations ? $menu['locations'] : null,
            ];
        }

        if (! $plan) {
            return new WP_Error('nothing_selected', __('Select at least one menu to restore.', 'wpb-accordion-menu-or-category'), ['status' => 400]);
        }

        /* translators: %s: backup date */
        $label = sprintf(__('Before restoring the backup from %s', 'wpb-accordion-menu-or-category'), wp_date(get_option('date_format') . ' ' . get_option('time_format'), strtotime($backup['created_at'])));

        return self::run_import($doc, $plan, self::same_site_options(), $label);
    }

    public static function get_last_import(): ?array
    {
        $last = get_option(self::LAST_IMPORT_OPTION);
        if (! is_array($last) || empty($last['backup_id'])) {
            return null;
        }

        return [
            'backup_id'  => (int) $last['backup_id'],
            'menu_names' => array_map('strval', (array) ($last['menu_names'] ?? [])),
            'label'      => (string) ($last['label'] ?? ''),
            'time'       => gmdate('c', (int) ($last['time'] ?? 0)),
        ];
    }

    /**
     * Reverts the last import/restore: deletes the menus and rules it
     * created, puts replaced menus back from the pre-import backup, and
     * restores the theme location map.
     *
     * @return array|WP_Error
     */
    public static function undo_last_import()
    {
        $last = get_option(self::LAST_IMPORT_OPTION);
        if (! is_array($last) || empty($last['backup_id'])) {
            return new WP_Error('nothing_to_undo', __('There is no import to undo.', 'wpb-accordion-menu-or-category'), ['status' => 400]);
        }

        $backup = (new WPBean_ME_Menu_Backups_Repository())->get((int) $last['backup_id']);
        if (! $backup) {
            delete_option(self::LAST_IMPORT_OPTION);
            return new WP_Error('not_found', __('The backup needed to undo the last import no longer exists.', 'wpb-accordion-menu-or-category'), ['status' => 404]);
        }

        $doc = WPBean_ME_Menu_IE_Importer::normalize($backup['data']);

        self::$suspend_delete_backup = true;
        foreach ((array) ($last['created_menu_ids'] ?? []) as $menu_id) {
            if (get_term((int) $menu_id, 'nav_menu')) {
                wp_delete_nav_menu((int) $menu_id);
            }
        }
        self::$suspend_delete_backup = false;

        if (! empty($last['created_rule_ids']) && class_exists('WPBean_ME_Conditional_Menus_Repository')) {
            $rules = new WPBean_ME_Conditional_Menus_Repository();
            foreach ((array) $last['created_rule_ids'] as $rule_id) {
                $rules->delete((int) $rule_id);
            }
        }

        if (! is_wp_error($doc)) {
            $plan = [];
            foreach ($doc['menus'] as $menu) {
                $exists = get_term($menu['id'], 'nav_menu');
                $plan[] = [
                    'ref'       => $menu['id'],
                    'action'    => ($exists && ! is_wp_error($exists)) ? 'replace' : 'create',
                    'target_id' => $menu['id'],
                    'name'      => $menu['name'],
                    'locations' => null,
                ];
            }

            if ($plan) {
                (new WPBean_ME_Menu_IE_Importer())->import($doc, $plan, self::same_site_options());
            }

            // Put the location map back, minus menus that no longer exist.
            $locations = [];
            foreach ($doc['theme_locations'] as $slug => $menu_id) {
                if ($menu_id && get_term($menu_id, 'nav_menu')) {
                    $locations[$slug] = $menu_id;
                }
            }
            set_theme_mod('nav_menu_locations', $locations);
        }

        delete_option(self::LAST_IMPORT_OPTION);

        return [
            'restored_menus' => is_wp_error($doc) ? 0 : count($doc['menus']),
            'deleted_menus'  => count((array) ($last['created_menu_ids'] ?? [])),
        ];
    }

    private static function same_site_options(): array
    {
        return [
            'missing'          => 'custom',
            'images'           => 'match',
            'rewrite'          => false,
            'meta'             => true,
            'third_party_meta' => true,
            'rules'            => false,
        ];
    }

    /* ------------------------------------------------------------------ *
     * Before-delete safety net (Pro)
     * ------------------------------------------------------------------ */

    /**
     * Appearance > Menus "Delete Menu" link: nav-menus.php?action=delete&menu=ID,
     * nonce 'delete-nav_menu-ID'. Runs on load-nav-menus.php, before core
     * processes the request, so the menu's items still exist.
     */
    public static function maybe_backup_before_core_delete()
    {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- nonce verified below with core's own action name.
        if (! isset($_REQUEST['action'], $_REQUEST['menu'], $_REQUEST['_wpnonce']) || 'delete' !== $_REQUEST['action']) {
            return;
        }

        $menu_id = absint($_REQUEST['menu']);
        $nonce   = sanitize_text_field(wp_unslash($_REQUEST['_wpnonce']));
        // phpcs:enable

        if (! wp_verify_nonce($nonce, 'delete-nav_menu-' . $menu_id)) {
            return;
        }

        self::backup_before_delete($menu_id);
    }

    /**
     * Block editor / REST: DELETE /wp/v2/menus/ID.
     */
    public static function maybe_backup_before_rest_delete($result, $server, $request)
    {
        if (
            null === $result
            && $request instanceof WP_REST_Request
            && 'DELETE' === $request->get_method()
            && preg_match('#^/wp/v2/menus/(\d+)$#', $request->get_route(), $m)
        ) {
            self::backup_before_delete((int) $m[1]);
        }

        return $result;
    }

    private static function backup_before_delete(int $menu_id): void
    {
        if (
            self::$suspend_delete_backup
            || isset(self::$snapshotted[$menu_id])
            || ! current_user_can('edit_theme_options')
            || ! self::get_settings()['backup_before_delete']
        ) {
            return;
        }

        $menu = wp_get_nav_menu_object($menu_id);
        if (! $menu) {
            return;
        }

        self::$snapshotted[$menu_id] = true;

        /* translators: %s: menu name */
        self::snapshot([$menu_id], 'pre_delete', sprintf(__('Before "%s" was deleted', 'wpb-accordion-menu-or-category'), $menu->name));
    }
}
