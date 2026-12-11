<?php

defined('ABSPATH') || exit;

/**
 * Custom table holding menu backups. A table rather than wp_options (so
 * multi-MB snapshots are never autoloaded) or files in uploads/ (which would
 * be publicly downloadable).
 */
class WPBean_ME_Menu_Backups_Schema
{
    const TABLE      = 'wpb_me_menu_backups';
    const DB_VERSION = '1.0';
    const OPTION     = 'WPBean_ME_MENU_BACKUPS_DB_VERSION';

    public static function init()
    {
        add_action('init', [__CLASS__, 'maybe_upgrade']);
    }

    public static function table_name(): string
    {
        global $wpdb;
        return $wpdb->prefix . self::TABLE;
    }

    public static function maybe_upgrade()
    {
        if (version_compare((string) get_option(self::OPTION, '0'), self::DB_VERSION, '<')) {
            self::install();
        }
    }

    public static function install()
    {
        global $wpdb;

        $table           = self::table_name();
        $charset_collate = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE {$table} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            label VARCHAR(200) NOT NULL DEFAULT '',
            type VARCHAR(20) NOT NULL DEFAULT 'manual',
            menu_names TEXT NOT NULL,
            menu_count INT UNSIGNED NOT NULL DEFAULT 0,
            item_count INT UNSIGNED NOT NULL DEFAULT 0,
            data LONGTEXT NOT NULL,
            created_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL,
            PRIMARY KEY  (id),
            KEY type (type),
            KEY created_at (created_at)
        ) {$charset_collate};";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta($sql);

        update_option(self::OPTION, self::DB_VERSION, false);
    }
}
