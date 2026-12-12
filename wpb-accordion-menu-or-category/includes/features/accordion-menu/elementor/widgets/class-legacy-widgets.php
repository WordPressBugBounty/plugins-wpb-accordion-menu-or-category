<?php

use Elementor\Controls_Manager;

if (! defined('ABSPATH')) {
    exit;
}

/*
 * Hidden Elementor widgets that keep pages built with the legacy
 * "WPB Accordion Menu or Category" plugins rendering. Each one has the
 * legacy widget's name, control IDs and defaults (Elementor only stores
 * values that differ from a control's default) and renders through this
 * plugin's [wpb_menu_accordion] / [wpb_category_accordion] handlers, just
 * like the legacy widget rendered through its own shortcode.
 *
 * The two Pro widgets' register_controls() bodies are copied verbatim from
 * Pro 4.4.4 (text domain and skin list swapped) — including the style
 * controls, whose selectors still match this plugin's markup.
 */

/**
 * Pro "WPB Accordion Menu [ Deprecated ]" (wpb_accordion_menu_pro).
 */
class WPBean_ME_Elementor_Legacy_Pro_Menu_Widget extends WPBean_ME_Elementor_Legacy_Widget_Base
{
    public function get_name()
    {
        return 'wpb_accordion_menu_pro';
    }

    public function get_title()
    {
        return esc_html__('WPB Accordion Menu (Legacy)', 'wpb-accordion-menu-or-category');
    }

    public function is_reload_preview_required()
    {
        return true;
    }

