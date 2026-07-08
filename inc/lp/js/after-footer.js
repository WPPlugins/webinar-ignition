(function($) {

})(jQuery);
jQuery.expr.pseudos.parents = function (a, i, m) {
	return jQuery(a).parents(m[3]).length < 1;
};
document.addEventListener('DOMContentLoaded', function() {
    // Check if #vidBox contains an iframe
    const videoIframe = document.querySelector('#vidBox iframe');
    if (videoIframe) {
      // Set width to 100% directly on the style attribute
      videoIframe.style.setProperty('width', '100%', 'important');
    }
  });
(function ($) {
	// AJAX FOR WP
	var ajaxurl = webinarData.ajaxurl;

	// TRACK +1 VIEW
	var $getTrackingCookie = $.cookie(webinarData.trackingCookie);

	if ($getTrackingCookie != "tracked") {
			// No Cookie Set - Track View
			// $.cookie(webinarData.trackingCookie, "tracked", { expires: 30 });
			// var data = { 
            //     action: 'webinarignition_track_view', 
            //     security: webinarData.nonce, 
            //     id: webinarData.webinarId, 
            //     page: "ty" };
			// $.post(ajaxurl, data, function (results) { });
	}
	// Track +1 Total
	// var data = { action: 'webinarignition_track_view_total', security: webinarData.nonce, id: webinarData.webinarId, page: "ty" };
	// $.post(ajaxurl, data);

	// VIDEO FIXES:
	var wi_video_fix_w, wi_video_fix_h;
	if ($(window).width() < 825) {
			wi_video_fix_w = 290;
			wi_video_fix_h = 218;
	} else if ($(window).width() < 480) {
			//mobile size
			wi_video_fix_w = 278;
			wi_video_fix_h = 209;
	} else {
			wi_video_fix_w = 410;
			wi_video_fix_h = 231;
	}
	$('.ctaArea').find("embed, object").height(wi_video_fix_h).width(wi_video_fix_w);

	var exYear = webinarData.exYear;
	var exMonth = webinarData.exMonth;
	var exDay = webinarData.exDay;
	var exHr = webinarData.exHr;
	var exMin = webinarData.exMin;
	var exSec = '0';
	var tzOffset = webinarData.tzOffset;
    if(window.WEBINARIGNITION){
        if ( window.WEBINARIGNITION.current_webinar_page === 'thank_you' || window.WEBINARIGNITION.current_webinar_page === 'countdown' ) {
            // Thank-you: expanded countdown (D/H/M/S blocks). Compact "3 01:56:30" is one long line; TY pages
            // may use theme templates without .wi-ty-gb__shell / wi-ty-gb-page (e.g. page-webinar-registration).
            var isThankYouCd = window.WEBINARIGNITION.current_webinar_page === 'thank_you';
            var WI_TY_CD_STORAGE_KEY = 'wi_ty_cd_v1';
            var $tyCdRoot = $('.tyCountdown[data-wi-ty-server-unix]').first();
            if (isThankYouCd && window.sessionStorage && typeof window.JSON !== 'undefined') {
                try {
                    var rawTyCd = sessionStorage.getItem(WI_TY_CD_STORAGE_KEY);
                    var trDomTy = parseInt(String($tyCdRoot.attr('data-wi-ty-target-unix') || ''), 10);
                    if (rawTyCd && !isNaN(trDomTy) && trDomTy > 0) {
                        var prevTyCd = JSON.parse(rawTyCd);
                        var widTyCd = String(webinarData.webinarId || webinarData.webinar_id || '');
                        var lidTyCd = String(webinarData.leadId || webinarData.lead_id || '');
                        if (String(prevTyCd.w) !== widTyCd || String(prevTyCd.l) !== lidTyCd || parseInt(String(prevTyCd.t), 10) !== trDomTy) {
                            sessionStorage.removeItem(WI_TY_CD_STORAGE_KEY);
                        }
                    }
                } catch (eTyCd0) {
                    try { sessionStorage.removeItem(WI_TY_CD_STORAGE_KEY); } catch (eTyCd0b) {}
                }
            }
            // Calendar mode for thank-you countdown: WP localizes camelCase webinarDate (legacy webinar_date).
            var wiTyCalendarDateRaw = String((webinarData && (webinarData.webinarDate || webinarData.webinar_date)) || '');
            var wiTyIsEvergreenCalendar = wiTyCalendarDateRaw === 'AUTO';
            // Master Switch "Live" before scheduled start: only for non-evergreen calendars (do not rely on isAuto; TY localize may omit it).
            var masterLiveEarly = webinarData
                && String(webinarData.webinarSwitch || '') === 'live'
                && !wiTyIsEvergreenCalendar;
            var isPreviewTy = window.location.search.indexOf('preview=true') !== -1
                || webinarData.is_preview === true || webinarData.is_preview === 1 || webinarData.is_preview === '1';
            if (isPreviewTy && $('#webinarBTNNN').length) {
                // Evergreen TY preview: keep the fast "join" preview (no real per-lead slot).
                // LIVE TY preview: show the real countdown when Tab1 has a fixed start (clear date/time in webinarData).
                if (wiTyIsEvergreenCalendar) {
                    var $previewJoinBtn = webinarignition_reveal_live_join_button(true);
                    try {
                        var previewJoinUrl = new URL($previewJoinBtn.attr('href'), window.location.origin);
                        previewJoinUrl.searchParams.set('preview', 'true');
                        $previewJoinBtn.attr('href', previewJoinUrl.toString());
                    } catch (e) {}
                } else {
                    try {
                        var $liveTyPreviewBtn = $('#webinarBTNNN');
                        if ($liveTyPreviewBtn.length) {
                            var liveTyPreviewUrl = new URL($liveTyPreviewBtn.attr('href'), window.location.origin);
                            liveTyPreviewUrl.searchParams.set('preview', 'true');
                            $liveTyPreviewBtn.attr('href', liveTyPreviewUrl.toString());
                        }
                    } catch (e) {}
                }
            }
            var wiInstantRedirectMeta = window.wiTyInstantRedirect || null;
            var wiTyIsInstantLead = webinarData && (webinarData.isInstantLead === true || webinarData.isInstantLead === 1 || webinarData.isInstantLead === '1');
            if (!wiTyIsInstantLead && wiInstantRedirectMeta && (wiInstantRedirectMeta.isInstantLead === true || wiInstantRedirectMeta.isInstantLead === 1 || wiInstantRedirectMeta.isInstantLead === '1')) {
                wiTyIsInstantLead = true;
            }
            if (isThankYouCd && wiTyIsInstantLead && !isPreviewTy) {
                var wiInstantJoinUrl = (wiInstantRedirectMeta && wiInstantRedirectMeta.liveUrl) || (webinarData && webinarData.liveUrl) || (webinarData && webinarData.masterSwitchUrls && webinarData.masterSwitchUrls.live) || ($('#webinarBTNNN').length ? $('#webinarBTNNN').attr('href') : '');
                var wiInstantOnLiveRoom = /[?&]live=1(?:&|$)/i.test(window.location.search)
                    && /[?&]webinar=1(?:&|$)/i.test(window.location.search);
                if (wiInstantJoinUrl && !wiInstantOnLiveRoom) {
                    setTimeout(function () {
                        window.location.replace(wiInstantJoinUrl);
                    }, 1500);
                }
            }
            if (masterLiveEarly && !isPreviewTy) {
                wiTyApplyMasterSwitchLive();
                if (typeof window.wiTyMasterSwitchNavigateFallback === 'undefined') {
                    window.wiTyMasterSwitchNavigateFallback = setTimeout(function () {
                        if (String((window.webinarData && window.webinarData.webinarSwitch) || '').toLowerCase() !== 'live') {
                            return;
                        }
                        var wiTyFbPreview = window.location.search.indexOf('preview=true') !== -1
                            || (window.webinarData && (window.webinarData.is_preview === true || window.webinarData.is_preview === 1 || window.webinarData.is_preview === '1'));
                        if (wiTyFbPreview) {
                            return;
                        }
                        var urls = (window.webinarData && window.webinarData.masterSwitchUrls) || {};
                        var target = urls.live || '';
                        if (target && window.location.href.replace(/\/$/, '') !== target.replace(/\/$/, '')) {
                            window.location.href = target;
                        }
                    }, 3500);
                }
            } else {
            var wiTyServerUnix = 0;
            var wiTyTargetUnix = 0;
            if ($tyCdRoot.length) {
                wiTyServerUnix = parseInt(String($tyCdRoot.attr('data-wi-ty-server-unix') || ''), 10);
                wiTyTargetUnix = parseInt(String($tyCdRoot.attr('data-wi-ty-target-unix') || ''), 10);
            }
            // Thank-you: use PHP anchor unix (WiEventSchedule::ty_countdown_anchor_unix) so every client
            // counts down to the same instant; UTCDate+tzOffset can differ from IANA rules (DST).
            var wiTyUseAnchorUntil = isThankYouCd && !isNaN(wiTyTargetUnix) && wiTyTargetUnix > 0;
            var cdOpts = {
                until: wiTyUseAnchorUntil
                    ? new Date(wiTyTargetUnix * 1000)
                    : $.wi_countdown.UTCDate(tzOffset, exYear, exMonth, exDay, exHr, exMin, exSec),
                wiUntilUtcEpoch: wiTyUseAnchorUntil,
                onExpiry: webinarignition_expired_cd,
                alwaysExpire: true,
                format: 'dHMS',
                compact: !isThankYouCd
            };
            if (isThankYouCd) {
                if (webinarData.labels && webinarData.labels.length) {
                    cdOpts.labels = webinarData.labels;
                }
                if (webinarData.labels1 && webinarData.labels1.length) {
                    cdOpts.labels1 = webinarData.labels1;
                }
            } else {
                cdOpts.compactLabels = ['', '', '', ''];
            }
            if (!isNaN(wiTyServerUnix) && wiTyServerUnix > 0) {
                cdOpts.serverSync = function () {
                    return new Date(wiTyServerUnix * 1000);
                };
            }
            var exY = parseInt(String(exYear), 10);
                var wiTyCdLooksValid = !(isNaN(exY) || exY < 1970 || exY > 2100);
                if (!(isThankYouCd && !wiTyCdLooksValid) && $('#defaultCountdown').length) {
                    $('#defaultCountdown').wi_countdown(cdOpts);
                    if (isThankYouCd && window.sessionStorage && typeof window.JSON !== 'undefined' && $tyCdRoot.length) {
                        try {
                            var trSt = parseInt(String($tyCdRoot.attr('data-wi-ty-target-unix') || ''), 10);
                            var srvSt = parseInt(String($tyCdRoot.attr('data-wi-ty-server-unix') || ''), 10);
                            if (!isNaN(trSt) && trSt > 0) {
                                sessionStorage.setItem(WI_TY_CD_STORAGE_KEY, JSON.stringify({
                                    w: String(webinarData.webinarId || webinarData.webinar_id || ''),
                                    l: String(webinarData.leadId || webinarData.lead_id || ''),
                                    t: trSt,
                                    s: (!isNaN(srvSt) && srvSt > 0) ? srvSt : 0
                                }));
                            }
                        } catch (eTyCd3) {}
                    }
                }
            }
        }
    }

	function webinarignition_reveal_live_join_button(skipStatusUpdate) {
			var $panel = $("#wiTyCountdownPanel");
			if ($panel.length) {
				$panel.hide();
			}
			$("#defaultCountdown").hide();
			var $btn = $("#webinarBTNNN");
			if (!$btn.length) {
				return $btn;
			}
			$btn.text(webinarData.webinarInProgress);
			$btn.removeClass("disabled alert wi-ty-live-join-hidden").addClass("success");
			$btn.css("pointer-events", "auto");
			var alreadyLive = webinarData && String(webinarData.webinarSwitch || '') === 'live';
			if (!skipStatusUpdate && !alreadyLive) {
				$.post(
					ajaxurl,
					{
						action          :   'webinarignition_update_admin_webinar_status',
						webinarId       :   webinarData.webinarId,
						security        :   webinarData.nonce,
						webinar_switch  :   'live'
					}
				);
			}
			return $btn;
	}


	function wiTyAutoOpenEnabled() {
		var v = webinarData && webinarData.autoOpen;
		return v === true || v === 1 || v === '1';
	}

	function wiMsLiveDeepLinkActive() {
		return /[?&]live(?:=1)?(?:&|$)/i.test(window.location.search)
			&& /[?&]webinar(?:=1)?(?:&|$)/i.test(window.location.search);
		}

		function wiMsForceLiveRoomReload() {
			try {
				var u = new URL(window.location.href);
				if (!u.searchParams.has('live')) {
					u.searchParams.set('live', '1');
				}
				if (!u.searchParams.has('webinar')) {
					u.searchParams.set('webinar', '1');
				}
				if (!u.searchParams.has('watch_type')) {
					u.searchParams.set('watch_type', 'live');
				}
				u.searchParams.set('wi_ms', String(Date.now()));
				window.location.replace(u.toString());
			} catch (eMsReload) {
				window.location.reload();
			}
		}
		window.wiMsForceLiveRoomReload = wiMsForceLiveRoomReload;

		function wiTyNormalizeUrlForCompare(url) {
		try {
			var u = new URL(String(url || ''), window.location.origin);
			return (u.origin + u.pathname + u.search).replace(/\/$/, '');
		} catch (eTyNorm) {
			return String(url || '').replace(/\/$/, '');
		}
	}

	function wiTyApplyMasterSwitchLive() {
		var onTySurface = /[?&](?:thankyou|confirmed)(?:&|$)/i.test(window.location.search);
		var isPreviewTy = window.location.search.indexOf('preview=true') !== -1
			|| webinarData.is_preview === true || webinarData.is_preview === 1 || webinarData.is_preview === '1';
		if (onTySurface && isPreviewTy) {
			$('#wiTyCountdownPanel, #defaultCountdown, .tyCountdown').hide();
			$('.wi-ty-host-waiting').removeClass('wi-ty-host-waiting disabled').css('pointer-events', '');
			if ($('#webinarBTNNN').length) {
				webinarignition_reveal_live_join_button(true);
			}
			return false;
		}
		var urls = (webinarData && webinarData.masterSwitchUrls) || {};
		var target = (webinarData && webinarData.liveUrl) || urls.live || ($('#webinarBTNNN').length ? $('#webinarBTNNN').attr('href') : '');
		if (!target) {
			if (onTySurface) {
				$('#wiTyCountdownPanel, #defaultCountdown, .tyCountdown').hide();
				$('.wi-ty-host-waiting').removeClass('wi-ty-host-waiting disabled').css('pointer-events', '');
				if ($('#webinarBTNNN').length) {
					webinarignition_reveal_live_join_button(true);
				}
			}
			return false;
		}
		var currentNorm = wiTyNormalizeUrlForCompare(window.location.href);
		var targetNorm = wiTyNormalizeUrlForCompare(target);
		if (targetNorm !== currentNorm) {
			window.location.href = target;
			return true;
		}
		if (wiMsLiveDeepLinkActive()) {
			if (/[?&]wi_ms=/.test(window.location.search) || sessionStorage.getItem('wiMsLiveRoomReloadDone') === '1') {
				$('#wiTyCountdownPanel, #defaultCountdown, .tyCountdown').hide();
				$('.wi-ty-host-waiting').removeClass('wi-ty-host-waiting disabled').css('pointer-events', '');
				if ($('#webinarBTNNN').length) {
					webinarignition_reveal_live_join_button(true);
				}
				return true;
			}
			sessionStorage.setItem('wiMsLiveRoomReloadDone', '1');
			wiMsForceLiveRoomReload();
			return true;
		}
		$('#wiTyCountdownPanel, #defaultCountdown, .tyCountdown').hide();
		$('.wi-ty-host-waiting').removeClass('wi-ty-host-waiting disabled').css('pointer-events', '');
		if ($('#webinarBTNNN').length) {
			webinarignition_reveal_live_join_button(true);
		}
		return true;
	}

	var wiTyHostWaitPollTimer = null;
	function wiTyPollMasterSwitchWhileWaiting() {
		var ajaxurl = (webinarData && webinarData.ajaxurl) || (webinarData && webinarData.admin_ajax_url);
		var security = (webinarData && (webinarData.nonce || webinarData.security)) || '';
		var wid = (webinarData && (webinarData.webinarId || webinarData.webinar_id)) || '';
		if (!ajaxurl || !security || !wid) {
			return;
		}
		$.post(ajaxurl, {
			action: 'webinarignition_get_master_switch_status',
			security: security,
			id: wid
		}, function (results) {
			var status = String((results && results.webinar_switch_status) || '').toLowerCase();
			if (status === 'live') {
				if (wiTyHostWaitPollTimer) {
					clearInterval(wiTyHostWaitPollTimer);
					wiTyHostWaitPollTimer = null;
				}
				if (wiTyAutoOpenEnabled()) {
					wiTyApplyMasterSwitchLive();
				} else if ($('#webinarBTNNN').length) {
					webinarignition_reveal_live_join_button(true);
				}
			}
		});
	}
	function wiTyStartHostWaitPoll() {
		if (wiTyHostWaitPollTimer) {
			return;
		}
		wiTyPollMasterSwitchWhileWaiting();
		wiTyHostWaitPollTimer = setInterval(wiTyPollMasterSwitchWhileWaiting, 5000);
	}
	window.wiTyStartHostWaitPoll = wiTyStartHostWaitPoll;

	function webinarignition_expired_cd() {
			var phase = String((webinarData && webinarData.gracePhase) || 'after');
			var autoOpen = wiTyAutoOpenEnabled();
			var sw = String((webinarData && webinarData.webinarSwitch) || '');
			var waitText = (webinarData && webinarData.wiTyWaitHostText) || 'Wait until the host open the webinar.';
			var $btn = $('#webinarBTNNN');

			function wiTyShowHostWaiting() {
				$('#wiTyCountdownPanel, #defaultCountdown, .tyCountdown .wi-ty-countdown-headline').hide();
				$('#defaultCountdown').empty();
				if ($btn.length) {
					$btn.text(waitText);
					$btn.addClass('wi-ty-host-waiting disabled').removeClass('success wi-ty-live-join-hidden');
					$btn.css('pointer-events', 'none');
				}
				wiTyStartHostWaitPoll();
			}

			var wiTyIsEvergreen = String((webinarData && (webinarData.webinarType || webinarData.webinar_type)) || '').toLowerCase() === 'evergreen'
				|| String((webinarData && (webinarData.webinarDate || webinarData.webinar_date)) || '') === 'AUTO';
			var wiTyScheduleType = String((webinarData && webinarData.scheduleType) || '');
			if (wiTyIsEvergreen) {
				if (wiTyScheduleType === 'fixed' || wiTyScheduleType === 'delayed') {
					if (phase === 'before') {
						return;
					}
				}
				if ($btn.length) {
					webinarignition_reveal_live_join_button(true);
				}
				if (window.location.search.indexOf('preview=true') === -1 && autoOpen) {
					var evergreenJoinUrl = $btn.length ? $btn.attr('href') : '';
					if (evergreenJoinUrl) {
						setTimeout(function () {
							window.location.href = evergreenJoinUrl;
						}, 3000);
					}
				}
				return;
			}

			if (sw === 'live') {
				if (window.location.search.indexOf('preview=true') === -1) {
					wiTyApplyMasterSwitchLive();
				} else if ($btn.length) {
					webinarignition_reveal_live_join_button(true);
				}
				return;
			}

			if (phase === 'grace' && autoOpen) {
				wiTyShowHostWaiting();
				return;
			}

			// Post-start / manual open: wait for master switch (poll + Node), not a dead 00:00:00 state.
			wiTyShowHostWaiting();
	}

	// Save Phone && Reveal Text
	$('#storePhone').on('click', function () {
			// Lead ID
			var $ID = $("#leadID").val();
			// Phone Number
			var $PHONE = $("#optPhone").val();

			// Post & Save & Reveal
			var data;
			if (webinarData.isAuto) {
					data = {
							action: 'webinarignition_store_phone_auto',
							security: webinarData.nonce,
							id: webinarData.leadId,
							phone: "" + $PHONE + ""
					};
			} else {
					data = { action: 'webinarignition_store_phone', security: webinarData.nonce, id: webinarData.leadId, phone: "" + $PHONE + "" };
			}
			$.post(ajaxurl, data, function (results) {
					$("#phonePre").hide();
					$("#phoneReveal").show();
			});

			return false;
	});
})(jQuery);

