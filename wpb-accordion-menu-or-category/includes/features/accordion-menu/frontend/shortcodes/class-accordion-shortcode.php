<?php

if (! defined('ABSPATH')) {
	exit;
}

/**
 * Registers and renders the main accordion shortcodes.
 * Resolves config from the new custom DB table first, then falls back to
 * the legacy CPT post meta so existing shortcodes keep working after migration.
 */
class WPBean_ME_Accordions_ShortCode
{

	public function __construct()
	{
		add_shortcode('wpb_wmca_accordion_pro',      array($this, 'render_accordion_shortcode'));
		add_shortcode('wpb_wmca_hamburger_button',   array($this, 'render_hamburger_button_shortcode'));
		// Same wpautop + do_shortcode chain as the off-canvas panel's custom
		// content (see class-offcanvas-shortcode.php) so Before/After Accordion
		// content formats identically to Off-Canvas Before/After content.
		add_filter('wpbean_me_accordion_content', 'wpautop');
		add_filter('wpbean_me_accordion_content', 'do_shortcode');
	}

	/**
	 * Enqueue accordion scripts and styles, respecting the global load toggles.
	 */
	public function enqueue_scripts(array $config = array()): void
	{
		wp_enqueue_script('wpbean_me_accordion_script');

		if (wpbean_me_get_option('wpbean_me_load_style', '1') == '1') {
			wp_enqueue_style('wpbean_me_accordion_style');
		}

		// Icon fonts are enqueued per rendered icon class by NavWalker /
		// CategoryWalker (wpbean_me_enqueue_icon_font_for_class()), so a
		// list with no font icons loads neither Font Awesome nor Themify.
	}


	/**
	 * [wpbean_me_accordion_pro id="X"] — the main accordion shortcode.
	 */
	public function render_accordion_shortcode($atts): string
	{
		extract( // phpcs:ignore WordPress.PHP.DontExtract.extract_extract
			shortcode_atts(
				apply_filters(
					'wpbean_me_accordion_pro_shortcode_atts',
					array(
						'id'             => '',
						'shortcode_skin' => '',
						'elementor'      => '',
					)
				),
				$atts
			)
		);

		$id       = absint($id);
		$resolved = wpbean_me_resolve_accordion($id);

		if (! isset($elementor) || '' === $elementor) {
			$this->enqueue_scripts($resolved['config']);
		}

		return $this->render_accordion_markup($id, $resolved['config'], $shortcode_skin ?? '', $resolved['canonical_id'], is_array($atts) ? $atts : array());
	}

