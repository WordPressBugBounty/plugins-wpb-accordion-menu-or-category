<?php

if (! defined('ABSPATH')) {
	exit;
}

/**
 * Handles off-canvas panel rendering and trigger buttons.
 * Reads from the new custom DB table; falls back gracefully to legacy CPT meta
 * via wpbean_me_resolve_accordion().
 */
class WPBean_ME_OffCanvas_ShortCode
{

	public function __construct()
	{
		add_action('wp_enqueue_scripts', array($this, 'enqueue_offcanvas_assets'));
		add_action('wp_footer', array($this, 'offcanvas_enabled_shortcodes'));
		add_action('init',      array($this, 'offcanvas_shortcodes_add_to_hook'));
		add_shortcode('wpbean_me_offcanvas_button', array($this, 'offcanvas_button_shortcode'));

		// "Navigation Menu" option (Off-Canvas panel): auto-append/prepend the
		// trigger to chosen theme menu locations.
		add_filter('wp_nav_menu_items', array($this, 'inject_into_menu_locations'), 20, 2);

		// Appearance > Menus "Off-Canvas Buttons" items (see
		// WPBean_ME_OffCanvas_Nav_Menu_Meta_Box): resolve them, then swap the
		// item's <a> for the trigger button.
		add_filter('wp_nav_menu_objects', array($this, 'prepare_menu_item_triggers'), 20);
		add_filter('walker_nav_menu_start_el', array($this, 'render_menu_item_trigger'), 20, 4);
		// wpautop() auto-wraps plain-text lines/paragraphs in <p>/<br> like normal
		// post content. Caveat: it strips a <br /> that ends up immediately before
		// a block-level closing tag, so a single trailing "br" button click at the
		// very end of the field won't survive — click it twice (two consecutive
		// <br /> tags) if a trailing line break is needed; one of the pair survives.
		add_filter('wpbean_me_offcanvas_content', 'wpautop');
		add_filter('wpbean_me_offcanvas_content', 'do_shortcode');
	}

	/**
	 * Enqueues accordion.css/accordion.js in <head> (on wp_enqueue_scripts, before
	 * wp_head's wp_print_styles) whenever any off-canvas-enabled accordion exists.
	 *
	 * Both the trigger button and the panel itself are only ever rendered later
	 * (button via shortcode inside the_content, panel via offcanvas_enabled_shortcodes()
	 * in wp_footer) — enqueuing at either of those points happens after wp_print_styles
	 * has already run, so WordPress falls back to print_late_styles() and prints the
	 * stylesheet at the very end of <body>. Content already parsed before that late
	 * <link> tag paints with default browser styles first, then reflows once it loads —
	 * a visible layout shift for a small, mostly-empty page like a bare trigger button.
	 * Enqueuing here instead guarantees the stylesheet lands in <head>, before first paint.
	 */
	public function enqueue_offcanvas_assets(): void
	{
		if (empty($this->get_offcanvas_rows())) {
			return;
		}

		wp_enqueue_script('wpbean_me_accordion_script');

		if (wpbean_me_get_option('wpbean_me_load_style', '1') == '1') {
			wp_enqueue_style('wpbean_me_accordion_style');
		}
	}

	/**
	 * Returns all published accordions that have off-canvas enabled.
	 *
	 * @return array[] Rows from WPBean_ME_Accordions_Repository with decoded config.
	 */
	private function get_offcanvas_rows(): array
	{
		$repo   = new WPBean_ME_Accordions_Repository();
		$result = $repo->get_accordions(array('per_page' => 500, 'status' => 'publish'));
		$rows   = $result['items'] ?? array();

		return array_values(
			array_filter($rows, function ($row) {
				return ! empty($row['config']['offCanvas']);
			})
		);
	}

	/**
	 * [wpbean_me_offcanvas_button id="X"] — renders the trigger button for an off-canvas panel.
	 */
	public function offcanvas_button_shortcode($atts): string
	{
		extract( // phpcs:ignore WordPress.PHP.DontExtract.extract_extract
			shortcode_atts(
				apply_filters(
					'wpbean_me_offcanvas_button_shortcode_atts',
					array('id' => '')
				),
				$atts
			)
		);

		$id       = absint($id);
		$resolved = wpbean_me_resolve_accordion($id);
		$config   = $resolved['config'];

		if (empty($config['offCanvas'])) {
			return '';
		}

		// Use the resolved row ID: the footer panel is printed under it, and
		// the trigger's data-id must match (they differ only for a legacy ID
		// that had to be migrated under a new one).
		return $this->render_offcanvas_trigger_button((int) $resolved['canonical_id'], $config);
	}

