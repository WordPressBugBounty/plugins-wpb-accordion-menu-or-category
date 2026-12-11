<?php
defined('ABSPATH') || exit;

class WPBean_ME_Sticky_Items_Schema
{

    const TABLE = 'wpb_me_sticky_items';

    // Independent of WPBean_ME_DB_VERSION so bumping this never retriggers
    // dbDelta() for the accordion (or any other feature's) table, and vice versa.
    const DB_VERSION = '1.0';

    public static function table_name()
    {
        global $wpdb;
        return $wpdb->prefix . self::TABLE;
    }

    public static function install()
    {
        global $wpdb;

        $charset_collate = $wpdb->get_charset_collate();

        $table = self::table_name();

        $sql = "CREATE TABLE {$table} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            title VARCHAR(200) NOT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'draft',
            config LONGTEXT NOT NULL,
            config_version SMALLINT UNSIGNED NOT NULL DEFAULT 1,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            KEY status (status),
            KEY config_version (config_version)
        ) {$charset_collate};";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta($sql);

        update_option('WPBean_ME_STICKY_DB_VERSION', self::DB_VERSION);
    }
}
