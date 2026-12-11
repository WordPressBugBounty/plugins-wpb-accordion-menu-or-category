<?php
defined('ABSPATH') || exit;

class WPBean_ME_Conditional_Menus_Schema
{

    const TABLE = 'wpb_me_conditional_menus';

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
            target_location VARCHAR(100) NOT NULL DEFAULT '',
            target_menu_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            match_type VARCHAR(10) NOT NULL DEFAULT 'all',
            priority SMALLINT UNSIGNED NOT NULL DEFAULT 10,
            config LONGTEXT NOT NULL,
            config_version SMALLINT UNSIGNED NOT NULL DEFAULT 1,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            KEY status (status),
            KEY target_location (target_location),
            KEY priority (priority)
        ) {$charset_collate};";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta($sql);

        update_option('WPBean_ME_CONDITIONAL_MENUS_DB_VERSION', WPBean_ME_CONDITIONAL_MENUS_DB_VERSION);
    }
}
