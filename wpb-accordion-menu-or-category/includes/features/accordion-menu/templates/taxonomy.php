<?php

if (! defined('ABSPATH')) {
	exit;
}

// Template file: included from inside wpbean_me_get_template(), so these variables are function-scoped, not globals.
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound

$textdomain = 'wpb-accordion-menu-or-category';
$config     = isset($config) ? $config : array();

// Config values
$taxonomy                     = $config['taxonomy'] ?? 'category';
$collapse_previous            = (bool) ($config['collapsePrevious'] ?? false);
$save_expanded                = (bool) ($config['saveExpanded'] ?? false);
$accordion_duration           = (int) ($config['accordionDuration'] ?? 400);
$hover_trigger                = (bool) ($config['hoverTrigger'] ?? false);
$hover_trigger_delay          = (int) ($config['hoverTriggerDelay'] ?? 300);
$css_class                    = $config['cssClass'] ?? '';
$expand_all                   = (bool) ($config['expandAll'] ?? false);
$esc_close                    = (bool) ($config['escClose'] ?? false);
$child_of                     = $config['taxChildOf'] ?? '';
$only_active_child            = (bool) ($config['taxOnlyActiveChild'] ?? false);
$only_current_post_categories = (bool) ($config['taxOnlyCurrentPostCategories'] ?? false);
$show_active_parents          = (bool) ($config['taxShowActiveParents'] ?? false);
$show_active_siblings         = (bool) ($config['taxShowActiveSiblings'] ?? false);
$show_active_parents_back_icon = (bool) ($config['taxShowActiveParentsBackIcon'] ?? false);
$tax_orderby                  = $config['taxOrderby'] ?? '';
$tax_order                    = $config['taxOrder'] ?? '';
$tax_show_count               = (bool) ($config['taxShowCount'] ?? false);
$tax_hide_empty               = (bool) ($config['taxHideEmpty'] ?? false);
$tax_show_included_childs     = (bool) ($config['taxShowIncludedChilds'] ?? false);
$tax_exclude                  = $config['taxExclude'] ?? '';
$tax_include                  = $config['taxInclude'] ?? '';
$tax_hierarchical             = (bool) ($config['taxHierarchical'] ?? false);
$tax_number                   = (int) ($config['taxNumber'] ?? 0);
$tax_depth                    = (int) ($config['taxDepth'] ?? 0);
$tax_show_icon                = (bool) ($config['taxShowIcon'] ?? false);
$show_posts                   = (bool) ($config['taxShowPosts'] ?? false);
$keyboard_a11y                = (bool) ($config['keyboardAccessibility'] ?? false);

// Show-posts sub-options (flattened in new config, were serialised array in old)
$tax_post_type            = $config['taxPostType'] ?? '';
$tax_numberposts          = (int) ($config['taxNumberposts'] ?? 0);
$tax_post_orderby         = $config['taxPostOrderby'] ?? '';
$tax_post_order           = $config['taxPostOrder'] ?? '';
$only_top_cats_with_posts = (bool) ($config['taxOnlyTopCatsWithPosts'] ?? false);
$show_wc_price            = (bool) ($config['taxShowWcPrice'] ?? false);

// Include child terms when parent is included
if ($tax_show_included_childs && ! empty($tax_include)) {
	$tax_include = wpbean_me_get_child_categories($tax_include, $taxonomy);
}

// Global settings
$current_cats_at_top = wpbean_me_get_option('current_cats_at_top');

$cat_icon_type       = wpbean_me_get_categories_icon_type();
$show_desc_for_title = wpbean_me_get_option('cat_desc_for_title_attr');

$skin = wpbean_me_resolve_skin($config, $shortcode_skin ?? '');

if ($expand_all || $keyboard_a11y) {
	$collapse_previous = false;
}

$container_classes = array(
	'wpbean_me_accordion_shortcode_' . esc_attr($id),
	'wpbean_me_fire_accordion',
	'wpb_the_category_accordion',
	'wpb_category_n_menu_accordion',
	'wpbean_me_theme_' . esc_attr($skin),
	'wpbean_me_show_posts_' . esc_attr($show_posts ? 'yes' : 'no'),
	'wpbean_me_taxonomy_' . esc_attr($taxonomy),
	'wpbean_me_icon_type_' . esc_attr($cat_icon_type),
);

