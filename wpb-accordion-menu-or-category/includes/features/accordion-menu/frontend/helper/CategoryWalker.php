<?php

if (! defined('ABSPATH')) {
	exit;
}

/**
 * WPB WMCA Category Walker
 */


class WPBean_ME_CategoryWalker extends Walker_Category
{

	/**
	 * True only while this walker's own start_el() is applying the
	 * 'list_cats' filter below. Lets WPBean_ME_Categories_Icon_Auto_Render
	 * tell this walker's output apart from every other wp_list_categories()
	 * call on the site — this walker already builds $wpb_wmca_cat_icon
	 * itself, so Automatic mode must not inject a second icon into it.
	 */
	public static $rendering = false;

	private $walker_args;

	public function __construct($walker_args = array())
	{
		$this->walker_args = $walker_args;
	}

	/**
	 * Return the topmost ancestor term_id for the current context (product_cat by default).
	 */
	protected function get_current_block_root_id()
	{
		$taxonomy = ! empty($this->walker_args['taxonomy']) ? $this->walker_args['taxonomy'] : 'product_cat';

		// 1) If we're on a taxonomy archive, use that term.
		if (is_tax($taxonomy)) {
			$term = get_queried_object();
		}
		// 2) If on a singular post/product, get its first term for the taxonomy.
		elseif (is_singular()) {
			$terms = wp_get_post_terms(get_the_ID(), $taxonomy);
			$term  = (! empty($terms) && ! is_wp_error($terms)) ? reset($terms) : null;
		}
		// 3) If walker args include a current_category, use that.
		elseif (! empty($this->walker_args['current_category'])) {
			$current = (array) $this->walker_args['current_category'];
			$term    = get_term(reset($current), $taxonomy);
		} else {
			$term = null;
		}

		if (! $term || is_wp_error($term)) {
			return 0;
		}

		// climb to the topmost ancestor
		while (! empty($term->parent)) {
			$parent = get_term($term->parent, $taxonomy);
			if (! $parent || is_wp_error($parent)) {
				break;
			}
			$term = $parent;
		}

		return (int) $term->term_id;
	}

	/**
	 * Given the HTML returned by wp_list_categories (li items), find the <li data-termid="$root"> block
	 * (it will include any nested <ul>/<li> children) and move that whole block to the beginning.
	 *
	 * Usage: $html = $walker->move_current_tree_to_top( $html );
	 */
	public function move_current_tree_to_top($html)
	{
		$root_id = $this->get_current_block_root_id();
		if (! $root_id) {
			return $html;
		}

		// Use DOMDocument for robust HTML manipulations (better than regex for nested lists).
		libxml_use_internal_errors(true);
		$doc = new DOMDocument();

		// Wrap in a container so we can parse fragments reliably
		$wrap = '<div id="wpb-wmca-wrap">' . $html . '</div>';
		// loadHTML expects a full document — provide an encoding declaration to avoid garbled utf-8.
		$doc->loadHTML('<?xml encoding="utf-8" ?>' . $wrap);

		$xpath = new DOMXPath($doc);
		// Find the li with matching data-termid attribute
		$nodes = $xpath->query("//li[@data-termid='" . intval($root_id) . "']");

		if ($nodes->length === 0) {
			// nothing to move
			return $html;
		}

		// We'll take the first occurrence
		$root_li = $nodes->item(0);
		$root_html = $doc->saveHTML($root_li);

		// Remove the original node
		$root_li->parentNode->removeChild($root_li);

		// Rebuild the inner HTML of the wrapper (remaining items)
		$container = $doc->getElementById('wpb-wmca-wrap');
		$rest_html = '';
		foreach ($container->childNodes as $child) {
			$rest_html .= $doc->saveHTML($child);
		}

		// Prepend the root block (parent + its full nested children) to the remaining HTML
		return $root_html . $rest_html;
	}


	/**
	 * Starts the list before the elements are added.
	 *
	 * Added for Flatsome theme issue fix
	 */
	public function start_lvl(&$output, $depth = 0, $args = array())
	{
		if ('list' != $args['style']) {
			return;
		}

		$indent  = str_repeat("\t", $depth);
		$output .= "$indent<ul class='wpb-wcma-children wpb-wcma-children-cats'>\n";
	}

