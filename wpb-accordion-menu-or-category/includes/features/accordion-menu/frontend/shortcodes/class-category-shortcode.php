<?php

if (! defined('ABSPATH')) {
	exit;
}

/**
 * Shortcode handler class
 */
class WPBean_ME_Category_ShortCode
{

	/**
	 * Initializes the class
	 */
	function __construct()
	{
		add_shortcode('wpb_category_accordion', array($this, 'render_shortcode'));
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
				'taxonomy'                 => 'category',
				'orderby'                  => 'name',
				'order'                    => 'ASC',
				'show_count'               => 'no', // yes
				'hide_empty'               => 'yes', // no
				'exclude'                  => '', // excludes the category with the ID
				'include'                  => '', // include the category with the ID
				'hierarchical'             => 'no', // If disabled, all the items will be shown in the first level.
				'number'                   => 0, // Sets the number of Categories to display. This causes the SQL LIMIT value to be defined. Default to no LIMIT.
				'depth'                    => 0, // This parameter controls how many levels in the hierarchy of Categories are to be included in the list of Categories.
				'accordion'                => 'yes', // Close previously opened accordion
				'xclass'                   => '',  // Extra Class
				'theme'                    => 'dark',
				'show_icon'                => 'yes',
				'only_child'               => 'no',
				'only_top_cats_with_posts' => 'no',
				'show_posts'               => 'no',
				'post_type'                => 'post',
				'numberposts'              => 3,
				'child_of'                 => '',
				'post_order'               => 'DESC',
				'post_orderby'             => 'date',
			),
			$atts
		);

		$taxonomy                 = $shortcode_atts['taxonomy'];
		$orderby                  = $shortcode_atts['orderby'];
		$order                    = $shortcode_atts['order'];
		$show_count               = $shortcode_atts['show_count'];
		$hide_empty               = $shortcode_atts['hide_empty'];
		$exclude                  = $shortcode_atts['exclude'];
		$include                  = $shortcode_atts['include'];
		$hierarchical             = $shortcode_atts['hierarchical'];
		$number                   = $shortcode_atts['number'];
		$depth                    = $shortcode_atts['depth'];
		$accordion                = $shortcode_atts['accordion'];
		$xclass                   = $shortcode_atts['xclass'];
		$theme                    = $shortcode_atts['theme'];
		$show_icon                = $shortcode_atts['show_icon'];
		$only_child               = $shortcode_atts['only_child'];
		$only_top_cats_with_posts = $shortcode_atts['only_top_cats_with_posts'];
		$show_posts               = $shortcode_atts['show_posts'];
		$post_type                = $shortcode_atts['post_type'];
		$numberposts              = $shortcode_atts['numberposts'];
		$child_of                 = $shortcode_atts['child_of'];
		$post_order               = $shortcode_atts['post_order'];
		$post_orderby             = $shortcode_atts['post_orderby'];

		$cat_parent_open     = wpbean_me_get_option('cat_parent_open');
		$all_cats_open       = wpbean_me_get_option('all_cats_open');
		$current_cat_open    = wpbean_me_get_option('current_cat_open');
		$cat_icon_type       = wpbean_me_get_categories_icon_type();
		$show_desc_for_title = wpbean_me_get_option('cat_desc_for_title_attr');

		if (! isset($theme)) {
			$theme = 'dark';
		}
		// Read-only skin preview switch (?skin=...): only picks a CSS class, escaped on output, changes no data.
		$theme = isset($_GET['skin']) ? sanitize_text_field(wp_unslash($_GET['skin'])) : $theme; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		$container_classes = array(
			'wpbean_me_fire_accordion',
			'wpb_the_category_accordion',
			'wpb_category_n_menu_accordion',
			'wpbean_me_theme_' . esc_attr($theme),
			'wpb_wcma_cat_parent_open_' . esc_attr($cat_parent_open && $cat_parent_open == '1' ? 'on' : 'off'),
			'wpb_wcma_all_cats_open_' . esc_attr($all_cats_open && $all_cats_open == '1' ? 'on' : 'off'),
			'wpbean_me_current_cat_open_' . esc_attr($current_cat_open && $current_cat_open == '1' ? 'on' : 'off'),
			'wpbean_me_show_posts_' . esc_attr($show_posts),
			'wpbean_me_post_type_' . esc_attr($post_type),
			'wpbean_me_taxonomy_' . esc_attr($taxonomy),
			'wpbean_me_icon_type_' . esc_attr($cat_icon_type),
		);

		if ($xclass) {
			$container_classes[] = $xclass;
		}

		$current_cat   = '';
		$cat_ancestors = array();

		global $post;

		if (is_singular('product') && function_exists('wc_get_product_terms')) {

			$terms = wc_get_product_terms(
				$post->ID,
				$taxonomy,
				apply_filters(
					'woocommerce_product_categories_widget_product_terms_args',
					array(
						'orderby' => 'parent',
						'order'   => 'DESC',
					)
				)
			);

			if ($terms) {
				$main_term     = apply_filters('woocommerce_product_categories_widget_main_term', $terms[0], $terms);
				$current_cat   = $main_term;
				$cat_ancestors = get_ancestors($main_term->term_id, 'product_cat');
			}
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
					<ul class="wpb_category_n_menu_accordion_list">
						<?php

						$walker_args = array(
							'show_posts'               => $show_posts,
							'post_type'                => $post_type,
							'taxonomy'                 => $taxonomy,
							'numberposts'              => $numberposts,
							'only_top_cats_with_posts' => $only_top_cats_with_posts,
							'post_order'               => $post_order,
							'post_orderby'             => $post_orderby,
						);

						$args = apply_filters(
							'wpb_wcma_wp_list_categories_args',
							array(
								'child_of'           => $child_of,
								'show_option_all'    => '',
								'orderby'            => $orderby,
								'order'              => $order,
								'style'              => 'list',
								'show_count'         => ($show_count == 'yes' ? 1 : 0),
								'hide_empty'         => ($hide_empty == 'yes' ? 1 : 0),
								'exclude'            => $exclude,
								'exclude_tree'       => '',
								'include'            => $include,
								'hierarchical'       => (($hierarchical == 'no' || $hierarchical == '') ? 1 : 0),
								'title_li'           => '',
								'number'             => ($number == 0 ? null : $number),
								'echo'               => 1,
								'depth'              => intval($depth),
								'taxonomy'           => $taxonomy,
								'accordion_theme'    => $theme,
								'use_desc_for_title' => ($show_desc_for_title == 'on' ? 1 : 0),
								'show_cat_icon'      => $show_icon,
								'current_category'   => ($current_cat ? $current_cat->term_id : ''),
								'current_category_ancestors' => ($cat_ancestors ? $cat_ancestors : ''),
								'parent'             => ($only_top_cats_with_posts == 'yes' ? 0 : ''),
								'walker'             => new WPBean_ME_CategoryWalker($walker_args),
							)
						);

						/* Show only child categories of active category */

						if ($only_child == 'yes' && is_tax($taxonomy)) {

							$current_cat_object = get_queried_object();

							if ($current_cat_object) {
								$current_cat_id   = $current_cat_object->term_id;
								$args['child_of'] = $current_cat_id;
							}
						}

						wp_list_categories($args);
						?>
					</ul>
				</div>
			</div>
		</div>

<?php
		return ob_get_clean();
	}
}
