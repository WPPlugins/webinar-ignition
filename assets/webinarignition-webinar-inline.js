var webinar = window.WEBINARIGNITION.webinar;
var $lead_id      = window.WEBINARIGNITION.lead_id;
var lead_info = window.WEBINARIGNITION.lead_info;
var ajaxurl = window.WEBINARIGNITION.ajax_url;
var webinar_page = window.WEBINARIGNITION.webinar_page;
var nonce = window.WEBINARIGNITION.nonce;
var $webinar_type = 'AUTO' === webinar.webinar_date ? 'evergreen' : 'live';
var ip = window.WEBINARIGNITION.ip;
var lid = window.WEBINARIGNITION.lid;
var globalOffset = 0;
var isPreview = new URLSearchParams(window.location.search).has('preview');
	var $is_webinar_page = window.WEBINARIGNITION.is_webinar_page;
	var $is_alt_webinar_page = window.WEBINARIGNITION.is_alt_webinar_page;
	// Live console (?console) is host/admin context — do not run attendee leave tracking there.
	var wiIsLiveConsole = false;
	try {
		wiIsLiveConsole = new URLSearchParams(window.location.search).has('console');
	} catch (e) {
		wiIsLiveConsole = /\b[?&]console(?:=|&|$)/.test(window.location.search);
	}

	jQuery.expr.pseudos.parents = function (a, i, m) {
		return jQuery(a).parents(m[3]).length < 1;
	};

	(function ($) {
		if (
			! wiIsLiveConsole &&
			$.trim(lead_info) !== '' &&
			( $is_webinar_page || $is_alt_webinar_page )
		) {
			var wiLeadCompleteSent = false;
			function wiMaybeMarkLeadComplete() {
				if (wiLeadCompleteSent) {
					return;
				}
				wiLeadCompleteSent = true;
				webinarignition_mark_lead_status('complete');
			}
			window.addEventListener('pagehide', wiMaybeMarkLeadComplete);
			document.addEventListener('visibilitychange', function () {
				if (document.visibilityState === 'hidden') {
					wiMaybeMarkLeadComplete();
				}
			});
		}

		if ( webinar_page === 'webinar' || 'webinar' === webinar_page ) {
			// TRACK +1 VIEW
			if (typeof $.cookie === "function") {
				$getTrackingCookie = $.cookie('we-trk-live-' + webinar.id );

				// if not tracked yet
				if ($getTrackingCookie != "tracked") {
					// No Cookie Set - Track View
					$.cookie('we-trk-live-' + webinar.id, "tracked", {expires: 30});
					// P102: legacy track_view replaced by funnel beacon / live join events.
				}
			}
			// P102: legacy track_view_total no-op (funnel chart owns reach counts).
		}

		// VIDEO FIXES:
		$(".ctaArea").find("embed, object").height(518).width(920);

		var $lead_id               = window.WEBINARIGNITION.lead_id; 
		var $is_auto_login_enabled = window.WEBINARIGNITION.is_auto_login_enabled;
		var $is_user_registered = window.WEBINARIGNITION.is_user_registered;
		
		if ( ( $is_user_registered || ! $is_auto_login_enabled ) && ( $is_webinar_page || $is_alt_webinar_page ) )  {
			// #ATT30: delay attendance until 30s of engaged (visible+focused) watching (filters mail-bots).
			if ( $lead_id ) {
				var wiAttendedTimerDone = false;
				var wiAttendedElapsed = 0;
				var wiAttendedLastTick = null;
				var wiAttendedPausedUntil = 0;
				// Which surface is this? The server trusts it only inside its own clock:
				// live attendance only in the live window, replay only after the live event.
				var wiSurface = 'live';
				try {
					var wiQ = new URLSearchParams(window.location.search);
					if ((wiQ.get('wi_state') || '').toLowerCase() === 'replay' || wiQ.has('replay') || (wiQ.get('watch_type') || '').toLowerCase() === 'replay') {
						wiSurface = 'replay';
					}
				} catch (e) {}

				function wiIsEngaged() {
					return !document.hidden && document.hasFocus();
				}

				function wiAttendedFinish(data) {
					wiAttendedTimerDone = true;
					if (typeof $.cookie === "function") {
						$.cookie('we-trk-' + webinar.id, "tracked", {expires: 30});
					}
					if ( lead_info !== '' && wiSurface !== 'replay' && data && data.attendance_recorded ) {
						webinarignition_mark_lead_status('attending');
					}
				}

				function wiAttendedTick() {
					if (wiAttendedTimerDone) return;
					var now = (window.performance && performance.now) ? performance.now() : Date.now();
					// Waiting for the room to open: do not burn requests on the countdown page.
					if (wiAttendedPausedUntil && now < wiAttendedPausedUntil) {
						wiAttendedLastTick = now;
						return;
					}
					if (wiAttendedLastTick !== null && wiIsEngaged()) {
						var delta = now - wiAttendedLastTick;
						if (delta > 0 && delta < 5000) {
							wiAttendedElapsed += delta;
						}
					}
					wiAttendedLastTick = now;
					if (wiAttendedElapsed >= 30000) {
						wiAttendedElapsed = 0;
						$.post(ajaxurl, {
							action: 'webinarignition_update_view_status',
							security: nonce,
							id: webinar.id,
							lead_id: $lead_id,
							online_secs: 30,
							surface: wiSurface
						}).done(function (resp) {
							var data = resp && resp.data ? resp.data : {};
							if (data.window_state === 'before') {
								// Too early (countdown page): come back when the room opens,
								// the watch timer keeps counting from there.
								wiAttendedPausedUntil = ((window.performance && performance.now) ? performance.now() : Date.now())
									+ (Math.max(30, parseInt(data.starts_in, 10) || 60) * 1000);
								return;
							}
							wiAttendedFinish(data);
						}).fail(function () {
							wiAttendedTimerDone = true;
						});
					}
				}

				wiAttendedLastTick = (window.performance && performance.now) ? performance.now() : Date.now();
				setInterval(wiAttendedTick, 1000);
				document.addEventListener('visibilitychange', function () {
					wiAttendedLastTick = (window.performance && performance.now) ? performance.now() : Date.now();
				});
			}

			if ( 'hide' !== webinar.webinar_qa ) {
				// Get Name / Email
				if ( 'AUTO' === webinar.webinar_date ) {
					var data = {
						action: 'webinarignition_get_qa_name_email2',
						security:nonce, 
						cookie: $lead_id, 
						ip: lid 
					};
				} else {
					var data = {
						action: 'webinarignition_get_qa_name_email',
						security:nonce, 
						cookie: lid, 
						ip: ip 
					};
				}

				let optNameVal = '';
				if( $('#optName').length > 0 ) {
					optNameVal = $('#optName').val();
				}

				let optEmailVal = '';
				if( $('#optEmail').length > 0 ) {
					optEmailVal = $('#optEmail').val();
				}

				let leadIDVal = '';
				if( $('#leadID').length > 0 ) {
					leadIDVal = $('#leadID').val();
				}

				if ('' === optNameVal || '' === optEmailVal || '' === leadIDVal) {
					$.post(ajaxurl, data, function (results) {
						if (results) {
							$qaInfo = results.split("//");

							if ('' === optNameVal.trim()) {
								$("#optName").val($qaInfo[0] !== 'undefined' ? $qaInfo[0] : "");
							}

							if ('' === optEmailVal.trim()) {
								$("#optEmail").val($qaInfo[1]);
							}

							if ('' === leadIDVal.trim()) {
								$("#leadID").val($qaInfo[2]);
							}
							
							// $("#optName").attr("disabled","disabled");
							// $("#optEmail").attr("disabled","disabled");
						}
					});
				}
			}
		}

		if ( webinar.hasOwnProperty( 'webinar_date') && webinar.hasOwnProperty( 'live_stats') ) { 
		}//end if
		function webinarignition_mark_lead_status(status, always_callback) {
			return $.ajax({
				url: ajaxurl,
				method: 'POST',
				dataType: 'JSON',
				async: (/Firefox[\/\s](\d+)/.test(navigator.userAgent) && new Number(RegExp.$1) >= 4) === false,
				data: {
					action: 'webinarignition_lead_mark_' + status,
					nonce: nonce,
					webinar_id: webinar.id, 
					lead_id: $lead_id 
				},
				always: function(xhr, xhr_status, xhr_error) {
					if( always_callback && typeof always_callback === 'function' ) {
						always_callback(xhr, xhr_status, xhr_error);
					}
				}
			});
		}
		
	})(jQuery);
