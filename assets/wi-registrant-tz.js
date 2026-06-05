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
			if (window.WEBINARIGNITION && WEBINARIGNITION.ajax_url) {
				return WEBINARIGNITION.ajax_url;
			}
			return window.ajaxurl || '';
		},

		getAjaxSecurity: function () {
			if (window.wi && wi.security) {
				return wi.security;
			}
			if (window.WEBINARIGNITION && WEBINARIGNITION.nonce) {
				return WEBINARIGNITION.nonce;
			}
			if (typeof wiRegJS !== 'undefined' && wiRegJS.ajax_nonce) {
				return wiRegJS.ajax_nonce;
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
			var city = iana;
			var region = '';
			var parts = String(iana).split('/');
			if (parts.length >= 2) {
				region = parts[0].replace(/_/g, ' ');
				city = parts[parts.length - 1].replace(/_/g, ' ');
			}
			var offset = '';
			try {
				var fmt = new Intl.DateTimeFormat('en-US', { timeZone: iana, timeZoneName: 'shortOffset' });
				var bit = fmt.formatToParts(new Date()).find(function (p) { return p.type === 'timeZoneName'; });
				if (bit && bit.value) {
					offset = bit.value.replace('GMT', 'UTC');
				}
			} catch (e) { /* ignore */ }
			var label = city;
			if (region && region !== city) {
				label = city + ', ' + region;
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
				$select = $('<select class="wi-tz-picker-select wiFormControl" aria-label="Select your timezone"></select>');
				$picker.append($select);
			}
			return $select;
		},

		showTzLine: function ($line, iana) {
			if (!$line || !$line.length || !iana || iana === 'unknown') {
				return;
			}
			$line.find('.wi-registrant-tz-name').text(this.formatTzLabel(iana));
			$line.css('display', '');
			if ($line.find('.wi-registrant-duration').length) {
				$line.closest('.eventDate').find('.wi-instant-duration').hide();
			}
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
					$picker
						.prop('hidden', false)
						.addClass('wi-registrant-tz-picker--open')
						.css('display', '');
					$select.trigger('focus');
				};

				if ($select.children().length) {
					openPicker('');
					return;
				}
				self.loadPickerHtml({ locale: locale, currentTz: currentTz, webinarId: webinarId }, openPicker);
			});

			$root.off('change.wiRegTz', '.wi-tz-picker-select').on('change.wiRegTz', '.wi-tz-picker-select', function () {
				var iana = $(this).val();
				if (!iana) {
					return;
				}
				var $line = $(this).closest('.wi-registrant-tz-line, .wi-grid-tz-bar');
				var $scope = $line.closest('.eventDate, .wi_grid_container, .wi-optin-form, form').first();
				if (!$scope.length) {
					$scope = $(document);
				}
				self.setStoredTimezone(iana);
				self.applyTimezone(iana, $line);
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
				if (!leadTz || leadTz === 'unknown' || leadTz === browserTz) {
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
