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
            var cookie = $.cookie('we-trk-lp-' + this.webinarId);

            if (cookie !== 'tracked') {
                // set cookie
                $.cookie('we-trk-lp-' + this.webinarId, "tracked", {expires: 30, path: '/'});
                $.post(this.ajaxUrl, {
                    action: 'webinarignition_track_view',
                    security: window.WEBINARIGNITION.nonce,
                    id: this.webinarId,
                    page: 'lp'
                }, function (results) {

                });
            }
			
            // Track +1 Total
            $.post(this.ajaxUrl, {
                action: 'webinarignition_track_view_total',
                security: window.WEBINARIGNITION.nonce,
                id: this.webinarId,
                page: 'lp'
            });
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
            } else if (emailField.attr('data-wi-domain-checked') === email && emailField.attr('data-wi-domain-valid') === 'false') {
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

        checkEmailDomainOnBlur: function(emailField, email) {
            if (wi.shouldSkipLocalEmailCheck(emailField) || !wi.ajaxUrl || !window.WEBINARIGNITION || !window.WEBINARIGNITION.nonce) {
                return;
            }
            if (emailField.attr('data-wi-domain-checking') === email || emailField.attr('data-wi-domain-checked') === email) {
                return;
            }
            emailField.attr('data-wi-domain-checking', email);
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
                    if (String(emailField.val() || '') !== String(email || '')) {
                        return;
                    }
                    emailField.attr('data-wi-domain-checked', email);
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
                emailErrorHide.hide();
            }
            emailField.removeAttr('aria-describedby');
            emailField.removeAttr('aria-invalid');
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
                } else if (emailField.attr('data-wi-domain-checked') === email && emailField.attr('data-wi-domain-valid') === 'false') {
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

        // Verify email from registration form.
        verifyemailsub: function(e) {
            e.preventDefault();

            // Set current form context based on the clicked button
            wi.currentForm = $(e.currentTarget).closest('.wi-optin-form, .optinFormArea').first();
            wi.applyRegistrationCampaign(wi.getWebinarId());

            // Get validated data or false if validation failed
            var v = wi.validateForm();


            // Exit if form validation failed
            if (v === false) {
                return;
            }
            
            $.ajax({
                type: 'post',
                url: wi.ajaxUrl,
                data: {
                    action: 'webinarignition_check_email_is_of_non_subscriber',
                    security: window.WEBINARIGNITION.nonce,
                    user_allowed: 'subscriber',
                    email: v.email,
                    id: wi.webinarId || wi.getWebinarId(),
                    current_locale: (wi.translations && wi.translations.current_locale) ? wi.translations.current_locale : ''
                },
                success: function (response) {
                    if (response && response.email_valid === false) {
                        var $emailField = wi.currentForm && wi.currentForm.length
                            ? wi.currentForm.find('input[name="optEmail"]').first()
                            : $('input[name="optEmail"]').first();
                        wi.showEmailError($emailField, response.message || wi.getTx('email_real_access', 'Please use a real email address for your webinar access.'));
                        return;
                    }
                    wi.verifyEmail(e);
                },
                error: function (xhr) {
                    // 429 / 403 / 500 / timeout (WAF, rate-limit, page cache nonce):
                    // do not block registration; continue without server email check.
                    wi.emailVerificationEnabled = false;
                    wi.verifyEmail(e);
                }
            });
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

            if (!wi.emailVerificationEnabled) {
                wi.handleSubmit();
                return;
            }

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
            let classes = optinBtn.classList;
            let computedStyles = window.getComputedStyle(optinBtn);
            let btnClasses = '';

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

            $.ajax({
                type: 'post',
                url: wi.ajaxUrl,
                data: send_email_verification_code_data,
                success: function (response) {
                    var decoded;                    
                    try {
                        decoded = $.parseJSON(response);
                        
                    } catch(err) {
                        console.log(err);
                        decoded = false;
                    }                    
                    if(decoded){
                        if (wi.emailVerificationEnabled) {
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

                        }
                        return;
                    }                    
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

            let skipVerifyEmail = !wi.emailVerificationEnabled ? true : false;
            let code = wi.emailVerificationEnabled ? $('.email_code').val() : '';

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
				optGDPR_PP : gdprPPValue

            };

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
                timezone: currentTimezone
            };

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
            
            $.ajax({
                type: 'post',
                url: wi.ajaxUrl,
                data: verifyEmailData,
                success: function (response){
                    var result = $.parseJSON(response);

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

                        if (wi.emailVerificationEnabled) {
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
                                    msg = 'The server is busy — please try again in a few seconds.';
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
                                        // Store Lead using AJAX.
                                        $.post(
                                            wi.ajaxUrl,
                                            data,
                                            function (leadId) {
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
                                            // Set unique thank you url for lead.
                                            

                                            var wiSlotUnix = data['wi_slot_unix'] || 0;
                                            var wiSchedType = String(wi.scheduleType || '');
                                            var isInstantEvergreen = false;
                                            if (currentWebinarType === 'evergreen') {
                                                if (wiSchedType === 'fixed' || wiSchedType === 'delayed') {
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
                                                setTimeout(function() {
                                                    window.location = currentThankYouUrl;
                                                }, 1000);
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

                                                        setTimeout(function() {
                                                            window.location = currentThankYouUrl;
                                                        }, 1000);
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
                                                msg = 'The server is busy — please try again in a few seconds.';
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
                        return;
                    }
                }
            });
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

        setStripeClickEvent: function($form) {
            var $form = $form;
            $('#order_button').on('click', function (event) {
                wi.handleStripeClickEvent.call(this, event, $form);
            });
        },

        handleStripeClickEvent: function(event, $form) {
            $(this).attr('disabled', 'disable');
            $(this).unbind('click');
            if($form.length) {
                var stripeInputs = jQuery('#stripepayment :input');
                var stripeFormValues = {};
                stripeInputs.each(function() {
                    stripeFormValues[this.name] = $(this).val();
                });

                if (!stripeFormValues.stripe_receipt_email) {
                    event.preventDefault();
                    $(this).removeAttr('disabled');
                    $('input[name="stripe_receipt_email"]').addClass('errorField');
                    wi.setStripeClickEvent($form); // Recursively add event listener.
                    return;
                }
                window.stripe_receipt_email = stripeFormValues.stripe_receipt_email;
                $('input[name="stripe_receipt_email"]').removeClass('errorField');

                var stripeValues = {
                    number: stripeFormValues['stripe_number'],
                    exp_month: stripeFormValues['stripe_exp_month'],
                    exp_year: stripeFormValues['stripe_exp_year'],
                    cvc: stripeFormValues['stripe_cvc'],
                };

                Stripe.card.createToken(stripeValues, wi.stripeResponseHandler);
                event.preventDefault();
            }
        },

        stripeResponseHandler: function(status, response) {
            // Grab the form:
            var $form = jQuery('#stripepayment');
            if (response.error) {
                wi.setStripeClickEvent($form);
                // Show the errors on the form
                $('.payment-errors').hide();
                var paymentErrorBlock = $('.payment-errors');
                paymentErrorBlock.text(response.error.message);
                paymentErrorBlock.show();
                $form.find('.submit').prop('disabled', false); // Re-enable submission
                $('#order_button').attr('disabled', false);

                return;
            }

            // Token was created!
            // Get the token ID:
            var token = response.id;
            var campaign_id = wi.getWebinarId();

            // Insert the token ID into the form so it gets submitted to the server:
            $form.append(jQuery('<input type="hidden" name="stripeToken">').val(token));
            $form.append(jQuery('<input type="hidden" name="campaign_id">').val(campaign_id));

            // Send the data using post
            var posting = $.post( wi.ajaxUrl, {
                action: 'webinarignition_process_stripe_charge',
                security: window.WEBINARIGNITION.nonce,
                token: token,
                campaign_id: campaign_id,
                stripe_receipt_email: window.stripe_receipt_email,
            } );

            posting.done(function( data ) {
                try {
                    var response = JSON.parse(data);
                    if (response.status !== 1) {
                        return;
                    }
                } catch (error) {
                    return;
                }

                $('.payment-errors').hide();
                var paymentSuccessBlock = $('.payment-success');
                paymentSuccessBlock.show();
                window.location.href = wi.webinarUrl + wi.paidCode + '&payment=success&sremail='+ window.stripe_receipt_email;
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


            // Store Lead - Post
            $.post(wi.ajaxUrl, data, function (leadId) {

                // Set Cookie - Signed Up
                $.cookie('we-trk-' + wi.getWebinarId(), leadId, {expires: 30, path: '/'});

                // Get thank you page URL from current form
                var currentThankYouUrl = wi.getThankYouPageUrl();

                // Set unique thank you url for lead.
                if (wi.useCustomThankYouUrl !== true) {
                    currentThankYouUrl = initialWebinarignition.addQueryArg('lid', leadId, currentThankYouUrl);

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
                    $(this).removeAttr('data-wi-domain-checked');
                    $(this).removeAttr('data-wi-domain-valid');
                    $(this).removeAttr('data-wi-domain-message');
                    $(this).removeAttr('data-wi-domain-checking');
                    $(this).attr('data-wi-last-email-value', $(this).val());
                    wi.scheduleEmailFieldCheck($(this));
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
                    } else {
                        $wrap.hide();
                        $wrap.find('input[data-wi-pp-required="1"]').prop('required', false).removeAttr('aria-required');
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
                    if (wiType === 'live' || (!$eventContainer.hasClass('fixed-type') && !$eventContainer.hasClass('delayed-type') && wiType !== 'evergreen')) {
                        $.post(wi.ajaxUrl, {
                            action: 'webinarignition_get_tz_time_date',
                            security: security,
                            id: webinarId,
                            userTimezone: userTz
                        }, applyResp);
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

            // Stripe
            if (wi.isPaidWebinar && wi.paymentProvider === 'stripe') {
                $(function() {
                    var $form = jQuery('#stripepayment');
                    wi.setStripeClickEvent($form);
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
						if ($o.length && $o.val() === 'none' && /load/i.test($o.text())) {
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
						if ($o.length && $o.val() === 'none' && /load/i.test($o.text())) {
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
	var playerElement = document.getElementById('wi_ctaVideoPlayer');
if (playerElement) {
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
