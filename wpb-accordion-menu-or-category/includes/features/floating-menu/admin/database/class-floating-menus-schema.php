<?php
defined('ABSPATH') || exit;

class WPBean_ME_Floating_Menus_Schema
{

    const TABLE = 'wpb_me_floating_menus';

    // Independent of WPBean_ME_DB_VERSION / other features' DB-version options so
    // bumping this never retriggers dbDelta() for another feature's table.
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

        update_option('WPBean_ME_FLOATING_MENU_DB_VERSION', self::DB_VERSION);
    }

    /**
     * Insert a default published floating menu (3 sample social buttons) if
     * the table is empty. Runs only once (first install) — mirrors
     * WPBean_ME_Accordions_Schema::seed_sample_accordion().
     */
    public static function seed_sample_floating_menu()
    {
        global $wpdb;

        $table = self::table_name();

        $count = (int) $wpdb->get_var("SELECT COUNT(id) FROM {$table}"); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        if ($count > 0) {
            return;
        }

        $shared_style = [
            'bgColor'          => '#18181b',
            'bgColorHover'     => '#2b2b31',
            'iconColor'        => '#f4f4f5',
            'iconColorHover'   => '#ffffff',
            'tooltipBgColor'   => '#18181b',
            'tooltipTextColor' => '#f4f4f5',
        ];

        $config = [
            'mode'             => 'custom',
            'navMenuId'        => '',
            'sharedItemStyle'  => $shared_style,
            'items'            => [
                [
                    'id'               => 'sample-facebook',
                    'icon'             => ['type' => 'fa', 'value' => 'fab fa-facebook-f'],
                    'label'            => 'Facebook',
                    'url'              => 'https://facebook.com/',
                    'openNewTab'       => true,
                    'bgColor'          => '#1877f2',
                    'bgColorHover'     => '#0f5fcc',
                    'iconColor'        => '#ffffff',
                    'iconColorHover'   => '#ffffff',
                    'tooltipBgColor'   => '#18181b',
                    'tooltipTextColor' => '#f4f4f5',
                ],
                [
                    'id'               => 'sample-twitter',
                    'icon'             => ['type' => 'fa', 'value' => 'fab fa-twitter'],
                    'label'            => 'Twitter',
                    'url'              => 'https://twitter.com/',
                    'openNewTab'       => true,
                    'bgColor'          => '#1da1f2',
                    'bgColorHover'     => '#0c85d0',
                    'iconColor'        => '#ffffff',
                    'iconColorHover'   => '#ffffff',
                    'tooltipBgColor'   => '#18181b',
                    'tooltipTextColor' => '#f4f4f5',
                ],
                [
                    'id'               => 'sample-whatsapp',
                    'icon'             => ['type' => 'fa', 'value' => 'fab fa-whatsapp'],
                    'label'            => 'WhatsApp',
                    'url'              => 'https://wa.me/',
                    'openNewTab'       => true,
                    'bgColor'          => '#25d366',
                    'bgColorHover'     => '#1ba851',
                    'iconColor'        => '#ffffff',
                    'iconColorHover'   => '#ffffff',
                    'tooltipBgColor'   => '#18181b',
                    'tooltipTextColor' => '#f4f4f5',
                ],
            ],
            'position'         => 'bottom-right',
            'offsetX'          => 20,
            'offsetY'          => 20,
            'orientation'      => 'vertical',
            'shape'            => 'round',
            'buttonSize'       => 50,
            'iconSize'         => 20,
            'spacing'          => 10,
            'shadow'           => true,
            'zIndex'           => 999,
            'hideOnMobile'     => false,
            'hideOnDesktop'    => false,
            'mobileBreakpoint' => 767,
            'testMode'         => false,
            'trigger'          => ['enabled' => false, 'icon' => 'plus', 'defaultState' => 'collapsed'],
            'animation'        => ['entrance' => 'none', 'hover' => 'none', 'speed' => 300],
            'scroll'           => ['showAfter' => 0, 'hideOnScrollDown' => false],
            'conditions'       => ['postTypes' => [], 'pages' => [], 'categories' => [], 'tags' => [], 'userRoles' => [], 'loginStatus' => 'any', 'devices' => []],
            'schedule'         => ['enabled' => false, 'start' => '', 'end' => '', 'weekdays' => []],
            'customClass'      => '',
        ];

        $wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
            $table,
            [
                'title'          => 'Sample Floating Menu',
                'status'         => 'publish',
                'config'         => wp_json_encode($config),
                'config_version' => 1,
                'created_at'     => current_time('mysql'),
                'updated_at'     => current_time('mysql'),
            ],
            ['%s', '%s', '%s', '%d', '%s', '%s']
        );
    }
}