	/**
	 * Builds the off-canvas trigger button markup from a config array directly,
	 * bypassing the DB/CPT resolution in wpbean_me_resolve_accordion(). Shared
	 * by the shortcode renderer above and the admin editor's live preview REST
	 * endpoint, which needs to render unsaved, in-progress config edits.
	 *
	 * @param int   $id         Accordion id (0 for an unsaved/new accordion).
	 * @param array $config     Accordion config (camelCase keys).
	 * @param bool  $force_open Preview-only: render the button in its "clicked" state (icon_text/icon_only
	 *                          types morph their icon into an X while open) to match a force-opened panel —
	 *                          see render_offcanvas_panel()'s $force_open.
	 * @param array $args       Optional. `label` (string) overrides the configured button text;
	 *                          `in_menu` (bool) marks the button as rendered inside a nav menu item.
	 */
	public function render_offcanvas_trigger_button(int $id, array $config, bool $force_open = false, array $args = array()): string
	{
		$config = WPBean_ME_Accordions_ShortCode::apply_pro_only_defaults($config);

		$label = isset($args['label']) && trim((string) $args['label']) !== ''
			? (string) $args['label']
			: (string) ($config['offCanvasBtnTitle'] ?? '');

		$btn_type = $config['offCanvasBtnType'] ?? '';
		$btn_icon = apply_filters(
			'wpbean_me_off_canvas_icon',
			'<span class="wpb-wmca-menu-icon-wrapper"><span class="wpb-wmca-menu-icon"></span></span>'
		);

		$attributes = array(
			'id'              => $id,
			'off_canvas_type' => $btn_type,
		);

		$visibility = $config['offCanvasBtnVisibility'] ?? array();
		if (! is_array($visibility)) {
			$visibility = array();
		}

		$btn_width     = ($config['offCanvasBtnWidth'] ?? 'auto') === 'full' ? 'full' : 'auto';
		$icon_position = ($config['offCanvasBtnIconPosition'] ?? 'left') === 'right' ? 'right' : 'left';

		$wrapper_classes = array(
			'wpbean_me_offcanvas_trigger',
			'wpbean_me_offcanvas_trigger_style_enabled',
			'wpbean_me_offcanvas_trigger_' . esc_attr($id),
			'wpbean_me_offcanvas_trigger_' . esc_attr($btn_type),
			'wpbean_me_offcanvas_trigger_width_' . $btn_width,
			'wpbean_me_offcanvas_trigger_icon_' . $icon_position,
		);
		if (! in_array('mobile', $visibility, true)) {
			$wrapper_classes[] = 'wpbean_me_offcanvas_hide_on_mobile';
		}
		if (! in_array('tab', $visibility, true)) {
			$wrapper_classes[] = 'wpbean_me_offcanvas_hide_on_tab';
		}
		if (! in_array('desktop', $visibility, true)) {
			$wrapper_classes[] = 'wpbean_me_offcanvas_hide_on_desktop';
		}
		if ($force_open) {
			$wrapper_classes[] = 'wpbean_me_offcanvas_trigger_clicked';
		}
		if (! empty($args['in_menu'])) {
			$wrapper_classes[] = 'wpbean_me_offcanvas_trigger_in_menu';
		}

		foreach ($this->get_custom_trigger_class_tokens($config) as $class_token) {
			$wrapper_classes[] = $class_token;
		}

		$btn_bg    = is_array($config['offCanvasBtnBg'] ?? null) ? $config['offCanvasBtnBg'] : array();
		$btn_color = is_array($config['offCanvasBtnColor'] ?? null) ? $config['offCanvasBtnColor'] : array();

		$btn_gap        = $config['offCanvasBtnGap'] ?? '';
		$btn_font_size  = $config['offCanvasBtnFontSize'] ?? '';

		$style_attr = wpbean_me_css_vars_style(
			array(
				'offcanvas-btn-bg'           => $btn_bg['color'] ?? '',
				'offcanvas-btn-bg-hover'     => $btn_bg['hover'] ?? '',
				'offcanvas-btn-color'        => $btn_color['color'] ?? '',
				'offcanvas-btn-color-hover'  => $btn_color['hover'] ?? '',
				'offcanvas-btn-padding'      => wpbean_me_css_box_value($config['offCanvasBtnSpacing'] ?? array()),
				'offcanvas-btn-height'       => wpbean_me_css_length_value($config['offCanvasBtnHeight'] ?? array()),
				'offcanvas-btn-gap'          => is_numeric($btn_gap) ? absint($btn_gap) . 'px' : '',
				'offcanvas-btn-font-size'    => is_numeric($btn_font_size) ? absint($btn_font_size) . 'px' : '',
				'offcanvas-btn-font-weight'  => $config['offCanvasBtnFontWeight'] ?? '',
				'offcanvas-btn-border-width' => absint($config['offCanvasBtnBorderWidth'] ?? 0) . 'px',
				'offcanvas-btn-border-color' => $config['offCanvasBtnBorderColor'] ?? 'transparent',
				'offcanvas-btn-radius'       => absint($config['offCanvasBtnBorderRadius'] ?? 8) . 'px',
			)
		);

		ob_start();

		printf(
			'<div class="%s"%s %s>%s%s</div>',
			esc_attr(implode(' ', $wrapper_classes)),
			$style_attr, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			wp_kses_data(wpbean_me_data_atts($attributes)),
			(in_array($btn_type, array('icon_text', 'icon_only'), true) ? $btn_icon : ''), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			(in_array($btn_type, array('icon_text', 'text_only'), true)
				? '<div class="wpbean_me_offcanvas_trigger_text">' . esc_html($label) . '</div>'
				: ''
			)
		);

		return ob_get_clean();
	}

