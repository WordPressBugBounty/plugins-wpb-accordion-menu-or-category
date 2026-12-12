<?php

if (! defined('ABSPATH')) {
	exit;
}

// Template file: included from inside wpbean_me_get_template(), so these variables are function-scoped, not globals.
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound

$textdomain = 'wpb-accordion-menu-or-category';
$config     = isset($config) ? $config : array();

// Config values
$save_expanded          = (bool) ($config['saveExpanded'] ?? false);
$accordion_duration     = (int) ($config['accordionDuration'] ?? 400);
$hover_trigger          = (bool) ($config['hoverTrigger'] ?? false);
$hover_trigger_delay    = (int) ($config['hoverTriggerDelay'] ?? 300);
$css_class              = $config['cssClass'] ?? '';
$expand_all             = (bool) ($config['expandAll'] ?? false);
$esc_close              = (bool) ($config['escClose'] ?? false);
$keyboard_a11y          = (bool) ($config['keyboardAccessibility'] ?? false);
$hierarchical_post_type = $config['postsPostType'] ?? '';
$exclude                = $config['postsExclude'] ?? '';
$include                = $config['postsInclude'] ?? '';
$child_of               = $config['postsChildOf'] ?? '';
$only_active_child      = (bool) ($config['postsOnlyActiveChild'] ?? false);
$depth                  = (int) ($config['postsDepth'] ?? 0);
$orderby                = $config['postsOrderby'] ?? '';

$skin = wpbean_me_resolve_skin($config, $shortcode_skin ?? '');

$container_classes = array(
	'wpbean_me_accordion_shortcode_' . esc_attr($id),
	'wpbean_me_fire_accordion',
	'wpb_the_hierarchical_posts_accordion',
	'wpbean_me_hierarchical_post_type_' . esc_attr($hierarchical_post_type),
	'wpb_category_n_menu_accordion',
	'wpbean_me_theme_' . esc_attr($skin),
);

if ($css_class) {
	$container_classes[] = $css_class;
}

?>
<div class="<?php echo esc_attr(implode(' ', $container_classes)); ?>">
	<ul class="wpb_category_n_menu_accordion_list">
		<?php
		$exclude_ids = is_array($exclude) ? implode(', ', $exclude) : $exclude;
		$include_ids = is_array($include) ? implode(', ', $include) : $include;

		$page_args = array(
			'echo'        => 1,
			'title_li'    => '',
			'exclude'     => $exclude_ids,
			'include'     => $include_ids,
			'depth'       => $depth,
			'sort_column' => $orderby,
			'child_of'    => $child_of,
			'post_type'   => $hierarchical_post_type,
			'walker'      => new WPBean_ME_PostsWalker(),
		);

		if ($only_active_child && is_singular($hierarchical_post_type)) {
			$page_args['child_of'] = get_the_ID();
		}

		wp_list_pages(apply_filters('wpb_wcma_wp_list_pages_args', $page_args));
		?>
	</ul>
</div>
<?php
wpbean_me_accordion_edit_link(isset($canonical_id) ? (int) $canonical_id : (int) $id, $textdomain);
