/**
 * QR-Code im 100ms-Reiter "Handy-App" (Tobias 2026-11-03).
 *
 * Warum: Auf Android kann kein Browser den Bildschirm abgreifen, eine native App schon.
 * Der QR-Code traegt den Raum-Link, mit dem der Host in der 100ms-App landet und dort teilt.
 *
 * Rechnet im Browser mit dem schon vorhandenen Vendor qrcode-generator (MIT,
 * assets/vendor/qrcode-generator/qrcode.js) und schreibt einen echten SVG-Pfad,
 * damit der Code auf dem Handy scharf scannt (kein <img>, keine externe API).
 */
(function () {
	'use strict';

	function buildSvg(text, unit, margin) {
		if (typeof window.qrcode !== 'function') {
			return '';
		}
		var qr = window.qrcode(0, 'M');
		qr.addData(text);
		qr.make();

		var count = qr.getModuleCount();
		var size = (count + margin * 2) * unit;
		var path = [];
		for (var row = 0; row < count; row++) {
			for (var col = 0; col < count; col++) {
				if (qr.isDark(row, col)) {
					path.push(
						'M' + ((col + margin) * unit) + ' ' + ((row + margin) * unit) +
						'h' + unit + 'v' + unit + 'h-' + unit + 'z'
					);
				}
			}
		}

		return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' + size + ' ' + size +
			'" width="100%" height="100%" shape-rendering="crispEdges" role="img" aria-label="QR">' +
			'<rect width="' + size + '" height="' + size + '" fill="#ffffff"/>' +
			'<path d="' + path.join('') + '" fill="#000000"/></svg>';
	}

	function render(box) {
		var canvas = box.querySelector('.wi-100ms-app-qr-canvas');
		var url = box.getAttribute('data-url') || '';
		if (!canvas || !url) {
			return;
		}
		var svg = buildSvg(url, 4, 2);
		if (svg) {
			canvas.innerHTML = svg;
		}
	}

	var boxes = document.querySelectorAll('[data-wi-100ms-app-qr]');
	for (var i = 0; i < boxes.length; i++) {
		render(boxes[i]);
	}
})();
