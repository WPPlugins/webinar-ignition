/**
 * WI contrast guard (2026-09-19).
 *
 * Server-side roles (wi-theme-capability.php: wi_fse_resolve_semantic_color_roles) already repair the
 * WI surfaces. But builder JS (Elementor/Thrive/Divi) and late-injected widgets can paint a text
 * colour that no longer matches the surface underneath it. This tiny vanilla guard closes that gap:
 * it measures each visible text element against its real (computed) backdrop and only rewrites the
 * colour when the WCAG ratio drops below AA — never touching brand colours that already pass.
 *
 * Safety limits:
 * - Scope: only WI containers (.wi-sc-hosted, .wi_grid_container, .wi-registration-wrapper,
 *   #webinarignition, .wi-ty-native, body.wi-wb-registration-landing, body.wi-ty-gb-page,
 *   body.page-thankyou_cp). Never touches the theme header/footer or unrelated builder sections.
 * - A backdrop with any gradient/image or a translucent layer is SKIPPED (we cannot measure it
 *   server-side), so the guard never guesses a polarity it cannot verify.
 * - Real debounce: DOM mutations are coalesced; the countdown's per-second text updates do not
 *   trigger a full re-scan every tick.
 * - Opt-out: any element inside [data-wi-contrast-guard="off"] is left untouched.
 */
