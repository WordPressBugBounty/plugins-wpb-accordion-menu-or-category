<?php

if (! defined('ABSPATH')) {
	exit;
}

class WPBean_ME_SettingsMigrate
{

	/**
	 * Class constructor
	 */
	public function __construct()
	{
		$settings_migrated = get_option('wpb_wmca_pro_settings_migrated');
		$new_settings      = get_option('wpb_accordion_menu_pro_');

		// Old Settings
		$license_key                 = wpbean_me_get_option_wedevs_api('WPBean_ME_license_key', 'wpb-wamc-license');
		$icon_support_taxonomies     = wpbean_me_get_option_wedevs_api('wpb_wcma_icon_support_taxonomies', 'category_accordion');
		$cat_parent_open             = wpbean_me_get_option_wedevs_api('wpb_wmca_cat_parent_open', 'category_accordion');
		$current_cat_open            = wpbean_me_get_option_wedevs_api('wpb_wmca_current_cat_open', 'category_accordion');
		$open_accordion_on_cat_click = wpbean_me_get_option_wedevs_api('wpb_wmca_open_accordion_on_cat_click', 'category_accordion');
		$show_desc_for_title         = wpbean_me_get_option_wedevs_api('wpb_wmca_show_desc_for_title', 'category_accordion');
		$menu_icon_support           = wpbean_me_get_option_wedevs_api('wpb_wmca_menu_icon_support', 'menu_accordion');
		$menu_parent_open            = wpbean_me_get_option_wedevs_api('wpb_wmca_menu_parent_open', 'menu_accordion');
		$current_menu_open           = wpbean_me_get_option_wedevs_api('wpb_wmca_current_menu_open', 'menu_accordion');
		$accordion_on_menu_click     = wpbean_me_get_option_wedevs_api('wpb_wmca_open_accordion_on_menu_click', 'menu_accordion');
		$sub_menu_indicator_icon     = wpbean_me_get_option_wedevs_api('wpb_wmca_sub_menu_indicator_icon', 'other_settings');
		$indicator_open_rotate       = wpbean_me_get_option_wedevs_api('wpb_wmca_indicator_open_rotate', 'other_settings');
		$load_font_awesome           = wpbean_me_get_option_wedevs_api('wpb_wmca_load_font_awesome', 'other_settings');
		$load_themify_icons          = wpbean_me_get_option_wedevs_api('wpb_wmca_load_themify_icons', 'other_settings');

		$fields = array(
			array(
				'old_value'      => ($icon_support_taxonomies && ! empty($icon_support_taxonomies) ? array_keys($icon_support_taxonomies) : null),
				'new_field_name' => 'icon_supported_taxonomies',
			),
			array(
				'old_value'      => wpbean_me_get_option_wedevs_api('wpb_wmca_cat_icon_type', 'category_accordion'),
				'new_field_name' => 'cat_icon_type',
			),
			array(
				'old_value'      => ($cat_parent_open && $cat_parent_open == 'on' ? true : false),
				'new_field_name' => 'cat_parent_open',
			),
			array(
				'old_value'      => ($current_cat_open && $current_cat_open == 'on' ? true : false),
				'new_field_name' => 'current_cat_open',
			),
			array(
				'old_value'      => ($open_accordion_on_cat_click && $open_accordion_on_cat_click == 'on' ? 'cat' : 'icon'),
				'new_field_name' => 'cat_expand_method',
			),
			array(
				'old_value'      => ($show_desc_for_title && $show_desc_for_title == 'on' ? true : false),
				'new_field_name' => 'cat_desc_for_title_attr',
			),
			array(
				'old_value'      => ($menu_icon_support && $menu_icon_support == 'on' ? true : false),
				'new_field_name' => 'menu_icon_support',
			),
			array(
				'old_value'      => ($menu_parent_open && $menu_parent_open == 'on' ? true : false),
				'new_field_name' => 'menu_parent_open',
			),
			array(
				'old_value'      => ($current_menu_open && $current_menu_open == 'on' ? true : false),
				'new_field_name' => 'current_menu_open',
			),
			array(
				'old_value'      => ($accordion_on_menu_click && $accordion_on_menu_click == 'on' ? 'menu' : 'icon'),
				'new_field_name' => 'menu_expand_method',
			),
			array(
				'old_value'      => ($sub_menu_indicator_icon ? $sub_menu_indicator_icon : 'fas fa-plus'),
				'new_field_name' => 'wpb_wmca_sub_menu_indicator_icon',
			),
			array(
				'old_value'      => ($indicator_open_rotate ? $indicator_open_rotate : '45'),
				'new_field_name' => 'wpb_wmca_indicator_open_rotate',
			),
			array(
				'old_value'      => ($load_font_awesome && $load_font_awesome == 'on' ? true : false),
				'new_field_name' => 'wpb_wmca_load_font_awesome',
			),
			array(
				'old_value'      => ($load_themify_icons && $load_themify_icons == 'on' ? true : false),
				'new_field_name' => 'wpb_wmca_load_themify_icons',
			),
		);

		if (! $settings_migrated) {

			foreach ($fields as $field) {
				if ($field['old_value'] && ! empty($field['old_value'])) {
					$new_settings[$field['new_field_name']] = $field['old_value'];
				}
			}

			update_option('wpb_accordion_menu_pro_', $new_settings);
			if ($license_key && ! empty($license_key)) {
				update_option('WPBean_ME_license_key', $license_key);
			}
			update_option('wpb_wmca_pro_settings_migrated', true);

			delete_option('category_accordion');
			delete_option('menu_accordion');
			delete_option('WPBean_ME_style_settings');
			delete_option('other_settings');
			delete_option('wpb-wamc-license');
		}

		// Term icons migrate from options to term meta

		foreach (wp_load_alloptions() as $option => $value) {

			if (strpos($option, 'taxonomy_') !== false) {

				$the_tarms_array = explode('taxonomy_', $option);
				if (! empty($the_tarms_array) && array_key_exists(1, $the_tarms_array)) {

					$wpb_wcma_term_meta = get_option("taxonomy_$the_tarms_array[1]");

					if (! empty($wpb_wcma_term_meta) && array_key_exists('wpb_wcma_cat_icons', $wpb_wcma_term_meta)) {

						if ($wpb_wcma_term_meta['wpb_wcma_cat_icons'] != '') {
							update_term_meta($the_tarms_array[1], 'wpb_wcma_cat_icons', $wpb_wcma_term_meta['wpb_wcma_cat_icons']);
						}
					}
					if (is_numeric($the_tarms_array[1])) {
						delete_option($option);
					}
				}
			}
		}
	}
}