	/**
	 * Sanitized, deduped, whitespace-split list of the "Custom CSS Class"
	 * repeater's values. Used both to style the plugin's own trigger button
	 * (render_offcanvas_trigger_button()) and, via the data attribute set in
	 * render_offcanvas_panel(), to let accordion.js bind the same classes
	 * as additional click-to-open/close triggers on *other*, already-existing
	 * page elements (e.g. a theme's site title/logo) that happen to share one
	 * of those class names.
	 */
	private function get_custom_trigger_class_tokens(array $config): array
	{
		$custom_class_settings = $config['offCanvasBtnCssClassSettings'] ?? array();
		$custom_classes        = is_array($custom_class_settings)
			? ($custom_class_settings['wpbean_me_off_canvas_btn_classes'] ?? array())
			: array();

		$tokens = array();
		if (! is_array($custom_classes)) {
			return $tokens;
		}

		foreach ($custom_classes as $custom_class_row) {
			$custom_class = is_array($custom_class_row)
				? ($custom_class_row['wpbean_me_off_canvas_btn_class'] ?? '')
				: '';
			if (! is_string($custom_class) || trim($custom_class) === '') {
				continue;
			}
			foreach (preg_split('/\s+/', trim($custom_class)) as $class_token) {
				$class_token = sanitize_html_class($class_token);
				if ($class_token !== '' && ! in_array($class_token, $tokens, true)) {
					$tokens[] = $class_token;
				}
			}
		}

		return $tokens;
	}

	/**
	 * Sanitized, deduped list of the "Custom Element ID" repeater's values.
	 * Unlike the CSS-class tokens above, these are never applied to the
	 * trigger button itself (an element can only carry one id) — they are
	 * only emitted as a data attribute on the panel in render_offcanvas_panel(),
	 * letting accordion.js bind pre-existing page elements (e.g. a theme's
	 * site title/logo carrying a fixed id) as additional click-to-open/close
	 * triggers.
	 */
	private function get_custom_trigger_id_tokens(array $config): array
	{
		$custom_id_settings = $config['offCanvasBtnIdSettings'] ?? array();
		$custom_ids         = is_array($custom_id_settings)
			? ($custom_id_settings['wpbean_me_off_canvas_btn_ids'] ?? array())
			: array();

		$tokens = array();
		if (! is_array($custom_ids)) {
			return $tokens;
		}

		foreach ($custom_ids as $custom_id_row) {
			$custom_id = is_array($custom_id_row)
				? ($custom_id_row['wpbean_me_off_canvas_btn_id'] ?? '')
				: '';
			if (! is_string($custom_id) || trim($custom_id) === '') {
				continue;
			}
			foreach (preg_split('/\s+/', trim($custom_id)) as $id_token) {
				$id_token = sanitize_html_class($id_token);
				if ($id_token !== '' && ! in_array($id_token, $tokens, true)) {
					$tokens[] = $id_token;
				}
			}
		}

		return $tokens;
	}

