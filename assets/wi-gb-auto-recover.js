/**
 * Auto “Attempt Block Recovery” for Gutenberg on WI pages (#A1099).
 * Same effect as clicking the blue recovery buttons, without admin spam-clicks.
 */
(function () {
	'use strict';

	var cfg = window.wiGbAutoRecover || {};
	if (cfg.enabled === 0 || cfg.enabled === '0' || cfg.enabled === false) {
		return;
	}

	function hasWiContent(content) {
		return /wi_webinar_block|webinarignition_/i.test(String(content || ''));
	}

	function blockBlob(block) {
		var parts = [];
		if (block.originalContent) {
			parts.push(String(block.originalContent));
		}
		if (block.attributes) {
			try {
				parts.push(JSON.stringify(block.attributes));
			} catch (e) {
				/* ignore */
			}
		}
		return parts.join(' ');
	}

	function shouldRecoverInvalid(block) {
		if (!block || block.isValid) {
			return false;
		}
		if (hasWiContent(blockBlob(block))) {
			return true;
		}
		return /^(core\/(group|columns|column|shortcode|html|freeform|block|post-content)|core\/legacy-widget)/.test(
			String(block.name || '')
		);
	}

	function recoverTree(blocks) {
		var createBlock = wp.blocks.createBlock;
		var count = 0;

		function walk(list) {
			return (list || []).map(function (block) {
				var prevInners = block.innerBlocks || [];
				var inners = walk(prevInners);
				var innerChanged = inners.length !== prevInners.length;
				var i;
				if (!innerChanged) {
					for (i = 0; i < inners.length; i++) {
						if (inners[i] !== prevInners[i]) {
							innerChanged = true;
							break;
						}
					}
				}
				if (!block.isValid && shouldRecoverInvalid(block)) {
					count += 1;
					return createBlock(block.name, block.attributes, inners);
				}
				if (innerChanged) {
					return createBlock(block.name, block.attributes, inners);
				}
				return block;
			});
		}

		return { blocks: walk(blocks), count: count };
	}

	function runOnce() {
		if (!window.wp || !wp.data || !wp.blocks || !wp.blocks.createBlock) {
			return 0;
		}
		var select = wp.data.select;
		var dispatch = wp.data.dispatch;
		if (!select('core/block-editor') || !dispatch('core/block-editor')) {
			return 0;
		}
		var content = '';
		try {
			if (select('core/editor') && select('core/editor').getEditedPostContent) {
				content = select('core/editor').getEditedPostContent() || '';
			}
		} catch (e) {
			content = '';
		}
		if (!hasWiContent(content)) {
			return -1;
		}
		var blocks = select('core/block-editor').getBlocks();
		if (!blocks || !blocks.length) {
			return 0;
		}
		var result = recoverTree(blocks);
		if (!result.count) {
			return 0;
		}
		dispatch('core/block-editor').resetBlocks(result.blocks);
		try {
			if (dispatch('core/notices') && dispatch('core/notices').createNotice) {
				dispatch('core/notices').createNotice(
					'info',
					(cfg.i18n && cfg.i18n.done) ||
						'Editor blocks recovered. Save the page when it looks right.',
					{ isDismissible: true, type: 'snackbar' }
				);
			}
		} catch (err) {
			/* ignore */
		}
		return result.count;
	}

	window.wiGbAutoRecoverRun = runOnce;

	var attempts = 0;
	var recoveredTotal = 0;
	var idlePasses = 0;
	var timer = window.setInterval(function () {
		attempts += 1;
		if (!window.wp || !wp.data || !wp.data.select('core/block-editor')) {
			if (attempts >= 50) {
				window.clearInterval(timer);
			}
			return;
		}
		var n = runOnce();
		if (n === -1) {
			window.clearInterval(timer);
			return;
		}
		if (n > 0) {
			recoveredTotal += n;
			idlePasses = 0;
		} else {
			idlePasses += 1;
		}
		// A few idle passes after blocks loaded = done (nested invalids need 1–2 passes).
		if (idlePasses >= 3 && attempts >= 4) {
			window.clearInterval(timer);
		}
		if (attempts >= 24) {
			window.clearInterval(timer);
		}
	}, 400);
})();
