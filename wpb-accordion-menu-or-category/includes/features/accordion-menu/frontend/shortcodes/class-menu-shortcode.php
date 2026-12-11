<?php

if (! defined('ABSPATH')) {
	exit;
}

/**
 * Shortcode handler class
 */
class WPBean_ME_Menu_ShortCode
{

	/**
	 * Initializes the class
	 */
	function __construct()
	{
		add_shortcode('wpb_menu_accordion', array($this, 'render_shortcode'));
	}

	/**
	 * Enqueue Shortcode Required Scripts
	 *
	 * @return void
	 */
	public function enqueue_scripts()
	{
		wp_enqueue_script('wpbean_me_accordion_script');

		// Icon fonts: enqueued per rendered icon class by the walkers
		// (wpbean_me_enqueue_icon_font_for_class()).
		if (wpbean_me_get_option('wpbean_me_load_style', '1') == '1') {
			wp_enqueue_style('wpbean_me_accordion_style');
		}
	}

	/**
	 * Shortcode handler class
	 *
	 * @param  array  $atts
	 * @param  string $content
	 *
	 * @return string
	 */
	public function render_shortcode($atts)
	{
		$this->enqueue_scripts();

		$shortcode_atts = shortcode_atts(
			array(
				'theme_location' => '', // menu theme location
				'menu'           => '', // (optional) The menu that is desired; accepts (matching in order) id, slug, name
				'accordion'      => 'yes', // Close previously opened accordion
				'depth'          => 0,
				'xclass'         => '', // Extra Class
				'jc_submenu'     => 'no', // Add support of JC Submenu
				'theme'          => 'dark',
			),
			$atts
		);

		$theme_location = $shortcode_atts['theme_location'];
		$menu           = $shortcode_atts['menu'];
		$accordion      = $shortcode_atts['accordion'];
		$depth          = $shortcode_atts['depth'];
		$xclass         = $shortcode_atts['xclass'];
		$jc_submenu     = $shortcode_atts['jc_submenu'];
		$theme          = $shortcode_atts['theme'];

		$menu_parent_open    = wpbean_me_get_option('menu_parent_open');
		$all_level_menu_open = wpbean_me_get_option('all_level_menu_open');
		$current_menu_open   = wpbean_me_get_option('current_menu_open');

		if (! isset($theme)) {
			$theme = 'dark';
		}
		// Read-only skin preview switch (?skin=...): only picks a CSS class, escaped on output, changes no data.
		$theme = isset($_GET['skin']) ? sanitize_text_field(wp_unslash($_GET['skin'])) : $theme; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		$container_classes = array(
			'wpbean_me_fire_accordion',
			'wpb_the_menu_accordion',
			'wpb_category_n_menu_accordion',
			'wpbean_me_theme_' . esc_attr($theme),
			'wpb_wcma_manu_parent_open_' . esc_attr($menu_parent_open && $menu_parent_open == '1' ? 'on' : 'off'),
			'wpb_wcma_all_level_manu_open_' . esc_attr($all_level_menu_open && $all_level_menu_open == '1' ? 'on' : 'off'),
			'wpbean_me_current_menu_open_' . esc_attr($current_menu_open && $current_menu_open == '1' ? 'on' : 'off'),
			'wpbean_me_jc_submenu_' . esc_attr($jc_submenu),
		);

		if ($xclass) {
			$container_classes[] = $xclass;
		}

		$wpbm_config = array(
			'accordion'     => $accordion === 'yes',
			'save'          => false,
			'closeOnEsc'    => false,
			'duration'      => 400,
			'hoverTrigger'  => false,
			'triggerDelay'  => 300,
			'indicatorIcon' => wpbean_me_get_indicator_icon_html('chevron'),
			'clickEffect'   => '1' === wpbean_me_get_option('wpbean_me_click_effect'),
		);
		$config_attr = wp_json_encode($wpbm_config, JSON_HEX_QUOT | JSON_HEX_APOS);

		ob_start();
?>
		<div class="wpbean_me_accordion_wrapper wpbean_me_accordion_indicator_position_right wpbean_me_depth_spacing_no wpbean_me_accordion_wrapper_theme_<?php echo esc_attr($theme); ?>" data-wpbm-config="<?php echo esc_attr($config_attr); ?>">
			<div class="wpbean_me_accordion_inner">
				<div class="<?php echo esc_attr(implode(' ', $container_classes)); ?>">
					<?php
					$default_options = array(
						'theme_location'  => $theme_location,
						'menu'            => $menu,
						'container'       => '',
						'container_class' => '',
						'container_id'    => '',
						'menu_class'      => 'wpb_category_n_menu_accordion_list',
						'menu_id'         => '',
						'echo'            => true,
						'before'          => '',
						'after'           => '',
						'link_before'     => '',
						'link_after'      => '',
						'items_wrap'      => '<ul id="%1$s" class="%2$s">%3$s</ul>',
						'depth'           => intval($depth),
						'walker'          => new WPBean_ME_NavWalker(),
					);

					if ($jc_submenu == 'yes') {
						$default_options['walker'] = '';
					}

					$options = apply_filters('wpb_wcma_wp_nav_menu_args', $default_options);

					wp_nav_menu($options);
					?>
				</div>
			</div>
		</div>
<?php
		return ob_get_clean();
	}
}