	public function start_el(&$output, $category, $depth = 0, $args = array(), $id = 0)
	{

		/** This filter is documented in wp-includes/category-template.php */
		self::$rendering = true;
		$cat_name        = apply_filters(
			'list_cats',
			esc_attr($category->name),
			$category
		);
		self::$rendering = false;

		// Don't generate an element if the category name is empty.
		if (! $cat_name) {
			return;
		}

		$cat_name           = '<span class="wpb-wmca-cat-name">' . $cat_name . '</span>';
		$wpb_wmca_cat_count = '';
		$wpb_wmca_cat_icon  = '';
		$show_cat_icon      = (! empty($args) && array_key_exists('show_cat_icon', $args) ? $args['show_cat_icon'] : '');
		$accordion_theme    = (! empty($args) && array_key_exists('accordion_theme', $args) ? $args['accordion_theme'] : '');

		if ($accordion_theme == 'minimal') {
			$show_cat_icon = 'no';
		}

		// Each term independently resolves to a font or PNG/SVG icon. This
		// only depends on the Categories Icon feature (not Menu Icons) —
		// rendering already-saved term meta needs none of the shared
		// admin-side picker/SVG-editor machinery, just the term meta values
		// themselves; only the *editing* UI has the Menu Icons dependency.
		$item_icon_type = WPBean_ME_Feature_Registry::is_enabled('categories_icon')
			? wpbean_me_resolve_term_icon_type($category->term_id)
			: null;

		if ($show_cat_icon == 'yes' && 'font' === $item_icon_type) {
			$wpb_wcma_cat_icons = get_term_meta($category->term_id, 'wpb_wcma_cat_icons', true);
			if ($wpb_wcma_cat_icons && $wpb_wcma_cat_icons != '') {
				wpbean_me_enqueue_icon_font_for_class((string) $wpb_wcma_cat_icons);
				$wpb_wmca_cat_icon = '<i class="' . esc_attr($wpb_wcma_cat_icons) . '"></i>';
			}
		} elseif ($show_cat_icon == 'yes' && 'png' === $item_icon_type) {
			$product_cat_png_icon_id = absint(get_term_meta($category->term_id, 'product_cat_png_icon_id', true));
			if ($product_cat_png_icon_id) {
				$wpb_wmca_cat_icon = '<img src="' . esc_url(wp_get_attachment_thumb_url($product_cat_png_icon_id)) . '" height="24" width="24" class="wpb-wmca-cat-icon-img">';
			}
		}

		// Adding Post count
		if (! empty($args['show_count'])) {
			$wpb_wmca_cat_count = '<span class="wpb-wmca-cat-count"><span><span class="wpb-wmca-cat-count-before">&nbsp;&nbsp;(</span>' . esc_html(number_format_i18n($category->count)) . '<span class="wpb-wmca-cat-count-after">)</span></span></span>';
		}

		// If has cat child
		$cat_expand_method = wpbean_me_get_option('cat_expand_method', 'icon');

		if ($args['has_children'] == true && $cat_expand_method == 'cat') {
			$link = apply_filters('wpb_wmca_category_item_href_', '<a href="#" ', $category);
		} else {
			$link = '<a href="' . esc_url(get_term_link($category)) . '" ';
		}

		// Open category accordion click on entire category for post child items

		$walker_args = $this->walker_args;

		if ($walker_args['only_top_cats_with_posts'] == 'yes') {
			if (count(get_term_children($category->term_id, $walker_args['taxonomy'])) != 0) {
				$term_id = get_term_children($category->term_id, $walker_args['taxonomy']);
			} else {
				$term_id = $category->term_id;
			}
		} else {
			$term_id = $category->term_id;
		}

		$posts = get_posts(
			array(
				'numberposts' => $walker_args['numberposts'],
				'post_type'   => $walker_args['post_type'],
				'tax_query'   => array(
					array(
						'taxonomy'         => $walker_args['taxonomy'],
						'field'            => 'term_id',
						'terms'            => $term_id,
						'include_children' => false,
					),
				),
			)
		);

		$posts_list = '';
		global $post, $wp_query;
		$current_id = $wp_query->get_queried_object_id();

		if (! empty($posts) && $walker_args['show_posts'] == 'yes' && $cat_expand_method == 'cat') {
			$link = '<a href="#" ';
		}

		if ($args['use_desc_for_title'] && ! empty($category->description)) {
			$link .= 'title="' . esc_attr(wp_strip_all_tags(apply_filters('category_description', $category->description, $category))) . '"';
		}

		$link .= '>' . $wpb_wmca_cat_icon;
		$link .= $cat_name . $wpb_wmca_cat_count . '</a>';

		if ('list' == $args['style']) {
			$output     .= "\t<li";
			$css_classes = array(
				'cat-item',
				'cat-item-' . $category->term_id,
			);

			if ('png' === $item_icon_type && ! empty($wpb_wmca_cat_icon)) {
				// Per-item equivalent of the old global wpbean_me_icon_type_png
				// wrapper class, which can no longer represent a mixed-type list.
				$css_classes[] = 'wpbean_me_item_icon_png';
			}

			$termchildren = get_term_children($category->term_id, $category->taxonomy);

			if (count($termchildren) > 0) {
				$css_classes[] = 'cat-item-have-child';
			}

			if ($category->count > 0 && ! empty($posts) && $walker_args['show_posts'] == 'yes') {
				$css_classes[] = 'wpb-wmca-cat-item-have-posts';
			}

			if (get_term_meta($category->term_id, 'wpb_wmca_accordion_item_keep_open', true) == 'yes') {
				$css_classes[] = 'wpb_wmca_accordion_item_keep_open';
				$css_classes[] = 'wpbean_me_accordion_item_keep_open';
			}

			if (is_singular('product')) {
				if (! empty($args['current_category'])) {
					if ($args['current_category'] === $category->term_id) {
						$css_classes[] = 'current-cat';
					}
				}

				if ($args['has_children'] && $args['hierarchical'] && (empty($args['max_depth']) || $args['max_depth'] > $depth + 1)) {
					//$css_classes[] = 'current-cat';
				}

				if ($args['current_category_ancestors'] && $args['current_category'] && in_array($category->term_id, $args['current_category_ancestors'], true)) {
					$css_classes[] = 'wpb-wmca-current-cat-parent';
				}
			} elseif (is_singular('post')) {
				$parent_terms_ids = array();
				$post_categories  = wp_get_post_categories(get_the_id());

				// Add current cat class to the category items.
				if (isset($post_categories) && ! empty($post_categories) && in_array($category->term_id, $post_categories)) {
					$css_classes[] = 'current-cat';
				}

				// Add current cat parent class to the category items.
				if (isset($post_categories) && !empty($post_categories)) {
					foreach ($post_categories as $post_category) {
						$parent_terms_list = get_term_parents_list($post_category, $walker_args['taxonomy'], array('format' => 'slug', 'separator' => ',', 'link' => false, 'inclusive' => false));

						if (isset($parent_terms_list) && !empty($parent_terms_list)) {
							foreach (explode(',', $parent_terms_list) as $term_slug) {
								if (! empty($term_slug)) {
									$parent_terms_ids[] = get_term_by('slug', $term_slug, $walker_args['taxonomy'])->term_id;
								}
							}
						}
					}
				}

				if (isset($parent_terms_ids) && ! empty($parent_terms_ids) && in_array($category->term_id, $parent_terms_ids)) {
					$css_classes[] = 'wpb-wmca-current-cat-parent';
				}
			} else {

				// Add current-cat class to any post type [ Added in V2.2.5 ]
				if (is_single()) {
					global $wp_query;
					if (property_exists($wp_query, 'post')) {
						$post_categories = wp_get_object_terms($wp_query->post->ID, $category->taxonomy, array('fields' => 'ids'));

						if (isset($post_categories) && ! empty($post_categories) && in_array($category->term_id, $post_categories)) {
							$css_classes[] = 'current-cat';
							$css_classes[] = 'wpb-submenu-indicator-minus';
						}
					}
				}

				if (! empty($args['current_category'])) {

					// 'current_category' can be an array, so we use `get_terms()`.
					$_current_terms = get_terms(
						array(
							'taxonomy'   => $category->taxonomy,
							'include'    => $args['current_category'],
							'hide_empty' => false,
						)
					);

					foreach ($_current_terms as $_current_term) {
						if ($category->term_id == $_current_term->term_id) {
							$css_classes[] = 'current-cat';
							$link          = str_replace('<a', '<a aria-current="page"', $link);
						} elseif ($category->term_id == $_current_term->parent) {
							// Immediate parent — already tagged above, don't also mark it an ancestor below.
							$css_classes[] = 'wpb-wmca-current-cat-parent';
						} else {
							while ($_current_term->parent) {
								if ($category->term_id == $_current_term->parent) {
									$css_classes[] = 'wpb-wmca-current-cat-ancestor';
									break;
								}
								$_current_term = get_term($_current_term->parent, $category->taxonomy);
							}
						}
					}
				}
			}

			$css_classes = implode(' ', apply_filters('wpb_wmca_category_css_class', $css_classes, $category, $depth, $args));

			$output .= ' class="' . esc_attr($css_classes) . '" data-termid="' . esc_attr($category->term_id) . '"';
			$output .= ">$link\n";
		} else {
			$output .= "\t$link<br />\n";
		}
	}

