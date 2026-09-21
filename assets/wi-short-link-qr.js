(function () {
	function escAttr(s) {
		return String(s)
			.replace(/&/g, '&amp;')
			.replace(/"/g, '&quot;')
			.replace(/</g, '&lt;')
			.replace(/>/g, '&gt;');
	}

	// A true vector QR: the matrix is computed by qrcode-generator (MIT), rendered as one
	// SVG path (crispEdges). Error-correction H tolerates the centred logo.
	function buildSvg(text, logo) {
		if (typeof qrcode !== 'function') {
			return '';
		}
		var qr = qrcode(0, 'H');
		qr.addData(text);
		qr.make();
		var count = qr.getModuleCount();
		var margin = 4;
		var unit = 4;
		var total = (count + margin * 2) * unit;
		var d = [];
		for (var r = 0; r < count; r++) {
			for (var c = 0; c < count; c++) {
				if (qr.isDark(r, c)) {
					d.push('M' + ((c + margin) * unit) + ' ' + ((r + margin) * unit) +
						'h' + unit + 'v' + unit + 'h-' + unit + 'z');
				}
			}
		}
		var svg = '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink"' +
			' viewBox="0 0 ' + total + ' ' + total + '" width="' + total + '" height="' + total +
			'" shape-rendering="crispEdges" role="img">';
		svg += '<rect width="' + total + '" height="' + total + '" fill="#ffffff"/>';
		svg += '<path d="' + d.join('') + '" fill="#000000"/>';
		if (logo) {
			var ls = Math.round(total * 0.22);
			var pad = Math.round(ls * 0.16);
			var box = ls + pad * 2;
			var x = Math.round((total - box) / 2);
			var rad = Math.round(box * 0.2);
			svg += '<rect x="' + x + '" y="' + x + '" width="' + box + '" height="' + box +
				'" rx="' + rad + '" ry="' + rad + '" fill="#ffffff"/>';
			svg += '<image x="' + (x + pad) + '" y="' + (x + pad) + '" width="' + ls + '" height="' + ls +
				'" preserveAspectRatio="xMidYMid meet" xlink:href="' + escAttr(logo) + '" href="' + escAttr(logo) + '"/>';
		}
		svg += '</svg>';
		return svg;
	}

	function download(name, svg) {
		try {
			var blob = new Blob([svg], { type: 'image/svg+xml;charset=utf-8' });
			var url = URL.createObjectURL(blob);
			var a = document.createElement('a');
			a.href = url;
			a.download = name;
			document.body.appendChild(a);
			a.click();
			setTimeout(function () {
				document.body.removeChild(a);
				URL.revokeObjectURL(url);
			}, 0);
		} catch (e) {}
	}

	function init() {
		var nodes = document.querySelectorAll('.wi-invite-qr[data-wi-qr-url]');
		for (var i = 0; i < nodes.length; i++) {
			(function (node) {
				var url = node.getAttribute('data-wi-qr-url') || '';
				var logo = node.getAttribute('data-wi-qr-logo') || '';
				if (!url) {
					return;
				}
				var svg = buildSvg(url, logo);
				if (!svg) {
					return;
				}
				var holder = node.querySelector('.wi-invite-qr__code');
				if (holder) {
					holder.innerHTML = svg;
				}
				var btn = node.querySelector('.wi-invite-qr__dl');
				if (btn) {
					btn.addEventListener('click', function () {
						var code = url.replace(/\/+$/, '').split('/').pop() || 'qr';
						download('wi-qr-' + code + '.svg', svg);
					});
				}
			})(nodes[i]);
		}
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', init);
	} else {
		init();
	}
})();