(function ($) {
    var auto_video_length = webinarData.auto_video_length;
    var globalOffset;
    if(webinarData.globalOffset){
        var globalOffset = webinarData.globalOffset;
    }
    else{
        globalOffset = 0;
    }
    
    var ajaxurl = webinarData.ajaxurl;
    var webinar_type = webinarData.webinar_type || webinarData.webinarType;
    var lead_id = webinarData.lead_id || webinarData.leadId;
    var webinar_id = webinarData.webinar_id || webinarData.webinarId;
    var additional_autoactions = webinarData.additionalAutoactions;
    var security = webinarData.nonce;
    var trackingTags = webinarData.trackingTags;

    $(document.body).on('wi_player_play', function(e) {
        if (additional_autoactions && additional_autoactions.length) {
            scheduleAdditionalAutoactions();
        }
        // 100ms Prebuilt: #vidOvl is a full-height overlay (legacy Video.js gate). Showing it over
        // #wi-hms-root blocks pointer delivery to the cross-origin HMS iframe. CTA/sidebar Video.js can
        // emit wi_player_play for logged-in hosts earlier than typical participants.
        if (document.querySelector('#vidBox.wi-100ms-vidbox') || document.getElementById('wi-hms-root')) {
            return;
        }
        // #vidOvl is for embedded YouTube/iframe live only — not Video.js evergreen rooms.
        if (typeof shouldUseVideojs === 'function' && webinarData.webinar && shouldUseVideojs(webinarData.webinar)) {
            return;
        }
        var wiOverlayBlocked = webinarData.webinar && webinarData.webinar.webinar_live_overlay &&
            (webinarData.webinar.webinar_live_overlay === '1' || webinarData.webinar.webinar_live_overlay === 1 || webinarData.webinar.webinar_live_overlay === true);
        if (!wiOverlayBlocked) {
            return;
        }
        if (!$('#vidOvl').length) {
            return;
        }
        $('#vidOvl').show();
        if ( webinarData.webinar && webinarData.webinar.auto_action && webinarData.webinar.auto_action !== 'time' ) {
            setTimeout(function() {
                $('#wi-cta-default-overlay').css('visibility','visible'); //Show first CTA if defined
                $('#wi-cta-default-overlay').show();
            }, 5);
        }
    });

    if ('evergreen' === webinarData.webinarType) { 
        if (webinarData.webinar && webinarData.webinar.auto_action === "time" && 
            ( ( webinarData.webinar.webinar_iframe_source ) || ( webinarData.webinar.auto_video_url ) ) 
           ) {
            if ( ! shouldUseVideojs( webinarData.webinar ) ) { 
                if (
                    (additional_autoactions && additional_autoactions.length)
                ) {
                    scheduleAdditionalAutoactions();
                }
            }
        }
    }

    $(document).ready(function() {
        if (trackingTags && trackingTags.length) {
            $('head').append('<div id="tracking_pixel_holder"></div>');
            trackingTags.forEach(function(item, index) {
                var timeout = item.timeout;
                var time = item.time;
                var name = item.name;
                var slug = item.slug;
                var pixel = item.pixel;

                if (timeout > globalOffset) {
                    setTimeout(function() {
                        $('#tracking_pixel_holder').empty();
                        if (pixel) {
                            var pixel_html = $(pixel);
                            $('#tracking_pixel_holder').html(pixel_html);
                        }

                        var data = {
                            action: 'webinarignition_tracking_tags',
                            time,
                            name,
                            slug,
                            lead_id,
                            webinar_type,
                            webinar_id,
                            security,
                        };
                        $.post(ajaxurl, data, function(results) {});
                    }, timeout);
                }
            });
        }
    });

    var wiAdditionalAutoactionsScheduled = false;

    function wiTriggerAutoactionTimeupdate(currentTime, isPaused, videoDuration) {
        $.each(additional_autoactions, function(index, autoaction) {
            $(document.body).trigger('wi_video_timeupdate', [{
                'index': autoaction.index,
                'start': autoaction.start_delay,
                'end': autoaction.end_delay
            }, currentTime, isPaused, videoDuration]);
        });
    }

    function scheduleAdditionalAutoactions() {
        if (!additional_autoactions || !additional_autoactions.length) {
            return;
        }
        if (wiAdditionalAutoactionsScheduled) {
            return;
        }

        var myPlayer = null;
        var usesVideojs = false;
        var wiPlayer = $('#autoReplay').find('video').get(0);
        var wiVideoInterval = [];
        var endDelays = [];

        $.each(additional_autoactions, function(index, autoaction) {
            if (autoaction.is_videojs) {
                usesVideojs = true;
            }
        });

        if (usesVideojs && typeof videojs !== 'undefined') {
            try {
                myPlayer = videojs('autoReplay');
            } catch (e) {
                myPlayer = null;
            }
        }

        if (myPlayer) {
            wiAdditionalAutoactionsScheduled = true;
            myPlayer.on('timeupdate', function() {
                wiTriggerAutoactionTimeupdate(
                    myPlayer.currentTime(),
                    (myPlayer.paused() === true && myPlayer.ended() === false),
                    myPlayer.duration()
                );
            });
            myPlayer.on('play', function() {
                if (myPlayer.currentTime() === 0) {
                    $(document.body).trigger('wi_video_replay');
                }
            });
            myPlayer.on('ended', function() {
                $(document.body).trigger('wi_video_ended');
            });
            return;
        }

        if (wiPlayer) {
            wiAdditionalAutoactionsScheduled = true;
            wiPlayer.ontimeupdate = function() {
                wiTriggerAutoactionTimeupdate(
                    wiPlayer.currentTime,
                    (wiPlayer.paused === true && wiPlayer.ended === false),
                    wiPlayer.duration
                );
            };
            wiPlayer.onended = function() {
                $(document.body).trigger('wi_video_ended');
            };
            return;
        }

        wiAdditionalAutoactionsScheduled = true;
        var wiIntervalTime = 1;
        $.each(additional_autoactions, function(index, autoaction) {
            endDelays[autoaction.index] = autoaction.end_delay;
        });
        setTimeout(function() {
            wiVideoInterval.push(setInterval(function() {
                wiIntervalTime = (wiIntervalTime + 1);
                wiTriggerAutoactionTimeupdate(wiIntervalTime, false, (auto_video_length * 60));
            }, 1000));
        }, 5000);

        var stopTimer = (auto_video_length * 60) * 1000;
        if (endDelays.length > 0) {
            endDelays.sort(function(a, b) {
                return a - b;
            });
            stopTimer = endDelays[endDelays.length - 1];
        }
        stopTimer = (stopTimer + 5000);
        setTimeout(function() {
            if (wiVideoInterval.length > 0) {
                $.each(wiVideoInterval, function(index, interval) {
                    clearInterval(interval);
                });
                $(document.body).trigger('wi_video_ended');
            }
        }, stopTimer);
    }

    function shouldUseVideojs(results) {
        // don't use Videojs if it is a live webinar
        if (!results.webinar_date || results.webinar_date !== 'AUTO') {
            return false;
        }
    
        // don't use Videojs if iframe (3rd party e.g Youtube) is used
        if (!results.webinar_source_toggle || results.webinar_source_toggle === 'iframe') {
            return false;
        }
    
        return true;
    }

})(jQuery);

