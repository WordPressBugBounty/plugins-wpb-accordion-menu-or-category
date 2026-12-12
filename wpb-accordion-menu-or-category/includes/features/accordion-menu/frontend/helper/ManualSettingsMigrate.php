<?php

if (! defined('ABSPATH')) {
	exit;
}

class WPBean_ME_ManualSettingsMigrate
{

	/**
	 * Class constructor
	 */
	public function __construct()
	{
		add_action('admin_notices', array($this, 'database_update_admin_notice'));
		add_action('init', array($this, 'init_manual_database_update'));
	}

	public function database_update_admin_notice()
	{
		$settings_migrated = get_option('wpb_wmca_pro_settings_migrated');

		if ($settings_migrated == '1') {
			return false;
		}
		$update_url = wp_nonce_url(
			add_query_arg('do_wpb_wmca_pro_settings_migration', 'true', admin_url('admin.php?page=wpb-accordion-settings')),
			'wpb_wmca_pro_settings_migration',
			'wpb_wmca_pro_settings_migration_nonce'
		);
?>
		<div class="notice notice-warning is-dismissible">
			<p>
				<strong><?php esc_html_e('WPB Accordion database update required', 'wpb-accordion-menu-or-category'); ?></strong>
			</p>
			<p>
				<?php esc_html_e('WPB Accordion has been updated! To keep things running smoothly, we have to update your database to the newest version.', 'wpb-accordion-menu-or-category'); ?>
			</p>
			<p class="submit">
				<a href="<?php echo esc_url($update_url); ?>" class="button button-primary">
					<?php esc_html_e('Update WPB Accordion Database', 'wpb-accordion-menu-or-category'); ?>
				</a>
			</p>
		</div>
<?php
	}

	public function init_manual_database_update()
	{
		if (! empty($_REQUEST['do_wpb_wmca_pro_settings_migration'])) {
			check_admin_referer('wpb_wmca_pro_settings_migration', 'wpb_wmca_pro_settings_migration_nonce');

			new WPBean_ME_SettingsMigrate();

			$redirect_url = add_query_arg('done_wpb_wmca_pro_settings_migration', 'true', admin_url('admin.php?page=wpb-accordion-settings'));

			wp_safe_redirect($redirect_url);
			exit;
		}
	}
}
