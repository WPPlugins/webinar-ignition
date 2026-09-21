(function(global) {
	'use strict';

	// #PERF: Patch Luxon's DateTime.setLocale globally so it accepts WordPress underscore-format
// locale strings (e.g. de_DE, en_US) without throwing RangeError.
	// This catches ALL callers, not just those going through the moment compat shim.
	if (typeof global.luxon !== 'undefined' && global.luxon.DateTime) {
		var origSetLocale = global.luxon.DateTime.prototype.setLocale;
		global.luxon.DateTime.prototype.setLocale = function (locale) {
			if (locale && typeof locale === 'string' && locale.indexOf('_') !== -1) {
				var bc47 = locale.replace(/_/g, '-');
				try { return origSetLocale.call(this, bc47); } catch (e) { /* fall through */ }
			}
			return origSetLocale.call(this, locale);
		};
	}
	// Also patch the static fromObject/toFormat chain if needed, but setLocale is the entry
	// point for all format methods.

	if (typeof global.luxon === 'undefined') {
		return;
	}
	var DateTime = global.luxon.DateTime;
	var IANAZone = global.luxon.IANAZone;
	var FixedOffsetZone = global.luxon.FixedOffsetZone;

	/**
	 * Convert moment-format tokens to Luxon-format tokens.
	 * phpToMoment() returns moment-format strings; Luxon uses similar tokens.
	 */
	function momentFmtToLuxon(fmt) {
		// Order matters. Handle multi-char / repeated tokens first, then singles.
		var out = String(fmt)
			// Moment: DDD = day of year (padded). Luxon: ooo.
			.replace(/DDD/g, 'ooo')
			// Moment: DD = day of month (padded). Luxon: dd.
			.replace(/DD/g, 'dd')
			// Moment: YYYY = 4-digit year. Luxon: yyyy.
			.replace(/YYYY/g, 'yyyy')
			// Moment: dddd = full weekday. Luxon: EEEE.
			.replace(/dddd/g, 'EEEE')
			// Moment: ddd = abbreviated weekday. Luxon: EEE.
			.replace(/ddd/g, 'EEE')
			// Moment: Do = day of month (ordinal). Luxon: o.
			.replace(/Do/g, 'o')
			// Moment: X = unix timestamp seconds. Luxon: x.
			.replace(/X/g, 'x')
			// Moment: YY = 2-digit year (not followed by another Y). Luxon: yy.
			.replace(/YY(?!Y)/g, 'yy')
			// Moment: D = day of month (no pad). Luxon: d. (All DD/DDD already gone.)
			.replace(/D/g, 'd');
		return out;
	}

	function momentLuxon(dateVal) {
		var dt = dateVal ? DateTime.fromISO(dateVal) : DateTime.now();
		var obj = {
			_dt: dt,
			_isValid: dt.isValid,

			tz: function(zone) {
				var z = IANAZone.isValidZone(zone) ? zone : 'UTC';
				obj._dt = obj._dt.setZone(z);
				return obj;
			},

			utcOffset: function(offset) {
				obj._dt = obj._dt.setZone(FixedOffsetZone.instance(offset));
				return obj;
			},

			locale: function(locale) {
				if (locale) {
					// Luxon requires BCP 47 tags (de-DE), not WordPress underscore format (de_DE).
					var bc47 = locale.replace(/_/g, '-');
					try { obj._dt = obj._dt.setLocale(bc47); } catch(e) { /* ignore invalid locale */ }
				}
				return obj;
			},

			format: function(fmt) {
				if (!obj._isValid) { return 'Invalid date'; }
				return obj._dt.toFormat(momentFmtToLuxon(fmt));
			},

			clone: function() {
				var c = momentLuxon();
				c._dt = obj._dt;
				c._isValid = obj._isValid;
				return c;
			},

			isValid: function() {
				return obj._isValid;
			}
		};
		return obj;
	}

	global.moment = function(dateVal) {
		if (dateVal && typeof dateVal === 'string') {
			return momentLuxon(dateVal);
		}
		return momentLuxon();
	};

	global.moment.tz = function(a, b) {
		if (b === undefined) {
			var zone = IANAZone.isValidZone(a) ? a : 'UTC';
			var m = momentLuxon();
			m._dt = DateTime.now().setZone(zone);
			m._isValid = m._dt.isValid;
			return m;
		}
		var zone = IANAZone.isValidZone(b) ? b : 'UTC';
		var m = momentLuxon();
		m._dt = DateTime.fromISO(a, { zone: zone });
		m._isValid = m._dt.isValid;
		return m;
	};

	global.moment.tz.zone = function(name) {
		return IANAZone.isValidZone(name) ? { name: name } : null;
	};
})(window);