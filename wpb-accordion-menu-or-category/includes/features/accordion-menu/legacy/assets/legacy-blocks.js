/**
 * Legacy "WPB Accordion Menu or Category" blocks — editor side.
 *
 * Hand-written (no build step). Registered by WPBean_ME_Legacy_Compat.
 *
 * Both legacy blocks were static: their saved HTML is
 *   <div>[wpb_wmca_accordion_pro id="12" title="Sidebar"]</div>
 * which keeps rendering on the front end through the shortcode. They're
 * registered again here, with the exact same attributes and save() output,
 * so posts that contain them open in the editor without "This block contains
 * unexpected or invalid content" — plus a one-click convert to the new blocks.
 * Hidden from the inserter.
 */
(function (wp) {
	'use strict';

	if (!wp || !wp.blocks || !wp.element) {
		return;
	}

	var el = wp.element.createElement;
	var __ = wp.i18n.__;
	var registerBlockType = wp.blocks.registerBlockType;
	var createBlock = wp.blocks.createBlock;
	var getBlockType = wp.blocks.getBlockType;
	var Button = wp.components.Button;
	var useBlockProps = wp.blockEditor && wp.blockEditor.useBlockProps;

	var NEW_ACCORDION_BLOCK = 'wpbean-menu-extender/accordion-menu';
	var NEW_OFFCANVAS_BLOCK = 'wpbean-menu-extender/offcanvas-button';

	var attributes = {
		id: { type: 'integer' },
		title: { type: 'string' },
	};

	/**
	 * Mirrors the legacy save(): attributes, else the first item of the
	 * localized list (window.wpbwmca / window.wpbwmcaoffcanvastrigger).
	 */
	function resolve(attrs, listGlobal) {
		var list = (window[listGlobal] && window[listGlobal].ShortCodes) || [];
		var first = list[0];
		return {
			id: attrs.id !== null && attrs.id !== undefined ? attrs.id : first ? first.id : undefined,
			title: attrs.title !== null && attrs.title !== undefined ? attrs.title : first ? first.title : undefined,
		};
	}

	function findTitle(id, listGlobal) {
		var list = (window[listGlobal] && window[listGlobal].ShortCodes) || [];
		for (var i = 0; i < list.length; i++) {
			if (parseInt(list[i].id, 10) === parseInt(id, 10)) {
				return list[i].title;
			}
		}
		return '';
	}

	function makeLegacyBlock(name, opts) {
		registerBlockType(name, {
			apiVersion: 2,
			title: opts.title,
			description: __('Block from the old WPB Accordion Menu or Category plugin. It keeps working; convert it to the new block any time.', 'wpb-accordion-menu-or-category'),
			category: 'widgets',
			icon: 'list-view',
			attributes: attributes,
			supports: { inserter: false, html: false, reusable: false },

			transforms: {
				to: [
					{
						type: 'block',
						blocks: [opts.newBlock],
						isMatch: function () {
							return !!getBlockType(opts.newBlock);
						},
						transform: function (attrs) {
							return createBlock(opts.newBlock, { accordionId: parseInt(attrs.id, 10) || 0 });
						},
					},
				],
			},

			edit: function (props) {
				var resolved = resolve(props.attributes, opts.listGlobal);
				var title = resolved.title || findTitle(resolved.id, opts.listGlobal);
				var canConvert = !!getBlockType(opts.newBlock);
				var blockProps = useBlockProps ? useBlockProps({ className: 'wpbean-me-legacy-block' }) : { className: 'wpbean-me-legacy-block' };

				blockProps.style = Object.assign({}, blockProps.style, {
					padding: '16px',
					border: '1px dashed #5b6af0',
					borderRadius: '4px',
					background: '#f6f7fe',
					fontSize: '13px',
				});

				return el(
					'div',
					blockProps,
					el('strong', null, opts.title),
					el(
						'p',
						{ style: { margin: '6px 0 10px' } },
						resolved.id
							? (title ? title + ' ' : '') + '(#' + resolved.id + ')'
							: __('No accordion selected.', 'wpb-accordion-menu-or-category')
					),
					el(
						'p',
						{ style: { margin: '0 0 10px', color: '#50575e' } },
						__('This block was added with the old WPB Accordion Menu or Category plugin and still works on your site.', 'wpb-accordion-menu-or-category')
					),
					canConvert &&
						el(
							Button,
							{
								variant: 'primary',
								onClick: function () {
									wp.data
										.dispatch('core/block-editor')
										.replaceBlocks(props.clientId, createBlock(opts.newBlock, { accordionId: parseInt(resolved.id, 10) || 0 }));
								},
							},
							__('Convert to the new block', 'wpb-accordion-menu-or-category')
						)
				);
			},

			// Must stay byte-identical to the legacy plugin's save().
			save: function (props) {
				var resolved = resolve(props.attributes, opts.listGlobal);
				return el('div', null, '[' + opts.shortcode + ' id="', resolved.id, '" title="', resolved.title, '"]');
			},
		});
	}

	makeLegacyBlock('wpb-accordion-menu-or-category-pro/wpb-wmca-shortcode-selector', {
		title: __('WPB Accordion (Legacy)', 'wpb-accordion-menu-or-category'),
		shortcode: 'wpb_wmca_accordion_pro',
		listGlobal: 'wpbwmca',
		newBlock: NEW_ACCORDION_BLOCK,
	});

	makeLegacyBlock('wpb-accordion-menu-or-category-pro/wpb-wmca-offcanvas-trigger-shortcode-selector', {
		title: __('WPB Off-Canvas Trigger (Legacy)', 'wpb-accordion-menu-or-category'),
		shortcode: 'wpb_wmca_offcanvas_button',
		listGlobal: 'wpbwmcaoffcanvastrigger',
		newBlock: NEW_OFFCANVAS_BLOCK,
	});
})(window.wp);