	/**
	 * Config keys only honoured with a Pro licence, mapped to the value used
	 * on a free licence: the editor's defaults (defaultSettings.js), so a free
	 * accordion renders exactly like a fresh one. Saved values are left
	 * untouched in the DB, so they apply again once Pro is active.
	 *
	 * A null value removes the key instead, so the renderer's own legacy-aware
	 * fallback applies (indicatorIconType follows the skin, indicatorPosition
	 * the old global option).
	 */
	const PRO_ONLY_DEFAULTS = array(
		// Data → Taxonomy Filtering.
		'taxExclude'                   => '',
		'taxInclude'                   => '',
		'taxChildOf'                   => '',
		'taxOnlyActiveChild'           => false,
		'taxOnlyCurrentPostCategories' => false,
		'taxShowActiveParents'         => false,
		'taxShowActiveParentsBackIcon' => false,
		'taxShowActiveSiblings'        => false,
		'taxShowIncludedChilds'        => false,

		// Accordion → Animation.
		'accordionDuration'            => 400,
		'hoverTrigger'                 => false,
		'hoverTriggerDelay'            => 300,
		'hoverCloseOnLeave'            => true,

		// Accordion → Indicator Icon.
		'indicatorIconType'            => null,
		'indicatorIcon'                => 'plus-bold',
		'indicatorRotate'              => 45,
		'indicatorPosition'            => null,
		'indicatorIconSize'            => 14,
		'indicatorZoneWidth'           => 47,

		// Style Settings → Colors / Typography / Spacing (empty = skin defaults).
		'bgColors'                     => array(),
		'textColors'                   => array(),
		'borderColors'                 => array(),
		'fontSize'                     => array('width' => '', 'unit' => 'px'),
		'lineHeight'                   => array('width' => '', 'unit' => 'px'),
		'fontWeight'                   => '',
		'letterSpacing'                => array('width' => '', 'unit' => 'px'),
		'wordSpacing'                  => array('width' => '', 'unit' => 'px'),
		'textTransform'                => '',
		'iconFontSize'                 => array('width' => 24, 'unit' => 'px'),
		'spacing'                      => array('top' => '', 'right' => '', 'bottom' => '', 'left' => '', 'unit' => 'px'),
		'childSpacing'                 => array('top' => '', 'right' => '', 'bottom' => '', 'left' => '', 'unit' => 'px'),

		// Hamburger → Hamburger Button Style.
		'hamburgerBtnType'             => 'icon_only',
		'hamburgerBtnAlign'            => 'left',
		'hamburgerTitle'               => 'Hamburger',
		'hamburgerBtnBg'               => array('color' => '#f5f5f9', 'hover' => '#f5f5f9'),
		'hamburgerBtnColor'            => array('color' => '#444444', 'hover' => '#444444'),
		'hamburgerBtnIconSize'         => 25,
		'hamburgerBtnRadius'           => 0,
		'hamburgerBtnZindex'           => 999,
		'hamburgerBtnSpacing'          => array('top' => '20', 'right' => '15', 'bottom' => '20', 'left' => '15', 'unit' => 'px'),
		'hamburgerBtnMargin'           => array('top' => '', 'right' => '', 'bottom' => '', 'left' => '', 'unit' => 'px'),

		// Off-Canvas → Off-Canvas Header.
		'offCanvasHeader'              => true,
		'offCanvasHeaderLogoType'      => 'image',
		'offCanvasHeaderSitelogo'      => array(),
		'offCanvasHeaderLogoWidth'     => array('width' => '150', 'unit' => 'px'),
		'offCanvasHeaderLogoGap'       => 10,
		'offCanvasHeaderText'          => '',
		'offCanvasHeaderTextColor'     => '',
		'offCanvasHeaderTextSize'      => 18,
		'offCanvasHeaderSpacing'       => array('top' => '20', 'right' => '25', 'bottom' => '20', 'left' => '25', 'unit' => 'px'),

		// Off-Canvas → Close Icon.
		'offCanvasCloseAlign'          => 'right',
		'offCanvasCloseBg'             => array('color' => '#f1f3f5', 'hover' => '#e9ecef'),
		'offCanvasCloseIconColor'      => array('color' => '#000000', 'hover' => '#000000'),
		'offCanvasCloseIconSize'       => 12,
		'offCanvasCloseSize'           => 30,
		'offCanvasCloseBorderWidth'    => 0,
		'offCanvasCloseBorderColor'    => '',
		'offCanvasCloseBorderRadius'   => 8,

		// Off-Canvas → Trigger Button (style fields only).
		'offCanvasBtnBg'               => array('color' => '#F1F3F5', 'hover' => '#E9ECEF'),
		'offCanvasBtnColor'            => array('color' => '#444444', 'hover' => '#444444'),
		'offCanvasBtnFontSize'         => '',
		'offCanvasBtnFontWeight'       => '',
		'offCanvasBtnHeight'           => array('width' => '40', 'unit' => 'px'),
		'offCanvasBtnGap'              => 15,
		'offCanvasBtnSpacing'          => array('top' => '5', 'right' => '15', 'bottom' => '5', 'left' => '15', 'unit' => 'px'),
		'offCanvasBtnBorderWidth'      => 0,
		'offCanvasBtnBorderColor'      => '',
		'offCanvasBtnBorderRadius'     => 8,

		// Off-Canvas → Custom Content.
		'offCanvasAddCustomContent'    => false,
		'offCanvasCustomContentBefore' => '',
		'offCanvasCustomContentAfter'  => '',

		// Advanced tab (Max Height, Content).
		'controlMaxHeight'             => false,
		'accordionMaxHeight'           => 300,
		'accordionFullHeightExpandText' => 'Show More',
		'accordionFullHeightLessText'  => 'Show Less',
		'accordionFullHeightExpandIcon' => 'chevron',
		'beforeAccordion'              => '',
		'afterAccordion'               => '',
	);

