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
            if (masterLiveEarly && !isPreviewTy && $('#webinarBTNNN').length) {
                webinarignition_expired_cd();
            } else {
            var cdOpts = {
                until: $.wi_countdown.UTCDate(tzOffset, exYear, exMonth, exDay, exHr, exMin, exSec),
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
            var exY = parseInt(String(exYear), 10);
                var wiTyCdLooksValid = !(isNaN(exY) || exY < 1970 || exY > 2100);
                if (!(isThankYouCd && !wiTyCdLooksValid) && $('#defaultCountdown').length) {
                    $('#defaultCountdown').wi_countdown(cdOpts);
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

	function webinarignition_expired_cd() {
			var $btn = webinarignition_reveal_live_join_button(false);
			setTimeout(function () {
                if (!window.location.search.includes('preview=true')) {
                    window.location.href = $btn.attr('href');
                }
			}, 1000);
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

    function scheduleAdditionalAutoactions() {
        if (additional_autoactions.length) {
            var myPlayer = null;
            var wiPlayer = $('#autoReplay').find('video').get(0);
            var wiVideoInterval = [];
            var endDelays = [];
            $.each(additional_autoactions, function(index, autoaction) {
                let start_delay = autoaction.start_delay - globalOffset;
                if (start_delay < 10) start_delay = 10;
                if (start_delay > 1010) start_delay = start_delay - 1000;
                let end_delay = autoaction.end_delay - globalOffset;
                if (autoaction.is_videojs) myPlayer = videojs('autoReplay');

                if (myPlayer) {
                    myPlayer.on('timeupdate', function() {
                        $(document.body).trigger('wi_video_timeupdate', [{
                            'index': autoaction.index,
                            'start': autoaction.start_delay,
                            'end': autoaction.end_delay
                        }, myPlayer.currentTime(), (myPlayer.paused() === true && myPlayer.ended() === false), myPlayer.duration()]);
                    });
                } else if (wiPlayer) {
                    wiPlayer.ontimeupdate = function() {
                        $(document.body).trigger('wi_video_timeupdate', [{
                            'index': autoaction.index,
                            'start': autoaction.start_delay,
                            'end': autoaction.end_delay
                        }, wiPlayer.currentTime, (wiPlayer.paused === true && wiPlayer.ended === false), wiPlayer.duration()]);
                    };
                } else {
                    endDelays[autoaction.index] = autoaction.end_delay;
                    var wiIntervalTime = 1;
                    setTimeout(function() {
                        wiVideoInterval[autoaction.index] = setInterval(function() {
                            wiIntervalTime = (wiIntervalTime + 1);
                            $(document.body).trigger('wi_video_timeupdate', [{
                                'index': autoaction.index,
                                'start': autoaction.start_delay,
                                'end': autoaction.end_delay
                            }, wiIntervalTime, false, (auto_video_length * 60)]);
                        }, 1000);
                    }, 5000);
                }
            });
            myPlayer.on('play', function() {
                if (myPlayer.currentTime() === 0) {
                    $(document.body).trigger('wi_video_replay'); // Custom replay event
                }
            });

            if (myPlayer) {
                myPlayer.on('ended', function() {
                    $(document.body).trigger('wi_video_ended');
                });
            } else if (wiPlayer) {
                wiPlayer.onended = function() {
                    $(document.body).trigger('wi_video_ended');
                };
            } else {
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
        }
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
