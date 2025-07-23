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

	jQuery.expr.pseudos.parents = function (a, i, m) {
		return jQuery(a).parents(m[3]).length < 1;
	};

	(function ($) {
		if ( $.trim(lead_info) !== '' && ( $is_webinar_page || $is_alt_webinar_page ) ) {
			
			$(window).on('beforeunload', function(e) {
				e.preventDefault();
				webinarignition_mark_lead_status('complete');

				return null;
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
					var data = {
						action: 'webinarignition_track_view',
						security:nonce, 
						id: webinar.id,
						page: "live"
					};
					$.post(ajaxurl, data, function (results) {
					});
				}
			}
			// Track +1 Total
			var data = {
				action: 'webinarignition_track_view_total',
				security:nonce, 
				id: webinar.id,
				page: "live"
			};
			$.post(ajaxurl, data, function (results) {
			});
		}

		// VIDEO FIXES:
		$(".ctaArea").find("embed, object").height(518).width(920);

		var $lead_id               = window.WEBINARIGNITION.lead_id; 
		var $is_auto_login_enabled = window.WEBINARIGNITION.is_auto_login_enabled;
		var $is_user_registered = window.WEBINARIGNITION.is_user_registered;
		
		if ( ( $is_user_registered || ! $is_auto_login_enabled ) && ( $is_webinar_page || $is_alt_webinar_page ) )  {
			if (typeof $.cookie === "function") {
				// Track Event Attendance
				$checkCookie = $.cookie('we-trk-' + webinar.id );
				// Post & Track
				$.post(ajaxurl, {
					action: 'webinarignition_update_view_status',
					security: nonce, 
					id: webinar.id, 
					lead_id: $lead_id 
				});
			}

			if ( lead_info !== '' ) { 
				webinarignition_mark_lead_status('attending');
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
		// Polling For Live Broadcast Message

		function setBackgroundTransparency(element, transparency) {
			// Ensure transparency is between 0 and 100
			transparency = Math.max(0, Math.min(100, transparency));
			
			// Convert transparency to a scale from 0 (fully opaque) to 1 (fully transparent)
			let alpha = 1 - (transparency / 100);
			
			// Get the current background color of the element
			let currentBgColor = $(element).css("background-color");
			
			// If the current background color is not rgba, convert it
			if (currentBgColor && !currentBgColor.includes("rgba")) {
				let rgb = currentBgColor.match(/\d+/g); // Extract RGB values
				if (rgb && rgb.length >= 3) {
					currentBgColor = `rgba(${rgb[0]}, ${rgb[1]}, ${rgb[2]}, ${alpha})`;
				} else {
					// Fallback to black if background color is undefined or invalid
					currentBgColor = `rgba(0, 0, 0, ${alpha})`;
				}
			} else {
				// Update the alpha value if it's already rgba
				currentBgColor = currentBgColor.replace(/[\d\.]+\)$/g, alpha + ")");
			}
		
			// Apply the new background color with transparency
			$(element).css("background-color", currentBgColor);
		}
		var displayedCTAs = {};
		if ( webinar.hasOwnProperty( 'webinar_date') && webinar.hasOwnProperty( 'live_stats') ) { 
			if ( 'AUTO' !== webinar.webinar_date && 'disabled' !== webinar.live_stats ) {
				for (let i = 0; i < sessionStorage.length; i++) {
					const key = sessionStorage.key(i);
					if (key.startsWith('hash')) {
					  sessionStorage.removeItem(key);
					  // Since we've changed the storage length, we need to adjust i
					  i--;
					}
				}

				
				$('body').on('click', '.cta-status-bar', function() {
					let upperBar = $('#cta-controls-bar');
					let icon = $('#sidebarToggleIconU');
					
					if (upperBar.hasClass('bar-closed')) {
						// Opening - animate to full height
						upperBar.removeClass('bar-closed').animate({
							height: upperBar.get(0).scrollHeight + 'px',
							opacity: 1
						}, 300);
						// Show up arrow
						icon.html(
							'<path d="M484.136 328.473 264.988 109.329c-5.064-5.064-11.816-7.844-19.172-7.844-7.208 0-13.964 2.78-19.02 7.844L7.852 328.265C2.788 333.333 0 340.089 0 347.297s2.784 13.968 7.852 19.032l16.124 16.124c5.064 5.064 11.824 7.86 19.032 7.86s13.964-2.796 19.032-7.86l183.852-183.852 184.056 184.064c5.064 5.06 11.82 7.852 19.032 7.852 7.208 0 13.96-2.792 19.028-7.852l16.128-16.132c10.488-10.492 10.488-27.568 0-38.06z" fill="#000000" opacity="1" data-original="#000000" class=""></path>'
						);
					} else {
						// Closing - animate to 0 height
						upperBar.animate({
							height: '0px',
							opacity: 0
						}, 300, function() {
							upperBar.addClass('bar-closed');
						});
						// Show down arrow
						icon.html(
							'<path d="M225.923 354.706c-8.098 0-16.195-3.092-22.369-9.263L9.27 151.157c-12.359-12.359-12.359-32.397 0-44.751 12.354-12.354 32.388-12.354 44.748 0l171.905 171.915 171.906-171.909c12.359-12.354 32.391-12.354 44.744 0 12.365 12.354 12.365 32.392 0 44.751L248.292 345.449c-6.177 6.172-14.274 9.257-22.369 9.257z" fill="#000000" opacity="1" data-original="#000000" class=""></path>'
						);
					}
				});

				$('body').on('click', '.settings-icon-air', function(e) {
					e.preventDefault();
					window.open(`${webinar.webinar_permalink}?console`, '_blank');
				})


				// Add this code where you initialize your webinar room scripts
				function initializeCTAControls() {
					// if (!current_user_can('administrator')) return;
					const userRoles = window.WEBINARIGNITION.current_user.roles;
					const isAdmin = 
					(Array.isArray(userRoles) && userRoles.includes('administrator')) || // Array case
					Object.values(userRoles).includes('administrator') || // Object values case
					userRoles.administrator; // Direct key case

					// Create the control bar container
					const controlBar = `
						<div id="cta-controls-bar">
							<div id="cta-toggle-container"></div>
						</div>
						<div class="toggle-icon-container">
							<div class="down-icon cta-status-bar">
								<svg id="sidebarToggleIconU" xmlns="http://www.w3.org/2000/svg" version="1.1" xmlns:xlink="http://www.w3.org/1999/xlink" width="21" height="21" x="0" y="0" viewBox="0 0 451.847 451.847" style="enable-background:new 0 0 512 512" xml:space="preserve" class="">
									<g>
										<path d="M484.136 328.473 264.988 109.329c-5.064-5.064-11.816-7.844-19.172-7.844-7.208 0-13.964 2.78-19.02 7.844L7.852 328.265C2.788 333.333 0 340.089 0 347.297s2.784 13.968 7.852 19.032l16.124 16.124c5.064 5.064 11.824 7.86 19.032 7.86s13.964-2.796 19.032-7.86l183.852-183.852 184.056 184.064c5.064 5.06 11.82 7.852 19.032 7.852 7.208 0 13.96-2.792 19.028-7.852l16.128-16.132c10.488-10.492 10.488-27.568 0-38.06z" fill="#000000" opacity="1" data-original="#000000" class=""></path>
									</g>
								</svg>
							</div>
							<div class="settings-icon-air">
								<svg xmlns="http://www.w3.org/2000/svg" version="1.1" xmlns:xlink="http://www.w3.org/1999/xlink" width="22" height="22" x="0" y="0" viewBox="0 0 682.667 682.667" style="enable-background:new 0 0 512 512" xml:space="preserve" class=""><g><defs><clipPath id="a" clipPathUnits="userSpaceOnUse"><path d="M0 512h512V0H0Z" fill="#000000" opacity="1" data-original="#000000"></path></clipPath></defs><g clip-path="url(#a)" transform="matrix(1.33333 0 0 -1.33333 0 682.667)"><path d="M0 0a191.783 191.783 0 0 0 49.719-20.638l15.688 15.69a32.121 32.121 0 0 0 22.727 9.415 32.116 32.116 0 0 0 22.718-9.415l22.718-22.719a32.11 32.11 0 0 0 9.415-22.718 32.113 32.113 0 0 0-9.415-22.726L117.881-88.8a191.838 191.838 0 0 0 20.638-49.719h22.147c17.746 0 32.134-14.388 32.134-32.133v-32.134c0-17.745-14.388-32.133-32.134-32.133h-22.147a191.831 191.831 0 0 0-20.638-49.718l15.689-15.689a32.117 32.117 0 0 0 9.415-22.727 32.11 32.11 0 0 0-9.415-22.718l-22.718-22.718a32.112 32.112 0 0 0-22.718-9.415 32.117 32.117 0 0 0-22.727 9.415L49.719-352.8A191.78 191.78 0 0 0 0-373.437v-22.148c0-17.746-14.388-32.134-32.134-32.134h-32.133c-17.746 0-32.133 14.388-32.133 32.134v22.148a191.78 191.78 0 0 0-49.719 20.637l-15.689-15.689a32.115 32.115 0 0 0-22.726-9.415 32.108 32.108 0 0 0-22.718 9.415l-22.719 22.718a32.114 32.114 0 0 0-9.415 22.718 32.121 32.121 0 0 0 9.415 22.727l15.69 15.689a191.796 191.796 0 0 0-20.638 49.718h-22.147c-17.746 0-32.134 14.388-32.134 32.133v32.134c0 17.745 14.388 32.133 32.134 32.133h22.147A191.803 191.803 0 0 0-214.281-88.8l-15.69 15.689a32.117 32.117 0 0 0-9.415 22.726 32.114 32.114 0 0 0 9.415 22.718l22.719 22.719a32.112 32.112 0 0 0 22.718 9.415 32.119 32.119 0 0 0 22.726-9.415l15.689-15.69A191.783 191.783 0 0 0-96.4 0v22.148c0 17.746 14.387 32.133 32.133 32.133h32.133C-14.388 54.281 0 39.894 0 22.148Z" style="stroke-width:30;stroke-linecap:round;stroke-linejoin:round;stroke-miterlimit:10;stroke-dasharray:none;stroke-opacity:1" transform="translate(304.2 442.719)" fill="none" stroke="#000000" stroke-width="30" stroke-linecap="round" stroke-linejoin="round" stroke-miterlimit="10" stroke-dasharray="none" stroke-opacity="" data-original="#000000"></path><path d="M0 0c53.205 0 96.4-43.195 96.4-96.4 0-53.204-43.195-96.4-96.4-96.4-53.205 0-96.4 43.196-96.4 96.4C-96.4-43.195-53.205 0 0 0Z" style="stroke-width:30;stroke-linecap:round;stroke-linejoin:round;stroke-miterlimit:10;stroke-dasharray:none;stroke-opacity:1" transform="translate(256 352.4)" fill="none" stroke="#000000" stroke-width="30" stroke-linecap="round" stroke-linejoin="round" stroke-miterlimit="10" stroke-dasharray="none" stroke-opacity="" data-original="#000000"></path></g></g></svg>
							</div>
						</div>
					`;
					
					$('#cta-toggle-parent-container').append(controlBar);
					
				}

				// Function to update the toggle buttons
				function updateCTAControls(liveCtas) {
					const toggleContainer = $('#cta-toggle-container');
					 // Store current states for comparison
    				const currentStates = {};
					toggleContainer.find('.cta-toggle').each(function() {
						const ctaId = $(this).data('cta-id');
						currentStates[ctaId] = {
							position: $(this).find('.toggle-btn').data('tooltip'),
							active: $(this).find('.toggle-btn').hasClass('active')
						};
					});
				
					// Only empty if we need to rebuild
					let needsUpdate = false;
					const ctaIds = Object.keys(liveCtas);

					 // First check if we need to update anything
					for (const ctaId in liveCtas) {
						if (liveCtas.hasOwnProperty(ctaId)) {
							const cta = liveCtas[ctaId];
							const isActive = cta.air_toggle === "on";
							const positionText = (cta.cta_position === 'overlay' ? '(overlay)' : '(sidebar)').trim();
							
							if (!currentStates[ctaId] || 
								currentStates[ctaId].position !== positionText || 
								currentStates[ctaId].active !== isActive) {
								needsUpdate = true;
								break;
							}
						}
					}
					// Only update if something changed
					if (!needsUpdate && ctaIds.length === Object.keys(currentStates).length) {
						return; // No changes needed
					}

					toggleContainer.empty();
					
					for (const ctaId in liveCtas) {
						if (liveCtas.hasOwnProperty(ctaId)) {
							const cta = liveCtas[ctaId];
							const isActive = cta.air_toggle === "on";
							
							const positionText = (cta.cta_position === 'overlay' ? '(overlay)' : '(sidebar)').trim();
							const tab_text = cta.tab_text || 'No tab found.';
							const ctaIds = Object.keys(liveCtas);
							const isLastCTA = ctaId === ctaIds[ctaIds.length - 1];
							const toggleButton = `
								<div class="cta-toggle"  data-cta-id="${ctaId}">
									<button class="toggle-btn tooltip-btn ${isActive ? 'active' : ''}" 
											style="padding: 5px 10px; background: ${isActive ? 'rgba(76,175,80,0.5)' : 'rgba(244,67,54,0.5)'}; 
												color: white; border: none; border-radius: 8px; cursor: pointer;" data-tooltip="${positionText}" data-status="${isActive ? 'on' : 'off'}">
												<span>	${ctaId}. ${tab_text} </span>
									</button>
								</div>
								${!isLastCTA ? '<hr class="hr-line-on-off">' : ''}
							`;
							
							toggleContainer.append(toggleButton);
						}
					}
				}

				// Handle toggle button clicks
				$(document).on('click', '.toggle-btn', function() {
					const button = $(this);
					const ctaId = button.closest('.cta-toggle').data('cta-id');
					const isCurrentlyActive = button.hasClass('active');
					
					// Toggle the state
					const newState = isCurrentlyActive ? 'off' : 'on';
					
					// Send AJAX request to update the CTA state
					$.ajax({
						url: ajaxurl, // Make sure ajaxurl is defined in your WordPress environment
						method: 'GET',
						data: {
							action: 'webinarignition_update_cta_state',
							id: webinar.id,
							cta_id: ctaId,
							new_state: newState,
							security: nonce // Make sure this nonce is defined
						},
						success: function(response) {
							if (response.success) {
								// Update button appearance
								button.toggleClass('active');
								// button.text(newState === 'on' ? 'ON' : 'OFF');
								button.css('background', newState === 'on' ? 'rgba(76,175,80,0.5)' : 'rgba(244,67,54,0.5)');
								
								// Update the liveCtas object to reflect the change
								if (window.liveCtas && window.liveCtas[ctaId]) {
									window.liveCtas[ctaId].air_toggle = newState;
								}
							} else {
								console.error('Failed to update CTA state:', response.data);
							}
						},
						error: function(xhr, status, error) {
							console.error('AJAX error:', error);
						}
					});
				});

				initializeCTAControls();
				function pollWebinarStatus(options) {
					// Merge custom options with defaults
					var settings = $.extend({
						method: 'GET',
						dataType: 'json',
						interval: 1000, // Default interval of 1 second
						data: {},
						url: ajaxurl
					}, options);

					function getCTAHash(ctaId) {
						return sessionStorage.getItem(`hash${ctaId}`) || '';
					}
					
					// Helper function to set a CTA's hash in sessionStorage
					function setCTAHash(ctaId, hash) {
						sessionStorage.setItem(`hash${ctaId}`, hash);
					}
					
					// Helper function to remove a CTA's hash from sessionStorage
					function removeCTAHash(ctaId) {
						sessionStorage.removeItem(`hash${ctaId}`);
					}					
				
					function poll() {
						$.ajax({
							url: settings.url,
							method: settings.method,
							dataType: settings.dataType,
							data: settings.data,
							success: function(jsonString) {
								if (jsonString.hasOwnProperty('success') && jsonString.success === false && jsonString.data.message == 'Invalid nonce' && $is_webinar_page) {
									location.reload();
								}
								// Parse the response if necessary (assuming JSON is not already parsed)
								var jsonobj = typeof jsonString === "string" ? JSON.parse(jsonString) : jsonString;
								var orderBTN = $("#orderBTN");
								// var hash = sessionStorage.getItem('hash');
								if(jsonobj.webinar_closed ==='YES'){
									window.location.reload();
								}
								var liveCtas = jsonobj.live_ctas || {};
								var ctaIdsToUpdate = new Set();
								updateCTAControls(liveCtas);

								var currentCTAs = {};
								for (var ctaId in liveCtas) {
									currentCTAs[ctaId] = true;
									var cta = liveCtas[ctaId];
									var storedHash = getCTAHash(ctaId);
									var currentHash = cta.hash;
									
									// If hash doesn't exist or has changed, mark for update
									if (!storedHash || storedHash !== currentHash) {
										ctaIdsToUpdate.add(ctaId);
										setCTAHash(ctaId, currentHash); // Update stored hash
									}
								}
								 // Then find any CTAs that were displayed but are no longer in the response
								for (var displayedId in displayedCTAs) {
									if (!currentCTAs[displayedId]) {
										// Remove overlay CTA if exists
										$(`#overlayCta${displayedId}`).remove();
										
										// Remove outer/tab CTA if exists
										$(`#tab-cta-sidebar-tab${displayedId}`).closest('.wi-nav-item').remove();
										$(`#tab-new-tab-content${displayedId}`).remove();
										
										// Update UI after removal
										const navItems = $('#webinarTabs .wi-nav-item .wi-nav-link');
										const hasActive = navItems.hasClass('active');
										if (!hasActive && navItems.length > 0) {
											setTimeout(() => {
												navItems.first().click();
												let navItemFirstContent = navItems.first().attr('id').replace(/-tab$/, '');
												$(`#${navItemFirstContent}`).addClass('active');
											}, 1000);
										}
										
										// Remove from tracking
										delete displayedCTAs[displayedId];
										removeCTAHash(displayedId);
									}
								}

								// Loop through each CTA in the liveCtas object
								if (Object.keys(liveCtas).length > 0) {
									for (var ctaId in liveCtas) {
										if (liveCtas.hasOwnProperty(ctaId) ) {
											displayedCTAs[ctaId] = true;
											var cta = liveCtas[ctaId]; // Get the current CTA

											// Extract CTA properties
											var liveCtaPosition = cta.cta_position;
											var btnColorA = getTextColorFromBgColor(cta.button_color);
											// Handle overlay position
											if (liveCtaPosition === 'overlay') {
												if(ctaIdsToUpdate.has(ctaId)){
													if (cta.air_toggle === "on") {
														if ($("#webinarTabs").length == 0) {
															$("#webinarVideo").removeClass("wi-col-lg-9");
															$("#webinarSidebar").removeClass("wi-col-12");
														}
														var buttonHTML = '<a href="' + cta.button_url + '" target="_blank" class="large radius button success addedArrow replayOrder wiButton wiButton-lg wiButton-block wi-live-btn" style="background-color:' + cta.button_color + ';color:' + btnColorA + ';border: 1px solid rgba(0,0,0,0.20);">' + cta.button_text + '</a>';
														var overlayCTA = `
																			<div id="overlayCta${ctaId}">
																				<div class="cta-overlay-show-icon" data-cta-id="${ctaId}">
																					<svg fill="#000000" width="38px" height="38px" viewBox="0 0 64 64" version="1.1" xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" xml:space="preserve" xmlns:serif="http://www.serif.com/" style="fill-rule:evenodd;clip-rule:evenodd;stroke-linejoin:round;stroke-miterlimit:2;">
																						<g id="eye">
																							<path d="M32.513,13.926c10.574,0.15 19.141,9.894 23.487,18.074c0,0 -1.422,2.892 -2.856,4.895c-0.694,0.969 -1.424,1.913 -2.191,2.826c-0.547,0.65 -1.112,1.283 -1.698,1.898c-5.237,5.5 -12.758,9.603 -20.7,8.01c-8.823,-1.77 -15.732,-9.498 -20.058,-17.629c0,0 1.248,-2.964 2.69,-4.964c0.646,-0.897 1.324,-1.77 2.034,-2.617c0.544,-0.649 1.108,-1.282 1.691,-1.897c4.627,-4.876 10.564,-8.63 17.601,-8.596Zm-0.037,4c-5.89,-0.022 -10.788,3.267 -14.663,7.35c-0.527,0.555 -1.035,1.127 -1.527,1.713c-0.647,0.772 -1.265,1.569 -1.854,2.386c-0.544,0.755 -1.057,1.805 -1.451,2.59c3.773,6.468 9.286,12.323 16.361,13.742c6.563,1.317 12.688,-2.301 17.016,-6.846c0.529,-0.555 1.04,-1.128 1.534,-1.715c0.7,-0.833 1.366,-1.694 1.999,-2.579c0.557,-0.778 1.144,-1.767 1.588,-2.567c-3.943,-6.657 -10.651,-13.944 -19.003,-14.074Z"/>
																							<path d="M32.158,23.948c4.425,0 8.018,3.593 8.018,8.017c0,4.425 -3.593,8.017 -8.018,8.017c-4.424,0 -8.017,-3.592 -8.017,-8.017c0,-4.424 3.593,-8.017 8.017,-8.017Zm0,4.009c2.213,0 4.009,1.796 4.009,4.008c0,2.213 -1.796,4.009 -4.009,4.009c-2.212,0 -4.008,-1.796 -4.008,-4.009c0,-2.212 1.796,-4.008 4.008,-4.008Z"/>
																						</g>
																					</svg>
																				</div>
																				<div class="timedUnderArea test-7 hippopotemus" id="orderBTN${ctaId}" style="width: ${
																					cta.box_width === '100%' ? '97%' : cta.box_width
																				}; display: none;margin:auto;">
																					<div class="cta-overlay-hide-icon" data-cta-id="${ctaId}">
																						<svg width="38px" height="38px" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
																							<path fill-rule="evenodd" clip-rule="evenodd" d="M3.61399 4.21063C3.17804 3.87156 2.54976 3.9501 2.21069 4.38604C1.87162 4.82199 1.95016 5.45027 2.38611 5.78934L4.66386 7.56093C3.78436 8.54531 3.03065 9.68043 2.41854 10.896L2.39686 10.9389C2.30554 11.1189 2.18764 11.3514 2.1349 11.6381C2.09295 11.8661 2.09295 12.1339 2.1349 12.3618C2.18764 12.6485 2.30554 12.881 2.39686 13.0611L2.41854 13.104C4.35823 16.956 7.71985 20 12.0001 20C14.2313 20 16.2129 19.1728 17.8736 17.8352L20.3861 19.7893C20.8221 20.1284 21.4503 20.0499 21.7894 19.6139C22.1285 19.178 22.0499 18.5497 21.614 18.2106L3.61399 4.21063ZM16.2411 16.5654L14.4434 15.1672C13.7676 15.6894 12.9201 16 12.0001 16C9.79092 16 8.00006 14.2091 8.00006 12C8.00006 11.4353 8.11706 10.898 8.32814 10.4109L6.24467 8.79044C5.46659 9.63971 4.77931 10.6547 4.20485 11.7955C4.17614 11.8525 4.15487 11.8948 4.13694 11.9316C4.12114 11.964 4.11132 11.9853 4.10491 12C4.11132 12.0147 4.12114 12.036 4.13694 12.0684C4.15487 12.1052 4.17614 12.1474 4.20485 12.2045C5.9597 15.6894 8.76726 18 12.0001 18C13.5314 18 14.9673 17.4815 16.2411 16.5654ZM10.0187 11.7258C10.0064 11.8154 10.0001 11.907 10.0001 12C10.0001 13.1046 10.8955 14 12.0001 14C12.2667 14 12.5212 13.9478 12.7538 13.8531L10.0187 11.7258Z" fill="#0F1729"/>
																							<path d="M10.9506 8.13908L15.9995 12.0661C15.9999 12.0441 16.0001 12.022 16.0001 12C16.0001 9.79085 14.2092 7.99999 12.0001 7.99999C11.6369 7.99999 11.285 8.04838 10.9506 8.13908Z" fill="#0F1729"/>
																							<path d="M19.7953 12.2045C19.4494 12.8913 19.0626 13.5326 18.6397 14.1195L20.2175 15.3467C20.7288 14.6456 21.1849 13.8917 21.5816 13.104L21.6033 13.0611C21.6946 12.881 21.8125 12.6485 21.8652 12.3618C21.9072 12.1339 21.9072 11.8661 21.8652 11.6381C21.8125 11.3514 21.6946 11.1189 21.6033 10.9389L21.5816 10.896C19.6419 7.04402 16.2803 3.99998 12.0001 3.99998C10.2848 3.99998 8.71714 4.48881 7.32934 5.32257L9.05854 6.66751C9.98229 6.23476 10.9696 5.99998 12.0001 5.99998C15.2329 5.99998 18.0404 8.31058 19.7953 11.7955C19.824 11.8525 19.8453 11.8948 19.8632 11.9316C19.879 11.964 19.8888 11.9853 19.8952 12C19.8888 12.0147 19.879 12.036 19.8632 12.0684C19.8453 12.1052 19.824 12.1474 19.7953 12.2045Z" fill="#0F1729"/>
																						</svg>
																					</div>
																					<div id="orderBTNCopy${ctaId}">`;
																					if( cta.showHTML && cta.showHTML !== '') {
																						overlayCTA += cta.showHTML;
																					}
																					overlayCTA += `
																					</div>`;
	
																					if (cta.button_url && cta.button_url.trim() !== '') {
																					overlayCTA += `	<div id="orderBTNArea${ctaId}">
																							${buttonHTML}
																						</div>`;
																					}
																					
																			overlayCTA += `	</div>
																			</div>`;
	
														var existingCTA = $(`#overlayCta${ctaId}`);
														if (existingCTA.length) {
															// Update the existing CTA
															existingCTA.replaceWith(overlayCTA);
														} else {
															// Append the new CTA
															if ($('.webinarVideoCTA .ctaArea').length) {
																$('.webinarVideoCTA .ctaArea').append(overlayCTA);
															} else {
																console.error("Target element '.webinarVideoCTA .ctaArea' not found in the DOM.");
															}
														}
														
														var orderBTN = $("#orderBTN"+ctaId);
														var boxAlignment = cta.box_alignment;
														var $timedUnderArea = $(`#overlayCta${ctaId} .timedUnderArea.test-7.hippopotemus`);
														// $timedUnderArea.css("display", "flex");  
														$timedUnderArea.css("flex-direction", "column");
	
														// Set box alignment
														if (boxAlignment && boxAlignment.trim() === "flex-end") {
															$timedUnderArea.css({
																'right': '10px',
																'left': 'auto'
															});
														} else if (boxAlignment && boxAlignment.trim() === "flex-start") {
															$timedUnderArea.css({
																'left': '10px',
																'margin': '0'
															});
														} else if (boxAlignment && boxAlignment.trim() === "center") {
															$timedUnderArea.css({
																'margin': 'auto',
																'left': '0',
																'right': '0'
															});
														} else {
															$timedUnderArea.css({
																'margin': 'auto',
																'left': '0',
																'right': '0'
															});
														}
														// Set background transparency
														setBackgroundTransparency(".timedUnderArea.test-7", cta.bg_transparency);
														// Show the CTA
														$('#webinarVideoCTA').addClass('webinarVideoCTAActive');
														orderBTN.show();
	
														// Show the CTA container
														if(jsonobj.box_width === '100%'){
															$('.timedUnderArea.test-7.hippopotemus').css('width', '97%');
														}else{
															$('.timedUnderArea.test-7.hippopotemus').css('width', jsonobj.box_width);
														}
	
														// Handle iframes
														$(`#orderBTNCopy${ctaId} iframe`).on("load", function () {
															let parentHeight = $('.webinarVideo').height();
															// this.style.height = (parentHeight - 132) + "px";
															var iframeDocument = this.contentDocument || this.contentWindow.document;
															if (iframeDocument) {
																var htmlElement = iframeDocument.documentElement;
																htmlElement.style.setProperty("margin-top", "0px", "important");
																htmlElement.style.setProperty("height", `${parentHeight-132}px`, "important");
															}
														});
	
														// Clean up existing tabs and content
														if ($("#webinarTabs li").length > 0) {
															$("#tab-new-tab-content"+ctaId).remove();
															$("#tab-cta-sidebar-tab"+ctaId).closest("li").remove();
															$("#new-live-content"+ctaId).remove();
															$("#webinarTabs .wi-nav-link")
																.removeClass("active")
																.attr("aria-selected", "false");
															$("#webinarTabs .wi-nav-link:first").addClass("active").attr("aria-selected", "true");
															$(".wi-tab-content .wi-tab-pane").removeClass("active");
															$(".wi-tab-content .wi-tab-pane:first").addClass("active");
														} else {
															$("#webinarSidebar").remove();
															$("#webinarVideo")[0].classList.remove('wi-col-lg-9');
														}
														if (cta.hash) {
															sessionStorage.setItem(`hash${cta.ctaId}`, cta.hash);
														}
	
													} else if (cta.air_toggle === "off") {
														if (cta.hash) {
															sessionStorage.setItem(`hash${cta.ctaId}`, cta.hash);
														}
														$(`#overlayCta${ctaId}`).remove();
													}
												}
											}
											// Handle outer position
											else if (liveCtaPosition === 'outer') {
												var tabText = cta.tab_text;
												if (cta.air_toggle === "on" && ctaIdsToUpdate.has(ctaId)) {

													$("#overlayCta"+ctaId).remove();
													// Handle sidebar and tabs
													if ($("#webinarSidebar").length) {
														if ($("#webinarTabs").length) {
															var webinarVideoElement = document.getElementById("webinarVideo");
															webinarVideoElement.classList.add("wi-col-lg-9");
															var sidebar = document.getElementById("webinarSidebar");
															sidebar.classList.add("wi-col-lg-3");
	
															// Check if the tab already exists
															if (!$("#tab-cta-sidebar-tab"+ctaId).length) {
																// Create the new tab
																var newTab = `
																	<li class="wi-nav-item nav-item">
																		<a class="wi-nav-link nav-link active tab-new-tab-content-new" id="tab-cta-sidebar-tab${ctaId}" data-toggle="tab" href="#tab-new-tab-content${ctaId}" role="tab" aria-controls="tab-new-tab-content${ctaId}" aria-selected="false">
																			${tabText}
																		</a>
																	</li>
																`;
																$("#webinarTabs").prepend(newTab);
	
																// Remove 'active' class from other tabs
																$("#webinarTabs .wi-nav-link")
																	.not("#tab-cta-sidebar-tab"+ctaId)
																	.removeClass("active")
																	.attr("aria-selected", "false");
	
																$("#tab-cta-sidebar-tab"+ctaId).attr("aria-selected", "true");
	
																// Remove 'active' class from other content divs
																$(".wi-tab-content .wi-tab-pane").removeClass("active");
	
																// Append the new content
																var newDiv = `
																	<div class="wi-tab-pane active tab-new-tab-content-new" id="tab-new-tab-content${ctaId}" aria-labelledby="tab-cta-sidebar-tab${ctaId}" role="tabpanel">
																		<div class="timedUnderArea test-7 tabContented" id="orderBTNSidebar${ctaId}">
																			<div class="orderBTNCopy">
																			${
																				cta.showHTML
																			}
																			</div>
																		</div>
																	</div>
																`;
																$(".wi-tab-content").prepend(newDiv);
	
																$('.tabContented').css('width', '100%');
	
																// Append the button
																$(`#orderBTNAreaPanel${ctaId}`).remove();
																$('#orderBTNSidebar'+ctaId).append(`<div id="orderBTNAreaPanel${ctaId}"></div>`);
																var buttonHTML = '<a href="' + cta.button_url + '" target="_blank" class="large radius button success addedArrow replayOrder wiButton wiButton-lg wiButton-block wi-live-btn" style="background-color:' + cta.button_color + ';color:' + btnColorA + ';border: 1px solid rgba(0,0,0,0.20);">' + cta.button_text + '</a>';
																if (cta.button_url && cta.button_text) {
																	$(`#orderBTNAreaPanel${ctaId}`).html(buttonHTML);
																}
															} else {
																// Update existing tab content
																// id="tab-cta-sidebar-tab${ctaId}"
																const existingTabName = $(`#tab-cta-sidebar-tab${ctaId}`).text();
																if (existingTabName !== cta.tab_text) {
																	$(`#tab-cta-sidebar-tab${ctaId}`).text(tabText);
																}
																const existingResponse = $(`#tab-new-tab-content${ctaId} .orderBTNCopy`).html();
																if (existingResponse !== cta.showHTML) {
																	$(`#tab-new-tab-content${ctaId} .orderBTNCopy`).html(cta.showHTML);
																	$("#webinarSidebar").addClass("wi-col-lg-3");
																} else {
																	console.log("Response content is identical, skipping update.");
																}
																$('#orderBTNAreaPanel'+ctaId).remove();
																$('#orderBTNSidebar'+ctaId).append(`<div id="orderBTNAreaPanel${ctaId}"></div>`); // Recreate the container
																var buttonHTML = '<a href="' + cta.button_url + '" target="_blank" class="large radius button success addedArrow replayOrder wiButton wiButton-lg wiButton-block wi-live-btn" style="background-color:' + cta.button_color + ';color:'+btnColorA+';border: 1px solid rgba(0,0,0,0.20);">' + cta.button_text + '</a>';
																if(cta.button_url && cta.button_text){
																	$('#orderBTNAreaPanel'+ctaId).html(buttonHTML);
																}
	
															}
															if (cta.hash) {
																sessionStorage.setItem(`hash${cta.ctaId}`, cta.hash);
															}
														} else {
															var tabsHtml = `
																			<ul class="wi-nav wi-nav-tabs wi-bg-light wi-px-1 wi-pt-1" id="webinarTabs" role="tablist" kt-hidden-height="48" style="">
																				<li class="wi-nav-item nav-item">
																					<a class="wi-nav-link nav-link active" id="tab-cta-sidebar-tab${ctaId}" data-toggle="tab" href="#tab-new-tab-content${ctaId}" role="tab" aria-controls="tab-new-tab-content${ctaId}" aria-selected="true">
																						${tabText}
																					</a>
																				</li>
																			</ul>
																		`;
															var tabsContentHtml = `
																		<div class="wi-tab-pane active" id="tab-new-tab-content${ctaId}" aria-labelledby="tab-cta-sidebar-tab${ctaId}" role="tabpanel">
																			<div class="timedUnderArea test-7" id="orderBTN" style="margin: auto; width: 100%;">
																				<div class="orderBTNCopy" >
																					${cta.showHTML}
																				</div>`;
																				if(cta.button_url && cta.button_text){
																					tabsContentHtml +=`<div id="orderBTNArea${ctaId}">
																								<a href="${cta.button_url}" target="_blank" class="large radius button success addedArrow replayOrder wiButton wiButton-lg wiButton-block wi-live-btn" style="background-color:${cta.button_color};color:${btnColorA};border: 1px solid rgba(0,0,0,0.20);">${cta.button_text}</a>
																							</div>`;
																				}
																				
																				tabsContentHtml +=`</div>
																		</div>
																	`;
															$('#webinarSidebar').addClass("wi-col-lg-3");
															var webinarVideoElement = $("#webinarVideo");
															webinarVideoElement.addClass("wi-col-lg-9");
															$('#webinarSidebar .wi-col-12').prepend(tabsHtml);
															$('#webinarTabsContent .webinarTabsContent-inner .wi-tab-content').append(tabsContentHtml);
															if (!$('.sidebar-toggle-container').hasClass('sidebar-visible')) {
																$('.sidebar-toggle-container').addClass('sidebar-visible');
															}
														}
													}
													 else {
														// Handle case where there are no tabs
														var webinarVideoElement = $("#webinarVideo");
														webinarVideoElement.addClass("wi-col-lg-9");
														var webinarSidebar = `
															<aside id="webinarSidebar" class="wi-col-12 wi-col-lg-3">
																<div class="wi-row wi-g-0">
																	<div class="wi-col-12">
																		<ul class="wi-nav wi-nav-tabs wi-bg-light wi-px-1 wi-pt-1" id="webinarTabs" role="tablist" kt-hidden-height="48" style="">
																			<li class="wi-nav-item nav-item">
																				<a class="wi-nav-link nav-link active" id="tab-cta-sidebar-tab${ctaId}" data-toggle="tab" href="#tab-new-tab-content${ctaId}" role="tab" aria-controls="tab-new-tab-content${ctaId}" aria-selected="true">
																					${tabText}
																				</a>
																			</li>
																		</ul>
																		<div id="webinarTabsContent" class="wi-p-3" style="height: 80vh; overflow:auto;">
																			<div class="webinarTabsContent-inner default-template-sidebar webinarTabsContent-inner-absolute" style="height: inherit;">
																				<div class="wi-tab-content" style="height: inherit;">
																					<div class="wi-tab-pane active" id="tab-new-tab-content${ctaId}" aria-labelledby="tab-cta-sidebar-tab${ctaId}" role="tabpanel">
																						<div class="timedUnderArea test-7" id="orderBTNSidebar${ctaId}" style="margin: auto; width: 100%;">
																							<div class="orderBTNCopy">
																								${cta.showHTML}
																							</div>
																							${cta.button_url && cta.button_text ? `
																								<div id="orderBTNAreaPanel${ctaId}">
																									<a href="${cta.button_url}" target="_blank" class="large radius button success addedArrow replayOrder wiButton wiButton-lg wiButton-block wi-live-btn" style="background-color:${cta.button_color};color:${btnColorA};border: 1px solid rgba(0,0,0,0.20);">
																										${cta.button_text}
																									</a>
																								</div>
																							` : ''}
																						</div>
																					</div>
																				</div>
																			</div>
																		</div>
																	</div>
																</div>
															</aside>
														`;
														webinarVideoElement.after(webinarSidebar);
													}

												} else if (cta.air_toggle === "off") {
													$('#tab-cta-sidebar-tab'+ctaId).closest('.wi-nav-item').remove();
													$('#tab-cta-sidebar-tab'+ctaId).removeClass('active');
													$('#tab-new-tab-content'+ctaId).removeClass('active');

													if ($('#webinarTabs li').length) {
														console.log("Tabs already exist.");
														const navItems = $('#webinarTabs .wi-nav-item .wi-nav-link');
														const hasActive = navItems.hasClass('active');
														if (navItems && !hasActive) {
															setTimeout(() => {
																navItems.first().click();
																let navItemFirstContent = navItems.first().attr('id').replace(/-tab$/, '');
																$(`#${navItemFirstContent}`).addClass('active');
															}, 1000);
															
														
														}
													} else {
														var webinarVideoElement = document.getElementById("webinarVideo");
														webinarVideoElement.classList.remove("wi-col-lg-9");
													}
												}
											}

											var parentHeight = $('.wi-tab-content').height();
											// Handle iframes
											const iframesl = document.querySelectorAll(".orderBTNCopy iframe");
											iframesl.forEach((iframe) => {
												iframe.style.height = (parentHeight - 80) + "px";
											});

											// Handle iframes
											const iframes = document.querySelectorAll(".orderBTNCopy iframe");
											iframes.forEach((iframe) => {
												iframe.onload = function () {
													try {
														const contentWindow = iframe.contentWindow;
														const document = contentWindow.document;
														const style = document.createElement('style');
														style.innerHTML = 'html { margin-top: 0 !important; }';
														document.head.appendChild(style);
														// const contentHeight = document.body.scrollHeight;
														// iframe.style.height = contentHeight + 50 + "px";
													} catch (error) {
														console.warn("Cannot access iframe content due to cross-origin restrictions.");
													}
												};
											});
										}
									}
								} else {
									$('.webinarVideoCTA').removeClass('webinarVideoCTAActive');
									// To remove the entire nav item containing the tab
									$('.wi-nav-link.tab-new-tab-content-new').closest('.wi-nav-item').remove();

									// To remove 'active' class from the tab link
									$('.wi-nav-link.tab-new-tab-content-new').removeClass('active');
									$('.tab-new-tab-content-new').removeClass('active');
									$('.webinarVideoCTA').css('display', 'none');
									const navItems = $('#webinarTabs .wi-nav-item .wi-nav-link');
									const hasActive = navItems.hasClass('active');
									// If none of them has the 'active' class, add it to the first item
									if (!hasActive) {
										navItems.first().click();
									}

									if ($('#webinarTabs li').length === 0) {
										var webinarVideoElement = document.getElementById("webinarVideo");
										if (webinarVideoElement) {
											webinarVideoElement.classList.remove("wi-col-lg-9");
										}
									}
									// Clear tracking
        							displayedCTAs = {};
								}
								// Continue polling after the specified interval
								setTimeout(poll, settings.interval);
							},
							error: function(xhr, status, error) {
								console.error("Error in AJAX request: ", status, error);
				
								// Optionally, handle error and continue polling
								setTimeout(poll, settings.interval);
							}
						});
					}
				
					// Start the polling process
					poll();
				}
			
			
				pollWebinarStatus({
					data: {
						action: 'webinarignition_broadcast_msg_poll_callback',
						security: nonce,
						id: webinar.id,
						lead_id: $lead_id, 
						ip: ip,
						isPreview : isPreview
					}
				});
			}//end if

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
		
		function getTextColorFromBgColor(hexColor) {
			// Remove the hash symbol if it exists
			let hexCode = '';
			if(hexColor){
				hexCode = hexColor.replace(/^#/, '');	
			}

		
			// Expand shorthand hex color (e.g., #abc to #aabbcc)
			if (hexCode.length === 3) {
				hexCode = hexCode.split('').map(char => char + char).join('');
			}
		
			// Convert hex to RGB
			const r = parseInt(hexCode.substring(0, 2), 16);
			const g = parseInt(hexCode.substring(2, 4), 16);
			const b = parseInt(hexCode.substring(4, 6), 16);
		
			// Calculate the YIQ value
			const yiq = (r * 299 + g * 587 + b * 114) / 1000;
		
			// Return black or white based on the YIQ value
			return (yiq >= 198) ? 'black' : 'white';
		}
	})(jQuery);

