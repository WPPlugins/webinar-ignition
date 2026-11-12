/**
 * WebinarIgnition — WI shortcode label in the block editor canvas.
 *
 * The core/shortcode block shows its own editor UI (a plain textarea with the
 * raw shortcode) and never calls the PHP render pipeline, so a render_block
 * filter cannot reach the canvas. The WI shortcodes are saved without their own
 * label, so in the editor several blocks just read "Shortcode" and the host
 * cannot tell which WI block (`reg_video_area`, `reg_optin_section`, …) is which.
 *
 * This editor-only filter appends the same grey WI card the PHP side uses
 * (webinarignition_builder_shortcode_placeholder_html) below a WI shortcode
 * block — the block itself stays editable. It never touches the frontend.
 */
(function () {
	'use strict';

	if (!window.wp || !wp.hooks || !wp.element || !wp.compose || !wp.components) {
		return;
	}

	var el = wp.element.createElement;
	var Fragment = wp.element.Fragment;

	var WI_MARKER = 'wi_webinar_block';

	function readShortcodeText(props) {
		if (!props) {
			return '';
		}
		var attrs = props.attributes || {};
		return String(attrs.text || '');
	}

	function parseWiShortcode(text) {
		var m = text.match(/\[wi_webinar_block\b([^\]]*)\]/i);
		if (!m) {
			return null;
		}
		var id = '';
		var blockName = '';
		var attrs = m[1] || '';
		var idMatch = attrs.match(/\bid\s*=\s*["']([^"']*)["']/i);
		if (idMatch) {
			id = idMatch[1];
		}
		var blockMatch = attrs.match(/\bblock\s*=\s*["']([^"']*)["']/i);
		if (blockMatch) {
			blockName = blockMatch[1];
		}
		return { id: id, block: blockName };
	}

	function placeholderMarkup(parsed) {
		var label = (window.wiScPlaceholderText && window.wiScPlaceholderText.label)
			|| 'WebinarIgnition: registration block (full layout on the live page)';
		var detail = WI_MARKER;
		if (parsed.block) {
			detail += ' · ' + parsed.block;
		}
		if (parsed.id) {
			detail += ' · #' + parsed.id;
		}
		return el(
			'div',
			{
				className: 'wi-shortcode-builder-placeholder',
				'data-wi-campaign-id': parsed.id || undefined,
				'data-wi-block': parsed.block || undefined,
				style: {
					boxSizing: 'border-box',
					padding: '14px 16px',
					margin: '8px 0',
					border: '1px dashed #c4c4c4',
					borderRadius: '6px',
					background: '#f9f9f9',
					color: '#333',
					font: '14px/1.45 system-ui,-apple-system,sans-serif',
				},
			},
			el('strong', { style: { display: 'block', marginBottom: '6px' } }, label),
			el('span', { style: { fontSize: '12px', opacity: 0.85 } }, detail)
		);
	}

	var withWiPlaceholder = wp.compose.createHigherOrderComponent(function (BlockEdit) {
		return function (props) {
			var card = null;
			if (props && 'core/shortcode' === props.name) {
				var text = readShortcodeText(props);
				if (text.indexOf(WI_MARKER) !== -1) {
					var parsed = parseWiShortcode(text);
					if (parsed) {
						card = placeholderMarkup(parsed);
					}
				}
			}
			// Keep the block itself editable; add the WI card below it.
			// A Fragment root stays stable so typing never remounts the block UI.
			return el(Fragment, null, el(BlockEdit, props), card);
		};
	}, 'wiShortcodeEditorPlaceholder');

	wp.hooks.addFilter('editor.BlockEdit', 'wi/shortcode-editor-placeholder', withWiPlaceholder);
})();
