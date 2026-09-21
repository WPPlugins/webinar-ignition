(function (global) {
    'use strict';

    // Keep in sync with wi_compute_evergreen_registration_dates / inc/autowebinar_get_dates.php

    function normalizeSlotTime(time) {
        if (!time || time === 'no') {
            return '';
        }
        return String(time).trim();
    }

    function flattenTimeSlots(slots) {
        var flat = [];
        (Array.isArray(slots) ? slots : [slots]).forEach(function (slot) {
            if (Array.isArray(slot)) {
                flattenTimeSlots(slot).forEach(function (inner) {
                    if (inner) {
                        flat.push(inner);
                    }
                });
            } else {
                var norm = normalizeSlotTime(slot);
                if (norm) {
                    flat.push(norm);
                }
            }
        });
        return flat.filter(function (v, i, a) {
            return a.indexOf(v) === i;
        });
    }

    function sortTimesDesc(times) {
        return times.slice().sort(function (a, b) {
            var t1 = normalizeSlotTime(a);
            var t2 = normalizeSlotTime(b);
            if (t1 < t2) {
                return 1;
            }
            if (t1 > t2) {
                return -1;
            }
            return 0;
        });
    }

    // PHP date() token -> Luxon token. (M is the standalone month abbreviation, hence LLL.)
    var PHP_TO_LUXON = {
        d: 'dd',
        D: 'ccc',
        j: 'd',
        l: 'cccc',
        N: 'c',
        S: '',
        F: 'LLLL',
        m: 'MM',
        M: 'LLL',
        n: 'M',
        Y: 'yyyy',
        y: 'yy',
        a: 'a',
        A: 'a',
        g: 'h',
        G: 'H',
        h: 'hh',
        H: 'HH',
        i: 'mm',
        s: 'ss'
    };

    function luxonLiteral(ch) {
        // Luxon reads single-quoted text literally; a quote inside is doubled.
        return "'" + ch.replace(/'/g, "''") + "'";
    }

    function phpDateFormatToLuxon(fmt) {
        if (!fmt) {
            return 'cccc, LLLL d, yyyy';
        }
        // Single pass, character by character. The old chained .replace() calls let a later
        // pass re-read text an earlier pass had written ("D" -> "MMM d" then "d" -> "dd" gave
        // "MMM dd" = "Sep 14" instead of "Mon"), so tokens collided.
        var input = String(fmt);
        var out = '';
        for (var i = 0; i < input.length; i++) {
            var ch = input.charAt(i);
            if (ch === '\\') {
                i += 1;
                if (i < input.length) {
                    var escaped = input.charAt(i);
                    out += /[A-Za-z]/.test(escaped) ? luxonLiteral(escaped) : escaped;
                } else {
                    out += '\\';
                }
                continue;
            }
            if (Object.prototype.hasOwnProperty.call(PHP_TO_LUXON, ch)) {
                out += PHP_TO_LUXON[ch];
                continue;
            }
            if (/[A-Za-z]/.test(ch)) {
                // Unknown token: render it literally instead of letting Luxon reinterpret it.
                out += luxonLiteral(ch);
                continue;
            }
            out += ch;
        }
        return out;
    }

    function resolveEffectiveTz(config, visitorTz) {
        if (config.timezoneMode === 'fixed' && config.fixedTimezone) {
            return config.fixedTimezone;
        }
        if (visitorTz) {
            return visitorTz;
        }
        if (config.fixedTimezone) {
            return config.fixedTimezone;
        }
        try {
            return Intl.DateTimeFormat().resolvedOptions().timeZone || 'UTC';
        } catch (eIntl) {
            return 'UTC';
        }
    }

    function parseTimeOnDate(DateTime, dateStr, timeStr, zone) {
        var dt = DateTime.fromFormat(dateStr + ' ' + timeStr, 'yyyy-MM-dd h:mm a', { zone: zone });
        if (!dt.isValid) {
            dt = DateTime.fromFormat(dateStr + ' ' + timeStr, 'yyyy-MM-dd HH:mm', { zone: zone });
        }
        if (!dt.isValid) {
            dt = DateTime.fromFormat(dateStr + ' ' + timeStr, 'yyyy-MM-dd h:mm:ss a', { zone: zone });
        }
        return dt;
    }

    function weekdayFromYmd(DateTime, mysqlDate, zone) {
        var dt = DateTime.fromISO(mysqlDate + 'T12:00:00', { zone: zone });
        return dt.isValid ? dt.toFormat('cccc').toLowerCase() : '';
    }

    function compute(config, visitorTz) {
        var DateTime = global.luxon && global.luxon.DateTime;
        if (!DateTime || !config) {
            return null;
        }

        var tz = resolveEffectiveTz(config, visitorTz);
        var displayTz = (config.timezoneMode === 'fixed' && visitorTz) ? visitorTz : tz;
        var convertFixedLabels = config.timezoneMode === 'fixed' && displayTz && displayTz !== tz;
        var dayToggle = config.weekdays || {};
        var blacklisted = config.blacklistedDates || [];
        var timeSlots = config.timeSlots || {};
        var dayLimit = parseInt(config.dayLimit, 10) || 7;
        var dayOffset = parseInt(config.dayOffset, 10) || 0;
        var dateFormatLuxon = phpDateFormatToLuxon(config.dateFormat);
        var locale = config.locale || undefined;

        var datetimeNow = DateTime.now().setZone(tz);
        var weekdayNow = datetimeNow.toFormat('cccc').toLowerCase();

        if (timeSlots[weekdayNow] && timeSlots[weekdayNow].length) {
            var todaySlots = sortTimesDesc(flattenTimeSlots(timeSlots[weekdayNow]));
            var latestSlot = todaySlots[0] || '';
            var compareDt = parseTimeOnDate(DateTime, datetimeNow.toFormat('yyyy-MM-dd'), latestSlot, tz);
            if (compareDt.isValid) {
                var nowUtc = datetimeNow.toUTC();
                var compareUtc = compareDt.toUTC();
                if (nowUtc.toMillis() > compareUtc.toMillis()) {
                    datetimeNow = datetimeNow.plus({ days: 1 });
                }
            }
        }

        if (dayOffset > 0) {
            datetimeNow = datetimeNow.plus({ days: dayOffset });
        }

        var datetimeObjects = [];
        var safety = 0;
        while (datetimeObjects.length < dayLimit && safety < 400) {
            safety += 1;
            var wd = datetimeNow.toFormat('cccc').toLowerCase();
            var ymd = datetimeNow.toFormat('yyyy-MM-dd');
            var skipDay = blacklisted.indexOf(ymd) !== -1 || String(dayToggle[wd] || '').trim() !== 'yes';
            if (skipDay) {
                datetimeNow = datetimeNow.plus({ days: 1 });
                continue;
            }
            datetimeObjects.push(datetimeNow);
            datetimeNow = datetimeNow.plus({ days: 1 });
        }

        var dates = {};
        var times = {};

        if (config.instantAccess && config.instantAccess.enabled) {
            dates.instant_access = config.instantAccess.label || 'Instant Access';
        }

        datetimeObjects.forEach(function (dt) {
            var key = dt.toFormat('yyyy-MM-dd');
            dates[key] = dt.setLocale(locale).toFormat(dateFormatLuxon);
        });

        var timeLabels = {};
        var dateLabels = {};
        Object.keys(dates).forEach(function (mysqlDate) {
            if (mysqlDate === 'instant_access') {
                return;
            }
            var wdFull = weekdayFromYmd(DateTime, mysqlDate, tz);
            if (timeSlots[wdFull] && timeSlots[wdFull].length) {
                times[mysqlDate] = flattenTimeSlots(timeSlots[wdFull]);
                if (convertFixedLabels) {
                    times[mysqlDate].forEach(function (slot, index) {
                        var sourceDt = parseTimeOnDate(DateTime, mysqlDate, slot, tz);
                        if (!sourceDt.isValid) {
                            return;
                        }
                        var localDt = sourceDt.setZone(displayTz);
                        if (!timeLabels[mysqlDate]) {
                            timeLabels[mysqlDate] = {};
                        }
                        if (!dateLabels[mysqlDate]) {
                            dateLabels[mysqlDate] = {};
                        }
                        timeLabels[mysqlDate][slot] = localDt.toFormat('HH:mm');
                        dateLabels[mysqlDate][slot] = localDt.setLocale(locale).toFormat(dateFormatLuxon);
                        if (index === 0) {
                            dates[mysqlDate] = dateLabels[mysqlDate][slot];
                        }
                    });
                }
            } else {
                delete dates[mysqlDate];
            }
        });

        return {
            dates: dates,
            times_by_date: times,
            time_labels_by_date: timeLabels,
            date_labels_by_date: dateLabels,
            tz: tz
        };
    }

    global.WiEvergreenDates = {
        compute: compute
    };

    function populatePendingDateSelects() {
        if (!global.document || !global.luxon) {
            return;
        }
        var selects = document.querySelectorAll('.webinar_start_date');
        Array.prototype.forEach.call(selects, function (select) {
            var first = select.options && select.options.length ? select.options[0] : null;
            if (!first || first.value !== 'none') {
                return;
            }
            var container = select.closest('.eventDate') || document;
            var webinarId = (container.getAttribute && container.getAttribute('data-wi-webinar-id')) || '';
            if (!webinarId) {
                var form = document.querySelector('.wi-optin-form input[name="wi_webinar_id"]');
                webinarId = form ? form.value : '';
            }
            var script = container.querySelector('script.wi-eg-schedule-config');
            if (!script && webinarId) {
                script = document.getElementById('wi-eg-schedule-' + webinarId);
            }
            if (!script) {
                return;
            }
            try {
                var config = JSON.parse(script.textContent || script.innerText || '{}');
                var tzInput = document.querySelector('input[name="wi_registrant_timezone"], #timezone_user');
                var payload = compute(config, tzInput && tzInput.value ? tzInput.value : '');
                if (!payload || !payload.dates) {
                    return;
                }
                select.innerHTML = '';
                Object.keys(payload.dates).forEach(function (key) {
                    var option = document.createElement('option');
                    option.value = key;
                    option.textContent = payload.dates[key];
                    select.appendChild(option);
                });
                select.setAttribute('data-wi-eg-fallback-filled', '1');
                var timeSelect = container.querySelector('#webinar_start_time, .webinar_start_time');
                if (timeSelect && payload.times_by_date) {
                    timeSelect.setAttribute('data-wi-eg-times', JSON.stringify(payload.times_by_date));
                    var selected = select.value;
                    var times = payload.times_by_date[selected] || [];
                    if (times.length) {
                        timeSelect.innerHTML = '';
                        times.forEach(function (time) {
                            var option = document.createElement('option');
                            option.value = time;
                            option.textContent = time;
                            timeSelect.appendChild(option);
                        });
                    }
                }
                select.dispatchEvent(new Event('change', { bubbles: true }));
            } catch (e) {
                return;
            }
        });
    }

    if (global.document) {
        document.addEventListener('DOMContentLoaded', populatePendingDateSelects);
        global.addEventListener('load', populatePendingDateSelects);
        var attempts = 0;
        var timer = global.setInterval(function () {
            attempts++;
            populatePendingDateSelects();
            var selects = document.querySelectorAll('.webinar_start_date');
            if (attempts >= 30 || (selects.length && !document.querySelector('.webinar_start_date option[value="none"]'))) {
                global.clearInterval(timer);
            }
        }, 2000);
    }
}(typeof window !== 'undefined' ? window : this));
