jQuery.fn.extend({
	hideCTA: function () {
		if (!this.hasClass("wi-tab-pane")) {
			this.css({ visibility: 'hidden', zIndex: -1, display: 'none' });
		}

		this.removeClass("active");

		// showCTA sets iframe visibility:visible inline; children can override parent visibility:hidden.
		this.find("iframe, [id^='advanced_iframe'], .aiContainer, .ai-class").css({ visibility: "", display: "" });

		if (this.hasClass("timedUnderAreaOverlay")) {
			var stillActive = jQuery('.timedUnderAreaOverlay.active').filter(function () {
				return jQuery(this).css('visibility') === 'visible' && jQuery(this).css('display') !== 'none';
			}).length;
			if (!stillActive) {
				var player = (typeof videojs !== 'undefined') ? videojs.getPlayer('autoReplay') : null;
				if (player && player.wiOverlayCtaActive) {
					player.wiOverlayCtaActive = false;
					var prev = player.wiPrevUserActions || { click: true, doubleClick: true };
					var ua2 = player.options_ && player.options_.userActions ? player.options_.userActions : {};
					player.options({ userActions: jQuery.extend({}, ua2, { click: prev.click, doubleClick: prev.doubleClick }) });
				}
				jQuery(document).off('dblclick.wiOverlayCta');
				var videoPlaying = player && !player.paused() && !player.ended();
				if (!videoPlaying) {
					jQuery("#no-autoplay-block, #mobile-overlay, #mobile-play-button, #mobile-play-button-text, #vidOvl").show();
				} else if (typeof window.wiHideAutoplayJoinOverlay === 'function') {
					window.wiHideAutoplayJoinOverlay();
				}
			}
		}

		return this;
	},
	showCTA: function () {

		// this line is to solve iframe issue
		// jQuery(this).find("iframe").eq(0).css({ visibility: "visible", height: "650px" });
		var overlayIframePx = 650;
		if (typeof window.computeLiveOverlayCtaMaxHeightPx === 'function') {
			overlayIframePx = Math.max(280, window.computeLiveOverlayCtaMaxHeightPx() - 72);
		}
		jQuery(this).find("iframe").each(function() {
			if (jQuery(this).closest("aside").length > 0) {
				// If an <aside> tag exists in the parent hierarchy
				jQuery(this).css({ visibility: "visible", height: "650px" });
			} else {
				// Overlay (no <aside>): fixed height smaller than checkout content → inner scroll.
				this.removeAttribute('height');
				jQuery(this).css({ visibility: "visible", height: overlayIframePx + "px" });
			}
			if ( jQuery(this).html().trim() === '') {
				jQuery(this).parent(".Test_Class_HOLA").attr("style", "padding: 0px !important;");
			} else {
				jQuery('#overlayOrderBTNCopy_1').parent(".Test_Class_HOLA").css("padding", ""); // Remove the padding style
			}
			// Force scrolling=auto so the iframe content scrolls internally (no overflow:clip).
			this.setAttribute('scrolling', 'auto');
		});

		/**
		 * On line webainar cta's were not hiding and showing correctly
		 * this line was solving the problem but creating issues in other places so always beware to use this
		 * this.css({ display: "block" });
		 */
		if (!this.hasClass("wi-tab-pane")) {
			this.css({ visibility: "visible",
				zIndex: "110",
				display: "block"
			});
		}
		this.addClass("active");

		// Video autoplay blockers + YouTube #vidOvl sit above the player and steal clicks.
		if (this.hasClass("timedUnderAreaOverlay")) {
			jQuery("#no-autoplay-block, #mobile-overlay, #mobile-play-button, #mobile-play-button-text, #vidOvl").hide();
			var $videoCta = jQuery(".webinarVideoCTA");
			if (jQuery("#autoReplay").length && $videoCta.parent("#autoReplay").length) {
				$videoCta.appendTo(".webinarVideoCtaCombined");
			}
			var player = (typeof videojs !== "undefined") ? videojs.getPlayer("autoReplay") : null;
			if (player && !player.wiOverlayCtaActive) {
				player.wiOverlayCtaActive = true;
				var ua = player.options_ && player.options_.userActions ? player.options_.userActions : {};
				player.wiPrevUserActions = { click: ua.click !== false, doubleClick: ua.doubleClick !== false, hotkeys: ua.hotkeys };
				player.options({ userActions: jQuery.extend({}, ua, { click: false, doubleClick: false }) });
			}
			jQuery(document).off('dblclick.wiOverlayCta').on('dblclick.wiOverlayCta', '#vidBox, #webinarVideo, #autoReplay, .vjs-tech, .webinarVideoCtaCombined video', function (e) {
				if (jQuery('.timedUnderAreaOverlay.active').filter(function () {
					return jQuery(this).css('visibility') === 'visible' && jQuery(this).css('display') !== 'none';
				}).length) {
					e.preventDefault();
					e.stopPropagation();
					return false;
				}
			});
			if (typeof window.setWebinarPageDimensions === 'function') {
				window.setWebinarPageDimensions();
			}
		}

		return this;
	},
});

