/**
 * Editor hint at the hero animation / the video block (Tobias 2026-09-17).
 *
 * Editor only — never the frontend. Explains why exactly one of the two blocks
 * shows on the page:
 *   - the animation block while a CTA video is set  -> "Video set — hidden on the page."
 *   - the video block while no CTA video is set     -> "No video set — takes no space."
 *
 * The video state is computed server-side (wi_reg_hero_editor_hint_enqueue) and
 * handed over through window.wiRegHeroEditor, so the editor and the frontend use
 * one and the same answer.
 */
(function () {
	'use strict';

	var cfg = window.wiRegHeroEditor || {};
	if (!window.wp || !wp.hooks || !wp.element || !wp.compose || !wp.components) {
		return;
	}

	var el = wp.element.createElement;
	var Fragment = wp.element.Fragment;
	var Notice = wp.components.Notice;

	/* wp_localize_script hands integers over as strings — "0" is truthy in JS. */
	var videoSet = String(cfg.videoSet) === '1';

	function hintFor(props) {
		if (!props || !props.name) {
			return '';
		}
		var attrs = props.attributes || {};

		if ('core/group' === props.name) {
			var cls = ' ' + String(attrs.className || '') + ' ';
			if (cls.indexOf(' wi-reg-hero ') !== -1 && videoSet) {
				return cfg.hintVideoSet || '';
			}
		}

		if ('core/shortcode' === props.name) {
			var text = String(attrs.text || '');
			if (text.indexOf('reg_video_area') !== -1 && !videoSet) {
				return cfg.hintNoVideo || '';
			}
		}

		return '';
	}

	var withHint = wp.compose.createHigherOrderComponent(function (BlockEdit) {
		return function (props) {
			var output = el(BlockEdit, props);
			var hint = hintFor(props);
			if (!hint) {
				return output;
			}
			return el(
				Fragment,
				null,
				output,
				el(
					Notice,
					{ status: 'info', isDismissible: false, className: 'wi-reg-hero-editor-hint' },
					hint
				)
			);
		};
	}, 'wiRegHeroEditorHint');

	wp.hooks.addFilter('editor.BlockEdit', 'wi/reg-hero-editor-hint', withHint);
})();