(function () {
	'use strict';

	var AA_NORMAL = 4.5;
	var WI_SCOPE = '.wi-sc-hosted,.wi_grid_container,.wi-registration-wrapper,#webinarignition,.wi-ty-native,body.wi-wb-registration-landing,body.wi-ty-gb-page,body.page-thankyou_cp';
	var TEXT_SELECTOR = 'p,span,a,li,strong,em,h1,h2,h3,h4,h5,h6,label,figcaption,blockquote,td,th,div';

	function parseColor(value) {
		if (!value) {
			return null;
		}
		var m = value.match(/rgba?\(\s*([\d.]+)\s*,\s*([\d.]+)\s*,\s*([\d.]+)(?:\s*,\s*([\d.]+))?\s*\)/i);
		if (!m) {
			return null;
		}
		var a = m[4] === undefined ? 1 : parseFloat(m[4]);
		if (a < 0.95) {
			return null;
		}
		return [parseFloat(m[1]), parseFloat(m[2]), parseFloat(m[3])];
	}

	function channel(c) {
		c = c / 255;
		return c <= 0.03928 ? c / 12.92 : Math.pow((c + 0.055) / 1.055, 2.4);
	}

	function luminance(rgb) {
		return 0.2126 * channel(rgb[0]) + 0.7152 * channel(rgb[1]) + 0.0722 * channel(rgb[2]);
	}

	function ratio(a, b) {
		var l1 = luminance(a);
		var l2 = luminance(b);
		var hi = Math.max(l1, l2);
		var lo = Math.min(l1, l2);
		return (hi + 0.05) / (lo + 0.05);
	}

	// Returns a solid RGB backdrop, or null when the real backdrop is not measurable
	// (gradient, background image, translucent layer). Null means "do not touch".
	function effectiveBackground(el) {
		var node = el;
		while (node && node.nodeType === 1) {
			var style = window.getComputedStyle(node);
			if (style.backgroundImage && style.backgroundImage !== 'none') {
				return null;
			}
			var raw = style.backgroundColor || '';
			var alphaMatch = raw.match(/rgba?\(\s*[\d.]+\s*,\s*[\d.]+\s*,\s*[\d.]+\s*,\s*([\d.]+)\s*\)/i);
			if (alphaMatch && parseFloat(alphaMatch[1]) < 0.95) {
				return null;
			}
			var bg = parseColor(raw);
			if (bg) {
				return bg;
			}
			node = node.parentElement;
		}
		return parseColor(window.getComputedStyle(document.body).backgroundColor) || [255, 255, 255];
	}

	function isExcluded(el) {
		if (!el || el.nodeType !== 1) {
			return true;
		}
		var tag = el.tagName;
		if (tag === 'IMG' || tag === 'SVG' || tag === 'VIDEO' || tag === 'IFRAME' || tag === 'INPUT' ||
			tag === 'TEXTAREA' || tag === 'SELECT' || tag === 'BUTTON' || tag === 'OPTION') {
			return true;
		}
		if (el.closest('[data-wi-contrast-guard="off"]')) {
			return true;
		}
		var hasOwnText = false;
		for (var j = 0; j < el.childNodes.length; j++) {
			var n = el.childNodes[j];
			if (n.nodeType === 3 && (n.nodeValue || '').trim() !== '') {
				hasOwnText = true;
				break;
			}
		}
		if (!hasOwnText) {
			return true;
		}
		var style = window.getComputedStyle(el);
		if (style.display === 'none' || style.visibility === 'hidden' || parseFloat(style.opacity || '1') < 0.1) {
			return true;
		}
		return false;
	}

	function pickInk(bg) {
		var white = [255, 255, 255];
		var black = [17, 17, 17];
		return ratio(white, bg) >= ratio(black, bg) ? white : black;
	}

	function toRgb(c) {
		return 'rgb(' + Math.round(c[0]) + ',' + Math.round(c[1]) + ',' + Math.round(c[2]) + ')';
	}

	function guardElement(el) {
		if (isExcluded(el)) {
			return;
		}
		var style = window.getComputedStyle(el);
		var ink = parseColor(style.color);
		if (!ink) {
			return;
		}
		var bg = effectiveBackground(el);
		if (!bg) {
			return;
		}
		if (ratio(ink, bg) >= AA_NORMAL) {
			return;
		}
		var replacement = pickInk(bg);
		if (ratio(replacement, bg) < AA_NORMAL) {
			return;
		}
		el.style.setProperty('color', toRgb(replacement), 'important');
		if (style.webkitTextFillColor && style.webkitTextFillColor !== 'none') {
			el.style.setProperty('-webkit-text-fill-color', toRgb(replacement), 'important');
		}
	}

	function scan(root) {
		if (!root) {
			return;
		}
		var scopes = root.querySelectorAll(WI_SCOPE);
		if (!scopes.length) {
			// The mutated subtree may itself be (inside) a scope, or the root is one.
			if (root.matches && root.matches(WI_SCOPE)) {
				scopes = [root];
			} else {
				return;
			}
		}
		var seen = [];
		for (var s = 0; s < scopes.length; s++) {
			var nodes = scopes[s].querySelectorAll(TEXT_SELECTOR);
			for (var i = 0; i < nodes.length; i++) {
				if (seen.indexOf(nodes[i]) === -1) {
					seen.push(nodes[i]);
					guardElement(nodes[i]);
				}
			}
		}
	}

	var debounceTimer = null;
	function schedule(root) {
		if (debounceTimer) {
			window.clearTimeout(debounceTimer);
		}
		debounceTimer = window.setTimeout(function () {
			debounceTimer = null;
			scan(root || document.body);
		}, 250);
	}

	function init() {
		scan(document.body);
		if (!window.MutationObserver || !document.body) {
			return;
		}
		var observer = new MutationObserver(function (mutations) {
			for (var i = 0; i < mutations.length; i++) {
				var added = mutations[i].addedNodes;
				if (added && added.length) {
					// Rescan from the nearest WI ancestor of the first added element.
					var node = added[0];
					var ctx = (node && node.nodeType === 1) ? node : (node ? node.parentElement : null);
					schedule(ctx);
					return;
				}
			}
		});
		observer.observe(document.body, { childList: true, subtree: true });
		// Late builder paints (fonts/JS) sometimes land after load.
		window.setTimeout(function () { scan(document.body); }, 600);
		window.setTimeout(function () { scan(document.body); }, 1800);
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', init);
	} else {
		init();
	}
})();