	/**
	 * Resets Pro-only config keys to their free values when no Pro licence is
	 * active. Call it at every entry point that renders from a config array
	 * (accordion markup, standalone hamburger button, off-canvas panel/trigger).
	 *
	 * @param array $config Accordion config (camelCase keys).
	 * @return array
	 */
	public static function apply_pro_only_defaults(array $config): array
	{
		if (wpbean_me_is_pro()) {
			return $config;
		}
		foreach (self::PRO_ONLY_DEFAULTS as $key => $free_value) {
			if (null === $free_value) {
				unset($config[$key]);
			} else {
				$config[$key] = $free_value;
			}
		}
		return $config;
	}

	/**
	 * Builds the accordion markup from a config array directly, bypassing the
	 * DB/CPT resolution in wpbean_me_resolve_accordion(). Shared by the
	 * shortcode renderer above and the admin "preview" REST endpoint, which
	 * needs to render unsaved, in-progress config edits.
	 *
	 * @param int    $id             Accordion id (0 for an unsaved/new accordion).
	 * @param array  $config         Accordion config (camelCase keys).
	 * @param string $shortcode_skin Optional skin override, as passed via the shortcode attribute.
	 * @param int    $canonical_id   DB row id for the "Edit Accordion" link; defaults to $id.
	 * @param array  $atts           Raw shortcode atts, forwarded to the wpbean_me_*_accordion* hooks and template.
	 */
	public function render_accordion_markup(int $id, array $config, string $shortcode_skin = '', ?int $canonical_id = null, array $atts = array()): string
	{
		$edit_id = $canonical_id ?? $id;

		$config = self::apply_pro_only_defaults($config);

		$data_source = $config['dataSource'] ?? '';
		if ('' === $data_source) {
			return '';
		}

		$expand_all         = (bool) ($config['expandAll'] ?? false);
		$hamburger          = (bool) ($config['hamburger'] ?? false);
		$hamburger_type     = $config['hamburgerType'] ?? '';
		$hamburger_class    = $hamburger ? 'activated' : 'deactivated';
		$depth_spacing      = (bool) ($config['depthSpacing'] ?? false);
		$keyboard_a11y      = (bool) ($config['keyboardAccessibility'] ?? false);
		$control_max_height = (bool) ($config['controlMaxHeight'] ?? false);
		$hamburger_mobile   = (bool) ($config['hamburgerMobileOnly'] ?? false);
		$hamburger_mobile_breakpoint = (int) ($config['hamburgerMobileBreakpoint'] ?? 767) ?: 767;

		$click_effect       = wpbean_me_get_option('wpbean_me_click_effect');

		// Indicator Position moved from a global setting to a per-accordion config field
		// (Accordion → Indicator Icon). Configs saved before that change don't have
		// `indicatorPosition` yet, so fall back to the old global option.
		$indicator_position = $config['indicatorPosition'] ?? wpbean_me_get_option('wpbean_me_sub_menu_indicator_position', 'right');

		$skin = wpbean_me_resolve_skin($config, $shortcode_skin ?? '');

		// Legacy configs saved before the Indicator Icon Type setting existed relied on
		// the Simple skin's hardcoded CSS icon — preserve that look for them, while any
		// config that explicitly sets indicatorIconType (any skin) takes precedence.
		$indicator_icon_type = $config['indicatorIconType'] ?? ('simple' === $skin ? 'css' : 'svg');

		$wrapper_classes = array(
			'wpbean_me_accordion_wrapper',
			'wpbean_me_accordion_wrapper_' . esc_attr($id),
			'wpbean_me_accordion_wrapper_theme_' . esc_attr($skin),
			'wpbean_me_accordion_indicator_position_' . esc_attr($indicator_position),
			'wpbean_me_indicator_icon_type_' . esc_attr($indicator_icon_type),
			'wpbean_me_depth_spacing_' . esc_attr($depth_spacing ? 'yes' : 'no'),
			'wpbean_me_control_max_height_' . esc_attr($control_max_height ? 'yes' : 'no'),
		);

		if ($hamburger) {
			$wrapper_classes[] = 'wpbean_me_hamburger_' . esc_attr($hamburger_class);
			$wrapper_classes[] = 'wpbean_me_hamburger_location_' . esc_attr($hamburger_type);
		}
		if ('1' === $click_effect) {
			$wrapper_classes[] = 'wpbean_me_accordion_has_click_effect';
		}
		if ($hamburger_mobile) {
			$wrapper_classes[] = 'wpbean_me_hamburger_mobile_only';
		}

		$hamburger_animation = $config['hamburgerAnimation'] ?? '';
		$hamburger_speed     = $config['hamburgerSpeed'] ?? 0;
		$hamburger_btn_type  = $config['hamburgerBtnType'] ?? '';
		$hamburger_btn_align = $config['hamburgerBtnAlign'] ?? 'left';
		$hamburger_title     = $config['hamburgerTitle'] ?? '';
		$hamburger_position  = $config['hamburgerPosition'] ?? '';
		$hamburger_default_state = wp_is_mobile()
			? ($config['hamburgerDefaultStateMobileScreen'] ?? '')
			: ($config['hamburgerDefaultState'] ?? '');

		/**
		 * Filters the hamburger panel's initial state ('expanded'|'collapsed').
		 * The Gutenberg block forces 'expanded' in the editor so the menu is
		 * always visible there; the frontend keeps the configured state.
		 */
		$hamburger_default_state = apply_filters('wpbean_me_hamburger_default_state', $hamburger_default_state, $config, $id);

		$style_attr = $this->build_style_vars($config, $control_max_height, $hamburger);

		// accordion.css keys the hamburger panel's base styles (absolute
		// positioning) off these data attributes on the wrapper.
		// data-default_state lets accordion.css hide the panel on first paint
		// when it starts collapsed, instead of waiting for accordion.js to hide
		// it on DOMContentLoaded, which caused a visible layout-shift flash of
		// the expanded menu before JS ran.
		$hamburger_data_attr = '';
		if ($hamburger) {
			$hamburger_data_attr = ' data-animation="' . esc_attr($hamburger_animation) . '" data-hamburger_position="' . esc_attr($hamburger_position) . '" data-default_state="' . esc_attr($hamburger_default_state) . '"';
		}

		// The mobile breakpoint is configurable per accordion, so it can't be baked
		// into the compiled accordion.css — emit a scoped inline override instead,
		// keyed to this wrapper's unique id class.
		$hamburger_mobile_style = '';
		if ($hamburger_mobile) {
			$hamburger_mobile_style = sprintf(
				'<style>@media (max-width:%2$dpx){.wpbean_me_accordion_wrapper_%1$s .wpb-wmca-hamburger-button{display:inline-flex !important}}@media (min-width:%3$dpx){.wpbean_me_accordion_wrapper_%1$s .wpbean_me_accordion_inner{display:block !important}}</style>',
				esc_attr($id),
				$hamburger_mobile_breakpoint,
				$hamburger_mobile_breakpoint + 1
			);
		}

		// Build single JSON config for the wrapper — drives all JS auto-init
		$collapse_previous = (bool) ($config['collapsePrevious'] ?? false);
		if ($expand_all || $keyboard_a11y) {
			$collapse_previous = false;
		}

		// Which submenus should be forced open on page load — replaces the old
		// wpb_wcma_*_open_on/off CSS classes read by accordion.js.
		$open_mode = array('keepOpen' => true);

		// Defaults must mirror WPBean_ME_REST_Accordion_Settings_Controller::DEFAULTS —
		// on a site where Accordion Settings was never saved the option doesn't exist,
		// and the admin screen shows these defaults, so the frontend must too. Legacy
		// migrated values may be a native bool true rather than the string '1'.
		$is_on = static function (string $key, string $default): bool {
			return in_array(wpbean_me_get_option($key, $default), array('1', 1, true, 'on'), true);
		};

		switch ($data_source) {
			case 'menu':
				$open_mode['parentOpen']  = $is_on('menu_parent_open', '0');
				$open_mode['allLevels']   = $is_on('all_level_menu_open', '0');
				$open_mode['currentMenu'] = $is_on('current_menu_open', '1');
				break;
			case 'taxonomy':
				$open_mode['catParent']  = $is_on('cat_parent_open', '0');
				$open_mode['allCats']    = $is_on('all_cats_open', '0');
				$open_mode['currentCat'] = $is_on('current_cat_open', '1');
				break;
			case 'posts':
				$open_mode['postsParent']  = $is_on('posts_parent_open', '0');
				$open_mode['currentPost']  = $is_on('current_post_open', '1');
				if ($open_mode['postsParent']) {
					$collapse_previous = false;
				}
				break;
		}

		$wpbm_config = array(
			'id'            => $id,
			'accordion'     => $collapse_previous,
			'save'          => (bool) ($config['saveExpanded'] ?? false),
			'closeOnEsc'    => (bool) ($config['escClose'] ?? false),
			'duration'      => (int) ($config['accordionDuration'] ?? 400) ?: 400,
			'hoverTrigger'  => (bool) ($config['hoverTrigger'] ?? false),
			'triggerDelay'  => (int) ($config['hoverTriggerDelay'] ?? 300) ?: 300,
			'hoverCloseOnLeave' => (bool) ($config['hoverCloseOnLeave'] ?? true),
			'indicatorIcon' => wpbean_me_get_indicator_icon_html($config['indicatorIcon'] ?? 'plus-bold'),
			'keyboardA11y'  => $keyboard_a11y,
			'openMode'      => $open_mode,
			'clickEffect'   => '1' === $click_effect,
		);

		if ($hamburger) {
			$wpbm_config['hamburger'] = array(
				'animation'    => $hamburger_animation,
				'speed'        => (int) $hamburger_speed,
				'type'         => $hamburger_type,
				'defaultState' => $hamburger_default_state,
				'position'     => $config['hamburgerPosition'] ?? '',
				'mobileOnly'   => $hamburger_mobile,
			);
		}

		$config_attr = wp_json_encode($wpbm_config, JSON_HEX_QUOT | JSON_HEX_APOS);

		$hamburger_icon = apply_filters('wpbean_me_hamburger_icon', '<span class="wpb-wmca-hamburger-icon"></span>');

		ob_start();

		echo $hamburger_mobile_style; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

		// $hamburger_data_attr is built from esc_attr() values; $style_attr comes from wpbean_me_css_vars_style(), which escapes it.
		echo '<div class="' . esc_attr(implode(' ', $wrapper_classes)) . '" data-wpbm-config="' . esc_attr($config_attr) . '"' . $hamburger_data_attr . $style_attr . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

		$before_accordion = $config['beforeAccordion'] ?? '';
		if ($before_accordion) {
			echo apply_filters('wpbean_me_accordion_content', wp_kses_post($before_accordion)); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}

		do_action('wpbean_me_before_accordion_inner', $id, $atts);

		if ($hamburger && $hamburger_type === 'accordion_top') {
			printf(
				'<button class="%s">%s%s</button>',
				esc_attr(wpbean_me_hamburger_btn_classes($hamburger_btn_type, $hamburger_btn_align)),
				$hamburger_btn_type === 'icon_text' ? esc_html($hamburger_title) : '',
				$hamburger_icon // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			);
		}

		echo '<div class="wpbean_me_accordion_inner">';

		if ($expand_all) {
			$expand_all_text   = $config['expandAllText'] ?? __('Expand All', 'wpb-accordion-menu-or-category');
			$collapse_all_text = $config['collapseAllText'] ?? __('Collapse All', 'wpb-accordion-menu-or-category');

			$plus_icon  = '<svg viewBox="0 0 12 12" aria-hidden="true" focusable="false"><path d="M6 1.5v9M1.5 6h9" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" fill="none"/></svg>';
			$minus_icon = '<svg viewBox="0 0 12 12" aria-hidden="true" focusable="false"><path d="M1.5 6h9" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" fill="none"/></svg>';

			printf(
				'<div class="wpb-wmca-expand-collapse" role="group" aria-label="%1$s">'
					. '<button type="button" class="wpb-wmca-expand-collapse-btn wpb-wmca-collapse-all" data-wpbm-action="collapse"><span class="wpb-wmca-expand-collapse-icon">%2$s</span><span class="wpb-wmca-expand-collapse-text">%3$s</span></button>'
					. '<span class="wpb-wmca-expand-collapse-sep" aria-hidden="true"></span>'
					. '<button type="button" class="wpb-wmca-expand-collapse-btn wpb-wmca-expand-all" data-wpbm-action="expand"><span class="wpb-wmca-expand-collapse-icon">%4$s</span><span class="wpb-wmca-expand-collapse-text">%5$s</span></button>'
				. '</div>',
				esc_attr__('Expand or collapse all items', 'wpb-accordion-menu-or-category'),
				$minus_icon, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				esc_html($collapse_all_text),
				$plus_icon, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				esc_html($expand_all_text)
			);
		}

		do_action('wpbean_me_before_accordion', $id, $atts);

		wpbean_me_get_template(
			$data_source . '.php',
			array_merge(
				is_array($atts) ? $atts : array(),
				array(
					'id'             => $id,
					'config'         => $config,
					'canonical_id'   => $edit_id,
					'shortcode_skin' => $shortcode_skin ?? '',
				)
			)
		);

		do_action('wpbean_me_after_accordion', $id, $atts);

		echo '</div>';
		do_action('wpbean_me_after_accordion_inner', $id, $atts);

		$after_accordion = $config['afterAccordion'] ?? '';
		if ($after_accordion) {
			echo apply_filters('wpbean_me_accordion_content', wp_kses_post($after_accordion)); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}

		if ($control_max_height) {
			printf(
				'<div class="wpb-wmca-expand-full-height" data-id="%s" data-height="%s" data-more-text="%s" data-less-text="%s" role="button" tabindex="0" aria-expanded="false"><span class="wpb-wmca-expand-full-height-text">%s</span>%s</div>',
				esc_attr($id),
				esc_attr($config['accordionMaxHeight'] ?? ''),
				esc_html($config['accordionFullHeightExpandText'] ?? ''),
				esc_html($config['accordionFullHeightLessText'] ?? ''),
				esc_html($config['accordionFullHeightExpandText'] ?? ''),
				wpbean_me_get_expand_icon_html($config['accordionFullHeightExpandIcon'] ?? 'chevron') // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			);
		}

		echo '</div>';

		return ob_get_clean();
	}

	/**
	 * Builds the `style="--wpbm-x:v;..."` attribute for the accordion wrapper from
	 * the customizer config (colors, typography, spacing, max-height, hamburger).
	 * These become the values accordion.scss's var(--wpbm-x, skin-default) rules
	 * pick up — one code path drives both the real frontend and the admin preview
	 * iframe, since both render through this same method.
	 *
	 * @param array $config             Accordion config (camelCase keys).
	 * @param bool  $control_max_height Whether the "limit height" toggle is on.
	 * @param bool  $hamburger          Whether the hamburger trigger is enabled.
	 * @return string Empty string, or a leading-space-prefixed style="" attribute.
	 */
	private function build_style_vars(array $config, bool $control_max_height, bool $hamburger): string
	{
		$bg_colors     = is_array($config['bgColors'] ?? null) ? $config['bgColors'] : array();
		$text_colors   = is_array($config['textColors'] ?? null) ? $config['textColors'] : array();
		$border_colors = is_array($config['borderColors'] ?? null) ? $config['borderColors'] : array();

		$style_vars = array(
			// Colors
			'parent-bg'                 => $bg_colors['parent_bg_color'] ?? '',
			'parent-bg-hover'           => $bg_colors['parent_bg_hover'] ?? '',
			'child-bg'                  => $bg_colors['child_bg_color'] ?? '',
			'child-bg-hover'            => $bg_colors['child_bg_hover_color'] ?? '',
			'current-bg'                => $bg_colors['current_bg_color'] ?? '',
			'current-child-bg'          => $bg_colors['current_child_bg_color'] ?? '',
			'current-parent-bg'         => $bg_colors['current_parent_bg_color'] ?? '',

			'text-color'                => $text_colors['text_color'] ?? '',
			'text-color-hover'          => $text_colors['text_color_hover'] ?? '',
			'child-text-color'          => $text_colors['child_text_color'] ?? '',
			'child-text-color-hover'    => $text_colors['child_text_hover_color'] ?? '',
			'current-color'             => $text_colors['current_color'] ?? '',
			'current-child-color'       => $text_colors['current_child_color'] ?? '',
			'current-parent-color'      => $text_colors['current_parent_color'] ?? '',

			'border-color'               => $border_colors['border_color'] ?? '',
			'border-color-hover'         => $border_colors['border_color_hover'] ?? '',
			'child-border-color'         => $border_colors['child_border_color'] ?? '',
			'child-border-color-hover'   => $border_colors['child_border_color_hover'] ?? '',
			'current-border-color'      => $border_colors['current_border_color'] ?? '',
			'current-child-border-color' => $border_colors['current_child_border_color'] ?? '',

			// Typography
			'font-family'    => wpbean_me_get_option('wpbean_me_font_family', ''),
			'font-size'      => wpbean_me_css_length_value($config['fontSize'] ?? ''),
			'line-height'    => wpbean_me_css_length_value($config['lineHeight'] ?? ''),
			'font-weight'    => ! empty($config['fontWeight']) ? $config['fontWeight'] : '',
			'letter-spacing' => wpbean_me_css_length_value($config['letterSpacing'] ?? ''),
			'word-spacing'   => wpbean_me_css_length_value($config['wordSpacing'] ?? ''),
			'text-transform' => $config['textTransform'] ?? '',
			'icon-font-size' => wpbean_me_css_length_value($config['iconFontSize'] ?? ''),

			// Indicator icon (submenu expand/collapse) size — drives both the SVG
			// icon's width/height and the CSS icon's proportional bar sizing.
			'indicator-icon-size' => wpbean_me_css_length_value($config['indicatorIconSize'] ?? ''),

			// Indicator zone — the fixed-width absolute box the indicator icon
			// sits in (also reserved as left-side padding so it never overlaps
			// the item's own icon/text). See accordion.scss.
			'indicator-zone-width' => wpbean_me_css_length_value($config['indicatorZoneWidth'] ?? ''),

			// Max height
			'max-height' => $control_max_height && ! empty($config['accordionMaxHeight']) ? ((int) $config['accordionMaxHeight']) . 'px' : '',
		);

		$style_vars['item-padding']       = wpbean_me_css_box_value($config['spacing'] ?? array());
		$style_vars['child-item-padding'] = wpbean_me_css_box_value($config['childSpacing'] ?? array());

		if ($hamburger) {
			$hamburger_btn_bg    = is_array($config['hamburgerBtnBg'] ?? null) ? $config['hamburgerBtnBg'] : array();
			$hamburger_btn_color = is_array($config['hamburgerBtnColor'] ?? null) ? $config['hamburgerBtnColor'] : array();

			$style_vars['hamburger-btn-bg']          = $hamburger_btn_bg['color'] ?? '';
			$style_vars['hamburger-btn-bg-hover']    = $hamburger_btn_bg['hover'] ?? '';
			$style_vars['hamburger-btn-color']       = $hamburger_btn_color['color'] ?? '';
			$style_vars['hamburger-btn-color-hover'] = $hamburger_btn_color['hover'] ?? '';
			$style_vars['hamburger-btn-radius']       = wpbean_me_css_length_value($config['hamburgerBtnRadius'] ?? '');
			$style_vars['hamburger-icon-size']        = wpbean_me_css_length_value($config['hamburgerBtnIconSize'] ?? '');
			$style_vars['hamburger-btn-padding']      = wpbean_me_css_box_value($config['hamburgerBtnSpacing'] ?? array());
			$style_vars['hamburger-btn-margin']       = wpbean_me_css_box_value($config['hamburgerBtnMargin'] ?? array());
			$style_vars['hamburger-btn-zindex']       = $config['hamburgerBtnZindex'] ?? '';
			$style_vars['hamburger-absolute-width']   = wpbean_me_css_length_value($config['hamburgerAbsoluteWidth'] ?? array());
		}

		return wpbean_me_css_vars_style($style_vars);
	}

	/**
	 * [wpbean_me_hamburger_button id="X"] — standalone hamburger trigger button.
	 */
	public function render_hamburger_button_shortcode($atts): string
	{
		$this->enqueue_scripts();

		extract( // phpcs:ignore WordPress.PHP.DontExtract.extract_extract
			shortcode_atts(
				apply_filters('wpbean_me_hamburger_button_shortcode_atts', array('id' => '')),
				$atts
			)
		);

		$id       = absint($id);
		$resolved = wpbean_me_resolve_accordion($id);
		$config   = self::apply_pro_only_defaults($resolved['config']);

		$hamburger      = (bool) ($config['hamburger'] ?? false);
		$hamburger_type = $config['hamburgerType'] ?? '';

		if (! $hamburger || $hamburger_type !== 'custom_locations') {
			return '';
		}

		$hamburger_btn_type  = $config['hamburgerBtnType'] ?? '';
		$hamburger_btn_align = $config['hamburgerBtnAlign'] ?? 'left';
		$hamburger_icon      = apply_filters('wpbean_me_hamburger_icon', '<span class="wpb-wmca-hamburger-icon"></span>');

		$hamburger_btn_bg    = is_array($config['hamburgerBtnBg'] ?? null) ? $config['hamburgerBtnBg'] : array();
		$hamburger_btn_color = is_array($config['hamburgerBtnColor'] ?? null) ? $config['hamburgerBtnColor'] : array();

		$style_attr = wpbean_me_css_vars_style(
			array(
				'hamburger-btn-bg'          => $hamburger_btn_bg['color'] ?? '',
				'hamburger-btn-bg-hover'    => $hamburger_btn_bg['hover'] ?? '',
				'hamburger-btn-color'       => $hamburger_btn_color['color'] ?? '',
				'hamburger-btn-color-hover' => $hamburger_btn_color['hover'] ?? '',
				'hamburger-btn-radius'      => wpbean_me_css_length_value($config['hamburgerBtnRadius'] ?? ''),
				'hamburger-icon-size'       => wpbean_me_css_length_value($config['hamburgerBtnIconSize'] ?? ''),
				'hamburger-btn-padding'     => wpbean_me_css_box_value($config['hamburgerBtnSpacing'] ?? array()),
				'hamburger-btn-margin'      => wpbean_me_css_box_value($config['hamburgerBtnMargin'] ?? array()),
				'hamburger-btn-zindex'      => $config['hamburgerBtnZindex'] ?? '',
			)
		);

		return sprintf(
			'<button class="%s" data-wpbm-id="%s"%s>%s%s</button>',
			esc_attr(wpbean_me_hamburger_btn_classes($hamburger_btn_type, $hamburger_btn_align)),
			esc_attr($id),
			$style_attr, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			($hamburger_btn_type === 'icon_text' ? esc_html($config['hamburgerTitle'] ?? '') : ''),
			$hamburger_icon // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		);
	}
}
