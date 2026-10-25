
// #A1386: keep ?preview=true on the registration preview link when JS re-points it.
window.wiRegPreviewHref = window.wiRegPreviewHref || function (url, fallback) {
	if (!url) { return fallback || ''; }
	url = String(url);
	if (/[?&]preview=/.test(url)) { return url; }
	var hash = '';
	var hashAt = url.indexOf('#');
	if (hashAt > -1) { hash = url.slice(hashAt); url = url.slice(0, hashAt); }
	return url + (url.indexOf('?') > -1 ? '&' : '?') + 'preview=true' + hash;
};

(function($) {

	document.addEventListener('DOMContentLoaded', function() {
		var dismissLink = document.getElementById('dismiss_old_webinars_notification');
		if (dismissLink) {
			dismissLink.addEventListener('click', function(event) {
				event.preventDefault();
				var notification = document.getElementById('old_webinars_notification');
				if (notification) {
					notification.style.display = 'none';
					// Send AJAX request to mark notification as dismissed
					var xhr = new XMLHttpRequest();
					// E-033: the handler now asks for the one-time key.
					xhr.open('GET', WEBINARIGNITION.ajax_url + '?action=dismiss_old_webinars_notification&security=' + encodeURIComponent(WEBINARIGNITION.nonce || ''));
					xhr.send();
				}
			});
		}
	});

	
	jQuery(document).ready(function($){
		$('.update-message').find('p').each( function(){
			if( $(this).text().length < 1 ){
				$(this).remove();
			}
		});
	});


	$(document).on('ready', function() {
		$('.wi_webinar_timezone_create').val(Intl.DateTimeFormat().resolvedOptions().timeZone);
		ajax_url = window.WEBINARIGNITION.ajax_url,
		nonce = window.WEBINARIGNITION.nonce;

		jQuery(document).on('click', '#webinarignition-smtp-failed-notice .notice-dismiss', function() {
			jQuery.ajax({
				url: ajax_url,
				data: {
					action: 'webinarignition_delete_smtp_failed_notice',
					security: nonce
				}
			});
		});

		jQuery(document).on( 'click', '#webinarignition-smtp-notice .notice-dismiss', function() {
			jQuery.ajax({
				url: ajax_url,
				data: {
					action: 'webinarignition_delete_smtp_updated_status',
					security: nonce
				}
			});
		});

		var dismissLink = document.getElementById('dismiss_old_webinars_notification');
		if (dismissLink) {
			dismissLink.addEventListener('click', function(event) {
				event.preventDefault();
				var notification = document.getElementById('old_webinars_notification');
				if (notification) {
					notification.style.display = 'none';
					// Send AJAX request to mark notification as dismissed
					// ! TODO: convert this to a wp ajax req.
					var xhr = new XMLHttpRequest();
					// E-033: the handler now asks for the one-time key.
					xhr.open('GET', ajaxurl + '?action=dismiss_old_webinars_notification&security=' + encodeURIComponent(nonce || ''));
					xhr.send();
				}
			});
		}

		$('.update-message').find('p').each( function(){
			if( $(this).text().length < 1 ){
				$(this).remove();
			}
		});


		var progress = parseInt( $('#webinarignition-reg-progress-counter').data('progress') );
		
		$(".meter > span").each(function () {
			$(this).animate({
				width: progress + '%'
			}, 4000 );
		});

		// edit.php — floating save bar + dirty button colour
		(function(){
			var bar = document.querySelector('.appactionz');
			var btn = document.getElementById('saveIt');
			if (!bar || !btn) return;

			// Floating: toggle position:fixed when scrolled past original spot
			var origTop = 0;
			function updateOrigTop() {
				origTop = bar.getBoundingClientRect().top + window.scrollY;
			}
			updateOrigTop();
			window.addEventListener('resize', updateOrigTop);

				function onScroll(){
				var scrollY = window.scrollY;
				// Mobil klebt die Leiste, sobald der Titel-Balken aus dem Blick ist —
				// nicht erst ab 46px (Tobias 2026-10-06: "der Update-Balken ist nicht
				// sticky mobil, der scrollt nach oben weg"). Auf schmalen Schirmen
				// greift jetzt die reine origTop-Schwelle.
				var isNarrow = window.innerWidth < 1025;
				var shouldStick = isNarrow ? (scrollY > origTop - 40) : (scrollY > 46 && scrollY > origTop);
				if (shouldStick) {
					bar.style.position = 'fixed';
					bar.style.top = '32px';
					bar.style.zIndex = '99999';
					bar.style.width = 'auto';
					if (window.innerWidth < 1025) {
						// #A21xx — The countdown + toggle + Save strip is wider than a phone viewport.
						// Pin it between the viewport edges and let the items wrap, so both the
						// timer (left) and the Save button (right) stay fully visible on tablet/mobile.
						bar.style.left = '8px';
						bar.style.right = '8px';
						bar.style.transform = '';
						bar.style.maxWidth = '';
						bar.style.flexWrap = 'wrap';
						bar.style.justifyContent = 'center';
						bar.style.gap = '8px';
						bar.style.rowGap = '8px';
						// Tobias 2026-10-16: kein Kasten mehr um "Startet in 12T 18Std".
						// Vorher legte das JS hier einen cremigen Grund mit Rand und Schatten
						// an — auf dem schmalen Schirm erschien das als weisser Block.
						// Die Leiste schwebt jetzt ohne Grund; nur die Position bleibt fixiert.
						bar.style.background = '';
						bar.style.borderRadius = '';
						bar.style.boxShadow = '';
						bar.style.border = '';
						bar.style.padding = '8px 12px';
					} else {
						bar.style.right = '18px';
						bar.style.left = 'auto';
						bar.style.transform = '';
						bar.style.maxWidth = '';
						bar.style.flexWrap = '';
						bar.style.justifyContent = '';
						bar.style.gap = '';
						bar.style.rowGap = '';
						bar.style.background = '';
						bar.style.borderRadius = '';
						bar.style.boxShadow = '';
						bar.style.border = '';
						bar.style.padding = '';
					}
				} else {
					bar.style.position = '';
					bar.style.top = '';
					bar.style.right = '';
					bar.style.left = '';
					bar.style.zIndex = '';
					bar.style.transform = '';
					bar.style.width = '';
					bar.style.maxWidth = '';
					bar.style.flexWrap = '';
					bar.style.justifyContent = '';
					bar.style.gap = '';
					bar.style.rowGap = '';
					bar.style.background = '';
					bar.style.borderRadius = '';
					bar.style.boxShadow = '';
					bar.style.border = '';
					bar.style.padding = '';
					// #A21xx (Tobias 2026-10-06): Beim Zurueckscrollen blieb mobil ein
					// Rest-Leerraum ("so viel Hintergrund"), weil das feste Element wieder
					// in den Fluss sprang und seine Reserve-Hoehe stehen liess. Hier die
					// Hoehe einmal sauber zuruecksetzen.
					bar.style.minHeight = '';
					bar.style.marginBottom = '';
				}
			}
			window.addEventListener('scroll', onScroll, { passive: true });
			onScroll();

			// Dirty colour: detect via form.dirty class + TinyMCE direct hook
			var f = document.getElementById('editApp');
			function wiEditLockPost(action){
				if (typeof wiEditLockCfg === 'undefined' || !wiEditLockCfg || !wiEditLockCfg.webinarId) return;
				jQuery.post(wiEditLockCfg.ajaxUrl, {
					action: 'wi_edit_lock_' + action,
					nonce: wiEditLockCfg.nonce,
					id: wiEditLockCfg.webinarId
				});
			}
			function markDirty(){
				if (!f || f.classList.contains('dirty')) return;
				f.classList.add('dirty');
				wiEditLockPost('mark_dirty');
			}
			function cleanDirty(){
				if (!f) return;
				f.classList.remove('dirty');
				wiEditLockPost('clear');
			}
			function syncColor(){
				if (!f) return;
				btn.style.setProperty('background', f.classList.contains('dirty') ? '#e64f1d' : '#5fa426', 'important');
			}
			if (f) {
				syncColor();
				setInterval(syncColor, 500);
				// Native change event on form catches most input changes
				f.addEventListener('change', markDirty);
				// TinyMCE hook: catch editor change events
				var tinyCheck = setInterval(function(){
					if (typeof tinyMCE === 'undefined') return;
					try {
						for (var i = 0; i < tinyMCE.editors.length; i++) {
							var ed = tinyMCE.editors[i];
							if (!ed._wiDirtyHooked) {
								ed.on('change', markDirty);
								ed._wiDirtyHooked = true;
							}
						}
					} catch(e) {}
				}, 1500);
				// After save: listen for any jQuery ajax post with webinarignition_edit action
				$(document).ajaxSuccess(function(e, xhr, opts){
					if (opts && opts.data && typeof opts.data === 'string' && opts.data.indexOf('action=webinarignition_edit') > -1) {
						// Delay to let areYouSure re-init complete
						setTimeout(function(){ cleanDirty(); syncColor(); }, 200);
					}
				});
			}
		})();


		window.onbeforeunload = function() {
			// Check if tinyMCE and activeEditor are defined and if isDirty() is available
			if (typeof tinyMCE !== 'undefined' && tinyMCE.activeEditor && typeof tinyMCE.activeEditor.isDirty === 'function') {
				if (tinyMCE.activeEditor.isDirty()) {
					return 'There is unsaved data.';
				}
			}
			return undefined;
		};

		// Registration Template Selection Functionality
		function initRegistrationTemplateSelection() {
			// Handle registration template selection - entire card is clickable
			$('.registration-template-selector').on('click', function(e) {
				// Don't trigger if clicking on preview link
				if ($(e.target).closest('.preview-link').length) {
					return;
				}
				
				var $container = $(this);
				var pageId = $container.data('page-id');
				
				// Remove selection from all other containers (single selection mode)
				$('.registration-template-selector').removeClass('selected default-selected');
				$('.default-badge').remove();
				$('input[name="default_registration_page"]').prop('checked', false);
				
				// Select this container
				$container.addClass('selected default-selected');
				$container.find('input[name="default_registration_page"]').prop('checked', true);
				
				// Add default badge
				var $title = $container.find('h4');
				if (!$title.find('.default-badge').length) {
					// Get the translated text from the localized object
					var defaultText = window.WEBINARIGNITION && window.WEBINARIGNITION.translations && window.WEBINARIGNITION.translations.default_text 
						? window.WEBINARIGNITION.translations.default_text 
						: '(Default)';
					$title.append(' <span class="default-badge">' + defaultText + '</span>');
				}
				
				// Update hidden input and URLs
				updateSelectedPages();
				updateRegistrationURL();
			});
			
			function updateSelectedPages() {
				var selectedIds = [];
				$('.registration-template-selector.selected').each(function() {
					selectedIds.push($(this).data('page-id'));
				});
				$('#custom_registration_page_selected').val(selectedIds.join(','));
				
				// Sync with tab1's multi-select if it exists
				var $tab1MultiSelect = $('#custom_registration_page_1');
				if ($tab1MultiSelect.length) {
					// Get current selections from tab1
					var currentTab1Selections = $tab1MultiSelect.val() || [];
					
					// Merge tab9 selections with tab1 selections (add tab9 pages if not already selected)
					var mergedSelections = currentTab1Selections.slice(); // Copy array
					selectedIds.forEach(function(pageId) {
						pageId = String(pageId); // Ensure string for comparison
						if (mergedSelections.indexOf(pageId) === -1) {
							mergedSelections.push(pageId);
						}
					});
					
					// Update tab1 multi-select
					$tab1MultiSelect.val(mergedSelections).trigger('change');
				}
			}
			
			function updateRegistrationURL() {
				var $checkedRadio = $('input[name="default_registration_page"]:checked');
				if ($checkedRadio.length) {
					var pageUrl = $checkedRadio.data('page_url');
					
					// Update the registration URL in tab1 if the input exists
					var $regUrlInput = $('#custom_registration_page-shareUrl-1');
					if ($regUrlInput.length && pageUrl) {
						$regUrlInput.val(decodeURI(pageUrl));
					}
				}
			}
			
			// Auto-select first template if none is selected
			function autoSelectFirstTemplate() {
				if (!$('.registration-template-selector.selected').length && $('.registration-template-selector').length) {
					var $firstTemplate = $('.registration-template-selector').first();
					$firstTemplate.addClass('selected default-selected');
					$firstTemplate.find('input[name="default_registration_page"]').prop('checked', true);
					
					// Add default badge
					var $title = $firstTemplate.find('h4');
					if (!$title.find('.default-badge').length) {
						var defaultText = window.WEBINARIGNITION && window.WEBINARIGNITION.translations && window.WEBINARIGNITION.translations.default_text 
							? window.WEBINARIGNITION.translations.default_text 
							: '(Default)';
						$title.append(' <span class="default-badge">' + defaultText + '</span>');
					}
					
					updateSelectedPages();
					updateRegistrationURL();
				}
			}
			
			// Initialize selection on page load
			autoSelectFirstTemplate();
			
			// Also initialize when tab becomes visible (if using tabs)
			$(document).on('click', '[href="#tab9"], .tab-link[data-tab="tab9"]', function() {
				setTimeout(autoSelectFirstTemplate, 100);
			});
		}

		// Initialize registration template selection
		initRegistrationTemplateSelection();
		
		// Handle tab1 multi-select for registration pages
		function initTab1MultiSelect() {
			var $multiSelect = $('#custom_registration_page_1');
			if (!$multiSelect.length) {
				return;
			}
			
			// Handle change event on multi-select
			$multiSelect.on('change', function() {
				var selectedValues = $(this).val() || [];
				
				// Update preview boxes based on selected pages
				// First, uncheck all preview boxes
				$('.wi_webinar_preview_box').removeClass('checked');
				$('.wi_webinar_preview_box i.icon').removeClass('icon-circle').addClass('icon-circle-blank');
				
				// Check the preview boxes for selected pages
				if (selectedValues && selectedValues.length > 0) {
					// Get the first selected value as the default
					var firstSelected = selectedValues[0];
					$('.wi_webinar_preview_box_' + firstSelected).addClass('checked');
					$('.wi_webinar_preview_box_' + firstSelected + ' i.icon')
						.removeClass('icon-circle-blank')
						.addClass('icon-circle');
					$('.wi_webinar_preview_box_' + firstSelected + ' input.default_registration_page').prop('checked', true);
					
					// Update the URL with the first selected page
					var url = $('.wi_webinar_preview_box_' + firstSelected + ' .default_registration_page').data('page_url');
					if (url) {
						$('#custom_registration_page-shareUrl-1').val(decodeURI(url));
						var $wiPrevLink = $('.custom_registration_page-webinarPreviewLinkDefaultHolder-1');
						$wiPrevLink.attr('href', wiRegPreviewHref(url, $wiPrevLink.attr('data-default-href')));
					}
				}
			});
			
			// Initialize on page load - sync with tab9 if tab9 has selections
			var $tab9Selected = $('#custom_registration_page_selected');
			if ($tab9Selected.length && $tab9Selected.val()) {
				var tab9Selections = $tab9Selected.val().split(',');
				var currentSelections = $multiSelect.val() || [];
				var mergedSelections = currentSelections.slice();
				
				tab9Selections.forEach(function(pageId) {
					pageId = String(pageId.trim());
					if (pageId && mergedSelections.indexOf(pageId) === -1) {
						mergedSelections.push(pageId);
					}
				});
				
				if (mergedSelections.length > currentSelections.length) {
					$multiSelect.val(mergedSelections).trigger('change');
				}
			}
		}
		
		// Initialize tab1 multi-select
		initTab1MultiSelect();

	});
})(jQuery)