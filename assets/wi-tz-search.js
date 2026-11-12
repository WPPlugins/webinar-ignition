/**
 * Suchfeld fuer Zeitzonen-Auswahllisten (Konsole und ueberall, wo eine <select> mit IANA-Zonen
 * steht). Gleiche Bedienung wie im Dashboard: tippen filtert, Pfeiltasten waehlen, Enter setzt.
 *
 * Warum das Feld ueber dem <select> liegt und das Select stehen bleibt: das Select ist der
 * Wertespeicher. Ohne JavaScript bleibt damit eine normale Auswahlliste, und jeder Leser des
 * Werts (AJAX, Formular) arbeitet unveraendert weiter.
 *
 * Aufruf:
 *   window.WiTzSearch.attach( $('select#meine-zone') );      // einmal je Select
 *   window.WiTzSearch.refresh( $('select#meine-zone') );     // Wert von aussen gesetzt
 *
 * Braucht jQuery und jQuery UI Autocomplete (jquery-ui-autocomplete).
 */
(function ($) {
	'use strict';

	if (!$) {
		return;
	}

	function normalize(value) {
		return String(value || '')
			.toLowerCase()
			.normalize('NFD')
			.replace(/[\u0300-\u036f]/g, '')
			.replace(/[\s\-_\.\/]+/g, '');
	}

	function selectedLabel($sel) {
		var $opt = $sel.find('option:selected').first();
		if (!$opt.length || !$opt.val()) {
			return '';
		}
		return $.trim(String($opt.text() || $opt.val() || ''));
	}

	function source($sel) {
		var items = [];
		$sel.find('option').each(function () {
			var $opt = $(this);
			var val = String($opt.val() || '');
			if (!val) {
				return;
			}
			var label = $.trim(String($opt.text() || val));
			var group = $opt.closest('optgroup').attr('label') || '';
			items.push({
				label: label,
				value: val,
				group: group,
				search: normalize(label + ' ' + group + ' ' + val)
			});
		});
		return items;
	}

	function attach($sel, options) {
		if (!$sel || !$sel.length || $sel.data('wiTzSearch') || typeof $.fn.autocomplete !== 'function') {
			return;
		}
		var settings = $.extend({ placeholder: '', ariaLabel: 'Search timezone' }, options || {});
		var sid = $sel.attr('id') || 'wi-tz-' + String(Math.random()).slice(2, 8);
		var $input = $('<input type="text" class="wi-tz-search-input" autocomplete="off" />');
		$input.attr('id', 'wi-tz-search-' + sid);
		$input.attr('aria-label', settings.ariaLabel);
		$input.attr('placeholder', settings.placeholder || settings.ariaLabel);
		$input.val(selectedLabel($sel));

		var $wrap = $('<span class="wi-tz-search-wrap"></span>');
		$wrap.append($input);
		$sel.before($wrap);
		$sel.addClass('wi-tz-search-native');
		$sel.attr('aria-hidden', 'true').attr('tabindex', '-1');
		$sel.data('wiTzSearch', $input);
		$wrap.data('wiTzSearchSelect', $sel);

		var items = source($sel);

		$input.autocomplete({
			minLength: 0,
			autoFocus: true,
			delay: 0,
			classes: {
				'ui-autocomplete': 'wi-tz-search-list'
			},
			source: function (request, response) {
				var needle = normalize(request.term);
				var matches = needle
					? items.filter(function (item) {
						return item.search.indexOf(needle) !== -1;
					})
					: items;
				response(matches.slice(0, 60).map(function (item) {
					return {
						label: item.group ? item.label + ' (' + item.group + ')' : item.label,
						value: item.label,
						wiValue: item.value
					};
				}));
			},
			select: function (event, ui) {
				event.preventDefault();
				$input.val(ui.item.label);
				if (String($sel.val() || '') !== ui.item.wiValue) {
					$sel.val(ui.item.wiValue).trigger('change');
				}
				return false;
			},
			change: function (event, ui) {
				if (!ui.item) {
					$input.val(selectedLabel($sel));
				}
			}
		});

		$input.on('focus', function () {
			this.select();
			$input.autocomplete('search', $input.val());
		});

		// Wert von aussen gesetzt (Vorbelegung, Serverantwort): Beschriftung nachziehen.
		$sel.on('change.wiTzSearch', function () {
			$input.val(selectedLabel($sel));
		});
	}

	function refresh($sel) {
		if (!$sel || !$sel.length) {
			return;
		}
		var $input = $sel.data('wiTzSearch');
		if ($input && $input.length) {
			$input.val(selectedLabel($sel));
		}
	}

	// Neue Optionen (das Select wurde inzwischen gefuellt): Quelle neu aufbauen.
	function rebuild($sel) {
		if (!$sel || !$sel.length) {
			return;
		}
		var $input = $sel.data('wiTzSearch');
		if (!$input || !$input.length) {
			attach($sel);
			return;
		}
		var items = source($sel);
		$input.autocomplete('option', 'source', function (request, response) {
			var needle = normalize(request.term);
			var matches = needle
				? items.filter(function (item) {
					return item.search.indexOf(needle) !== -1;
				})
				: items;
			response(matches.slice(0, 60).map(function (item) {
				return {
					label: item.group ? item.label + ' (' + item.group + ')' : item.label,
					value: item.label,
					wiValue: item.value
				};
			}));
		});
		refresh($sel);
	}

	window.WiTzSearch = {
		attach: attach,
		refresh: refresh,
		rebuild: rebuild,
		normalize: normalize
	};
})(window.jQuery);
