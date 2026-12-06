(function($) {
    'use strict';

    // Hint: If you are reading this file for the first time, then start at the the "init" method.

    // This file is the first attempt to merge the bulk of the Javascript code that is duplicated across index.php, index_ss.php and index_cp.php,
    // into one? external file that can be reused in all 3 registration templates.
	// jQuery(document).ready(function ($) {
	// 	let shouldRedirect = true;

	// 	$('.wi_webinar_status').each(function () {
	// 		if ($(this).val() === 'not_redirect') {
	// 			shouldRedirect = false;
	// 			return false; // break the loop early
	// 		}
	// 	});

	// 	if (shouldRedirect) {
	// 		setTimeout(function () {
	// 			window.location = window.WEBINARIGNITION.home_url;
	// 		}, 20000);		}
	// });
    var initialWebinarignition = {
        webinarId: 0,
        webinarType: '',
        ajaxUrl: '',
        thankYouPageUrl: '',
        useCustomThankYouUrl: false,
        arUrl: 'none',
        paidCode: '',
        paymentProvider: 'unknown',
        isPaidWebinar: false,
        isSigningUpWithFB: false,
        fbUserData: {},
        userTimezone: '',
        scheduleType: '',
        leadDeviceInfo: {},
        userIp: '',

        // This is for values only used in live webinars.
        live: {

        },

        // This is for values only used in evergreen webinars.
        evergreen: {
            'schedules': {
                'custom': {
                    maxTime: '',
                },
                'fixed': {},
                'delayed': {},
            }

        },
        addQueryArg: function(arg, arg_value, url) {
            if (!url) {
                return url;
            }
            // Replace existing `arg=value` / bare `arg` in query instead of blindly appending
            // (prevented duplicate `lid=` / `webinar=` that broke downstream TY/live redirects).
            var qIdx = url.indexOf('?');
            var base = qIdx === -1 ? url : url.substring(0, qIdx);
            var query = qIdx === -1 ? '' : url.substring(qIdx + 1);
            var hashIdx = query.indexOf('#');
            var hash = '';
            if (hashIdx !== -1) {
                hash = query.substring(hashIdx);
                query = query.substring(0, hashIdx);
            }
            var parts = query ? query.split('&') : [];
            var argStr = String(arg);
            var valStr = String(arg_value == null ? '' : arg_value);
            var encodedName = encodeURIComponent(argStr);
            var newPair = encodedName + '=' + encodeURIComponent(valStr);
            var replaced = false;
            for (var i = 0; i < parts.length; i++) {
                if (!parts[i]) { continue; }
                var eq = parts[i].indexOf('=');
                var name = eq === -1 ? parts[i] : parts[i].substring(0, eq);
                if (name === argStr || name === encodedName) {
                    if (replaced) {
                        parts.splice(i, 1);
                        i--;
                        continue;
                    }
                    parts[i] = newPair;
                    replaced = true;
                }
            }
            if (!replaced) {
                parts.push(newPair);
            }
            var result = base;
            var filtered = parts.filter(function(p){ return !!p; });
            if (filtered.length) {
                result += '?' + filtered.join('&');
            }
            result += hash;
            return result;
        },
        // Stufe B FUND 2: read the lead id and the tab handle from a registration response.
        // The structured JSON envelope wins over the X-WI-Ptab header, so the handle still
        // arrives when a proxy drops the custom header. Falls back to the header for old
        // servers that answer with the plain id/hash body only.
        readLeadResponse: function(raw, xhr) {
            var leadId = raw;
            var wiPtab = '';
            if (raw && typeof raw === 'object') {
                if (raw.wi_ptab) { wiPtab = String(raw.wi_ptab); }
                if (raw.lid != null) { leadId = raw.lid; }
            } else if (typeof raw === 'string' && raw.charAt(0) === '{') {
                try {
                    var parsed = JSON.parse(raw);
                    if (parsed && typeof parsed === 'object') {
                        if (parsed.wi_ptab) { wiPtab = String(parsed.wi_ptab); }
                        if (parsed.lid != null) { leadId = parsed.lid; }
                    }
                } catch (e) {
                    // Not the JSON envelope — keep the plain body.
                }
            }
            if (!wiPtab && xhr && typeof xhr.getResponseHeader === 'function') {
                wiPtab = xhr.getResponseHeader('X-WI-Ptab') || '';
            }
            return { leadId: leadId, wiPtab: wiPtab };
        },
        getAjaxUrl: function() {
            if (this.ajaxUrl) {
                return this.ajaxUrl;
            }
            if (window.WEBINARIGNITION && window.WEBINARIGNITION.ajax_url) {
                this.ajaxUrl = window.WEBINARIGNITION.ajax_url;
                return this.ajaxUrl;
            }
            if (window.ajaxurl) {
                this.ajaxUrl = window.ajaxurl;
                return this.ajaxUrl;
            }
            var restLink = document.querySelector('link[rel="https://api.w.org/"]');
            if (restLink && restLink.href) {
                this.ajaxUrl = restLink.href.replace(/\/wp-json\/?$/, '/wp-admin/admin-ajax.php');
                return this.ajaxUrl;
            }
            this.ajaxUrl = window.location.origin + '/wp-admin/admin-ajax.php';
            return this.ajaxUrl;
        },
        getNonce: function() {
            if (window.WEBINARIGNITION && window.WEBINARIGNITION.nonce) {
                return window.WEBINARIGNITION.nonce;
            }
            if (this.nonce) {
                return this.nonce;
            }
            if (typeof window.webinarData !== 'undefined' && window.webinarData.nonce) {
                return window.webinarData.nonce;
            }
            if (typeof wiRegJS !== 'undefined' && wiRegJS.ajax_nonce) {
                return wiRegJS.ajax_nonce;
            }
            return '';
        },
        setNonce: function(nonce) {
            if (!nonce) {
                return;
            }
            window.WEBINARIGNITION = window.WEBINARIGNITION || {};
            window.WEBINARIGNITION.nonce = nonce;
            this.nonce = nonce;
        },
        refreshNonce: function(done) {
            var ajaxUrl = this.getAjaxUrl();
            if (!ajaxUrl) {
                if (typeof done === 'function') { done(false); }
                return;
            }
            $.post(ajaxUrl, { action: 'webinarignition_get_fresh_nonce' }, function(resp) {
                if (resp && resp.success && resp.data && resp.data.nonce) {
                    wi.setNonce(resp.data.nonce);
                    if (typeof done === 'function') { done(true); }
                    return;
                }
                if (typeof done === 'function') { done(false); }
            }, 'json').fail(function() {
                if (typeof done === 'function') { done(false); }
            });
        },
        syncRuntimeConfigFromDom: function() {
            var $scope = wi.currentForm && wi.currentForm.length
                ? wi.currentForm
                : $('.wi-optin-form').first().length
                    ? $('.wi-optin-form').first()
                    : $('.optinFormArea').first();
            if ($scope.length && !this.webinarId) {
                this.webinarId = $scope.find('input[name="wi_webinar_id"]').val() || this.webinarId;
            }
            if ($scope.length && !this.webinarType) {
                this.webinarType = $scope.find('input[name="wi_webinar_type"]').val() || this.webinarType;
            }
            if ($scope.length && !this.thankYouPageUrl) {
                this.thankYouPageUrl = $scope.find('input[name="wi_webinar_ty_url"]').val() || this.thankYouPageUrl;
            }
            if ($scope.length) {
                var joinBase = $scope.find('input[name="wi_webinar_join_url"]').val();
                if (joinBase) {
                    this.liveJoinRoomBase = joinBase;
                }
            }
            this.ajaxUrl = this.getAjaxUrl();
        },
        buildLiveJoinUrl: function(leadId) {
            var base = this.liveJoinRoomBase || this.custom_webinar_page_url || this.webinarUrl || '';
            if (!base || !leadId) {
                return '';
            }
            var url = this.addQueryArg('live', '1', base);
            url = this.addQueryArg('webinar', '1', url);
            url = this.addQueryArg('lid', leadId, url);
            url = this.addQueryArg('watch_type', 'live', url);
            if (this.paidCode) {
                url = this.addQueryArg(this.paidCode, '', url);
            }
            return url;
        },
        isEvergreenImmediateJoin: function(slotUnixSec, scheduleType) {
            var st = String(scheduleType || this.scheduleType || '');
            if (st !== 'fixed' && st !== 'delayed') {
                return false;
            }
            var slotUnix = parseInt(slotUnixSec, 10) || 0;
            if (slotUnix <= 0) {
                return false;
            }
            return (slotUnix * 1000) <= (Date.now() + (5 * 60 * 1000));
        },
        videoFixes: function() {
            //This is to prevent auto-playing videos on Thank You page; see https://support.digitalkickstart.com/helpdesk/tickets/179864
            if(window.self !== window.top) {
                $('#videoBlock').remove();
            }

            // VIDEO FIXES:
            var wi_video_fix_w;
            var wi_video_fix_h;
            if ($(window).width() < 480) {
                //mobile size
                wi_video_fix_w = 287;
                wi_video_fix_h = 215;
            } else {
                wi_video_fix_w = 500;
                wi_video_fix_h = 281;
            }
            $('.videoBlock').find("embed, object").height(wi_video_fix_h).width(wi_video_fix_w);

            var iframeBlocks = $('.videoBlock').find("iframe");

            if (iframeBlocks.length) {
                iframeBlocks.each(function() {
                    var iframeBlock = $(this);

                    var styles = {
                        "position" : "absolute",
                        "width": "100%",
                        "height": "100%",
                        "left": "0",
                        "top": "0"
                    };

                    iframeBlock.css( styles );

                    // iframeBlock.wrap( "<div class='ctaAreaVideo-aspect-ratio'></div>" );
                    iframeBlock.wrap( "<div class='ctaAreaVideo-aspect-ratio' style='position: relative;width: 100%;height: 0;padding-bottom: 56.25%;'></div>" );
                });
            }

            iframeBlocks = $('.ctaArea.video').find("iframe");

            if (iframeBlocks.length) {
                iframeBlocks.each(function() {
                    var iframeBlock = $(this);

                    var styles = {
                        "position" : "absolute",
                        "width": "100%",
                        "height": "100%",
                        "left": "0",
                        "top": "0"
                    };

                    iframeBlock.css( styles );

                    // iframeBlock.wrap( "<div class='ctaAreaVideo-aspect-ratio'></div>" );
                    iframeBlock.wrap( "<div class='ctaAreaVideo-aspect-ratio' style='position: relative;width: 100%;height: 0;padding-bottom: 56.25%;'></div>" );
                });
            }
        },

        trackVisitor: function() {
            // P102: legacy track_view / track_view_total counters replaced by the funnel
            // reach beacon (assets/wi-funnel-beacon.js). Kept as a no-op for BC.
        },

        validateEmail: function(email) {
            var re = /^(([^<>()\[\]\\.,;:\s@"]+(\.[^<>()\[\]\\.,;:\s@"]+)*)|(".+"))@((\[[0-9]{1,3}\.[0-9]{1,3}\.[0-9]{1,3}\.[0-9]{1,3}])|(([a-zA-Z\-0-9]+\.)+[a-zA-Z]{2,}))$/;
            return re.test(email);
        },

        getTx: function(key, fallback) {
            if (wi.translations && wi.translations[key]) {
                return wi.translations[key];
            }
            if (window.WEBINARIGNITION && window.WEBINARIGNITION.translations && window.WEBINARIGNITION.translations[key]) {
                return window.WEBINARIGNITION.translations[key];
            }
            return fallback || '';
        },

        announceFieldError: function(errorEl, message) {
            if (!errorEl || !errorEl.length) {
                return;
            }
            if (message) {
                errorEl.text('');
                errorEl.text(message);
            }
            errorEl.removeAttr('aria-hidden');
            // #dunkel (Tobias 2026-11-08): the capsule (rose surface, dark ink, padding) hangs on
            // .visible in wi-sc-form.css. jQuery show() only toggled display, so a dark role palette
            // left the message as bare dark red text on the dark card (measured 1.51:1).
            errorEl.addClass('visible');
            errorEl.show();
        },

        shouldSkipLocalEmailCheck: function(emailField) {
            if (emailField && emailField.length && (emailField.prop('readonly') || emailField.is(':hidden'))) {
                return true;
            }
            return window.location.search.indexOf('register-now') !== -1;
        },

        localEmailCheck: function(emailField, email) {
            if (wi.shouldSkipLocalEmailCheck(emailField)) {
                return { valid: true, message: '' };
            }
            var parts = String(email || '').toLowerCase().split('@');
            var domain = parts.length > 1 ? parts.pop() : '';
            var blockedDomains = [
                'example.com',
                'example.org',
                'example.net',
                'invalid',
                'test.com',
                'mailinator.com',
                'guerrillamail.com'
            ];
            var localizedDomains = (window.WEBINARIGNITION && window.WEBINARIGNITION.wi_disposable_domains) ? window.WEBINARIGNITION.wi_disposable_domains : [];
            if (typeof localizedDomains === 'string') {
                try {
                    localizedDomains = JSON.parse(localizedDomains);
                } catch (err) {
                    localizedDomains = localizedDomains.split(',');
                }
            }
            if ($.isArray(localizedDomains)) {
                blockedDomains = blockedDomains.concat(localizedDomains);
            }
            var disposableMessage = wi.getTx('disposable_email_message', 'Please use a real email address. Temporary email services are not allowed.');
            for (var i = 0; i < blockedDomains.length; i++) {
                var blockedDomain = String(blockedDomains[i] || '').toLowerCase().replace(/^\.+/, '');
                if (blockedDomain && (domain === blockedDomain || domain.slice(-1 - blockedDomain.length) === '.' + blockedDomain)) {
                    return { valid: false, message: disposableMessage };
                }
            }
            return { valid: true, message: '' };
        },

        runEmailFieldCheck: function(emailField) {
            var email = emailField.val();
            if (!email) {
                return;
            }
            if (/^\{[A-Z0-9_:]+\}$/.test(String(email).trim()) || String(email).trim().toUpperCase() === 'EMAIL') {
                return;
            }
            if (!wi.validateEmail(email)) {
                wi.showEmailError(emailField, wi.getTx('verify_email', 'Please enter a valid email address'));
                return;
            }
            var localEmailCheck = wi.localEmailCheck(emailField, email);
            if (!localEmailCheck.valid) {
                wi.showEmailError(emailField, localEmailCheck.message);
            } else if (emailField.attr('data-wi-domain-checked') === wi.getEmailDomain(email) && emailField.attr('data-wi-domain-valid') === 'false') {
                wi.showEmailError(emailField, emailField.attr('data-wi-domain-message') || wi.getTx('email_real_access', 'Please use a real email address for your webinar access.'));
            } else if (!emailField.hasClass('required') || email) {
                wi.clearEmailError(emailField);
                wi.checkEmailDomainOnBlur(emailField, email);
            }
        },

        scheduleEmailFieldCheck: function(emailField) {
            if (!emailField || !emailField.length) {
                return;
            }
            clearTimeout(emailField.data('wiEmailCheckTimer'));
            emailField.data('wiEmailCheckTimer', setTimeout(function () {
                wi.runEmailFieldCheck(emailField);
            }, 650));
        },

        scanPrefilledEmailFields: function(force) {
            $('input[name="optEmail"]').each(function () {
                var $field = $(this);
                var email = String($field.val() || '');
                if (!email) {
                    return;
                }
                if (force || $field.attr('data-wi-last-email-value') !== email) {
                    $field.attr('data-wi-last-email-value', email);
                    wi.scheduleEmailFieldCheck($field);
                }
            });
        },

        startEmailAutofillWatcher: function() {
            var runs = 0;
            clearInterval(wi._emailAutofillWatcher);
            wi._emailAutofillWatcher = setInterval(function () {
                runs++;
                wi.scanPrefilledEmailFields(false);
                if (runs >= 30) {
                    clearInterval(wi._emailAutofillWatcher);
                }
            }, 500);
        },

        // The mail server only cares about what comes after the @. Two visitors
        // typing different names at the same domain (or one visitor fixing a typo
        // in their name) do not need a second domain lookup — only a changed
        // domain does. Keying the "already checked" marker by domain instead of
        // the full address is what lets checkEmailDomainOnBlur below skip the
        // repeat AJAX call safely.
        getEmailDomain: function(email) {
            var parts = String(email || '').toLowerCase().split('@');
            return parts.length > 1 ? parts.pop() : '';
        },

        checkEmailDomainOnBlur: function(emailField, email) {
            if (wi.shouldSkipLocalEmailCheck(emailField) || !wi.ajaxUrl || !window.WEBINARIGNITION || !window.WEBINARIGNITION.nonce) {
                return;
            }
            var domain = wi.getEmailDomain(email);
            if (!domain) {
                return;
            }
            if (emailField.attr('data-wi-domain-checking') === domain || emailField.attr('data-wi-domain-checked') === domain) {
                return;
            }
            emailField.attr('data-wi-domain-checking', domain);
            $.ajax({
                type: 'post',
                url: wi.ajaxUrl,
                data: {
                    action: 'webinarignition_check_email_is_of_non_subscriber',
                    security: window.WEBINARIGNITION.nonce,
                    user_allowed: 'subscriber',
                    email: email,
                    id: wi.webinarId || wi.getWebinarId(),
                    current_locale: (wi.translations && wi.translations.current_locale) ? wi.translations.current_locale : ''
                },
                success: function (response) {
                    emailField.removeAttr('data-wi-domain-checking');
                    if (wi.getEmailDomain(emailField.val()) !== domain) {
                        return;
                    }
                    emailField.attr('data-wi-domain-checked', domain);
                    if (response && response.email_valid === false) {
                        emailField.attr('data-wi-domain-valid', 'false');
                        emailField.attr('data-wi-domain-message', response.message || wi.getTx('email_real_access', 'Please use a real email address for your webinar access.'));
                        wi.showEmailError(emailField, emailField.attr('data-wi-domain-message'));
                    } else {
                        emailField.attr('data-wi-domain-valid', 'true');
                        emailField.removeAttr('data-wi-domain-message');
                    }
                },
                error: function () {
                    emailField.removeAttr('data-wi-domain-checking');
                }
            });
        },

        showEmailError: function(emailField, message) {
            emailField.addClass("errorField");
            emailField.removeClass("successField");
            var emailError = emailField.closest('.wiFormGroup').find('.wi-error-message').first();
            if (emailError.length) {
                if (!emailError.attr('data-wi-original-message')) {
                    emailError.attr('data-wi-original-message', emailError.text());
                }
                wi.announceFieldError(emailError, message);
                if (emailError.attr('id')) {
                    emailField.attr('aria-describedby', emailError.attr('id'));
                }
                emailField.attr('aria-invalid', 'true');
            }
        },

        clearEmailError: function(emailField) {
            emailField.addClass("successField");
            emailField.removeClass("errorField");
            var emailErrorHide = emailField.closest('.wiFormGroup').find('.wi-error-message').first();
            if (emailErrorHide.length) {
                if (emailErrorHide.attr('data-wi-original-message')) {
                    emailErrorHide.text(emailErrorHide.attr('data-wi-original-message'));
                }
                emailErrorHide.attr('aria-hidden', 'true');
                // #dunkel: take the capsule off with the text, never leave an empty rose box.
                emailErrorHide.removeClass('visible');
                emailErrorHide.hide();
            }
            emailField.removeAttr('aria-describedby');
            emailField.removeAttr('aria-invalid');
        },

        // intl-tel-input v29 phone errors: same pattern as the email error above, so the
        // visitor gets a plain-language message ("Please check your phone number"), never a
        // library error code (§15 / §32). The #phoneError span is shared with the required
        // check; its original text is restored by clearPhoneError.
        showPhoneError: function(phoneField, message) {
            phoneField.addClass("errorField");
            phoneField.removeClass("successField");
            var phoneError = phoneField.closest('.wiFormGroup').find('.wi-error-message').first();
            if (phoneError.length) {
                if (!phoneError.attr('data-wi-original-message')) {
                    phoneError.attr('data-wi-original-message', phoneError.text());
                }
                wi.announceFieldError(phoneError, message);
                if (phoneError.attr('id')) {
                    phoneField.attr('aria-describedby', phoneError.attr('id'));
                }
                phoneField.attr('aria-invalid', 'true');
            }
        },

        clearPhoneError: function(phoneField) {
            phoneField.addClass("successField");
            phoneField.removeClass("errorField");
            var phoneErrorHide = phoneField.closest('.wiFormGroup').find('.wi-error-message').first();
            if (phoneErrorHide.length) {
                if (phoneErrorHide.attr('data-wi-original-message')) {
                    phoneErrorHide.text(phoneErrorHide.attr('data-wi-original-message'));
                }
                phoneErrorHide.attr('aria-hidden', 'true');
                // #dunkel: take the capsule off with the text, never leave an empty rose box.
                phoneErrorHide.removeClass('visible');
                phoneErrorHide.hide();
            }
            phoneField.removeAttr('aria-describedby');
            phoneField.removeAttr('aria-invalid');
        },

        // Returns the intl-tel-input v29 instance for the phone field, or null when the field
        // is not enhanced (library missing / init failed) → caller keeps the legacy behaviour.
        getPhoneIntlTelInput: function(phoneField) {
            if (!phoneField || !phoneField.length) {
                return null;
            }
            if (typeof window.intlTelInput !== 'function') {
                return null;
            }
            try {
                return window.intlTelInput.getInstance(phoneField[0]);
            } catch (e) {
                return null;
            }
        },

        validateRegistrationFieldOnBlur: function(field) {
            if (!field || !field.length || field.is(':hidden') || field.attr('type') === 'hidden' || field.attr('name') === 'optEmail') {
                return;
            }

            var type = String(field.attr('type') || '').toLowerCase();
            var isRequired = field.hasClass('required') || field.prop('required');
            var hasValue = (type === 'checkbox' || type === 'radio') ? field.is(':checked') : String(field.val() || '').trim() !== '';

            if (isRequired && !hasValue) {
                wi.fieldError(field);
                return;
            }

            if (hasValue || !isRequired) {
                wi.fieldClear(field);
            }
        },

       fieldError(field, errorId) {
            var group = field.closest('.wiFormGroup, .customFieldDiv, .gdprConsentField');
            var errorEl = group.find('.wi-error-message').first();

            field.attr("aria-invalid", true);
            field.addClass("errorField");
            field.removeClass("successField");

            if (errorEl.length) {
                if (errorEl.attr('id')) {
                    field.attr("aria-describedby", errorEl.attr('id'));
                }
                wi.announceFieldError(errorEl);
            }
            return false;
        },

        fieldClear(field, errorId) {
            var group = field.closest('.wiFormGroup, .customFieldDiv, .gdprConsentField');
            var errorEl = group.find('.wi-error-message').first();

            field.addClass("successField");
            field.removeClass("errorField");
            field.removeAttr("aria-describedby");
            field.removeAttr("aria-invalid");

            if (errorEl.length) {
                // #dunkel: the capsule lives on .visible, so it has to go with the message.
                errorEl.removeClass('visible');
                errorEl.hide();
            }
        },

         validateField(field, errorId) {
            if (field.length && field.hasClass("required") && field.val() === "") {
                return wi.fieldError(field, errorId);
            } else if (field.val() !== "") {
                wi.fieldClear(field, errorId);
            }
        },



        objectifyForm: function (formArray) {

            var returnObj = {};
            for (var i = 0, len = formArray.length; i < len; i++) {
                returnObj[formArray[i]['name']] = formArray[i]['value'];
            }
            return returnObj;
        },

        validateForm: function() {
            var is_form_valid = true;

            // Determine the current form context
            var $scope = wi.currentForm && wi.currentForm.length
                ? wi.currentForm
                : $('.wi-optin-form').first().length
                    ? $('.wi-optin-form').first()
                    : $('.optinFormArea').first();

            // Get registration form values scoped to the current form
            var fullNameField = $scope.find('input[name="optName"]');
            var fullName = fullNameField.val();

            var firstNameField = $scope.find('input[name="optFName"], input[name="optName"].optNamer').first();
            var firstName = firstNameField.val();

            var lastNameField = $scope.find('input[name="optLName"]');
            var lastName = lastNameField.val();

            var emailField = $scope.find('input[name="optEmail"]');
            var email = emailField.val();

            var phoneField = $scope.find('input[name="optPhone"], input.wi_phone_number').first();
            var phone = phoneField.val();

            var optSalutationField = $scope.find('input[name="optSalutation"]');
            var optReasonField = $scope.find('input[name="optReason"]');
           
            if (fullName == "#firstlast#") {
                // using first & last name
                fullName = firstName + " " + lastName;
                $("#ar-name").val(firstName);
                $("#ar-lname").val(lastName);
            } else {
                // just full name
                $("#ar-name").val(fullName);
                $("#ar-lname").val(lastName);
            }


            // Validation
            if (wi.validateField(firstNameField, "firstNameError") == false) {
                is_form_valid = false;
            }

            if (wi.validateField(lastNameField, "lastNameError") == false) {
                is_form_valid = false;
            }

            if (wi.validateField(fullNameField, "fullNameError") == false) {
                is_form_valid = false;
            }

            if (wi.validateField(phoneField, "phoneError") == false) {
                is_form_valid = false;
            }

            // intl-tel-input v29 (2026-09-07): when the field is enhanced, validate the real
            // number and normalise it to E.164 (e.g. +491512345678) BEFORE it is stored /
            // forwarded — that is what keeps the data clean for CRM & WhatsApp integrations.
            // When no instance exists (no JS/lib, init failed) the legacy behaviour stays:
            // only the required check above, raw value passes through, server-side fallback
            // handles it.
            var phoneIti = wi.getPhoneIntlTelInput(phoneField);
            var phoneHasValue = (phone !== '' && phone !== undefined && phone !== null);
            if (phoneIti && phoneHasValue) {
                var phoneValid = false;
                try {
                    phoneValid = phoneIti.isValidNumber();
                } catch (phoneValErr) {
                    phoneValid = false;
                }
                if (!phoneValid) {
                    is_form_valid = false;
                    wi.showPhoneError(phoneField, wi.getTx('invalid_phone', 'Please check your phone number and try again.'));
                } else {
                    wi.clearPhoneError(phoneField);
                    try {
                        phone = phoneIti.getNumber(); // E.164
                    } catch (phoneE164Err) {
                        // getNumber() should never throw with the bundled utils build; on a
                        // failure keep the raw value rather than blocking the participant.
                    }
                    // Keep every consumer consistent (payload, field value, custom-field
                    // snapshots like getRegisterFormData): the clean E.164 is what travels.
                    phoneField.val(phone);
                    // Sync the hidden AR form field (iframe lead-transfer mode) — same wiring as
                    // #ar-name / #ar-email above. Only runs when the host configured an ar_phone
                    // mapping, so no new data leaves the site beyond what the host asked for.
                    var arPhoneEl = $('#ar-phone');
                    if (arPhoneEl.length) {
                        arPhoneEl.val(phone);
                    }
                }
            }

            if (wi.validateField(optSalutationField, "salutationError") == false) {
                is_form_valid = false;
            }

			if (wi.validateField(optReasonField, "reasonError") == false) {
                is_form_valid = false;
            }

            if ( email == "" ) {
                is_form_valid = false;
                wi.showEmailError(emailField, wi.getTx('email_required', 'Email required'));
            } else if ( ! wi.validateEmail(email) ) {
                is_form_valid = false;
                wi.showEmailError(emailField, wi.getTx('verify_email', 'Please enter a valid email address'));
            }   else if( email != "" ) {
                var localEmailCheck = wi.localEmailCheck(emailField, email);
                if (!localEmailCheck.valid) {
                    is_form_valid = false;
                    wi.showEmailError(emailField, localEmailCheck.message);
                } else if (emailField.attr('data-wi-domain-checked') === wi.getEmailDomain(email) && emailField.attr('data-wi-domain-valid') === 'false') {
                    is_form_valid = false;
                    wi.showEmailError(emailField, emailField.attr('data-wi-domain-message') || wi.getTx('email_real_access', 'Please use a real email address for your webinar access.'));
                } else {
                    $("#ar-email").val(email);
                    wi.clearEmailError(emailField);
                }
            }


            for (let i = 1; i <= 18; i++) {
                let optCustom   = $scope.find('#optCustom_' + i);
                let ar_custom   = $('#ar_custom_' + i);
                let errorId     = "custom" + i + "Error";

                if (optCustom.length) {
                    let optCustom_val = optCustom.val();

                    if (optCustom.hasClass("required")) {
                        if (optCustom.attr('type') === 'checkbox' && !optCustom.is(':checked')) {
                            is_form_valid = wi.fieldError(optCustom, errorId);
                        } else if (optCustom.attr('type') !== 'checkbox' && optCustom_val === '') {
                            is_form_valid = wi.fieldError(optCustom, errorId);
                        } else {
                            wi.fieldClear(optCustom, errorId);
                        }
                    } else {
                        wi.fieldClear(optCustom, errorId);
                    }

                    // ✅ Keep your hidden field sync logic
                    if (ar_custom.length) {
                        if (optCustom.attr('type') === 'checkbox') {
                            ar_custom.val(optCustom.is(':checked') ? 'yes' : 'no');
                        } else {
                            ar_custom.val(optCustom_val);
                        }
                    }
                }
            }


       

            // var i;
            // for( i=1; i<=18; i++ ){
            //     var optCustom         = $('#optCustom_'  + i);
            //     var ar_custom         = $('#ar_custom_'  + i);

            //     if( optCustom.length ) {
            //         var optCustom_val   = optCustom.val();

            //         if( optCustom.hasClass( "required" ) && ( optCustom.attr('type') == 'checkbox' && optCustom.is(':checked') === false ) ){
            //             optCustom.addClass("errorField");
            //             optCustom.removeClass("successField");
            //             is_form_valid = false;
            //             $("#custom" + i + "Error").show();
            //         } else if( optCustom.hasClass( "required" ) && ( optCustom_val == '' ) ){
            //             optCustom.addClass("errorField");
            //             optCustom.removeClass("successField");
            //             is_form_valid = false;
            //             $("#custom" + i + "Error").show();

            //         } else {
            //             optCustom.addClass("successField");
            //             optCustom.removeClass("errorField");
            //             $("#custom" + i + "Error").hide();


            //         }

            //         if ( ar_custom.length ) {
            //             if( optCustom.attr('type') == 'checkbox' ) {
            //                 if( optCustom.is(':checked') ) {
            //                     ar_custom.val( 'yes' ); //Set "yes" if checked
            //                 } else {
            //                     ar_custom.val( 'no' );  //"no" otherwise
            //                 }
            //             } else {
            //                 ar_custom.val( optCustom_val );
            //             }
            //         }
            //     }
            // }

            let gdprFields = ['pp','tc','ml'];
            var gdprFields_valid = true;

            $.each(gdprFields, function(index, gdpr_field) {
                var $gdprField = $scope.find('.gdpr-' + gdpr_field + ' input[type="checkbox"]');
                if( $gdprField.length > 0 ) {
                    var $consentWrap = $gdprField.closest('.wi-pp-visibility-wrap, .gdprConsentField');
                    var ppVisible = !$consentWrap.length || $consentWrap.is(':visible');
                    var needsConsent = $gdprField.prop('required') || ($gdprField.attr('data-wi-pp-required') === '1' && ppVisible);
                    if( needsConsent && !$gdprField.is(':checked') ) {
                        wi.fieldError($gdprField);
                        gdprFields_valid = false;
                    } else {
                        wi.fieldClear($gdprField);
                    }
                }
            });

            if(!gdprFields_valid) {
                return false;
            }

            var data = {
                fullName: fullName,
                firstName: firstName,
                lastName: lastName,
                email: email,
                phone: phone
            };

            if( ! is_form_valid ){
                return false;
            }

            window.registrationData = data;

            return data;
        },

        getRegisterFormData: function() {
            let wiRegForm = {};
            let scope = wi.currentForm && wi.currentForm.length
                ? wi.currentForm
                : $('.wi-optin-form').first().length
                    ? $('.wi-optin-form').first()
                    : $('.optinFormArea').first();
            let formField = scope.find('input, select, textarea');

            if (formField.length) {
                formField.each(function(index, field) {
                    let field_name = field.id;
                    let field_value = field.value;
                    if(field.name) {
                        field_name = field.name;
                    }

                    if(field.type === 'checkbox' || field.type === 'radio') {
                        if( $(field).is(':checked') ) {
                            field_value = 'yes';
                        } else {
                            field_value = 'no';
                        }
                    }

                    let field_label = $(field).prev('label[for="' + field.id + '"]').html();
                    field_label = $('<div>' + field_label + '</div>').text();

                    if( !field_label.trim() || field_label.trim() === 'null' || typeof field_label === 'undefined' || field_label === 'undefined' ) {

                        if($(field).attr('placeholder')) {
                            field_label = $(field).attr('placeholder');
                        }
                    }

                    if( (!field_label.trim() || typeof field_label === 'undefined' || field_label === 'undefined') ) {
                        field_label = field_name;
                    }

                    wiRegForm[field_name] = {
                        'label':field_label.trim(),
                        'value':field_value
                    };
                });
            }

            return wiRegForm;
        },

        // Helper function to get webinar ID from current form
        getWebinarId: function() {
            wi.syncRuntimeConfigFromDom();
            if (wi.currentForm && wi.currentForm.length) {
                var formId = wi.currentForm.find('input[name="wi_webinar_id"]').val();
                if (formId) return formId;
            }
            // Fallback to global for backward compatibility
            return wi.webinarId || 0;
        },

        // Helper function to get webinar type from current form
        getWebinarType: function() {
            wi.syncRuntimeConfigFromDom();
            if (wi.currentForm && wi.currentForm.length) {
                var formType = wi.currentForm.find('input[name="wi_webinar_type"]').val();
                if (formType) return formType;
            }
            // Fallback to global for backward compatibility
            return wi.webinarType || 'live';
        },

        // Helper function to get thank you page URL from current form
        getThankYouPageUrl: function() {
            wi.syncRuntimeConfigFromDom();
            if (wi.currentForm && wi.currentForm.length) {
                var formUrl = wi.currentForm.find('input[name="wi_webinar_ty_url"]').val();
                if (formUrl) return formUrl;
            }
            // Fallback to global for backward compatibility
            return wi.thankYouPageUrl || '';
        },

        // UTM parameters from the current page URL — always tracked when present.
        // Only existing non-empty values are returned so a registration without UTM
        // never clears UTM data a returning lead already carries.
        getUtmParams: function() {
            var out = {};
            var keys = ['utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content'];
            try {
                var params = new URLSearchParams(window.location.search);
                for (var i = 0; i < keys.length; i++) {
                    var val = params.get(keys[i]);
                    if (val && String(val).trim() !== '') {
                        out[keys[i]] = String(val).trim();
                    }
                }
            } catch (e) {}
            // #A1UTMSRC: no utm_source on the URL → derive one from the page referrer
            // (facebook.com → facebook, mail.google.com → email). Existing UTMs are never
            // overwritten and utm_medium is never invented. Only with statistics consent:
            // wi-consent.js waits out a late-loading tool and answers false while undecided,
            // and a missing helper fails closed (no derived tracking value).
            if (!out.utm_source) {
                var wiStatsAllowed = (typeof window.wiConsentAllowsStatistics === 'function') ? !!window.wiConsentAllowsStatistics() : false;
                if (wiStatsAllowed) {
                    var refSource = wi.sourceFromReferrer();
                    if (refSource) {
                        out.utm_source = refSource;
                        // Mark it as DERIVED so the server lets it fill an empty stored utm_source
                        // but never overwrite one a first registration already set.
                        out.wi_utm_source_derived = '1';
                    }
                }
            }
            return out;
        },

        // Derive a single utm_source from document.referrer, mirroring the server-side
        // wi_source_from_referrer(): host-boundary match only (facebook.com.evil.com and
        // google.evil.com never match). A referrer from this site returns '' (internal
        // navigation is not a source); an unknown external host is returned bare.
        sourceFromReferrer: function() {
            var map = (typeof wiRegJS !== 'undefined' && wiRegJS.source_map && typeof wiRegJS.source_map === 'object') ? wiRegJS.source_map : {};
            var ref = '';
            try { ref = String(document.referrer || ''); } catch (e) {}
            if (!ref) { return ''; }
            var host = '';
            try { host = String(new URL(ref, window.location.href).hostname || '').toLowerCase(); } catch (e2) {}
            if (!host) { return ''; }
            host = host.replace(/^www\./, '');
            if (!host) { return ''; }
            var here = String(window.location.hostname || '').toLowerCase().replace(/^www\./, '');
            if (here && host === here) { return ''; }
            var keys = Object.keys(map);
            for (var i = 0; i < keys.length; i++) {
                var d = String(keys[i]).toLowerCase();
                if (host === d || host.slice(-(d.length + 1)) === '.' + d) {
                    return map[keys[i]];
                }
            }
            return host;
        },

        // Verify email from registration form.
        verifyemailsub: function(e) {
            e.preventDefault();

            // Set current form context based on the clicked button
            wi.currentForm = $(e.currentTarget).closest('.wi-optin-form, .optinFormArea').first();
            wi.applyRegistrationCampaign(wi.getWebinarId());

            // Get validated data or false if validation failed
            var v = wi.validateForm();


            // Exit if form validation failed. This already blocks the submit when the
            // domain check that ran in the background while the visitor filled in the
            // rest of the form already found the address invalid (see validateForm).
            if (v === false) {
                return;
            }

            // The domain check runs in the background while the visitor is still busy
            // with the rest of the form. Submitting never waits for it: if it has not
            // started yet for this address, kick it off now for next time, but go
            // through immediately either way — a slow or stuck DNS lookup must never
            // hold up registration.
            var $emailField = wi.currentForm && wi.currentForm.length
                ? wi.currentForm.find('input[name="optEmail"]').first()
                : $('input[name="optEmail"]').first();
            if ($emailField.length && $emailField.attr('data-wi-domain-checked') !== wi.getEmailDomain(v.email)) {
                wi.checkEmailDomainOnBlur($emailField, v.email);
            }

            wi.verifyEmail(e);
        },
        verifyEmail: function(e) {
            e.preventDefault();
            // get validated data or false if validation failed.
            var v = wi.validateForm();

            // if form validation failed we exit.
            if (v === false) {
                return;
            }

            if (window.webinarignition_send_email_verification_code) {
                return;
            }

            window.webinarignition_send_email_verification_code = true;

            var email = v.email;

            const send_email_verification_code_data = {
                action: 'webinarignition_send_email_verification_code',
                security: window.WEBINARIGNITION.nonce,
                email: email,
                id: wi.getWebinarId()
            }

            if (wi.translations.current_locale) {
                send_email_verification_code_data.current_locale = wi.translations.current_locale
            }

            let optinBtn = document.getElementById("optinBTN");
            let btnClasses = '';

            // Forms that only carry .wi-optin-submit have no #optinBTN element.
            if (optinBtn) {
                let classes = optinBtn.classList;
                classes.forEach(cl => {
                    console.log(cl);
                    if (cl === 'addedArrow') {
                        btnClasses += ` ${cl}`;
                    }
                    if (cl === 'wiButton') {
                        btnClasses += ` ${cl}`;
                    }
                    if (cl === 'wiButton-block') {
                        btnClasses += ` ${cl}`;
                    }
                    if (cl === 'wiButton-lg') {
                        btnClasses += ` ${cl}`;
                    }
                });
            }

            $.ajax({
                type: 'post',
                url: wi.ajaxUrl,
                data: send_email_verification_code_data,
                success: function (response) {
                    var decoded;
                    try {
                        // jQuery parses the answer itself when the response carries a JSON type; the
                        // plain string is the usual case.
                        decoded = (response && typeof response === 'object') ? response : $.parseJSON(response);
                    } catch(err) {
                        console.log(err);
                        decoded = false;
                    }
                    // The server decides, and it says one of three things.
                    if (decoded && typeof decoded === 'object' && decoded.success == 1 && decoded.verification_required === false) {
                        // No code needed: submit right away, without a modal and without a mail.
                        window.webinarignition_send_email_verification_code = false;
                        wi.verificationNotRequired = true;
                        wi.handleSubmit(e);
                        return;
                    }
                    if (decoded && typeof decoded === 'object' && decoded.success == 1 && decoded.verification_required === true) {
                        // A code was sent. Any earlier "no code" answer must not survive this submit.
                        wi.verificationNotRequired = false;
                        wi.verifyRecoveryAttempted = false;
                        var verifyEmailText = wi.translations.verify_email_text;
                        var popup = `
                        <div style="position: fixed;top: 0;height: 100%;background-color: rgba(0,0,0,0.7);width: 100%;font-size: 14px;z-index:99999;">
                            <div class="wiContainer container" style="position: relative;top: 50%;width: 100%;">
                                <div style="color:black; width: 300px; max-width: 100%; margin: auto; padding: 10px;border-radius: 5px;background-color: #fff;">
                                    <p class="code_note" style="text-align: center; margin-bottom:5px;">
                                        ${verifyEmailText}
                                    </p>
                                    <div class="wiFormGroup wiFormGroup-lg" style="display: block;">
                                        <input class="email_code" name="email_code" type="text" style="width: 100%;">
                                    </div>
                                    <button id="verifyEmailBTN" class="wp-block-button__link verify_now${btnClasses}" style="margin-top:5px;">
                                        ${wi.translations.verify_email_btn}
                                    </button>
                                </div>
                            </div>
                        </div>
                        `;
                        $('body').append(popup);
                        $('input.email_code').focus();
                        $('input.email_code').css("pointer-events", "auto");
                        $('.mfp-wrap.mfp-auto-cursor.mfp-ready').removeAttr("tabindex");
                        return;
                    }
                    if (decoded && typeof decoded === 'object' && (decoded.success == 0 || decoded.success === false)) {
                        // The server could not do its part, usually the code mail failed. Say so
                        // and keep the visitor on the form instead of guessing.
                        window.webinarignition_send_email_verification_code = false;
                        var serverMessage = (decoded.data && decoded.data.message) ? decoded.data.message : decoded.message;
                        alert(serverMessage || 'Please try again in a moment.');
                        return;
                    }
                    // An unreadable answer is not a decision. Claim the skip and let the server
                    // decide: its gate refuses the skip when a code is required, and the submit
                    // handler then asks for the code.
                    window.webinarignition_send_email_verification_code = false;
                    wi.verificationNotRequired = true;
                    wi.handleSubmit(e);
                },
                error: function () {
                    // A failed pre-check is not a failed registration: go through, the server gate
                    // still refuses the skip when a code is required.
                    window.webinarignition_send_email_verification_code = false;
                    wi.verificationNotRequired = true;
                    wi.handleSubmit(e);
                }
            });
        },

        // Handle registration form submission.
        handleSubmit: function(e) {
            // #A237 — multi-click guard: ignore additional clicks while a submit is in flight.
            // 30s failsafe re-enables in case of network errors so user can retry.
            if (wi.isSubmittingLead) {
                if (e) { e.preventDefault(); e.stopImmediatePropagation && e.stopImmediatePropagation(); }
                return;
            }
            wi.isSubmittingLead = true;
            if (wi.submittingLeadTimer) { clearTimeout(wi.submittingLeadTimer); }
            wi.submittingLeadTimer = setTimeout(function(){ wi.isSubmittingLead = false; }, 30000);
            window.webinarignition_add_lead_auto = true;
            if (e && e.currentTarget) {
                var $tSubmit = $(e.currentTarget);
                if ($tSubmit.is('#optinBTN, .wi-optin-submit')) {
                    wi.currentForm = $tSubmit.closest('.wi-optin-form, .optinFormArea').first();
                }
            }
            wi.applyRegistrationCampaign(wi.getWebinarId());
			if($('#full_name_pot').val() != '') {
				// If honeypot field is filled, do not proceed with email verification
				alert(wi.translations.bot_submission);
				return;
			}
            if (e) {
                e.preventDefault();
            }
            wi.syncRuntimeConfigFromDom();
            if (!wi.getNonce() && !wi._submitNonceRefreshAttempted) {
                wi._submitNonceRefreshAttempted = true;
                wi.isSubmittingLead = false;
                if (wi.submittingLeadTimer) { clearTimeout(wi.submittingLeadTimer); }
                wi.refreshNonce(function() {
                    wi.handleSubmit();
                });
                return;
            }
            wi._submitNonceRefreshAttempted = false;
            wi.setNonce(wi.getNonce());
            // get validated data or false if validation failed.
            var v = wi.validateForm();

            if (!v.email) {
                v = window.registrationData;
            }

            let skipVerifyEmail = !!wi.verificationNotRequired;
            let code = skipVerifyEmail ? '' : ($('.email_code').val() || '');

            // Get timezone from the current form's scope
            var $formScope = wi.currentForm && wi.currentForm.length
                ? wi.currentForm
                : $('.wi-optin-form').first().length
                    ? $('.wi-optin-form').first()
                    : $(document.body);
            
            var $optinArea = $formScope.closest('.optinFormArea').length
                ? $formScope.closest('.optinFormArea')
                : $formScope;
            
            var $eventContainer = $optinArea.prevAll('.eventDate').first();
            if (!$eventContainer.length) {
                $eventContainer = $optinArea.nextAll('.eventDate').first();
            }
            if (!$eventContainer.length) {
                $eventContainer = $('.eventDate').first();
            }
            
            var currentTimezone = $formScope.find('.wi-registrant-timezone-input').val() ||
                                  $eventContainer.find('.wi-registrant-timezone-input').val() ||
                                  (window.WiRegistrantTz ? WiRegistrantTz.getStoredTimezone() : '') ||
                                  wi.userTimezone || '';

            // Lead data to be saved to database.
            var currentWebinarId = wi.getWebinarId();
            // Capture GDPR consent if a Privacy Policy checkbox is present (admin-configured `ar_privacy_policy`).
            var $gdprPP = $formScope.find('.gdpr-pp input[type="checkbox"], input[name="optGDPR_PP"]').first();
            var gdprPPValue = ($gdprPP.length && $gdprPP.is(':checked')) ? ($gdprPP.val() || 'yes') : '';
            var data = {
                action: 'webinarignition_add_lead',
                security: window.WEBINARIGNITION.nonce,
                id: currentWebinarId,
                name: v.fullName,
                firstName: v.firstName,
                lastName: v.lastName,
                email: v.email,
                phone: v.phone,
                ip: wi.userIp,
                source: 'Optin',
				timezone : currentTimezone,
				wi_registrant_timezone : currentTimezone,
				wi_registrant_timezone_discovered : wi.detectedTimezone || (window.WiRegistrantTz ? WiRegistrantTz.detectTimezone() : '') || '',
				optGDPR_PP : gdprPPValue,
				cf_turnstile_token : window.wiTurnstileToken || ''

            };
            // #A1UTM: always track UTM parameters when they are present on the registration URL.
            var _wiUtmParams = (typeof wi.getUtmParams === 'function') ? wi.getUtmParams() : {};
            for (var _wiUtmKey in _wiUtmParams) {
                if (Object.prototype.hasOwnProperty.call(_wiUtmParams, _wiUtmKey)) {
                    data[_wiUtmKey] = _wiUtmParams[_wiUtmKey];
                }
            }

            let verifyEmailData = {
                action: 'webinarignition_verify_user_email',
                security: window.WEBINARIGNITION.nonce,
                id: currentWebinarId,
                email: data['email'],
                code: code,
            };
			var eve_webinar_data = {
                action: 'webinarignition_add_lead',
                security: window.WEBINARIGNITION.nonce,
                id: currentWebinarId,
                name: v.fullName,
                firstName: v.firstName,
                lastName: v.lastName,
                email: v.email,
                phone: v.phone,
                ip: wi.userIp,
                timezone: currentTimezone,
                cf_turnstile_token: window.wiTurnstileToken || ''
            };
            // #A1UTM: same UTM ride-along on the legacy payload builder.
            for (var _wiUtmKey2 in _wiUtmParams) {
                if (Object.prototype.hasOwnProperty.call(_wiUtmParams, _wiUtmKey2)) {
                    eve_webinar_data[_wiUtmKey2] = _wiUtmParams[_wiUtmKey2];
                }
            }

            if (skipVerifyEmail) {
                verifyEmailData.skipVerifyEmail = true;

                // Toggle registration button busy loading animation - scope to current form
                var $currentBtn = wi.currentForm && wi.currentForm.length
                    ? wi.currentForm.find('#optinBTN, .wi-optin-submit').first()
                    : $('#optinBTN, .wi-optin-submit').first();
                
                var isImgBtn = $currentBtn.hasClass('optinBTNimg');

                if (!isImgBtn && $currentBtn.length) {
                    var active_btn_color = $currentBtn.css('background-color');

                    $currentBtn.css('background-color', '#EAEAEA');
                    $currentBtn.find('#optinBTNText, .optinBTNText').css('display', 'none');
                    $currentBtn.find('#optinBTNLoading, .optinBTNLoading').css('display', 'inline');
                }
            }
            
            // Reset the busy button after a failed verify call — without this the dots spin forever
            // and the visitor gets no word at all (server 500 / WAF / expired nonce).
            var wiResetBusyButton = function () {
                try {
                    var $btnReset = wi.currentForm && wi.currentForm.length
                        ? wi.currentForm.find('#optinBTN, .wi-optin-submit').first()
                        : $('#optinBTN, .wi-optin-submit').first();
                    if ($btnReset && $btnReset.length) {
                        $btnReset.find('#optinBTNLoading, .optinBTNLoading').css('display', 'none');
                        $btnReset.find('#optinBTNText, .optinBTNText').css('display', 'inline');
                        if (typeof active_btn_color !== 'undefined' && active_btn_color) {
                            $btnReset.css('background-color', active_btn_color);
                        }
                    }
                } catch (eReset) {}
                wi.isSubmittingLead = false;
                if (wi.submittingLeadTimer) { clearTimeout(wi.submittingLeadTimer); }
            };

            var verifyEmailAjaxOptions = {
                type: 'post',
                url: wi.ajaxUrl,
                data: verifyEmailData,
                error: function (xhr) {
                    var payload = (xhr && xhr.responseJSON) ? xhr.responseJSON : null;
                    var serverMessage = (payload && payload.data && payload.data.message) ? String(payload.data.message) : '';
                    if (xhr && xhr.status === 403 && serverMessage.indexOf('verification is required') !== -1 && !wi.verifyRecoveryAttempted) {
                        // The server wants a code although this submit carried none. Ask for one,
                        // the modal follows. wiResetBusyButton() first, otherwise the second
                        // handleSubmit() inside verifyEmail() returns early on isSubmittingLead.
                        wi.verifyRecoveryAttempted = true;
                        wiResetBusyButton();
                        window.webinarignition_send_email_verification_code = false;
                        wi.verificationNotRequired = false;
                        wi.verifyEmail(e);
                        return;
                    }
                    wiResetBusyButton();
                    var msg = (wi.translations && wi.translations.generic_error)
                        ? wi.translations.generic_error
                        : 'Sorry, the server is temporarily unavailable. Please try again in a moment.';
                    if (xhr && xhr.status === 429) {
                        msg = 'The server is busy. Please try again in a few seconds.';
                    }
                    alert(msg);
                },
                success: function (response){
                    var result = response;

                    if (typeof response === 'string') {
                        try {
                            result = $.parseJSON(response);
                        } catch (err) {
                            console.log(err);
                            result = false;
                        }
                    }

                    if (!result || typeof result !== 'object') {
                        wiResetBusyButton();
                        alert((wi.translations && wi.translations.generic_error)
                            ? wi.translations.generic_error
                            : 'Sorry, the server is temporarily unavailable. Please try again in a moment.');
                        return;
                    }

                    if(result['status'] == 'success'){
                        // If it is an evergreen we also need some extra values,
                        // scoped to the same date/time block as the current optin area when possible.
                        var currentWebinarType = wi.getWebinarType();
                        if (currentWebinarType === 'evergreen') {
                            var $formScope = wi.currentForm && wi.currentForm.length
                                ? wi.currentForm
                                : $('.wi-optin-form').first().length
                                    ? $('.wi-optin-form').first()
                                    : $(document.body);

                            // Our markup is typically:
                            // <div class="eventDate">... date/time fields ...</div>
                            // <div class="optinFormArea"><form class="wi-optin-form">...</form></div>
                            // So from the form, walk up to the optinFormArea and then to the nearest
                            // preceding .eventDate.
                            var $optinArea = $formScope.closest('.optinFormArea').length
                                ? $formScope.closest('.optinFormArea')
                                : $formScope;

                            var $eventContainer = $optinArea.prevAll('.eventDate').first();
                            if (!$eventContainer.length) {
                                $eventContainer = $('.eventDate[data-wi-webinar-id="' + wi.getWebinarId() + '"]').first();
                            }
                            if (!$eventContainer.length) {
                                $eventContainer = $('.eventDate').first();
                            }

                            var wiSched = String(wi.scheduleType || '');
                            var $dateField = $eventContainer.find('.webinar_start_date').first();
                            if (!$dateField.length) {
                                $dateField = $eventContainer.find('#webinar_start_date').first();
                            }
                            var $timeField = $eventContainer.find('#webinar_start_time').first();
                            var $tzField   = $eventContainer.find('#timezone_user').first();

                            var selectedDate = $dateField.length ? $dateField.val() : '';
                            if (!selectedDate && wiSched !== 'fixed' && wiSched !== 'delayed') {
                                selectedDate = $(".webinar_start_date").first().val();
                            }
                            var selectedTime = $timeField.length ? $timeField.val() : $("#webinar_start_time").first().val();
                            var selectedTz   = $formScope.find('.wi-registrant-timezone-input').val() ||
                                $eventContainer.find('.wi-registrant-timezone-input').val() ||
                                (window.WiRegistrantTz ? WiRegistrantTz.getStoredTimezone() : '') ||
                                wi.userTimezone ||
                                ($tzField.length ? $tzField.val() : $("#timezone_user").first().val());

                            data['action']   = 'webinarignition_add_lead_auto';
                            data['date']     = selectedDate;
                            data['time']     = selectedTime;
                            data['timezone'] = selectedTz;
                            data['wi_registrant_timezone'] = selectedTz;
                            data['wi_registrant_timezone_discovered'] = wi.detectedTimezone || (window.WiRegistrantTz ? WiRegistrantTz.detectTimezone() : '') || '';
                            data['wi_slot_unix'] = $eventContainer.length ? ($eventContainer.data('wi-slot-unix') || 0) : 0;
                            if (!data['wi_slot_unix'] && wi.currentForm && wi.currentForm.length) {
                                data['wi_slot_unix'] = parseInt(wi.currentForm.find('input[name="wi_webinar_slot_unix"]').val(), 10) || 0;
                            }
                            data['wi_redirect_target'] = wi.currentForm && wi.currentForm.length
                                ? (wi.currentForm.find('input[name="wi_webinar_redirect_target"]').val() || '')
                                : '';
                            if (wi.currentForm && wi.currentForm.length) {
                                var joinBaseField = wi.currentForm.find('input[name="wi_webinar_join_url"]').val();
                                if (joinBaseField) {
                                    wi.liveJoinRoomBase = joinBaseField;
                                }
                            }

                            eve_webinar_data['action']   = 'webinarignition_add_lead_auto';
                            eve_webinar_data['date']     = selectedDate;
                            eve_webinar_data['time']     = selectedTime;
                            eve_webinar_data['timezone'] = selectedTz;
                        }
                        else{
                            data['action'] = 'webinarignition_add_lead';
                        }

                        data['lead_browser_and_os'] = wi.leadDeviceInfo;

                        var sendToHost  = $('.wiRegForm');
                        var wiRegForm       = {};

                        data.wiRegForm = wi.getRegisterFormData();

                        if( getVar('artest') === '1' ){
                            $('#ar_submit_iframe').data('can_load', 'true');
                            wi.doARSubmit(0);
                            // HTMLFormElement.prototype.submit.call($("#AR-INTEGRATION")[0]);

                            setTimeout(function() {
                                    modal
                                    ({
                                    name:'ar_test_modal',
                                    head: wiParsed.translations.ar_modal_head,
                                    body:'<div style="width:100%; height:100%; padding:16px; overflow:auto">'+
                                                '<p>'+ wiParsed.translations.ar_modal_body +'</p>'+
                                            '</div>',
                                    foot: [
                                        {
                                            'name': wiParsed.translations.done,
                                            'callback': function() {
                                                modal.exit();
                                                window.close();//close window when Ar Trial Is Done
                                            }
                                        }
                                    ]
                                    });

                            }, 1000);

                            return;
                        }

                        if (!skipVerifyEmail) {
                            // Toggle registration button busy loading animation - scope to current form
                            var $currentBtn = wi.currentForm && wi.currentForm.length
                                ? wi.currentForm.find('#optinBTN, .wi-optin-submit').first()
                                : $('#optinBTN, .wi-optin-submit').first();
                            
                            var isImgBtn = $currentBtn.hasClass('optinBTNimg');

                            if (!isImgBtn && $currentBtn.length) {
                                var active_btn_color = $currentBtn.css('background-color');

                                $currentBtn.css('background-color', '#EAEAEA');
                                $currentBtn.find('#optinBTNText, .optinBTNText').css('display', 'none');
                                $currentBtn.find('#optinBTNLoading, .optinBTNLoading').css('display', 'inline');
                            }
                        }

                        $.ajax({
                            type: 'post',
                            url: wi.ajaxUrl,
                            data: {
                                action: 'webinarignition_add_lead_check_secure',
                                security: window.WEBINARIGNITION.nonce,
                                email: data['email'],
                                id: data['id']
                            },
                            error: function (xhr) {
                                // WAF / rate-limit / page-cache nonce failure: surface a readable message
                                // instead of leaving the form frozen forever.
                                try {
                                    var $btnReset = wi.currentForm && wi.currentForm.length
                                        ? wi.currentForm.find('#optinBTN, .wi-optin-submit').first()
                                        : $('#optinBTN, .wi-optin-submit').first();
                                    if ($btnReset && $btnReset.length) {
                                        $btnReset.find('#optinBTNLoading, .optinBTNLoading').css('display', 'none');
                                        $btnReset.find('#optinBTNText, .optinBTNText').css('display', 'inline');
                                    }
                                } catch (eReset) {}
                                var msg = (wi.translations && wi.translations.generic_error)
                                    ? wi.translations.generic_error
                                    : 'Sorry, the server is temporarily unavailable. Please try again in a moment.';
                                if (xhr && xhr.status === 429) {
                                    msg = 'The server is busy. Please try again in a few seconds.';
                                }
                                alert(msg);
                            },
                            success: function (response) {
                                var decoded = response;

                                if (typeof response === 'string') {
                                    try {
                                        decoded = $.parseJSON(response);
                                    } catch(err) {
                                        console.log(err);
                                        decoded = false;
                                    }
                                }

                                if (decoded) {
                                    if (decoded.success) {
                                        console.log('add lead ajax data', data);

                                        // Paid Stripe: everything before this point (field validation in
                                        // validateForm, e-mail code in the verification step) has passed.
                                        // Now pay FIRST — the lead is created by the server on the
                                        // redirect that follows a successful charge. The e-mail that pays
                                        // is the registration e-mail (data.email). On a card/server
                                        // problem the participant stays on the page with a readable
                                        // message (payment-errors) and can retry. Only when the paid
                                        // checkout block is present (paid_check 'no') — on the post-payment
                                        // URL it is absent, so this falls straight through to registration.
                                        if (wi.isStripeCheckout()) {
                                            wi.clearPaidError();
                                            wi.startStripePaymentIntent(data.email || (v && v.email) || wi.getStripeEmail());
                                            return;
                                        }

                                        // Store Lead using AJAX.
                                        // Stufe B FUND 2: ask for the structured envelope so the tab
                                        // handle also rides in the body (JSON wins over the header).
                                        data['wi_ptab_json'] = 1;
                                        $.post(
                                            wi.ajaxUrl,
                                            data,
                                            function (leadId, wiTextStatus, wiXhr) {
                                            // Stufe B (2026-10-02): the server opened a tab handle for this
                                            // registration and hands it back — JSON envelope first, header as
                                            // the fallback. Carry it into the TY address so the TY stays
                                            // tab-bound (Satz 1) instead of being mistaken for the mail click.
                                            var wiResp = initialWebinarignition.readLeadResponse(leadId, wiXhr);
                                            var wiPtab = wiResp.wiPtab;
                                            leadId = wiResp.leadId;
                                            // AJAX body must be numeric id or 40-char hash only; strip accidental trailing output from plugins/notices.
                                            // Match 40-hex FIRST: protected_lead_id hashes can start with digits (e.g. 367306abc...), and
                                            // ^(\d+|[a-f0-9]{40}) would otherwise capture only the leading digits and break TY lookup.
                                            if (leadId != null && typeof leadId !== 'object') {
                                                var _raw = String(leadId).trim();
                                                var _mHex = _raw.match(/^[a-f0-9]{40}/i);
                                                if (_mHex) {
                                                    leadId = _mHex[0];
                                                } else {
                                                    var _mNum = _raw.match(/^\d+/);
                                                    leadId = _mNum ? _mNum[0] : _raw;
                                                }
                                            }

                                            // Set Cookie - Signed Up
                                            $.cookie('we-trk-' + currentWebinarId, leadId, {expires: 30, path: '/'});

                                            // Get thank you page URL from current form
                                            var currentThankYouUrl = wi.getThankYouPageUrl();
											console.log('Initial Thank You URL: ' + currentThankYouUrl);
                                            // Stufe B: keep the registration's own TY hop tab-bound.
                                            if (wiPtab) {
                                                currentThankYouUrl = initialWebinarignition.addQueryArg('wi_ptab', wiPtab, currentThankYouUrl);
                                            }
                                            // Set unique thank you url for lead.
                                            

                                            var wiSlotUnix = data['wi_slot_unix'] || 0;
                                            var wiSchedType = String(wi.scheduleType || '');
                                            var wiRedirectTarget = String(data['wi_redirect_target'] || '');
                                            if (!wiRedirectTarget && wi.currentForm && wi.currentForm.length) {
                                                wiRedirectTarget = String(wi.currentForm.find('input[name="wi_webinar_redirect_target"]').val() || '');
                                            }
                                            var isInstantEvergreen = false;
                                            if (currentWebinarType === 'evergreen') {
                                                if (wiRedirectTarget === 'join') {
                                                    isInstantEvergreen = true;
                                                } else if (wiRedirectTarget === 'ty') {
                                                    isInstantEvergreen = false;
                                                } else if (wiSchedType === 'fixed' || wiSchedType === 'delayed') {
                                                    isInstantEvergreen = wi.isEvergreenImmediateJoin(wiSlotUnix, wiSchedType);
                                                } else {
                                                    isInstantEvergreen = data['date'] === 'instant_access';
                                                }
                                            }
                                            // Evergreen immediate join: canonical live-room join URL (not TY + empty live=).
                                            if (isInstantEvergreen) {
                                                currentThankYouUrl = wi.buildLiveJoinUrl(leadId);
                                            } else {
                                                currentThankYouUrl = initialWebinarignition.addQueryArg('lid', leadId, currentThankYouUrl);
                                            }

                                            var params = new window.URLSearchParams(window.location.search);
                                            var login = params.get('login');
                                            if(login != null){
                                                currentThankYouUrl = initialWebinarignition.addQueryArg('login', login, currentThankYouUrl);
                                            }
                                            if (!isInstantEvergreen) {
                                                currentThankYouUrl = initialWebinarignition.addQueryArg('code', code, currentThankYouUrl);
                                            }
                                            // AR Integration
                                            // If no AR Integration was configured we just redirect registrant to the thank you page.
                                            if (!wi.shouldSubmitAutoresponderBeforeRedirect()) {
                                                console.log('No AR Submission needed.');
                                                window.location.href = currentThankYouUrl;
                                                return;
                                            }

                                            // Submit AR form.
                                            var eventUrl = isInstantEvergreen
                                                ? wi.buildLiveJoinUrl(leadId)
                                                : initialWebinarignition.addQueryArg('live', '', currentThankYouUrl);
                                            if (!isInstantEvergreen) {
                                                eventUrl = initialWebinarignition.addQueryArg('lid', leadId, eventUrl);
                                                eventUrl = initialWebinarignition.addQueryArg('webinar', '', eventUrl);
                                            }

                                            // var eventUrl = wi.webinarUrl + '?live&lid=' + leadId;

                                            if (currentWebinarType === 'live') {
                                                $("#ar-webinar-url").val(eventUrl);
                                                $('#ar_submit_iframe').data('can_load', 'true');
                                                wi.doARSubmit(leadId);
                                                // HTMLFormElement.prototype.submit.call($("#AR-INTEGRATION")[0]);
                                                wi.redirectAfterARSubmit(currentThankYouUrl);
                                            } else {

                                                // For evergreen registrants we need to fetch the newly created lead data from the server.
                                                $.get(wi.ajaxUrl, {
                                                        action: 'webinarignition_get_lead_auto',
                                                        security: window.WEBINARIGNITION.nonce,
                                                        lid: leadId
                                                    },
                                                    function (lead) {
                                                        var leadData;
                                                        try {
                                                            leadData = $.parseJSON(lead);
                                                        } catch (errLead) {
                                                            window.location.href = currentThankYouUrl;
                                                            return;
                                                        }
                                                        $("#ar-webinar-url").val(eventUrl);
														$("#ar-webinar-user-date-time").val(data['date']+' '+data['time']+' '+data['timezone']);
                                                        $("#ar-webinar-date").val(leadData.webinar_date);
                                                        $("#ar-webinar-time").val(leadData.webinar_time);
                                                        $("#ar-webinar-timezone").val(leadData.lead_timezone);

                                                        $('#ar_submit_iframe').data('can_load', 'true');
                                                        wi.doARSubmit(leadId);
                                                        // HTMLFormElement.prototype.submit.call($("#AR-INTEGRATION")[0]);

                                                        wi.redirectAfterARSubmit(currentThankYouUrl);
                                                    }).fail(function () {
                                                        window.location.href = currentThankYouUrl;
                                                    });
                                            }

                                        }).fail(function (xhr) {
                                            // Main lead-store AJAX failed (429 / 403 / 500 / timeout): surface error
                                            // instead of leaving the form frozen. Optional 1× retry on 429.
                                            try {
                                                var $btnReset = wi.currentForm && wi.currentForm.length
                                                    ? wi.currentForm.find('#optinBTN, .wi-optin-submit').first()
                                                    : $('#optinBTN, .wi-optin-submit').first();
                                                if ($btnReset && $btnReset.length) {
                                                    $btnReset.find('#optinBTNLoading, .optinBTNLoading').css('display', 'none');
                                                    $btnReset.find('#optinBTNText, .optinBTNText').css('display', 'inline');
                                                }
                                            } catch (eReset) {}
                                            var status = xhr ? xhr.status : 0;
                                            var msg;
                                            if (status === 429) {
                                                msg = 'The server is busy. Please try again in a few seconds.';
                                            } else if (status === 403) {
                                                msg = 'Your session expired. Please reload the page and try again.';
                                            } else {
                                                msg = (wi.translations && wi.translations.generic_error)
                                                    ? wi.translations.generic_error
                                                    : 'Sorry, registration is temporarily unavailable. Please try again in a moment.';
                                            }
                                            alert(msg);
                                        });
                                    } else {
                                        setTimeout(function() {
                                            if (decoded.message) {
                                                alert(decoded.message);
                                            }

                                            var $currentBtn = wi.currentForm && wi.currentForm.length
                                                ? wi.currentForm.find('#optinBTN, .wi-optin-submit').first()
                                                : $('#optinBTN, .wi-optin-submit').first();
                                            
                                            var isImgBtnRestore = $currentBtn.hasClass('optinBTNimg');
                                            if (!isImgBtnRestore && $currentBtn.length) {
                                                $currentBtn.css('background-color', active_btn_color);
                                                $currentBtn.find('#optinBTNText, .optinBTNText').css('display', 'inline');
                                                $currentBtn.find('#optinBTNLoading, .optinBTNLoading').css('display', 'none');
                                            }
                                        }, 1000);
                                    }
                                } else {
                                    setTimeout(function() {
                                        alert(wiParsed.translations.someWrong);

                                        var $currentBtn = wi.currentForm && wi.currentForm.length
                                            ? wi.currentForm.find('#optinBTN, .wi-optin-submit').first()
                                            : $('#optinBTN, .wi-optin-submit').first();
                                        
                                        var isImgBtnRestore = $currentBtn.hasClass('optinBTNimg');
                                        if (!isImgBtnRestore && $currentBtn.length) {
                                            $currentBtn.css('background-color', active_btn_color);
                                            $currentBtn.find('#optinBTNText, .optinBTNText').css('display', 'inline');
                                            $currentBtn.find('#optinBTNLoading, .optinBTNLoading').css('display', 'none');
                                        }
                                    }, 1000);
                                }
                            }
                        });    
                    }
                    else{
                        const wrong_code_text = wi.getTx('wrong_code_text', 'The entered code is incorrect.');
                        $('.code_note').html(wrong_code_text);
                        // Release the busy button + multi-click guard, otherwise the corrected code
                        // is swallowed for 30 seconds and the dots keep spinning.
                        wiResetBusyButton();
                        return;
                    }
                }
            };

            // Always let the server decide, also when the form claims that no code is needed: the
            // skip is a request, not a permission. webinarignition_verify_user_email() answers it
            // with the same rule and refuses it when a code is required.
            $.ajax(verifyEmailAjaxOptions);
        },


        egDatesClientComputeEnabled: function() {
            if (typeof wi.egDatesClientCompute !== 'undefined') {
                return !!wi.egDatesClientCompute;
            }
            return true;
        },
        readEgScheduleConfig: function($eventContainer, webinarId) {
            var id = webinarId || ($eventContainer && $eventContainer.data('wi-webinar-id')) || '';
            var $script = $eventContainer && $eventContainer.length ? $eventContainer.find('script.wi-eg-schedule-config').first() : $();
            if (!$script.length && id) {
                $script = $('#wi-eg-schedule-' + id);
            }
            if (!$script.length) {
                return null;
            }
            try {
                return JSON.parse($script.text());
            } catch (eParse) {
                return null;
            }
        },
        resolveEgWebinarIdForContainer: function($eventContainer) {
            var $form = $eventContainer.nextAll('.optinFormArea').first().find('.wi-optin-form').first();
            if (!$form.length) {
                $form = $eventContainer.prevAll('.optinFormArea').first().find('.wi-optin-form').first();
            }
            if (!$form.length) {
                var $host = $eventContainer.closest('.wi-sc-hosted');
                if ($host.length) {
                    $form = $host.find('.optinFormArea .wi-optin-form').first();
                }
            }
            if (!$form.length) {
                $form = $eventContainer.closest('.wp-block-column, .elementor-widget-container, .widget').find('.optinFormArea .wi-optin-form').first();
            }
            var webinarId = $form.length ? $form.find('input[name="wi_webinar_id"]').val() : '';
            if (!webinarId) {
                webinarId = $eventContainer.data('wi-webinar-id') || wi.webinarId || 0;
            }
            return webinarId;
        },
        applyClientEgDatesForContainer: function($eventContainer, visitorTz, bustCache) {
            if (!wi.egDatesClientComputeEnabled() || !window.WiEvergreenDates || typeof WiEvergreenDates.compute !== 'function') {
                return false;
            }
            var $dateSelect = $eventContainer.find('.webinar_start_date').first();
            if (!$dateSelect.length) {
                return false;
            }
            var webinarId = wi.resolveEgWebinarIdForContainer($eventContainer);
            if (bustCache && wi._datesCache) {
                delete wi._datesCache[webinarId];
            }
            var config = wi.readEgScheduleConfig($eventContainer, webinarId);
            if (!config) {
                return false;
            }
            var payload = WiEvergreenDates.compute(config, visitorTz || wi.userTimezone);
            if (!payload) {
                return false;
            }
            wi._datesCache = wi._datesCache || {};
            wi._datesCache[webinarId] = payload;
            wi.populateCustomDatesField.call($dateSelect[0], payload);
            return true;
        },

        // This method is used by the evergreen custom schedule only.
        customDateFields: function() {
            // Bind once: changing any date dropdown should update only its own time UI
            if (!wi._boundCustomDateChange) {
                wi._boundCustomDateChange = true;
                $(document).on('change', '.webinar_start_date', wi.showAvailableTimes);
            }

            // Cache responses per webinar_id so multiple blocks for same webinar don't spam AJAX
            wi._datesCache = wi._datesCache || {};

            // For each date dropdown, fetch dates based on its webinar id and populate only that dropdown.
            $('.eventDate').each(function () {
                var $eventContainer = $(this);
                var $dateSelect = $eventContainer.find('.webinar_start_date').first();
                if (!$dateSelect.length) return;

                // Find the associated form: stacked siblings, or same .wi-sc-hosted / column wrapper (FSE footer/columns).
                var $form = $eventContainer.nextAll('.optinFormArea').first().find('.wi-optin-form').first();
                if (!$form.length) {
                    $form = $eventContainer.prevAll('.optinFormArea').first().find('.wi-optin-form').first();
                }
                if (!$form.length) {
                    var $host = $eventContainer.closest('.wi-sc-hosted');
                    if ($host.length) {
                        $form = $host.find('.optinFormArea .wi-optin-form').first();
                    }
                }
                if (!$form.length) {
                    $form = $eventContainer.closest('.wp-block-column, .elementor-widget-container, .widget').find('.optinFormArea .wi-optin-form').first();
                }

                var webinarId = wi.resolveEgWebinarIdForContainer($eventContainer);

                if (wi.applyClientEgDatesForContainer($eventContainer, wi.userTimezone, false)) {
                    return;
                }

                // If we already have dates for this webinar id, reuse them
                if (wi._datesCache[webinarId]) {
                    wi.populateCustomDatesField.call($dateSelect[0], wi._datesCache[webinarId]);
                    return;
                }

                var data = {
                    action: 'webinarignition_auto_lp_get_dates',
                    security: window.WEBINARIGNITION.nonce,
                    tz: wi.userTimezone,
                    id: webinarId
                };

                $.post(wi.ajaxUrl, data, function (decoded) {
                    wi._datesCache[webinarId] = decoded;
                    wi.populateCustomDatesField.call($dateSelect[0], decoded);
                }).fail(function (xhr) {
                    if (window.console && console.warn) {
                        console.warn('WebinarIgnition: webinarignition_auto_lp_get_dates failed', xhr.status, webinarId);
                    }
                });
            });
        },

        populateCustomDatesCustomField: function (decoded) {
            // Legacy method: keep behavior but scope it to the specific select if bound.
            // Prefer using populateCustomDatesField (which is now fully scoped).
            return wi.populateCustomDatesField.call(this, decoded);
        },
		populateCustomDatesField: function (decoded) {
            // IMPORTANT: This must populate only the dropdown that requested these dates.
            // We use `this` as the specific <select.webinar_start_date>.
            var $dateSelect = $(this);
            if (!$dateSelect.length || !$dateSelect.hasClass('webinar_start_date')) {
                $dateSelect = $('.webinar_start_date').first();
            }

            var $container = $dateSelect.closest('.eventDate').length ? $dateSelect.closest('.eventDate') : $(document.body);

            var dates = decoded && decoded.dates ? decoded.dates : {};
            var times_by_date = decoded && decoded.hasOwnProperty('times_by_date') ? decoded.times_by_date : false;
            var time_labels_by_date = decoded && decoded.hasOwnProperty('time_labels_by_date') ? decoded.time_labels_by_date : false;
            var date_labels_by_date = decoded && decoded.hasOwnProperty('date_labels_by_date') ? decoded.date_labels_by_date : false;

            // Update timezone_user only in this container
            if (decoded && decoded.tz) {
                $container.find('#timezone_user').val(decoded.tz);
            }

            // Clear this dropdown only
            $dateSelect.empty();

            let dates_count = Object.keys(dates).length;
            if (dates_count < 1) {
                $dateSelect.append($('<option>', { value: 0 }).text(window.webinarignition?.translations?.noScheduledWebinars || ''));
                $dateSelect.trigger('change');
                return;
            }

            // Store available times on THIS dropdown only
            if (times_by_date !== false) {
                $dateSelect.data('times', JSON.stringify(times_by_date));
            }
            if (time_labels_by_date !== false) {
                $dateSelect.data('timeLabels', JSON.stringify(time_labels_by_date));
            }
            if (date_labels_by_date !== false) {
                $dateSelect.data('dateLabels', JSON.stringify(date_labels_by_date));
            }

            if (dates_count === 1 && dates.hasOwnProperty('instant_access')) {
                $.each(dates, function (key, value) {
                    var option = $("<option></option>").val(key).text(value);
                    $dateSelect.append(option);
                });
                $dateSelect.val('instant_access');
                $container.find('.wi-instant-duration').hide();
                $container.find("#webinarTime, .webinarTime, .autoSep").hide();
                $dateSelect.trigger('change');
                if (window.WiRegistrantTz && wi.userTimezone) {
                    WiRegistrantTz.showTzLine($container.find('.wi-registrant-tz-line'), wi.userTimezone);
                }
                return;
            }

            // Populate this dropdown only
            $.each(dates, function (key, value) {
                var option = $("<option></option>").val(key).text(value);
                $dateSelect.append(option);
            });

            // Trigger change on this dropdown only (updates its matching time box)
            $dateSelect.trigger('change');
            if (window.WiRegistrantTz && wi.userTimezone) {
                WiRegistrantTz.showTzLine($container.find('.wi-registrant-tz-line'), wi.userTimezone);
            }
        },

        showAvailableTimes: function () {
            // Work in the context of the closest event/date container
            var $dateSelect = $(this);
            var currentDateVal = $dateSelect.val();

            if (currentDateVal === null) {
                currentDateVal = 'instant_access';
                $dateSelect.val(currentDateVal); // Set default dropdown value when not set
            }

            var $container = $dateSelect.closest('.eventDate').length
                ? $dateSelect.closest('.eventDate')
                : $dateSelect.parent();

			var times = $dateSelect.data('times');
			var timeLabels = $dateSelect.data('timeLabels');
			var dateLabels = $dateSelect.data('dateLabels');
			var times_item = false;
			var time_labels_item = false;
			var date_labels_item = false;
		
			if (times) {
				var times_decoded = JSON.parse(times);
				times_item = times_decoded[currentDateVal];
			}
			if (timeLabels) {
				var time_labels_decoded = JSON.parse(timeLabels);
				time_labels_item = time_labels_decoded[currentDateVal];
			}
			if (dateLabels) {
				var date_labels_decoded = JSON.parse(dateLabels);
				date_labels_item = date_labels_decoded[currentDateVal];
			}
		
			if (!times_item || currentDateVal == 'instant_access') {
				$container.find("#webinarTime, .webinarTime, .autoSep").hide();
				if (currentDateVal == 'instant_access') {
					$container.find('.wi-instant-duration').hide();
				} else {
					$container.find('.wi-instant-duration').hide();
				}
			} else {
				$container.find('.wi-instant-duration').hide();
				var webinar_start_time = $container.find('#webinar_start_time');
				var defaultSelected = false; // Has a default value already been selected?

				// #TEMPO-BEDINGT (2026-09-10): luxon is now only enqueued for campaigns with a
				// date/time selection (see wi_registration_requires_evergreen_dates()). If it is
				// absent — e.g. a page where the library was omitted, or a campaign without the
				// select — the `luxon.DateTime` access below would throw and kill this whole
				// function. Show the time box as-is and let the native select keep working.
				if (typeof luxon === 'undefined' || !luxon || !luxon.DateTime) {
					$container.find("#webinarTime, .webinarTime").show();
					$container.find(".autoSep").each(function () {
						if ($.trim($(this).html()) !== "") {
							$(this).show();
						}
					});
					return false;
				}

				// Loop through time options and select the earliest available time (also disable times in the past)
				webinar_start_time.find('option').each(function () {
					$(this).removeAttr('style');
					$(this).removeAttr('selected');
					$(this).removeAttr('disabled');
		
					var webinar_tz = $container.find('#timezone_user').val();
					var is_available = true;
		
					if (typeof times_item === 'object' && !Array.isArray(times_item)) {
						// Convert object to array
						times_item = Object.values(times_item);
					}
		
					if (false !== times_item) {
						is_available = times_item.includes($(this).val());
					}
		
					var DateTime = luxon.DateTime;
					var datetime_now = DateTime.now().setZone(webinar_tz); // Current datetime in webinar timezone
		
					// Get the selected date and time for comparison
					var selectedDate = currentDateVal; // e.g., '2024-10-08'
					var selectedTime = $(this).val(); // e.g., '02:00 AM' or '14:00'
					if (time_labels_item && time_labels_item[selectedTime]) {
						$(this).text(time_labels_item[selectedTime]);
					}
					
					function to24HourFormat(time) {
						if (!time || typeof time !== 'string') {
							return time;
						}
						var parts = time.trim().split(/\s+/);
						if (parts.length < 2) {
							return time;
						}
						var timePart = parts[0];
						var modifier = parts[1].toUpperCase();
						var hm = timePart.split(':');
						var hours = parseInt(hm[0], 10);
						var minutes = hm[1] || '00';
						if (modifier === 'PM' && hours !== 12) {
							hours = hours + 12;
						} else if (modifier === 'AM' && hours === 12) {
							hours = 0;
						}
						return String(hours).padStart(2, '0') + ':' + minutes;
					}

					var time24 = to24HourFormat(selectedTime);
					if (time24.indexOf(' ') === -1 && time24.indexOf(':') !== -1) {
						var hm24 = time24.split(':');
						time24 = String(parseInt(hm24[0], 10)).padStart(2, '0') + ':' + (hm24[1] || '00');
					}
					var datetime_compare = DateTime.fromISO(selectedDate + 'T' + time24, { zone: webinar_tz });

					// Check if the selected datetime value is less than the current datetime value, then disable and hide the time
					if (datetime_compare.valueOf() < datetime_now.valueOf() || !is_available) {
						$(this).prop('disabled', 'disabled').css({ 'display': 'none' });
					} else if (defaultSelected === false) {
						$(this).attr('selected', 'selected');
						if (date_labels_item && date_labels_item[selectedTime]) {
							$dateSelect.find('option[value="' + currentDateVal + '"]').text(date_labels_item[selectedTime]);
						}
						defaultSelected = true;
					}
				});
		
                // Always show webinarTime for this specific block only
                $container.find("#webinarTime, .webinarTime").show();
                // Check this container's autoSep individually
                $container.find(".autoSep").each(function () {
                    if ($.trim($(this).html()) !== "") {
                        $(this).show();   // show if it has content
                    }
                });
			}
		
			return false;
		},

        // ─── Paid Stripe checkout, inside the ONE registration form ───────────────
        // One form, one validation, one look: name + e-mail are the registration fields
        // (#optEmail carries the receipt), the price and the card live in .wi-paid-checkout
        // under the fields, and the normal submit button becomes the checkout button. The
        // submit path is validateForm() → (payment if paid) → handleSubmit()/lead.

        // The paid block rendered inside the form (optin-form-generate.php). It is present only
        // while the visitor still has to pay (paid_check 'no'); on the post-payment URL
        // (paid_check 'yes') it is absent — then the campaign is already paid and this must NOT
        // charge again, it just registers.
        getPaidCheckout: function() {
            return jQuery('.wi-paid-checkout[data-wi-paid-checkout="stripe"]');
        },

        // True when this visit must actually pay: paid campaign, Stripe provider, and the paid
        // checkout block is on the page. The block is the single source of truth, so the
        // post-payment page (paid_check 'yes', no block) falls through to a plain registration.
        isStripeCheckout: function() {
            return !!(wi.isPaidWebinar && wi.paymentProvider === 'stripe' && wi.getPaidCheckout().length);
        },

        // One place that shows a payment problem in the paid area — used for real Stripe /
        // server dead-ends, never for field validation (that is .wi-error-message).
        showPaidError: function(message) {
            var $errors = jQuery('.payment-errors');
            jQuery('.payment-success').hide();
            if ($errors.length) {
                // 2026-10-17 (Prüfer-Fund 4, Nacharbeit): erst sichtbar, dann Text. Umgekehrt
                // entsteht die Meldung in einem display:none-Element — die Live-Region ist beim
                // Einfügen unsichtbar und Screenreader sagen nichts an. `.show()` setzt inline
                // display:block und gewinnt damit auch gegen die Stylesheet-Regel, die den
                // leeren Absatz versteckt.
                $errors.show().text(message);
            } else {
                window.alert(message);
            }
            wi.rearmPaidSubmit();
        },

        clearPaidError: function() {
            jQuery('.payment-errors').hide().text('');
        },

        // Re-arm the one submit button after a failed payment so the participant can retry.
        rearmPaidSubmit: function() {
            wi.isSubmittingLead = false;
            if (wi.submittingLeadTimer) { clearTimeout(wi.submittingLeadTimer); }
            // verifyEmail() sets this once per attempt and only clears it on a fresh page. Without
            // this reset a retry after a declined card would return early and the button would
            // look alive but do nothing.
            window.webinarignition_send_email_verification_code = false;
            var $btn = jQuery('#optinBTN, .wi-optin-submit');
            $btn.prop('disabled', false).removeAttr('disabled');
            $('#optinBTNLoading').hide();
            $('#optinBTNText').show();
        },

        // ─── Stripe card: colours from the real form (Tobias 2026-10-17) ──────────
        // Why: Stripe paints the card field inside a sealed iframe — page CSS never reaches
        // it. Without an explicit `style` object Stripe draws its own defaults: 14px text in
        // #cfd7df and a ~17px-tall iframe. On the dark checkout (base #131313, ink #FFFFFF)
        // the card number was unreadable (measured on QA, "Klarer Kopf statt offener Tabs – 2").
        // So we read the surface + text colour out of the real layout (walk up from the mount
        // node to the first painted background, compositing translucent layers on the way —
        // see getStripeSurface) and hand both to elements().create() as `style`.
        // No hard fail: if reading throws, we mount without a theme — an unstyled field is
        // still better than no field at all.

        // A colour from getComputedStyle → { r, g, b, a } with a = 0…1, or null when the value
        // is not a colour. Handles every shape a browser gives us here:
        //   "rgb(19, 19, 19)" · "rgba(0, 0, 0, 0.06)" · "rgb(0 0 0 / 6%)" (space syntax)
        //   "color(srgb 1 1 1 / 0.04)" — how Chrome serialises the computed value of color-mix()
        //   "transparent"
        // 2026-10-17 (Prüfer-Fund 1): the alpha is read HERE now. The old getStripeRgb threw it
        // away, so rgba(255,255,255,.06) over a dark ground counted as "white": the ink flipped
        // to dark and the real contrast was 1.1:1.
        getStripeColor: function(value) {
            var raw = String(value || '').trim().toLowerCase();
            if (!raw || 'transparent' === raw || 'none' === raw) {
                return { r: 0, g: 0, b: 0, a: 0 };
            }
            var m = raw.match(/^rgba?\(([^)]*)\)$/);
            if (m) {
                return wi.stripeColorFromParts(m[1].split(/[\s,\/]+/), false);
            }
            m = raw.match(/^color\(\s*srgb\s+([^)]*)\)$/);
            if (m) {
                return wi.stripeColorFromParts(m[1].split(/[\s\/]+/), true);
            }
            return null;
        },

        // Channel strings → { r, g, b, a }. `unit` = channels are 0…1 (color(srgb …)) instead of
        // 0…255. "50%" is resolved in both spellings (channels and alpha).
        stripeColorFromParts: function(parts, unit) {
            if (!parts || parts.length < 3) { return null; }
            var channels = [];
            for (var i = 0; i < 3; i++) {
                var token = String(parts[i]);
                var v = parseFloat(token);
                if (isNaN(v)) { return null; }
                if (token.indexOf('%') !== -1) {
                    v = v * 2.55;              // 50% → 127.5
                } else if (unit) {
                    v = v * 255;               // color(srgb .06 …) → 15.3
                }
                channels.push(Math.max(0, Math.min(255, Math.round(v))));
            }
            var a = 1;
            if (parts.length > 3 && String(parts[3]) !== '') {
                var aToken = String(parts[3]);
                a = parseFloat(aToken);
                if (isNaN(a)) {
                    a = 1;
                } else if (aToken.indexOf('%') !== -1) {
                    a = a / 100;
                }
            }
            return {
                r: channels[0],
                g: channels[1],
                b: channels[2],
                a: Math.max(0, Math.min(1, a))
            };
        },

        // The surface that is REALLY behind the mount node (what the eye sees), or null when no
        // opaque surface is reachable. Two rules, both from Prüfer-Fund 1 (2026-10-17):
        //  (a) only a layer with alpha ≥ 0.9 counts as "painted". Everything between 0 and 0.9 is
        //      collected and composited over that opaque base in the right order (top-most last),
        //      so a translucent panel (e.g. rgba(255,255,255,.06)) no longer reads as solid white.
        //  (b) an element that paints a gradient (background-image ≠ none) with a see-through
        //      fill colour does NOT count as a surface: the gradient's own colour is not
        //      measurable from computedStyle, so the walk keeps going upwards instead of guessing.
        getStripeSurface: function(node, view) {
            var layers = [];
            var el = node;
            var base = null;
            while (el && el.nodeType === 1) {
                var cs = view.getComputedStyle(el);
                var color = wi.getStripeColor(cs ? cs.backgroundColor : '');
                if (color && color.a >= 0.9) {
                    base = color;
                    break;
                }
                if (color && color.a > 0.02) {
                    layers.push(color);
                }
                el = el.parentElement;
            }
            if (!base) { return null; }
            // Bottom-up: the opaque base, then each collected layer from the closest to the
            // furthest — a·layer + (1−a)·below.
            var composed = { r: base.r, g: base.g, b: base.b };
            for (var i = layers.length - 1; i >= 0; i--) {
                composed = wi.stripeMix(composed, layers[i], layers[i].a);
            }
            return composed;
        },

        stripeLuminance: function(rgb) {
            var channels = [rgb.r, rgb.g, rgb.b].map(function(v) {
                v = v / 255;
                return v <= 0.04045 ? v / 12.92 : Math.pow((v + 0.055) / 1.055, 2.4);
            });
            return 0.2126 * channels[0] + 0.7152 * channels[1] + 0.0722 * channels[2];
        },

        stripeContrast: function(a, b) {
            var la = wi.stripeLuminance(a);
            var lb = wi.stripeLuminance(b);
            return (Math.max(la, lb) + 0.05) / (Math.min(la, lb) + 0.05);
        },

        stripeMix: function(from, to, weight) {
            return {
                r: Math.round(from.r + (to.r - from.r) * weight),
                g: Math.round(from.g + (to.g - from.g) * weight),
                b: Math.round(from.b + (to.b - from.b) * weight)
            };
        },

        stripeCss: function(rgb, alpha) {
            if (typeof alpha === 'number') {
                return 'rgba(' + rgb.r + ',' + rgb.g + ',' + rgb.b + ',' + alpha + ')';
            }
            return 'rgb(' + rgb.r + ',' + rgb.g + ',' + rgb.b + ')';
        },

        // Returns the `style` object for elements().create(), or null when nothing readable
        // could be measured (then Stripe keeps its own defaults instead of failing).
        getStripeTheme: function($mount) {
            var node = ($mount && $mount.length) ? $mount.get(0) : null;
            if (!node || !node.ownerDocument || !node.ownerDocument.defaultView) {
                return null;
            }
            var view = node.ownerDocument.defaultView;

            // 1. Surface: the colour the eye really sees behind the mount node — translucent
            //    layers are composited over the first opaque one (Prüfer-Fund 1, 2026-10-17).
            var bg = wi.getStripeSurface(node, view);
            if (!bg) { return null; }

            // 2. Ink: the mount node's text colour — the Farbguard binds it to the roles, so it
            //    is already the readable tone for this palette. Safety net: a pairing below AA
            //    for 16px text (< 4.5:1) falls back to the brighter of black/white. On the
            //    composed surface one of the two always clears 4.5:1.
            //    2026-10-17 (Prüfer-Fund 1): the net used to fire at 3:1 — against a wrongly
            //    measured (too bright) surface that was never reached; the surface is measured
            //    now, so the net can hold the real AA bar.
            var own = view.getComputedStyle(node);
            var ownInk = wi.getStripeColor(own ? own.color : '');
            var ink = ownInk ? { r: ownInk.r, g: ownInk.g, b: ownInk.b } : null;
            if (!ink || wi.stripeContrast(bg, ink) < 4.5) {
                ink = wi.stripeContrast(bg, { r: 255, g: 255, b: 255 }) >= wi.stripeContrast(bg, { r: 17, g: 17, b: 17 })
                    ? { r: 255, g: 255, b: 255 }
                    : { r: 17, g: 17, b: 17 };
            }

            // 3. Error tone: the same red as stylesheet + Farbguard (#E5484D). Only mixed
            //    towards white/black when a mid-luminance surface swallows it (< 3:1).
            var err = { r: 229, g: 72, b: 77 };
            var toward = wi.stripeLuminance(bg) < 0.5 ? { r: 255, g: 255, b: 255 } : { r: 0, g: 0, b: 0 };
            for (var i = 0; i < 6 && wi.stripeContrast(bg, err) < 3; i++) {
                err = wi.stripeMix(err, toward, 0.2);
            }

            var inkCss = wi.stripeCss(ink);
            var base = {
                fontSize: '16px',
                color: inkCss,
                iconColor: inkCss,
                lineHeight: '1.5',
                '::placeholder': { color: wi.stripeCss(ink, 0.55) }
            };
            if (own && own.fontFamily) {
                base.fontFamily = own.fontFamily;
            }

            return {
                base: base,
                complete: { color: inkCss, iconColor: inkCss },
                empty: { color: inkCss, iconColor: inkCss },
                invalid: { color: wi.stripeCss(err), iconColor: wi.stripeCss(err) }
            };
        },

        // Stripe paints nothing into a container that has no width (hidden tab, display:none
        // parent, layout not settled yet) — and never recovers on its own. Mount as soon as the
        // node is measurable; the bounded poll (40 × 50ms) still mounts an element that never
        // becomes visible, so a late/odd layout can not leave the checkout empty.
        //
        // 2026-10-17 (Prüfer-Fund 4, Nacharbeit): Der Mount meldet sein Ergebnis jetzt zurück.
        // Vorher verschluckte ein leerer `catch` jeden Mount-Fehler und `initStripeV3()` antwortete
        // trotzdem `true` — ein Kartenfeld, das nie erschien, sah "bereit" aus. Rückgabe:
        //   true  = jetzt gemountet
        //   false = Mount jetzt gescheitert (Stripe hat geworfen)
        //   null  = Breiten-Poll läuft noch; das Ergebnis kommt über `done`
        // Der Aufrufer (initStripeV3) leert bei einem Fehler `wi.cardElement`/`wi.stripe`, damit
        // der Teilnehmer die echte Meldung beim Bezahlen bekommt statt eines toten Buttons.
        mountStripeCard: function($mount, done) {
            var node = ($mount && $mount.length) ? $mount.get(0) : null;
            var report = (typeof done === 'function') ? done : function() {};
            var fail = function() {
                report(false);
                return false;
            };
            if (!node || !wi.cardElement) {
                return fail();
            }
            var attempts = 0;
            var attempt = function() {
                if (!wi.cardElement) { return fail(); }
                attempts++;
                var width = node.getBoundingClientRect ? node.getBoundingClientRect().width : node.offsetWidth;
                if (width > 0 || attempts >= 40) {
                    try {
                        wi.cardElement.mount(node);
                    } catch (mountError) {
                        // Already mounted, detached node, or Stripe refused the container.
                        return fail();
                    }
                    report(true);
                    return true;
                }
                window.setTimeout(attempt, 50);
                return null;
            };
            return attempt();
        },

        // Mount Stripe Elements into the paid area of the form. Returns true when usable.
        initStripeV3: function($form) {
            if (!window.WI_STRIPE_PK || typeof window.Stripe !== 'function') {
                return false;
            }
            var $scope = ($form && $form.length) ? $form : wi.getPaidCheckout();
            if (!$scope || !$scope.length) {
                $scope = jQuery('.wi-optin-form').first();
            }
            var $mount = $scope.find('.wi-stripe-card-element').first();
            if (!$mount.length) {
                return false;
            }
            try {
                wi.stripe = window.Stripe(window.WI_STRIPE_PK);
                var createOptions = { hidePostalCode: true };
                try {
                    var stripeTheme = wi.getStripeTheme($mount);
                    if (stripeTheme) { createOptions.style = stripeTheme; }
                } catch (themeError) {
                    createOptions = { hidePostalCode: true }; // measured look unavailable → Stripe defaults
                }
                wi.cardElement = wi.stripe.elements().create('card', createOptions);
            } catch (e) {
                wi.stripe = null;
                wi.cardElement = null;
                return false;
            }

            // Mount mit echtem Ergebnis (Prüfer-Fund 4). Ein messbarer Container antwortet sofort;
            // ein Container ohne Breite wird 2s lang erneut versucht — dann kann das Ergebnis nur
            // über den Callback kommen. Scheitert es dort, wird der Zustand geleert: der Teilnehmer
            // bekommt "Payment is not ready yet" dann beim Bezahlen (startStripePaymentIntent),
            // nicht als falsches "bereit" beim Laden.
            var mounted = wi.mountStripeCard($mount, function(ok) {
                if (!ok) {
                    wi.cardElement = null;
                    wi.stripe = null;
                }
            });
            return false !== mounted;
        },

        // Runs AFTER validateForm() passed (called from verifyEmail/handleSubmit) and starts
        // the PaymentIntent. Email is the registration e-mail (#optEmail).
        prefillToken: '',
        startStripePaymentIntent: function(email) {
            if (!email) {
                email = wi.getStripeEmail();
            }
            // The name the participant just typed travels with the intent (metadata[full_name]) and
            // is carried on the post-payment return URL, so the registration form after the charge
            // comes back pre-filled instead of empty (#238).
            var fullName = wi.getStripeFullName();
            var lastName = wi.getStripeLastName();
            window.stripe_receipt_email = email;

            if (!(wi.stripe && wi.cardElement)) {
                wi.showPaidError(wi.getTx('payment_unavailable', 'Payment is not ready yet. Please reload the page and try again.'));
                return false;
            }

            $.post(wi.ajaxUrl, {
                action: 'webinarignition_create_stripe_payment_intent',
                security: window.WEBINARIGNITION.nonce,
                campaign_id: wi.getWebinarId(),
                stripe_receipt_email: email,
                full_name: fullName,
                // Everything the participant filled in (incl. consent) is kept server-side for a
                // short while, so the post-payment form comes back fully pre-filled (#238).
                form_data: JSON.stringify(wi.getStripeFormData()),
            }).done(function(data) {
                var r = null;
                if (data && typeof data === 'object') {
                    r = data; // admin-ajax returns application/json → jQuery already parsed it.
                } else {
                    try { r = JSON.parse(data); } catch (e) { r = null; }
                }
                if (!r || r.status !== 1 || !r.client_secret) {
                    wi.showPaidError((r && r.error) || wi.getTx('payment_unavailable', 'Payment is not ready yet. Please reload the page and try again.'));
                    return;
                }
                // Random token for the short-lived prefill of everything the participant filled
                // before paying; comes back on the return URL so the form can re-fill itself.
                wi.prefillToken = (r.prefill_token || '');
                wi.stripe.confirmCardPayment(r.client_secret, {
                    payment_method: {
                        card: wi.cardElement,
                        billing_details: { email: email },
                    },
                }).then(function(result) {
                    if (result.error) {
                        wi.showPaidError(result.error.message);
                        return;
                    }
                    if (result.paymentIntent && result.paymentIntent.status === 'succeeded') {
                        // 2026-10-17 (Prüfer-Fund 4, Nacharbeit): gleiche Reihenfolge wie in
                        // showPaidError — erst sichtbar, dann Text, sonst entsteht die Meldung in
                        // einer unsichtbaren Live-Region. Der Absatz ist heute ohne Text (es gibt
                        // keinen payment_success-Schlüssel in den PHP-Übersetzungen); sobald einer
                        // dazukommt, steht die Meldung direkt in der sichtbaren Region.
                        var $ok = jQuery('.payment-success').show();
                        jQuery('.payment-errors').hide();
                        var okMsg = wi.getTx('payment_success', '');
                        if (okMsg) { $ok.text(okMsg); }
                        window.location.href = wi.webinarUrl + wi.paidCode + '&payment=success&sremail=' + encodeURIComponent(email) + (fullName ? '&sname=' + encodeURIComponent(fullName) : '') + (lastName ? '&slname=' + encodeURIComponent(lastName) : '') + (wi.prefillToken ? '&prefill_token=' + encodeURIComponent(wi.prefillToken) : '');
                    }
                }).catch(function() {
                    wi.showPaidError(wi.getTx('payment_unavailable', 'Payment is not ready yet. Please reload the page and try again.'));
                });
            }).fail(function() {
                // 403 (stale nonce), 500 or network: never leave the button hanging silently.
                wi.showPaidError(wi.getTx('payment_unavailable', 'Payment is not ready yet. Please reload the page and try again.'));
            });

            return true;
        },

        // The e-mail that pays: the registration form's #optEmail, scoped to the active form.
        getStripeEmail: function() {
            var $scope = (wi.currentForm && wi.currentForm.length) ? wi.currentForm : jQuery('.wi-optin-form').first();
            var $field = $scope.find('input[name="optEmail"]').first();
            if (!$field.length) { $field = jQuery('input[name="optEmail"]').first(); }
            return jQuery.trim(String($field.val() || ''));
        },

        // The name that pays: the registration form's #optName (first/full name), scoped to the
        // active form. Sent to the PaymentIntent and carried on the return URL for prefill.
        getStripeFullName: function() {
            var $scope = (wi.currentForm && wi.currentForm.length) ? wi.currentForm : jQuery('.wi-optin-form').first();
            var $field = $scope.find('input[name="optName"]').first();
            if (!$field.length) { $field = jQuery('input[name="optName"]').first(); }
            return jQuery.trim(String($field.val() || ''));
        },

        // The last name that pays (#optLName), carried on the return URL so a hidden last-name
        // field is pre-filled after the charge too.
        getStripeLastName: function() {
            var $scope = (wi.currentForm && wi.currentForm.length) ? wi.currentForm : jQuery('.wi-optin-form').first();
            var $field = $scope.find('input[name="optLName"]').first();
            if (!$field.length) { $field = jQuery('input[name="optLName"]').first(); }
            return jQuery.trim(String($field.val() || ''));
        },

        // All registration values the participant filled before paying (name, phone, custom fields,
        // consent …), minus internal wi_* fields and the honeypot. Sent to the server so the
        // post-payment form can be re-filled completely.
        getStripeFormData: function() {
            var $scope = (wi.currentForm && wi.currentForm.length) ? wi.currentForm : jQuery('.wi-optin-form').first();
            var data = {};
            $scope.find('input, select, textarea').each(function () {
                var name = this.name;
                if (!name || name.indexOf('wi_') === 0 || name === 'full_name' || name === 'stripe_receipt_email') {
                    return;
                }
                if (this.type === 'checkbox') {
                    data[name] = this.checked ? 'yes' : '';
                } else if (this.type === 'radio') {
                    if (this.checked) { data[name] = this.value; }
                } else if (this.type !== 'submit' && this.type !== 'button' && this.type !== 'file') {
                    data[name] = this.value;
                }
            });
            return data;
        },

        // Apply the pre-payment values the server kept for this participant (data-wi-prefill on the
        // form) — including consent checkboxes — so the post-payment registration loses nothing.
        // Live and evergreen alike (the form carries the attribute whenever there is data).
        applyPostPaymentPrefill: function() {
            var $form = jQuery('.wi-optin-form[data-wi-prefill]').first();
            if (!$form.length) { return; }
            var raw = $form.attr('data-wi-prefill');
            if (!raw) { return; }
            var data;
            try { data = JSON.parse(raw); } catch (e) { return; }
            if (!data || typeof data !== 'object') { return; }
            Object.keys(data).forEach(function (name) {
                var $fields = $form.find('[name="' + name.replace(/"/g, '\\"') + '"]');
                if (!$fields.length) { return; }
                var value = data[name];
                $fields.each(function () {
                    if (this.type === 'checkbox') {
                        this.checked = (value === 'yes' || value === 'on' || value === '1' || value === true);
                    } else if (this.type === 'radio') {
                        this.checked = (String(this.value) === String(value));
                    } else {
                        this.value = String(value);
                    }
                });
            });
        },

        handleFacebookSignup: function() {
            // Add Name & Email To Optin Field & Submit It...
            $("#optName").val(wi.fbUserData['name']);
            $("#optEmail").val(wi.fbUserData['email']);

            $("#ar-name").val(wi.fbUserData['name']);
            $("#ar-email").val(wi.fbUserData['email']);

            var data = {
                action  : 'webinarignition_add_lead',
                id      : wi.getWebinarId(),
                name    : wi.fbUserData['name'],
                email   : wi.fbUserData['email'],
                security: window.WEBINARIGNITION.nonce,
                phone   : "N/A",
                ip      : wi.userIp,
                source  : "FB",
            };
            // #A1UTM: keep UTM tracking on the Facebook signup path too.
            var _wiFbUtm = (typeof wi.getUtmParams === 'function') ? wi.getUtmParams() : {};
            for (var _wiFbUtmKey in _wiFbUtm) {
                if (Object.prototype.hasOwnProperty.call(_wiFbUtm, _wiFbUtmKey)) {
                    data[_wiFbUtmKey] = _wiFbUtm[_wiFbUtmKey];
                }
            }


            // Store Lead - Post
            // Stufe B FUND 2: structured envelope so the tab handle rides in the body too.
            data['wi_ptab_json'] = 1;
            $.post(wi.ajaxUrl, data, function (leadId, wiTextStatus, wiXhr) {

                // Stufe B: JSON envelope first, header as fallback.
                var wiResp = initialWebinarignition.readLeadResponse(leadId, wiXhr);
                var wiPtab = wiResp.wiPtab;
                leadId = wiResp.leadId;

                // Set Cookie - Signed Up
                $.cookie('we-trk-' + wi.getWebinarId(), leadId, {expires: 30, path: '/'});

                // Get thank you page URL from current form
                var currentThankYouUrl = wi.getThankYouPageUrl();

                // Set unique thank you url for lead.
                if (wi.useCustomThankYouUrl !== true) {
                    currentThankYouUrl = initialWebinarignition.addQueryArg('lid', leadId, currentThankYouUrl);
                    if (wiPtab) {
                        currentThankYouUrl = initialWebinarignition.addQueryArg('wi_ptab', wiPtab, currentThankYouUrl);
                    }

                    // currentThankYouUrl = currentThankYouUrl + '&lid=' + leadId;
                }


                // AR Integration
                // ---------------

                // If no AR Integration was configured we just redirect registrant to the thank you page.
                if (!wi.shouldSubmitAutoresponderBeforeRedirect()) {
                    window.location.href = currentThankYouUrl;
                    return;
                }

                // Submit AR form.
                let ar_webinar_url = initialWebinarignition.addQueryArg('live', '', wi.webinarUrl);
                    ar_webinar_url = initialWebinarignition.addQueryArg('lid', leadId, ar_webinar_url);

                 $("#ar-webinar-url").val(ar_webinar_url);
                // $("#ar-webinar-url").val(wi.webinarUrl + '?live&lid=' + leadId);
                $('#ar_submit_iframe').data('can_load', 'true');
                wi.doARSubmit(leadId);
                // HTMLFormElement.prototype.submit.call($("#AR-INTEGRATION")[0]);

                setTimeout(function() {
                    window.location = currentThankYouUrl;
                }, 1000);
            });
        },

        init: function() {
            // Bind registration submit first: if anything below throws (timezone libs, GDPR, etc.),
            // we still must prevent native POST to action="#" (full page reload).
            if (!window.wiOptinFpCaptureBound) {
                window.wiOptinFpCaptureBound = true;
                document.addEventListener('click', function (e) {
                    var target = e.target && e.target.closest ? e.target.closest('#optinBTN, .wi-optin-submit') : null;
                    if (!target) {
                        return;
                    }
                    var form = target.closest ? target.closest('.wi-optin-form, .optinFormArea') : null;
                    if (!form) {
                        return;
                    }
                    e.preventDefault();
                    e.stopPropagation();
                    e.stopImmediatePropagation && e.stopImmediatePropagation();
                    wi.currentForm = $(form);
                    wi.verifyemailsub({
                        preventDefault: function () {},
                        stopImmediatePropagation: function () {},
                        currentTarget: target
                    });
                }, true);
            }

            // Evergreen post-payment form: name/e-mail are pre-filled and the remaining field rows
            // are hidden by CSS (optin-form-generate.php). A hidden field must not keep its
            // required markers, or validateForm() would block the submit on a field the
            // participant cannot see — a dead end right after paying.
            $('.wi-post-payment-eg').each(function () {
                $(this).find('input, select, textarea').each(function () {
                    $(this).removeClass('required').removeAttr('required').removeAttr('aria-required').removeAttr('data-wi-pp-required');
                });
            });
            wi.applyPostPaymentPrefill();

            $(document.body)
                .off('submit.wiOptinFp', '.wi-optin-form')
                .on('submit.wiOptinFp', '.wi-optin-form', function (e) {
                    e.preventDefault();
                    wi.currentForm = $(e.currentTarget).closest('.wi-optin-form, .optinFormArea').first();
                    wi.verifyemailsub(e);
                });

            $(document.body)
                .off('click.wiOptinFp', '#optinBTN, .wi-optin-submit')
                .on('click.wiOptinFp', '#optinBTN, .wi-optin-submit', function (e) {
                    e.preventDefault();
                    e.stopImmediatePropagation && e.stopImmediatePropagation();
                    wi.currentForm = $(e.currentTarget).closest('.wi-optin-form, .optinFormArea').first();
                    wi.verifyemailsub(e);
                });

            $(document.body)
                .off('blur.wiLocalEmailCheck change.wiLocalEmailCheck input.wiLocalEmailCheck', 'input[name="optEmail"]')
                .on('blur.wiLocalEmailCheck change.wiLocalEmailCheck', 'input[name="optEmail"]', function () {
                    wi.runEmailFieldCheck($(this));
                })
                .on('input.wiLocalEmailCheck', 'input[name="optEmail"]', function () {
                    // Deliberately does NOT clear data-wi-domain-checked/valid here. Typing
                    // (correcting a typo, or a full clear-and-retype) passes through
                    // in-between states — no @ yet, half a domain — that must not throw away
                    // a still-good cached result just because one keystroke did not match it.
                    // checkEmailDomainOnBlur() and runEmailFieldCheck() already compare against
                    // the field's CURRENT domain each time they run (see getEmailDomain), so an
                    // address that lands on a different domain still gets checked correctly;
                    // one that keeps the same domain reuses the cached result as intended.
                    var $field = $(this);
                    $field.attr('data-wi-last-email-value', $field.val());
                    wi.scheduleEmailFieldCheck($field);
                });

            $(document.body)
                .off('blur.wiFieldCheck change.wiFieldCheck', '.wi-optin-form input:not([name="optEmail"]), .wi-optin-form select, .wi-optin-form textarea')
                .on('blur.wiFieldCheck change.wiFieldCheck', '.wi-optin-form input:not([name="optEmail"]), .wi-optin-form select, .wi-optin-form textarea', function () {
                    wi.validateRegistrationFieldOnBlur($(this));
                });

            setTimeout(function () { wi.scanPrefilledEmailFields(true); }, 400);
            wi.startEmailAutofillWatcher();

            $('.wi-optin-form').each(function () {
                var $form = $(this);
                $form.attr('novalidate', 'novalidate');
                var wiLang = $form.closest('[data-wi-webinar-lang]').attr('data-wi-webinar-lang');
                if (!wiLang) {
                    wiLang = $form.closest('.eventDate[data-wi-webinar-lang]').attr('data-wi-webinar-lang');
                }
                if (wiLang) {
                    $form.attr('lang', String(wiLang).replace(/_/g, '-'));
                }
            });

            // USER TIMEZONE — Intl detect; localStorage only after manual picker (WiRegistrantTz).
            wi.detectedTimezone = '';
            if (window.WiRegistrantTz) {
                wi.detectedTimezone = WiRegistrantTz.detectTimezone() || '';
            } else if (window.Intl && Intl.DateTimeFormat) {
                try {
                    wi.detectedTimezone = Intl.DateTimeFormat().resolvedOptions().timeZone || '';
                } catch (eIntl) {
                    wi.detectedTimezone = '';
                }
            }
            wi.userTimezone = '';
            if (window.WiRegistrantTz) {
                wi.userTimezone = WiRegistrantTz.getStoredTimezone() || '';
            }
            if (!wi.userTimezone && window.Intl && Intl.DateTimeFormat) {
                try {
                    wi.userTimezone = Intl.DateTimeFormat().resolvedOptions().timeZone || '';
                } catch (eIntl) {
                    wi.userTimezone = '';
                }
            }
            if (!wi.detectedTimezone) {
                wi.detectedTimezone = wi.userTimezone || '';
            }
            wi.applyGdprFieldVisibility = function () {
                try {
                    var mode = (wi && wi.gdpr_field_visibility) ? String(wi.gdpr_field_visibility) : 'always';
                    if (mode !== 'eu_only') {
                        return;
                    }
                    var ids = (wi && wi.eu_tz_identifiers) ? wi.eu_tz_identifiers : [];
                    var set = {};
                    if (ids && ids.length) {
                        for (var i = 0; i < ids.length; i++) {
                            if (ids[i]) {
                                set[String(ids[i])] = 1;
                            }
                        }
                    }
                    var tz = (wi && wi.userTimezone) ? String(wi.userTimezone) : '';
                    if (!tz && window.Intl && Intl.DateTimeFormat) {
                        tz = Intl.DateTimeFormat().resolvedOptions().timeZone || '';
                    }
                    var webinarTz = (wi && wi.webinar_timezone_identifier) ? String(wi.webinar_timezone_identifier) : '';
                    var visitorHit = !!(tz && set[tz]);
                    var webinarHit = !!(webinarTz && set[webinarTz]);
                    var domTz = '';
                    try {
                        var $domSel = $('#webinar_timezone').first();
                        if ($domSel.length && $domSel.val()) {
                            domTz = String($domSel.val());
                        } else {
                            var $altSel = $('.wi_webinar_timezone').filter(function () { return $(this).val(); }).first();
                            if ($altSel.length && $altSel.val()) {
                                domTz = String($altSel.val());
                            }
                        }
                    } catch (eDom) { /* ignore */ }
                    domTz = String(domTz || '').trim();
                    // EU-only privacy: explicit dropdown selection wins (admin QA + participant override).
                    // Initial UX typically mirrors browser TZ in the select, so first paint stays consistent.
                    // With no usable DOM value, fall back to detected visitor TZ + webinar campaign TZ.
                    var domHit = domTz !== '' && !!set[domTz];
                    var show = (domTz !== '') ? domHit : (visitorHit || webinarHit);
                    var $wrap = $('[data-wi-pp-eu-only="1"]');
                    if (show) {
                        $wrap.show();
                        $wrap.find('input[data-wi-pp-required="1"]').prop('required', true).attr('aria-required', 'true');
                        // eu_only has no star server-side (without JS the checkbox is optional); add it
                        // exactly when the field becomes required, so the marker never lies.
                        if (!$wrap.find('.wi-pp-star').length) {
                            var $starTarget = $wrap.find('.gdprConsentField label').first();
                            if (!$starTarget.length) { $starTarget = $wrap.find('.gdprConsentField').first(); }
                            $starTarget.append('<span class="wi-pp-star" aria-hidden="true">*</span>');
                        }
                    } else {
                        $wrap.hide();
                        $wrap.find('input[data-wi-pp-required="1"]').prop('required', false).removeAttr('aria-required');
                        $wrap.find('.wi-pp-star').remove();
                    }
                } catch (e) { /* ignore */ }
            };
            wi.applyGdprFieldVisibility();
			// Create a function to get offset in minutes for a timezone
			function getTimezoneOffsetMinutes(timeZone) {
				const now = new Date();
				const options = { timeZone, timeZoneName: 'short' };
				const format = new Intl.DateTimeFormat('en-US', options);
				const parts = format.formatToParts(now);
				const timeZoneName = parts.find(part => part.type === 'timeZoneName').value;

				// Match offset like "GMT+5" or "GMT-3"
				const match = timeZoneName.match(/GMT([+-]\d+)/);
				if (match) {
					return parseInt(match[1], 10) * 60;
				}
				return now.getTimezoneOffset(); // fallback
			}

			if (window.WiRegistrantTz && wi.userTimezone) {
				WiRegistrantTz.syncHiddenFields($(document), wi.userTimezone);
			}
			
		// Get webinar type from the first form or global fallback
		var initWebinarType = $('.wi-optin-form').first().find('input[name="wi_webinar_type"]').val() || wi.webinarType || 'live';
		var initWebinarId = $('.wi-optin-form').first().find('input[name="wi_webinar_id"]').val() || wi.webinarId || 0;
		// $('.wi_date_time_wrap').each(function() {
		// 	if(initWebinarType == 'live'){
        //         var $eventContainer = $(this);
		// 		var $form = $eventContainer.nextAll('.optinFormArea').first().find('.wi-optin-form').first();
        //         if (!$form.length) {
        //             $form = $eventContainer.prevAll('.optinFormArea').first().find('.wi-optin-form').first();
        //         }

        //         var webinarId = $form.length ? $form.find('input[name="wi_webinar_id"]').val() : '';				var data = {
		// 			action  : 'webinarignition_get_tz_time_date',
		// 			id      : webinarId,
		// 			userTimezone  : wi.userTimezone,
		// 		};

					

		// 			// Store Lead - Post
		// 			$.post(wi.ajaxUrl, data, function (resp) {
		// 				$eventContainer.find('.dateHeadline').html(resp.date);
		// 				$eventContainer.find('.dateSubHeadline')
		// 					.html(resp.time + ' | ' + resp.duration);	

		// 			})
		// 	}else{
		// 		$('.eventDate').each(function() {
		// 			if ($(this).hasClass('fixed-type')) {
		// 				var data = {
		// 					action  : 'webinarignition_get_tz_time_date_fixed',
		// 					id      : wi.webinarId,
		// 					userTimezone  : wi.userTimezone,
		// 				};
		
		
		// 				// Store Lead - Post
		// 				$.post(wi.ajaxUrl, data, function (resp) {
		// 					// Replace content of first span
		// 					$('.fixed-web-date').text(resp.date);
									
		// 					// Replace content of second span
		// 					$('.fixed-web-time').text(resp.time);
		// 				})
					  
		// 			}
		// 		  });
				  
		// 	}
		// });
		
            wi.convertRegDatesForTz = function (userTz, $scope) {
                userTz = userTz || wi.userTimezone;
                if (!userTz) {
                    return;
                }
                var security = (window.WEBINARIGNITION && window.WEBINARIGNITION.nonce) ? window.WEBINARIGNITION.nonce : (typeof wiRegJS !== 'undefined' ? wiRegJS.ajax_nonce : '');
                var $containers = ($scope && $scope.length) ? $scope.find('.eventDate') : $('.eventDate');
                $containers.each(function () {
                    var $eventContainer = $(this);
                    if ($eventContainer.closest('.wi-sc-hosted--wi-stack-thankyou').length || $eventContainer.hasClass('ticketSectionNew')) {
                        return;
                    }
                    if ($eventContainer.hasClass('wi-live-dates-compact-wrap')) {
                        return;
                    }
                    var wiType = $eventContainer.data('wi-type') || '';
                    var webinarId = $eventContainer.data('wi-webinar-id') || wi.getWebinarId();
                    var $form = $eventContainer.nextAll('.optinFormArea').first().find('.wi-optin-form').first();
                    if (!$form.length) {
                        $form = $eventContainer.prevAll('.optinFormArea').first().find('.wi-optin-form').first();
                    }
                    if (!wiType && $form.length) {
                        wiType = $form.find('input[name="wi_webinar_type"]').val() || '';
                    }
                    var applyResp = function (resp) {
                        if (!resp || !resp.date) {
                            return;
                        }
                        if ($eventContainer.find('.dateHeadline').length) {
                            $eventContainer.find('.dateHeadline').html(resp.date);
                            var timeHtml = resp.time;
                            if (resp.duration && ($eventContainer.data('wi-type') === 'live' || $eventContainer.hasClass('wi-live-dates-wrap'))) {
                                timeHtml += '<span class="wi-registrant-duration-sep" aria-hidden="true"> · </span><span class="wi-registrant-duration">' + resp.duration + '</span>';
                            }
                            $eventContainer.find('.dateSubHeadline').html(timeHtml);
                        }
                        if ($eventContainer.find('.fixed-web-date').length) {
                            $eventContainer.find('.fixed-web-date').text(resp.date);
                            $eventContainer.find('.fixed-web-time').text(resp.time);
                        }
                        if ($eventContainer.find('.wi-date').length) {
                            $eventContainer.find('.wi-date').text(resp.date);
                            $eventContainer.find('.wi-time').text(resp.time);
                        }
                        if (window.WiRegistrantTz) {
                            WiRegistrantTz.showTzLine($eventContainer.find('.wi-registrant-tz-line'), userTz);
                        }
                    };
                    var requestLiveDates = function () {
                        // Static live channel first: it answers from a cached JSON file, so a
                        // page-cached registration page costs no WordPress start. The AJAX call
                        // is the fallback when the channel is absent or its files are blocked.
                        if (window.wiLiveChannel && typeof window.wiLiveChannel.fetchDates === 'function') {
                            window.wiLiveChannel.fetchDates([webinarId], userTz, function (map) {
                                if (map && map[String(webinarId)]) {
                                    applyResp(map[String(webinarId)]);
                                    return;
                                }
                                requestLiveDatesAjax();
                            });
                            return;
                        }
                        requestLiveDatesAjax();
                    };
                    var requestLiveDatesAjax = function () {
                        $.post(wi.ajaxUrl, {
                            action: 'webinarignition_get_tz_time_date',
                            security: security,
                            id: webinarId,
                            userTimezone: userTz
                        }, applyResp);
                    };
                    if (wiType === 'live' || (!$eventContainer.hasClass('fixed-type') && !$eventContainer.hasClass('delayed-type') && wiType !== 'evergreen')) {
                        requestLiveDates();
                    } else if ($eventContainer.hasClass('fixed-type') || wiType === 'fixed') {
                        $.post(wi.ajaxUrl, {
                            action: 'webinarignition_get_tz_time_date_fixed',
                            security: security,
                            id: webinarId,
                            userTimezone: userTz
                        }, applyResp);
                    } else if ($eventContainer.hasClass('delayed-type') || wiType === 'delayed') {
                        var delayedTs = $eventContainer.data('wi-delayed-ts') || '';
                        $.post(wi.ajaxUrl, {
                            action: 'webinarignition_get_tz_time_date_delayed',
                            security: security,
                            id: webinarId,
                            userTimezone: userTz,
                            delayed_ts: delayedTs
                        }, applyResp);
                    }
                });
            };

            $(document).on('wi_registrant_tz_changed', function (_ev, iana) {
                wi.userTimezone = iana;
                if (wi._datesCache) {
                    wi._datesCache = {};
                }
                $('.eventDate.evergreen-Registration, .eventDate[data-wi-type="evergreen"]').each(function () {
                    wi.applyClientEgDatesForContainer($(this), iana, true);
                });
                wi.customDateFields();
                wi.convertRegDatesForTz(iana);
                if (typeof wi.applyGdprFieldVisibility === 'function') {
                    wi.applyGdprFieldVisibility();
                }
            });


            if ($('.wi-eg-schedule-config, script.wi-eg-schedule-config').length && $('.webinar_start_date').length) {
                wi.customDateFields();
            }

            if (wi.userTimezone) {
                wi.convertRegDatesForTz(wi.userTimezone);
            }


            wi.videoFixes();

            // Set Cookie and increment visited status in db.
            wi.trackVisitor();


            // EVENT LISTENERS
            // ----------------

            // Paid Stripe: mount the card field inside the one registration form. The submit
            // button is the normal .wi-optin-submit; handleSubmit() pays before it registers.
            if (wi.isStripeCheckout()) {
                $(function() {
                    var stripeReady = wi.initStripeV3();
                    // A paid Stripe campaign whose payment cannot start must not look like a
                    // working checkout: say so once, up front instead of leaving the button dead.
                    if (!stripeReady) {
                        wi.showPaidError(wi.getTx('payment_unavailable', 'Payment is not ready yet. Please reload the page and try again.'));
                    }
                });
            }

            if (wi.isSigningUpWithFB) {
                wi.handleFacebookSignup();
                return;
            }

            // Registration submit: bound at start of init (submit.wiOptinFp) so early throws cannot skip it.

            $(document.body).on('click', '.verify_now', wi.handleSubmit);

            $(document).on('change', '.optinFormArea input.required.errorField', function() {
                if( $(this).val().length > 0 ) {
                    $(this).removeClass('errorField');
                } else {
                    $(this).addClass('errorField');
                }
            });

            $(document).on('change', '.optinFormArea input.required.errorField:checkbox', function() {
                if( $(this).is(':checked') ) {
                    $(this).removeClass('errorField');
                } else {
                    $(this).addClass('errorField');
                }
            });
			$(document).ready(function() {
			// Normal page load (non-popup)
				if ($('.webinar_start_date').length && !window.customDateFieldsInit) {
					window.customDateFieldsInit = true;
					wi.customDateFields();
				}
			
				// Elementor popup
				$(window).on('elementor/popup/show', function () {
					wi.customDateFields();
				});

				// TY / block themes: footer widgets can register after first ready tick — one extra pass if dates still unloaded.
				$(window).on('load', function () {
					if (!$('.webinar_start_date').length) {
						return;
					}
					var needsRetry = false;
					$('.webinar_start_date').each(function () {
						var $o = $(this).find('option:first');
						if ($o.length && $o.val() === 'none') {
							needsRetry = true;
							return false;
						}
					});
					if (needsRetry) {
						wi._datesCache = {};
						window.customDateFieldsInit = false;
						wi.customDateFields();
						window.customDateFieldsInit = true;
					}
				});
				var retryCount = 0;
				var retryDatesTimer = setInterval(function () {
					var needsRetry = false;
					$('.webinar_start_date').each(function () {
						var $o = $(this).find('option:first');
						if ($o.length && $o.val() === 'none') {
							needsRetry = true;
							return false;
						}
					});
					if (!needsRetry || retryCount >= 30) {
						clearInterval(retryDatesTimer);
						return;
					}
					retryCount++;
					wi._datesCache = {};
					wi.customDateFields();
				}, 2000);
			
			});
        },

        doARSubmit: function(leadId) {
            var target_form = $("#AR-INTEGRATION");
            if (!target_form.length || !target_form[0]) {
                return;
            }
            HTMLFormElement.prototype.submit.call(target_form[0]);
        },

        /**
         * Move on to the thank-you page as soon as the AR iframe has actually finished
         * loading the autoresponder's response, instead of always waiting a flat second
         * regardless of whether the submit was already done. The 1000ms timer stays as a
         * safety net for the rare case the iframe never fires "load" (blocked, offline
         * autoresponder, cross-origin quirks) — whichever happens first wins, and the
         * second one is a no-op.
         */
        redirectAfterARSubmit: function(url) {
            var redirected = false;
            var goNow = function () {
                if (redirected) {
                    return;
                }
                redirected = true;
                window.location = url;
            };
            var $iframe = $('#ar_submit_iframe');
            if ($iframe.length) {
                $iframe.one('load.wiArSubmit', goNow);
            }
            setTimeout(goNow, 1000);
        },

        /**
         * True when an AR form exists on the page and this campaign has a real autoresponder endpoint.
         * (Hidden AR markup can exist from field mapping even when arUrl is "none".)
         */
        shouldSubmitAutoresponderBeforeRedirect: function () {
            if ($("#AR-INTEGRATION").length < 1) {
                return false;
            }
            if (this.arUrl == null || this.arUrl === '') {
                return false;
            }
            var u = String(this.arUrl).trim();
            var lower = u.toLowerCase();
            if (lower === '' || lower === 'none') {
                return false;
            }
            return /^https?:\/\//i.test(u);
        },

        /**
         * When several registration shortcodes/blocks share one page, each campaign has its own
         * localized config in window.wiRegistrationCampaigns[id]. Sync wi before AJAX/redirect logic.
         */
        applyRegistrationCampaign: function (campaignId) {
            var key = String(campaignId == null ? '' : campaignId);
            if (!key) {
                return;
            }
            var cfg = window.wiRegistrationCampaigns && window.wiRegistrationCampaigns[key];
            if (!cfg) {
                return;
            }
            Object.assign(wi, cfg);
            if (typeof webinarignitionTranslations !== 'undefined') {
                wi.translations = webinarignitionTranslations;
            }
        }
    };
    window.wiEnsureCtaVideoSrc = window.wiEnsureCtaVideoSrc || function (el) {
		if (!el) {
			return;
		}
		var fallbacks = ['data-wi-cta-url', 'data-breeze', 'data-src', 'data-lazy-src', 'data-lazyload', 'data-original'];
		var url = '';
		var i;
		for (i = 0; i < fallbacks.length; i++) {
			url = el.getAttribute(fallbacks[i]) || '';
			if (url) {
				break;
			}
		}
		if (url && el.getAttribute('src') !== url) {
			el.setAttribute('src', url);
		}
		if (el.classList) {
			el.classList.remove('br-lazy');
		}
		var sourceEl = el.querySelector('source');
		if (sourceEl) {
			var sourceUrl = '';
			for (i = 0; i < fallbacks.length; i++) {
				sourceUrl = sourceEl.getAttribute(fallbacks[i]) || '';
				if (sourceUrl) {
					break;
				}
			}
			if (!sourceUrl) {
				sourceUrl = url;
			}
			if (sourceUrl && sourceEl.getAttribute('src') !== sourceUrl) {
				sourceEl.setAttribute('src', sourceUrl);
			}
		}
	};
	window.wiEnsureCtaEmbedIframes = window.wiEnsureCtaEmbedIframes || function () {
		var root = document.getElementById('wi_ctaVideo');
		if (!root) {
			return;
		}
		var frames = root.querySelectorAll('iframe');
		var i;
		for (i = 0; i < frames.length; i++) {
			window.wiEnsureCtaVideoSrc(frames[i]);
		}
	};
	window.wiEnsureCtaEmbedIframes();
	// #A_youtube_autoplay P2 (Tobias 2026-07-31): pasted/extracted YouTube CTA videos autoplay muted
	// via URL params (see wi_cta_embed_youtube_player_html() in inc/wi-frontend-templates-functions.php
	// — the browser honors autoplay=1&mute=1 on the iframe src regardless of any JS handshake, which is
	// why this is reliable; a resume-after-reload attempt via the official IFrame API replaced this
	// with a JS-built player and broke autoplay outright on staging (onReady never fired, video stayed
	// frozen at 0:00 for 25s+) — reverted, resume-after-reload is not shipped). The "Audio On" button
	// unmutes via the YouTube postMessage command API — same on/off pair as the MP4 CTA video (see
	// wi_videojs_do_autoplay() in inc/lp/js/backup.js), just without a play() call since the iframe
	// already started itself. No button when autoplay is off (host's own code had autoplay=0 — native
	// YouTube volume/controls apply, nothing of ours to unmute).
	(function () {
		var wiCtaRoot = document.getElementById('wi_ctaVideo');
		if (!wiCtaRoot) {
			return;
		}
		// #A_youtube_autoplay: wi-cta-video-native.js wires the same pair on pages that do not
		// load this file (room/overlay CTAs, thank-you). Whichever wiring runs first wins —
		// the flag prevents binding the buttons twice when both files are present.
		if (wiCtaRoot.getAttribute('data-wi-mute-wired') === '1') {
			return;
		}
		var wiYtFrame = wiCtaRoot.querySelector('iframe[data-wi-cta-youtube="1"]');
		if (!wiYtFrame) {
			return;
		}
		var wiYtCommand = function (func) {
			try {
				wiYtFrame.contentWindow.postMessage(JSON.stringify({ event: 'command', func: func, args: '' }), '*');
			} catch (e) {
				// cross-origin postMessage failures are non-fatal — the button just stays visible.
			}
		};
		jQuery('#wi_ctaVideo > .wi_videoPlayerMute').hide();
		jQuery('#wi_ctaVideo > .wi_videoPlayerUnmute').show();
		jQuery('#wi_ctaVideo > .wi_videoPlayerUnmute').on('click', function (e) {
			e.preventDefault();
			wiYtCommand('unMute');
			jQuery(this).hide();
			jQuery('#wi_ctaVideo > .wi_videoPlayerMute').show();
		});
		jQuery('#wi_ctaVideo > .wi_videoPlayerMute').on('click', function (e) {
			e.preventDefault();
			wiYtCommand('mute');
			jQuery(this).hide();
			jQuery('#wi_ctaVideo > .wi_videoPlayerUnmute').show();
		});
		wiCtaRoot.setAttribute('data-wi-mute-wired', '1');
	})();
	var playerElement = document.getElementById('wi_ctaVideoPlayer');
// #GB-KNOPF-TOT: this runs at top level, not inside a ready handler, so it must
// not assume the video-js library has already loaded (it is a footer script and
// load order between two independent footer handles is not guaranteed without a
// wp_register_script dependency). Without this guard, a missing videojs() here
// throws and silently kills every line below it in this file, including the
// registration submit button bindings in init() further down.
if (playerElement && typeof videojs === 'function') {
	window.wiEnsureCtaVideoSrc(playerElement);
    var myPlayer = videojs('wi_ctaVideoPlayer');
} else {
	var myPlayer = null;

}

if (myPlayer) {
    // When player is ready
    myPlayer.ready(function() {
        // Check if there's a saved time in localStorage
        var savedTime = localStorage.getItem('wi_ctaVideoPlayer_time');
        if (savedTime) {
            myPlayer.currentTime(parseFloat(savedTime));
        }

        // Listen for timeupdate and save the current time
        myPlayer.on('timeupdate', function() {
            localStorage.setItem('wi_ctaVideoPlayer_time', myPlayer.currentTime());
        });

        // Optional: Clear the saved time when video ends
        myPlayer.on('ended', function() {
            localStorage.removeItem('wi_ctaVideoPlayer_time');
        });
    });
}
    /*
    * |--------------------------------------------------------------------------
    * | INITIALIZE
    * |--------------------------------------------------------------------------
    * */

    try {
        var wiParsed = typeof(window.webinarignition) == 'undefined'
            ? {}
            : ('string' === typeof window.webinarignition ? JSON.parse(window.webinarignition) : window.webinarignition);
        if( typeof webinarignitionTranslations != 'undefined' ){
            wiParsed.translations = webinarignitionTranslations;
        }

    } catch(error) {
        console.log('JSON parse error, could not parse window.webinarignition : ', error);
        return;
    }

    // Object.assign polyfill for IE11
    if (typeof Object.assign != 'function') {
        // Must be writable: true, enumerable: false, configurable: true
        Object.defineProperty(Object, "assign", {
            value: function assign(target, varArgs) { // .length of function is 2
                'use strict';
                if (target == null) { // TypeError if undefined or null
                    throw new TypeError('Cannot convert undefined or null to object');
                }

                var to = Object(target);

                for (var index = 1; index < arguments.length; index++) {
                    var nextSource = arguments[index];

                    if (nextSource != null) { // Skip over if undefined or null
                        for (var nextKey in nextSource) {
                            // Avoid bugs when hasOwnProperty is shadowed
                            if (Object.prototype.hasOwnProperty.call(nextSource, nextKey)) {
                                to[nextKey] = nextSource[nextKey];
                            }
                        }
                    }
                }
                return to;
            },
            writable: true,
            configurable: true
        });
    }
	$(document).on('change', '#webinar_timezone', function() {
		var selectedTimezone = $(this).val();
		// Find the nearest eventDate container and update its timezone_user
		var $container = $(this).closest('.eventDate');
		if (!$container.length) {
			// If not inside eventDate, find the nearest one (could be in optinFormArea)
			var $optinArea = $(this).closest('.optinFormArea');
			if ($optinArea.length) {
				$container = $optinArea.prevAll('.eventDate').first();
			}
			if (!$container.length) {
				$container = $(this).closest('.optin-form-area').prevAll('.eventDate').first();
			}
		}
		if ($container.length) {
			$container.find('#timezone_user').val(selectedTimezone);
		} else {
			// Fallback: update all (for backward compatibility)
			$('#timezone_user').val(selectedTimezone);
		}
		if (typeof wi !== 'undefined' && typeof wi.applyGdprFieldVisibility === 'function') {
			wi.applyGdprFieldVisibility();
		}
		// Get webinar type and ID from the timezone select's form context
		var $tzSelect = $(this);
		var $tzForm = $tzSelect.closest('.optinFormArea').find('.wi-optin-form').first();
		if (!$tzForm.length) {
			$tzForm = $tzSelect.closest('.eventDate').nextAll('.optinFormArea').first().find('.wi-optin-form').first();
		}
		var tzWebinarType = $tzForm.length ? $tzForm.find('input[name="wi_webinar_type"]').val() : wi.getWebinarType();
		var tzWebinarId = $tzForm.length ? $tzForm.find('input[name="wi_webinar_id"]').val() : wi.getWebinarId();
		
		if(tzWebinarType == 'live'){
			var data = {
				action  : 'webinarignition_get_tz_time_date',
				id      : tzWebinarId,
				userTimezone  : selectedTimezone,
			};


			// Store Lead - Post
			$.post(wi.ajaxUrl, data, function (resp) {
				$container.find('.dateHeadline').html(resp.date);
				$container.find('.dateSubHeadline')
					.html(resp.time);

			})
		}else{
			console.log('Changing timezone for fixed type webinar');
			console.log(selectedTimezone);
			$('.eventDate').each(function() {
				if ($(this).hasClass('fixed-type')) {

					var data = {
						action  : 'webinarignition_get_tz_time_date_fixed',
						id      : tzWebinarId,
						userTimezone  : selectedTimezone,
					};
	
	
					// Store Lead - Post
					$.post(wi.ajaxUrl, data, function (resp) {
						// Replace content of first span
						$('.fixed-web-date').text(resp.date);
								
						// Replace content of second span
						$('.fixed-web-time').text(resp.time);
					})
				  
				}
			  });
		}
		// Get Dates	
	})
    window.customDateFieldsInit = false;
    var wi = Object.assign(initialWebinarignition, wiParsed);
    wi.syncRuntimeConfigFromDom();

    window.wiRegistrationCampaigns = window.wiRegistrationCampaigns || {};
    var wiBootstrapKey = String(wi.webinarId || '');
    if (wiBootstrapKey && !window.wiRegistrationCampaigns[wiBootstrapKey]) {
        window.wiRegistrationCampaigns[wiBootstrapKey] = $.extend(true, {}, wi);
    }

    // registration-page.js posts use window.WEBINARIGNITION.nonce; TY pages only set webinarData + minimal WEBINARIGNITION — bridge from wi / webinarData / wiRegJS.
    window.WEBINARIGNITION = window.WEBINARIGNITION || {};
    if (typeof window.WEBINARIGNITION.nonce === 'undefined' || !window.WEBINARIGNITION.nonce) {
        wi.setNonce(wi.getNonce());
    }

    // Cache-friendly nonce refresh: when this page is served from a full-page
    // cache, the nonce embedded in the HTML can be stale (12-24h tick). Fetch a
    // fresh one early and in the background so the lead-submit endpoints (which
    // keep their strict CSRF check) still validate by the time the visitor
    // submits. Read-only timezone/date and view-tracking endpoints already
    // tolerate a stale nonce server-side, so this never blocks page rendering.
    try {
        var wiNonceAjaxUrl = wi.getAjaxUrl();
        if (wiNonceAjaxUrl && !window.wiFreshNonceRequested) {
            window.wiFreshNonceRequested = true;
            $.post(wiNonceAjaxUrl, { action: 'webinarignition_get_fresh_nonce' }, function(resp) {
                if (resp && resp.success && resp.data && resp.data.nonce) {
                    window.WEBINARIGNITION = window.WEBINARIGNITION || {};
                    window.WEBINARIGNITION.nonce = resp.data.nonce;
                    if (typeof wi === 'object' && wi) { wi.nonce = resp.data.nonce; }
                }
            }, 'json');
        }
    } catch (wiNonceErr) {}

    // Footer-enqueued scripts often run after DOMContentLoaded already fired; never miss init.
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', wi.init);
    } else {
        wi.init();
    }

})(jQuery);
