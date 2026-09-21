
jQuery(document).ready(function ($) {
	var wiConfig = window.WEBINARIGNITION || {};
	if (typeof wiConfig.webinar === "undefined") {
		return;
	}
	var webinar_data = wiConfig.webinar;
	var ajaxurl = wiConfig.ajax_url;
	var security = wiConfig.nonce;
	var webinar_id = typeof webinar_data !== "undefined" && typeof webinar_data.webinar_id !== "undefined" ? webinar_data.webinar_id : 0;
	var input_get = typeof webinar_data !== "undefined" && typeof webinar_data.input_get !== "undefined" ? webinar_data.input_get : '';
	var webinar_date = typeof webinar_data !== "undefined" && typeof webinar_data.webinar_date !== "undefined" ? webinar_data.webinar_date : '';
	var lead_timezone = typeof webinar_data !== "undefined" && typeof webinar_data.lead_timezone !== "undefined" ? webinar_data.lead_timezone : '';
	var webinar_timezone = typeof webinar_data !== "undefined" && typeof webinar_data.webinar_timezone !== "undefined" ? webinar_data.webinar_timezone : '';
	var auto_replay = typeof webinar_data !== "undefined" && typeof webinar_data.auto_replay !== "undefined" ? webinar_data.auto_replay : '';
	var date_picked_and_live = typeof webinar_data !== "undefined" && typeof webinar_data.date_picked_and_live !== "undefined" ? webinar_data.date_picked_and_live : '';
	var replay_cd_date = typeof webinar_data !== "undefined" && typeof webinar_data.replay_cd_date !== "undefined" ? webinar_data.replay_cd_date : '';
	var replay_optional = typeof webinar_data !== "undefined" && typeof webinar_data.replay_optional !== "undefined" ? webinar_data.replay_optional : '';
	var is_multiple_cta_enabled = typeof webinar_data !== "undefined" && typeof webinar_data.webinar_is_multiple_cta_enabled !== "undefined" ? webinar_data.webinar_is_multiple_cta_enabled : false;
	var current_time = wiConfig.current_time;
	var autoTZ   = wiConfig.autoTZ;

	// Replay-expiry countdown removed: the old jquery-countdown block below targeted
	// an element (#cdExpire) no template renders, and the plugin itself is gone.
	// webinarignition_closeWebinar() stays defined below for any surface that calls it.

	var input_cookie = document.cookie;

	if (input_cookie) {
			if (input_cookie['we-trk-replay' + webinar_id]) {
					var getTrackingCookie = input_cookie['we-trk-replay' + webinar_id];

					if (getTrackingCookie != "tracked") {
							jQuery.cookie('we-trk-replay-' + webinar_id, "tracked", {expires: 30});
							var data = {
									action: 'webinarignition_track_view',
									security: security,
									id: webinar_id,
									page: "replay"
							};
							jQuery.post(ajaxurl, data, function (results) {});
					}
			}
	}

	// var data = {
	// 		action: 'webinarignition_track_view_total',
	// 		security: security,
	// 		id: webinar_id,
	// 		page: "replay"
	// };
	// jQuery.post(ajaxurl, data, function (results) {});

	jQuery(".ctaArea").find("embed, object").height(518).width(920);

	jQuery('#askQuestion').on('click', function () {
			function validateEmail(email) {
					var re = /^(([^<>()\[\]\\.,;:\s@"]+(\.[^<>()\[\]\\.,;:\s@"]+)*)|(".+"))@((\[[0-9]{1,3}\.[0-9]{1,3}\.[0-9]{1,3}\.[0-9]{1,3}])|(([a-zA-Z\-0-9]+\.)+[a-zA-Z]{2,}))$/;
					return re.test(email);
			}

			if (!validateEmail($Email)) {
					jQuery('#optEmail').addClass("errorField");
					return false;
			}

			var question = jQuery("#question").val();

			if (question == "") {
					jQuery("#question").addClass("errorField");
			} else {
					jQuery("#question").removeClass("errorField");
					var data = {
							action: 'webinarignition_submit_question',
							security: security,
							id: webinar_id,
							question: "" + question + ""
					};
					jQuery.post(ajaxurl, data, function (results) {
							jQuery("#askQArea").hide();
							jQuery("#askQThankyou").show();

							setTimeout(function () {
									jQuery("#askQArea").show();
									jQuery("#askQThankyou").hide();
									jQuery("#question").val("");
							}, 15000);
					});
			}

			return false;
	});

	function webinarignition_closeWebinar() {
		// hide webinar
		var closeWebinarIntervalID = setInterval(function () {

			// wrap in timeout otherwise audio still plays
			jQuery(".webinarBlock").hide();
			jQuery(".webinarExtraBlock").hide();
			jQuery(".webinarBlockRight").hide();
			if (window.myPlayer) {
				window.myPlayer.dispose();
				clearInterval(closeWebinarIntervalID);
			}

			// Replace any video area here..
			jQuery(".ctaArea").html("closed");

			// show closed area
			jQuery("#closed").show();
		}, 10);

	}
	if (typeof webinar_data !== "undefined" && webinar_data.webinar_date === 'AUTO') {
		var webinar_source_toggle = webinar_data.webinar_source_toggle || '';
		var is_webinar_iframe_source = webinar_data.webinar_iframe_source || false;

		if (typeof webinar_data !== "undefined" && webinar_data.auto_action === 'time' && is_webinar_iframe_source === 'iframe') {
				var delay = 10;

				if (webinar_data.auto_action_time) {
						var auto_action_time_array = webinar_data.auto_action_time.split(':');
						delay += (parseInt(auto_action_time_array[0], 10) || 0) * 60000;
						delay += (parseInt(auto_action_time_array[1], 10) || 0) * 1000;
				}

				var start_delay = delay;

				if (webinar_data.auto_action_time_end) {
						var auto_action_time_end_array = webinar_data.auto_action_time_end.split(':');
						delay = 0;
						delay += (parseInt(auto_action_time_end_array[0], 10) || 0) * 60000;
						delay += (parseInt(auto_action_time_end_array[1], 10) || 0) * 1000;
				}

				var end_delay = delay;

				setTimeout(timedAction, start_delay);

				if (end_delay > start_delay) {
						setTimeout(timedEndAction, end_delay);
				}

				if (is_multiple_cta_enabled) {
						var additional_autoactions = webinar_data.additional_autoactions || [];

						additional_autoactions.forEach(function(additional_autoaction, index) {
								if (additional_autoaction.auto_action_time) {
										var auto_action_time_array = additional_autoaction.auto_action_time.split(':');
										var delay = 10;
										delay += (parseInt(auto_action_time_array[0], 10) || 0) * 60000;
										delay += (parseInt(auto_action_time_array[1], 10) || 0) * 1000;

										var start_delay = delay;

										if (additional_autoaction.auto_action_time_end) {
												var auto_action_time_end_array = additional_autoaction.auto_action_time_end.split(':');
												delay = 0;
												delay += (parseInt(auto_action_time_end_array[0], 10) || 0) * 60000;
												delay += (parseInt(auto_action_time_end_array[1], 10) || 0) * 1000;
										}

										var end_delay = delay;

										setTimeout(function() {
												var orderBTN = $("#orderBTN");
												orderBTN.hide();
												var orderBTNCopyHtml = $('#orderBTNCopy_' + index).html();
												var orderBTNAreaHtml = $('#orderBTNArea_' + index).html();

												setTimeout(function() {
														$('#orderBTNCopy').html(orderBTNCopyHtml);
														$('#orderBTNArea').html(orderBTNAreaHtml);
														var pre_hurrytimer = $('#orderBTNCopy').find('.pre-hurrytimer-campaign');

														if (pre_hurrytimer.length) {
																pre_hurrytimer.each(function() {
																		$(this).addClass('hurrytimer-campaign');
																});
														}

														orderBTN.show();
														orderBTN.data('cta-index', 'additional-' + index);
												}, 1000);
										}, start_delay);

										if (end_delay > start_delay) {
												setTimeout(function() {
														var orderBTN = $("#orderBTN");
														var ctaIndex = orderBTN.data('cta-index');

														if ('additional-' + index === ctaIndex) {
																orderBTN.hide();
														}
												}, end_delay);
										}
								}
						});
				}

				function timedAction() {
						var orderBTN = $("#orderBTN");
						orderBTN.show();

						var pre_hurrytimer = $('#orderBTNCopy').find('.pre-hurrytimer-campaign');

						if (pre_hurrytimer.length) {
								pre_hurrytimer.each(function() {
										$(this).addClass('hurrytimer-campaign');
								});
						}

						orderBTN.data('cta-index', 'default');
				}

				function timedEndAction() {
						var orderBTN = $("#orderBTN");
						var ctaIndex = orderBTN.data('cta-index');

						if ('default' === ctaIndex) {
								orderBTN.hide();
						}
				}
		}
	} else {
		// Only For Live Webinars
		if (typeof webinar_data !== "undefined" && webinar_data.replay_order_time === '') {
				// NO TIME SET - SHOW BUTTON
				$("#orderBTN").show();
				$('.webinarVideoCTA').addClass('webinarVideoCTAActive');
		} else {
				// TIME IS SET
				setTimeout(timedAction, (typeof webinar_data !== "undefined" && webinar_data.replay_order_time !== '') ? webinar_data.replay_order_time * 1000 : 50 );

				function timedAction() {
						$("#orderBTN").show();
						$('.webinarVideoCTA').addClass('webinarVideoCTAActive');
				}
		}
	}

	var is_auto_login_enabled = typeof twebinar_data !== "undefined" && twebinar_data.is_auto_login_enabled;

	if ((is_auto_login_enabled && typeof webinar_data !== "undefined" && webinar_data.is_user_logged_in || !is_auto_login_enabled) && typeof typwebinar_data !== "undefined" && typwebinar_data.webinarignition_page !== 'preview-replay') {
		// Track Event Attending
		var checkCookie = $.cookie('we-trk-' + webinar_data.webinar_id);

		// Post & Track
		if (typeof tywebinar_data !== "undefined" && tywebinar_data.input_get?.lid) {
				$.post(webinar_data.ajax_url, {
						action: 'webinarignition_update_view_status',
						security: webinar_data.security,
						id: webinar_data.webinar_id,
						lead_id: webinar_data.input_get?.lid
				});
		}
	}

});
