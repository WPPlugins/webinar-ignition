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
			$scope.find('.wi-registrant-timezone-input, .wi-registrant-timezone-legacy').val(iana || '');
			$scope.find('#timezone_user').val(iana || '');
		},

		hidePicker: function ($line) {
			if (!$line || !$line.length) {
				return;
			}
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

		normalizeSearchText: function (value) {
			return $.trim(String(value || ''))
				.toLowerCase()
				.normalize('NFD')
				.replace(/[\u0300-\u036f]/g, '');
		},

		getPickerAliases: function (iana) {
			var aliases = {
				'Europe/Berlin': ['Berlin', 'Hamburg', 'Hannover', 'Hanover', 'Munich', 'Muenchen', 'München']
			};
			return aliases[iana] || [];
		},

		getPickerOptionRank: function ($option, needle) {
			if (!needle) {
				return 0;
			}
			var self = this;
			var optionText = this.normalizeSearchText($option.text());
			var optionValue = this.normalizeSearchText($option.val());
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
			var text = $.trim($option.text());
			return this.normalizeSearchText(text).indexOf(needle) === 0 ? text : '';
		},

		filterPickerOptions: function ($select, query) {
			var needle = this.normalizeSearchText(query);
			var firstValue = '';
			var firstRank = 99;
			var firstIndex = 99999;
			var firstCompletion = '';
			$select.find('option').each(function (index) {
				var $option = $(this);
				var rank = WiRegistrantTz.getPickerOptionRank($option, needle);
				$option.data('wiTzRank', rank);
				if (needle && rank > 0 && $option.val() && rank < firstRank) {
					firstValue = $option.val();
					firstRank = rank;
					firstIndex = index;
					firstCompletion = WiRegistrantTz.getPickerCompletion($option, query);
				} else if (needle && rank > 0 && $option.val() && rank === firstRank && index < firstIndex) {
					firstValue = $option.val();
					firstIndex = index;
					firstCompletion = WiRegistrantTz.getPickerCompletion($option, query);
				}
			});
			$select.find('option').each(function () {
				var $option = $(this);
				var rank = $option.data('wiTzRank') || 0;
				var matched = !needle || (rank > 0 && rank === firstRank);
				$option.prop('hidden', !matched).prop('disabled', !matched);
			});
			$select.data('wiTzFirstMatch', firstValue);
			$select.data('wiTzFirstCompletion', firstCompletion);
			return firstValue;
		},

		updateTzLine: function ($line, iana) {
			if (!$line || !$line.length || !iana || iana === 'unknown') {
				return;
			}
			$line.find('.wi-registrant-tz-name').text(this.formatTzLabel(iana));
			$line.css('display', '');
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
					$search.val('');
					self.filterPickerOptions($select, '');
					$picker
						.prop('hidden', false)
						.addClass('wi-registrant-tz-picker--open')
						.css('display', '');
					$search.trigger('focus');
				};

				if ($select.children().length) {
					openPicker('');
					return;
				}
				self.loadPickerHtml({ locale: locale, currentTz: currentTz, webinarId: webinarId }, openPicker);
			});

			$root.off('input.wiRegTz', '.wi-tz-picker-search').on('input.wiRegTz', '.wi-tz-picker-search', function () {
				var $picker = $(this).closest('.wi-registrant-tz-picker');
				var $select = $picker.find('.wi-tz-picker-select');
				var query = $(this).val();
				var firstValue = self.filterPickerOptions($select, query);
				if (self.normalizeSearchText(query).length >= 2 && firstValue) {
					$select.val(firstValue);
				}
			});

			$root.off('keydown.wiRegTz', '.wi-tz-picker-search').on('keydown.wiRegTz', '.wi-tz-picker-search', function (ev) {
				var isAcceptKey = (ev.key === 'Enter' || ev.key === 'Tab' || ev.key === 'ArrowRight');
				if (!isAcceptKey) {
					return;
				}
				var $picker = $(this).closest('.wi-registrant-tz-picker');
				var $select = $picker.find('.wi-tz-picker-select');
				var firstValue = $select.data('wiTzFirstMatch') || '';
				if (!firstValue) {
					return;
				}
				if (ev.key !== 'Tab') {
					ev.preventDefault();
				}
				$select.val(firstValue).trigger('change');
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
				if (firstValue && $select.val() === firstValue) {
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
				if (!leadTz || leadTz === 'unknown' || (!canChangeTz && leadTz === browserTz)) {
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