(function ($) {
	"use strict";

	const WI_CTA = {
		init: function () {

			/**
			 * we can remove this if any other functionality is disturbed
			 * purpose to add this line is to rest the cta on page load as well.
			 * 
			 * Notes: Calling rest function on init generate error that amelia booking shortcode does not displayed correctly
			 * but this solution was working fine for a problem on live webinar
			 */
			
			// WI_CTA.reset();


			$(document.body).on("wi_player_play", function (e, player) {
				WI_CTA.reset();
			});

			$(document.body).on("wi_video_ended", function (e) {
				WI_CTA.reset(true);
			});

			$(document.body).on("wi_player_pause", function (e, player) {
				// if (player.seeking() === false && player.ended() === false) {
				// 	WI_CTA.reset();
				// }
			});

			$(document).on(
				"wi_video_timeupdate",
				function (e, cta, currentTime, isPaused, videoDuration) {
					if (isPaused) return; //Do not trigger CTA show/hide when video is paused

					let currentTimeInSeconds = currentTime * 1000; //Convert currentTime seconds into milliseconds
					let videoDurationInSeconds = videoDuration * 1000; //Convert videoDuration seconds into milliseconds

					var inWindow = currentTimeInSeconds >= cta.start;
					if (inWindow && cta.end > 0) {
						inWindow = currentTimeInSeconds < cta.end;
					}

					if (inWindow) {
						$(document.body).trigger("wi_cta_show", [cta.index]);
					} else if (cta.end > 0 && cta.end > videoDurationInSeconds && currentTimeInSeconds >= cta.start) {
						$(document.body).trigger("wi_cta_show", [cta.index]);
					} else {
						$(document.body).trigger("wi_cta_hide", [cta.index]);
					}
					WI_CTA.toggleSidebar();
				}
			);

			$(document.body).on('wi_video_replay', function () {
				console.log('Replay button clicked!');
				// Optional: Reset or restart your CTA logic here
				WI_CTA.reset();
			});

			$(document).on("wi_cta_show", function (e, ctaIndex) {
				let cta_element_id = "wi-cta-" + ctaIndex;
				let cta_tab = $("#" + cta_element_id + "-tab");
				let cta_tab_contents_element = cta_tab;

				if (cta_tab.length > 0) {
					if (
						cta_tab.hasClass("timedUnderAreaOverlay") ||
						cta_tab.hasClass("timedUnderArea")
					) {
						cta_tab_contents_element
							.find(".pre-hurrytimer-campaign")
							.each(function () {
								$(this).addClass("hurrytimer-campaign");
							});

						cta_tab.showCTA();
					} else {
						let cta_tab_contents_element = $(
							"div#webinarTabsContent #" + cta_element_id
						);
						let cta_tab_parent = cta_tab.parent("li");
						if (cta_tab_parent.is("visible") === false) {
							if (cta_tab.hasClass("clicked") === false) {
								cta_tab.addClass("clicked").trigger("click");

								cta_tab_contents_element
									.find(".pre-hurrytimer-campaign")
									.each(function () {
										$(this).addClass("hurrytimer-campaign");
									});

								cta_tab_parent.show();
								cta_tab_contents_element.showCTA(500, function () {
									$(window).trigger("wi_webinar_refresh"); //Refresh webinar contents
								});

								WI_CTA.toggleSidebar();
							}
						}
					}
				}
			});

			$(document).on("wi_cta_hide", function (e, ctaIndex) {
				let cta_element_id = "wi-cta-" + ctaIndex;
				let cta_tab = $("#" + cta_element_id + "-tab");

				if (cta_tab.length > 0) {
					if (
						cta_tab.hasClass("timedUnderAreaOverlay") ||
						cta_tab.hasClass("timedUnderArea")
					) {
						cta_tab.hideCTA();
					} else {
						let cta_tab_contents_element = $(
							"div#webinarTabsContent #" + cta_element_id
						);
						let cta_tab_parent = cta_tab.parent("li");

						if (cta_tab_parent.is(":visible")) {
							if (
								cta_tab_parent.hasClass("wi-cta-tab") &&
								cta_tab.hasClass("clicked") === true
							) {
								cta_tab.removeClass("clicked").removeClass("active");
								cta_tab_parent.hide();
								cta_tab_contents_element.hideCTA(500, function () {
									if ($("#webinarTabs li:visible").length === 0) {
										$("#webinarTabsContent").css({ height: "auto" });
										$(window).trigger("wi_webinar_refresh"); //Refresh webinar contents
									}
								});

								var first_visible_li_in_ul = cta_tab_parent
									.closest("ul")
									.find("li.wi-cta-tab:visible")
									.eq(0);
								if (first_visible_li_in_ul.length === 0) {
									first_visible_li_in_ul = cta_tab_parent
										.closest("ul")
										.find("li:visible")
										.eq(0);
								}
								first_visible_li_in_ul
									.find("a")
									.trigger("click")
									.addClass("clicked");
								WI_CTA.toggleSidebar();
							} else {
								if (cta_tab_parent.hasClass("wi-cta-tab") === false) {
									cta_tab.trigger("click");
								}
							}
						}
					}
				}
			});
		},
		reset: function (keepCTA) {
			if (typeof keepCTA === undefined) keepCTA = false;

			//Keep CTAs intact
			if (!keepCTA) {
				WI_CTA.hideAllCTA();
			}

			$("#webinarTabs").find("li:visible").eq(0).find("a").trigger("click");
		},
		hideAllCTA: function () {
			$("#webinarTabs")
				.find("li.wi-cta-tab")
				.each(function (wi_cta_tab_li_index, wi_cta_tab) {
					$(wi_cta_tab).hide().find("a.clicked").removeClass("clicked");
					let wi_cta_tab_index = $(wi_cta_tab)
						.children("a")
						.attr("id")
						.replace("-tab", "");
					$("div#webinarTabsContent #" + wi_cta_tab_index).hideCTA();
				});

				if ( $('[id^="tab-"][id$="-tab"]').length === 0 ) {
					// If NO matching tabs exist, remove the classes
					$("#webinarVideo").removeClass("wi-col-lg-9");
					$("#webinarSidebar").removeClass("wi-col-lg-3");
				}
				
			$("div.wi-cta-tab").each(function (i, div) {
				if ($(div).hasClass("wi-cta-tab-keep") === false) {
					// $(div).hide();
				}
			});
		},
		toggleSidebar: function () {
			if ($("#webinarTabs li:visible").length > 0) {
				$("#webinarVideo").addClass("wi-col-lg-9");
				$("#webinarSidebar").addClass("wi-col-lg-3");
			} else {
				$("#webinarVideo").removeClass("wi-col-lg-9");
				$("#webinarSidebar").removeClass("wi-col-lg-3");
			}
		},
	};

	$(document).ready(function (e) {
		WI_CTA.init();
		var isUserAdmin = $("#is-user-admin").val();
		var isvideocontrolenabeled = $("#is-video-control-enabeled").val();
		var showControls = false;
		if (isUserAdmin == 1  || isvideocontrolenabeled == 1) {
			showControls = true;
		}
		if(showControls){
			$('.vjs-tech, .Test_Class_HOLA, .vjs-control-bar').hover(
				function () {
					$('.vjs-audio-only-mode .vjs-control-bar, .vjs-has-started .vjs-control-bar').css({
						'pointer-events': 'unset'
					});
				},
				function () {
					$('.vjs-audio-only-mode .vjs-control-bar, .vjs-has-started .vjs-control-bar').css({
						'pointer-events': 'unset'
					});
	
				}
			);
		}
		
		function wiEnsureEvergreenOverlayHideIcons() {
			var hideSvg = '<svg width="32px" height="32px" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg"><path fill-rule="evenodd" clip-rule="evenodd" d="M3.61399 4.21063C3.17804 3.87156 2.54976 3.9501 2.21069 4.38604C1.87162 4.82199 1.95016 5.45027 2.38611 5.78934L4.66386 7.56093C3.78436 8.54531 3.03065 9.68043 2.41854 10.896L2.39686 10.9389C2.30554 11.1189 2.18764 11.3514 2.1349 11.6381C2.09295 11.8661 2.09295 12.1339 2.1349 12.3618C2.18764 12.6485 2.30554 12.881 2.39686 13.0611L2.41854 13.104C4.35823 16.956 7.71985 20 12.0001 20C14.2313 20 16.2129 19.1728 17.8736 17.8352L20.3861 19.7893C20.8221 20.1284 21.4503 20.0499 21.7894 19.6139C22.1285 19.178 22.0499 18.5497 21.614 18.2106L3.61399 4.21063ZM16.2411 16.5654L14.4434 15.1672C13.7676 15.6894 12.9201 16 12.0001 16C9.79092 16 8.00006 14.2091 8.00006 12C8.00006 11.4353 8.11706 10.898 8.32814 10.4109L6.24467 8.79044C5.46659 9.63971 4.77931 10.6547 4.20485 11.7955C4.17614 11.8525 4.15487 11.8948 4.13694 11.9316C4.12114 11.964 4.11132 11.9853 4.10491 12C4.11132 12.0147 4.12114 12.036 4.13694 12.0684C4.15487 12.1052 4.17614 12.1474 4.20485 12.2045C5.9597 15.6894 8.76726 18 12.0001 18C13.5314 18 14.9673 17.4815 16.2411 16.5654ZM10.0187 11.7258C10.0064 11.8154 10.0001 11.907 10.0001 12C10.0001 13.1046 10.8955 14 12.0001 14C12.2667 14 12.5212 13.9478 12.7538 13.8531L10.0187 11.7258Z" fill="#0F1729"/><path d="M10.9506 8.13908L15.9995 12.0661C15.9999 12.0441 16.0001 12.022 16.0001 12C16.0001 9.79085 14.2092 7.99999 12.0001 7.99999C11.6369 7.99999 11.285 8.04838 10.9506 8.13908Z" fill="#0F1729"/><path d="M19.7953 12.2045C19.4494 12.8913 19.0626 13.5326 18.6397 14.1195L20.2175 15.3467C20.7288 14.6456 21.1849 13.8917 21.5816 13.104L21.6033 13.0611C21.6946 12.881 21.8125 12.6485 21.8652 12.3618C21.9072 12.1339 21.9072 11.8661 21.8652 11.6381C21.8125 11.3514 21.6946 11.1189 21.6033 10.9389L21.5816 10.896C19.6419 7.04402 16.2803 3.99998 12.0001 3.99998C10.2848 3.99998 8.71714 4.48881 7.32934 5.32257L9.05854 6.66751C9.98229 6.23476 10.9696 5.99998 12.0001 5.99998C15.2329 5.99998 18.0404 8.31058 19.7953 11.7955C19.824 11.8525 19.8453 11.8948 19.8632 11.9316C19.879 11.964 19.8888 11.9853 19.8952 12C19.8888 12.0147 19.879 12.036 19.8632 12.0684C19.8453 12.1052 19.824 12.1474 19.7953 12.2045Z" fill="#0F1729"/></svg>';
			$('.timedUnderAreaOverlay.wi-cta-tab').each(function () {
				var $overlay = $(this);
				if ($overlay.children('.cta-overlay-hide-icon').length) {
					return;
				}
				$overlay.prepend('<div class="cta-overlay-hide-icon wi-evergreen-overlay-hide" role="button" aria-label="Hide offer" tabindex="0">' + hideSvg + '</div>');
			});
		}
		wiEnsureEvergreenOverlayHideIcons();
		$(document).on('click', '.timedUnderAreaOverlay .wi-evergreen-overlay-hide', function (e) {
			e.preventDefault();
			e.stopPropagation();
			$(this).closest('.timedUnderAreaOverlay').hideCTA();
		});
		$('.timedUnderAreaOverlay').css({ visibility: 'hidden', zIndex: -1, display: 'none' }).removeClass('active');
		// Ensure overlay iframes have scrolling=auto so browsers don't apply overflow:clip.
		$('.timedUnderAreaOverlay iframe').each(function() {
			if ( ! this.getAttribute('scrolling') ) {
				this.setAttribute('scrolling', 'auto');
			}
		});
	});
})(jQuery);
