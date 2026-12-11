<?php

if (! defined('ABSPATH')) {
    exit;
}

/**
 * Bulk Custom Links — entirely free, no Pro tier, no admin page of its own.
 * Adds a "Bulk Custom Links" box to Appearance > Menus that turns a
 * multi-line list (one `Label | URL` per line) into custom menu items in
 * one click. See admin/class-bulk-custom-links-meta-box.php.
 */
class WPBean_ME_Bulk_Custom_Links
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
        include_once WPBean_ME_PATH . '/includes/features/bulk-custom-links/admin/class-bulk-custom-links-meta-box.php';
    }

    private function classes_initializer()
    {
        new WPBean_ME_Bulk_Custom_Links_Meta_Box();
    }
}
