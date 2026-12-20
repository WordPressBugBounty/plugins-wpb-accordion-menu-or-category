<?php

if (! defined('ABSPATH')) {
	exit;
}

// Template file: included from inside wpbean_me_get_template(), so these variables are function-scoped, not globals.
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound

$textdomain = 'wpb-accordion-menu-or-category';
$config     = isset($config) ? $config : array();

// Config values (camelCase from DB; identical shape whether from new table or CPT meta fallback)
$menu_id             = $config['menuId'] ?? '';
$menu_depth          = (int) ($config['menuDepth'] ?? 0);
$jc_submenu          = (bool) ($config['jcSubmenu'] ?? false);
$collapse_previous   = (bool) ($config['collapsePrevious'] ?? false);
$save_expanded       = (bool) ($config['saveExpanded'] ?? false);
$accordion_duration  = (int) ($config['accordionDuration'] ?? 400);
$hover_trigger       = (bool) ($config['hoverTrigger'] ?? false);
$hover_trigger_delay = (int) ($config['hoverTriggerDelay'] ?? 300);
$css_class           = $config['cssClass'] ?? '';
$expand_all          = (bool) ($config['expandAll'] ?? false);
$esc_close           = (bool) ($config['escClose'] ?? false);
$menu_show_icon      = (bool) ($config['taxShowIcon'] ?? false);
$keyboard_a11y       = (bool) ($config['keyboardAccessibility'] ?? false);

$skin = wpbean_me_resolve_skin($config, $shortcode_skin ?? '');

// expand_all and keyboard accessibility both disable collapse-previous
if ($expand_all || $keyboard_a11y) {
	$collapse_previous = false;
}

$container_classes = array(
	'wpbean_me_accordion_shortcode_' . esc_attr($id),
	'wpbean_me_fire_accordion',
	'wpb_the_menu_accordion',
	'wpb_category_n_menu_accordion',
	'wpbean_me_menu_' . esc_attr($menu_id),
	'wpbean_me_theme_' . esc_attr($skin),
	'wpbean_me_jc_submenu_' . esc_attr($jc_submenu ? 'yes' : 'no'),
);

if ($css_class) {
	$container_classes[] = $css_class;
}

?>
<div class="<?php echo esc_attr(implode(' ', $container_classes)); ?>">
	<?php
	$nav_args = array(
		'menu'            => $menu_id,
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
		'depth'           => $menu_depth,
		'show_menu_icon'  => $menu_show_icon ? 'yes' : 'no',
		'walker'          => new WPBean_ME_NavWalker(),
	);

	if ($jc_submenu) {
		$nav_args['walker'] = '';
	}

	if (isset($wpbean_me_nav_items) && is_array($wpbean_me_nav_items)) {
		// Items from a core Navigation block (WPBean_ME_Navigation_Block_Accordion):
		// walked with the same walker/args, no classic menu involved.
		$nav_args['item_spacing'] = 'preserve';
		$nav_args                 = apply_filters('wpb_wcma_wp_nav_menu_args', $nav_args);
		printf(
			'<ul id="%1$s" class="%2$s">%3$s</ul>',
			esc_attr($wpbean_me_nav_list_id ?? ''),
			esc_attr($nav_args['menu_class']),
			walk_nav_menu_tree($wpbean_me_nav_items, (int) $nav_args['depth'], (object) $nav_args) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		);
	} else {
		wp_nav_menu(apply_filters('wpb_wcma_wp_nav_menu_args', $nav_args));
	}
	?>
</div>
<?php
wpbean_me_accordion_edit_link(isset($canonical_id) ? (int) $canonical_id : (int) $id, $textdomain);
