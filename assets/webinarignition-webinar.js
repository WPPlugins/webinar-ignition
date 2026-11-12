(function($) {
	$(document).on('ready', function() {
		var nonce = window.WEBINARIGNITION.nonce,
			translations = window.WEBINARIGNITION.translations,
			images = window.WEBINARIGNITION.images,
			webinar_record = window.WEBINARIGNITION.webinar_record,
			webinar = window.WEBINARIGNITION.webinar;

		var log_parent = $("#we_view_log"),
			campaign_id = log_parent.data('campaign-id'),
			webinar_id = log_parent.data('webinar-id');
	
		$("#we_view_log").on("click", ".paginate", function() {
			$.ajax({
				url: ajaxurl,
				type: 'post',
				data: {
					action: "wi_show_logs_get",
					campaign_id:  campaign_id,
					page: $(this).attr("page"),
					security: nonce 
				}
			}).success(function (data) {
				$("#we_view_log").html(data);
			});
		});

		$("#we_view_log").on("click", "button#deleteLogs", function() {

			$("#we_view_log").html('');

			$.ajax({
				url: ajaxurl,
				type: 'post',
				data: {
					action:    "wi_delete_logs",
					campaign_id: campaign_id,
					security: nonce 
				}
			});
		});

		$("a.send_email_test").on("click", function(e) {
			e.preventDefault();
			var thisButton = $(this);

			// Save first so all email settings (header image, signature, colors) are persisted.
			if (typeof window.webinarignition_saveIt === "function") {
				window.webinarignition_saveIt(function () {
					wiSendTestEmail(thisButton);
				},	thisButton);
			} else {
				wiSendTestEmail(thisButton);
			}
		});

		function wiSendTestEmail(btn) {
			var bodyeditorid,
			footereditorid,
			showhideinputid,
			emailfieldid,
			emailsubjectfieldid,
			emailheadingfieldid,
			templates_version,
			use_new_templatefieldid,
			use_new_templatefieldval,
			webinarid,
			emailpreviewfieldid;

			var $bodyContent    = '';
			var $footerContent  = '';

			templates_version   = $( '#templates_version' ).val();

			use_new_templatefieldid        = btn.data('use_new_templatefieldid');
			use_new_templatefieldval       = $( '#' + use_new_templatefieldid ).val();

			emailfieldid        = btn.data('emailfieldid');
			emailfieldval       = $( '#' + emailfieldid ).val();

			emailsubjectfieldid     = btn.data('emailsubjectfieldid');
			emailsubjectval         = $( '#' + emailsubjectfieldid ).val();

			emailheadingfieldid     = btn.data('emailheadingfieldid');
			emailheadingval         = $( '#' + emailheadingfieldid ).val();

			emailpreviewfieldid     = btn.data('emailpreviewfieldid');
			emailpreviewval         = $( '#' + emailpreviewfieldid ).val();

			bodyeditorid    = btn.data('bodyeditorid');
			bodyeditorid    = bodyeditorid.replace("wp-", "");
			bodyeditorid    = bodyeditorid.replace("-wrap", "");

			if ($("#wp-" + bodyeditorid + "-wrap").hasClass("tmce-active")) {

				$bodyContent = tinyMCE.get(bodyeditorid).getContent();

			} else {

				$bodyContent = $("#" + bodyeditorid).val();
			}

			showhideinputid                 =   btn.data('showhideinputid');
			showhideinputElement            =   $( '#' + showhideinputid );
			showLocalFooter                 =   showhideinputElement.val();

			if( showLocalFooter == 'show' ){
				footereditorid = btn.data('footereditorid');
				footereditorid = footereditorid.replace("wp-", "");
				footereditorid = footereditorid.replace("-wrap", "");

				if ( $("#wp-" + footereditorid + "-wrap").hasClass("tmce-active") ) {

					$footerContent = tinyMCE.get(footereditorid).getContent();

				} else {

					$footerContent = $("#" + footereditorid).val();
				}
			}

			var data = {
				action                  : 'webinarignition_send_test_email',
				showLocalFooter         : showLocalFooter,
				security                : nonce,
				bodyContent             : $bodyContent,
				footerContent           : $footerContent,
				email                   : emailfieldval,
				subject                 : emailsubjectval,
				emailheadingval         : emailheadingval,
				emailpreviewval         : emailpreviewval,
				use_new_template        : use_new_templatefieldval,
				webinarid               : webinar_id,
				templates_version       : templates_version
			};

			$.post(ajaxurl, data, function ( response ) {
				var msg = wiGetTestEmailMessage(response);
				alert( msg );
			}).fail(function () {
				alert( (WEBINARIGNITION.translations && WEBINARIGNITION.translations.send_test_email_failed) || 'Could not send test email.' );
			});

		};

		function wiGetTestEmailMessage(response) {
			if (response && typeof response === 'object' && response.message) {
				return response.message;
			}
			try {
				var obj = JSON.parse(response);
				if (obj && obj.message) {
					return obj.message;
				}
			} catch (e) {
				/* ignore */
			}
			return (WEBINARIGNITION.translations && WEBINARIGNITION.translations.send_test_email_failed) || 'Could not send test email.';
		}

		$('#add_support_member, #add_host_member').on('click', function(){

			var thisId       = $(this).attr('id');
			var templateStr;

			if( thisId ==  'add_host_member' ){
				templateStr = '<div class="newMember"> <div class="editSection" style="border-bottom:none;"> <div class="inputTitle"> <div class="inputTitleCopy">'+ translations.member_email +'</div><div class="inputTitleHelp">'+ translations.member_email_help +'</div></div><div class="inputSection"> <input class="inputField elem host_member_email" placeholder="'+ translations.host_email +'" type="email" value="" name="host_member_email_"> </div><br clear="left" > </div><div class="editSection" style="border-bottom:none;"> <div class="inputTitle"> <div class="inputTitleCopy">'+ translations.host_first_name +'</div></div><div class="inputSection"> <input class="inputField elem host_member_first_name" placeholder="'+ translations.member_first_name +'" type="text" value="" name="host_member_first_name_"> </div><br clear="left"> </div><div class="editSection"> <div class="inputTitle"> <div class="inputTitleCopy">'+ translations.host_last_name +'</div></div><div class="inputSection"> <input class="inputField elem host_member_last_name" placeholder="Doe" type="text" value="" name="host_member_last_name_"> </div><br clear="left"> </div><div class="editSection"> <div class="inputTitle"> <div class="inputTitleCopy">'+ translations.send_notifications +'</div></div><div class="inputSection"> <input type="checkbox" name="send_user_notification" id="send_user_notification" value="1" checked="checked"> </div><br clear="left" > </div><div class="editSection"> <div class="deleteMember"> <button type="button" class="btn btn-danger">'+ translations.delete_additional_host +'</button> </div></div></div>';
			} else {
				templateStr  = '<div class="newMember"><div class="editSection" style="border-bottom:none;"><div class="inputTitle"><div class="inputTitleCopy">'+ translations.support_staff_email_label +'</div><div class="inputTitleHelp">'+ translations.support_staff_email_placeholder +'</div></div><div class="inputSection"> <input class="inputField elem member_email" placeholder="'+ translations.member_email_placeholder +'" type="email" name="member_email_"></div><br clear="left" ></div><div class="editSection" style="border-bottom:none;"><div class="inputTitle"><div class="inputTitleCopy">'+ translations.support_staff_first_name +'</div></div><div class="inputSection"> <input class="inputField elem member_first_name" placeholder="'+ translations.member_first_name +'" type="text" name="member_first_name_"></div><br clear="left" ></div><div class="editSection"><div class="inputTitle"><div class="inputTitleCopy">'+ translations.support_staff_last_name +'</div></div><div class="inputSection"> <input class="inputField elem member_last_name" placeholder="'+ translations.member_last_name +'" type="text" name="member_last_name_"></div><br clear="left" ><div class="deleteMember"><button type="button" class="btn btn-danger">'+translations.delete_member+'</button></div></div></div>';
			}

			var memberCount     = ( thisId == 'add_support_member' ) ? $('#support_staff_count').val() : $('#host_member_count').val();
			var newMembercount  = parseInt(memberCount) + 1;

			templateStr = ( thisId == 'add_support_member' ) ? templateStr.replace(/member_email_/g,      'member_email_'+ newMembercount)      : templateStr.replace(/host_member_email_/g,      'host_member_email_'+ newMembercount);
			templateStr = ( thisId == 'add_support_member' ) ? templateStr.replace(/member_first_name_/g, 'member_first_name_'+ newMembercount) : templateStr.replace(/host_member_first_name_/g, 'host_member_first_name_'+ newMembercount);
			templateStr = ( thisId == 'add_support_member' ) ? templateStr.replace(/member_last_name_/g,  'member_last_name_'+ newMembercount)  : templateStr.replace(/host_member_last_name_/g,  'host_member_last_name_'+ newMembercount);

			if( thisId ==  'add_support_member' ){
				$('#support_staff_count').val( newMembercount );
				$( templateStr).insertBefore( "#addMemberButtonContainer" );
			} else {
				$('#host_member_count').val( newMembercount );
				$( templateStr).insertBefore( "#addHostMemberButtonContainer" );
			}

		});

		$(document).on('click', '.deleteMember button, .deleteHostMember button', function(){

			var thisButton      = $(this);
			var memberCount     = thisButton.hasClass('deleteMember') ? $('#support_staff_count').val() : $('#host_member_count').val();
			var newMembercount  = parseInt(memberCount) - 1;

			$(this).parents('.newMember' ).remove();

			if( thisButton.hasClass('deleteMember')  ){
				$('#support_staff_count').val(newMembercount);
			} else {
				$('#host_member_count').val(newMembercount);
			}

			var member_email_fields         = thisButton.hasClass('deleteMember') ? $('.member_email') : $('.host_member_email');
			var member_first_name_fields    = thisButton.hasClass('deleteMember') ? $('.member_first_name') : $('.host_member_first_name');
			var member_last_name_fields     = thisButton.hasClass('deleteMember') ? $('.member_last_name') : $('.host_member_last_name');

			if(member_email_fields.length){
				member_email_fields.each(function( index ) {
					var newNumber   = index + 1;
					var newName     = thisButton.hasClass('deleteMember') ? 'member_email_' + newNumber : 'host_member_email_' + newNumber ;
					$( this ).attr("name", newName );
				});
			}

			if(member_first_name_fields.length){
				member_first_name_fields.each(function( index ) {
					var newNumber   = index + 1;
					var newName     = thisButton.hasClass('deleteMember') ? 'member_first_name_' + newNumber : 'host_member_first_name_' + newNumber ;
					$( this ).attr("name", newName );
				});
			}

			if(member_last_name_fields.length){
				member_last_name_fields.each(function( index ) {
					var newNumber   = index + 1;
					var newName     = thisButton.hasClass('deleteMember') ? 'member_last_name_' + newNumber : 'host_member_last_name_' + newNumber ;
					$( this ).attr("name", newName );
				});
			}

		});
		
		$('#webinarignition_test_sms').on('click', function () {
			var phone_number = $('#webinarignition_test_sms_number').val();
			if (!phone_number) {
				alert(translations.provide_phone_number);
				return;
			}
			$trigger = $(this);
			if ($(this).find('img').length > 0)
				return;
			var backup_html = $trigger.html();
			$trigger.html('<img src="'+images.ajax_loader+'" />');
			$.post(ajaxurl, {
				action: 'webinarignition_test_sms',
				security: nonce,
				campaign_id: campaign_id,
				phone_number: phone_number
			}, function (data) {
				$trigger.html(backup_html);
				if (data && data.status === 1) {
					alert(translations.sms_sent);
				} else {
					alert(translations.error_prefix + data.errors);
				}
			}, 'json');
		});
		
		if (webinar_record && typeof webinar_record.camtype !== 'undefined' && 'new' === webinar_record.camtype) {
			jQuery( 'input[name="date_format_custom_new"], input[name="date_format_custom"]' ).on( 'change', function() {
				if( jQuery(this).val() !== 'custom' ) {
					jQuery( 'input[name="date_format_custom"]' ).val(jQuery(this).val());
					console.log(moment().format(phpToMoment(jQuery(this).val())));
					jQuery('#date_format_preview').text(moment().format(phpToMoment(jQuery(this).val())));
				}
			});

			var custom_value = jQuery(  'input[name="date_format_custom"]').val();
			// jQuery('#date_format_preview').text(moment().format(phpToMoment(custom_value)));
			
				function phpToMoment(str) {
					let replacements = {
						'd': 'DD',
						'D': 'ddd',
						'j': 'D',
						'l': 'dddd',
						'N': 'E',
						'S': 'o',
						'w': 'e',
						'z': 'DDD',
						'W': 'W',
						'F': 'MMMM',
						'm': 'MM',
						'M': 'MMM',
						'n': 'M',
						't': '', // no equivalent
						'L': '', // no equivalent
						'o': 'YYYY',
						'Y': 'YYYY',
						'y': 'YY',
						'a': 'a',
						'A': 'A',
						'B': '', // no equivalent
						'g': 'h',
						'G': 'H',
						'h': 'hh',
						'H': 'HH',
						'i': 'mm',
						's': 'ss',
						'u': 'SSS',
						'e': 'zz', // deprecated since Moment.js 1.6.0
						'I': '', // no equivalent
						'O': '', // no equivalent
						'P': '', // no equivalent
						'T': '', // no equivalent
						'Z': '', // no equivalent
						'c': '', // no equivalent
						'r': '', // no equivalent
						'U': 'X'
					};

					return str.split('').map(chr => chr in replacements ? replacements[chr] : chr).join('');
				}
		} else {
				if (webinar) {
					jQuery('input[name="wi_show_day"]').prop('checked', webinar.wi_show_day).trigger('change');
				}	
		}

		function wiEnsureArFailHelp($card, kind, msg) {
			var $help = $card.find('.wi-ar-fail-help');
			if (!$help.length) {
				$help = $('<div class="wi-ar-fail-help"></div>');
				$card.append($help);
			}
			var html = '';
			if (kind === 'iframe') {
				html = '<strong>What to try next</strong><ol>' +
					'<li>Check Raw HTML. Is the AR URL and method correct?</li>' +
					'<li>Missing hidden fields? Paste your form code again. Honeypot and tags fields are auto-imported.</li>' +
					'<li>Try Server mode. Use the server-side test card instead.</li>' +
					'<li><a href="https://webinarignition.tawk.help/article/mailchimp-integration" target="_blank" rel="noopener">MailChimp integration tutorial</a></li>' +
					'</ol>';
			} else {
				var arUrl = ($('#ar_url').val() || '').toString().trim();
				var arUrlLi = 'Is the AR URL reachable? Check https, domain, and typos.';
				if (/^https?:\/\//i.test(arUrl)) {
					var arUrlEsc = $('<div>').text(arUrl).html();
					arUrlLi = 'Is the AR URL reachable? <a href="' + arUrlEsc + '" target="_blank" rel="noopener">' + arUrlEsc + '</a>: check https, domain, and typos.';
				}
				html = '<strong>What to try next</strong><ol>' +
					'<li>' + arUrlLi + '</li>' +
					'<li>Security or firewall plugin blocking outgoing POST from WordPress?</li>' +
					'<li>Switch Lead Transfer Mode to Iframe as a fallback.</li>' +
					'</ol>';
			}
			if (msg) {
				html += '<p>Response: ' + $('<div>').text(msg).html() + '</p>';
			}
			$help.html(html).stop(true, true).slideDown(180);
			return $help;
		}

		function wiRecommendIframeFallbackTest() {
			var $iframeCard = $('#wi_ar_card_iframe');
			if (!$iframeCard.length) {
				return;
			}
			var iframeStatus = ($('#wi_test_iframe_status').text() || '').toLowerCase();
			if (iframeStatus.indexOf('confirmed') >= 0 && iframeStatus.indexOf('failed') < 0) {
				return;
			}
			var $nudge = $('#wi_ar_iframe_fallback_nudge');
			if ($nudge.length) {
				$nudge.stop(true, true).slideDown(180);
			}
			$iframeCard.addClass('wi-ar-iframe-nudged');
			var iframeTop = $iframeCard.offset().top - 100;
			var viewBottom = $(window).scrollTop() + $(window).height();
			if ($iframeCard.offset().top > viewBottom - 80) {
				$('html, body').stop().animate({ scrollTop: Math.max(0, iframeTop) }, 700, 'swing');
			}
		}

		function wiHideIframeFallbackNudge() {
			$('#wi_ar_iframe_fallback_nudge').stop(true, true).slideUp(120);
			$('#wi_ar_card_iframe').removeClass('wi-ar-iframe-nudged');
		}

		function wiHideArFailHelp($card) {
			$card.find('.wi-ar-fail-help').stop(true, true).slideUp(120);
		}

		function wiArConfirmBtnMeta($b) {
			var wid = parseInt($b.attr('data-webinar-id') || $b.data('webinarId') || 0, 10);
			var nonce = ($b.attr('data-nonce') || $b.data('nonce') || '').toString();
			var result = ($b.attr('data-result') || $b.data('result') || '').toString();
			return { wid: wid, nonce: nonce, result: result };
		}

		function wiArResetConfirmBtns($card) {
			$card.find('.wi-ar-confirm-btn').prop('disabled', false);
		}

		function wiArCloseConfirmRow($card, kind) {
			if ('iframe' === kind) {
				$card.removeClass('iframe-running');
			} else {
				$card.removeClass('server-running');
			}
			wiArResetConfirmBtns($card);
		}

		// A254 — Server-side AR test: direct AJAX, no modal, instant status update.
		$(document).on('click', '#wi_test_ar[data-test-mode="server"]', function (e) {
			e.preventDefault();
			var $btn = $(this);
			var orig = $btn.html();
			$btn.html(translations.saving || 'Saving…').prop('disabled', true);

			webinarignition_saveIt(function () {
				var cfg = window.wiArTestCfg || {};
				if (!cfg.ajaxUrl || !cfg.nonce || !cfg.webinarId) {
					$btn.html(orig).prop('disabled', false);
					$('#wi_test_server_icon').html('<span style="color:#b32d2e; font-size:20px; line-height:1;">\u2717</span>');
					$('#wi_test_server_status').html('<span style="color:#b32d2e;">config missing</span>');
					return;
				}
				var fd = new FormData();
				fd.append('action', 'wi_test_ar_connection');
				fd.append('_wpnonce', cfg.nonce);
				fd.append('webinar_id', cfg.webinarId);
				fetch(cfg.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: fd })
					.then(function (r) { return r.json(); })
					.then(function (res) {
						$btn.html(orig).prop('disabled', false);
						var $card = $('#wi_ar_card_server');
						var data = (res && res.data) ? res.data : {};
						var probeRan = res && res.success;
						wiHideArFailHelp($card);
						if (probeRan && data.needs_confirm) {
							$('#wi_test_server_icon').html('<span style="color:#dba617; font-size:20px; line-height:1;">\u25CB</span>');
							var statusHtml = '<span style="color:#856404;">' + (data.message || 'Probe complete') + '</span>';
							if (data.recommend === 'iframe') {
								statusHtml += ' <strong>(iframe recommended)</strong>';
							}
							if (data.site_pref && data.site_pref.mode && data.esp_host) {
								statusHtml += '<br><span style="color:#666;">This site previously used ' + data.site_pref.mode + ' for ' + data.esp_host + '</span>';
							}
							$('#wi_test_server_status').html(statusHtml);
							$card.data('wiArProbeSnippet', data.body_snippet || '');
							$card.addClass('server-running');
							wiArResetConfirmBtns($card);
						} else if (probeRan && data.ok) {
							$('#wi_test_server_icon').html('<span style="color:#138a36; font-size:20px; line-height:1;">\u2713</span>');
							$('#wi_test_server_status').html('<span style="color:#138a36;">' + (data.message || 'success') + '</span>');
						} else {
							var msg = data.message ? data.message : 'failed';
							$('#wi_test_server_icon').html('<span style="color:#b32d2e; font-size:20px; line-height:1;">\u2717</span>');
							$('#wi_test_server_status').html('<span style="color:#b32d2e;">' + msg + '</span>');
							wiEnsureArFailHelp($card, 'server', data.body_snippet || msg);
						}
					})
					.catch(function () {
						$btn.html(orig).prop('disabled', false);
						$('#wi_test_server_icon').html('<span style="color:#b32d2e; font-size:20px; line-height:1;">\u2717</span>');
						$('#wi_test_server_status').html('<span style="color:#b32d2e;">network error</span>');
						wiEnsureArFailHelp($('#wi_ar_card_server'), 'server', 'network error');
					});
			}, null, function () {
				// Der Server hat diesen Zug abgelehnt (Titel oder Gastgebername waere leer geworden):
				// der Rueckruf oben laeuft dann nicht, also stellt diese Zeile den Knopf zurueck.
				// Sonst bliebe er auf "Saving…" und deaktiviert stehen. Den Grund zeigt das
				// Speichern-Skript am betroffenen Feld.
				$btn.html(orig).prop('disabled', false);
			});
		});

		// A254 — Iframe-mode test: legacy flow. Save webinar, open ?artest=1 in new tab,
		// then show Yes/No confirm row so the admin can record what they saw.
		$(document).on('click', '#wi_test_ar_iframe', function (e) {
			e.preventDefault();
			var $btn = $(this);
			var orig = $btn.html();
			$btn.html(translations.saving || 'Saving…').prop('disabled', true);
			var $card = $btn.closest('.wi-ar-test-card');
			var testUrl = $card.attr('data-test-url') || $card.data('testUrl') || '';

			webinarignition_saveIt(function () {
				$btn.html(orig).prop('disabled', false);
				if (testUrl) { window.open(testUrl, '_blank'); }
				$card.addClass('iframe-running');
				wiArResetConfirmBtns($card);
			}, null, function () {
				// Der Server hat diesen Zug abgelehnt (Titel oder Gastgebername waere leer geworden):
				// der Rueckruf oben laeuft dann nicht, also stellt diese Zeile den Knopf zurueck.
				// Sonst bliebe er auf "Saving…" und deaktiviert stehen. Den Grund zeigt das
				// Speichern-Skript am betroffenen Feld.
				$btn.html(orig).prop('disabled', false);
			});
		});

		// A254/A263 — Iframe confirm Yes/No → persist via wi_save_lead_transfer_mode endpoint.
		$(document).on('click', '.wi-ar-confirm-btn[data-confirm-type="iframe"]', function () {
			var $b = $(this);
			var $card = $b.closest('.wi-ar-test-card');
			var meta = wiArConfirmBtnMeta($b);
			if (!meta.wid || !meta.nonce) return;
			$card.find('.wi-ar-confirm-btn').prop('disabled', true);
			var fd = new FormData();
			fd.append('action', 'wi_save_lead_transfer_mode');
			fd.append('_wpnonce', meta.nonce);
			fd.append('webinar_id', meta.wid);
			fd.append('iframe_test_result', meta.result);
			fetch(ajaxurl, { method: 'POST', credentials: 'same-origin', body: fd })
				.then(function (r) { return r.json(); })
				.then(function (res) {
					if (!res || !res.success) {
						wiArResetConfirmBtns($card);
						return;
					}
					if ('success' === meta.result) {
						wiHideArFailHelp($card);
						wiHideIframeFallbackNudge();
						$('#wi_test_iframe_icon').html('<span style="color:#138a36; font-size:20px; line-height:1;">\u2713</span>');
						$('#wi_test_iframe_status').html('<span style="color:#138a36;">' + ((window.wiUiText && window.wiUiText.arConfirmedNow) || 'Confirmed by you just now') + '</span>');
					} else {
						$('#wi_test_iframe_icon').html('<span style="color:#b32d2e; font-size:20px; line-height:1;">\u2717</span>');
						$('#wi_test_iframe_status').html('<span style="color:#b32d2e;">' + ((window.wiUiText && window.wiUiText.arMarkedFailed) || 'Marked failed by you') + '</span>');
						wiEnsureArFailHelp($card, 'iframe', '');
					}
					wiArCloseConfirmRow($card, 'iframe');
				})
				.catch(function () { wiArResetConfirmBtns($card); });
		});

		// A263 — Server confirm Yes/No → mode + site ESP host memory.
		$(document).on('click', '.wi-ar-confirm-btn[data-confirm-type="server"]', function () {
			var $b = $(this);
			var $card = $b.closest('.wi-ar-test-card');
			var meta = wiArConfirmBtnMeta($b);
			if (!meta.wid || !meta.nonce) return;
			$card.find('.wi-ar-confirm-btn').prop('disabled', true);
			var fd = new FormData();
			fd.append('action', 'wi_save_lead_transfer_mode');
			fd.append('_wpnonce', meta.nonce);
			fd.append('webinar_id', meta.wid);
			fd.append('server_test_result', meta.result);
			fetch(ajaxurl, { method: 'POST', credentials: 'same-origin', body: fd })
				.then(function (r) { return r.json(); })
				.then(function (res) {
					if (!res || !res.success) {
						wiArResetConfirmBtns($card);
						return;
					}
					if ('success' === meta.result) {
						wiHideArFailHelp($card);
						$card.removeData('wiArProbeSnippet');
						$('#wi_test_server_icon').html('<span style="color:#138a36; font-size:20px; line-height:1;">\u2713</span>');
						$('#wi_test_server_status').html('<span style="color:#138a36;">' + ((window.wiUiText && window.wiUiText.arConfirmedServer) || 'Confirmed. Server mode.') + '</span> <span style="color:#1d4f7a;">' + ((window.wiUiText && window.wiUiText.arRecommendedIframe) || 'Recommended: run iframe test as fallback.') + '</span>');
						$('#wi_lead_transfer_mode_select').val('server');
						wiRecommendIframeFallbackTest();
					} else {
						$('#wi_test_server_icon').html('<span style="color:#b32d2e; font-size:20px; line-height:1;">\u2717</span>');
						$('#wi_test_server_status').html('<span style="color:#b32d2e;">' + ((window.wiUiText && window.wiUiText.arUseIframe) || 'Use iframe mode, confirmed by you') + '</span>');
						$('#wi_lead_transfer_mode_select').val('iframe');
						wiEnsureArFailHelp($card, 'server', $card.data('wiArProbeSnippet') || '');
						$card.removeData('wiArProbeSnippet');
					}
					wiArCloseConfirmRow($card, 'server');
				})
				.catch(function () { wiArResetConfirmBtns($card); });
		});
		
		var $thank_you_url = $('input[name="paid_thank_you_url"]'),
			$webinar_url = $('#paid_webinar_url'),
			$webinar_url_prefix = $('#webinar-url-prefix-container').data('url');

		$thank_you_url.add($webinar_url).attr('readonly', 'readonly').on( "click", function () {
			$(this).select();
		});

		$('#paid_code').on('input', function () {
			// Allow only alphanumeric characters
			let cleanValue = $(this).val().replace(/[^a-zA-Z0-9]/g, '');
			$(this).val(cleanValue);
		
			// Update related fields
			$('input[name="paid_thank_you_url"]').val($webinar_url_prefix + '?' + cleanValue);
			$webinar_url.val($webinar_url_prefix + '?live&' + CryptoJS.MD5(cleanValue));
		});

		jQuery(document).on('blur', '#paid_pay_url.inputField.elem.paypal_check', function (e) {
			var isValid = false;

			try {
				let urlString = (new URL($(this).val()));
				isValid = urlString.hostname.split('.').slice(-2).join('.') === 'paypal.com';
				if(!isValid) {
					$(this).val('');
				}
			} catch(err) {
				$(this).val('');
			}
		});

		/**
		 * EndOfSnack
		 * Js wi-102 Copied From wi-frontend-templates-functions.php 
		 * @ByFaheem
		 */

		//webinar-modern.php
		$('#main-content, .webinar_page').addClass('et_smooth_scroll_disabled');


		// document.ready function ends
	});
})(jQuery)