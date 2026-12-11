<?php
defined('ABSPATH') || exit;

class WPBean_ME_Conditional_Menus_Migrator
{

    public static function init()
    {
        add_action('init', [__CLASS__, 'maybe_upgrade']);
    }

    public static function maybe_upgrade()
    {

        $installed = get_option('WPBean_ME_CONDITIONAL_MENUS_DB_VERSION', '0');

        if (version_compare($installed, WPBean_ME_CONDITIONAL_MENUS_DB_VERSION, '<')) {
            WPBean_ME_Conditional_Menus_Schema::install();
            WPBean_ME_Conditional_Menus_Repository::flush_all_caches();
        }
    }
}
