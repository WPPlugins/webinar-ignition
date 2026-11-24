/**
 * WebinarIgnition — participant timezone (Grid + Registration).
 */
(function ($, window) {
	'use strict';

	var WiRegistrantTz = {
		storageKey: 'wi_user_tz',
		pickerCachePrefix: 'wi_tz_picker_html_',

		getAjaxUrl: function () {
			if (window.wi && wi.ajaxUrl) {
				return wi.ajaxUrl;
			}
			if (window.webinarignition && window.webinarignition.ajaxUrl) {
				return window.webinarignition.ajaxUrl;
			}
			if (window.WEBINARIGNITION && WEBINARIGNITION.ajax_url) {
				return WEBINARIGNITION.ajax_url;
			}
			if (window.WEBINARIGNITION && WEBINARIGNITION.ajaxUrl) {
				return WEBINARIGNITION.ajaxUrl;
			}
			if (window.wiRegistrationCampaigns) {
				var campaigns = window.wiRegistrationCampaigns;
				for (var id in campaigns) {
					if (Object.prototype.hasOwnProperty.call(campaigns, id) && campaigns[id] && campaigns[id].ajaxUrl) {
						return campaigns[id].ajaxUrl;
					}
				}
			}
			return window.ajaxurl || '';
		},

		getAjaxSecurity: function () {
			if (window.wi && wi.security) {
				return wi.security;
			}
			if (window.webinarignition && window.webinarignition.nonce) {
				return window.webinarignition.nonce;
			}
			if (window.WEBINARIGNITION && WEBINARIGNITION.nonce) {
				return WEBINARIGNITION.nonce;
			}
			if (typeof wiRegJS !== 'undefined' && wiRegJS.ajax_nonce) {
				return wiRegJS.ajax_nonce;
			}
			if (window.wiRegistrationCampaigns) {
				var campaigns = window.wiRegistrationCampaigns;
				for (var id in campaigns) {
					if (Object.prototype.hasOwnProperty.call(campaigns, id) && campaigns[id] && campaigns[id].nonce) {
						return campaigns[id].nonce;
					}
				}
			}
			return '';
		},

		detectTimezone: function () {
			var tz = '';
			if (window.Intl && typeof Intl.DateTimeFormat === 'function') {
				try {
					tz = Intl.DateTimeFormat().resolvedOptions().timeZone || '';
				} catch (e) {
					tz = '';
				}
			}
			return tz;
		},

		readManualTimezone: function () {
			var stored = '';
			try {
				stored = localStorage.getItem(this.storageKey) || '';
			} catch (e) {
				stored = '';
			}
			return stored;
		},

		formatInstantForTz: function (isoUtc, iana, locale) {
			if (!isoUtc || !iana) {
				return '';
			}
			try {
				var d = new Date(isoUtc);
				if (isNaN(d.getTime())) {
					return '';
				}
				var loc = (locale || 'en-US').replace(/_/g, '-');
				return new Intl.DateTimeFormat(loc, {
					year: 'numeric',
					month: '2-digit',
					day: '2-digit',
					hour: '2-digit',
					minute: '2-digit',
					second: '2-digit',
					hour12: false,
					timeZone: iana
				}).format(d);
			} catch (e) {
				return '';
			}
		},

		getStoredTimezone: function () {
			var manual = this.readManualTimezone();
			if (manual) {
				return manual;
			}
			return this.detectTimezone();
		},

		setStoredTimezone: function (iana) {
			if (!iana) {
				return;
			}
			try {
				localStorage.setItem(this.storageKey, iana);
			} catch (e) { /* ignore */ }
			try {
				sessionStorage.removeItem(this.storageKey);
			} catch (e2) { /* ignore */ }
		},

		applyTimezone: function (iana, $sourceLine) {
			if (!iana || iana === 'unknown') {
				return;
			}
			var $root = $(document);
			this.syncHiddenFields($root, iana);
			$root.find('.wi-registrant-tz-line:not([data-lead-tz]), .wi-grid-tz-bar').each(function () {
				WiRegistrantTz.showTzLine($(this), iana);
			});
			$(document).trigger('wi_registrant_tz_changed', [iana, $sourceLine || null]);
		},

		previewTimezone: function (iana, $sourceLine) {
			if (!iana || iana === 'unknown') {
				return;
			}
			var $root = $(document);
			this.syncHiddenFields($root, iana);
			$root.find('.wi-registrant-tz-line:not([data-lead-tz]), .wi-grid-tz-bar').each(function () {
				WiRegistrantTz.updateTzLine($(this), iana);
			});
			if ($sourceLine && $sourceLine.is('[data-lead-tz]')) {
				this.updateTzLine($sourceLine, iana);
			}
			$(document).trigger('wi_registrant_tz_changed', [iana, $sourceLine || null]);
		},

		bindStorageSync: function () {
			var self = this;
			window.addEventListener('storage', function (ev) {
				if (ev.key !== self.storageKey) {
					return;
				}
				var iana = ev.newValue || self.detectTimezone();
				if (!iana || iana === 'unknown') {
					return;
				}
				self.applyTimezone(iana, null);
			});
		},

		formatTzLabel: function (iana) {
			if (!iana) {
				return '';
			}
			var i18n = window.WI_TZ_I18N || {};
			var pageLocale = $('.wi-registrant-tz-line[data-wi-webinar-lang], .wi-grid-tz-bar[data-wi-webinar-lang]').first().data('wi-webinar-lang') || '';
			var locale = String(pageLocale || i18n.locale || 'en-US').replace(/_/g, '-');
			var city = iana;
			var region = '';
			var parts = String(iana).split('/');
			if (parts.length >= 2) {
				region = parts[0].replace(/_/g, ' ');
				city = parts[parts.length - 1].replace(/_/g, ' ');
			}
			var offset = '';
			var localizedName = '';
			try {
				var fmt = new Intl.DateTimeFormat(locale, { timeZone: iana, timeZoneName: 'shortOffset' });
				var bit = fmt.formatToParts(new Date()).find(function (p) { return p.type === 'timeZoneName'; });
				if (bit && bit.value) {
					offset = bit.value.replace('GMT', 'UTC');
				}
			} catch (e) { /* ignore */ }
			try {
				var nameFmt = new Intl.DateTimeFormat(locale, { timeZone: iana, timeZoneName: 'longGeneric' });
				var nameBit = nameFmt.formatToParts(new Date()).find(function (p) { return p.type === 'timeZoneName'; });
				if (nameBit && nameBit.value && !/^(GMT|UTC)/i.test(nameBit.value) && locale.indexOf('en') !== 0) {
					localizedName = nameBit.value;
				}
			} catch (e2) { /* ignore */ }
			var label = localizedName || city;
			if (region && region !== city) {
				label = localizedName || (city + ', ' + region);
			}
			if (offset) {
				label += ' (' + offset + ')';
			}
			return label;
		},

		syncHiddenFields: function ($scope, iana) {
			$scope = $scope && $scope.length ? $scope : $(document);
			/*
			 * The two hidden fields live inside the date block, which page builders and KSES passes
			 * rewrite. A stripped field (attributes gone) becomes a visible empty text box AND the
			 * participant timezone never reaches the server. So: find them by name, and rebuild them
			 * inside the form when they are missing. Same rule for the legacy `webinar_timezone` field.
			 */
			var ensureField = function (name, cls) {
				var $field = $scope.find('input[name="' + name + '"]');
				if (!$field.length) {
					$field = $('<input type="hidden" />').attr('name', name).addClass(cls);
					var $form = $scope.closest('form');
					if (!$form.length) {
						$form = $scope.find('form').first();
					}
					if (!$form.length) {
						$form = $('.wi-optin-form').first();
					}
					var $host = $form.length ? $form : $scope;
					// #AS-40414d (2026-11-23): on a page that carries the timezone line but no form at
					// all, `$host` is the document itself and jQuery's append() throws inside
					// createDocumentFragment — one thrown error and the whole init stops, so the line
					// never appears. Nothing can carry a hidden value on such a page anyway.
					try {
						if ($host.length && $host[0] && $host[0].nodeType === 1) {
							$host.append($field);
						}
					} catch (e) { /* keep going: the line is worth more than the hidden field */ }
				}
				$field.val(iana || '');
				return $field;
			};
			ensureField('wi_registrant_timezone', 'wi-registrant-timezone-input');
			ensureField('webinar_timezone', 'wi-registrant-timezone-legacy');
			$scope.find('#timezone_user').val(iana || '');
		},

		hidePicker: function ($line) {
			if (!$line || !$line.length) {
				return;
			}
			// #A1226: the picker stands instead of the resting line, so closing it always brings
			// the line (timezone name + "Not correct?") back.
			$line.removeClass('wi-registrant-tz-line--picking');
			$line.find('.wi-registrant-tz-picker')
				.removeClass('wi-registrant-tz-picker--open')
				.prop('hidden', true)
				.css('display', 'none');
		},

		ensurePickerSelect: function ($picker) {
			var $select = $picker.find('.wi-tz-picker-select');
			if (!$select.length) {
				var i18n = window.WI_TZ_I18N || {};
				var selectLabel = i18n.selectTimezone || 'Select your timezone';
				$select = $('<select class="wi-tz-picker-select wiFormControl"></select>').attr('aria-label', selectLabel);
				$picker.append($select);
			}
			return $select;
		},

		ensurePickerSearch: function ($picker) {
			var $search = $picker.find('.wi-tz-picker-search');
			if (!$search.length) {
				var i18n = window.WI_TZ_I18N || {};
				var searchLabel = i18n.searchTimezone || 'Search timezone';
				$search = $('<input type="search" class="wi-tz-picker-search wiFormControl" autocomplete="off" />').attr('aria-label', searchLabel).attr('placeholder', searchLabel);
				$picker.prepend($search);
			}
			return $search;
		},

		// #A1226: the search field is the only visible control now, so it has to carry the current
		// value at rest — same pattern as the WI admin timezone field.
		// It shows what the resting line shows ("Panama, America (UTC-5)"), not the shorter option
		// text ("Panama") — the field replaces that line, so it has to read the same.
		getPickerCurrentLabel: function ($select) {
			var label = this.formatTzLabel($select.val() || this.getStoredTimezone());
			if (!label) {
				var $option = $select.find('option:selected').first();
				label = $option.length ? $.trim($option.text()) : '';
			}
			return label;
		},

		normalizeSearchText: function (value) {
			// Ignore spaces / hyphens / underscores so "New York" ≡ "NewYork" ≡ "New_York", "100ms" ≡ "100 ms".
			return $.trim(String(value || ''))
				.toLowerCase()
				.normalize('NFD')
				.replace(/[\u0300-\u036f]/g, '')
				.replace(/[\s\-_\.]+/g, '');
		},

		getPickerAliases: function (iana) {
			var aliases = {
				'Europe/Berlin': ['Berlin', 'Hamburg', 'Hannover', 'Hanover', 'Munich', 'Muenchen', 'München']
			};
			return aliases[iana] || [];
		},

		editDistance: function (a, b) {
			a = String(a || '');
			b = String(b || '');
			if (a === b) {
				return 0;
			}
			var la = a.length;
			var lb = b.length;
			if (Math.abs(la - lb) > 1) {
				return 2;
			}
			var i = 0;
			var j = 0;
			var edits = 0;
			while (i < la && j < lb) {
				if (a.charAt(i) === b.charAt(j)) {
					i++;
					j++;
					continue;
				}
				edits++;
				if (edits > 1) {
					return 2;
				}
				if (la > lb) {
					i++;
				} else if (lb > la) {
					j++;
				} else {
					i++;
					j++;
				}
			}
			if (i < la || j < lb) {
				edits++;
			}
			return edits;
		},

		isNearSearchMatch: function (hay, needle) {
			if (!hay || !needle || needle.length < 3) {
				return false;
			}
			if (Math.abs(hay.length - needle.length) > 1) {
				return false;
			}
			return this.editDistance(hay, needle) <= 1;
		},

		getPickerCityToken: function (value) {
			var parts = String(value || '').split('/');
			var city = parts.length ? parts[parts.length - 1] : value;
			return this.normalizeSearchText(city);
		},

		getPickerOptionRank: function ($option, needle) {
			if (!needle) {
				return 0;
			}
			var self = this;
			var optionText = this.normalizeSearchText($option.text());
			var optionValue = this.normalizeSearchText($option.val());
			var cityToken = this.getPickerCityToken($option.val());
			var aliases = this.getPickerAliases($option.val()).map(function (alias) {
				return self.normalizeSearchText(alias);
			});
			if (aliases.some(function (alias) { return alias.indexOf(needle) === 0; })) {
				return 1;
			}
			if (optionText.indexOf(needle) === 0 || optionValue.indexOf(needle) === 0) {
				return 2;
			}
			if (aliases.some(function (alias) { return alias.indexOf(needle) !== -1; })) {
				return 3;
			}
			if (optionText.indexOf(needle) !== -1 || optionValue.indexOf(needle) !== -1) {
				return 4;
			}
			if (needle.length >= 3) {
				if (aliases.some(function (alias) { return self.isNearSearchMatch(alias, needle); })) {
					return 5;
				}
				if (this.isNearSearchMatch(cityToken, needle) || this.isNearSearchMatch(optionText, needle)) {
					return 5;
				}
			}
			return 0;
		},

		getPickerCompletion: function ($option, query) {
			var needle = this.normalizeSearchText(query);
			if (!needle) {
				return '';
			}
			var self = this;
			var aliases = this.getPickerAliases($option.val());
			for (var i = 0; i < aliases.length; i++) {
				if (self.normalizeSearchText(aliases[i]).indexOf(needle) === 0) {
					return aliases[i];
				}
			}
			for (var j = 0; j < aliases.length; j++) {
				if (self.isNearSearchMatch(self.normalizeSearchText(aliases[j]), needle)) {
					return aliases[j];
				}
			}
			var text = $.trim($option.text());
			if (this.normalizeSearchText(text).indexOf(needle) === 0) {
				return text;
			}
			var cityToken = this.getPickerCityToken($option.val());
			if (this.isNearSearchMatch(cityToken, needle) || this.isNearSearchMatch(this.normalizeSearchText(text), needle)) {
				return aliases.length ? aliases[0] : text;
			}
			return '';
		},

		// #A1215: ranked option list for the jQuery UI Autocomplete dropdown (replaces the old
		// prop('hidden')/prop('disabled') filter on <option>, which Safari does not honour on
		// <option> elements — everything stayed visible but disabled and nothing was clickable).
		buildPickerRankedOptions: function ($select, query) {
			var needle = this.normalizeSearchText(query);
			var selectedValue = String($select.val() || '');
			var matches = [];
			$select.find('option').each(function (index) {
				var $option = $(this);
				var val = String($option.val() || '');
				if (!val) {
					return;
				}
				var rank = needle ? WiRegistrantTz.getPickerOptionRank($option, needle) : 1;
				var isSelected = selectedValue && val === selectedValue;
				// #A1383: opening the picker with an empty query used to list every option in the
				// <select>'s own order — alphabetical by continent, so "Abidjan" always led. The
				// detected/current timezone belongs first instead, so it is visible without typing.
				if (!needle && isSelected) {
					rank = 0;
				}
				if (!needle || rank > 0 || isSelected) {
					matches.push({
						value: val,
						label: $.trim($option.text()) || val,
						rank: needle ? (rank || 6) : rank,
						index: index
					});
				}
			});
			matches.sort(function (a, b) {
				if (a.rank !== b.rank) {
					return a.rank - b.rank;
				}
				return a.index - b.index;
			});
			return matches;
		},

		// #A1215: bind jQuery UI Autocomplete (WordPress core bundle, no extra download) to the
		// picker's search field. The <select> stays in the DOM as the value holder and keeps
		// receiving change events, so wi-registrant-tz.js downstream logic is unchanged.
		ensurePickerAutocomplete: function ($picker, $select, $search) {
			var self = this;
			if (!$search.length || typeof $.fn.autocomplete !== 'function' || $search.data('wiTzAutocomplete')) {
				return;
			}
			$search.data('wiTzAutocomplete', true);
			$select.addClass('wi-tz-picker-select--enhanced');
			$search.autocomplete({
				minLength: 0,
				autoFocus: true,
				delay: 0,
				classes: {
					'ui-autocomplete': 'wi-tz-picker-autocomplete'
				},
				source: function (request, response) {
					var matches = self.buildPickerRankedOptions($select, request.term);
					response(matches.slice(0, 60).map(function (item) {
						return { label: item.label, value: item.label, wiValue: item.value };
					}));
				},
				select: function (event, ui) {
					event.preventDefault();
					$search.val(ui.item.label);
					if (String($select.val() || '') !== ui.item.wiValue) {
						$select.val(ui.item.wiValue).trigger('change');
					}
					return false;
				},
				change: function (event, ui) {
					if (!ui.item) {
						$search.val(self.getPickerCurrentLabel($select));
					}
				}
			});
			// #A1226: one field means the resting line is hidden while the picker is open — so
			// leaving without a choice (Escape, clicking elsewhere) has to bring the line back.
			$search.on('focus.wiRegTzPick', function () {
				if (this.select) {
					this.select();
				}
			});
			$search.on('keydown.wiRegTzClose', function (ev) {
				if (ev.key !== 'Escape' && ev.key !== 'Esc') {
					return;
				}
				$search.val(self.getPickerCurrentLabel($select));
				self.hidePicker($search.closest('.wi-registrant-tz-line, .wi-grid-tz-bar'));
			});
			$search.on('blur.wiRegTzClose', function () {
				window.setTimeout(function () {
					if ($search.is(':focus')) {
						return;
					}
					var widget = $search.autocomplete('instance');
					if (widget && widget.menu && widget.menu.element.is(':visible')) {
						return;
					}
					$search.val(self.getPickerCurrentLabel($select));
					self.hidePicker($search.closest('.wi-registrant-tz-line, .wi-grid-tz-bar'));
				}, 150);
			});
			// Keep Tab / ArrowRight as an "accept the highlighted match" shortcut, matching the
			// prior custom keyboard behaviour, driven by the widget's own active-item tracking.
			$search.on('keydown.wiRegTzAccept', function (ev) {
				if (ev.key !== 'Tab' && ev.key !== 'ArrowRight') {
					return;
				}
				var widget = $search.autocomplete('instance');
				if (!widget || !widget.menu || !widget.menu.active) {
					return;
				}
				var item = widget.menu.active.data('ui-autocomplete-item');
				if (!item) {
					return;
				}
				if (ev.key !== 'Tab') {
					ev.preventDefault();
				}
				widget._trigger('select', ev, { item: item });
				$search.autocomplete('close');
			});
		},

		// Minutes east of UTC for a timezone at a given moment, or null when unknown.
		offsetMinutesAt: function (iana, date) {
			if (!iana || iana === 'unknown') {
				return null;
			}
			try {
				var fmt = new Intl.DateTimeFormat('en-US', { timeZone: iana, timeZoneName: 'longOffset' });
				var bit = fmt.formatToParts(date || new Date()).find(function (p) { return p.type === 'timeZoneName'; });
				var raw = bit && bit.value ? bit.value : '';
				if (/^(GMT|UTC)$/i.test(raw)) {
					return 0;
				}
				var m = /^(?:GMT|UTC)([+-])(\d{1,2})(?::(\d{2}))?$/i.exec(raw);
				if (!m) {
					return null;
				}
				var minutes = (parseInt(m[2], 10) * 60) + (m[3] ? parseInt(m[3], 10) : 0);
				return m[1] === '-' ? -minutes : minutes;
			} catch (e) {
				return null;
			}
		},

		// Same UTC offset under another name (VPN exit) shows the same clock time, so the
		// timezone hint is noise then — AH. Unknown offsets stay visible rather than hide too much.
		tzOffsetsDiffer: function (ianaA, ianaB, date) {
			if (!ianaA || !ianaB) {
				return true;
			}
			if (ianaA === ianaB) {
				return false;
			}
			var a = this.offsetMinutesAt(ianaA, date);
			var b = this.offsetMinutesAt(ianaB, date);
			if (a === null || b === null) {
				return true;
			}
			return a !== b;
		},

		// True when the line knows its webinar timezone and the visitor sits on the same offset.
		tzIsRedundantForLine: function ($line, iana) {
			var webinarTz = $line.attr('data-wi-webinar-tz') || '';
			if (!webinarTz) {
				return false;
			}
			var ts = parseInt($line.attr('data-wi-event-ts') || '0', 10);
			var at = (ts > 0) ? new Date(ts * 1000) : new Date();
			return !this.tzOffsetsDiffer(iana, webinarTz, at);
		},

		updateTzLine: function ($line, iana) {
			if (!$line || !$line.length || !iana || iana === 'unknown') {
				return;
			}
			$line.find('.wi-registrant-tz-name').text(this.formatTzLabel(iana));
			var redundant = this.tzIsRedundantForLine($line, iana);
			var $tzParts = $line.find('.wi-registrant-tz-label, .wi-registrant-tz-correct, .wi-registrant-tz-sep');
			if (redundant) {
				$tzParts.hide();
			} else {
				$tzParts.css('display', '');
			}
			// Nothing left to read (no duration next to it) — keep the whole line away.
			var hasOtherContent = $line.find('.wi-registrant-duration').length > 0;
			$line.css('display', (redundant && !hasOtherContent) ? 'none' : '');
			if ($line.find('.wi-registrant-duration').length) {
				$line.closest('.eventDate').find('.wi-instant-duration').hide();
			}
		},

		showTzLine: function ($line, iana) {
			this.updateTzLine($line, iana);
			this.hidePicker($line);
		},

		loadPickerHtml: function (opts, done) {
			var locale = (opts && opts.locale) ? opts.locale : '';
			var cacheKey = this.pickerCachePrefix + (locale || 'site');
			var cached = '';
			try {
				cached = sessionStorage.getItem(cacheKey) || '';
			} catch (e) { /* ignore */ }
			if (cached) {
				done(cached);
				return;
			}
			var ajaxUrl = this.getAjaxUrl();
			var security = this.getAjaxSecurity();
			if (!ajaxUrl || !security) {
				done('');
				return;
			}
			$.post(ajaxUrl, {
				action: 'wi_get_tz_picker_html',
				security: security,
				current_tz: (opts && opts.currentTz) ? opts.currentTz : '',
				locale: locale,
				webinar_id: (opts && opts.webinarId) ? opts.webinarId : 0
			}).done(function (resp) {
				var html = (resp && resp.success && resp.data && resp.data.html) ? resp.data.html : '';
				if (html) {
					try {
						sessionStorage.setItem(cacheKey, html);
					} catch (e2) { /* ignore */ }
				}
				done(html);
			}).fail(function () {
				done('');
			});
		},

		bindPicker: function ($root) {
			var self = this;
			$root = $root && $root.length ? $root : $(document);

			$root.off('click.wiRegTz', '.wi-registrant-tz-correct').on('click.wiRegTz', '.wi-registrant-tz-correct', function (ev) {
				ev.preventDefault();
				var $line = $(this).closest('.wi-registrant-tz-line, .wi-grid-tz-bar');
				var $picker = $line.find('.wi-registrant-tz-picker');
				var $select = self.ensurePickerSelect($picker);
				var $search = self.ensurePickerSearch($picker);
				var locale = $line.data('wi-webinar-lang') || '';
				var webinarId = $line.data('wi-webinar-id') || 0;
				var currentTz = self.getStoredTimezone();

				var openPicker = function (html) {
					if (html && !$select.children().length) {
						$select.html(html);
						if (currentTz) {
							$select.val(currentTz);
						}
					}
					// #A1215: jQuery UI Autocomplete drives search + selection now; the old
					// prop('hidden')/prop('disabled') filter on <option> is gone (Safari never
					// hid the non-matches, only disabled them — nothing stayed clickable).
					self.ensurePickerAutocomplete($picker, $select, $search);
					// #A1226: the field carries the current value instead of standing empty next
					// to a second control that shows the same thing.
					$search.val(self.getPickerCurrentLabel($select));
					$line.addClass('wi-registrant-tz-line--picking');
					$picker
						.prop('hidden', false)
						.addClass('wi-registrant-tz-picker--open')
						.css('display', '');
					$search.trigger('focus');
					if ($search.data('wiTzAutocomplete')) {
						$search.autocomplete('search', '');
					}
				};

				if ($select.children().length) {
					openPicker('');
					return;
				}
				self.loadPickerHtml({ locale: locale, currentTz: currentTz, webinarId: webinarId }, openPicker);
			});

			var commitPickerSelection = function ($select) {
				var iana = $select.val();
				if (!iana) {
					return;
				}
				var $line = $select.closest('.wi-registrant-tz-line, .wi-grid-tz-bar');
				var $scope = $line.closest('.eventDate, .wi_grid_container, .wi-optin-form, form').first();
				if (!$scope.length) {
					$scope = $(document);
				}
				self.setStoredTimezone(iana);
				self.applyTimezone(iana, $line);
				if ($line.is('[data-lead-tz]')) {
					self.showTzLine($line, iana);
				}
			};

			$root.off('click.wiRegTzSelect', '.wi-tz-picker-select').on('click.wiRegTzSelect', '.wi-tz-picker-select', function () {
				var $select = $(this);
				var firstValue = $select.data('wiTzFirstMatch') || '';
				var currentValue = $select.val() || '';
				if ((firstValue && currentValue === firstValue) || (!firstValue && currentValue)) {
					commitPickerSelection($select);
				}
			});

			$root.off('change.wiRegTz', '.wi-tz-picker-select').on('change.wiRegTz', '.wi-tz-picker-select', function () {
				commitPickerSelection($(this));
			});
		},


		initTyLeadTzLine: function () {
			var self = this;
			var browserTz = this.detectTimezone();
			if (!browserTz || browserTz === 'unknown') {
				return;
			}
			$('.wi-registrant-tz-line[data-lead-tz]').each(function () {
				var $line = $(this);
				var leadTz = ($line.attr('data-lead-tz') || '').trim();
				var canChangeTz = $line.find('.wi-registrant-tz-correct').length > 0;
				// Same offset under another name reads the same clock — not a difference worth showing.
				if (!leadTz || leadTz === 'unknown' || (!canChangeTz && !self.tzOffsetsDiffer(leadTz, browserTz))) {
					return;
				}
				self.showTzLine($line, leadTz);
			});
		},

		initScope: function ($root) {
			var self = this;
			$root = $root && $root.length ? $root : $(document);
			$root.find('.wi-registrant-tz-picker').each(function () {
				self.hidePicker($(this).closest('.wi-registrant-tz-line, .wi-grid-tz-bar'));
			});
			var iana = this.getStoredTimezone();
			if (!iana || iana === 'unknown') {
				return iana;
			}
			this.syncHiddenFields($root, iana);
			$root.find('.wi-registrant-tz-line:not([data-lead-tz]), .wi-grid-tz-bar').each(function () {
				self.showTzLine($(this), iana);
			});
			return iana;
		}
	};

	window.WiRegistrantTz = WiRegistrantTz;

	$(function () {
		WiRegistrantTz.bindStorageSync();
		WiRegistrantTz.bindPicker($(document));
		WiRegistrantTz.initScope($(document));
		WiRegistrantTz.initTyLeadTzLine();
	});
})(jQuery, window);