if ($show_active_parents_back_icon) {
	$container_classes[] = 'wpbean_me_show_active_parents_back_icon_on';
}
if ($tax_post_type) {
	$container_classes[] = 'wpbean_me_tax_post_type_' . esc_attr($tax_post_type);
}
if ($css_class) {
	$container_classes[] = $css_class;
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
			array('orderby' => 'parent', 'order' => 'DESC')
		)
	);

	if ($terms) {
		$main_term = null;
		if (class_exists('WPSEO_Primary_Term')) {
			$primary_term    = new WPSEO_Primary_Term($taxonomy, $post->ID);
			$primary_term_id = $primary_term->get_primary_term();
			if ($primary_term_id && ! is_wp_error($primary_term_id)) {
				foreach ($terms as $term) {
					if ($term->term_id === $primary_term_id) {
						$main_term = $term;
						break;
					}
				}
			}
		}
		if (! $main_term) {
			$main_term = apply_filters('woocommerce_product_categories_widget_main_term', $terms[0], $terms);
		}
		$current_cat   = $main_term;
		$cat_ancestors = get_ancestors($main_term->term_id, 'product_cat');
	}
}

$walker = new WPBean_ME_CategoryWalker(array(
	'show_posts'               => $show_posts ? 'yes' : 'no',
	'show_wc_price'            => $show_wc_price ? 'yes' : 'no',
	'post_type'                => $tax_post_type,
	'taxonomy'                 => $taxonomy,
	'numberposts'              => $tax_numberposts,
	'only_top_cats_with_posts' => $only_top_cats_with_posts ? 'yes' : 'no',
	'post_order'               => $tax_post_order,
	'post_orderby'             => $tax_post_orderby,
	'only_active_child'        => $only_active_child,
));

$args = apply_filters(
	'wpb_wcma_wp_list_categories_args',
	array(
		'child_of'                   => $child_of,
		'show_option_all'            => '',
		'orderby'                    => $tax_orderby,
		'order'                      => $tax_order,
		'style'                      => 'list',
		'show_count'                 => $tax_show_count ? 1 : 0,
		'hide_empty'                 => $tax_hide_empty ? 1 : 0,
		'exclude'                    => $tax_exclude,
		'exclude_tree'               => '',
		'include'                    => $tax_include,
		'hierarchical'               => $tax_hierarchical ? 1 : 0,
		'title_li'                   => '',
		'number'                     => $tax_number ?: null,
		'echo'                       => false,
		'depth'                      => $tax_depth,
		'taxonomy'                   => $taxonomy,
		'accordion_theme'            => $skin,
		'use_desc_for_title'         => $show_desc_for_title ? $show_desc_for_title : 0,
		'show_cat_icon'              => $tax_show_icon ? 'yes' : 'no',
		'current_category'           => $current_cat ? $current_cat->term_id : '',
		'current_category_ancestors' => $cat_ancestors ?: '',
		'parent'                     => $only_top_cats_with_posts ? 0 : '',
		'shortcode_id'               => esc_attr($id),
		'walker'                     => $walker,
	)
);

// Show only child categories of the active category
$current_cat_object = get_queried_object();
$active_child       = false;
$current_term       = null;
$current_parent     = 0;

if ($only_active_child) {
	if (is_singular() && $taxonomy && $only_current_post_categories) {
		$post_terms = get_the_terms(get_the_ID(), $taxonomy);
		if (! empty($post_terms) && ! is_wp_error($post_terms)) {
			$current_term   = $post_terms[0];
			$current_parent = $current_term->parent;
			$active_child   = true;
		}
	} elseif (
		$current_cat_object
		&& property_exists($current_cat_object, 'taxonomy')
		&& $current_cat_object->taxonomy === $taxonomy
	) {
		$current_term   = $current_cat_object;
		$current_parent = $current_term->parent;
		$active_child   = true;
	}
}

$parents_html = '';

if ($active_child && $current_term) {
	$args['child_of'] = $show_active_siblings ? $current_parent : $current_term->term_id;
	if ($show_active_parents) {
		$parents_html = wpbean_me_get_term_parents_list(
			$current_term->term_id,
			$taxonomy,
			array(
				'shortcode_id' => $id,
				'separator'    => '',
				'inclusive'    => ! $show_active_siblings,
				'back_icon'    => $show_active_parents_back_icon,
			)
		);
	}
}

$html = wp_list_categories(apply_filters('wpb_wcma_wp_list_categories_args', $args));

if ($current_cats_at_top === '1') {
	$html = $walker->move_current_tree_to_top($html);
}

$html = $parents_html . $html;
?>
<div class="<?php echo esc_attr(implode(' ', $container_classes)); ?>">
	<ul class="wpb_category_n_menu_accordion_list">
		<?php echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped 
		?>
	</ul>
</div>
<?php
wpbean_me_accordion_edit_link(isset($canonical_id) ? (int) $canonical_id : (int) $id, $textdomain);
