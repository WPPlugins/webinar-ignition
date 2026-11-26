/**
 * Registration animation editor — tabs, live preview and the one JSON field.
 *
 * The panel posts ONE hidden field (`lp_animation_json`). Every keystroke updates the
 * preview slot with the same key and the hidden field, so the normal campaign save writes
 * exactly what the host sees. No second save route, no second state.
 */
(function ($) {
	"use strict";

	function getPath(obj, path) {
		var parts = String(path).split(".");
		var cur = obj;
		for (var i = 0; i < parts.length; i++) {
			if (cur === null || typeof cur !== "object" || typeof cur[parts[i]] === "undefined") {
				return "";
			}
			cur = cur[parts[i]];
		}
		return cur === null || typeof cur === "object" ? "" : String(cur);
	}

	function slidePath(key) {
		key = String(key || "");
		return key.indexOf("slides.") === 0 ? key : "slides." + key;
	}

	function setPath(obj, path, value) {
		var parts = String(path).split(".");
		var cur = obj;
		for (var i = 0; i < parts.length - 1; i++) {
			var key = parts[i];
			var next = parts[i + 1];
			if (typeof cur[key] === "undefined" || cur[key] === null || typeof cur[key] !== "object") {
				cur[key] = /^\d+$/.test(next) ? [] : {};
			}
			cur = cur[key];
		}
		cur[parts[parts.length - 1]] = value;
	}

	function readState($root) {
		var raw = $root.find("#lp_animation_json").val();
		var state;
		try {
			state = JSON.parse(raw || "{}");
		} catch (e) {
			state = {};
		}
		if (!state || typeof state !== "object") {
			state = {};
		}
		if (!state.slides) {
			state.slides = { benefit: { benefits: [] }, host: { stats: [] }, action: { recap: [] } };
		}
		return state;
	}

	function applyEmpty($el, isEmpty) {
		if (isEmpty) {
			$el.attr("data-wi-empty", "1");
		} else {
			$el.removeAttr("data-wi-empty");
		}
	}

	function refreshStats($root) {
		$root.find('[data-wi-preview="host"] .wi-rh-stat').each(function () {
			var $card = $(this);
			var num = $.trim($card.find('[data-wi-out$=".num"]').text());
			var label = $.trim($card.find('[data-wi-out$=".label"]').text());
			var empty = num === "" || label === "";
			$card.toggleClass("wi-anim__hidden", empty);
		});
	}

	function refresh($root, state) {
		$root.find("[data-wi-out]").each(function () {
			var $out = $(this);
			var value = getPath(state, slidePath($out.attr("data-wi-out")));
			$out.text(value);
			applyEmpty($out, value === "");
		});
		$root.find(".wi-rh-benefits li, .wi-rh-recap li").each(function () {
			var $li = $(this);
			$li.toggleClass("wi-anim__hidden", $.trim($li.text()) === "");
		});
		refreshStats($root);
		$root.find("[data-wi-photo]").each(function () {
			var $img = $(this);
			var src = $root.find('input[name="lp_host_image"]').val() || $img.attr("data-wi-fallback") || "";
			if (src) {
				$img.attr("src", src);
				$img.closest(".wi-rh-host__avatar").addClass("has-photo");
			}
		});
	}

	function store($root, state) {
		$root.find("#lp_animation_json").val(JSON.stringify(state));
	}

	function activate($root, slide) {
		$root.find(".wi-anim__tab").each(function () {
			var $tab = $(this);
			var on = $tab.attr("data-wi-tab") === slide;
			$tab.toggleClass("is-active", on).attr("aria-selected", on ? "true" : "false");
		});
		$root.find(".wi-anim__pane").each(function () {
			$(this).toggleClass("is-active", $(this).attr("data-wi-pane") === slide);
		});
		$root.find("[data-wi-preview]").each(function () {
			$(this).toggleClass("is-active", $(this).attr("data-wi-preview") === slide);
		});
	}

	function fillFromState($root, state) {
		$root.find("[data-wi-field]").each(function () {
			var $input = $(this);
			$input.val(getPath(state, slidePath($input.attr("data-wi-field"))));
		});
		refresh($root, state);
		store($root, state);
	}

	$(document).on("click", ".wi-anim__tab", function (e) {
		e.preventDefault();
		var $root = $(this).closest("[data-wi-anim]");
		activate($root, $(this).attr("data-wi-tab"));
	});

	$(document).on("input change", "[data-wi-anim] [data-wi-field]", function () {
		var $root = $(this).closest("[data-wi-anim]");
		var state = readState($root);
		setPath(state, slidePath($(this).attr("data-wi-field")), $(this).val());
		$root.find("#wi_animation_edited").val("1");
		refresh($root, state);
		store($root, state);
	});

	$(document).on("click", ".wi-anim__takeover", function (e) {
		e.preventDefault();
		var $root = $(this).closest("[data-wi-anim]");
		var raw = $root.attr("data-wi-page-state");
		var page;
		try {
			page = JSON.parse(raw || "{}");
		} catch (err) {
			page = null;
		}
		if (!page || !page.slides) {
			return;
		}
		var stored = readState($root);
		if (stored && stored.source) {
			page.source = stored.source;
		}
		$root.find("#wi_animation_edited").val("1");
		fillFromState($root, page);
	});

	$(function () {
		$("[data-wi-anim]").each(function () {
			var $root = $(this);
			refresh($root, readState($root));
			activate($root, $root.attr("data-wi-active") || "benefit");
		});
	});
})(jQuery);

/**
 * "Video and Animation" is TWO panels: the video fields and the one animation editor.
 * The generic option selector hides every .lp_cta_type and shows one id, so this adds the
 * second and third panel for that one value. Runs after the generic handler (same tick).
 */
(function ($) {
	"use strict";

	function syncCtaTypePanels() {
		var value = $("#lp_cta_type").val() || "";
		if (value === "video_and_animation") {
			$("#lp_cta_type_video").show();
			$("#lp_cta_type_hero_animation").show();
		}
	}

	$(document).on("click", '.optionSelector[data-id="lp_cta_type"]', function () {
		window.setTimeout(syncCtaTypePanels, 0);
	});
	$(document).on("change", "#lp_cta_type", function () {
		window.setTimeout(syncCtaTypePanels, 0);
	});
	$(function () {
		// The dashboard's own "on load" loop shows one panel; run after it (it may register
		// before this file) and once more when every asset is in.
		window.setTimeout(syncCtaTypePanels, 50);
		$(window).on("load", function () {
			syncCtaTypePanels();
		});
	});
})(jQuery);
