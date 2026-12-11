<?php
defined('ABSPATH') || exit;

class WPBean_ME_Accordions_Migrator
{

    public static function init()
    {
        add_action('init', [__CLASS__, 'maybe_upgrade']);
    }

    public static function maybe_upgrade()
    {

        $installed = get_option('WPBean_ME_DB_VERSION', '0');

        if (version_compare($installed, WPBean_ME_DB_VERSION, '<')) {
            WPBean_ME_Accordions_Schema::install();
            WPBean_ME_Accordions_Schema::seed_sample_accordion();
            WPBean_ME_Accordions_Repository::flush_all_caches();
        }

        // CPT → DB data migration is booted from WPBean_ME_Accordion_Menu::classes_initializer()
        // and runs at init:20, right after this (see WPBean_ME_CPT_Migration::init()).
    }
}
