/*!
 * WebinarIgnition — stream scroll layer.
 *
 * A cross-origin stream iframe (100ms, Daily, Vimeo, a plain embed) swallows every wheel and
 * touch gesture: the event belongs to the other document, the page never sees it. Measured in
 * Chromium with a cross-origin <iframe>: window.scrollY stays 0 while the pointer sits on the
 * frame. So a room whose player fills the screen can only be scrolled from the thin strip next
 * to it (Tobias, 05.11.2026: "man kann nur im Titel scrollen, unten in der Tableiste").
 *
 * This file puts one transparent layer over the player and makes that layer scroll the page:
 *   - wheel (desktop/trackpad): the page scrolls under the pointer
 *   - touch drag: the browser pans the page natively (touch-action: pan-y, no own scroll box)
 *   - a tap on the player: hands the next tap to the player (the layer steps aside) and shows a
 *     chip to hand control back to the page. Auto re-arms after 3 s or when the pointer leaves
 *     the player.
 *
 * Three seconds, not the 20 s of the first draft: a mode without a visible exit keeps the reader
 * trapped. The chip is the exit, the timer is the floor under it, so the page scrolls over the
 * player again on its own even when nobody spots the chip (Tobias, 05.11.2026).
 *
 * The layer sits at z-index 1: above the player iframe (auto) but below everything the room puts
 * over the video on purpose — the CTA tab overlay (--wi-z-cta, default 10), #vidOvl (99, the
 * established click blocker of the YouTube live rooms) and the language switch (100052). Those
 * keep every click exactly as before; only the wheel over the player changes owner.
 */