    protected function register_controls() {

		$this->start_controls_section(
			'wpb_wmca_settings',
			array(
				'label' => esc_html__( 'Accordion Menu Settings', 'wpb-accordion-menu-or-category' ),
			)
		);

		$locations          = get_nav_menu_locations();
		$menu_locations[''] = esc_html__( 'Select a theme location', 'wpb-accordion-menu-or-category' );
		foreach ( $locations as $key => $location ) {
			if ( $location != 0 ) {
				$menu_locations[ $key ] = $key;
			}
		}

		$this->add_control(
			'theme_location',
			array(
				'label'   => esc_html__( 'Select a Theme Location', 'wpb-accordion-menu-or-category' ),
				'type'    => Controls_Manager::SELECT,
				'options' => $menu_locations,
			)
		);

		$nav_menus            = get_terms( 'nav_menu' );
		$nav_menu_options[''] = esc_html__( 'Select a Menu', 'wpb-accordion-menu-or-category' );
		foreach ( $nav_menus as $nav_menu ) {
			$nav_menu_options[ $nav_menu->slug ] = $nav_menu->name;
		}

		$this->add_control(
			'menu',
			array(
				'label'   => esc_html__( 'Or Select a Menu', 'wpb-accordion-menu-or-category' ),
				'type'    => Controls_Manager::SELECT,
				'options' => $nav_menu_options,
			)
		);

		$this->add_control(
			'accordion',
			array(
				'type'         => Controls_Manager::SWITCHER,
				'label'        => esc_html__( 'Close Previously Opened Accordion?', 'wpb-accordion-menu-or-category' ),
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'depth',
			array(
				'label'       => esc_html__( 'Menu Depth', 'wpb-accordion-menu-or-category' ),
				'description' => esc_html__( 'How many levels of the hierarchy are to be included where 0 means all.', 'wpb-accordion-menu-or-category' ),
				'type'        => Controls_Manager::NUMBER,
				'min'         => 0,
				'default'     => '0',
			)
		);

		$this->add_control(
			'theme',
			array(
				'label'   => esc_html__( 'Accordion Style', 'wpb-accordion-menu-or-category' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'dark',
				'options' => WPBean_ME_Accordion_Block::get_skins(),
			)
		);

		if ( class_exists( 'JCSubmenu' ) ) {
			$this->add_control(
				'jc_submenu',
				array(
					'type'         => Controls_Manager::SWITCHER,
					'label'        => esc_html__( 'Add support of JC Submenu?', 'wpb-accordion-menu-or-category' ),
					'return_value' => 'yes',
					'default'      => 'no',
				)
			);
		}

		$this->end_controls_section();
    }

    protected function render()
    {
        $settings = $this->get_settings_for_display();

        echo WPBean_ME_Elementor_Integration::$menu->render_shortcode([ // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- renderer output
            'theme'          => (string) ($settings['theme'] ?? '') ?: 'dark',
            'theme_location' => (string) ($settings['theme_location'] ?? ''),
            'menu'           => (string) ($settings['menu'] ?? ''),
            'accordion'      => (string) ($settings['accordion'] ?? ''),
            'depth'          => (string) ($settings['depth'] ?? '0'),
            'jc_submenu'     => (string) ($settings['jc_submenu'] ?? ''),
        ]);
    }
}

/**
 * Pro "WPB Accordion Categories [ Deprecated ]" (wpb_accordion_categories_pro).
 */
class WPBean_ME_Elementor_Legacy_Pro_Categories_Widget extends WPBean_ME_Elementor_Legacy_Widget_Base
{
    public function get_name()
    {
        return 'wpb_accordion_categories_pro';
    }

    public function get_title()
    {
        return esc_html__('WPB Accordion Categories (Legacy)', 'wpb-accordion-menu-or-category');
    }

    public function is_reload_preview_required()
    {
        return true;
    }

    protected function register_controls() {

		$taxonomies           = get_taxonomies( array( 'public' => true ) );
		$taxonomy_options[''] = esc_html__( 'Select a Taxonomy', 'wpb-accordion-menu-or-category' );
		$exclude              = array( 'post_format', 'product_shipping_class' );

		foreach ( $taxonomies as $taxonomy ) {
			if ( in_array( $taxonomy, $exclude ) ) {
				continue;
			}
			$taxonomy_options[ $taxonomy ] = $taxonomy;
		}

		$taxonomies_object = get_taxonomies( array( 'public' => true ), 'objects' );

		$post_types = get_post_types(
			apply_filters(
				'wpb_wmca_get_post_types_args',
				array(
					'public'              => true,
					'exclude_from_search' => false,
				)
			)
		);
		foreach ( $post_types as $post_type ) {
			$post_types_options[ $post_type ] = $post_type;
		}

		$this->start_controls_section(
			'wpb_wmca_cat_basic_settings',
			array(
				'label' => esc_html__( 'Accordion Basic Settings', 'wpb-accordion-menu-or-category' ),
			)
		);

		$this->add_control(
			'theme',
			array(
				'label'   => esc_html__( 'Accordion Style', 'wpb-accordion-menu-or-category' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'dark',
				'options' => WPBean_ME_Accordion_Block::get_skins(),
			)
		);

		$this->add_control(
			'taxonomy',
			array(
				'label'   => esc_html__( 'Select a Taxonomy', 'wpb-accordion-menu-or-category' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'category',
				'options' => $taxonomy_options,
			)
		);

		$this->add_control(
			'orderby',
			array(
				'label'   => esc_html__( 'Taxonomy Orderby', 'wpb-accordion-menu-or-category' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'name',
				'options' => array(
					'ID'         => esc_html__( 'ID', 'wpb-accordion-menu-or-category' ),
					'name'       => esc_html__( 'name', 'wpb-accordion-menu-or-category' ),
					'slug'       => esc_html__( 'slug', 'wpb-accordion-menu-or-category' ),
					'count'      => esc_html__( 'count', 'wpb-accordion-menu-or-category' ),
					'term_group' => esc_html__( 'term_group', 'wpb-accordion-menu-or-category' ),
					'menu_order' => esc_html__( 'menu_order', 'wpb-accordion-menu-or-category' ),
				),
			)
		);

		$this->add_control(
			'order',
			array(
				'label'   => esc_html__( 'Taxonomy Order', 'wpb-accordion-menu-or-category' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'ASC',
				'options' => array(
					'ASC'  => esc_html__( 'ASC', 'wpb-accordion-menu-or-category' ),
					'DESC' => esc_html__( 'DESC', 'wpb-accordion-menu-or-category' ),
				),
			)
		);

		$this->add_control(
			'hide_empty',
			array(
				'label'        => esc_html__( 'Hide Empty', 'wpb-accordion-menu-or-category' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => esc_html__( 'Yes', 'wpb-accordion-menu-or-category' ),
				'label_off'    => esc_html__( 'No', 'wpb-accordion-menu-or-category' ),
				'return_value' => 'yes',
				'default'      => 'no',
			)
		);

		$this->add_control(
			'accordion',
			array(
				'label'        => esc_html__( 'Close previously opened accordion', 'wpb-accordion-menu-or-category' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => esc_html__( 'Yes', 'wpb-accordion-menu-or-category' ),
				'label_off'    => esc_html__( 'No', 'wpb-accordion-menu-or-category' ),
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'number',
			array(
				'label'   => esc_html__( 'Number of categories', 'wpb-accordion-menu-or-category' ),
				'type'    => Controls_Manager::NUMBER,
				'min'     => 0,
				'step'    => 1,
				'default' => 0,
			)
		);

		$this->add_control(
			'depth',
			array(
				'label'       => esc_html__( 'Category Depth', 'wpb-accordion-menu-or-category' ),
				'description' => esc_html__( 'Category depth, Set 0 to show all.', 'wpb-accordion-menu-or-category' ),
				'type'        => Controls_Manager::NUMBER,
				'min'         => 0,
				'step'        => 1,
				'default'     => 0,
			)
		);

		$this->end_controls_section();

		$this->start_controls_section(
			'wpb_wmca_cat_advanced_settings',
			array(
				'label' => esc_html__( 'Accordion Advanced Settings', 'wpb-accordion-menu-or-category' ),
			)
		);

		foreach ( $taxonomies_object as $taxonomy => $object ) {
			if ( ! isset( $object->object_type[0] ) || in_array( $object->name, $exclude ) ) {
				continue;
			}

			$this->add_control(
				$taxonomy . '_exclude_ids',
				array(
					'label'       => esc_html__( 'Exclude ', 'wpb-accordion-menu-or-category' ) . $object->label,
					'type'        => Controls_Manager::SELECT2,
					'label_block' => true,
					'multiple'    => true,
					'object_type' => $taxonomy,
					'options'     => wp_list_pluck(
						get_terms(
							array(
								'taxonomy'   => $taxonomy,
								'hide_empty' => false,
								'orderby'    => 'menu_order',
							)
						),
						'name',
						'term_id'
					),
					'condition'   => array(
						'taxonomy' => $object->name,
					),
				)
			);
		}

		foreach ( $taxonomies_object as $taxonomy => $object ) {
			if ( ! isset( $object->object_type[0] ) || in_array( $object->name, $exclude ) ) {
				continue;
			}

			$this->add_control(
				$taxonomy . '_include_ids',
				array(
					'label'       => esc_html__( 'Include ', 'wpb-accordion-menu-or-category' ) . $object->label,
					'type'        => Controls_Manager::SELECT2,
					'label_block' => true,
					'multiple'    => true,
					'object_type' => $taxonomy,
					'options'     => wp_list_pluck(
						get_terms(
							array(
								'taxonomy'   => $taxonomy,
								'hide_empty' => false,
								'orderby'    => 'menu_order',
							)
						),
						'name',
						'term_id'
					),
					'condition'   => array(
						'taxonomy' => $object->name,
					),
				)
			);
		}

		foreach ( $taxonomies_object as $taxonomy => $object ) {
			if ( ! isset( $object->object_type[0] ) || in_array( $object->name, $exclude ) ) {
				continue;
			}

			$this->add_control(
				$taxonomy . '_child_of',
				array(
					'label'       => esc_html__( 'Show Only Child of ', 'wpb-accordion-menu-or-category' ) . $object->label,
					'type'        => Controls_Manager::SELECT2,
					'label_block' => true,
					'multiple'    => false,
					'object_type' => $taxonomy,
					'options'     => wp_list_pluck(
						get_terms(
							array(
								'taxonomy'   => $taxonomy,
								'hide_empty' => false,
								'orderby'    => 'menu_order',
							)
						),
						'name',
						'term_id'
					),
					'condition'   => array(
						'taxonomy' => $object->name,
					),
				)
			);
		}

		$this->add_control(
			'show_count',
			array(
				'label'        => esc_html__( 'Show Count', 'wpb-accordion-menu-or-category' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => esc_html__( 'Show', 'wpb-accordion-menu-or-category' ),
				'label_off'    => esc_html__( 'Hide', 'wpb-accordion-menu-or-category' ),
				'return_value' => 'yes',
				'default'      => 'no',
			)
		);

		$this->add_control(
			'show_icon',
			array(
				'label'        => esc_html__( 'Show Category Icons', 'wpb-accordion-menu-or-category' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => esc_html__( 'Yes', 'wpb-accordion-menu-or-category' ),
				'label_off'    => esc_html__( 'No', 'wpb-accordion-menu-or-category' ),
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'only_child',
			array(
				'label'        => esc_html__( 'Show only child items of a active category', 'wpb-accordion-menu-or-category' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => esc_html__( 'Yes', 'wpb-accordion-menu-or-category' ),
				'label_off'    => esc_html__( 'No', 'wpb-accordion-menu-or-category' ),
				'return_value' => 'yes',
				'default'      => 'no',
			)
		);

		$this->add_control(
			'hierarchical',
			array(
				'label'        => esc_html__( 'Display all subcategories in the same level', 'wpb-accordion-menu-or-category' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => esc_html__( 'Yes', 'wpb-accordion-menu-or-category' ),
				'label_off'    => esc_html__( 'No', 'wpb-accordion-menu-or-category' ),
				'return_value' => 'yes',
				'default'      => 'no',
			)
		);

		$this->end_controls_section();

		$this->start_controls_section(
			'wpb_wmca_show_posts',
			array(
				'label' => esc_html__( 'Show Post', 'wpb-accordion-menu-or-category' ),
			)
		);

		$this->add_control(
			'show_posts',
			array(
				'label'        => esc_html__( 'Show Category Posts?', 'wpb-accordion-menu-or-category' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => esc_html__( 'Yes', 'wpb-accordion-menu-or-category' ),
				'label_off'    => esc_html__( 'No', 'wpb-accordion-menu-or-category' ),
				'return_value' => 'yes',
				'default'      => 'no',
			)
		);

		$this->add_control(
			'post_type',
			array(
				'label'       => esc_html__( 'Select a Post Type', 'wpb-accordion-menu-or-category' ),
				'description' => esc_html__( 'Post type that associated with the taxonomy you selected.', 'wpb-accordion-menu-or-category' ),
				'type'        => Controls_Manager::SELECT,
				'default'     => 'post',
				'options'     => $post_types_options,
				'condition'   => array(
					'show_posts' => 'yes',
				),
			)
		);

		$this->add_control(
			'numberposts',
			array(
				'label'   => esc_html__( 'Number of Posts', 'wpb-accordion-menu-or-category' ),
				'type'    => Controls_Manager::NUMBER,
				'min'     => 0,
				'step'    => 1,
				'default' => 3,
			)
		);

		$this->add_control(
			'only_top_cats_with_posts',
			array(
				'label'        => esc_html__( 'Show only top level categories with posts?', 'wpb-accordion-menu-or-category' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => esc_html__( 'Yes', 'wpb-accordion-menu-or-category' ),
				'label_off'    => esc_html__( 'No', 'wpb-accordion-menu-or-category' ),
				'return_value' => 'yes',
				'default'      => 'no',
				'condition'    => array(
					'show_posts' => 'yes',
				),
			)
		);

		$this->end_controls_section();

		$this->start_controls_section(
			'wpb_wmca_cat_style',
			array(
				'label' => esc_html__( 'Style Settings', 'wpb-accordion-menu-or-category' ),
			)
		);

		$this->add_control(
			'background_color',
			array(
				'label'     => esc_html__( 'Background Color', 'wpb-accordion-menu-or-category' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#3b424d',
				'selectors' => array(
					'{{WRAPPER}} .wpb_category_n_menu_accordion > ul > li > a' => 'background: {{VALUE}}',
				),
			)
		);

		$this->add_control(
			'background_color_hover',
			array(
				'label'     => esc_html__( 'Background Color Hover', 'wpb-accordion-menu-or-category' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#383F4A',
				'selectors' => array(
					'{{WRAPPER}} .wpb_category_n_menu_accordion > ul > li > a:hover' => 'background: {{VALUE}}',
				),
			)
		);

		$this->add_control(
			'child_background_color',
			array(
				'label'     => esc_html__( 'Child Background Color', 'wpb-accordion-menu-or-category' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#383838',
				'selectors' => array(
					'{{WRAPPER}} .wpb_category_n_menu_accordion ul > li li' => 'background: {{VALUE}}',
				),
			)
		);

		$this->add_control(
			'child_background_color_hover',
			array(
				'label'     => esc_html__( 'Child Background Color Hover', 'wpb-accordion-menu-or-category' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#383838',
				'selectors' => array(
					'{{WRAPPER}} .wpb_category_n_menu_accordion ul > li li > a:hover' => 'background: {{VALUE}}',
				),
			)
		);

		$this->add_control(
			'text_color',
			array(
				'label'     => esc_html__( 'Text Color', 'wpb-accordion-menu-or-category' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#f5f5f5',
				'selectors' => array(
					'{{WRAPPER}} .wpb_category_n_menu_accordion > ul > li a' => 'color: {{VALUE}}!important',
					'{{WRAPPER}} .wpb_category_n_menu_accordion > ul > li a:visited' => 'color: {{VALUE}}!important',
				),
			)
		);

		$this->add_control(
			'text_color_hover',
			array(
				'label'     => esc_html__( 'Text Color Hover', 'wpb-accordion-menu-or-category' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#f5f5f5',
				'selectors' => array(
					'{{WRAPPER}} .wpb_category_n_menu_accordion > ul > li a:hover' => 'color: {{VALUE}}!important',
				),
			)
		);

		$this->add_control(
			'border_color',
			array(
				'label'     => esc_html__( 'Border Color', 'wpb-accordion-menu-or-category' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#414956',
				'selectors' => array(
					'{{WRAPPER}} .wpb_category_n_menu_accordion > ul > li > a' => 'border-bottom-color: {{VALUE}}!important',
					'{{WRAPPER}} .wpb_category_n_menu_accordion > ul ul li > a' => 'border-bottom-color: {{VALUE}}!important',
					'{{WRAPPER}} .wpb_category_n_menu_accordion > ul ul ul li > a' => 'border-bottom-color: {{VALUE}}!important',
					'{{WRAPPER}} .wpb_category_n_menu_accordion > ul > li li:hover > a' => 'border-left-color: {{VALUE}}!important',
					'{{WRAPPER}} .wpb_category_n_menu_accordion li.wpb-submenu-indicator-minus > a' => 'border-left-color: {{VALUE}}!important',
				),
			)
		);

		$this->add_control(
			'border_color_hover',
			array(
				'label'     => esc_html__( 'Border Color Hover', 'wpb-accordion-menu-or-category' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#414956',
				'selectors' => array(
					'{{WRAPPER}} .wpb_category_n_menu_accordion > ul > li > a:hover' => 'border-bottom-color: {{VALUE}}!important',
					'{{WRAPPER}} .wpb_category_n_menu_accordion > ul ul li > a:hover' => 'border-bottom-color: {{VALUE}}!important',
					'{{WRAPPER}} .wpb_category_n_menu_accordion > ul ul ul li > a:hover' => 'border-bottom-color: {{VALUE}}!important',
					'{{WRAPPER}} .wpb_category_n_menu_accordion > ul > li li:hover > a:hover' => 'border-left-color: {{VALUE}}!important',
					'{{WRAPPER}} .wpb_category_n_menu_accordion li.wpb-submenu-indicator-minus > a:hover' => 'border-left-color: {{VALUE}}!important',
				),
			)
		);

		$this->add_control(
			'current_border_color',
			array(
				'label'     => esc_html__( 'Current Item Border Color', 'wpb-accordion-menu-or-category' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .wpb_category_n_menu_accordion > ul li.current-cat > a' => 'border-bottom-color: {{VALUE}}!important',
					'{{WRAPPER}} .wpb_category_n_menu_accordion > ul li.current-menu-item > a' => 'border-bottom-color: {{VALUE}}!important',
					'{{WRAPPER}} .wpb_category_n_menu_accordion > ul li.wpb-wcma-current-post > a' => 'border-bottom-color: {{VALUE}}!important',
					'{{WRAPPER}} .wpb_category_n_menu_accordion > ul li.current-cat > a' => 'border-left-color: {{VALUE}}!important',
					'{{WRAPPER}} .wpb_category_n_menu_accordion > ul li.current-menu-item > a' => 'border-left-color: {{VALUE}}!important',
					'{{WRAPPER}} .wpb_category_n_menu_accordion > ul li.wpb-wcma-current-post > a' => 'border-left-color: {{VALUE}}!important',
				),
			)
		);

		$this->add_control(
			'current_color',
			array(
				'label'     => esc_html__( 'Current Item Color', 'wpb-accordion-menu-or-category' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .wpb_category_n_menu_accordion > ul li.current-cat > a' => 'color: {{VALUE}}!important',
					'{{WRAPPER}} .wpb_category_n_menu_accordion > ul li.current-menu-item > a' => 'color: {{VALUE}}!important',
					'{{WRAPPER}} .wpb_category_n_menu_accordion > ul li.wpb-wcma-current-post > a' => 'color: {{VALUE}}!important',
				),
			)
		);

		$this->add_control(
			'current_bg_color',
			array(
				'label'     => esc_html__( 'Current Item Background Color', 'wpb-accordion-menu-or-category' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .wpb_category_n_menu_accordion > ul li.current-cat > a' => 'background-color: {{VALUE}}!important',
					'{{WRAPPER}} .wpb_category_n_menu_accordion > ul li.current-menu-item > a' => 'background-color: {{VALUE}}!important',
					'{{WRAPPER}} .wpb_category_n_menu_accordion > ul li.wpb-wcma-current-post > a' => 'background-color: {{VALUE}}!important',
				),
			)
		);

		$this->end_controls_section();
    }

    protected function render()
    {
        $settings = $this->get_settings_for_display();
        $taxonomy = (string) ($settings['taxonomy'] ?? 'category');
        $exclude  = $settings[$taxonomy . '_exclude_ids'] ?? [];
        $include  = $settings[$taxonomy . '_include_ids'] ?? [];

        echo WPBean_ME_Elementor_Integration::$category->render_shortcode([ // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- renderer output
            'theme'                    => (string) ($settings['theme'] ?? '') ?: 'dark',
            'taxonomy'                 => $taxonomy,
            'exclude'                  => is_array($exclude) ? implode(', ', array_map('absint', $exclude)) : (string) $exclude,
            'include'                  => is_array($include) ? implode(', ', array_map('absint', $include)) : (string) $include,
            'child_of'                 => (string) ($settings[$taxonomy . '_child_of'] ?? ''),
            'orderby'                  => (string) ($settings['orderby'] ?? 'name'),
            'order'                    => (string) ($settings['order'] ?? 'ASC'),
            'show_count'               => (string) ($settings['show_count'] ?? ''),
            'hide_empty'               => (string) ($settings['hide_empty'] ?? ''),
            'show_icon'                => (string) ($settings['show_icon'] ?? ''),
            'only_child'               => (string) ($settings['only_child'] ?? ''),
            'hierarchical'             => (string) ($settings['hierarchical'] ?? ''),
            'number'                   => (string) ($settings['number'] ?? '0'),
            'depth'                    => (string) ($settings['depth'] ?? '0'),
            'accordion'                => (string) ($settings['accordion'] ?? ''),
            'show_posts'               => (string) ($settings['show_posts'] ?? ''),
            'only_top_cats_with_posts' => (string) ($settings['only_top_cats_with_posts'] ?? ''),
            'post_type'                => (string) ($settings['post_type'] ?? 'post'),
            'numberposts'              => (string) ($settings['numberposts'] ?? '3'),
        ]);
    }
}

/**
 * Free "WPB Accordion Menu [Deprecated]" (wpb-accordion-menu).
 */
class WPBean_ME_Elementor_Legacy_Free_Menu_Widget extends WPBean_ME_Elementor_Legacy_Widget_Base
{
    public function get_name()
    {
        return 'wpb-accordion-menu';
    }

    public function get_title()
    {
        return esc_html__('WPB Accordion Menu (Legacy, free)', 'wpb-accordion-menu-or-category');
    }

    protected function register_controls()
    {
        $menus = ['' => esc_html__('Select a menu', 'wpb-accordion-menu-or-category')];
        foreach ((array) get_terms(['taxonomy' => 'nav_menu', 'hide_empty' => false]) as $menu) {
            if ($menu instanceof WP_Term) {
                $menus[$menu->slug] = $menu->slug;
            }
        }

        $this->start_controls_section('section_content', [
            'label' => esc_html__('Content', 'wpb-accordion-menu-or-category'),
        ]);

        $this->add_control('title', [
            'label' => esc_html__('Title', 'wpb-accordion-menu-or-category'),
            'type'  => Controls_Manager::TEXT,
        ]);

        $this->add_control('menu', [
            'label'   => esc_html__('Select a menu', 'wpb-accordion-menu-or-category'),
            'type'    => Controls_Manager::SELECT,
            'options' => $menus,
            'default' => '',
        ]);

        $this->add_control('accordion', [
            'label'        => esc_html__('Close Previously Opened Accordion Item', 'wpb-accordion-menu-or-category'),
            'type'         => Controls_Manager::SWITCHER,
            'label_on'     => esc_html__('Yes', 'wpb-accordion-menu-or-category'),
            'label_off'    => esc_html__('No', 'wpb-accordion-menu-or-category'),
            'return_value' => 'yes',
            'default'      => 'yes',
        ]);

        $this->end_controls_section();
    }

    protected function render()
    {
        $settings = $this->get_settings_for_display();

        echo '<div class="wpb-wmca-elementor-widget">';
        if (! empty($settings['title'])) {
            printf('<h3>%s</h3>', esc_html($settings['title']));
        }
        echo WPBean_ME_Elementor_Integration::$menu->render_shortcode([ // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- renderer output
            'menu'      => (string) ($settings['menu'] ?? ''),
            'accordion' => (string) ($settings['accordion'] ?? ''),
        ]);
        echo '</div>';
    }
}

/**
 * Free "WPB Accordion Categories [Deprecated]" (wpb-accordion-categories).
 */
class WPBean_ME_Elementor_Legacy_Free_Categories_Widget extends WPBean_ME_Elementor_Legacy_Widget_Base
{
    public function get_name()
    {
        return 'wpb-accordion-categories';
    }

    public function get_title()
    {
        return esc_html__('WPB Accordion Categories (Legacy, free)', 'wpb-accordion-menu-or-category');
    }

    protected function register_controls()
    {
        $taxonomies = ['category' => 'category'];
        foreach (get_taxonomies(['public' => true, '_builtin' => false]) as $taxonomy) {
            $taxonomies[$taxonomy] = $taxonomy;
        }

        $this->start_controls_section('section_content', [
            'label' => esc_html__('Content', 'wpb-accordion-menu-or-category'),
        ]);

        $this->add_control('title', [
            'label' => esc_html__('Title', 'wpb-accordion-menu-or-category'),
            'type'  => Controls_Manager::TEXT,
        ]);

        $this->add_control('taxonomy', [
            'label'   => esc_html__('Taxonomy', 'wpb-accordion-menu-or-category'),
            'type'    => Controls_Manager::SELECT,
            'options' => $taxonomies,
            'default' => 'category',
        ]);

        $this->add_control('orderby', [
            'label'   => esc_html__('Order By', 'wpb-accordion-menu-or-category'),
            'type'    => Controls_Manager::SELECT,
            'options' => [
                'ID'         => 'ID',
                'name'       => 'name',
                'slug'       => 'slug',
                'count'      => 'count',
                'term_group' => 'term_group',
                'menu_order' => 'menu_order',
            ],
            'default' => 'name',
        ]);

        $this->add_control('order', [
            'label'   => esc_html__('Order', 'wpb-accordion-menu-or-category'),
            'type'    => Controls_Manager::SELECT,
            'options' => ['ASC' => 'ASC', 'DESC' => 'DESC'],
            'default' => 'ASC',
        ]);

        $this->add_control('show_count', [
            'label'        => esc_html__('Show Post Count', 'wpb-accordion-menu-or-category'),
            'type'         => Controls_Manager::SWITCHER,
            'label_on'     => esc_html__('Show', 'wpb-accordion-menu-or-category'),
            'label_off'    => esc_html__('Hide', 'wpb-accordion-menu-or-category'),
            'return_value' => 'yes',
            'default'      => 'no',
        ]);

        $this->add_control('hide_empty', [
            'label'        => esc_html__('Hide Empty Categories', 'wpb-accordion-menu-or-category'),
            'type'         => Controls_Manager::SWITCHER,
            'label_on'     => esc_html__('Yes', 'wpb-accordion-menu-or-category'),
            'label_off'    => esc_html__('No', 'wpb-accordion-menu-or-category'),
            'return_value' => 'yes',
            'default'      => 'no',
        ]);

        $this->add_control('accordion', [
            'label'        => esc_html__('Close Previously Opened Accordion Item', 'wpb-accordion-menu-or-category'),
            'type'         => Controls_Manager::SWITCHER,
            'label_on'     => esc_html__('Yes', 'wpb-accordion-menu-or-category'),
            'label_off'    => esc_html__('No', 'wpb-accordion-menu-or-category'),
            'return_value' => 'yes',
            'default'      => 'yes',
        ]);

        $this->end_controls_section();
    }

    protected function render()
    {
        $settings = $this->get_settings_for_display();

        echo '<div class="wpb-wmca-elementor-widget">';
        if (! empty($settings['title'])) {
            printf('<h3>%s</h3>', esc_html($settings['title']));
        }
        // The free plugin's [wpb_category_accordion] always nested
        // sub-categories (`hierarchical="no"` — Pro's inverted flag — means
        // nested) and had no icons.
        echo WPBean_ME_Elementor_Integration::$category->render_shortcode([ // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- renderer output
            'taxonomy'     => (string) ($settings['taxonomy'] ?? 'category'),
            'orderby'      => (string) ($settings['orderby'] ?? 'name'),
            'order'        => (string) ($settings['order'] ?? 'ASC'),
            'show_count'   => (string) ($settings['show_count'] ?? ''),
            'hide_empty'   => (string) ($settings['hide_empty'] ?? ''),
            'accordion'    => (string) ($settings['accordion'] ?? ''),
            'hierarchical' => 'no',
            'show_icon'    => 'no',
        ]);
        echo '</div>';
    }
}
