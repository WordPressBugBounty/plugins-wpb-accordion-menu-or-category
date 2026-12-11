<?php

if (! defined('ABSPATH')) {
    exit;
}

/**
 * Import Export Menu bootstrap.
 *
 * Exports one or many nav menus (items, hierarchy, theme locations and the
 * plugin's own per-item meta) to a portable JSON file, imports that file on
 * any site with a preview step, and keeps restorable backups in a custom
 * table. No admin page of its own — the UI is a modal on the Plugin Settings
 * screen (ImportExportModal.jsx), plus "Export menu" / "Import / Backups"
 * shortcuts injected into Appearance > Menus.
 *
 * Free: export, import (with preview + Undo), manual backups.
 * Pro:  before-delete safety backups, image-icon downloading, other plugins'
 *       menu item meta, Conditional Menus location rules, old-domain URL
 *       replacement for custom links. Every Pro option is re-checked
 *       server-side with wpbean_me_is_pro().
 */
class WPBean_ME_Import_Export_Menu
{
    public static function init()
    {
        $instance = new self();
        $instance->file_includes();
        $instance->classes_initializer();
        return $instance;
    }

    private function file_includes()
    {
        $base = WPBean_ME_PATH . '/includes/features/import-export-menu';

        // The importer re-validates item-level conditions with the same
        // sanitizer Conditional Menus uses, even while that feature is off.
        include_once WPBean_ME_PATH . '/includes/features/conditional-menus/class-conditional-menu-config-sanitizer.php';

        include_once $base . '/admin/database/class-menu-backups-schema.php';
        include_once $base . '/admin/database/class-menu-backups-repository.php';
        include_once $base . '/class-menu-ie-exporter.php';
        include_once $base . '/class-menu-ie-importer.php';
        include_once $base . '/class-menu-ie-backups.php';
        include_once $base . '/admin/rest/class-rest-import-export-controller.php';

        if (is_admin()) {
            include_once $base . '/admin/class-import-export-nav-menus.php';
        }
    }

    private function classes_initializer()
    {
        WPBean_ME_Menu_Backups_Schema::init();
        WPBean_ME_Menu_IE_Backups::init();

        add_action('rest_api_init', function () {
            (new WPBean_ME_REST_Import_Export_Controller())->register_routes();
        });

        if (is_admin()) {
            new WPBean_ME_Import_Export_Nav_Menus();
        }
    }
}
