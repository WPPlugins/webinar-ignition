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
		if (this.hasClass("timedUnderAreaOverlay")) {
			try {
				var overlayHideKey = 'wi_evergreen_overlay_hidden_' + (this.attr('id') || this.index('.timedUnderAreaOverlay'));
				if (sessionStorage.getItem(overlayHideKey) === '1') {
					this.hideCTA();
					return this;
				}
			} catch (e) {}
		}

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

		setTimeout(function () {
			if (typeof window.wiScanVisibleCtaIframeLoading === 'function') {
				window.wiScanVisibleCtaIframeLoading();
			}
		}, 0);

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
						if (cta_tab_parent.is(":visible") === false) {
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
										setTimeout(function () {
											WI_CTA.syncEvergreenSidebarToggleFromVisibleTabs();
										}, 150);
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
				WI_CTA.syncEvergreenSidebarToggleFromVisibleTabs();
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
			WI_CTA.syncEvergreenSidebarToggleFromVisibleTabs();
		},
		toggleSidebar: function () {
			WI_CTA.syncEvergreenSidebarToggleFromVisibleTabs();
		},
		evergreenHasSidebarSlot: function () {
			return $('#webinarTabs li').filter(function () {
				return $(this).css('display') !== 'none';
			}).length > 0;
		},
		syncEvergreenSidebarToggleFromVisibleTabs: function () {
			var $sidebar = $('#webinarSidebar');
			var $toggle = $('.sidebar-toggle-container');
			var $video = $('#webinarVideo');
			var $host = $('#webinar-content-container-X');
			if (!$sidebar.length || !$toggle.length) {
				return;
			}
			var hasSlot = WI_CTA.evergreenHasSidebarSlot();
			if (!hasSlot) {
				$video.removeClass('wi-col-lg-9').addClass('wi-col-lg-12');
				$sidebar.removeClass('wi-col-lg-3').addClass('wi-hcr-sidebar-empty');
				$toggle.removeClass('sidebar-visible showOnVideo');
				if ($host.length) {
					$host.removeClass('wi-evergreen-sidebar-collapsed');
				}
				if ($sidebar[0]) {
					$sidebar[0].style.setProperty('display', 'none', 'important');
					$sidebar[0].style.setProperty('height', '0', 'important');
					$sidebar[0].style.setProperty('min-height', '0', 'important');
					$sidebar[0].style.setProperty('overflow', 'hidden', 'important');
				}
				$sidebar.css({ flex: '', maxWidth: '', width: '', paddingLeft: '', paddingRight: '', transform: '', pointerEvents: '' });
				$video.css({ flex: '', maxWidth: '', width: '' });
			} else {
				$toggle.addClass('sidebar-visible');
				$sidebar.removeClass('wi-hcr-sidebar-empty');
				if ($sidebar[0]) {
					$sidebar[0].style.removeProperty('display');
					$sidebar[0].style.removeProperty('height');
					$sidebar[0].style.removeProperty('min-height');
					$sidebar[0].style.removeProperty('overflow');
				}
				var collapsed = window.WEBINARIGNITION && window.WEBINARIGNITION.wiParticipantSidebarCollapsed;
				if (collapsed) {
					if (!$host.length) {
						$host = $sidebar.parent();
					}
					if ($host.length) {
						$host.addClass('wi-evergreen-sidebar-collapsed');
					}
					$sidebar.removeClass('wi-col-lg-3');
					$video.removeClass('wi-col-lg-9').addClass('wi-col-lg-12');
					$video.css({ flex: '0 0 100%', maxWidth: '100%', width: '100%' });
					$sidebar.css({ flex: '0 0 0', maxWidth: '0', width: '0', paddingLeft: '0', paddingRight: '0', transform: 'translateX(calc(100% + 48px))', overflow: 'hidden', pointerEvents: 'none' });
					$toggle.addClass('showOnVideo');
				} else {
					if ($host.length) {
						$host.removeClass('wi-evergreen-sidebar-collapsed');
					}
					$sidebar.addClass('wi-col-lg-3');
					$video.addClass('wi-col-lg-9').removeClass('wi-col-lg-12');
					$toggle.removeClass('showOnVideo');
					$sidebar.css({ flex: '', maxWidth: '', width: '', paddingLeft: '', paddingRight: '', transform: '', overflow: '', pointerEvents: '' });
					$video.css({ flex: '', maxWidth: '', width: '' });
				}
			}
			if (typeof window.wiSyncEvergreenSidebarToggleEdge === 'function') {
				window.wiSyncEvergreenSidebarToggleEdge();
			} else if (typeof wiSyncEvergreenSidebarToggleEdge === 'function') {
				wiSyncEvergreenSidebarToggleEdge();
			}
			// D3: after every state decision this function made, write the honest aria-expanded.
			wiSyncEvergreenSidebarToggleA11y();
		},
	};

	/**
	 * D3 — aria-expanded (+ key operability) for the evergreen sidebar toggle.
	 *
	 * The rule is read from the live DOM, never from a stored flag: expanded == the sidebar carries
	 * `wi-col-lg-3`, the toggle is not in its collapsed state `showOnVideo`, and the sidebar is
	 * actually painted (a display:none sidebar with an empty slot has nothing to expand). Same rule
	 * in inc/lp/js/webinar-modern-a312.js and assets/webinarignition-cta-live-frontend-a312.js —
	 * all three read the DOM, none owns state.
	 *
	 * Toggles created here are real <button>s. This also normalises a toggle that is NOT a native
	 * button (markup from an earlier render / another template): role + tabindex + Enter/Space, so
	 * no toggle can ever be keyboard-unreachable again.
	 */
	function wiSyncEvergreenSidebarToggleA11y() {
		var sidebar = document.getElementById('webinarSidebar');
		var toggles = document.querySelectorAll('.sidebar-toggle-container');
		if (!sidebar || !toggles.length) {
			return;
		}
		for (var i = 0; i < toggles.length; i++) {
			var toggle = toggles[i];
			if (toggle.tagName !== 'BUTTON') {
				toggle.setAttribute('role', 'button');
				if (!toggle.hasAttribute('tabindex')) {
					toggle.setAttribute('tabindex', '0');
				}
				if (!toggle.getAttribute('data-wi-toggle-keys')) {
					toggle.setAttribute('data-wi-toggle-keys', '1');
					toggle.addEventListener('keydown', function (e) {
						if (e.key === 'Enter' || e.key === ' ' || e.key === 'Spacebar') {
							e.preventDefault();
							// `this` — never the loop variable: the listener must fire on the element
							// it was bound to, also when several toggles exist.
							this.click();
						}
					});
				}
			}
			var open = sidebar.classList.contains('wi-col-lg-3')
				&& !toggle.classList.contains('showOnVideo')
				&& sidebar.offsetParent !== null;
			toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
		}
	}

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
		
		function wiGetEvergreenOverlayKey($overlay) {
			return 'wi_evergreen_overlay_hidden_' + ($overlay.attr('id') || $overlay.index('.timedUnderAreaOverlay'));
		}
		function wiEnsureEvergreenOverlayShowIcon($overlay) {
			var key = wiGetEvergreenOverlayKey($overlay);
			var $host = $('.webinarVideoCTA .ctaArea').first();
			if (!$host.length) {
				$host = $('.webinarVideoCTA').first();
			}
			if (!$host.length || $host.children('.wi-evergreen-overlay-show-icon[data-overlay-key="' + key + '"]').length) {
				return;
			}
			$host.append('<div class="wi-evergreen-overlay-show-icon" data-overlay-key="' + key + '" role="button" aria-label="Show offer" tabindex="0"><svg fill="#000000" width="34px" height="33px" viewBox="0 0 64 64" version="1.1" xmlns="http://www.w3.org/2000/svg"><g id="eye"><path d="M32.513,13.926c10.574,0.15 19.141,9.894 23.487,18.074c0,0 -1.422,2.892 -2.856,4.895c-0.694,0.969 -1.424,1.913 -2.191,2.826c-0.547,0.65 -1.112,1.283 -1.698,1.898c-5.237,5.5 -12.758,9.603 -20.7,8.01c-8.823,-1.77 -15.732,-9.498 -20.058,-17.629c0,0 1.248,-2.964 2.69,-4.964c0.646,-0.897 1.324,-1.77 2.034,-2.617c0.544,-0.649 1.108,-1.282 1.691,-1.897c4.627,-4.876 10.564,-8.63 17.601,-8.596Zm-0.037,4c-5.89,-0.022 -10.788,3.267 -14.663,7.35c-0.527,0.555 -1.035,1.127 -1.527,1.713c-0.647,0.772 -1.265,1.569 -1.854,2.386c-0.544,0.755 -1.057,1.805 -1.451,2.59c3.773,6.468 9.286,12.323 16.361,13.742c6.563,1.317 12.688,-2.301 17.016,-6.846c0.529,-0.555 1.04,-1.128 1.534,-1.715c0.7,-0.833 1.366,-1.694 1.999,-2.579c0.557,-0.778 1.144,-1.767 1.588,-2.567c-3.943,-6.657 -10.651,-13.944 -19.003,-14.074Z"/><path d="M32.158,23.948c4.425,0 8.018,3.593 8.018,8.017c0,4.425 -3.593,8.017 -8.018,8.017c-4.424,0 -8.017,-3.592 -8.017,-8.017c0,-4.424 3.593,-8.017 8.017,-8.017Zm0,4.009c2.213,0 4.009,1.796 4.009,4.008c0,2.213 -1.796,4.009 -4.009,4.009c-2.212,0 -4.008,-1.796 -4.008,-4.009c0,-2.212 1.796,-4.008 4.008,-4.008Z"/></g></svg></div>');
		}
		function wiEnsureEvergreenOverlayHideIcons() {
			var hideSvg = '<svg width="32px" height="32px" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg"><path fill-rule="evenodd" clip-rule="evenodd" d="M3.61399 4.21063C3.17804 3.87156 2.54976 3.9501 2.21069 4.38604C1.87162 4.82199 1.95016 5.45027 2.38611 5.78934L4.66386 7.56093C3.78436 8.54531 3.03065 9.68043 2.41854 10.896L2.39686 10.9389C2.30554 11.1189 2.18764 11.3514 2.1349 11.6381C2.09295 11.8661 2.09295 12.1339 2.1349 12.3618C2.18764 12.6485 2.30554 12.881 2.39686 13.0611L2.41854 13.104C4.35823 16.956 7.71985 20 12.0001 20C14.2313 20 16.2129 19.1728 17.8736 17.8352L20.3861 19.7893C20.8221 20.1284 21.4503 20.0499 21.7894 19.6139C22.1285 19.178 22.0499 18.5497 21.614 18.2106L3.61399 4.21063ZM16.2411 16.5654L14.4434 15.1672C13.7676 15.6894 12.9201 16 12.0001 16C9.79092 16 8.00006 14.2091 8.00006 12C8.00006 11.4353 8.11706 10.898 8.32814 10.4109L6.24467 8.79044C5.46659 9.63971 4.77931 10.6547 4.20485 11.7955C4.17614 11.8525 4.15487 11.8948 4.13694 11.9316C4.12114 11.964 4.11132 11.9853 4.10491 12C4.11132 12.0147 4.12114 12.036 4.13694 12.0684C4.15487 12.1052 4.17614 12.1474 4.20485 12.2045C5.9597 15.6894 8.76726 18 12.0001 18C13.5314 18 14.9673 17.4815 16.2411 16.5654ZM10.0187 11.7258C10.0064 11.8154 10.0001 11.907 10.0001 12C10.0001 13.1046 10.8955 14 12.0001 14C12.2667 14 12.5212 13.9478 12.7538 13.8531L10.0187 11.7258Z" fill="#0F1729"/><path d="M10.9506 8.13908L15.9995 12.0661C15.9999 12.0441 16.0001 12.022 16.0001 12C16.0001 9.79085 14.2092 7.99999 12.0001 7.99999C11.6369 7.99999 11.285 8.04838 10.9506 8.13908Z" fill="#0F1729"/><path d="M19.7953 12.2045C19.4494 12.8913 19.0626 13.5326 18.6397 14.1195L20.2175 15.3467C20.7288 14.6456 21.1849 13.8917 21.5816 13.104L21.6033 13.0611C21.6946 12.881 21.8125 12.6485 21.8652 12.3618C21.9072 12.1339 21.9072 11.8661 21.8652 11.6381C21.8125 11.3514 21.6946 11.1189 21.6033 10.9389L21.5816 10.896C19.6419 7.04402 16.2803 3.99998 12.0001 3.99998C10.2848 3.99998 8.71714 4.48881 7.32934 5.32257L9.05854 6.66751C9.98229 6.23476 10.9696 5.99998 12.0001 5.99998C15.2329 5.99998 18.0404 8.31058 19.7953 11.7955C19.824 11.8525 19.8453 11.8948 19.8632 11.9316C19.879 11.964 19.8888 11.9853 19.8952 12C19.8888 12.0147 19.879 12.036 19.8632 12.0684C19.8453 12.1052 19.824 12.1474 19.7953 12.2045Z" fill="#0F1729"/></svg>';
			$('.timedUnderAreaOverlay.wi-cta-tab').each(function () {
				var $overlay = $(this);
				if ($overlay.children('.cta-overlay-hide-icon').length) {
					try {
						wiEnsureEvergreenOverlayShowIcon($overlay);
						if (sessionStorage.getItem(wiGetEvergreenOverlayKey($overlay)) === '1') {
							$overlay.hideCTA();
							$('.wi-evergreen-overlay-show-icon[data-overlay-key="' + wiGetEvergreenOverlayKey($overlay) + '"]').css('display', 'flex');
						}
					} catch (e) {}
					return;
				}
				$overlay.prepend('<div class="cta-overlay-hide-icon wi-evergreen-overlay-hide" role="button" aria-label="Hide offer" tabindex="0">' + hideSvg + '</div>');
				wiEnsureEvergreenOverlayShowIcon($overlay);
				try {
					if (sessionStorage.getItem(wiGetEvergreenOverlayKey($overlay)) === '1') {
						$overlay.hideCTA();
						$('.wi-evergreen-overlay-show-icon[data-overlay-key="' + wiGetEvergreenOverlayKey($overlay) + '"]').css('display', 'flex');
					}
				} catch (e) {}
			});
		}
		function wiEnsureEvergreenSidebarHideIcons() {
			$('#webinarSidebar .wi-tab-pane.additional_autoaction_item').each(function () {
				var $pane = $(this);
				$pane.css('position', 'relative');
				if (!$pane.children('.wi-cta-sidebar-hide-icon').length) {
					$pane.prepend('<button type="button" class="wi-cta-sidebar-hide-icon wi-evergreen-sidebar-hide" aria-label="' + ((window.wiJsObj && window.wiJsObj.hideOffer) || 'Hide offer') + '" title="' + ((window.wiJsObj && window.wiJsObj.hideOffer) || 'Hide offer') + '">&times;</button>');
				}
			});
		}
		function wiOpenEvergreenSidebarOnJoinIfNeeded() {
			if (!WI_CTA.evergreenHasSidebarSlot() || !window.WEBINARIGNITION || window.WEBINARIGNITION.wiParticipantSidebarCollapsed) {
				return;
			}
			var $joinHost = $('#webinar-content-container-X');
			if (!$joinHost.length) {
				$joinHost = $('#webinarVideo').parent();
			}
			$joinHost.removeClass('wi-evergreen-sidebar-collapsed');
			WI_CTA.syncEvergreenSidebarToggleFromVisibleTabs();
		}
		function wiEnsureEvergreenSidebarToggle() {
			if (!$('#webinarSidebar').length || !$('#webinarVideo').length) {
				return;
			}
			if (!window.WEBINARIGNITION) {
				window.WEBINARIGNITION = {};
			}
			if (window.WEBINARIGNITION.wiParticipantSidebarCollapsed !== true && window.WEBINARIGNITION.wiParticipantSidebarCollapsed !== false) {
				window.WEBINARIGNITION.wiParticipantSidebarCollapsed = false;
			}
			var $host = $('#webinar-content-container-X');
			var $existing = $('.sidebar-toggle-container').first();
			if ($existing.length && $host.length && $existing.parent().is($host)) {
				WI_CTA.syncEvergreenSidebarToggleFromVisibleTabs();
				// D3: an existing toggle (server-rendered room button, or markup from an earlier
				// render) gets the same honest aria + keyboard normalisation.
				wiSyncEvergreenSidebarToggleA11y();
				if (typeof window.wiScheduleLiveSidebarToggleEdgeSync === 'function') {
					window.wiScheduleLiveSidebarToggleEdgeSync();
				} else {
					wiSyncEvergreenSidebarToggleEdge();
				}
				if (!$('body').data('wiEvergreenSidebarToggleEdgeBound')) {
					$('body').data('wiEvergreenSidebarToggleEdgeBound', 1);
					$(window).on('resize.wiEvergreenSidebarToggleEdge orientationchange.wiEvergreenSidebarToggleEdge', function () {
						window.requestAnimationFrame(wiSyncEvergreenSidebarToggleEdge);
					});
				}
				wiOpenEvergreenSidebarOnJoinIfNeeded();
				return;
			}
			if (!$('.sidebar-toggle-container').length) {
				// D3 — a real <button>, exactly like the room's server-rendered toggle
				// (inc/lp/webinar-modern.php): that is what makes it focusable and Enter/Space
				// operable without any key handler. It used to be a <div> with no role and no
				// aria-expanded, so screen readers saw an unlabelled box that could not be reached
				// by keyboard.
				var toggleHtml = '<button type="button" class="sidebar-toggle-container wi-evergreen-sidebar-toggle" aria-label="Toggle sidebar" aria-expanded="false" aria-controls="webinarSidebar"><svg id="sidebarToggleIcon" width="24px" height="24px" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg"><path d="M9 6L15 12L9 18" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg></button>';
				var $host = $('#webinar-content-container-X');
				if (!$host.length) {
					$host = $('#webinarVideo').parent();
				}
				$host.append(toggleHtml);
			}
			$('.sidebar-toggle-container').addClass('wi-evergreen-sidebar-toggle').off('click').on('click.wiEvergreenSidebarToggle', function (e) {
				e.preventDefault();
				e.stopImmediatePropagation();
				wiToggleEvergreenSidebar($(this));
			});
			wiSyncEvergreenSidebarToggleEdge();
			WI_CTA.syncEvergreenSidebarToggleFromVisibleTabs();
			// D3: created (or found) toggle -> role/tabindex where needed + real aria-expanded.
			wiSyncEvergreenSidebarToggleA11y();
			if (!$('body').data('wiEvergreenSidebarToggleEdgeBound')) {
				$('body').data('wiEvergreenSidebarToggleEdgeBound', 1);
				$(window).on('resize.wiEvergreenSidebarToggleEdge orientationchange.wiEvergreenSidebarToggleEdge', function () {
					window.requestAnimationFrame(wiSyncEvergreenSidebarToggleEdge);
				});
			}
			wiOpenEvergreenSidebarOnJoinIfNeeded();
		}
		function wiSyncEvergreenSidebarToggleEdge() {
			var host = document.getElementById('webinar-content-container-X');
			var sidebar = document.getElementById('webinarSidebar');
			var toggle = document.querySelector('.sidebar-toggle-container');
			if (!host || !toggle) {
				return;
			}
			var toggleWidth = toggle.getBoundingClientRect().width || 42;
			var sidebarOpen = sidebar && !host.classList.contains('wi-evergreen-sidebar-collapsed') && sidebar.classList.contains('wi-col-lg-3') && !toggle.classList.contains('showOnVideo');
			var sidebarWidth = 0;
			if (sidebarOpen) {
				sidebarWidth = sidebar.getBoundingClientRect().width || 0;
			}
			host.style.setProperty('--wi-evergreen-sidebar-toggle-closed-right', '-' + Math.round(toggleWidth / 2) + 'px');
			if (sidebarOpen && sidebarWidth > toggleWidth) {
				var rightPx = Math.max(0, Math.round(sidebarWidth - (toggleWidth / 2)));
				host.style.setProperty('--wi-evergreen-sidebar-toggle-right', rightPx + 'px');
				host.style.setProperty('--wi-sidebar-toggle-right', rightPx + 'px');
			} else if (sidebarOpen) {
				host.style.removeProperty('--wi-evergreen-sidebar-toggle-right');
				host.style.removeProperty('--wi-sidebar-toggle-right');
			} else {
				host.style.removeProperty('--wi-evergreen-sidebar-toggle-right');
			}
		}
		window.wiSyncEvergreenSidebarToggleEdge = wiSyncEvergreenSidebarToggleEdge;
		function wiToggleEvergreenSidebar($toggle) {
			var $sidebar = $('#webinarSidebar');
			var $video = $('#webinarVideo');
			var $icon = $('#sidebarToggleIcon');
			var $host = $('#webinar-content-container-X');
			if (!$host.length) {
				$host = $sidebar.parent();
			}
			if ($host.hasClass('wi-evergreen-sidebar-collapsed')) {
				$host.removeClass('wi-evergreen-sidebar-collapsed');
				$sidebar.addClass('wi-col-lg-3');
				$video.addClass('wi-col-lg-9');
				$video.css({ flex: '', maxWidth: '', width: '' });
				$sidebar.css({ flex: '', maxWidth: '', width: '', paddingLeft: '', paddingRight: '', transform: '', overflow: '', pointerEvents: '' });
				$toggle.removeClass('showOnVideo');
				$icon.html('<path d="M9 6L15 12L9 18" stroke="#000000" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>');
			} else {
				$host.addClass('wi-evergreen-sidebar-collapsed');
				$sidebar.removeClass('wi-col-lg-3');
				$video.removeClass('wi-col-lg-9');
				$video.css({ flex: '0 0 100%', maxWidth: '100%', width: '100%' });
				$sidebar.css({ flex: '0 0 0', maxWidth: '0', width: '0', paddingLeft: '0', paddingRight: '0', transform: 'translateX(calc(100% + 48px))', overflow: 'hidden', pointerEvents: 'none' });
				$toggle.addClass('showOnVideo');
				$icon.html('<path d="M15 6L9.21261 11.7874V11.7874C9.09519 11.9048 9.09519 12.0952 9.21261 12.2126V12.2126L15 18" stroke="#000000" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>');
			}
			if (window.WEBINARIGNITION) {
				window.WEBINARIGNITION.wiParticipantSidebarCollapsed = $host.hasClass('wi-evergreen-sidebar-collapsed');
			}
			WI_CTA.syncEvergreenSidebarToggleFromVisibleTabs();
		}
		wiEnsureEvergreenOverlayHideIcons();
		wiEnsureEvergreenSidebarHideIcons();
		wiEnsureEvergreenSidebarToggle();
		$(window).on('wi_webinar_refresh.wiEvergreenSidebarToggle', function () {
			if (!$('.sidebar-toggle-container.wi-evergreen-sidebar-toggle').length) {
				return;
			}
			var resync = function () {
				WI_CTA.syncEvergreenSidebarToggleFromVisibleTabs();
			};
			setTimeout(resync, 0);
			setTimeout(resync, 120);
			setTimeout(resync, 400);
		});
		$(document).on('click', '.timedUnderAreaOverlay .wi-evergreen-overlay-hide', function (e) {
			e.preventDefault();
			e.stopPropagation();
			var $overlay = $(this).closest('.timedUnderAreaOverlay');
			try {
				sessionStorage.setItem(wiGetEvergreenOverlayKey($overlay), '1');
			} catch (ex) {}
			$overlay.hideCTA();
			$('.wi-evergreen-overlay-show-icon[data-overlay-key="' + wiGetEvergreenOverlayKey($overlay) + '"]').css('display', 'flex');
		});
		$(document).on('click', '.wi-evergreen-overlay-show-icon', function (e) {
			e.preventDefault();
			e.stopPropagation();
			var key = $(this).data('overlay-key');
			var $overlay = $('.timedUnderAreaOverlay.wi-cta-tab').filter(function () {
				return wiGetEvergreenOverlayKey($(this)) === key;
			}).first();
			try {
				sessionStorage.removeItem(key);
			} catch (ex) {}
			if ($overlay.length) {
				$overlay.showCTA();
				$overlay.css({ visibility: 'visible', zIndex: '110', display: 'block' }).addClass('active');
			}
			$(this).hide();
		});
		$(document).on('click', '#webinarSidebar .wi-evergreen-sidebar-hide', function (e) {
			e.preventDefault();
			e.stopPropagation();
			var $toggle = $('.sidebar-toggle-container').first();
			if ($toggle.length && $('#webinarSidebar').hasClass('wi-col-lg-3')) {
				wiToggleEvergreenSidebar($toggle);
			}
		});
		$(document).on('click', '.wi-evergreen-sidebar-toggle', function () {
			wiToggleEvergreenSidebar($(this));
		});
		// Timed overlay CTAs start hidden until their scheduled wi_cta_show. An "Always Show CTA"
		// (auto_action != 'time') has no schedule event, so it must stay visible — .wi-cta-always-show
		// is skipped here and keeps its server-rendered 'active' class.
		$('.timedUnderAreaOverlay').not('.wi-cta-always-show').css({ visibility: 'hidden', zIndex: -1, display: 'none' }).removeClass('active');
		// Ensure overlay iframes have scrolling=auto so browsers don't apply overflow:clip.
		$('.timedUnderAreaOverlay iframe').each(function() {
			if ( ! this.getAttribute('scrolling') ) {
				this.setAttribute('scrolling', 'auto');
			}
		});
	});
})(jQuery);
