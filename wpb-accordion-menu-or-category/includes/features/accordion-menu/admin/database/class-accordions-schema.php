<?php
defined('ABSPATH') || exit;

class WPBean_ME_Accordions_Schema
{

    const TABLE = 'wpb_me_accordions';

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
            legacy_post_id BIGINT UNSIGNED NULL DEFAULT NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            KEY status (status),
            KEY config_version (config_version),
            KEY legacy_post_id (legacy_post_id)
        ) {$charset_collate};";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta($sql);

        update_option('WPBean_ME_DB_VERSION', WPBean_ME_DB_VERSION);
    }

    /**
     * Insert a default published accordion if the table is empty.
     * Runs only once (first install). Safe to call on upgrades — the
     * row-count guard prevents re-seeding on existing installs.
     */
    public static function seed_sample_accordion()
    {
        global $wpdb;

        $table = self::table_name();

        $count = (int) $wpdb->get_var("SELECT COUNT(id) FROM {$table}"); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        if ($count > 0) {
            return;
        }

        // Sites coming from the legacy WPB Accordion Menu or Category plugin
        // get their own accordions migrated instead of a sample.
        if (class_exists('WPBean_ME_CPT_Migration') && WPBean_ME_CPT_Migration::has_legacy_posts()) {
            return;
        }

        $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
            $table,
            [
                'title'          => 'Default Accordion',
                'status'         => 'publish',
                'config'         => '{}',
                'config_version' => 1,
                'created_at'     => current_time('mysql'),
                'updated_at'     => current_time('mysql'),
            ],
            ['%s', '%s', '%s', '%d', '%s', '%s']
        );
    }
}
