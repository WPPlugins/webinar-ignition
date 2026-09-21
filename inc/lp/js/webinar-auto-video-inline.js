var globalOffset = 0;
var ajaxurl = webinarParams.ajaxurl;

(function ($) {
function wiHideAutoplayJoinOverlay() {
    var ids = ['no-autoplay-block', 'mobile-overlay', 'mobile-play-button', 'mobile-play-button-text', 'video-loading-block'];
    ids.forEach(function (id) {
        var el = document.getElementById(id);
        if (el) {
            el.style.setProperty('display', 'none', 'important');
        }
    });
}
window.wiHideAutoplayJoinOverlay = wiHideAutoplayJoinOverlay;

function wiHideMutedAutoplayBlock() {
    var el = document.getElementById('muted-autoplay-block');
    if (el) {
        el.style.setProperty('display', 'none', 'important');
    }
}

function wiShowMutedAutoplayBlock() {
    var el = document.getElementById('muted-autoplay-block');
    if (el) {
        var combined = el.closest('.webinarVideoCtaCombined') || (el.closest('.webinarVideo') && el.closest('.webinarVideo').parentElement && el.closest('.webinarVideo').parentElement.classList.contains('webinarVideoCtaCombined') ? el.closest('.webinarVideo').parentElement : null);
        if (combined && el.parentElement !== combined) {
            combined.appendChild(el);
        }
        el.style.removeProperty('display');
        el.style.display = 'block';
    }
}

function wiPlaceVideoJsMuteToggle($btn) {
    if (!$btn || !$btn.length) {
        return;
    }
    var $combined = $('.webinarVideoCtaCombined').first();
    if ($combined.length) {
        $btn.appendTo($combined);
    } else {
        $btn.appendTo('#autoReplay');
    }
    $btn.css({ pointerEvents: 'auto', zIndex: 100051 });
}

function wiSyncMuteToggle(myPlayer) {
    var muteToggle = document.getElementById('wi-videojs-mute-toggle');
    if (!muteToggle) {
        return;
    }
    var muted = myPlayer.muted();
    muteToggle.style.display = muted ? 'none' : 'inline-flex';
    muteToggle.setAttribute('aria-pressed', muted ? 'true' : 'false');
    muteToggle.setAttribute('aria-label', muted ? 'Unmute webinar audio' : 'Mute webinar audio');
    muteToggle.className = muted ? 'wi-videojs-mute-toggle wi-videojs-mute-toggle--muted' : 'wi-videojs-mute-toggle';
    wiPlaceVideoJsMuteToggle($(muteToggle));
}

    var is_auto_login_enabled = webinarParams.is_auto_login_enabled;
    var is_preview_page = webinarParams.is_preview_page;
    var lead_id = webinarParams.lead_id;
    var webinar_id = webinarParams.webinar_id;
    var nonce = webinarParams.nonce;
    var auto_redirect_url = webinarParams.auto_redirect_url;
    var auto_redirect_delay = webinarParams.auto_redirect_delay;
    var individual_offset = webinarParams.individual_offset;
    var lid = webinarParams.lid;
    var videoResumeTime = $.cookie('videoResumeTime-' + lid);
    var auto_video_length = webinarParams.auto_video_length;
	var urlParams = new URLSearchParams(window.location.search);
	if (urlParams.get('preview') === 'true' && is_preview_page) {
		videoResumeTime = undefined;
		try {
			sessionStorage.removeItem('videoResumeTime-' + lid);
		} catch (e) {}
	} else if (urlParams.get('preview') === 'true') {
		videoResumeTime = sessionStorage.getItem('videoResumeTime-' + lid);
	}
    if ((is_auto_login_enabled && webinarParams.is_user_logged_in) || true) {
        $(document).on('wi_player_play', function (e) {
            $.ajax({
                url: ajaxurl,
                method: 'POST',
                data: {
                    action: 'webinarignition_lead_mark_attended',
                    nonce: nonce,
                    webinar_id: webinar_id,
                    lead_id: lead_id,
                    is_preview_page: is_preview_page
                },
                success: function (response) {
                }
            });
        });

        $(document).on('wi_video_ended', function (e) {
            $.ajax({
                url: ajaxurl,
                method: 'POST',
                data: {
                    action: 'webinarignition_lead_mark_watched',
                    nonce: nonce,
                    webinar_id: webinar_id,
                    lead_id: lead_id,
                    is_preview_page: is_preview_page
                },
                success: function (response) {
                    if (response.success || is_preview_page) {
                        if (auto_redirect_url) {
                            window.onbeforeunload = undefined; // Unbind beforeunload, to avoid confirmation alert and further ajax calls

                            if (auto_redirect_delay > 0) {
								window.onbeforeunload = undefined; // Unbind beforeunload, to avoid confirmation alert and further ajax calls

                                setTimeout(function () {
                                    window.location.href = auto_redirect_url;
                                }, auto_redirect_delay * 1000);
                            } else {
								window.onbeforeunload = undefined; // Unbind beforeunload, to avoid confirmation alert and further ajax calls

                                window.location.href = auto_redirect_url;
                            }
                        } else if (!is_preview_page) {
                            window.location.reload();
                        }
                    }
                }
            });
        });
        if (!webinarParams.should_use_videojs) {
            if (auto_redirect_url && auto_video_length) {
                var webinarLength = auto_video_length * 60 * 1000;

                setTimeout(function () {
                    $(document.body).trigger('wi_video_ended');
                }, webinarLength);
            }
        } else {
            if (!document.getElementById('autoReplay')) return;

            var isUserAdmin = $("#is-user-admin").val();
			var isvideocontrolenabeled = $("#is-video-control-enabeled").val();
			var showControls = false;
			if (isUserAdmin == 1  || isvideocontrolenabeled == 1) {
				showControls = true;
			}
            var no_autoplay_block = $('#no-autoplay-block').css({ "top": "0", "left": "0" }).hide();
            var muted_autoplay_block = $('#muted-autoplay-block').css({ "top": "0", "left": "0" }).hide();
            var mute_toggle_button = $('#wi-videojs-mute-toggle');
            var myPlayerOptions = {
                preload: "auto",
                controls: showControls, // Dynamically set based on user role
                width: "920",
                height: "500",
                fluid: true,
                playsinline: true,
                muted: true,
                autoplay: "muted",
                bigPlayButton: false,
                userActions: {
                    hotkeys: showControls
                },
                languages: {
                    en: webinarParams.languages
                }
            };

            var initdone = false;
            var offset = individual_offset ? individual_offset : 0;

            offset = (typeof (videoResumeTime) !== 'undefined') ? videoResumeTime : offset;
            globalOffset = Math.ceil(offset * 1000);

            var myPlayer = videojs('autoReplay', myPlayerOptions);
            myPlayer.muted(true);

            if (!showControls) {
                myPlayer.ready(function () {
                    if (myPlayer.el()) {
                        myPlayer.el().setAttribute('tabindex', '-1');
                    }
                    if (typeof window.wiRefreshWebinarMediaKeyBlock === 'function') {
                        window.wiRefreshWebinarMediaKeyBlock();
                    }
                });
            }

            myPlayer.on('loadedmetadata', function () {
                var playButton = document.getElementById('mobile-play-button');
                if (!playButton) {
                    return;
                }

                playButton.addEventListener('click', function () {
                    if (typeof videoResumeTime !== 'undefined' && videoResumeTime !== null && videoResumeTime !== '') {
                        myPlayer.currentTime(videoResumeTime);
                    }
                    myPlayer.muted(false);
                    wiHideMutedAutoplayBlock();
                    wiSyncMuteToggle(myPlayer);
                    var playPromise = myPlayer.play();
                    wiHideAutoplayJoinOverlay();
                    if (playPromise && typeof playPromise.then === 'function') {
                        playPromise.then(function () {
                            wiHideAutoplayJoinOverlay();
                            $(document.body).trigger('wi_player_play');
                        }).catch(function () {
                            no_autoplay_block.show();
                        });
                    }
                });

                var unmuteButton = document.getElementById('unmute-button');
                if (unmuteButton) {
                    unmuteButton.addEventListener('click', function () {
                        myPlayer.muted(false);
                        wiHideMutedAutoplayBlock();
                        wiSyncMuteToggle(myPlayer);
                    });
                }

                var muteToggleButton = document.getElementById('wi-videojs-mute-toggle');
                if (muteToggleButton) {
                    muteToggleButton.addEventListener('click', function () {
                        if (myPlayer.muted()) {
                            myPlayer.muted(false);
                            wiHideMutedAutoplayBlock();
                        } else {
                            myPlayer.muted(true);
                            wiShowMutedAutoplayBlock();
                        }
                        wiSyncMuteToggle(myPlayer);
                    });
                }

                $('#video-loading-block').css('display', 'none');

                myPlayer.ready(function () {
                    no_autoplay_block.appendTo('#autoReplay');
                    muted_autoplay_block.appendTo('#autoReplay');
                    if ($('.webinarVideoCTA.webinarVideoCTAActive').parent().hasClass('webinarVideoCtaCombined')
                        && !$('.webinarVideoCTA .timedUnderAreaOverlay.wi-cta-tab').length) {
                        // Keep CTA shell from capturing mute clicks after move into the player.
                        $('.webinarVideoCTA.webinarVideoCTAActive').css('pointer-events', 'none').appendTo('#autoReplay');
                    }
                    // #A1116 — mute FAB on combined layer (above muted overlay + CTA)
                    wiPlaceVideoJsMuteToggle(mute_toggle_button);

                    myPlayer.currentTime(videoResumeTime);

                    if (myPlayer.duration() > offset) {
                        myPlayer.muted(true);
                        wiSyncMuteToggle(myPlayer);
                        myPlayer.play().then(function () {
                            $(document.body).trigger('wi_player_play');
                            wiHideAutoplayJoinOverlay();
                            wiShowMutedAutoplayBlock();
                        })
                            .catch(function (error) {
                                wiHideMutedAutoplayBlock();
                                no_autoplay_block.show();
                                setTimeout(function () {
                                    if (!myPlayer.paused() && !myPlayer.ended()) {
                                        wiHideAutoplayJoinOverlay();
                                        wiShowMutedAutoplayBlock();
                                    }
                                }, 250);
                                return;
                            });

                        // if (!is_preview_page) {
                            myPlayer.on('pause', function () {
                                if (!showControls && !myPlayer.wiAllowPause) {
                                    myPlayer.play();
                                    return;
                                }
                                $(document.body).trigger('wi_player_pause', myPlayer);
                            });
                        // }

                        myPlayer.on('play', function () {
                            $(document.body).trigger('wi_player_play');
                            wiHideAutoplayJoinOverlay();
                            if (myPlayer.muted()) {
                                wiShowMutedAutoplayBlock();
                            } else {
                                wiHideMutedAutoplayBlock();
                            }
                            wiSyncMuteToggle(myPlayer);
                        });
                        myPlayer.on('playing', function () {
                            wiHideAutoplayJoinOverlay();
                            if (myPlayer.muted()) {
                                wiShowMutedAutoplayBlock();
                            } else {
                                wiHideMutedAutoplayBlock();
                            }
                            wiSyncMuteToggle(myPlayer);
                        });

                        myPlayer.on('timeupdate', function () {
                            var videoResumeTime = myPlayer.currentTime();
                            var newResumeTime = Math.ceil(videoResumeTime);
                            var oldResumeTime = Math.ceil(globalOffset / 1000);
                            var differenceTime = Math.abs(newResumeTime - oldResumeTime);

                            globalOffset = Math.ceil(videoResumeTime * 1000);

                            if (1 < differenceTime) {
                                $(document.body).trigger('wi_player_rewind', [newResumeTime, oldResumeTime, differenceTime]);
                            }

                            $.cookie('videoResumeTime-' + lid, videoResumeTime);
							if (urlParams.get('preview') === 'true') {
								sessionStorage.setItem('videoResumeTime-' + lid, videoResumeTime);
							}
                            var num = myPlayer.currentTime();
                            num = Math.floor(num);
                            var minutes = Math.floor(num / 60);
                            jQuery("#autoVideoTime").val(minutes);
                            jQuery(".autoWebinarLoading").fadeOut("fast");
                        });

                        myPlayer.on('ended', function () {
                            $(document.body).trigger('wi_video_ended');
                        });
                    } else {
                        myPlayer.on('play', function () {
                            $(document.body).trigger('wi_player_play');
                        });
                    }
                });
            });
        }
    }
})(jQuery);