	/**
	 * Outputs all off-canvas panels in the footer.
	 */
	public function offcanvas_enabled_shortcodes(): void
	{
		$rows = $this->get_offcanvas_rows();
		if (empty($rows)) {
			return;
		}

		foreach ($rows as $row) {
			$accordion_id = (int) $row['id'];
			$config       = $row['config'];

			$panel = $this->render_offcanvas_panel(
				$accordion_id,
				$config,
				do_shortcode('[wpb_wmca_accordion_pro id="' . $accordion_id . '"]')
			);

			echo $panel; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- render_offcanvas_panel() escapes its own markup.
		}
	}

	/**
	 * Builds one off-canvas panel (sidebar + header/close button + curtain)
	 * around already-rendered accordion markup. Shared by the real frontend
	 * (`offcanvas_enabled_shortcodes()`, looping published DB rows in
	 * `wp_footer`) and the admin editor's live preview REST endpoint
	 * (`WPBean_ME_REST_Settings_Controller::preview_item()`), which needs to
	 * render this same chrome around unsaved, in-progress config edits.
	 *
	 * @param int    $accordion_id   Accordion id (0 for an unsaved/new accordion).
	 * @param array  $config         Accordion config (camelCase keys).
	 * @param string $accordion_html Pre-rendered `[wpb_wmca_accordion_pro]` markup to place inside the panel.
	 * @param bool   $force_open     Preview-only: render the panel already open (active classes + curtain shown).
	 *                               Lets the admin editor's preview keep the panel open across a structural
	 *                               re-render (e.g. tweaking header logo size while the panel is open) instead
	 *                               of resetting to the real frontend's default hidden-until-triggered state.
	 */
	public function render_offcanvas_panel(int $accordion_id, array $config, string $accordion_html, bool $force_open = false): string
	{
		$config = WPBean_ME_Accordions_ShortCode::apply_pro_only_defaults($config);

		$close_icon = '<div class="wpbean_me_offcanvas_close_button"><svg width="800px" height="800px" viewBox="0 0 1024 1024" xmlns="http://www.w3.org/2000/svg"><path fill="currentColor" d="M195.2 195.2a64 64 0 0 1 90.496 0L512 421.504 738.304 195.2a64 64 0 0 1 90.496 90.496L602.496 512 828.8 738.304a64 64 0 0 1-90.496 90.496L512 602.496 285.696 828.8a64 64 0 0 1-90.496-90.496L421.504 512 195.2 285.696a64 64 0 0 1 0-90.496z"/></svg></div>';

		$header             = (bool) ($config['offCanvasHeader'] ?? false);
		$add_custom_content = (bool) ($config['offCanvasAddCustomContent'] ?? false);

		$wrapper_classes = array(
			'wpbean_me_offcanvas_wrapper',
			'wpbean_me_offcanvas_wrapper_' . esc_attr($accordion_id),
			'wpbean_me_offcanvas_type_' . esc_attr($config['offCanvasType'] ?? ''),
			'wpbean_me_offcanvas_fullwidth_inner_width_' . esc_attr($config['offCanvasFullwidthInnerWidth'] ?? ''),
			'wpbean_me_offcanvas_fullwidth_align_' . esc_attr($config['offCanvasFullwidthAlign'] ?? 'center'),
		);
		if ($force_open) {
			$wrapper_classes[] = 'wpbean_me_offcanvas_sidebar_active';
		}

		$close_bg      = is_array($config['offCanvasCloseBg'] ?? null) ? $config['offCanvasCloseBg'] : array();
		$close_color   = is_array($config['offCanvasCloseIconColor'] ?? null) ? $config['offCanvasCloseIconColor'] : array();
		$close_align   = ($config['offCanvasCloseAlign'] ?? 'right') === 'left' ? 'left' : 'right';

		$style_attr = wpbean_me_css_vars_style(
			array(
				'offcanvas-bg'                 => $config['offCanvasBg'] ?? '',
				'offcanvas-width'              => wpbean_me_css_length_value($config['offCanvasSidebarWidth'] ?? array()),
				'offcanvas-inner-width'        => wpbean_me_css_length_value($config['offCanvasInnerWidth'] ?? array()),
				'offcanvas-content-padding'    => wpbean_me_css_box_value($config['offCanvasSidebarSpacing'] ?? array()),
				'offcanvas-header-padding'     => wpbean_me_css_box_value($config['offCanvasHeaderSpacing'] ?? array()),
				'offcanvas-close-bg'           => $close_bg['color'] ?? '',
				'offcanvas-close-bg-hover'     => $close_bg['hover'] ?? '',
				'offcanvas-close-color'        => $close_color['color'] ?? '',
				'offcanvas-close-color-hover'  => $close_color['hover'] ?? '',
				'offcanvas-close-size'         => absint($config['offCanvasCloseSize'] ?? 30) . 'px',
				'offcanvas-close-icon-size'    => absint($config['offCanvasCloseIconSize'] ?? 12) . 'px',
				'offcanvas-close-border-width' => absint($config['offCanvasCloseBorderWidth'] ?? 0) . 'px',
				'offcanvas-close-border-color' => $config['offCanvasCloseBorderColor'] ?? 'transparent',
				'offcanvas-close-radius'       => absint($config['offCanvasCloseBorderRadius'] ?? 8) . 'px',
				'offcanvas-close-align'        => $close_align === 'left' ? 'flex-start' : 'flex-end',
				'offcanvas-close-order'        => $close_align === 'left' ? '-1' : '0',
				'offcanvas-close-margin-left'  => $close_align === 'left' ? '0' : 'auto',
				'offcanvas-close-margin-right' => $close_align === 'left' ? 'auto' : '0',
			),
			// Starts hidden until accordion.js's initOffCanvas() clears this on
			// DOMContentLoaded — avoids a flash of the unstyled/off-canvas panel
			// before CSS transforms apply. The preview iframe boots the same
			// accordion.js and renders the matching trigger button (see
			// render_offcanvas_trigger_button()), so the same click-to-open
			// interaction works there too. When force-opening we skip it: with
			// the active class already present, a display:none start would
			// still cause a flash on iframe (re)build before DOMContentLoaded
			// fires and clears it.
			$force_open ? array() : array('display:none')
		);

		$extra_trigger_classes = $this->get_custom_trigger_class_tokens($config);
		$extra_trigger_attr    = $extra_trigger_classes
			? ' data-wpbm-extra-trigger-classes="' . esc_attr(implode(' ', $extra_trigger_classes)) . '"'
			: '';

		$extra_trigger_ids      = $this->get_custom_trigger_id_tokens($config);
		$extra_trigger_ids_attr = $extra_trigger_ids
			? ' data-wpbm-extra-trigger-ids="' . esc_attr(implode(' ', $extra_trigger_ids)) . '"'
			: '';

		ob_start();

		echo '<div class="' . esc_attr(implode(' ', $wrapper_classes)) . '" data-id="' . esc_attr($accordion_id) . '"' . $extra_trigger_attr . $extra_trigger_ids_attr . $style_attr . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '<div class="wpbean_me_offcanvas_inner">';

		if ($header) {
			echo '<div class="wpbean_me_offcanvas_header">';
			$logo_type = $config['offCanvasHeaderLogoType'] ?? '';
			$site_logo = is_array($config['offCanvasHeaderSitelogo'] ?? null) ? $config['offCanvasHeaderSitelogo'] : array();
			$text      = $config['offCanvasHeaderText'] ?? '';

			$show_logo_image = in_array($logo_type, array('image', 'image_text'), true) && ! empty($site_logo['id']);
			$show_logo_text  = in_array($logo_type, array('text', 'image_text'), true) && $text !== '';

			if ($show_logo_image || $show_logo_text) {
				$logo_gap  = $config['offCanvasHeaderLogoGap'] ?? '';
				$text_size = $config['offCanvasHeaderTextSize'] ?? '';

				$brand_style = wpbean_me_css_vars_style(
					array(
						'offcanvas-header-logo-width' => wpbean_me_css_length_value($config['offCanvasHeaderLogoWidth'] ?? array()),
						'offcanvas-header-logo-gap'   => is_numeric($logo_gap) ? absint($logo_gap) . 'px' : '',
						'offcanvas-header-text-color' => $config['offCanvasHeaderTextColor'] ?? '',
						'offcanvas-header-text-size'  => is_numeric($text_size) ? absint($text_size) . 'px' : '',
					)
				);

				printf('<div class="wpbean_me_off_canvas_header_brand"%s>', $brand_style); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				printf('<a href="%s" target="_self" rel="home">', esc_url(home_url()));
				if ($show_logo_image) {
					echo wp_get_attachment_image($site_logo['id'], 'full', false, array('class' => 'wpbean_me_off_canvas_header_logo_img')); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				}
				if ($show_logo_text) {
					printf('<span class="wpbean_me_off_canvas_header_logo_text">%s</span>', esc_html($text));
				}
				echo '</a></div>';
			}

			echo $close_icon; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo '</div>';
		} else {
			echo $close_icon; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}

		echo '<div class="wpbean_me_offcanvas_content">';
		echo do_action('wpbean_me_offcanvas_before_content'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

		if ($add_custom_content) {
			$before = $config['offCanvasCustomContentBefore'] ?? '';
			if ($before) {
				echo apply_filters('wpbean_me_offcanvas_content', wp_kses_post($before)); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}
		}

		echo $accordion_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

		if ($add_custom_content) {
			$after = $config['offCanvasCustomContentAfter'] ?? '';
			if ($after) {
				echo apply_filters('wpbean_me_offcanvas_content', wp_kses_post($after)); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}
		}

		echo do_action('wpbean_me_offcanvas_after_content'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '</div>';
		echo '</div>';
		echo '</div>';
		echo '<div class="wpbean_me_offcanvas_curtain wpbean_me_offcanvas_curtain_' . esc_attr($accordion_id) . ($force_open ? ' wpbean_me_curtain_show' : '') . '"></div>';

		return ob_get_clean();
	}

	/**
	 * Off-canvas configs keyed by accordion id.
	 *
	 * @return array<int, array>
	 */
	private function get_offcanvas_configs_by_id(): array
	{
		$configs = array();
		foreach ($this->get_offcanvas_rows() as $row) {
			$configs[(int) $row['id']] = $row['config'];
		}
		return $configs;
	}

	/**
	 * `wp_nav_menu_items` — "Add Trigger Button to a Menu" (Off-Canvas panel →
	 * Navigation Menu). Appends (or prepends) a trigger `<li>` to every theme
	 * menu location the accordion selected.
	 *
	 * @param string   $items Menu items HTML.
	 * @param stdClass $args  wp_nav_menu() args.
	 */
	public function inject_into_menu_locations($items, $args)
	{
		if (empty($args->theme_location) || (is_admin() && ! wp_doing_ajax())) {
			return $items;
		}

		$prepend = '';
		$append  = '';

		foreach ($this->get_offcanvas_configs_by_id() as $accordion_id => $config) {
			if (empty($config['offCanvasNeedMenuSettings'])) {
				continue;
			}
			$locations = $config['offCanvasBtnMenuLocations'] ?? array();
			if (! is_array($locations) || ! in_array($args->theme_location, $locations, true)) {
				continue;
			}

			$li = sprintf(
				'<li class="menu-item wpbean_me_offcanvas_menu_item wpbean_me_offcanvas_menu_item_%1$d">%2$s</li>',
				$accordion_id,
				$this->render_offcanvas_trigger_button($accordion_id, $config, false, array('in_menu' => true))
			);

			if (($config['offCanvasBtnMenuPosition'] ?? 'last') === 'first') {
				$prepend .= $li;
			} else {
				$append .= $li;
			}
		}

		return $prepend . $items . $append;
	}

	/**
	 * Accordion id an Appearance > Menus "Off-Canvas Buttons" item points at
	 * (post meta, falling back to the marker class), or 0.
	 */
	private function get_menu_item_offcanvas_id($item): int
	{
		if (empty($item->ID)) {
			return 0;
		}

		$id = absint(get_post_meta($item->ID, WPBean_ME_OffCanvas_Nav_Menu_Meta_Box::META_KEY, true));
		if ($id) {
			return $id;
		}

		foreach ((array) ($item->classes ?? array()) as $class) {
			if (0 === strpos((string) $class, WPBean_ME_OffCanvas_Nav_Menu_Meta_Box::CLASS_PREFIX)) {
				return absint(substr($class, strlen(WPBean_ME_OffCanvas_Nav_Menu_Meta_Box::CLASS_PREFIX)));
			}
		}

		return 0;
	}

	/**
	 * `wp_nav_menu_objects` — tags "Off-Canvas Buttons" items with their
	 * accordion id for render_menu_item_trigger(), and drops items whose
	 * accordion is gone/unpublished or no longer has Off-Canvas enabled
	 * (otherwise they'd render as a dead `#` link).
	 *
	 * @param WP_Post[] $items
	 */
	public function prepare_menu_item_triggers($items)
	{
		if (! is_array($items) || empty($items)) {
			return $items;
		}

		$configs = null;

		foreach ($items as $key => $item) {
			$accordion_id = $this->get_menu_item_offcanvas_id($item);
			if (! $accordion_id) {
				continue;
			}

			if (null === $configs) {
				$configs = $this->get_offcanvas_configs_by_id();
			}

			if (! isset($configs[$accordion_id])) {
				unset($items[$key]);
				continue;
			}

			$item->wpbean_me_offcanvas_id = $accordion_id;
			$item->classes   = (array) $item->classes;
			$item->classes[] = 'wpbean_me_offcanvas_menu_item';
			$item->classes[] = 'wpbean_me_offcanvas_menu_item_' . $accordion_id;
		}

		return $items;
	}

	/**
	 * `walker_nav_menu_start_el` — replaces an "Off-Canvas Buttons" item's
	 * link markup with the accordion's trigger button. The item's Navigation
	 * Label becomes the button text.
	 */
	public function render_menu_item_trigger($item_output, $item, $depth, $args)
	{
		if (empty($item->wpbean_me_offcanvas_id)) {
			return $item_output;
		}

		$accordion_id = (int) $item->wpbean_me_offcanvas_id;
		$configs      = $this->get_offcanvas_configs_by_id();
		if (! isset($configs[$accordion_id])) {
			return $item_output;
		}

		return $this->render_offcanvas_trigger_button(
			$accordion_id,
			$configs[$accordion_id],
			false,
			array(
				'label'   => wp_strip_all_tags((string) $item->title),
				'in_menu' => true,
			)
		);
	}

	/**
	 * Registers accordion-triggered action hooks for off-canvas buttons.
	 */
	public function offcanvas_shortcodes_add_to_hook(): void
	{
		$rows = $this->get_offcanvas_rows();
		if (empty($rows)) {
			return;
		}

		foreach ($rows as $row) {
			$accordion_id  = (int) $row['id'];
			$config        = $row['config'];
			$hook_settings = $config['offCanvasBtnHookSettings'] ?? array();

			if (! is_array($hook_settings)) {
				continue;
			}

			// Support both new (wpbean_me_) and legacy (wpb_wmca_) data keys stored in config.
			$btn_hooks = $hook_settings['wpbean_me_off_canvas_btn_hooks']
				?? $hook_settings['wpb_wmca_off_canvas_btn_hooks']
				?? array();
			if (! is_array($btn_hooks) || empty($btn_hooks)) {
				continue;
			}

			foreach ($btn_hooks as $btn_hook) {
				$hook     = $btn_hook['wpbean_me_off_canvas_btn_hook']
					?? $btn_hook['wpb_wmca_off_canvas_btn_hook']
					?? '';
				$priority = $btn_hook['wpbean_me_off_canvas_btn_hook_priority']
					?? $btn_hook['wpb_wmca_off_canvas_btn_hook_priority']
					?? 10;

				if (! $hook) {
					continue;
				}

				add_action(
					$hook,
					function () use ($accordion_id) {
						echo do_shortcode('[wpbean_me_offcanvas_button id="' . esc_attr($accordion_id) . '"]'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
					},
					(int) $priority
				);
			}
		}
	}
}
