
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
					xhr.open('GET', WEBINARIGNITION.ajax_url + '?action=dismiss_old_webinars_notification');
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
					xhr.open('GET', ajaxurl + '?action=dismiss_old_webinars_notification');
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

		// edit.php
		$('#editApp').on('change', function(event){
			if (document.readyState === 'complete'){
				$(this).addClass("dirty")
			}else{
			}
		});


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
						$('.custom_registration_page-webinarPreviewLinkDefaultHolder-1').attr('href', url);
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