<?php

if (! defined('ABSPATH')) {
	exit;
}


/**
 * NAV Walker class for WPBean Menu Extender
 */

class WPBean_ME_NavWalker extends Walker_Nav_Menu
{

	/**
	 * Start the element output.
	 *
	 * @param  string $output Passed by reference. Used to append additional content.
	 * @param  object $item   Menu item data object.
	 * @param  int    $depth     Depth of menu item. May be used for padding.
	 * @param  array  $args    Additional strings.
	 * @return void
	 */
	function start_el(&$output, $item, $depth = 0, $args = array(), $id = 0)
	{

		$classes = empty($item->classes) ? array() : (array) $item->classes;

		/* remove default has-children class */
		if (($key = array_search('menu-item-has-children', $classes)) !== false) {
			unset($classes[$key]);
		}

		$class_names = join(' ', apply_filters('nav_menu_css_class', array_filter($classes), $item, $args, $depth));

		if ($args->has_children) {
			$class_names .= ' wpb-wmca-menu-item-has-children';
		}

		$wpb_wmca_menu_item_keep_open = get_post_meta($item->ID, 'menu-item-keep-open', true);
		$menu_item_keep_open          = ($wpb_wmca_menu_item_keep_open == 'yes' ? ' wpb_wmca_accordion_item_keep_open wpbean_me_accordion_item_keep_open' : '');

		! empty($class_names)

			and $class_names = ' class="' . esc_attr($class_names) . esc_attr($menu_item_keep_open) . '"';

		$output .= "<li id='menu-item-$item->ID' $class_names>";

		$attributes = '';

		! empty($item->attr_title)
			and $attributes .= ' title="' . esc_attr($item->attr_title) . '"';
		! empty($item->target)
			and $attributes .= ' target="' . esc_attr($item->target) . '"';
		! empty($item->xfn)
			and $attributes .= ' rel="' . esc_attr($item->xfn) . '"';

		$menu_expand_method = wpbean_me_get_option('menu_expand_method');

		if ($args->has_children && $menu_expand_method == 'menu') {
			$attributes .= ' href="#"';
		} elseif (! empty($item->url)) {
			$attributes .= ' href="' . esc_attr($item->url) . '"';
		}

		// Menu Icon Setup — each item independently resolves to a font or
		// PNG/SVG icon; rendering also requires the Menu Icons feature to be
		// enabled (disabling it stops icon output on the frontend, not just
		// the admin editing UI).
		$the_menu_icon     = '';
		$show_menu_icon      = isset($args->show_menu_icon) ? $args->show_menu_icon : 'no';

		if ('yes' === $show_menu_icon && isset($item->wpbean_me_icon_html)) {
			// Navigation block item: icon already resolved from its block attributes.
			$the_menu_icon = (string) $item->wpbean_me_icon_html;
		} elseif ('yes' === $show_menu_icon && WPBean_ME_Feature_Registry::is_enabled('menu_icons')) {
			$item_icon_type = wpbean_me_resolve_menu_item_icon_type($item->ID);

			if ('font' === $item_icon_type) {
				$menu_icon_font = get_post_meta($item->ID, 'menu-item-icon', true);
				if (! empty($menu_icon_font)) {
					wpbean_me_enqueue_icon_font_for_class((string) $menu_icon_font);
					$the_menu_icon = '<i class="' . esc_attr($menu_icon_font) . '"></i>';
				}
			} elseif ('png' === $item_icon_type) {
				$menu_icon_png = get_post_meta($item->ID, 'menu-item-png-icon', true);
				if (! empty($menu_icon_png)) {
					$the_menu_icon = '<img src="' . esc_url(wp_get_attachment_thumb_url(intval($menu_icon_png))) . '" alt="' . esc_attr($item->title) . '" width="24" height="24" class="wpb-wmca-cat-icon-img" />';
				}
			}
		}

		$title = apply_filters('the_title', $item->title, $item->ID);

		$menu_term_count = wpbean_me_get_option('menu_term_count');

		if ('taxonomy' === $item->type && '1' === $menu_term_count) {
			$term = get_term($item->object_id);
			if (! is_wp_error($term) && $term) {
				$title .= sprintf('<span class="wpb-wmca-cat-count">%s</span>', esc_attr($term->count));
			}
		}

		$item_output = $args->before
			. "<a $attributes>"
			. $the_menu_icon
			. $args->link_before
			. $title
			. '</a> '
			. $args->link_after
			. $args->after;

		// Since $output is called by reference we don't need to return anything.

		$output .= apply_filters('walker_nav_menu_start_el', $item_output, $item, $depth, $args);
	}

	public function display_element($element, &$children_elements, $max_depth, $depth, $args, &$output)
	{
		if (! $element) {
			return;
		}

		$id_field = $this->db_fields['id'];

		// Display this element.
		if (is_object($args[0])) {
			$args[0]->has_children = ! empty($children_elements[$element->$id_field]);
		}

		parent::display_element($element, $children_elements, $max_depth, $depth, $args, $output);
	}
}