/**
 * Live / replay webinar room: block browser context menu on the page shell.
 * Keeps context menu on inputs / textareas / selects / contenteditable (Q&A, chat, etc.).
 */
(function () {
    function wiInitWebinarRoomContextMenuBlock() {
        var root = document.getElementById('webinarignition');
        if (!root) {
            return;
        }
        if (root.classList.contains('wi_registration') || root.classList.contains('page-thankyou_cp') || root.classList.contains('thankyou_cp_preview')) {
            return;
        }
        if (!root.classList.contains('webinar_page') && !root.classList.contains('tpl-inc-lp-replay')) {
            return;
        }
        root.addEventListener('contextmenu', function (e) {
            var t = e.target;
            if (!t || typeof t.closest !== 'function') {
                return;
            }
            if (t.closest('input, textarea, select, option, [contenteditable="true"], .mce-content-body')) {
                return;
            }
            if (t.closest('.countdown_page')) {
                return;
            }
            e.preventDefault();
        }, true);
    }
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', wiInitWebinarRoomContextMenuBlock);
    } else {
        wiInitWebinarRoomContextMenuBlock();
    }
})();

/**
 * Live / replay / evergreen webinar room: block Space, K, and hardware media keys when video controls are hidden.
 */
(function () {
    var wiMediaKeysBlocked = false;

    function wiIsTypingTarget(target) {
        if (!target) {
            return false;
        }
        var tag = target.tagName ? target.tagName.toLowerCase() : '';
        return tag === 'input' || tag === 'textarea' || tag === 'select' || target.isContentEditable;
    }

    function wiIsMediaKeyEvent(e) {
        return (
            e.code === 'Space' || e.key === ' ' ||
            e.key === 'k' || e.key === 'K' ||
            e.code === 'MediaPlayPause' || e.code === 'MediaPlay' || e.code === 'MediaPause' ||
            e.keyCode === 179
        );
    }

    function wiMediaBlockCapture(e) {
        if (!wiMediaKeysBlocked) {
            return;
        }
        if (wiIsTypingTarget(e.target)) {
            return;
        }
        if (wiIsMediaKeyEvent(e)) {
            e.preventDefault();
            e.stopImmediatePropagation();
            return false;
        }
    }

    function wiMediaSessionNoop() {
        if (!navigator.mediaSession || typeof navigator.mediaSession.setActionHandler !== 'function') {
            return;
        }
        var noop = function () {};
        var actions = ['play', 'pause', 'stop', 'seekbackward', 'seekforward', 'previoustrack', 'nexttrack', 'skipad', 'toggleplaypause'];
        for (var i = 0; i < actions.length; i++) {
            try {
                navigator.mediaSession.setActionHandler(actions[i], noop);
            } catch (e) {}
        }
    }

    function wiShouldBlockWebinarMediaKeys() {
        var root = document.getElementById('webinarignition');
        if (!root) {
            return false;
        }
        if (root.classList.contains('wi_registration') || root.classList.contains('page-thankyou_cp') || root.classList.contains('thankyou_cp_preview')) {
            return false;
        }
        if (!root.classList.contains('webinar_page') && !root.classList.contains('tpl-inc-lp-replay')) {
            return false;
        }
        if (document.querySelector('.youtube-video-container[data-wi-video-controls-blocked="1"]')) {
            return true;
        }
        var ctrl = document.getElementById('is-video-control-enabeled');
        var admin = document.getElementById('is-user-admin');
        if (document.getElementById('autoReplay') && ctrl && '1' !== ctrl.value && (!admin || '1' !== admin.value)) {
            return true;
        }
        return false;
    }

    function wiInitWebinarMediaKeyBlock() {
        wiMediaKeysBlocked = wiShouldBlockWebinarMediaKeys();
        if (!wiMediaKeysBlocked) {
            return;
        }
        if (!window.wiWebinarMediaBlockListenersAttached) {
            window.wiWebinarMediaBlockListenersAttached = true;
            window.addEventListener('keydown', wiMediaBlockCapture, true);
            window.addEventListener('keyup', wiMediaBlockCapture, true);
        }
        wiMediaSessionNoop();
    }

    window.wiRefreshWebinarMediaKeyBlock = function () {
        if (wiShouldBlockWebinarMediaKeys()) {
            wiMediaKeysBlocked = true;
            wiMediaSessionNoop();
        }
    };

    document.addEventListener('visibilitychange', function () {
        if (wiMediaKeysBlocked) {
            wiMediaSessionNoop();
        }
    });

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', wiInitWebinarMediaKeyBlock);
    } else {
        wiInitWebinarMediaKeyBlock();
    }
})();

(function ($) {
	function wiMsTryBootstrapFromAfterFooter() {
		if (typeof window.wiMsBootstrapMasterSwitchListener === 'function') {
			window.wiMsBootstrapMasterSwitchListener($);
		}
	}
	$(function () {
		wiMsTryBootstrapFromAfterFooter();
	});
	$(window).on('load', wiMsTryBootstrapFromAfterFooter);
})(jQuery);
