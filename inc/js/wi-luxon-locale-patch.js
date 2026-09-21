(function () {
	var L = window.luxon;
	if (!L || !L.DateTime) { return; }
	var orig = L.DateTime.prototype.setLocale;
	L.DateTime.prototype.setLocale = function (locale) {
		if (locale && locale.indexOf('_') > -1) {
			try { return orig.call(this, locale.replace(/_/g, '-')); } catch (e) {}
		}
		return orig.call(this, locale);
	};
}());