	/**
	 *  Adding Posts to the category list
	 */
	public function end_el(&$output, $page, $depth = 0, $args = array())
	{
		if ('list' != $args['style']) {
			return;
		}

		$walker_args = $this->walker_args;

		if ($walker_args['only_top_cats_with_posts'] == 'yes') {
			if (count(get_term_children($page->term_id, $walker_args['taxonomy'])) != 0) {
				$term_id = get_term_children($page->term_id, $walker_args['taxonomy']);
			} else {
				$term_id = $page->term_id;
			}
		} else {
			$term_id = $page->term_id;
		}

		$posts = get_posts(
			array(
				'numberposts' => $walker_args['numberposts'],
				'post_type'   => $walker_args['post_type'],
				'order'       => $walker_args['post_order'] ? $walker_args['post_order'] : 'DESC',
				'orderby'     => $walker_args['post_orderby'] ? $walker_args['post_orderby'] : 'date',
				'tax_query'   => array(
					array(
						'taxonomy'         => $walker_args['taxonomy'],
						'field'            => 'term_id',
						'terms'            => $term_id,
						'include_children' => false,
					),
				),
			)
		);

		$posts_list = $product_price = '';
		global $wp_query;
		$current_id = $wp_query->get_queried_object_id();

		if (! empty($posts) && 'yes' === $walker_args['show_posts']) {

			if ($walker_args['only_top_cats_with_posts'] == 'no') {
				$posts_list .= '<ul class="wpb-wcma-children wpb-wcma-children-posts">';
			} else {
				$posts_list .= '<ul class="wpb-wcma-children wpb-wcma-children-cats">';
			}

			foreach ($posts as $post) {
				if ($current_id == $post->ID) {
					$x_class = ' wpb-wcma-current-post';
				} else {
					$x_class = '';
				}

				if ('product' === $walker_args['post_type'] && 'product_cat' === $walker_args['taxonomy'] && 'yes' === $walker_args['show_wc_price']) {
					$_product      = wc_get_product($post->ID);
					$product_price = sprintf('<span class="wpb-wmca-product-price">%s</span>', $_product->get_price_html());
				}

				$posts_list .= '<li class="wpb-wcma-post-item wpb-wcma-post-item-' . esc_attr($post->ID) . $x_class . '"><a href="' . esc_url(get_permalink($post->ID)) . '"><span class="wpb-wmca-post-title">' . esc_html(get_the_title($post->ID)) . '</span>' . $product_price . '</a></li>';
			}

			$posts_list .= '</ul>';
		} else {
			$posts_list = '';
		}

		$output .= "{$posts_list}</li>\n";
	}
}