(function () {
	'use strict';

	var CONTAINERS = ['#vidBox', '#wi-hms-root', '.wi-daily-root'];
	var ARMED = 'scroll';
	var CONTROL = 'control';
	var REARM_MS = 3000;

	var styleInserted = false;
	var layers = [];

	function insertStyle() {
		if (styleInserted) {
			return;
		}
		styleInserted = true;
		var css = ''
			+ '.wi-stream-scroll{position:absolute;inset:0;z-index:1;background:transparent;'
			+ 'touch-action:pan-y;-webkit-overflow-scrolling:touch;overscroll-behavior:auto;cursor:default;}'
			+ '.wi-stream-scroll[data-mode="control"]{pointer-events:none;}'
			+ '.wi-stream-scroll-chip{position:absolute;right:12px;top:12px;z-index:15;display:none;'
			+ 'align-items:center;gap:8px;padding:12px 16px;border:2px solid #fff;border-radius:999px;'
			+ 'cursor:pointer;background:rgba(17,24,39,.94);color:#fff;'
			+ 'font:700 14px/1.1 system-ui,-apple-system,Segoe UI,sans-serif;'
			+ 'box-shadow:0 0 0 3px #f0b429,0 4px 14px rgba(0,0,0,.45);'
			+ 'opacity:0;transition:opacity .2s ease;}'
			+ '.wi-stream-scroll-chip[data-visible="true"]{display:inline-flex;opacity:1;}'
			+ '.wi-stream-scroll-chip:focus-visible{outline:2px solid #fff;outline-offset:2px;}';
		var style = document.createElement('style');
		style.id = 'wi-stream-scroll-style';
		style.appendChild(document.createTextNode(css));
		(document.head || document.documentElement).appendChild(style);
	}

	function pageScroller() {
		return document.scrollingElement || document.documentElement || document.body;
	}

	function scrollPageBy(deltaY) {
		var scroller = pageScroller();
		if (!scroller) {
			return;
		}
		// The room is served in a normal scrolling document, so this is the honest target.
		// scrollBy on the element (not window.scrollBy) also works inside an iframe host page.
		scroller.scrollTop = scroller.scrollTop + deltaY;
	}

	function hasStream(container) {
		// Only where a stream really sits: an iframe (any provider) or the 100ms/Daily root with
		// a mounted frame. A plain <video> needs no layer, the page scrolls over it already.
		return !!container.querySelector('iframe');
	}

	function ensurePositioned(container) {
		var cs = window.getComputedStyle(container);
		if (cs.position === 'static') {
			container.style.position = 'relative';
		}
	}

	function arm(layer, chip, container) {
		layer.dataset.mode = ARMED;
		layer.style.pointerEvents = '';
		if (chip) {
			chip.dataset.visible = 'false';
		}
		window.clearTimeout(layer.__wiRearmTimer);
		void container;
	}

	function toControl(layer, chip) {
		// Switching the layer to pointer-events:none makes the browser fire pointerleave on it.
		// That leave is our own doing and must not arm the layer again straight away.
		// The timer is set on every device, desktop included: once the layer has no pointer events
		// it cannot lose a pointer it no longer receives, so no second leave ever arrives and a
		// mode without an exit would stay. The pointerleave handler still releases at once while
		// the mouse is over the player.
		layer.__wiIgnoreLeave = true;
		layer.dataset.mode = CONTROL;
		if (chip) {
			chip.dataset.visible = 'true';
		}
		window.clearTimeout(layer.__wiRearmTimer);
		layer.__wiRearmTimer = window.setTimeout(function () {
			arm(layer, chip, layer.parentNode);
		}, REARM_MS);
	}

	function build(container) {
		if (!container || container.__wiStreamScroll) {
			return null;
		}
		if (!hasStream(container)) {
			return null;
		}
		// #wi-hms-root and .wi-daily-root live inside #vidBox: one layer on the outer box is
		// enough, two would fight for the same pixels.
		var outerBox = container.closest ? container.closest('#vidBox') : null;
		if (outerBox && outerBox !== container) {
			return null;
		}
		insertStyle();
		ensurePositioned(container);

		var layer = document.createElement('div');
		layer.className = 'wi-stream-scroll';
		layer.setAttribute('aria-hidden', 'true');
		layer.dataset.mode = ARMED;

		var chipLabel = (window.wiStreamScrollL10n && window.wiStreamScrollL10n.label) || 'Scroll page';

		var chip = document.createElement('button');
		chip.type = 'button';
		chip.className = 'wi-stream-scroll-chip';
		chip.dataset.visible = 'false';
		chip.setAttribute('aria-label', chipLabel);

		var chipIcon = document.createElement('span');
		chipIcon.setAttribute('aria-hidden', 'true');
		chipIcon.appendChild(document.createTextNode('\u2195'));

		var chipText = document.createElement('span');
		chipText.appendChild(document.createTextNode(chipLabel));

		chip.appendChild(chipIcon);
		chip.appendChild(chipText);

		layer.__wiHasMouse = false;
		layer.__wiIgnoreLeave = false;

		layer.addEventListener('wheel', function (event) {
			event.preventDefault();
			event.stopPropagation();
			var delta = event.deltaY;
			if (event.deltaMode === 1) {
				delta = delta * 16;
			} else if (event.deltaMode === 2) {
				delta = delta * window.innerHeight;
			}
			scrollPageBy(delta);
		}, { passive: false });

		layer.addEventListener('pointerenter', function (event) {
			if (event.pointerType === 'mouse') {
				layer.__wiHasMouse = true;
			}
		});
		layer.addEventListener('pointerleave', function () {
			if (layer.__wiIgnoreLeave) {
				layer.__wiIgnoreLeave = false;
				return;
			}
			layer.__wiHasMouse = false;
			if (layer.dataset.mode === CONTROL) {
				arm(layer, chip, container);
			}
		});

		// A tap says "I want to operate the player": step aside, the next tap reaches it.
		layer.addEventListener('click', function (event) {
			event.preventDefault();
			event.stopPropagation();
			toControl(layer, chip);
		});

		chip.addEventListener('click', function (event) {
			event.preventDefault();
			event.stopPropagation();
			arm(layer, chip, container);
		});

		container.appendChild(chip);
		container.appendChild(layer);
		container.__wiStreamScroll = layer;
		layers.push(layer);
		return layer;
	}

	function scan() {
		var i;
		var found = [];
		for (i = 0; i < CONTAINERS.length; i++) {
			var list = document.querySelectorAll(CONTAINERS[i]);
			var j;
			for (j = 0; j < list.length; j++) {
				found.push(list[j]);
			}
		}
		for (i = 0; i < found.length; i++) {
			build(found[i]);
		}
		// Frames that mount late (100ms/Daily insert theirs after the config loads).
		for (i = 0; i < layers.length; i++) {
			var layer = layers[i];
			var parent = layer.parentNode;
			if (parent && !hasStream(parent) && layer.dataset.mode !== CONTROL) {
				layer.dataset.mode = ARMED;
			}
		}
	}

	// Same-document overlays (#vidOvl, CTA tabs) sit above the iframe; their wheel events do bubble
	// to the container, so the container carries the same handler.
	function bindContainerWheel() {
		document.addEventListener('wheel', function (event) {
			var target = event.target;
			if (!target || !target.closest) {
				return;
			}
			if (target.closest('.wi-stream-scroll')) {
				return; // the layer already handled it
			}
			var container = target.closest('#vidBox, #wi-hms-root, .wi-daily-root');
			if (!container || !hasStream(container)) {
				return;
			}
			// Only when the gesture starts on an overlay inside the player, never on the page.
			event.preventDefault();
			var delta = event.deltaY;
			if (event.deltaMode === 1) {
				delta = delta * 16;
			} else if (event.deltaMode === 2) {
				delta = delta * window.innerHeight;
			}
			scrollPageBy(delta);
		}, { passive: false });
	}

	function init() {
		scan();
		bindContainerWheel();
		var observer;
		if (window.MutationObserver) {
			observer = new MutationObserver(function () {
				scan();
			});
			observer.observe(document.documentElement, { childList: true, subtree: true });
		}
		window.addEventListener('resize', scan);
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', init);
	} else {
		init();
	}
})();
