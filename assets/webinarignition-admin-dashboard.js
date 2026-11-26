// #A1386: keep ?preview=true on the registration preview link when JS re-points it.
// Defined identically in three admin bundles because their script handles have no deps relation,
// so load order is not guaranteed — first one wins, the others are no-ops.
window.wiRegPreviewHref = window.wiRegPreviewHref || function (url, fallback) {
	if (!url) { return fallback || ''; }
	url = String(url);
	if (/[?&]preview=/.test(url)) { return url; }
	var hash = '';
	var hashAt = url.indexOf('#');
	if (hashAt > -1) { hash = url.slice(hashAt); url = url.slice(0, hashAt); }
	return url + (url.indexOf('?') > -1 ? '&' : '?') + 'preview=true' + hash;
};

(function ($) {

jQuery(document).ready(function ($) {
	$(document).on('click', '.editURLWE', function (e) {
		e.preventDefault();

		var $btn = $(this);
		var $wrapper = $btn.closest('.appTitle');

		// If already in SAVE mode → save
		if ($btn.hasClass('is-saving')) {
			$("#saveIt").click();
			return;
		}

		// Otherwise → edit mode
		$wrapper.find('.weName').hide();
		$wrapper.find('.weNameField').show();
		$wrapper.find('#webinarURLName2').focus();

		$btn.text('SAVE');
		$btn.addClass('is-saving');
	});

	$(document).on('input', '.webinar-title-input', function () {
		var value = $(this).val();

		$('.webinar-title-input').not(this).val(value);

		// Optional: live preview title text
		$('.weName').text(value);
	});
});
	document.addEventListener("DOMContentLoaded", function () {
		 $('#load-import-file').on('click', function () {

			const fileInput = $('#import-file')[0];

			if (!fileInput.files.length) {
				alert(WEBINARIGNITION.translations.select_file_first);
				return;
			}

			const file = fileInput.files[0];
			const reader = new FileReader();

			reader.onload = function (e) {
				$('#importcode').val(e.target.result);
			};

			reader.onerror = function () {
				alert(WEBINARIGNITION.translations.failed_read_alert_message);
			};

			reader.readAsText(file);
		});
		const btn = document.getElementById("download-campaign-code");
		const textarea = document.querySelector("#export-campaign textarea");

		if (btn && textarea) {
		btn.addEventListener("click", function () {
			try {
				// Parse the minified JSON
				const parsed = JSON.parse(textarea.value);

				// Convert to pretty JSON
				const pretty = JSON.stringify(parsed, null, 4);

				// Create date in YYYY-MM-DD format
				const now = new Date();
				const date =
					now.getFullYear() + '-' +
					String(now.getMonth() + 1).padStart(2, '0') + '-' +
					String(now.getDate()).padStart(2, '0');

				// Webinar ID (fallback safe)
				var webinar_id = (typeof WEBINARIGNITION !== 'undefined' && WEBINARIGNITION.webinar)
					? WEBINARIGNITION.webinar.id
					: 'unknown';

				// Build filename
				const filename = `webinar-campaign_${date}_${webinar_id}.txt`;

				const blob = new Blob([pretty], { type: "application/json" });
				const url = URL.createObjectURL(blob);

				const a = document.createElement("a");
				a.href = url;
				a.download = filename;
				a.click();

				URL.revokeObjectURL(url);

			} catch (e) {
				alert(WEBINARIGNITION.translations.invalid_json_alert_message);
			}
		});
		}
	});
	jQuery(function ($) {

		// js code here
		let wp_nonce = WEBINARIGNITION.nonce;
		function wiConsoleCanDeleteLeads() {
			var $console = $('#webinarignition_console');
			if ($console.length) {
				var flag = $console.attr('data-can-delete-leads');
				if (flag === 'true') {
					return true;
				}
				if ($console.data('can-delete-leads') === true) {
					return true;
				}
			}
			return !!(window.WEBINARIGNITION && WEBINARIGNITION.can_delete_leads === true);
		}
		function wiConsoleAjaxErrorMessage(xhr, fallback) {
			if (xhr && xhr.responseJSON && xhr.responseJSON.data) {
				if (xhr.responseJSON.data.message) {
					return xhr.responseJSON.data.message;
				}
				if (typeof xhr.responseJSON.data === 'string') {
					return xhr.responseJSON.data;
				}
			}
			return fallback || 'Something went wrong';
		}
		function wiConsoleLeadDeleteNonce() {
			var $console = $('#webinarignition_console');
			return wp_nonce
				|| ($console.length ? $console.data('ajax-nonce') : '')
				|| (window.WEBINARIGNITION && WEBINARIGNITION.nonce)
				|| '';
		}
		let webinar_id = "";
		var $ar_settings = $("#ar-settings");
		var $form_builder = $("#wi-form-builder");
		var webinarignitionTranslations = WEBINARIGNITION.translations;
		if (WEBINARIGNITION.hasOwnProperty("webinar")) {
			webinar_id = WEBINARIGNITION.webinar.id;
		}
		
		var save_past_message = '';
		var save_past_message_new = '';

		if ( webinarignitionTranslations ) {
			save_past_message = webinarignitionTranslations.save_past_message;
			save_past_message_new = webinarignitionTranslations.save_past_message_new;
		}
		$('input[id^="additional-autoaction__cta_position__"]').on(
			"change",
			function () {
				// Get the current value of the input field
				var ctaPositionValue = $(this).val();

				// Check the value and toggle the display of .cta_alignement_new accordingly
				if (ctaPositionValue === "overlay") {
					$(".cta_alignement_new").css("display", "block"); // Show the element
					$(".dashboard-cta-width-cont").css("display", "block");
					$(".default-dashboard-cta-transparency-cont").css("display", "block");
				} else {
					$(".cta_alignement_new").css("display", "none"); // Hide the element
					$(".dashboard-cta-width-cont").css("display", "none");
					$(".default-dashboard-cta-transparency-cont").css("display", "none");
				}
			}
		);

		$("#cta_position, #cta_position_additional").on("change", function () {
			// Get the current value of the input field
			var ctaPositionValue = $(this).val();
			if (ctaPositionValue === "overlay") {
				$(".default_cta_alignement_new").css("display", "block"); // Show the element
				$(".default-dashboard-cta-width-cont").css("display", "block");
				$(".default-dashboard-cta-transparency-cont").css("display", "block");
			} else {
				$(".default-dashboard-cta-width-cont").css("display", "none");
				$(".default-dashboard-cta-transparency-cont").css("display", "none");
				$(".default_cta_alignement_new").css("display", "none");
			}
		});

		$(".helper").tooltip();
		function checkIffuturewebinar() {
			// Read from HTML5 date/time inputs (Y-m-d, H:i).
			var currentDate = $( '#webinar_date' ).val() || $("input[name='webinar_date_submit']").val() || '';
			var currentTime = $( '#webinar_start_time' ).val() || $("input[name='webinar_start_time_submit']").val() || $("input[name='webinar_start_time']").val() || '';
			var currentTimezone = $("#webinar_timezone").val() || 'UTC';
			console.log('[WI checkIffuturewebinar] date=' + currentDate + ' time=' + currentTime + ' tz=' + currentTimezone);

			// Send data to WordPress via AJAX
			return $.ajax({
				url: ajaxurl, // WordPress AJAX URL
				type: 'POST',
				data: {
					action: 'check_webinar_time_new',
					new_date: currentDate,
					new_time: currentTime,
					new_timezone: currentTimezone,
					wp_nonce : wp_nonce

				}
			}).then(function(response) {
				console.log('date response');
				console.log(response);
				return response === true || response === 'true';
			});
		}
		// Sync slug (appname) from title (webinarURLName2) on the create form.
		$(document).on("input keyup", ".createWrapper #webinarURLName2", function () {
			var slug = $(this).val()
				.toLowerCase()
				.replace(/[^a-z0-9]+/g, "-")
				.replace(/^-+|-+$/g, "");
			$(".createWrapper #appname").val( slug );
		});

		function wiIsCloneDuplicateId(val) {
			return val && /^\d+$/.test(String(val));
		}
		function wiApplyDuplicateTitleFromSelect($dupSelect) {
			if (!$dupSelect || !$dupSelect.length) {
				return;
			}
			var title = $dupSelect.find('option:selected').text().trim();
			if (!title) {
				return;
			}
			var copySuffix = (WEBINARIGNITION.translations && WEBINARIGNITION.translations.duplicate_copy_suffix)
				? WEBINARIGNITION.translations.duplicate_copy_suffix
				: ' (Copy)';
			var copyTitle = title + copySuffix;
			$('#webinarURLName2').val(copyTitle);
			var slug = copyTitle.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '');
			if (slug) {
				$('#appname').val(slug);
			}
		}

		// Create NEW Webinar ::
		$("#createnewapp").on("click", function () {
			if ( $("#createnewappBTN").hasClass("disabled") ) {
				return false;
			}
			$("#mWrapper .invalid").removeClass("invalid");

			// Ensure appname (slug) is always in sync with the title field at submit time.
			var $titleVal = $( "#webinarURLName2" ).val() || '';
			var $slugVal  = $titleVal.toLowerCase().replace( /[^a-z0-9]+/g, "-" ).replace( /^-+|-+$/g, "" );
			if ( $slugVal ) {
				$( "#appname" ).val( $slugVal );
			}
			var $appname = $("#appname").val(),
				$cloneapp = $("#cloneapp").val(),
				$applang = $("#applang").val(),
				webinar_date = $("#webinar_date").val(),
				settings_language = $("#settings_language").val();
		
			if (settings_language == "yes") {
				settings_language = $applang;
			} else {
				settings_language = $("#site_default_language").val();
			}
		
			var webinar_start_time;
			var webinar_start_duration;
			if (webinar_date != "AUTO") {
				// HTML5 date/time inputs give values directly (Y-m-d, H:i); no hidden _submit needed.
				webinar_start_time = $( '#webinar_start_time' ).val() || '';
				webinar_start_duration = $('input[name="webinar_start_duration"]').val();
				// webinar_date already read from #webinar_date (HTML5 value = Y-m-d)
			}
		
			var webinar_desc = $("#webinar_desc").val(),
				webinar_host = $("#webinar_host").val(),
				date_format = $("input[name='date_format']:checked").val(),
				date_format_custom = $("input[name='date_format_custom']").val(),
				date_format_custom_new = $("input[name='date_format_custom_new']:checked").val(),
				time_format = $("input[name='time_format']:checked").val(),
				wi_show_day = $("input[name='wi_show_day']").is(":checked"),
				day_string = $("input[name='day_string']:checked").val(),
				webinar_timezone_field = $("#webinar_timezone").val();
		
			if ( ( $appname === "" || $("#webinarURLName2").val() === "" ) && $("#cloneapp").val() != "import" && $("#cloneapp").val() != "ailive" && $("#cloneapp").val() != "aievergreen" && !wiIsCloneDuplicateId($cloneapp)) {
				$("#webinarURLName2").addClass("invalid");
			}
			if ( wiIsCloneDuplicateId($cloneapp) && ( $appname === "" || $("#webinarURLName2").val() === "" ) ) {
				wiApplyDuplicateTitleFromSelect($('#wi-create-clone-duplicate'));
				$appname = $("#appname").val();
			}
			if($("#cloneapp").val() === "new") {
				if (webinar_timezone_field === "") {
					$("#webinar_timezone").addClass("invalid");
				}
			}
			if ($("#webinar_date").is(":visible") && webinar_date === "") {
				$("#webinar_date").addClass("invalid");
			}
			if ($("#webinar_desc").is(":visible") && webinar_desc === "") {
				$("#webinar_desc").addClass("invalid");
			}
			if ($("#webinar_host").is(":visible") && webinar_host === "") {
				$("#webinar_host").addClass("invalid");
			}
			if ( $("#cloneapp").val() === "import" ) {
				var wiImportRaw = $("#importcode").val() || "";
				if ( !wiImportRaw.trim() ) {
					$("#importcode").addClass("invalid");
				} else {
					try {
						var wiImportParsed = JSON.parse( wiImportRaw.trim().replace( /^\uFEFF/, "" ) );
						if ( !wiImportParsed || !wiImportParsed.webinar_permalink ) {
							$("#importcode").addClass("invalid");
						}
					} catch ( e ) {
						$("#importcode").addClass("invalid");
					}
				}
			}
		
			if ($("#mWrapper .invalid").length) {
				return false;
			}
		
			if ($("#cloneapp").val() === "new") {
				// Asynchronous check
				checkIffuturewebinar().then(function (isMovedForward) {
					if (!isMovedForward) {
						alert(save_past_message_new);
						return; // 
					}
		
					// Now continue with submission (inside the promise)
					$("#createnewappBTN").data("wi-original-html", $("#createnewappBTN").html());
					$("#createnewappBTN").html(WEBINARIGNITION.translations.saving);
					$("#createnewappBTN").addClass("disabled");
		
					var data = {
						action: "webinarignition_create",
						security: wp_nonce,
						appname: $appname,
						webinarURLName2: $( "#webinarURLName2" ).val(),
						cloneapp: $cloneapp,
						applang: $applang,
						webinar_desc: webinar_desc,
						webinar_host: webinar_host,
						webinar_date: webinar_date,
						webinar_start_time: webinar_start_time,
						webinar_start_duration: webinar_start_duration,
						webinar_timezone: $("#webinar_timezone").val(),
						importcode: $("#importcode").val(),
						date_format: date_format,
						date_format_custom_new: date_format_custom_new,
						date_format_custom: date_format_custom,
						time_format: time_format,
						settings_language: settings_language,
						wi_show_day: wi_show_day,
						day_string: day_string,
						wi_create_output_mode: $( '#wi_create_output_mode' ).val() || '',
						wi_create_existing_page_id: $( '#wi_create_existing_page_id' ).val() || '',
					};

					$.post(ajaxurl, data, function (response_data) {
						wiHandleCreateResponse(response_data);
					});
				});

				return false; // Prevent form submission immediately; handle it in .then()
			}
		
			// Fallback for non-cloneapp="new"
			$("#createnewappBTN").data("wi-original-html", $("#createnewappBTN").html());
			$("#createnewappBTN").html(WEBINARIGNITION.translations.saving);
			$("#createnewappBTN").addClass("disabled");

			var data = {
				action: "webinarignition_create",
				security: wp_nonce,
				appname: $appname,
				webinarURLName2: $( "#webinarURLName2" ).val(),
				cloneapp: $cloneapp,
				applang: $applang,
				webinar_desc: webinar_desc,
				webinar_host: webinar_host,
				webinar_date: webinar_date,
				webinar_start_time: webinar_start_time,
				webinar_timezone: $("#webinar_timezone").val(),
				importcode: $("#importcode").val(),
				date_format: date_format,
				date_format_custom_new: date_format_custom_new,
				date_format_custom: date_format_custom,
				time_format: time_format,
				settings_language: settings_language,
				wi_show_day: wi_show_day,
				day_string: day_string,
				wi_create_output_mode: $( '#wi_create_output_mode' ).val() || '',
				wi_create_existing_page_id: $( '#wi_create_existing_page_id' ).val() || '',
			};
			if ( $cloneapp === 'ailive' || $cloneapp === 'aievergreen' ) {
				data.wi_page_output_path = $( '#wi_page_output_path' ).val() || 'standard';
			}

			$.post(ajaxurl, data, function (response_data) {
				wiHandleCreateResponse(response_data);
			});
		
			return false;
		});
		



		function wi_webinarsListUrl() {
			if (WEBINARIGNITION.url && WEBINARIGNITION.url.webinars_list) {
				return WEBINARIGNITION.url.webinars_list;
			}
			return (WEBINARIGNITION.url.admin_page || WEBINARIGNITION.url.dashboard);
		}

		// #A1073d: When a webinar is successfully created (valid campaign id), clear the
		// remembered AI wizard fields from sessionStorage so the next wizard run starts empty.
		function wiAiClearWizardFieldsOnSuccess(campaignId) {
			var id = String(campaignId).trim().replace(/[^0-9].*$/, '');
			if (!id || id === '0') {
				return; // creation failed — keep the user's fields
			}
			try {
				if (typeof sessionStorage !== 'undefined') {
					sessionStorage.removeItem('wi_ai_wizard_fields');
				}
			} catch (e) { /* storage unavailable */ }
		}

		// F2 (2026-09-12): the backend now answers with {"success":false,"data":{"message":…}} when
		// it had to take a half-created campaign back. Never redirect into a campaign that no
		// longer exists — show the host the reason, re-enable the button and stay on the form.
		// A plain campaign id (the normal case) keeps the old behaviour unchanged.
		function wiHandleCreateResponse(response_data) {
			var payload = null;
			if (typeof response_data === 'string') {
				var trimmed = response_data.trim();
				if (trimmed.charAt(0) === '{') {
					try { payload = JSON.parse(trimmed); } catch (e) { payload = null; }
				}
			}
			if (payload && payload.success === false) {
				var msg = (payload.data && payload.data.message)
					? payload.data.message
					: (WEBINARIGNITION.translations && WEBINARIGNITION.translations.create_failed
						? WEBINARIGNITION.translations.create_failed
						: 'Webinar could not be created. Please try again.');
				alert(msg);
				var $btn = $("#createnewappBTN");
				$btn.removeClass("disabled").html($btn.data("wi-original-html") || 'Create webinar');
				return;
			}
			wiAiClearWizardFieldsOnSuccess(response_data);
			window.location = wi_dashboardUrlAfterCreate(response_data);
		}

		function wi_dashboardUrlAfterCreate(campaignId) {
			var id = String(campaignId).trim().replace(/[^0-9].*$/, '');
			if (!id || id === '0') {
				alert(WEBINARIGNITION.translations && WEBINARIGNITION.translations.create_failed
					? WEBINARIGNITION.translations.create_failed
					: 'Webinar could not be created. Please check that the database tables exist and try again.');
				return wi_webinarsListUrl();
			}
			var path = ($('#wi_page_output_path').val() || 'standard');
			var existingPageId = parseInt($('#wi_create_existing_page_id').val(), 10) || 0;
			if (path === 'page_builder' && !existingPageId) {
				var base = (typeof ajaxurl !== 'undefined' && ajaxurl)
					? ajaxurl.replace(/admin-ajax\.php.*$/, '')
					: '/wp-admin/';
				return base + 'post-new.php?post_type=page&wi_campaign_id=' + id;
			}
			return WEBINARIGNITION.url.dashboard + id + '&wi_created=1';
		}

		function wi_scrollToDashboardPagePreviewsSlow(doneCb) {
			var $target = $('#wi-dashboard-page-previews');
			if (!$target.length) {
				if (typeof doneCb === 'function') {
					doneCb();
				}
				return;
			}
			window.setTimeout(function () {
				var top = $target.offset().top - 120;
				$('html, body').stop().animate({ scrollTop: top }, 1200, 'swing', function () {
					if (typeof doneCb === 'function') {
						doneCb();
					}
				});
			}, 200);
		}

		function wi_revealPageCreatedBadges() {
			var $badges = $('#wi-dashboard-page-previews .wi-page-created-badge');
			if (!$badges.length) {
				return;
			}
			$badges.each(function (i) {
				var $b = $(this);
				window.setTimeout(function () {
					$b.addClass('is-visible').attr('aria-hidden', 'false');
				}, i * 450);
			});
		}

		function wi_scrollToSetupChecklistSlow(doneCb, stepId) {
			var $target = $('#wi-setup-checklist');
			if (!$target.length) {
				if (typeof doneCb === 'function') {
					doneCb();
				}
				return;
			}
			if ($target.hasClass('is-collapsed')) {
				$target.removeClass('is-collapsed');
				$target.find('.wi-setup-checklist__toggle').attr('aria-expanded', 'true');
			}
			if (stepId) {
				var $step = $target.find('[data-wi-setup-step="' + stepId + '"]');
				if ($step.length) {
					$target = $step;
				}
			}
			window.setTimeout(function () {
				var top = $target.offset().top - 90;
				$('html, body').stop().animate({ scrollTop: top }, 1200, 'swing', function () {
					if (typeof doneCb === 'function') {
						doneCb();
					}
				});
			}, 200);
		}

		const wiStorageUtil = {
			set: (key, value) => {
			  try {
				localStorage.setItem(key, JSON.stringify(value));
			  } catch (e) {
				console.error(`Error setting ${key} in localStorage:`, e);
			  }
			},
			get: (key) => {
			  try {
				const value = localStorage.getItem(key);
				return value ? JSON.parse(value) : null;
			  } catch (e) {
				console.error(`Error getting ${key} from localStorage:`, e);
				return null;
			  }
			},
			remove: (key) => {
			  try {
				localStorage.removeItem(key);
			  } catch (e) {
				console.error(`Error removing ${key} from localStorage:`, e);
			  }
			}
		  };



		// Populate AR fields

		$(".arSplit").on("click", function (event) {
			event.preventDefault();
			webinarIgnition_ar_extract_fields();
		});

		function webinarIgnition_ar_extract_fields() {
			if ($("#ar_code").prop("disabled")) return;
			$("#ar_code").prop("disabled", true);
			$.post(
				ajaxurl,
				{
					action: "webinarIgnition_ar_extract_fields",
					security: wp_nonce,
					form_data: $("#ar_code").val(),
				},
				function (data) {
					$("#ar_code").prop("disabled", false);
					if (data) {
						$("#ar_url").val(data.form_action);
						for (i in data.form_fields) {
							$("#" + i).val(data.form_fields[i].name || data.form_fields[i]);
						}
						$("#ar_integration_status")
							.show()
							.find(".detected_service")
							.text(data.service);
					}
				},
				"json"
			);
		}

		// Delete Campaign

		$("#deleteCampaign").on("click", function () {
			webinarignition_confirmation($(this));

			return false;
		});

		function webinarignition_confirmation($obj) {
			if (confirm(WEBINARIGNITION.translations.delete_campaign_confirm)) {
				$.post(
					ajaxurl,
					{
						action: "webinarignition_delete_campaign",
						id: webinar_id,
						security: wp_nonce,
					},
					function (response) {
						if (response && response.success) {
							window.location = wi_webinarsListUrl();
							return;
						}
						var msg = (response && response.data && response.data.message)
							? response.data.message
							: (WEBINARIGNITION.translations && WEBINARIGNITION.translations.someWrong
								? WEBINARIGNITION.translations.someWrong
								: 'Something went wrong');
						alert(msg);
					},
					"json"
				);
			}
		}

			// DELETE all LEAD
			jQuery(document).ready(function($) {
				$("#live_delete").on("click", function (e) {
					e.preventDefault();
					if (!wiConsoleCanDeleteLeads()) {
						alert(WEBINARIGNITION.translations.del_leads_admin_only || 'Only a site administrator can delete registrants. You can still import leads.');
						return false;
					}
					var confirmMsg = WEBINARIGNITION.translations.del_all_leads_confirmation || 'Delete all registrants? This cannot be undone.';
					if (!confirm(confirmMsg)) {
						return false;
					}
					webinar_id = $('input[name="webinarignition_webinar_id"]').val();
					$.ajax({
						url: ajaxurl,
						type: 'POST',
						dataType: 'json',
						data: {
							action: 'webinarignition_all_lead_delete',
							id: webinar_id,
							security: wiConsoleLeadDeleteNonce()
						},
						success: function(response) {
							if (response && response.success) {
								window.location.reload();
								return;
							}
							var msg = (response && response.data && response.data.message) ? response.data.message : 'Something went wrong';
							alert(msg);
						},
						error: function(xhr) {
							alert(wiConsoleAjaxErrorMessage(xhr, 'Something went wrong'));
						}
					});

					return false;
				});
			});
			jQuery(document).ready(function($) {
				$('#csv-mapping-form').on('submit', function(e) {
					e.preventDefault();
			
					const data = $(this).serialize();
			
					$.post(ajaxurl, {
						action: 'save_csv_mapping',
						nonce: wp_nonce,
						data: data
					}, function(response) {
						$('#csv-mapping-response').html('<div class="notice notice-success"><p>' + response.message + '</p></div>');
					});
				});
			});
			$('#csv-upload-form').on('submit', function(e) {
				e.preventDefault();
				console.log('submit');
			
				var formData = new FormData(this);
				formData.append('action', 'reh_wi_handle_csv_preview');
				formData.append('security', window.wiRegJS.ajax_nonce);
				formData.append('id', window.webinarId);
			
				$.ajax({
					url: ajaxurl,
					type: 'POST',
					data: formData,
					processData: false,
					contentType: false,
					success: function(response) {
						if (response.success) {
							const headers = response.data.headers;
							const filePath = response.data.file;
							const previewRow = response.data.preview_row;
							// #A2137: the server already read the file and decided whether the
							// host has to be asked about timezones.
							const tzAdvice = response.data.tz_advice || null;
							const previewRows = response.data.preview_rows || [];

							showCsvMappingUI(headers, filePath, previewRow, tzAdvice, previewRows);
						} else {
							alert(response.data.message || WEBINARIGNITION.translations.csv_preview_failed);
						}
					},
					error: function(error) {
						console.log(error);
					}
				});
			});
			function wiCsvMatchHeader(header, field) {
				if (!header) {
					return 0;
				}
				const h = String(header).trim().toLowerCase();
				const key = String(field.key || '').trim().toLowerCase();
				const label = String(field.label || '').trim().toLowerCase();
				const aliases = (field.aliases || []).map(function (alias) {
					return String(alias).trim().toLowerCase();
				});

				if (!h) {
					return 0;
				}
				if (h === key || h === label) {
					return 100;
				}
				for (let i = 0; i < aliases.length; i++) {
					if (h === aliases[i]) {
						return 95;
					}
					if (aliases[i] && (h.indexOf(aliases[i]) !== -1 || aliases[i].indexOf(h) !== -1)) {
						return 80;
					}
				}
				if (label && (h.indexOf(label) !== -1 || label.indexOf(h) !== -1)) {
					return 70;
				}
				if (key === 'optemail' && (h.indexOf('email') !== -1 || h.indexOf('e-mail') !== -1 || h.indexOf('mail') !== -1)) {
					return 60;
				}
				if (key === 'optname' && (h.indexOf('name') !== -1 || h.indexOf('vorname') !== -1 || h.indexOf('vornamen') !== -1)) {
					return 60;
				}
				if (key === 'optphone' && (h.indexOf('phone') !== -1 || h.indexOf('tel') !== -1)) {
					return 60;
				}
				if (key === 'webinar_timezone' && h.indexOf('timezone') !== -1) {
					return 60;
				}
				return 0;
			}

			function wiCsvGuessHeader(headers, field) {
				let bestHeader = '';
				let bestScore = 0;

				headers.forEach(function (header) {
					const score = wiCsvMatchHeader(header, field);
					if (score > bestScore) {
						bestScore = score;
						bestHeader = header;
					}
				});

				return bestScore >= 60 ? bestHeader : '';
			}

			// #A2137: builds the timezone question. Returns '' when the file gives no reason to ask.
			function wiCsvTimezoneNotice(advice) {
				if (!advice || !advice.needed) {
					return '';
				}
				const t = (WEBINARIGNITION.translations || {});
				const fallback = advice.fallback || '';
				const recommended = advice.recommended || '';
				const missing = parseInt(advice.rows_missing, 10) || 0;
				const offset = Math.round(parseFloat(advice.offset_hours) || 0);

				let headline = t.csv_tz_headline || 'Your file has no timezone for every contact.';
				let detail = '';
				if (missing && fallback) {
					detail = (t.csv_tz_detail || '%1$d contacts would get %2$s, the timezone of this webinar.')
						.replace('%1$d', missing).replace('%2$s', fallback);
				}
				let warning = '';
				if (recommended) {
					warning = (t.csv_tz_mismatch || 'This webinar is held in %1$s, so your audience is probably in %2$s — %3$d hours away. Without a correction every reminder mail states the wrong time.')
						.replace('%1$s', advice.language || '')
						.replace('%2$s', recommended)
						.replace('%3$d', offset);
				}

				const options = [];
				if (recommended) {
					options.push({ value: recommended, label: recommended + ' — ' + (t.csv_tz_opt_language || 'matches the webinar language') + ' (' + (t.csv_tz_recommended || 'recommended') + ')', checked: true });
				}
				if (fallback && fallback !== recommended) {
					options.push({ value: fallback, label: fallback + ' — ' + (t.csv_tz_opt_webinar || 'timezone of this webinar'), checked: !recommended });
				}

				let html = '<div id="wi-csv-tz-notice" style="border:1px solid #d6a800;background:#fffaf0;border-radius:4px;padding:12px 14px;margin-bottom:14px;">';
				html += '<strong>⏰ ' + headline + '</strong>';
				if (detail) { html += '<div style="margin-top:4px;">' + detail + '</div>'; }
				if (warning) { html += '<div style="margin-top:4px;">' + warning + '</div>'; }
				html += '<div style="margin-top:10px;">';
				options.forEach(function (opt, i) {
					html += '<label style="display:block;margin-bottom:4px;cursor:pointer;">'
						+ '<input type="radio" name="wi_csv_tz_choice" value="' + opt.value + '"' + (opt.checked ? ' checked' : '') + '> '
						+ opt.label + '</label>';
				});
				html += '<label style="display:block;margin-bottom:4px;cursor:pointer;">'
					+ '<input type="radio" name="wi_csv_tz_choice" value="__other__"' + (options.length ? '' : ' checked') + '> '
					+ (t.csv_tz_opt_other || 'Choose another timezone') + ' </label>'
					+ '<input type="text" id="wi-csv-tz-other" placeholder="Europe/Berlin" style="margin-left:22px;max-width:260px;" />';
				html += '</div></div>';

				return html;
			}

			// #A2137: which timezone did the host pick? '' means "leave it as it is".
			function wiCsvSelectedTimezone() {
				const $picked = $('input[name="wi_csv_tz_choice"]:checked');
				if (!$picked.length) {
					return '';
				}
				if ($picked.val() === '__other__') {
					return ($('#wi-csv-tz-other').val() || '').trim();
				}
				return $picked.val() || '';
			}

			function showCsvMappingUI(headers, filePath, previewRow, tzAdvice, previewRows) {
				headers.unshift('');
				previewRow.unshift('');
				previewRows = (previewRows || []).map(function (row) {
					const copy = row.slice();
					copy.unshift('');
					return copy;
				});
				const requiredFields = (WEBINARIGNITION.webinar_map_fields && WEBINARIGNITION.webinar_map_fields.length)
					? WEBINARIGNITION.webinar_map_fields
					: (WEBINARIGNITION.webinar_map_labels || []).map(function (label) {
						return { key: label, label: label };
					});
				const tStr = (WEBINARIGNITION.translations || {});
				// #A2137: the timezone question sits above the table — it must be seen before mapping.
				let html = wiCsvTimezoneNotice(tzAdvice);
				// #A2136: an unmapped field stays visible and says so, instead of looking like an
				// empty dropdown the host has to interpret.
				const skipLabel = tStr.csv_map_skip || '— do not import —';
				html += '<table><thead><tr><th>Field</th><th>CSV Column</th><th>' + (tStr.csv_map_preview || 'Values from your file') + '</th></tr></thead><tbody>';

				requiredFields.forEach(function (field) {
					const fieldKey = field.key || field.label || field;
					const fieldLabel = field.label || field.key || field;
					const guessedHeader = wiCsvGuessHeader(headers.slice(1), field);
					const isRequired = ('optEmail' === fieldKey);
					html += `<tr>
						<td><strong>${fieldLabel}</strong>${isRequired ? ' <span style="color:#b32d2e;" title="' + (tStr.csv_map_required || 'required') + '">*</span>' : ''}</td>
						<td>
							<select name="map[${fieldKey}]">` +
								headers.map((h, i) => {
									const isSelected = (h === fieldKey || h === fieldLabel || (guessedHeader && h === guessedHeader)) ? 'selected' : '';
									return `<option value="${h}" ${isSelected}>${'' === h ? skipLabel : h}</option>`;
								}).join('') +
							`</select>
						</td>
						<td class="preview-cell" data-field="${fieldKey}"></td>
					</tr>`;
				});
			
				html += `</tbody></table><br>
				<span id="confirm-mapping" style="
					display: inline-block;
					padding: 10px 20px;
					background-color: #0073aa;
					color: #fff;
					border-radius: 4px;
					cursor: pointer;
					font-weight: bold;
					text-align: center;
				">Upload with Mapping</span>`;				$('#mapping-container').html(html).show();
			
				// Populate preview column on change
				$('#mapping-container select').on('change', function () {
					const selectedHeader = $(this).val();
					const previewIndex = headers.indexOf(selectedHeader);
					const fieldKey = $(this).attr('name').match(/\[(.*?)\]/)[1];
					const $cell = $(`.preview-cell[data-field="${fieldKey}"]`);

					if ('' === selectedHeader || previewIndex < 0) {
						$cell.html('<span style="color:#8a8a8a;">' + ((WEBINARIGNITION.translations || {}).csv_map_skip || '— do not import —') + '</span>');
						return;
					}
					// #A2136: up to three rows — one row cannot show whether a column is
					// consistently filled, which is what the host is actually judging here.
					const source = previewRows.length ? previewRows : [previewRow];
					const values = source.map(function (row) {
						const v = row[previewIndex];
						return (undefined === v || '' === v) ? '<span style="color:#c00;">(leer)</span>' : $('<div>').text(v).html();
					});
					$cell.html(values.join('<br>'));
				});
			
				// Trigger change once to populate defaults
				$('#mapping-container select').trigger('change');
			
				// Submit button logic
				$('#confirm-mapping').on('click', function () {
					const mapping = {};
					$('#mapping-container select').each(function () {
						const field = $(this).attr('name').match(/\[(.*?)\]/)[1];
						const csvColumn = $(this).val();
						if (!csvColumn) {
							return;
						}
						mapping[field] = csvColumn;
					});
					if (!Object.keys(mapping).length) {
						alert(WEBINARIGNITION.translations.map_csv_column_required);
						return;
					}
					const needsEmail = requiredFields.some(function (field) {
						return (field.key || field.label || field) === 'optEmail';
					});
					if (needsEmail && !mapping.optEmail) {
						alert(WEBINARIGNITION.translations.map_email_column_required);
						return;
					}
					uploadCsvWithMapping(filePath, mapping, wiCsvSelectedTimezone());
				});
			}
			
			function wiCsvRenderEmailListTable(list, title) {
				list = list || [];
				if (!list.length) {
					return '';
				}
				var html = '<h3 class="wi-csv-import-report__subtitle">' + title + '</h3>';
				html += '<table class="widefat striped wi-csv-import-report__table"><thead><tr><th>Email</th><th>Reason</th></tr></thead><tbody>';
				list.forEach(function (row) {
					var label = row.reason_label || row.reason || '';
					html += '<tr><td>' + $('<div>').text(row.email || '').html() + '</td><td>' + $('<div>').text(label).html() + '</td></tr>';
				});
				html += '</tbody></table>';
				return html;
			}

			function wiCsvRenderImportReportHtml(stats) {
				stats = stats || {};
				var total = parseInt(stats.total_rows, 10) || 0;
				var imported = parseInt(stats.imported, 10) || 0;
				var blocked = parseInt(stats.blocked_email, 10) || 0;
				var skippedDup = parseInt(stats.skipped_duplicate, 10) || 0;
				var skippedEmpty = parseInt(stats.skipped_empty_email, 10) || 0;
				var skippedBad = parseInt(stats.skipped_malformed, 10) || 0;
				var mailSkipped = parseInt(stats.imported_mail_skipped, 10) || 0;
				var html = '<h2 class="wi-csv-import-report__title">CSV import summary</h2>';
				html += '<p class="wi-csv-import-report__lead">Imported <strong>' + imported + '</strong> of <strong>' + total + '</strong> data row(s).</p>';
				if (blocked > 0) {
					html += '<p><strong>' + blocked + '</strong> email(s) were blocked and not imported.</p>';
					html += wiCsvRenderEmailListTable(stats.blocked_list, 'Blocked emails');
					if (stats.blocked_list_truncated) {
						html += '<p class="description">Showing the first 50 blocked addresses.</p>';
					}
				}
				if (mailSkipped > 0) {
					html += '<p><strong>' + mailSkipped + '</strong> lead(s) were imported but did not receive the signup email.</p>';
					html += wiCsvRenderEmailListTable(stats.mail_skipped_list, 'Signup email skipped');
					if (stats.mail_skipped_list_truncated) {
						html += '<p class="description">Showing the first 50 skipped signup emails.</p>';
					}
				}
				if (skippedDup > 0) {
					html += '<p>' + skippedDup + ' duplicate email(s) skipped.</p>';
				}
				if (skippedEmpty > 0) {
					html += '<p>' + skippedEmpty + ' row(s) had no valid email.</p>';
				}
				if (skippedBad > 0) {
					html += '<p>' + skippedBad + ' malformed row(s) skipped.</p>';
				}
				if (imported < 1 && blocked < 1) {
					html += '<p>No new leads were imported.</p>';
				}
				html += '<p class="wi-csv-import-report__hint">Tip: Remove disposable domains and fix invalid mail domains in your list before the next import.</p>';
				html += '<p><button type="button" class="button button-primary wi-csv-report-close">OK, reload list</button></p>';
				return html;
			}

			function wiCsvShowImportReport(stats, onClose) {
				$('#wi-csv-import-report-overlay').remove();
				var $overlay = $('<div id="wi-csv-import-report-overlay" class="wi-csv-import-report-overlay"></div>');
				var $dialog = $('<div class="wi-csv-import-report__dialog"></div>').html(wiCsvRenderImportReportHtml(stats));
				$overlay.append($dialog);
				$('body').append($overlay);
				$overlay.on('click', '.wi-csv-report-close', function () {
					$overlay.remove();
					if (typeof onClose === 'function') {
						onClose();
					} else {
						window.location.reload();
					}
				});
			}

			function uploadCsvWithMapping(filePath, mapping, fallbackTimezone) {
				$.ajax({
					url: ajaxurl,
					type: 'POST',
					data: {
						action: 'reh_wi_handle_csv_upload_mapped',
						security: window.wiRegJS.ajax_nonce,
						id:$('input[name="webinarignition_webinar_id"]').val(),
						mapping: mapping,
						file: filePath,
						// #A2137: '' means the host left it alone — the server then keeps the old behaviour.
						fallback_timezone: fallbackTimezone || '',
						// Reiter "CSV file" der Konsole: das Haekchen steht in einem versteckten Feld.
						// Fehlt es, schickt der Aufruf nichts mit und der Server mailt wie bisher.
						// Nicht "|| '1'": der Wert '0' ist wahrheitswertig falsch und wuerde zu '1'.
						send_mail: (function () {
							var $f = $('#wi-csv-sendmail');
							return $f.length ? String($f.val()) : '';
						}())
					},
					success: function(response) {
						if (response.success) {
							wiCsvShowImportReport(response.data || {});
						} else {
							var errMsg = (response.data && response.data.message) ? response.data.message : response.data;
							alert(errMsg || WEBINARIGNITION.translations.csv_import_failed);
						}
					},
					error: function(xhr) {
						var errMsg = WEBINARIGNITION.translations.csv_import_failed;
						if (xhr.responseJSON && xhr.responseJSON.data) {
							errMsg = xhr.responseJSON.data.message || xhr.responseJSON.data;
						}
						alert(errMsg);
						console.log(xhr);
					}
				});
			}
			// DELETE LEAD: liegt ausschliesslich in assets/webinarignition-frontend.js.
			// Der Handler hier lief zuerst, oeffnete einen leeren confirm() und loeschte ohne
			// die Inline-Bestaetigung der Zeile (gemessen 2026-10-30). Entfernt, statt ihn zu
			// einer zweiten Kopie zu machen.

// Delete Campaign

		$("#resetStats").on("click", function () {
			webinarignition_confirmation44();

			return false;
		});

		function webinarignition_confirmation44() {
			var answer = confirm(
				WEBINARIGNITION.translations.reset_campaign_stats_confirm
			);
			if (answer) {
				var data = {
					action: "webinarignition_reset_stats",
					security: wp_nonce,
					id: webinar_id,
				};

				$.post(ajaxurl, data, function (results) {
					window.location = WEBINARIGNITION.url.page_dashboard + webinar_id;
				});
			} else {
			}
		}

		// Image Add Media Btns

		$photoURLSelected = "";
		$photoWPEditorCheck = "";

		$(".launch_media_lib").on("click", function () {
			$photoURLSelected = $(this).attr("photoBox");

			tb_show("Test", "media-upload.php?type=image&TB_iframe=true");

			return false;
		});

		// Image Option Selector

		$(document).on("click", ".dub_select_image", function () {
			// Get Data
			$ID = $(this).attr("dsID");
			$Data = $(this).attr("dsData");
			// Set Data
			$("#" + $ID + "").val($Data);
			$("#" + $ID + "").trigger("change");
			// Set visible indicator
			$(".ds_" + $ID).removeClass("dub_select_image_selected");
			$(this).addClass("dub_select_image_selected");
			return false;
		});
		function generate_ar_settings() {
			$ar_settings.html("");
			$("<input>").attr("type", "hidden").attr("name", "ar_url").val($("#ar_url").val()).appendTo($ar_settings);
			$("<input>").attr("type", "hidden").attr("name", "ar_method").val($("#ar_method").val()).appendTo($ar_settings);

			$form_builder.find(".wi-form-fieldblock").each(function (elem) {
				var ar_mapping = $(this).find(".field__ar-mapping").val(),
					ar_field_name = $(this).find(".field__ar-name").val(),
					label_field_name = $(this).find(".field__label-name").val(),
					label = $(this).find(".field__label").val(),
					isRequired = $(this).find(".required_ar").is(":checked"),
					// multi col code
					// isShowInNewRow = $(this).find(".new_row_ar").is(":checked"),
					options = "";

				$("<input>").attr("type", "hidden").attr("name", "ar_fields_order[]").val(ar_field_name).appendTo($ar_settings);
				$("<input>").attr("type", "hidden").attr("name", ar_field_name).val(ar_mapping).appendTo($ar_settings);
				$("<input>").attr("type", "hidden").attr("name", label_field_name).val(label).appendTo($ar_settings);

				if ($(this).find(".field__options").length) {
					options = $(this).find(".field__options").val();
					$("<textarea>").attr("name", label_field_name.replace("lp_optin_custom", "lp_optin_custom_select")).val(options).appendTo($ar_settings);
				}

				if (isRequired) {
					$("<input>").attr("type", "hidden").attr("name", "ar_required_fields[]").val(ar_field_name).appendTo($ar_settings);
				}
				// multi col code
				// if (isShowInNewRow) {
				// 	$("<input>").attr("type", "hidden").attr("name", "ar_new_row_fields[]").val(ar_field_name).appendTo($ar_settings);
				// }

			});

			var hidden_fields = "";
			$("#wi-form-hidden-fields")
				.children(".field-group")
				.each(function () {
					var value = $(this).find(".fieldblock__value").val(),
						name = $(this).find(".fieldblock__name").val();

					hidden_fields += $("<input>").attr("type", "hidden").attr("name", name).val(value)[0].outerHTML;
				});
			$("<input>").attr("type", "hidden").attr("name", "ar_hidden").val(hidden_fields).appendTo($ar_settings);

			// Privacy Policy required toggle from the settings slot.
			if ($('#wi_pp_required_toggle').is(':checked')) {
				$("<input>").attr("type", "hidden").attr("name", "ar_required_fields[]").val("ar_privacy_policy").appendTo($ar_settings);
			}
			// lp_optin_privacy_policy text from settings textarea.
			var $ppTextarea = $('#lp_optin_privacy_policy');
			if ($ppTextarea.length) {
				$("<input>").attr("type", "hidden").attr("name", "lp_optin_privacy_policy").val($ppTextarea.val()).appendTo($ar_settings);
			}
		}
		webinarignition_pre_save = function () {
			generate_ar_settings();
			// Sync all HTML5 time inputs into hidden _submit fields so legacy PHP paths get a value.
			$( 'input[type="time"][data-wi-nopickatime]' ).each( function () {
				var $h5 = $( this ),
					name = $h5.attr( 'name' );
				if ( ! name ) { return; }
				var submitName = name + '_submit',
					$submit = $( 'input[name="' + submitName + '"]' );
				if ( ! $submit.length ) {
					$submit = $( '<input type="hidden" name="' + submitName + '" />' );
					$h5.after( $submit );
				}
				$submit.val( $h5.val() );
			});
		};

		// --------------------------------------------------------------------------------------
		// fix :: global save
		// --------------------------------------------------------------------------------------
		function wiGetTranslation(key, fallback) {
			return (typeof WEBINARIGNITION !== "undefined" && WEBINARIGNITION.translations && WEBINARIGNITION.translations[key]) ? WEBINARIGNITION.translations[key] : fallback;
		}

		function wiSaveButtonTarget($btn) {
			var $target = $btn.is("a") ? $btn : $btn.children("a").first();
			return $target.length ? $target : $btn;
		}

		function wiSetSaveButtonsState(state, $source) {
			var $buttons = $(".saveIt, .weDashSave");
			if ($source && $source.length) {
				$buttons = $buttons.add($source);
			}
			$buttons.each(function () {
				var $btn = $(this);
				var $target = wiSaveButtonTarget($btn);
				if (!$btn.data("wi-save-original-html")) {
					$btn.data("wi-save-original-html", $target.html());
				}
				if (state === "saving") {
					$btn.addClass("wi-save-busy").attr("aria-busy", "true");
					$target.html('<i class="icon-refresh wi-save-spin" aria-hidden="true"></i> ' + wiGetTranslation("save_saving", "Saving..."));
				} else if (state === "saved") {
					$btn.removeClass("wi-save-busy").addClass("wi-save-saved").removeAttr("aria-busy");
					$target.html('<i class="icon-ok" aria-hidden="true"></i> ' + wiGetTranslation("save_saved", "Saved"));
					window.setTimeout(function () {
						wiSetSaveButtonsState("idle", $source);
					}, 1400);
				} else {
					$btn.removeClass("wi-save-busy wi-save-saved").removeAttr("aria-busy");
					if ($btn.data("wi-save-original-html")) {
						$target.html($btn.data("wi-save-original-html"));
					}
				}
			});
		}

		function wiGetPostSaveReloadTarget() {
			var target = { tab: "tab2", section: "we_edit_webinar_video" };
			if (typeof isLocalStorageAvailable === "function" && isLocalStorageAvailable()) {
				var marker = wiStorageUtil.get("wi_reopen_after_save");
				wiStorageUtil.remove("wi_reopen_after_save");
				if (marker && typeof marker === "object") {
					target.tab = marker.tab || target.tab;
					target.section = marker.section || target.section;
				}
			}
			return target;
		}

		function wiGetCurrentDeepLinkState() {
			var tab = window.wiActiveTab || "";
			if (!tab && typeof isLocalStorageAvailable === "function" && isLocalStorageAvailable()) {
				tab = wiStorageUtil.get("wi_LastOpenedTab") || "tab1";
			}
			var section = "";
			var $openHead = $(".editableSectionHeading.editableSectionHeading_open").first();
			if ($openHead.length) {
				section = $openHead.attr("editsection") || "";
			}
			if (!section && typeof isLocalStorageAvailable === "function" && isLocalStorageAvailable()) {
				section = wiStorageUtil.get("wi_lastOpenedSection") || "";
			}
			return { tab: tab || "tab1", section: section };
		}

		function wiStashReopenAfterSaveFromUi() {
			if (typeof isLocalStorageAvailable !== "function" || !isLocalStorageAvailable()) {
				return;
			}
			var state = wiGetCurrentDeepLinkState();
			if (state.tab && state.section) {
				wiStorageUtil.set("wi_reopen_after_save", { tab: state.tab, section: state.section });
			}
		}

		function wiValueFromName(data, name) {
			var parts = [];
			String(name).replace(/([^\[\]]+)/g, function (match) {
				parts.push(match);
			});
			if (!parts.length) {
				return undefined;
			}
			var value = data;
			for (var i = 0; i < parts.length; i++) {
				if (value == null || typeof value === "undefined") {
					return undefined;
				}
				value = value[parts[i]];
			}
			return value;
		}

		function wiToHtmlDate(value) {
			value = String(value || "");
			var m = value.match(/^(\d{2})-(\d{2})-(\d{4})$/);
			return m ? (m[3] + "-" + m[1] + "-" + m[2]) : value;
		}

		function wiApplyMailTabAdminNotices(notices, $container) {
			if (!notices || !notices.length) {
				return;
			}
			if (!$container || !$container.length) {
				$container = $(".weDashDateInner").first();
			}
			if (!$container.length) {
				return;
			}
			$container.find(".wi-mail-tab-notice").remove();
			var $anchor = $("#wi-renotify-pending-banner");
			notices.forEach(function (line) {
				if (!line) {
					return;
				}
				var $notice = $('<div class="notice notice-info inline wi-mail-tab-notice" style="margin:10px 0;padding:10px 14px;font-size:14px;line-height:1.6;"><p style="margin:0;font-size:14px;line-height:1.6;color:#1d2327;"></p></div>');
				$notice.find("p").text(line);
				if ($anchor.length) {
					$anchor.after($notice);
					$anchor = $notice;
				} else {
					$container.prepend($notice);
					$anchor = $notice;
				}
			});
		}

		function wiApplyRenotifyPendingBanner(saveData) {
			var $container = $(".weDashDateInner").first();
			if (!$container.length || !saveData) {
				return;
			}
			$("#wi-renotify-pending-banner").remove();
			if (!saveData.renotify_pending) {
				return;
			}
			var leadCount = parseInt(saveData.renotify_lead_count, 10) || 0;
			if (leadCount < 1) {
				return;
			}
			var campaignId = saveData.campaign_id || (saveData.webinar && saveData.webinar.id) || "";
			var message = saveData.renotify_message || "Event time changed. Reminders are not yet re-sent.";
			var buttonLabel = saveData.renotify_button || ("Send re-notification to " + leadCount + " registrants now");
			var $banner = $('<div id="wi-renotify-pending-banner" class="wi-renotify-pending-banner" style="margin:12px 0;padding:12px 16px;background:#fff8e5;border:1px solid #e6c200;border-radius:4px;"></div>');
			$banner.append('<p style="margin:0 0 10px;font-size:14px;line-height:1.6;color:#1d2327;"></p>');
			$banner.find("p").text(message);
			var $btn = $('<button type="button" class="button button-primary wi-renotify-send-btn" id="wi-send-event-renotify"></button>');
			$btn.attr("data-campaign-id", campaignId);
			$btn.attr("data-lead-count", leadCount);
			$btn.text(buttonLabel);
			$banner.append($btn);
			$container.prepend($banner);
		}

		function wiApplyPostSaveAdminUi(saveData) {
			if (!saveData || typeof saveData !== "object") {
				return;
			}
			if (saveData.webinar_switch_status) {
				var status = saveData.webinar_switch_status;
				$("#webinar_switch").val(status);
				$(".webinarStatus").removeClass("webinarStatusSelected");
				$(".webinarStatus").each(function () {
					var $el = $(this);
					var linkStatus = $el.attr("data-wi-webinar-switch") || $el.attr("data") || "";
					if (linkStatus === status) {
						$el.addClass("webinarStatusSelected");
					}
				});
			}
			wiApplyRenotifyPendingBanner(saveData);
			wiApplyMailTabAdminNotices(saveData.admin_notices);
			// P91 #A1071: refresh the 100ms settings tab in place (room status, notices, buttons)
			// instead of forcing a full page reload after room creation.
			if (saveData["100ms_admin"] && typeof window.wiApply100msAdminPayload === "function") {
				window.wiApply100msAdminPayload(saveData["100ms_admin"]);
			}
		}

		function wiIsEmptyEditorHtml(html) {
			if (html == null) {
				return true;
			}
			var s = String(html).replace(/<[^>]+>/g, '').replace(/&nbsp;|\u00a0/g, ' ').replace(/\s+/g, ' ').trim();
			return !s;
		}

		function wiGetWebinarSnapshot() {
			if (!window.WEBINARIGNITION) {
				return null;
			}
			return WEBINARIGNITION.webinar || WEBINARIGNITION.webinar_record || null;
		}

		function wiGuardLazyEditorSaveValues() {
			var snap = wiGetWebinarSnapshot();
			if (!snap) {
				return;
			}
			$("#editApp textarea.wi-lazy-wpeditor").each(function () {
				var name = this.name || this.id;
				if (!name) {
					return;
				}
				var serverVal = wiValueFromName(snap, name);
				if (typeof serverVal !== 'string' || wiIsEmptyEditorHtml(serverVal)) {
					return;
				}
				if (!wiIsEmptyEditorHtml(this.value)) {
					return;
				}
				this.value = serverVal;
			});
		}

		function wiHydrateSavedWebinar(data) {
			if (!data || typeof data !== "object") {
				return;
			}
			$("#editApp").find("select, input, textarea").each(function () {
				var el = this;
				var $el = $(el);
				var name = $el.attr("name");
				if (!name || name === "security" || name === "action" || name === "id") {
					return;
				}
				var value = wiValueFromName(data, name);
				if (typeof value === "undefined" && name.slice(-2) === "[]") {
					value = data[name.slice(0, -2)];
				}
				if (typeof value === "undefined" || (value !== null && typeof value === "object" && !Array.isArray(value))) {
					return;
				}
				if (el.type === "checkbox") {
					if (Array.isArray(value)) {
						el.checked = value.map(String).indexOf(String(el.value)) !== -1;
					} else {
						el.checked = String(value) === String(el.value) || value === true || String(value) === "1" || String(value) === "yes";
					}
					return;
				}
				if (el.type === "radio") {
					el.checked = String(value) === String(el.value);
					return;
				}
				if (el.type === "date") {
					value = wiToHtmlDate(value);
				}
				if ($el.is("select") && el.multiple && Array.isArray(value)) {
					$el.val(value.map(String));
				} else {
					$el.val(value == null ? "" : value);
				}
				if (el.tagName && el.tagName.toLowerCase() === "textarea" && window.wiSharedEditor && typeof window.wiSharedEditor.setContent === "function") {
					window.wiSharedEditor.setContent(el.id, value == null ? "" : value);
				}
				if (el.tagName && el.tagName.toLowerCase() === "textarea" && window.wiRichTextLite && typeof window.wiRichTextLite.setContent === "function" && el.getAttribute("data-wi-rtl-inited") === "1") {
					window.wiRichTextLite.setContent(el.id, value == null ? "" : value);
				} else if (el.tagName && el.tagName.toLowerCase() === "textarea" && window.tinyMCE && tinyMCE.get(el.id)) {
					tinyMCE.get(el.id).setContent(value == null ? "" : value);
				}
			});
			for (var n = 1; n <= 5; n++) {
				$("#email_notiff_date_" + n + ", #email_notiff_time_" + n).trigger("change");
			}
			// Hydrate re-triggers date/time change for mail sync — do not run Master-Switch Countdown impulse.
			window.wiSkipMasterSwitchDateImpulse = true;
			$("#webinar_date, #webinar_start_time").trigger("change");
			window.setTimeout(function () {
				window.wiSkipMasterSwitchDateImpulse = false;
			}, 1500);
			if (typeof window.wiMailNotifTab8Refresh === "function") {
				window.wiMailNotifTab8Refresh();
			}
			if (typeof window.wiLoadRegPreviews === "function" && $("#tab9").is(":visible")) {
				$(".page-preview-frame").removeAttr("src").closest(".page-preview-frame-wrapper").removeClass("wi-preview-loaded");
				window.wiLoadRegPreviews();
			}
			if (WEBINARIGNITION) {
				WEBINARIGNITION.webinar = data;
			}
		}

		// WEBINAR-TITEL UND GASTGEBER (Tobias 2026-08-06): der Server hat den Save abgelehnt,
		// weil dieser Zug den Titel oder den Gastgebernamen geleert haette (inc/callback2.php).
		// Hier steht nur, was der Gastgeber davon SIEHT: der Satz am Feld, der rote Rahmen, und
		// der Wert, der noch in der Datenbank steht — zurueck ins Feld UND in die Kopfzeile.
		//
		// Warum die Kopfzeile mitmuss: der `input`-Handler weiter oben spiegelt jede Eingabe
		// sofort in `.weName`. Wer das Titelfeld leert, hat den Kopf also schon leer gesehen,
		// bevor irgendetwas gespeichert war. Ohne diese Zeile bliebe der Kopf leer, waehrend die
		// Datenbank weiter den alten Titel traegt — genau die zwei Wahrheiten, um die es geht.
		function wiMarkRequiredEmptyFields(payload) {
			var fields = payload && payload.wi_required_empty;
			if (!fields || typeof fields !== "object") {
				return false;
			}
			var restore = (payload && payload.wi_required_restore) || {};
			var $firstField = null;
			var wiSawVisibleField = false;
			Object.keys(fields).forEach(function (name) {
				// Some fields post a hidden twin and show the real box under the same id (the AR
				// form action URL is `#ar_url` on screen and `[name="ar_url"]` in the payload).
				// getElementById, not a `#name` selector: a key with brackets would throw and stop
				// the whole handler before the sentence is placed.
				var $inputs = $('#editApp [name="' + name + '"]').add($(document.getElementById(name)));
				if (!$inputs.length) {
					return;
				}
				if (Object.prototype.hasOwnProperty.call(restore, name)) {
					var kept = restore[name] == null ? "" : restore[name];
					$inputs.val(kept);
					// The title lives in three inputs plus the dark header line — one truth.
					if (name === "webinarURLName2") {
						$(".webinar-title-input").val(kept);
						$(".weName").text(kept);
					}
				}
				var $visible = $inputs.filter(":visible").first();
				var $target = $visible.length ? $visible : $inputs.first();
				if ($visible.length) {
					wiSawVisibleField = true;
				}
				$target.addClass("invalid");
				$target.one("input", function () {
					$(this).removeClass("invalid");
					$(this).nextAll(".wi-required-field-msg").first().remove();
				});
				if (!$target.nextAll(".wi-required-field-msg").length) {
					$("<p class='description wi-required-field-msg'></p>")
						.css({ color: "#b32d2e", margin: "6px 0 0" })
						.text(fields[name])
						.insertAfter($target);
				}
				if (!$firstField) {
					$firstField = $target;
				}
			});
			if ($firstField) {
				$firstField.trigger("focus");
			}
			// True only when the sentence really stands where the host looks. A field in a tab he
			// is not on would otherwise refuse the save with no visible reason at all.
			return wiSawVisibleField;
		}

		// `onRejected` (optional, dritter Parameter): laeuft, wenn der Server diesen Zug ablehnt.
		// Aufrufstellen, die ihren eigenen Knopf vor dem Speichern auf "Saving…" setzen und ihn
		// nur im Rueckruf zurueckstellen (der AR-Test in assets/webinarignition-webinar.js),
		// wuerden sonst mit stehendem Knopf zurueckbleiben, weil `cbf` bei Ablehnung nicht laeuft.
		window.webinarignition_saveIt = function (cbf, $sourceButton, onRejected) {
			if (window.wiSavingInProgress) {
				return;
			}
			window.wiSavingInProgress = true;
			function wiSaveDone(aborted) {
				window.clearTimeout(window._wiSaveSafetyTimer);
				window.wiSavingInProgress = false;
				if (aborted) wiSetSaveButtonsState("idle", $sourceButton);
			}
			// Safety timeout: release lock after 30s regardless (e.g. JS error in .done()).
			window.clearTimeout(window._wiSaveSafetyTimer);
			window._wiSaveSafetyTimer = window.setTimeout(function () { wiSaveDone(true); }, 30000);
			wiSetSaveButtonsState("saving", $sourceButton);
			if (window.wiSharedEditor && typeof window.wiSharedEditor.syncAll === "function") {
				window.wiSharedEditor.syncAll();
			}
			if (window.wiRichTextLite && typeof window.wiRichTextLite.syncAll === "function") {
				window.wiRichTextLite.syncAll();
			}
			wiGuardLazyEditorSaveValues();
			webinarignition_pre_save();


			// Loop Through all WP Editors
			$(".wp-editor-wrap")
				.each(function () {
					var editorId = this.id; // get ID wp-ID-wrap
					editorId = editorId.replace("wp-", ""); // replace pre-fix
					editorId = editorId.replace("-wrap", ""); // replace post-fix

					if ($("#wp-" + editorId + "-wrap").hasClass("tmce-active")) {
						// on Visual State
						var content = tinyMCE.get(editorId).getContent();
						$("#" + editorId).val(content);
					} else {
						// on HTML state
						var content = $("#" + editorId).val();
					}
				})
				.promise()
				.done(function () {
					// on complete

					// fix :: YouTube video settings
					var videoSettings = ["webinar_iframe_source", "webinar_live_video"];
					var editAppElement = document.getElementById("editApp");

					videoSettings.forEach(function (setting) {
						if (typeof editAppElement[setting] !== "undefined") {
							var videoElement = editAppElement[setting];

							var htmlContent = videoElement.value;

							if (htmlContent.indexOf("youtube") > 0 && htmlContent.indexOf("[video") < 0) {
								var iframeObject = null; // iframe object
								var divElement = document.createElement("div"); // div element
								var url = null; // string URL
								var urlParams = { rel: 0, autoplay: 1, start: 0 }; // add items to url
								var item = null; // item variable
								var addItemText = null; // add item text
								var delimiter = null; // url variable delimiter

								divElement.innerHTML = htmlContent;

								iframeObject = divElement.getElementsByTagName("iframe")[0];
								url = iframeObject.src;

								Object.keys(urlParams).forEach(function (item) {
									if (url.indexOf(item) < 0) {
										delimiter = url.indexOf("?") < 0 ? "?" : "&";
										addItemText = delimiter + item + "=";

										url += addItemText + urlParams[item];
									}
								});

								videoElement.value = htmlContent.split(iframeObject.src).join(url);
							}
						}
					});

					/**
					 * its important to not include select elements inside #additional_auto_time_template div
					 * because each time when user saves if we will not add the .not it will save an additional entry of this template
					 * because with out .not jquery works even on our templates.
					 */
					
					var $formFields = $("#editApp")
					.find("select, input, textarea") // Find all form elements
					.not("#additional_auto_time_template select"); // Exclude select elements inside #additional_auto_time_template div
					var formData = $formFields.serializeArray();
					var webinarStatus = $("#webinar_status").prop("checked")
						? "published"
						: "draft";
					formData.push({ name: "webinar_status", value: webinarStatus });

					// The form declares what it had on screen. serializeArray() drops unchecked
					// checkboxes and never sees a field a tab did not render, so the server alone
					// cannot tell "the host cleared this" from "this tab does not show it". With
					// this list it can: only a declared name may be emptied, everything else keeps
					// its stored value. That is what stops a save from the Übersicht wiping the
					// mail templates (measured on a customer site, 2026-08-27).
					var wiScopeNames = {};
					var wiCheckboxNames = {};
					$formFields.each(function () {
						var fieldName = this.name;
						if (!fieldName) {
							return;
						}
						if (fieldName.slice(-2) === "[]") {
							fieldName = fieldName.slice(0, -2);
						}
						wiScopeNames[fieldName] = true;
						if (this.type === "checkbox") {
							wiCheckboxNames[fieldName] = true;
						}
					});
					formData.push({ name: "wi_form_fields", value: Object.keys(wiScopeNames).join(",") });
					formData.push({ name: "wi_form_checkboxes", value: Object.keys(wiCheckboxNames).join(",") });
					if (window.wiAllowClearOnce) {
						formData.push({ name: "wi_allow_clear", value: "1" });
					}
					window.wiAllowClearOnce = false;

					$.post(ajaxurl, formData, null, "json")
					.done(function (data) {
						// fix :: dirty-forms :: sync (clean)
						if (typeof $.fn.areYouSure === "function") {
							$("form").areYouSure();
							$("form.dirty-check").areYouSure();
							$("form").areYouSure({
								message: WEBINARIGNITION.translations.changes_not_saved_warning,
							});
						}

						if (typeof cbf === "function") {
							// WEBINAR-TITEL UND GASTGEBER (Prueferbefund 2026-08-06): Der Server lehnt einen
							// Zug, der Titel oder Gastgebername leeren wuerde, mit HTTP 200 + success:false ab
							// (inc/callback2.php) — also im .done()-Zweig, nicht in .fail(). Ohne diese Abfrage
							// lief `cbf(data)` und danach wiSetSaveButtonsState("saved"): der Knopf meldete
							// "Gespeichert", die Vorschau oeffnete, kein Satz am Feld — und kein einziges Feld
							// dieses Zuges war geschrieben, weil der Halt vor dem ersten Schreibvorgang sitzt.
							// Derselbe Satz und derselbe rote Rahmen wie im Zweig ohne Rueckruf weiter unten.
							if (data && data.success === false) {
								wiSaveDone();
								wiSetSaveButtonsState("idle", $sourceButton);
								var wiFieldErrorShown = wiMarkRequiredEmptyFields(data && data.data);
								if (!wiFieldErrorShown) {
									wiShowMasterSwitchNotice($( ".saveIt" ).first(), (data && data.data && data.data.message) || wiGetTranslation("save_error", "Could not save settings."), true);
								}
								if (typeof onRejected === "function") {
									onRejected(data);
								}
								return;
							}
							cbf(data);
							wiSaveDone();
							wiSetSaveButtonsState("saved", $sourceButton);
							// The animation editor's exception from the host-photo re-render lasts for
							// exactly ONE save — the one that just wrote the animation. Without this
							// reset the flag stayed 1, so every later save in the same form skipped
							// the photo sync and a changed host photo never reached the registration
							// (Prüfer 2026-11-26).
							$("#wi_animation_edited").val("0");
						} else {
							window.onbeforeunload = null;
							$(window).off("beforeunload");
							window.onbeforeunload = function () {
								return null; // return null to avoid pop up
							};
							if (data && data.success && data.data && data.data.reload_required) {
								wiSaveDone();
								wiSetSaveButtonsState("saved", $sourceButton);
								var reloadTarget = wiGetPostSaveReloadTarget();
								var reloadUrl = new URL(window.location.href);
								reloadUrl.searchParams.set("wi_tab", reloadTarget.tab);
								reloadUrl.searchParams.set("wi_section", reloadTarget.section);
								reloadUrl.searchParams.set("wi_editor", "1");
								window.setTimeout(function () {
									window.location.assign(reloadUrl.toString());
								}, 350);
								return;
							}
							// Text fields that arrived empty although something was saved kept their
							// text; the save itself went through. Ask once — and if the clear was
							// meant, save again before hydrating, because hydrating would put the
							// kept text back into the form and the second save would send it again.
							if (data && data.success && data.data && data.data.wi_kept_content && data.data.wi_kept_content.length) {
								if (window.confirm(data.data.wi_kept_content_message || "")) {
									window.wiAllowClearOnce = true;
									wiSaveDone();
									window.setTimeout(function () {
										window.webinarignition_saveIt(null, $sourceButton);
									}, 50);
									return;
								}
							}
							if (data && data.success && data.data && data.data.webinar) {
								try {
									wiHydrateSavedWebinar(data.data.webinar);
									wiApplyPostSaveAdminUi(data.data);
								} catch (e) {
									if (window.console) console.error("WI post-save ui error:", e);
								}
								wiSaveDone();
								wiSetSaveButtonsState("saved", $sourceButton);
								// The animation editor's exception from the host-photo re-render lasts
								// for exactly ONE save. Without this reset the flag stayed 1 and every
								// later save in this form skipped the photo sync (Prüfer 2026-11-26).
								$("#wi_animation_edited").val("0");
							} else {
								wiSaveDone();
								wiSetSaveButtonsState("idle", $sourceButton);
								var wiFieldErrorShownNoCb = wiMarkRequiredEmptyFields(data && data.data);
								if (!wiFieldErrorShownNoCb) {
									wiShowMasterSwitchNotice($( ".saveIt" ).first(), (data && data.data && data.data.message) || wiGetTranslation("save_error", "Could not save settings."), true);
								}
							}
						}
					})
					.fail(function () {
						wiSaveDone();
						wiSetSaveButtonsState("idle", $sourceButton);
						wiShowMasterSwitchNotice($( ".saveIt" ).first(), wiGetTranslation("save_error", "Could not save settings."), true);
					});
				});
		};

		// --------------------------------------------------------------------------------------
		// Save Parts ::

		var nonce = window.WEBINARIGNITION.nonce;
		var ajax_url = window.WEBINARIGNITION.ajax_url;
		var webinar = window.WEBINARIGNITION.webinar_record;
		$(document).on("click", "#wi-100ms-dedicate-shared-room", function (event) {
			event.preventDefault();
			if (window.wiSavingInProgress) {
				return false;
			}
			$("#wi_100ms_dedicate_shared_room").val("yes");
			if (typeof isLocalStorageAvailable === "function" && isLocalStorageAvailable()) {
				wiStorageUtil.set("wi_reopen_after_save", { tab: "tab2", section: "we_edit_webinar_video" });
			}
			window.webinarignition_saveIt(null, $(this));
			return false;
		});
		$( '.saveIt' ).on( 'click', function( event ) {
			event.preventDefault();
			var $btn = $( this );
			if ( window.wiSavingInProgress ) {
				return false;
			}
			// #A1136: stuck disabled-date-time can be a stale AJAX race — revalidate before alert.
			var isDateLocked = $btn.hasClass( 'disabled-date-time' ) || $( '#saveIt' ).hasClass( 'disabled-date-time' );
			if ( isDateLocked ) {
				checkIffuturewebinar().then( function( isFuture ) {
					if ( ! isFuture ) {
						alert( save_past_message );
						return;
					}
					$( '#saveIt, .saveIt' ).removeClass( 'disabled-date-time' );
					wiStashReopenAfterSaveFromUi();
					webinarignition_saveIt( null, $btn );
				} ).catch( function() {
					$( '#saveIt, .saveIt' ).removeClass( 'disabled-date-time' );
					wiStashReopenAfterSaveFromUi();
					webinarignition_saveIt( null, $btn );
				} );
				return false;
			}
			wiStashReopenAfterSaveFromUi();
			webinarignition_saveIt( null, $btn );
		});

		// Tabs For Editing App
		$(".editItem").on("click", function () {
			$tab_id = $(this).attr("tab");

			wi_showTab($tab_id);
			/**
			 * Save the active tab information in localStorage
			 * webinarignition own wrapper function for centralize error handling, key management, and serialization logic. 
			 */
			if(isLocalStorageAvailable()){
				wiStorageUtil.set("wi_LastOpenedTab", $tab_id);
				wiStorageUtil.remove("wi_lastOpenedSection")
			}
				
			return false;
		});

		function wi_forceOpenEditSection(sectionId) {
			if (!sectionId) {
				return;
			}
			var $head = $('[editsection="' + sectionId + '"]');
			var $panel = $('#' + sectionId);
			if (!$head.length || !$panel.length) {
				return;
			}
			if (!$panel.is(':visible')) {
				$panel.slideDown(200);
			}
			$head.addClass('editableSectionHeading_open');
			$head.find('.toggleIcon').removeClass('icon-chevron-down').addClass('icon-chevron-up');
			if (window.wiSharedEditor && typeof window.wiSharedEditor.initInContainer === "function") {
				window.setTimeout(function () { window.wiSharedEditor.initInContainer(sectionId); }, 250);
			}
			if (typeof isLocalStorageAvailable === 'function' && isLocalStorageAvailable()) {
				wiStorageUtil.set('wi_lastOpenedSection', sectionId);
			}
		}

		function wi_setupChecklistScrollTo(target) {
			if (!target) {
				return;
			}
			var $target = $(target);
			if (!$target.length && target.charAt(0) !== '#') {
				$target = $('#' + target);
			}
			if (!$target.length) {
				return;
			}
			var top = $target.offset().top - 90;
			$('html, body').animate({ scrollTop: top }, 300);
		}

		function wi_setupChecklistNavigate(opts) {
			opts = opts || {};
			var tab = opts.tab || '';
			var section = opts.section || '';
			var scroll = opts.scroll || '';
			var afterMs = 0;
			if (tab && typeof wi_showTab === 'function') {
				wi_showTab(tab);
				$('[tab="' + tab + '"]').addClass('editSelected');
				afterMs = 120;
			}
			setTimeout(function () {
				if (section) {
					wi_forceOpenEditSection(section);
				}
				setTimeout(function () {
					if (scroll) {
						wi_setupChecklistScrollTo(scroll);
					} else if (section) {
						wi_setupChecklistScrollTo('[editsection="' + section + '"]');
					}
				}, section ? 280 : 80);
			}, afterMs);
		}

		// #A831b: the server only enqueues wp_enqueue_editor()/wp_enqueue_media() on the dashboard
		function wiLoadScript(url, version) {
			return new Promise(function (resolve, reject) {
				if (!url) {
					reject(new Error("missing script url"));
					return;
				}
				var src = url + (version ? (url.indexOf("?") >= 0 ? "&" : "?") + "ver=" + encodeURIComponent(version) : "");
				var existing = document.querySelector('script[src="' + src + '"]');
				if (existing) {
					resolve();
					return;
				}
				var script = document.createElement("script");
				script.src = src;
				script.onload = function () { resolve(); };
				script.onerror = function () { reject(new Error("script load failed")); };
				document.body.appendChild(script);
			});
		}

		function wiLoadStylesheet(url, version) {
			return new Promise(function (resolve, reject) {
				if (!url) {
					reject(new Error("missing stylesheet url"));
					return;
				}
				var href = url + (version ? (url.indexOf("?") >= 0 ? "&" : "?") + "ver=" + encodeURIComponent(version) : "");
				var existing = document.querySelector('link[href="' + href + '"]');
				if (existing) {
					resolve();
					return;
				}
				var link = document.createElement("link");
				link.rel = "stylesheet";
				link.href = href;
				link.onload = function () { resolve(); };
				link.onerror = function () { reject(new Error("stylesheet load failed")); };
				document.head.appendChild(link);
			});
		}

		function wiTabNeedsEditorStack(tabId) {
			return tabId === "tab3" || tabId === "tab5" || tabId === "tab6" || tabId === "tab8";
		}

		function wiUrlHasEditorStack() {
			try {
				if (new URL(window.location.href).searchParams.get("wi_editor") === "1") {
					return true;
				}
			} catch (wiUrlEditorErr) {
				/* ignore */
			}
			// Campaign editor enqueues TinyMCE without ?wi_editor=1 (#A1133b).
			return !!(window.wiLazyAssets && window.wiLazyAssets.needsSharedEditor === "1");
		}

		function wiShowEditorLoadingHint(tabId) {
			var tab = document.getElementById(tabId);
			if (!tab) {
				return;
			}
			var panels = tab.querySelectorAll(".we_edit_area");
			for (var i = 0; i < panels.length; i++) {
				var panel = panels[i];
				if (panel.offsetParent === null && panel.style.display === "none") {
					continue;
				}
				if (!panel.querySelector("textarea.wi-lazy-wpeditor") || panel.querySelector(".wi-editor-loading-hint")) {
					continue;
				}
				var hint = document.createElement("p");
				hint.className = "wi-editor-loading-hint";
				hint.style.cssText = "margin:8px 0;font-size:13px;color:#666;";
				hint.textContent = wiGetTranslation("editor_loading", "Editor loading…");
				panel.insertBefore(hint, panel.firstChild);
			}
		}

		function wiClearEditorLoadingHint(tabId) {
			var tab = document.getElementById(tabId);
			if (!tab) {
				return;
			}
			var hints = tab.querySelectorAll(".wi-editor-loading-hint");
			for (var j = 0; j < hints.length; j++) {
				if (hints[j].parentNode) {
					hints[j].parentNode.removeChild(hints[j]);
				}
			}
		}

		window.wiEnsureWpEditorStack = function (callback) {
			if (typeof wp !== "undefined" && wp.editor && typeof wp.editor.initialize === "function") {
				if (callback) {
					callback();
				}
				return Promise.resolve();
			}
			var cfg = window.wiLazyAssets || {};
			if (!cfg.wpEditorLoader) {
				if (callback) {
					callback();
				}
				return Promise.resolve();
			}
			if (window.wiWpEditorStackLoading) {
				return window.wiWpEditorStackLoading.then(function () {
					if (callback) {
						callback();
					}
				});
			}
			window.wiWpEditorStackLoading = wiLoadScript(cfg.wpEditorLoader, "")
				.then(function () {
					if (callback) {
						callback();
					}
				})
				.catch(function () {
					window.wiWpEditorStackLoading = null;
				});
			return window.wiWpEditorStackLoading;
		};

		window.wiEnsureSharedEditorStack = function (callback) {
			var cfg = window.wiLazyAssets || {};
			if (window.wiSharedEditor && typeof window.wiSharedEditor.setupTab === "function") {
				if (callback) {
					callback();
				}
				return Promise.resolve();
			}
			if (cfg.needsSharedEditor === "1") {
				var wiSharedPollTries = 0;
				function wiPollSharedEditorReady() {
					if (window.wiSharedEditor && typeof window.wiSharedEditor.setupTab === "function") {
						if (callback) {
							callback();
						}
						return;
					}
					if (++wiSharedPollTries > 80) {
						if (callback) {
							callback();
						}
						return;
					}
					window.setTimeout(wiPollSharedEditorReady, 50);
				}
				wiPollSharedEditorReady();
				return Promise.resolve();
			}
			if (window.wiSharedEditorStackLoading) {
				return window.wiSharedEditorStackLoading.then(function () {
					if (callback) {
						callback();
					}
				});
			}
			var version = cfg.editorVersion || "";
			window.wiSharedEditorStackLoading = wiLoadStylesheet(cfg.richTextLiteCss, version)
				.then(function () { return wiLoadScript(cfg.richTextLiteJs, version); })
				.then(function () { return wiLoadStylesheet(cfg.sharedEditorCss, version); })
				.then(function () { return wiLoadScript(cfg.sharedEditorJs, version); })
				.then(function () {
					if (callback) {
						callback();
					}
				})
				.catch(function () {
					window.wiSharedEditorStackLoading = null;
				});
			return window.wiSharedEditorStackLoading;
		};

		function wiInitColorPickersIn(tabId) {
			var $pickers = $("#" + tabId + " .cp-picker");
			if (!$pickers.length) {
				return;
			}
			function bindPickers() {
				$pickers.each(function () {
					var $el = $(this);
					if ($el.data("wi-color-inited")) {
						return;
					}
					if (!$.fn.wpColorPicker) {
						return;
					}
					$el.wpColorPicker({
						clear: function () {
							$(this).prev().find(".cp-picker").val("transparent");
						}
					});
					$el.data("wi-color-inited", 1);
				});
			}
			if ($.fn.wpColorPicker) {
				bindPickers();
				return;
			}
			try {
				var url = new URL(window.location.href);
				if (url.searchParams.get("wi_tab") === tabId) {
					return;
				}
				url.searchParams.set("wi_tab", tabId);
				window.location.assign(url.toString());
			} catch (wiColorTabErr) {}
		}

		// Prefer server-side TinyMCE enqueue on campaign editor (id=…). Reload to ?wi_editor=1
		// only if wp.editor is still missing (legacy hosts / list view). Guarded once per view.
		function wiLoadEditorStackFor(tabId, sectionId) {
			if (window.wiEditorStackReloadTriggered) {
				return false;
			}
			if (window.wiEditorHostUseLite && window.wiEditorHostUseLite()) {
				wiInitLiteEditorsIn(tabId);
				return false;
			}
			if (wiUrlHasEditorStack()) {
				if (tabId) {
					wiInitLazyEditorsIn(tabId, 0);
				}
				return false;
			}
			if (typeof wp !== "undefined" && wp.editor && typeof wp.editor.initialize === "function") {
				return false;
			}
			window.wiEditorStackReloadTriggered = true;
			var reloadUrl = new URL(window.location.href);
			reloadUrl.searchParams.set("wi_editor", "1");
			if (tabId) {
				reloadUrl.searchParams.set("wi_tab", tabId);
			}
			if (!sectionId) {
				sectionId = wiGetCurrentDeepLinkState().section;
			}
			if (sectionId) {
				reloadUrl.searchParams.set("wi_section", sectionId);
			}
			window.location.assign(reloadUrl.toString());
			return true;
		}

		// #A290 hybrid: WI Rich Text Lite on WP.com / broken TinyMCE hosts.
		function wiInitLiteEditorsIn(tabId) {
			if (!window.wiRichTextLite || typeof window.wiRichTextLite.init !== "function") {
				return false;
			}
			var items = window.wiRichTextLite.getPlaceholderItems();
			$("#" + tabId + " textarea.wi-lazy-wpeditor").each(function () {
				var id = this.id;
				if (!id || this.getAttribute("data-wi-editor-inited") === "1") {
					return;
				}
				this.setAttribute("data-wi-editor-inited", "1");
				window.wiRichTextLite.init(id, { placeholderItems: items });
			});
			return true;
		}

		// #A302 perf: lazy-init the rich-text editors of a tab only when that tab becomes visible.
		// The dashboard renders ~26 editors as plain textareas (class .wi-lazy-wpeditor); without
		// this they would all be TinyMCE-initialised at page load (~5-7s). Initialising on tab-open
		// (and only once, guarded by data-wi-editor-inited) inits visible editors instead.
		function wiInitLazyEditorsIn(tabId, retries){
			retries = (typeof retries === "number") ? retries : 0;
			var $lazyEditors = $("#" + tabId + " textarea.wi-lazy-wpeditor");
			if (!$lazyEditors.length) {
				return;
			}
			wiShowEditorLoadingHint(tabId);
			function wiRunLazyEditorInit() {
				if (window.wiSharedEditor && typeof window.wiSharedEditor.setupTab === "function") {
					if (typeof wp === "undefined" || !wp.editor || typeof wp.editor.initialize !== "function") {
						var wiHasEditorParam = wiUrlHasEditorStack();
						if (!wiHasEditorParam && retries >= 2) {
							wiLoadEditorStackFor(tabId);
							return;
						}
						var wiEditorRetryMax = wiHasEditorParam ? 80 : 12;
						if (retries < wiEditorRetryMax) {
							window.setTimeout(function () { wiInitLazyEditorsIn(tabId, retries + 1); }, 100);
							return;
						}
						if (!wiHasEditorParam) {
							wiLoadEditorStackFor(tabId);
						} else {
							wiClearEditorLoadingHint(tabId);
						}
						return;
					}
					window.wiSharedEditor.setupTab(tabId);
					wiClearEditorLoadingHint(tabId);
					return;
				}
				if (window.wiEditorHostUseLite && window.wiEditorHostUseLite()) {
					wiInitLiteEditorsIn(tabId);
					wiClearEditorLoadingHint(tabId);
					return;
				}
				var wiStackHasEditorParam = wiUrlHasEditorStack();
				var wiStackCfg = window.wiLazyAssets || {};
				if (wiStackHasEditorParam || wiStackCfg.needsSharedEditor === "1") {
					if (retries < 80) {
						window.setTimeout(function () { wiInitLazyEditorsIn(tabId, retries + 1); }, 100);
						return;
					}
					if (wiStackHasEditorParam) {
						wiClearEditorLoadingHint(tabId);
						return;
					}
				}
				wiLoadEditorStackFor(tabId);
			}
			if (window.wiSharedEditor && typeof window.wiSharedEditor.setupTab === "function") {
				wiRunLazyEditorInit();
				return;
			}
			if (wiTabNeedsEditorStack(tabId) || $lazyEditors.length) {
				window.wiEnsureSharedEditorStack(wiRunLazyEditorInit);
				return;
			}
			wiInitLiteEditorsIn(tabId);
		}

		// #A303 perf: expose the lazy editor initialiser so the early (pre-bundle) tab switcher in
		// editapp.php can hand off editor initialisation once this bundle has loaded.
		window.wiInitLazyEditorsIn = wiInitLazyEditorsIn;

		$(document).on("click", ".wi_upload_image_btn, .wi_upload_media_btn, .insert-media, .add_media", function (e) {
			if (typeof wp !== "undefined" && wp.media) {
				return;
			}
			e.preventDefault();
			e.stopImmediatePropagation();
			var state = wiGetCurrentDeepLinkState();
			wiStashReopenAfterSaveFromUi();
			wiLoadEditorStackFor(state.tab || window.wiActiveTab || "tab1", state.section);
			return false;
		});

		function wi_showTab(tabId){
			$(".editItem").removeClass("editSelected");
			$(`[tab="${tabId}"]`).addClass('editSelected');
			$(".tabber").hide();
			$("#" + tabId + "").show();
			window.wiActiveTab = tabId;
			wiInitColorPickersIn(tabId);
			wiInitLazyEditorsIn(tabId);
		}

		const wi_clearUrlParam = (param) =>{
			 // Create a URL object from the current URL
			var url = new URL(window.location.href);

			// Check if the "webinar_saved" parameter exists
			if(url.searchParams.has(`${param}`)){
				// Remove the parameter
				url.searchParams.delete(`${param}`);

				// Update the URL in the browser's address bar without reloading the page
				window.history.replaceState({}, document.title, url.toString());
 			 }
		}
		const wi_ShowLastOpenedTab = () => {
			var urlParams = new URLSearchParams(window.location.search);
			var urlTab = urlParams.get("wi_tab");

			// #A303 perf: if the user already navigated via the early (pre-bundle) tab switcher and
			// there is no special routing param, respect that choice and just initialise its editors.
			if (window.wiUserPickedTab && window.wiActiveTab
				&& urlParams.get('wi_created') !== '1'
				&& urlParams.get('wi_setup_checklist') !== '1'
				&& !urlTab
				&& urlParams.get('webinar_saved') !== 'true') {
				wi_showTab(window.wiActiveTab);
				var urlSectionEarly = urlParams.get('wi_section');
				if (urlSectionEarly && $('[editsection="' + urlSectionEarly + '"]').length) {
					wi_forceOpenEditSection(urlSectionEarly);
					wi_clearUrlParam('wi_section');
				} else {
					wi_lastOpenedSection();
				}
				return;
			}

			if (urlParams.get('wi_setup_checklist') === '1') {
				wi_showTab('tab1');
				$('[tab="tab1"]').addClass('editSelected');
				if (typeof isLocalStorageAvailable === 'function' && isLocalStorageAvailable()) {
					wiStorageUtil.set('wi_LastOpenedTab', 'tab1');
				}
				var setupStep = urlParams.get('wi_setup_step') || 'registration';
				window.setTimeout(function () {
					wi_scrollToSetupChecklistSlow(null, setupStep);
				}, 400);
				wi_clearUrlParam('wi_setup_checklist');
				wi_clearUrlParam('wi_setup_step');
				return;
			}

			if (urlParams.get('wi_created') === '1') {
				wi_showTab('tab1');
				$('[tab="tab1"]').addClass('editSelected');
				if (typeof isLocalStorageAvailable === 'function' && isLocalStorageAvailable()) {
					wiStorageUtil.set('wi_LastOpenedTab', 'tab1');
				}
				wi_scrollToDashboardPagePreviewsSlow(function () {
					wi_revealPageCreatedBadges();
					var $badges = $('#wi-dashboard-page-previews .wi-page-created-badge');
					var lastBadgeMs = $badges.length ? (($badges.length - 1) * 450 + 300) : 0;
					var pauseMs = 1000;
					window.setTimeout(function () {
						wi_scrollToSetupChecklistSlow();
					}, lastBadgeMs + pauseMs);
				});
				wi_clearUrlParam('wi_created');
				return;
			}

			if (urlTab && $('[tab="' + urlTab + '"]').length) {
				if (window.wiUserPickedTab && window.wiActiveTab === urlTab) {
					wiInitLazyEditorsIn(urlTab);
				} else {
					wi_showTab(urlTab);
				}
				var urlSection = urlParams.get('wi_section');
				var targetSection = urlSection;
				if (!targetSection && urlTab === 'tab3') {
					targetSection = 'we_edit_lp_ar';
				}
				if (targetSection && $('[editsection="' + targetSection + '"]').length) {
					wi_forceOpenEditSection(targetSection);
				} else if (!urlTab) {
					wi_lastOpenedSection();
				}
				if (isLocalStorageAvailable()) {
					wiStorageUtil.set("wi_LastOpenedTab", urlTab);
				}
				window.setTimeout(function () {
					wi_clearUrlParam("wi_tab");
					wi_clearUrlParam("wi_section");
				}, 0);
			} else if (urlParams.get("webinar_saved") === "true") {
				var lastOpenedTab = wiStorageUtil.get("wi_LastOpenedTab");
				if (lastOpenedTab) {
					wi_showTab(lastOpenedTab);
					wi_lastOpenedSection();
					wi_clearUrlParam("webinar_saved");
				}
			}else{
				$('[tab="tab1"]').addClass('editSelected');
			}
		};
		wi_ShowLastOpenedTab();


		// Privacy Policy visibility pill toggles.
		$(document).on('click', '.wi-pp-vis-toggle', function() {
			var $label = $(this);
			$label.closest('.wi-pp-vis-toggle-group').find('.wi-pp-vis-toggle').each(function() {
				$(this).css({'background':'#f8f8f8','color':'#333','border-color':'#d0d0d0','font-weight':'400'});
				$(this).removeClass('wi-pp-vis-toggle--active');
			});
			$label.css({'background':'#0074A2','color':'#fff','border-color':'#0074A2','font-weight':'600'});
			$label.addClass('wi-pp-vis-toggle--active');
			$label.find('input[type="radio"]').prop('checked', true);
		});
		// EU webinar timezone hint: show when the selected webinar timezone is in the EU/EEA/UK/CH list.
		(function wi_initEuWebinarTzAdminHint() {
			var WI = (typeof window.WEBINARIGNITION !== 'undefined') ? window.WEBINARIGNITION : null;
			var ids = WI && WI.eu_tz_identifiers ? WI.eu_tz_identifiers : [];
			var title = WI && WI.admin_eu_tz_hint_title ? WI.admin_eu_tz_hint_title : '';
			var body = WI && WI.admin_eu_tz_hint_text ? WI.admin_eu_tz_hint_text : '';
			if (!ids.length || !title || !body) {
				return;
			}
			function wiPpVisSuppressesEuTzHint() {
				var $r = $('input.wi-pp-vis-radio[name="gdpr_field_visibility"]:checked');
				if (!$r.length) {
					return false;
				}
				var v = String($r.val() || '');
				return v === 'always' || v === 'eu_only';
			}
			function wiSyncAllEuTzHints() {
				syncOne($('#webinar_timezone'));
				$('select.wi_webinar_timezone, select.wi_webinar_timezone_create').each(function () {
					syncOne($(this));
				});
			}
			var set = {};
			for (var i = 0; i < ids.length; i++) {
				if (ids[i]) {
					set[String(ids[i])] = 1;
				}
			}
			function hintHost($sel) {
				if (!$sel || !$sel.length) {
					return $();
				}
				var $host = $sel.data('wiEuTzHintHost');
				if ($host && $host.length) {
					return $host;
				}
				var sid = $sel.attr('id') || ('wi-tz-' + String(Math.random()).slice(2, 8));
				var $box = $('<div class="notice notice-warning wi-eu-wb-tz-hint" style="display:none;margin-top:8px;max-width:860px;"><p class="wi-eu-wb-tz-hint-title" style="margin:0 0 6px;font-weight:600;"></p><p class="wi-eu-wb-tz-hint-body" style="margin:0;"></p></div>');
				$box.attr('id', 'wi-eu-wb-tz-hint-wrap-' + sid);
				$box.find('.wi-eu-wb-tz-hint-title').text(title);
				$box.find('.wi-eu-wb-tz-hint-body').text(body);
				$sel.after($box);
				$sel.data('wiEuTzHintHost', $box);
				return $box;
			}
			function syncOne($sel) {
				if (!$sel || !$sel.length) {
					return;
				}
				var tz = String($sel.val() || '');
				var $h = hintHost($sel);
				if (wiPpVisSuppressesEuTzHint()) {
					$h.hide();
					return;
				}
				if (tz && set[tz]) {
					$h.show();
				} else {
					$h.hide();
				}
			}
			$(document).on('change', '#webinar_timezone, select.wi_webinar_timezone, select.wi_webinar_timezone_create', function () {
				syncOne($(this));
			});
			$(document).on('change', 'input.wi-pp-vis-radio[name="gdpr_field_visibility"]', function () {
				wiSyncAllEuTzHints();
			});
			$(document).on('click', '.wi-pp-vis-toggle', function () {
				setTimeout(wiSyncAllEuTzHints, 0);
			});
			syncOne($('#webinar_timezone'));
			$('select.wi_webinar_timezone, select.wi_webinar_timezone_create').each(function () {
				syncOne($(this));
			});
		})();

		/**
		 * Date And Time Preview Tabs JavaScript
		 */
			let wi_activeDateTimePreviewTab = null;

			function wi_showDateAndTimePreview(wi_tabNumber) {
				let wi_newTab = $('#wi_tab' + wi_tabNumber);

				if (wi_activeDateTimePreviewTab === wi_newTab[0]) return;

				if (wi_activeDateTimePreviewTab) {
					$(wi_activeDateTimePreviewTab).slideUp(500, function () {
						wi_activeDateTimePreviewTab = wi_newTab[0];
						wi_slideDateAndTimePreviewDown(wi_newTab);
					});
				} else {
					wi_activeDateTimePreviewTab = wi_newTab[0];
					wi_slideDateAndTimePreviewDown(wi_newTab);
				}
			}

			function wi_slideDateAndTimePreviewDown(element) {
				$(element).slideDown(500);
			}

			$('.wi_tab').click(function () {
				let wi_tabNumber = $(this).data('tab');
				wi_showDateAndTimePreview(wi_tabNumber);
			});





		
		function isLocalStorageAvailable() {
			try {
			  const testKey = '__storage_test__';
			  localStorage.setItem(testKey, testKey);
			  localStorage.removeItem(testKey);
			  return true;
			} catch (e) {
			  return false;
			}
		}


		function phpToPickadate(str) {
			// First convert to Moment format using existing phpToMoment function
			let momentFormat = phpToMoment(str);
			
			// Then convert Moment format to Pickadate format
			let replacements = {
				'MMMM': 'mmmm',  // Full month name
				'MMM': 'mmm',    // Short month name
				'dddd': 'dddd',  // Full weekday (Moment -> Pickadate)
				'ddd': 'ddd',    // Short weekday
				'MM': 'mm',      // Month with leading zero
				'M': 'm',        // Month without leading zero
				'DD': 'dd',      // Day with leading zero
				'D': 'd',        // Day without leading zero
				'YYYY': 'yyyy',  // Full year
				'YY': 'yy'       // Short year
			};
		
			// Sort keys by length (longest first) to avoid partial replacements
			let sortedKeys = Object.keys(replacements).sort((a, b) => b.length - a.length);
			
			sortedKeys.forEach(key => {
				momentFormat = momentFormat.split(key).join(replacements[key]);
			});
		
			return momentFormat;
		}
		jQuery(document).ready(function($) {
			// A047: helper – read time from pickatime hidden submit field, or fall back to
			// the HTML5 native time input (webinar_start_time) if no _submit field exists.
			function wiReadCurrentTime() {
				var v = $("[name='webinar_start_time_submit']").val();
				return v || $("[name='webinar_start_time']").val() || '';
			}

			$("#date-change-message").remove();

			// Store original values on page load
			let originalValues = {
				date: $("[name='webinar_date']").val(),
				time: wiReadCurrentTime(),
				timezone: $("[name='webinar_timezone']").val()
			};
			// #A1136: ignore stale check_webinar_time_change responses (race).
			var wiDateCheckSeq = 0;
		
			// Function to check if webinar was moved forward via AJAX
			function checkIfMovedForward() {
				console.log(originalValues);
				const currentDate = $("[name='webinar_date']").val() || $("[name='webinar_date_submit']").val() || "";
				const currentTime = wiReadCurrentTime();
				const currentTimezone = $("[name='webinar_timezone']").val();
				const webinar_id = $("[name='wi_webinar_id_resend_mail']").val();
				if (!webinar_id) {
					return $.Deferred().resolve(null);
				}

				return $.ajax({
					url: ajaxurl,
					type: 'POST',
					data: {
						action: 'check_webinar_time_change',
						original_date: originalValues.date,
						original_time: originalValues.time,
						original_timezone: originalValues.timezone,
						new_date: currentDate,
						new_time: currentTime,
						webinar_id: webinar_id,
						new_timezone: currentTimezone,
						wp_nonce : wp_nonce
					}
				}).then(function(response) {
					console.log('response');
					console.log(response);
					if ( typeof response !== 'string' && typeof response !== 'boolean' ) {
						console.warn('[WI] check_webinar_time_change: unexpected response shape');
						return null;
					}
					return response === true || response === 'true';
				});
			}

			// Event handlers for all three fields
			$("[name='webinar_date'], [name='webinar_start_time'], #webinar_timezone").on('change', function() {
				// Skip Countdown impulse after save hydrate (programmatic change), keep baseline in sync.
				if ( window.wiSkipMasterSwitchDateImpulse ) {
					originalValues = {
						date: $("[name='webinar_date']").val() || $("[name='webinar_date_submit']").val() || "",
						time: wiReadCurrentTime(),
						timezone: $("[name='webinar_timezone']").val()
					};
					$('#saveIt, .saveIt').removeClass('disabled-date-time');
					return;
				}
				var seq = ++wiDateCheckSeq;
				checkIfMovedForward()
					.then(function(isFuture) {
						if ( seq !== wiDateCheckSeq ) {
							return;
						}
						if ( isFuture === null ) {
							// Do not lock save on transport/parse ambiguity.
							$('#saveIt, .saveIt').removeClass('disabled-date-time');
							return;
						}
						originalValues = {
							date: $("[name='webinar_date']").val() || $("[name='webinar_date_submit']").val() || "",
							time: wiReadCurrentTime(),
							timezone: $("[name='webinar_timezone']").val()
						};
						if (isFuture) {
						$('#date-change-message').remove();
						$('#saveIt, .saveIt').removeClass('disabled-date-time');
						// Re-assert Countdown independently of Save, even if already selected.
						if ( typeof window.wiForceCountdownImpulse === "function" ) {
							window.wiForceCountdownImpulse();
						}
					} else {
						$('#date-change-message').remove();
						$('#saveIt, .saveIt').addClass('disabled-date-time');
					}
					})
					.catch(function(error) {
						if ( seq !== wiDateCheckSeq ) {
							return;
						}
						console.error('Error checking webinar time:', error);
						$('#saveIt, .saveIt').removeClass('disabled-date-time');
					});
			});
		});
		
		
		
		$(document).on("change", "#webinar_timezone", function (event) {
			// On create form: update time input to show current time in the newly selected timezone.
			if ( $(".createWrapper").length && typeof moment !== "undefined" && typeof moment.tz !== "undefined" ) {
				var newTz = $( this ).val();
				if ( newTz && moment.tz.zone( newTz ) ) {
					var nowInTz   = moment().tz( newTz );
					var ymdInTz   = nowInTz.format( 'YYYY-MM-DD' );
					var timeInTz  = nowInTz.format( 'HH:mm' );
					// Update date field to today in the new TZ if it was empty or today's date.
					var $dateField = $( '#webinar_date[type="date"]' );
					if ( ! $dateField.val() ) {
						$dateField.val( ymdInTz );
					}
					$( '#webinar_start_time[data-wi-nopickatime]' ).val( timeInTz );
					wiUpdateDateTimePreview();
				}
			}
			// Legacy #date-change-message removed (4.11.19).
			 // Check if the #notify_current_user field exists
			 if ($("#notify_current_user").length > 0) {

				// Add or update the message below the date field
				// let messageContainer = $("#date-change-message");
				// if (!messageContainer.length) {
				// If the message container doesn't exist, create it
				// 	$("#webinar_timezone").after(
				// 		$date_change_message
				// 	);
				// } else {
				// Update the message if it already exists
				// 	messageContainer.html($date_change_message);
				// }
			}
				
		});

		$(document).on("click", "#wi-send-event-renotify", function (event) {
			event.preventDefault();
			var $btn = $(this);
			var campaignId = $btn.data("campaign-id");
			var leadCount = parseInt($btn.data("lead-count"), 10) || 0;
			var confirmMsg = (typeof webinarignitionTranslations !== "undefined" && webinarignitionTranslations.renotify_confirm)
				? webinarignitionTranslations.renotify_confirm.replace("%d", leadCount)
				: ("Send confirmation email and queue reminders for " + leadCount + " registrants?");
			if (!confirm(confirmMsg)) {
				return;
			}
			$btn.prop("disabled", true);
			$.ajax({
				url: ajaxurl,
				type: "POST",
				data: {
					action: "wi_mail_event_renotification",
					security: wp_nonce,
					campaign_id: campaignId
				},
				success: function (response) {
					$("#wi-renotify-pending-banner").remove();
					var doneMsg = "Re-notification started.";
					if (response && response.data && response.data.message) {
						doneMsg = response.data.message;
					}
					wiApplyMailTabAdminNotices([doneMsg]);
				},
				error: function () {
					$btn.prop("disabled", false);
					alert(WEBINARIGNITION.translations.renotification_failed);
				}
			});
		});

		// A069: Native HTML5 date inputs replaced pickadate.js.
		// Sync notification date fields when the main webinar_date changes.
		(function() {
			var $webinarDate = $("#webinar_date");
			if ( ! $webinarDate.length || $webinarDate.attr("type") !== "date" ) { return; }

			var previousDateValue = $webinarDate.val() || "";

			function toYmd(dateObj) {
				var y = dateObj.getFullYear();
				var m = String(dateObj.getMonth() + 1).padStart(2, "0");
				var d = String(dateObj.getDate()).padStart(2, "0");
				return y + "-" + m + "-" + d;
			}

			$webinarDate.on("change", function() {
				var newVal = this.value; // Y-m-d
				if ( ! newVal ) { return; }

				var selectedDate = new Date(newVal + "T12:00:00");
				var prevDate = previousDateValue ? new Date(previousDateValue + "T12:00:00") : null;

				// Date moved forward — show notification message
				if ( prevDate && selectedDate > prevDate ) {
					if ( prevDate ) {
						$("#wi_live_previous_date").val(previousDateValue);
					}
				}

				// Sync notification dates (Tab 8) if they exist
				var $n1 = $("#email_notiff_date_1");
				if ( $n1.length ) {
					var dayBefore = new Date(selectedDate.getTime());
					dayBefore.setDate(dayBefore.getDate() - 1);
					$n1.val(toYmd(dayBefore)).trigger("change");

					$("#email_notiff_date_2").val(newVal).trigger("change");
					$("#email_notiff_date_3").val(newVal).trigger("change");
					$("#email_notiff_date_4").val(newVal).trigger("change");

					var dayAfter = new Date(selectedDate.getTime());
					dayAfter.setDate(dayAfter.getDate() + 1);
					$("#email_notiff_date_5").val(toYmd(dayAfter)).trigger("change");
				}

				previousDateValue = newVal;
			});
		})();

		// A070: When main event time (HTML5) changes, keep notification times aligned (live webinars only).
		function wiPad2(n) { return String(n).padStart(2, "0"); }
		function wiHHmmFromDate(d) {
			return wiPad2(d.getHours()) + ":" + wiPad2(d.getMinutes());
		}
		function wiSyncNotificationTimesFromEventTime() {
			var $t = $("#webinar_start_time");
			if ( ! $t.length || $t.attr("type") !== "time" ) { return; }
			if ( ! $("#email_notiff_time_1").length ) { return; }
			var raw = $t.val() || "";
			if ( ! raw ) { return; }
			var parts = raw.split(":");
			var h = parseInt(parts[0], 10);
			var mi = parseInt(parts[1], 10);
			if ( isNaN(h) || isNaN(mi) ) { return; }
			var ref = new Date(2000, 0, 1, h, mi, 0, 0);
			$("#email_notiff_time_1").val(wiHHmmFromDate(ref));
			var d2 = new Date(ref.getTime());
			d2.setHours(d2.getHours() - 1);
			$("#email_notiff_time_2").val(wiHHmmFromDate(d2));
			$("#email_notiff_time_3").val(wiHHmmFromDate(ref));
			var d4 = new Date(ref.getTime());
			d4.setHours(d4.getHours() + 1);
			$("#email_notiff_time_4").val(wiHHmmFromDate(d4));
			$("#email_notiff_time_5").val(wiHHmmFromDate(ref));
			if ( typeof webinarignition_pre_save === "function" ) {
				webinarignition_pre_save();
			}
		}
		$(document).on("change input", "#webinar_start_time", function () {
			wiSyncNotificationTimesFromEventTime();
		});

		// Toggle Edit Section

		$(".editableSectionHeading").on("click", function () {
			if ($(this).hasClass("editableSectionHeadingDASH")) return true;

			$getID = $(this).attr("editSection");
			$("#" + $getID).slideToggle();

			$(this).toggleClass("editableSectionHeading_open");

			$(this)
				.find(".toggleIcon")
				.toggleClass("icon-chevron-up icon-chevron-down");

			// if ( $(this).hasClass('editableSectionHeading_open') ) {
			var section = $(this).attr('editsection');
			if ($(this).hasClass('editableSectionHeading_open') && $('#' + section + ' .optionSelector.userSelected').length > 0) {
				$('#' + section + ' .optionSelector.optionSelectorSelected').trigger('click');
			}

			if ("wi_design_custom_thankyou_page" === $getID) {
				setTimeout(function () {
					var $tySel = $("#custom_thankyou_page");
					if ($tySel.length) {
						wiTySyncSavedSelection();
						wiTyRefreshToolbar($tySel);
					}
				}, 50);
			}

			if ($(this).hasClass('editableSectionHeading_open') && window.wiSharedEditor && typeof window.wiSharedEditor.initInContainer === "function") {
				setTimeout(function () { window.wiSharedEditor.initInContainer(section); }, 350);
			}

			if(isLocalStorageAvailable)
				wiStorageUtil.set("wi_lastOpenedSection", section);
			return false;
		});
		window.wiDashboardReady = true;

		function wi_lastOpenedSection() {
			// Select the element that has an editsection attribute equal to sectionId
			const sectionId = wiStorageUtil.get("wi_lastOpenedSection");
			if(!isLocalStorageAvailable || !sectionId) return;

			const section = $('[editsection="' + sectionId + '"]');
			if(!section.length) return;
			// #A1032: restore is open-only. Early open via wiEarlyToggleSection already
			// shows the panel before this bundle is ready; slideToggle() would CLOSE it
			// the moment the lazy editor mounts. Mirror wi_forceOpenEditSection().
			const $panel = $("#" + sectionId);
			const alreadyOpen = section.hasClass("editableSectionHeading_open") || $panel.is(":visible");
			if (!alreadyOpen) {
				$panel.slideDown();
				section
				  .find(".toggleIcon")
				  .removeClass("icon-chevron-down")
				  .addClass("icon-chevron-up");
			}
			section.addClass("editableSectionHeading_open");

			if ("wi_design_custom_thankyou_page" === sectionId) {
				setTimeout(function () {
					var $tySel = $("#custom_thankyou_page");
					if ($tySel.length) {
						wiTySyncSavedSelection();
						wiTyRefreshToolbar($tySel);
					}
				}, 50);
			}

			if (window.wiSharedEditor && typeof window.wiSharedEditor.initInContainer === "function") {
				setTimeout(function () { window.wiSharedEditor.initInContainer(sectionId); }, 350);
			}

			//   $('html, body').animate({
			// 	scrollTop: $(`#${sectionId}`).offset().top - 200
			//   }, 1000);

		  }
		
		var paid_pay_url_clone = $("#paid_pay_url").clone();
		var paid_pay_url_parent = $("#wi_checkout_url_field").find(".inputSection");

		function wiRegScSelectWarnRefresh() {
			var $sel = $("#custom_registration_page");
			if (!$sel.length) {
				return;
			}
			var $btn = $sel.closest(".wi-reg-sc-select-row").find(".wi-reg-sc-select-warn");
			if (!$btn.length) {
				return;
			}
			var show = false;
			var msg = "";
			var edit = "";
			var view = "";
			$sel.find("option:selected").each(function () {
				var $o = $(this);
				var v = $o.val();
				if (!v) {
					return;
				}
				var ok = $o.data("wiHasSc");
				if (ok === 0 || ok === "0") {
					show = true;
					if (!msg) {
						msg = $o.data("wiMsg") || "";
						edit = $o.data("editUrl") || "";
						view = $o.data("viewUrl") || "";
					}
				}
			});
			if (show) {
				$btn.attr("data-wi-msg", msg).attr("data-edit-url", edit).attr("data-view-url", view);
				$btn.show();
			} else {
				$btn.hide();
			}
		}

		var custom_registration_page_selects = $(
			"#custom_registration_page, #custom_registration_page.inputFieldTemplateSelect"
		).on("change", function (event) {



			/**
			 * this on change function was calling with no reason when select on Protected webinar ID on tab6 
			 * so this statement will prevent to execute this function 
			 */
			if ($('.editNav [tab="tab6"]').hasClass('editSelected')) return;
			



			custom_registration_page_selects.not(this).get(0).selectedIndex =
				this.selectedIndex;

			if ($(this).val() != "") {
				let paid_thank_you_url = $(this)
					.find(":selected")
					.data("paid-thank-you-url");
				if (paid_thank_you_url) {
					$("#tab3 input#paid_thank_you_url").val(paid_thank_you_url);
				}
			} else {
				let paid_thank_you_url = $(
					"#tab9 span#default_paid_thank_you_url"
				).data("url");
				if (paid_thank_you_url) {
					$("#tab3 input#paid_thank_you_url").val(paid_thank_you_url);
				}
			}

			if (
				custom_registration_page_selects
					.not(this)
					.hasClass("inputFieldTemplateSelect")
			) {
				custom_registration_page_selects.not(this).trigger("change");
			}

			wiRegScSelectWarnRefresh();
		});
		wiRegScSelectWarnRefresh();

		var wiTyPageSavedVal = "";

		function wiTySyncSavedSelection() {
			var $sel = $("#custom_thankyou_page");
			if ($sel.length) {
				wiTyPageSavedVal = ($sel.val() || "").trim();
			}
		}

		function wiTySelectionChanged() {
			var $sel = $("#custom_thankyou_page");
			if (!$sel.length) {
				return false;
			}
			return ($sel.val() || "").trim() !== wiTyPageSavedVal;
		}

		function wiTyIsAutoValue(val) {
			return (val || "").trim() === "";
		}

		function wiTyOptionPreviewUrl($sel) {
			var val = ($sel.val() || "").trim();
			var $def = $("#wi_ty_default_gb_page_id");
			var defUrl = ($def.attr("data-default-preview-url") || $def.attr("data-url") || $def.data("url") || "").toString();
			if (wiTyIsAutoValue(val)) {
				return defUrl;
			}
			var $opt = $sel.find(":selected");
			if (!$opt.length) {
				return defUrl;
			}
			var access = ($sel.attr("data-webinar-access") || "public").toString();
			var url = "";
			if (access === "protected") {
				url = ($opt.attr("data-protected-url") || "").toString();
			} else {
				url = ($opt.attr("data-public-url") || "").toString();
			}
			if (!url) {
				url = ($opt.attr("data-url") || "").toString();
			}
			return url || defUrl;
		}

		function wiTyRefreshResetButton($sel) {
			var $btn = $(".wi-ty-reset-default-btn");
			if (!$btn.length || !$sel.length) {
				return;
			}
			if (wiTyIsAutoValue($sel.val())) {
				$btn.hide();
			} else {
				$btn.show();
			}
		}

		function wiTyRefreshStatus($sel) {
			var $status = $(".wi-ty-admin-status");
			if (!$status.length || !$sel.length) {
				return;
			}
			var $opt = $sel.find(":selected");
			var label = ($opt.text() || "").trim();
			if (wiTyIsAutoValue($sel.val())) {
				$status.text(label ? ("Using default: " + label) : "Using default thank-you page");
			} else if (label) {
				$status.text("Using custom: " + label);
			} else {
				$status.text("");
			}
		}

		function wiTyRefreshToolbar($sel) {
			wiTyPreviewUrlFromSelect($sel);
			wiTyRefreshResetButton($sel);
			wiTyRefreshStatus($sel);
		}

		function wiTyPreviewUrlFromSelect($sel) {
			var url = wiTyOptionPreviewUrl($sel);
			var $def = $("#wi_ty_default_gb_page_id");
			var defUrl = ($def.attr("data-url") || $def.data("url") || "").toString();
			var $section = $sel.closest(".editSection");
			var $row = $sel.closest(".wi-reg-sc-select-row");
			$(".webinarPreviewLinkInput[data-page='custom_thankyou_page']").val(url);
			$section.find(".webinarPreviewLinkInput").val(url);
			var $preview = $row.find(".wi-ty-preview-btn");
			var $previewItem = $row.find(".wi-ty-preview-item");
			if ($preview.length) {
				if (url) {
					$preview.attr("href", url).removeAttr("aria-disabled");
					$previewItem.show();
				} else if (defUrl) {
					$preview.attr("href", defUrl).removeAttr("aria-disabled");
					$previewItem.show();
				} else {
					$preview.attr("href", "#").attr("aria-disabled", "true");
					$previewItem.hide();
				}
			}
			if (url) {
				$("a.custom_thankyou_page-webinarPreviewLinkDefaultHolder").attr("href", url);
				$("a.custom_thankyou_page-webinarPreviewLinkHolder").not(".wi-ty-preview-btn").attr("href", url).show();
				$(".custom_thankyou_page-webinarPreviewLinkEmptyHolder").hide();
			}
			if (typeof update_custom_template_urls === "function") {
				update_custom_template_urls();
			}
		}

		$(document.body).on("change input", "#custom_thankyou_page", function () {
			wiTyRefreshToolbar($(this));
		});

		function wiTyAdminToolbarInit() {
			var $sel = $("#custom_thankyou_page");
			if (!$sel.length) {
				return;
			}
			wiTySyncSavedSelection();
			wiTyRefreshToolbar($sel);
		}

		wiTyAdminToolbarInit();
		if (window.location.hash === "#wi_design_custom_thankyou_page") {
			var $tyTab = $('.editNav [tab="tab9"]');
			if ($tyTab.length) {
				$tyTab.trigger("click");
			}
			setTimeout(function () {
				var $tySec = $('[editsection="wi_design_custom_thankyou_page"]');
				if ($tySec.length && !$tySec.hasClass("editableSectionHeading_open")) {
					$tySec.trigger("click");
				}
			}, 400);
		}


		$(document.body).on("click", ".wi-ty-notice-copy-sc", function (e) {
			e.preventDefault();
			var copy = ($(this).attr("data-copy") || "").toString();
			if (!copy) {
				return;
			}
			var $btn = $(this);
			var done = function () {
				var orig = $btn.data("wiOrigLabel") || $btn.text();
				$btn.data("wiOrigLabel", orig);
				$btn.text(((window.wiUiText && window.wiUiText.copied) || "Copied!"));
				setTimeout(function () {
					$btn.text(orig);
				}, 2000);
			};
			if (navigator.clipboard && navigator.clipboard.writeText) {
				navigator.clipboard.writeText(copy).then(done);
			} else {
				var $t = $("<textarea>").val(copy).appendTo("body").select();
				document.execCommand("copy");
				$t.remove();
				done();
			}
		});

		$(document.body).on("click", ".wi-ty-reset-default-btn", function (e) {
			e.preventDefault();
			var $sel = $("#custom_thankyou_page");
			if (!$sel.length) {
				return;
			}
			$sel.val("").trigger("change");
		});

		$(document.body).on("click", ".wi-ty-preview-btn", function (e) {
			e.preventDefault();
			var $btn = $(this);
			if ($btn.attr("aria-disabled") === "true") {
				return;
			}
			var $sel = $("#custom_thankyou_page");
			var url = ($btn.attr("href") || "").trim();
			if ((!url || url === "#") && $sel.length) {
				url = wiTyOptionPreviewUrl($sel);
			}
			if (!url || url === "#") {
				return;
			}
			var openPreview = function () {
				window.open(url, "_blank", "noopener,noreferrer");
			};
			if (wiTySelectionChanged() && typeof window.webinarignition_saveIt === "function") {
				window.webinarignition_saveIt(function () {
					wiTySyncSavedSelection();
					openPreview();
				});
			} else {
				openPreview();
			}
		});

		// Option Selector
		$(document).on("click", ".optionSelector", function (e) {
			e.preventDefault();
			// class userSelected will point out that user have made a selection 
			$(this).addClass("userSelected"); // Mark as changed
			$getID = $(this).attr("data-id");
			$getVALUE = $(this).attr("data-value");

			var wi_wc_display_field = $("#wi_wc_display_field").data("field-value");
			if (wi_wc_display_field === 0) {
				if ($getVALUE === "woocommerce") {
					paid_pay_url_parent
						.empty()
						.append(
							"<p>" + paid_pay_url_clone.data("message-woocommerce") + "</p>"
						);
				} else {
					paid_pay_url_parent.empty().append(paid_pay_url_clone);
				}
			}

			if ($getVALUE === "paypal") {
				$("#paid_pay_url")
					.attr("placeholder", $("#paid_pay_url").data("url-" + $getVALUE))
					.addClass("paypal_check")
					.trigger("blur");
			} else {
				$("#paid_pay_url")
					.attr("placeholder", $("#paid_pay_url").data("url-" + $getVALUE))
					.removeClass("paypal_check");
			}

			// Set value (scope to .editSection — Integration tab has duplicate webinar_live_overlay ids)
			var $wiOptionSection = $(this).closest(".editSection");
			var $wiOptionInput = $wiOptionSection.find("#" + $getID);
			if (!$wiOptionInput.length) {
				$wiOptionInput = $("#" + $getID).first();
			}
			$wiOptionInput
				.val($getVALUE)
				.trigger("change");

			// Set Selected
			$wiOptionSection.find(".opts-grp-" + $getID).removeClass("optionSelectorSelected");
			$(this).addClass("optionSelectorSelected");

			var wiNotifToggleSections = {
				email_signup: "we_edit_email_signup",
				email_notiff_1: "we_edit_email_signup_1",
				email_notiff_2: "we_edit_email_signup_2",
				email_notiff_3: "we_edit_email_signup_3",
				email_notiff_4: "we_edit_email_signup_4",
				email_notiff_5: "we_edit_email_signup_5"
			};
			if (wiNotifToggleSections[$getID]) {
				$('.editableSectionHeading[editSection="' + wiNotifToggleSections[$getID] + '"]').toggleClass("wi-edit-toggle--disabled", $getVALUE === "off");
			}

			// Set Icon
			$wiOptionSection.find(".opts-grp-" + $getID)
				.find("i")
				.removeClass("icon-circle");
			$wiOptionSection.find(".opts-grp-" + $getID)
				.find("i")
				.addClass("icon-circle-blank");
			$(this).find("i").addClass("icon-circle");

			// Set for hide / show editable areas
			// $("." + $getID).hide();

			var all_items = $("." + $getID);

			if (all_items.length) {
				all_items.each(function (index) {
					$(this).hide();
				});
			}

			if ($getVALUE === "woocommerce" || $getVALUE === "other") {
				$("#" + $getID + "_" + "paypal").show();
			} else {
				$("#" + $getID + "_" + $getVALUE).show();
			}

			if ($getVALUE === "woocommerce") {
				var visible_items = $("." + $getID + "_paypal_visible").show();
			} else {
				var visible_items = $(
					"." + $getID + "_" + $getVALUE + "_visible"
				).show();
			}

			if (visible_items.length) {
				visible_items.each(function (index) {
					$(this).show();
				});
			}

			return false;
		});

		$(document.body).on('click', '.wi_upload_image_btn', function() {
			var btn = $(this);
			console.log("BUTTON CLICKED: ", btn);
			var container = btn.parents('.inputSection');
			var img_holder = container.find('.input_image_holder');
			var input = container.find('.inputField');
			var delete_btn = container.find('.wi_delete_image_btn');
	
			var custom_uploader = wp.media({
				title: webinarignitionTranslations.wpMediaImgTitle,
				library : {
					// uncomment the next line if you want to attach image to the current post
					// uploadedTo : wp.media.view.settings.post.id,
					type : 'image'
				},
				button: {
					text: webinarignitionTranslations.wpMediaImgButtonText // button label text
				},
				multiple: false // for multiple image selection set to true
			}).on('select', function() {
				var attachment = custom_uploader.state().get('selection').first().toJSON();
				var url = attachment.url;
	
				img_holder.html('<img src="' + attachment.url + '" />');
				input.val(url);
				delete_btn.show();
			}).open();
		});

		// #HostPhoto: pick / remove the host's own photo (lp_host_image) in the Overview tab.
		// Mirrors the classic image-upload flow but writes into the host photo row, so the host
		// can set a photo without a Gravatar account.
		$(document.body).on('click', '.wi-host-photo-upload', function () {
			var row = $(this).closest('.wi-host-photo-pick');
			if (!row.length) return;
			var input = row.find('input[name="lp_host_image"]');
			var preview = row.find('.wi-host-photo-preview');
			var deleteBtn = row.find('.wi-host-photo-delete');

			if (typeof wp === 'undefined' || !wp.media) return;

			var frame = wp.media({
				title: webinarignitionTranslations.wpMediaImgTitle,
				library: { type: 'image' },
				button: { text: webinarignitionTranslations.wpMediaImgButtonText },
				multiple: false
			}).on('select', function () {
				var attachment = frame.state().get('selection').first().toJSON();
				if (!attachment || !attachment.url) return;
				input.val(attachment.url);
				preview.removeAttr('data-wi-empty').html('<img src="' + attachment.url + '" alt="" />');
				deleteBtn.show();
				row.find('#wi_host_photo_source').text((row.data('wi-src-own') || '').toString());
				wiHostCompactRefresh();
			}).open();
		});

		$(document.body).on('click', '.wi-host-photo-delete', function () {
			var row = $(this).closest('.wi-host-photo-pick');
			if (!row.length) return;
			row.find('input[name="lp_host_image"]').val('');
			row.find('.wi-host-photo-preview').attr('data-wi-empty', '1').html('<span class="wi-host-photo-empty">' + (window.webinarignitionTranslations && webinarignitionTranslations.noPhotoYet ? webinarignitionTranslations.noPhotoYet : 'No photo yet') + '</span>');
			$(this).hide();
			var fallback = (String(row.data('wi-gravatar-ok')) === '1') ? row.data('wi-src-gravatar') : row.data('wi-src-none');
			row.find('#wi_host_photo_source').text((fallback || '').toString());
			wiHostCompactRefresh();
		});

		// #HostUser: searchable WP-user picker for the "Webinar Host(s)" section. Replaces the
		// old 200-user <select>: search by name/email/username, pin the current user, and keep
		// the compact host row (name, avatar, WP chip) in sync live — no reload needed.
		function wiHostChipPrefix() {
			var $pick = $('.wi-host-user-pick').first();
			return ($pick.data('wi-chip-prefix') || 'WP: %s').toString();
		}

		function wiHostCompactRefresh() {
			var $compact = $('#wi_host_compact');
			if (!$compact.length) return;

			$('#wi_host_compact_name').text(($('#webinar_host').val() || '').toString().trim());

			var label = ($('#webinar_host_wp_user_id').data('wi-label') || '').toString();
			var $chip = $('#wi_host_compact_chip');
			if (label) {
				$chip.text(wiHostChipPrefix().replace('%s', label)).prop('hidden', false);
			} else {
				$chip.prop('hidden', true).text('');
			}

			var $img = $('#wi_host_photo_preview img').first();
			var $avatar = $('#wi_host_compact_avatar');
			if ($img.length && $img.attr('src')) {
				$avatar.html('<img src="' + $img.attr('src') + '" alt="" />');
			} else {
				$avatar.html('<i class="icon-user" aria-hidden="true"></i>');
			}
		}

		function wiHostPhotoEmptyText() {
			return (window.webinarignitionTranslations && webinarignitionTranslations.noPhotoYet)
				? webinarignitionTranslations.noPhotoYet
				: 'No photo yet';
		}

		// #HostPhoto (Tobias 2026-11-07): the picked user's photo must be visible at once.
		// It used to appear only after a reload, because the preview is rendered from the
		// SAVED user on the server. The avatar is already in the search answer, so it is
		// simply shown here — an own upload (lp_host_image) still wins and is never replaced.
		function wiHostPhotoShowAvatar(avatar) {
			var $picker = $('.wi-host-photo-pick').first();
			if (!$picker.length) return;
			var $preview = $picker.find('.wi-host-photo-preview');
			if (!$preview.length) return;

			var $img = $preview.find('img').first();
			if ($img.length && $img.attr('src') === avatar) return;

			$preview.removeAttr('data-wi-empty').html('<img src="' + avatar + '" alt="" />');
			$preview.attr('data-wi-source', ($picker.data('wi-src-gravatar') || '').toString());
			$picker.find('#wi_host_photo_source').text(($picker.data('wi-src-gravatar') || '').toString());

			// A user without a Gravatar answers 404: show the empty state instead of a
			// broken image, exactly what the room would show.
			$preview.find('img').one('error', function () {
				wiHostPhotoShowEmpty();
			});
		}

		function wiHostPhotoShowEmpty() {
			var $picker = $('.wi-host-photo-pick').first();
			if (!$picker.length) return;
			var $preview = $picker.find('.wi-host-photo-preview');
			if (!$preview.length) return;
			$preview.attr('data-wi-empty', '1').html('<span class="wi-host-photo-empty">' + wiHostPhotoEmptyText() + '</span>');
			$preview.attr('data-wi-source', ($picker.data('wi-src-none') || '').toString());
			$picker.find('#wi_host_photo_source').text(($picker.data('wi-src-none') || '').toString());
		}

		function wiHostPickUser(id, label, avatar) {
			id = parseInt(id, 10) || 0;
			label = (label || '').toString();
			avatar = (avatar || '').toString();
			$('#webinar_host_wp_user_id').val(id).data('wi-label', label);
			$('#wi_host_wp_user_search').val(label);
			$('#wi_host_wp_user_results').prop('hidden', true).empty();

			var ownPhoto = ($('#lp_host_image').val() || '').toString();
			if (id > 0 && avatar && !ownPhoto) {
				wiHostPhotoShowAvatar(avatar);
			} else if (id < 1 && !ownPhoto) {
				wiHostPhotoShowEmpty();
			}

			wiHostCompactRefresh();
		}

		function wiHostRenderResults(items) {
			var $box = $('#wi_host_wp_user_results');
			$box.empty();

			// Pin the logged-in user first: one click assigns a campaign whose host name
			// does not match any user yet.
			var $me = $('.wi-host-user-me').first();
			if ($me.length) {
				$box.append(
					$('<button type="button" class="wi-host-user-result wi-host-user-result-me"></button>')
						.data('wi-user-id', $me.data('wi-host-user-id'))
						.data('wi-user-label', ($me.data('wi-host-user-label') || '').toString())
						.data('wi-avatar', ($me.data('wi-avatar') || '').toString())
						.append($('<span class="wi-host-user-result-name"></span>').text(($me.text() || '').trim()))
				);
			}

			(items || []).forEach(function (item) {
				var label = (item.name || '') + (item.email ? ' (' + item.email + ')' : '');
				var $item = $('<button type="button" class="wi-host-user-result"></button>')
					.data('wi-user-id', item.id)
					.data('wi-user-label', label)
					.data('wi-avatar', (item.avatar_full || '').toString());
				if (item.avatar) {
					$item.append($('<img class="wi-host-user-result-avatar" alt="" />').attr('src', item.avatar));
				}
				$item.append($('<span class="wi-host-user-result-name"></span>').text(item.name || ''));
				if (item.email) {
					$item.append($('<span class="wi-host-user-result-email"></span>').text(item.email));
				}
				$box.append($item);
			});

			$box.prop('hidden', $box.children().length === 0);
		}

		var wiHostSearchTimer = null;
		function wiHostSearch(term) {
			if (typeof ajaxurl === 'undefined' || !ajaxurl) return;
			$.post(ajaxurl, {
				action: 'webinarignition_search_wp_users',
				security: ($('.wi-host-user-pick').first().data('wi-nonce') || (window.webinarignitionTranslations && webinarignitionTranslations.ajax_nonce) || '').toString(),
				term: term || ''
			}, function (response) {
				if (response && response.success) {
					wiHostRenderResults(response.data);
				}
			});
		}

		$(document.body).on('input focus', '#wi_host_wp_user_search', function () {
			var term = $(this).val();
			window.clearTimeout(wiHostSearchTimer);
			wiHostSearchTimer = window.setTimeout(function () {
				wiHostSearch(term);
			}, 250);
		});

		$(document.body).on('click', '.wi-host-user-result', function () {
			wiHostPickUser($(this).data('wi-user-id'), ($(this).data('wi-user-label') || '').toString(), ($(this).data('wi-avatar') || '').toString());
		});

		$(document.body).on('click', '.wi-host-user-me', function () {
			wiHostPickUser($(this).data('wi-host-user-id'), ($(this).data('wi-host-user-label') || '').toString(), ($(this).data('wi-avatar') || '').toString());
		});

		$(document.body).on('click', '.wi-host-user-reset', function () {
			wiHostPickUser(0, '', '');
		});

		$(document.body).on('click', function (e) {
			if (!$(e.target).closest('.wi-host-user-pick').length) {
				$('#wi_host_wp_user_results').prop('hidden', true);
			}
		});

		$(document.body).on('input', '#webinar_host', function () {
			wiHostCompactRefresh();
		});

		$(document.body).on('click', '.wi-host-expand', function () {
			$('#wi_host_compact').prop('hidden', true);
			$('#wi_host_full').prop('hidden', false);
			$(this).attr('aria-expanded', 'true');
		});

		$(document.body).on('click', '.wi-host-collapse', function () {
			$('#wi_host_full').prop('hidden', true);
			$('#wi_host_compact').prop('hidden', false);
			$('#wi_host_expand').attr('aria-expanded', 'false');
		});

		// Option Selectors - On Load
		$(".optionSelector").each(function (index) {
			// Get info
			$getID = $(this).attr("data-id");
			$getVALUE = $(this).attr("data-value");

			// Get Current value
			$getCurrent = $("#" + $getID).val();

			// $("." + $getID).hide();

			var all_items = $("." + $getID);

			if (all_items.length) {
				all_items.each(function (index) {
					$(this).hide();
				});
			}
			$("#" + $getID + "_" + $getCurrent).show();

			var visible_items = $(
				"." + $getID + "_" + $getCurrent + "_visible"
			).show();

			if ("auto_action" === $getID) {
			}

			if (visible_items.length) {
				visible_items.each(function (index) {
					$(this).show();
				});
			}
		});

		$( ".opts-grp-paid_button_type.optionSelector.optionSelectorSelected").trigger("click");

		// P121: auto-detect a pasted YouTube URL in the evergreen MP4/Iframe fields and switch
		// "Toggle Video Source" to YouTube automatically — mirrors wi_youtube_extract_video_id()
		// in inc/wi-youtube-streams.php (kept as a small JS-side check, not a PHP call).
		function wiExtractYoutubeVideoIdJs(url) {
			url = (url || "").toString().trim();
			if (!url) {
				return "";
			}
			var match = url.match(/(?:youtube\.com\/watch\?v=|youtu\.be\/|youtube\.com\/embed\/)([^&?#/]+)/i);
			return (match && match[1]) ? match[1].replace(/[^A-Za-z0-9_-]/g, "") : "";
		}

		function wiShowYoutubeAutoDetectHint($field) {
			var hintText = (typeof webinarignitionTranslations !== "undefined" && webinarignitionTranslations.ytAutoDetectHint)
				? webinarignitionTranslations.ytAutoDetectHint
				: "YouTube link detected. Switched Toggle Video Source to YouTube.";
			var $hint = $field.closest(".inputSection").find(".wi-yt-auto-detect-hint");
			if (!$hint.length) {
				$hint = $('<p class="description wi-yt-auto-detect-hint" style="color:#2271b1;"></p>').insertAfter($field);
			}
			$hint.stop(true, true).text(hintText).css("opacity", 1).show();
			setTimeout(function () {
				$hint.fadeOut(400);
			}, 4000);
		}

		$(document.body).on("change paste keyup", "#auto_video_url, #webinar_iframe_source", function () {
			var $field = $(this);
			var videoId = wiExtractYoutubeVideoIdJs($field.val());
			if (!videoId) {
				return;
			}
			var $ytField = $("#webinar_youtube_url");
			if ($ytField.length && $ytField.val() !== $field.val()) {
				$ytField.val($field.val()).trigger("change");
			}
			if ($("#webinar_source_toggle").val() !== "youtube") {
				$('.opts-grp-webinar_source_toggle.optionSelector[data-value="youtube"]').trigger("click");
			}
			wiShowYoutubeAutoDetectHint($field);
		});

		// Question On Load - Sort Answered - Active
		$(".questionBlock").each(function () {
			$getStatus = $(this).attr("data-q-status");
			$getID = $(this).attr("data-id");

			if ($getStatus == "live") {
				// Its an active question
				$(this).appendTo("#we_active_questions");
			} else {
				// marked as answered
				$("#markReadQ-" + $getID).hide();
				$(this).appendTo("#we_answered_questions");
			}
		});
		function wiGetMasterSwitchSavedMessage() {
			if (typeof WEBINARIGNITION !== "undefined" && WEBINARIGNITION.translations && WEBINARIGNITION.translations.master_switch_status_saved) {
				return WEBINARIGNITION.translations.master_switch_status_saved;
			}
			return "Status updated and saved";
		}
		var wiMasterSwitchHideTimer = null;
		var wiMasterSwitchClearTimer = null;
		function wiShowMasterSwitchNotice($source, message, isError) {
			var $slot = $("#wi-master-switch-confirm");
			if ($slot.length) {
				if (wiMasterSwitchHideTimer) { window.clearTimeout(wiMasterSwitchHideTimer); }
				if (wiMasterSwitchClearTimer) { window.clearTimeout(wiMasterSwitchClearTimer); }
				// Fade via opacity/visibility (driven by --ok/--error classes), never height collapse.
				$slot
					.removeClass("wi-master-switch-confirm--ok wi-master-switch-confirm--error")
					.addClass(isError ? "wi-master-switch-confirm--error" : "wi-master-switch-confirm--ok")
					.text(message);
				wiMasterSwitchHideTimer = window.setTimeout(function () {
					$slot.removeClass("wi-master-switch-confirm--ok wi-master-switch-confirm--error");
					// Keep the slot in place; clear text only after the fade so there is no layout jump.
					wiMasterSwitchClearTimer = window.setTimeout(function () {
						$slot.text("");
					}, 300);
				}, 2600);
				return;
			}
			var $wrap = $source.closest(".dash-wrapper-left");
			var $notice = $("#wi-master-switch-inline-notice");
			if (!$notice.length) {
				$notice = $('<div id="wi-master-switch-inline-notice" role="status" aria-live="polite"></div>');
				$notice.addClass("wi-master-switch-confirm");
				if ($wrap.length) {
					$wrap.prepend($notice);
				} else {
					$(".innerContainer").first().prepend($notice);
				}
			}
			$notice
				.stop(true, true)
				.removeClass("wi-master-switch-confirm--ok wi-master-switch-confirm--error")
				.addClass(isError ? "wi-master-switch-confirm--error" : "wi-master-switch-confirm--ok")
				.text(message)
				.show();
			window.setTimeout(function () {
				$notice.fadeOut(300);
			}, 2600);
		}

		function wiPulseCountdownButton() {
			var $btn = $( ".webinarStatusFirst[data-wi-webinar-switch='countdown']" );
			if ( ! $btn.length ) {
				return;
			}
			$btn.removeClass( "wi-master-switch-pulse" );
			// Force a reflow so the animation restarts even when the class is already applied.
			void $btn[0].offsetWidth;
			$btn.addClass( "wi-master-switch-pulse" );
			window.setTimeout( function () {
				$btn.removeClass( "wi-master-switch-pulse" );
			}, 900 );
		}

		// Future reschedule: re-assert Countdown via AJAX even if already selected, so the
		// master status stays consistent after a date/time/timezone change (independent of Save).
		// Exposed on window: date-change handler lives in a separate ready() scope.
		window.wiForceCountdownImpulse = function wiForceCountdownImpulse() {
			var $btn = $( ".webinarStatusFirst[data-wi-webinar-switch='countdown']" );
			$( "#webinar_switch" ).val( "countdown" );
			$( ".webinarStatus" ).removeClass( "webinarStatusSelected" );
			$btn.addClass( "webinarStatusSelected" );
			wiPulseCountdownButton();
			if ( ! webinar_id ) {
				return;
			}
			$.post(
				ajaxurl,
				{
					action: "webinarignition_update_admin_webinar_status",
					webinarId: webinar_id,
					security: wp_nonce,
					webinar_switch: "countdown"
				}
			).done( function ( response ) {
				if ( response && response.success ) {
					wiShowMasterSwitchNotice( $btn, wiGetMasterSwitchSavedMessage(), false );
				} else {
					wiShowMasterSwitchNotice(
						$btn,
						( response && response.data && response.data.message ) || "Webinar status could not be updated.",
						true
					);
				}
			} ).fail( function () {
				wiShowMasterSwitchNotice( $btn, "Network error: could not update webinar status.", true );
			} );
		};

		function wiGetWebinarSwitchFromLink( $el ) {
			var s = $el.attr( "data-wi-webinar-switch" );
			if ( s ) {
				return s;
			}
			s = $el.attr( "data" );
			if ( s ) {
				return s;
			}
			if ( $el[0] && $el[0].getAttribute ) {
				return $el[0].getAttribute( "data-wi-webinar-switch" ) || $el[0].getAttribute( "data" ) || "";
			}
			return "";
		}
		function wiMasterSwitchRevert( oldStatus ) {
			$( "#webinar_switch" ).val( oldStatus );
			$( ".webinarStatus" ).removeClass( "webinarStatusSelected" );
			$( ".webinarStatus" ).each( function() {
				if ( wiGetWebinarSwitchFromLink( $( this ) ) === oldStatus ) {
					$( this ).addClass( "webinarStatusSelected" );
				}
			} );
		}

		function wiMasterSwitchApplyStatus( status ) {
			if ( ! status ) {
				return;
			}
			wiMasterSwitchRevert( status );
		}

		var wiLastMasterSwitchRefreshAt = 0;
		function wiRefreshMasterSwitchOnFocus() {
			if ( ! $( "#webinar_switch" ).length || ! webinar_id ) {
				return;
			}
			var now = Date.now();
			if ( now - wiLastMasterSwitchRefreshAt < 5000 ) {
				return;
			}
			wiLastMasterSwitchRefreshAt = now;
			$.post(
				ajaxurl,
				{
					action: "webinarignition_get_master_switch_status",
					id: webinar_id,
					security: wp_nonce
				}
			).done(function ( response ) {
				var status = response && response.webinar_switch_status ? response.webinar_switch_status : "";
				if ( response && response.data && response.data.webinar_switch_status ) {
					status = response.data.webinar_switch_status;
				}
				if ( status && status !== $( "#webinar_switch" ).val() ) {
					wiMasterSwitchApplyStatus( status );
				}
			});
		}

		$( window ).on( "focus", wiRefreshMasterSwitchOnFocus );
		document.addEventListener( "visibilitychange", function () {
			if ( document.visibilityState === "visible" ) {
				wiRefreshMasterSwitchOnFocus();
			}
		} );

		$( ".webinarStatus" ).on( "click", function ( e ) {
			e.preventDefault();
			var $statusLink = $( this );
			if ( $statusLink.hasClass( "wi-master-replay-disabled" ) ) {
				return false;
			}
			var newStatus = wiGetWebinarSwitchFromLink( $statusLink );
			var oldStatus = $( "#webinar_switch" ).val() || "";
			if ( ! newStatus || oldStatus === newStatus ) {
				return false;
			}
			$( "#webinar_switch" ).val( newStatus );
			$( ".webinarStatus" ).removeClass( "webinarStatusSelected" );
			$statusLink.addClass( "webinarStatusSelected" );
			$.post(
				ajaxurl,
				{
					action: "webinarignition_update_admin_webinar_status",
					webinarId: webinar_id,
					security: wp_nonce,
					webinar_switch: newStatus
				}
			)
				.done( function ( response ) {
					if ( response && response.success ) {
						wiShowMasterSwitchNotice(
							$statusLink,
							wiGetMasterSwitchSavedMessage(),
							false
						);
					} else {
						wiMasterSwitchRevert( oldStatus );
						wiShowMasterSwitchNotice(
							$statusLink,
							( response && response.data && response.data.message ) || "Webinar status could not be updated.",
							true
						);
					}
				} )
				.fail( function ( xhr ) {
					wiMasterSwitchRevert( oldStatus );
					var errMsg = "Network error: could not update webinar status.";
					if ( xhr && xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message ) {
						errMsg = xhr.responseJSON.data.message;
					}
					wiShowMasterSwitchNotice( $statusLink, errMsg, true );
				} );
			return false;
		} );
		// Mark Q As Read
		$(".markAsReadQ").on("click", function () {
			$getID = $(this).attr("data-id");

			// make update on POST
			var data = {
				action: "webinarignition_update_question_status",
				security: wp_nonce,
				id: "" + $getID + "",
			};
			$.post(ajaxurl, data, function (results) {
				$("#questionBlock-" + $getID).appendTo("#we_answered_questions");
				$("#markReadQ-" + $getID).hide();
			});

			return false;
		});

		// Delete Question
		$(".deleteQ").on("click", function () {
			$getID = $(this).attr("data-id");

			// make update on POST
			var data = {
				action: "webinarignition_delete_question",
				security: wp_nonce,
				id: "" + $getID + "",
			};
			$.post(ajaxurl, data, function (results) {
				$("#questionBlock-" + $getID).fadeOut("fast");
			});

			return false;
		});

		// LEADS - DASHBOARD
		// $("#leads").dataTable();

		$("#leads_filter")
			.find("input")
			.attr(
				"placeholder",
				WEBINARIGNITION.translations.search_leads_placeholder
			);

		// Creation -- Show / Hide Based On Type
		$("#cloneapp").on("change", function () {
			$data = $(this).val();
			var wi_sll = $("#wi_sll").val();
			var wi_segl = $("#wi_segl").val();

			if ($data == "new") {
				$(".wi-date-and-time-preview-tab-wrap").show();
				$(".wi-input-wrap").show();
				$("#wi_tab1").show();
				$(".weCreateRight").show();
				$(".ai-genrated-area").hide();
				$(".name-fixed").show();

				//Live
				$('input[name="day_string"][value="l"]').prop('checked', true);
				$('input[name="day_string"]').trigger('change');
				// show all the bits
				$(
					"#createToggle1, #createToggle2, #createToggle3, #createToggle4, .weCreateRight, .weDashRight, .date_formats, .time_formats, #webinar_language"
				).show();
				$(".importArea").hide();
				if (window.matchMedia("(max-width: 786px)").matches) {
					// Screen size is less than 786px
					$("#formArea").css("flex-direction", "column");
					$(".weCreateRight").css("width", "100%");
				} else {
					// Screen size is greater than 786px
					$("#formArea").css("flex-direction", "row");
					$(".weCreateRight").css("width", "30%");
				}
				$("#formArea").css("gap","15px");
				
				// $(".weCreateLeft").width(530);

				$(".weCreateRight").animate({ marginTop: "0px" }, "fast");

				$(".weCreateTitleIconI").addClass("icon-arrow-right");
				$(".weCreateTitleIconI").removeClass("icon-arrow-down");

				// if (wi_sll == 0) {
				// 	$("#applang").find("option:first-child").prop("selected", true);
				// 	$("#applang").find("option").attr("disabled", true);
				// 	$("#applang").find("option:first-child").prop("disabled", false);

				// 	$("#settings_language")
				// 		.find("option:nth-child(2)")
				// 		.prop("selected", true);
				// 	$("#settings_language").attr("disabled", true);
				// 	$("#applang").trigger("change");
				// 	$("#plan_upgrade_notice_live_webinars").show();
				// }
				// $("#wi-create-new-webinar-btn-wrap").css("marginTop", "800px");

			} else if ($data == "auto") {
				//EG
				// hide time settings...
				$(".wi-date-and-time-preview-tab-wrap").show();
				$(".wi-input-wrap").show();
				$("#wi_tab1").show();
				$(".weCreateRight").show();
				$(".ai-genrated-area").hide();
				$(".name-fixed").show();

				$('input[name="day_string"][value="D"]').prop('checked', true);
				$('input[name="day_string"]').trigger('change');

				$("#createToggle1, #createToggle2, #createToggle3, #createToggle4, .importArea").hide();

				$(".weCreateRight, .weDashRight, .date_formats, .time_formats, #webinar_language").show();
				if (window.matchMedia("(max-width: 786px)").matches) {
					// Screen size is less than 786px
					$("#formArea").css("flex-direction", "column");
					$(".weCreateRight").css("width", "100%");
				} else {
					// Screen size is greater than 786px
					$("#formArea").css("flex-direction", "row");
					$(".weCreateRight").css("width", "30%");
				}
				$("#formArea").css("gap","15px");

				/**
				 * this width will be given using css not javascript
				 */
				// $(".weCreateLeft").width(530);

				// $(".weCreateRight").css("margin-top", "83px");
				// $(".weCreateRight").animate({ marginTop: "83px" }, "fast");

				$(".weCreateTitleIconI").removeClass("icon-arrow-right");
				$(".weCreateTitleIconI").addClass("icon-arrow-down");

				// $(".weCreateTitleIconI").animate({ marginRight: '-303px' }, 'fast');
				if (wi_segl == 1) {
					$("#applang").find("option").prop("disabled", false);
					$("#applang").trigger("change");
					$("#plan_upgrade_notice_live_webinars").hide();
				}
				// $("#wi-create-new-webinar-btn-wrap").css("marginTop", "367px");
			} else if ($data == "aievergreen" || $data == "ailive") {
			    $("#webinar_type option").prop("selected", false);

				if($data == "aievergreen") {
					$("#webinar_type option[value='evergreen']")
            			.prop("selected", true);
					$("#webinar_type")
							.parent().hide();   				
				}else if($data == "ailive") {
					$("#webinar_type option[value='live']")
            			.prop("selected", true);
					 $("#webinar_type")
						.parent().hide(); 
				}
				$("#formArea").css("flex-direction","column");
				$("#formArea").css("gap","0px");
				$(".name-fixed").hide();
				$(".wi-date-and-time-preview-tab-wrap").hide();
				$(".wi-input-wrap").hide();
				if ( $( '#wi-step-2' ).is( ':visible' ) || $( '#wi-step-3' ).is( ':visible' ) ) {
					$( '.wi-create-other-ways, .wi-create-more-options' ).hide();
				} else {
					$( '.wi-create-other-ways, .wi-create-more-options' ).show();
				}
				$( '#wi-create-new-webinar-btn-wrap' ).hide();
				$("#wi_tab1").hide();
				$(".importArea").hide();

				// hide side bar and change arrow
				$(
					".weDashRight, .date_formats, .time_formats"
				).hide();
				$(".weCreateLeft").animate({ width: "100%" }, "fast");
				$(".weCreateTitleIconI").removeClass("icon-arrow-right");
				$(".weCreateTitleIconI").addClass("icon-arrow-down");
				$(".ai-genrated-area").show();
				 $(".weCreateRight").css("width", "100%");

	

			}else if ($data == "import") {

				console.log("user select import");
				$(".wi-date-and-time-preview-tab-wrap").show();
				$(".wi-input-wrap").show();
				$("#wi_tab1").show();
				$(".weCreateRight").show();
				$(".ai-genrated-area").hide();
				$("#formArea").css("flex-direction","column");
				$("#formArea").css("gap","0px");
				$(".name-fixed").hide();
				// hide side bar and change arrow
				$(
					".weDashRight, .date_formats, .time_formats, #webinar_language"
				).hide();
				$(".weCreateLeft").animate({ width: "100%" }, "fast");
				$(".weCreateTitleIconI").removeClass("icon-arrow-right");
				$(".weCreateTitleIconI").addClass("icon-arrow-down");
				$(".importArea").show();
				 $(".weCreateRight").css("width", "100%");
				// $("#wi-create-new-webinar-btn-wrap").css("marginTop", "0px");

	

			} else {
				// hide side bar and change arrow 
				$(".wi-date-and-time-preview-tab-wrap").show();
				$(".wi-input-wrap").show();
				$("#wi_tab1").show();
				$(".ai-genrated-area").hide();
				$(".weCreateRight").show();
				$(
					".weDashRight, .date_formats, .time_formats, #webinar_language, .importArea"
				).hide();
				$(".weCreateLeft").animate({ width: "100%" }, "fast");

				$(".weCreateTitleIconI").removeClass("icon-arrow-right");
				$(".weCreateTitleIconI").addClass("icon-arrow-down");
				$("#formArea").css("flex-direction","column");
				$("#formArea").css("gap","0px");
				 $(".weCreateRight").css("width", "100%");
				// $("#wi-create-new-webinar-btn-wrap").css("marginTop", "0px");

			}

			return false;
		});

		$("#cloneapp").trigger("change");

		// Timezone -- For User Reference (event TZ local time)
		// #WP-WAY (AGENTS §34): jstimezonedetect (jstz, 2012) entfernt — Intl liefert denselben
		// IANA-Olson-Namen (z. B. "Europe/Berlin"), den der Server (callback.php, new DateTimeZone)
		// erwartet. Diese Datei lief früher in beiden Kontexten mit jstz (wp-admin: Handle jstz-js,
		// Console: webinarignition_tz_js) — beide Handles sind entfernt, der Aufruf hier war der
		// einzige jstz-Consumer im Produkt.
		var tzname = "";
		try {
			if (
				window.Intl
				&& typeof Intl.DateTimeFormat === "function"
				&& Intl.DateTimeFormat().resolvedOptions().timeZone
			) {
				tzname = Intl.DateTimeFormat().resolvedOptions().timeZone;
			}
		} catch (wiTzIntlErr) {
			tzname = "";
		}

		// Get Timezone & info -- CREATION SET (auto-select TZ for new webinar)
		if ($(".tzCreate").length) {
			var data = {
				action: "webinarignition_get_local_tz_set",
				security: wp_nonce,
				tz: "" + tzname + "",
			};
			$.post(ajaxurl, data, function (results) {
				$(".tzCreate").val(results);
			});
		}

		// Refresh the "Local time" reference for the selected event timezone.
		function wiRefreshEventTzTime() {
			var $ref = $(".timezoneRefZ");
			if (!$ref.length || !$ref.is(":visible")) return;

			var selectedTz = $("#webinar_timezone").val() || tzname;
			var dateFormat = $ref.data("date-format") || "";
			var timeFormat = $ref.data("time-format") || "";

			$.post(ajaxurl, {
				action: "webinarignition_ajax_get_event_tz_time",
				security: wp_nonce,
				tz: selectedTz,
				date_format: dateFormat,
				time_format: timeFormat,
			}, function (response) {
				if (response && response.success && response.data && response.data.formatted) {
					$ref.text(response.data.formatted);
				}
			});
		}

		wiRefreshEventTzTime();
		setInterval(function () {
			if ($(".timezoneRefZ").is(":visible")) {
				wiRefreshEventTzTime();
			}
		}, 60000);

		$(document).on("change", "#webinar_timezone", function () {
			wiRefreshEventTzTime();
		});
		$(document).on("click", '[tab="tab1"]', function () {
			setTimeout(wiRefreshEventTzTime, 150);
		});

		$(document.body).on("click", "#createAutoTime", function () {
			var btn = $(this);

			var template = $("#additional_auto_time_template").html();
			var container = $("#additional_auto_time_container");

			container.append(template);

			var last = reindex_additional_auto_times();
		});

		$(document.body).on("click", ".deleteAutoTime", function () {
			var btn = $(this);
			var container = btn.parents(".additional_auto_time_item");
			container.remove();

			var last = reindex_additional_auto_times();
		});

		function reindex_additional_auto_times(cb) {
			var containers = $(
				"#additional_auto_time_container .additional_auto_time_item"
			);

			if (containers.length) {
				var last;
				var last_continer;

				containers.each(function (index) {
					var container = $(this);
					last_continer = container;
					var num = index + 1;
					last = num;
					var header = container.find(".inputTitleCopy");
					var header_num = header.find("span.index_holder");
					header_num.text(num + 3);

					var timeInputs = container.find("input[type=time].select_auto_time, select.select_auto_time");

					if (timeInputs.length) {
						timeInputs.each(function () {
							var input = $(this);
							var id = input.attr("id");
							if (!id) {
								return;
							}
							var id_array = id.split("__");
							if (id_array.length >= 2) {
								id = id_array[0] + "__" + id_array[1] + "__" + num;
							}
							input.attr("id", id).attr("disabled", false);
						});
					}

					var selects_weekday = container.find("select.select_auto_weekday");

					if (selects_weekday.length) {
						selects_weekday.each(function () {
							var input = $(this);
							var id = input.attr("id");
							var id_array = id.split("__");
							id = id_array[0] + "__" + id_array[1] + "__" + num;
							var name_array = input.attr("name").split("[");
							var name = name_array[0] + "[" + index + "][]";
							input.attr("id", id).attr("name", name).attr("disabled", false);
						});
					}
				});

				return last_continer;
			}
		}

		$(document.body).on(
			"click",
			"#createWebinarTab, #createWebinarQATab, #createWebinarGiveawayTab",
			function () {
				var btn = $(this);
				var template = $("#webinar_tabs_template_container").html();
				var container = $("#webinar_tabs_container");

				make_last_added_webinar_tab_active();

				container.append(template);

				var last = reindex_webinar_tabs();
				last.addClass("auto_action_item_active");

				if (btn.hasClass("shortcode_tab")) {
					var title = btn.data("title");
					var type = btn.data("type");
					var content = btn.data("content");

					var title_input = last.find(".webinar_tabs_name");
					var type_input = last.find(".webinar_tabs_type");
					var content_input = last.find(".webinar_tabs_content");

					title_input.val(title);
					type_input.val(type);

					var editorId = content_input.attr("id");
					content_input.text(content);
					wp.editor.remove(editorId);

					wp.editor.initialize(editorId, {
						tinymce: {
							height: 250,
							teeny: false,
							wpautop: false,
							plugins:
								"charmap colorpicker compat3x directionality fullscreen hr image lists media paste tabfocus textcolor wordpress wpautoresize wpdialogs wpeditimage wpemoji wpgallery wplink wptextpattern wpview",
							toolbar1:
								"formatselect bold italic | bullist numlist | blockquote wp_more | alignleft aligncenter alignright | link unlink | fullscreen | wp_adv",
							toolbar2:
								"alignjustify forecolor underline strikethrough hr | pastetext removeformat charmap | outdent indent | undo redo | wp_help",
						},
						quicktags: true,
						mediaButtons: true,
					});

					btn.hide();
				}

				var offset = last.offset();
				var topScroll = offset.top - 40;
				$("html, body").stop().animate({ scrollTop: topScroll }, 500);
			}
		);

		$(document.body).on("click", ".deleteWebinarTab", function () {
			var btn = $(this);
			var container = btn.parents(".additional_auto_action_item");
			var type = container.find(".webinar_tabs_type").val();
			container.remove();

			if (type === "qa_tab") {
				$("#createWebinarQATab").show();
			} else if (type === "giveaway_tab") {
				$("#createWebinarGiveawayTab").show();
			}

			var last = reindex_webinar_tabs();

			if (last) {
				var offset = last.offset();
				var topScroll = offset.top - 40;
				$("html, body").stop().animate({ scrollTop: topScroll }, 500);
			}
		});

		function make_last_added_webinar_tab_active() {
			var items = $("#webinar_tabs_container .webinar_tab_item");

			if (items.length) {
				items.each(function (index) {
					var item = $(this);

					item.removeClass("auto_action_item_active");
				});
			}
		}

		function reindex_webinar_tabs() {
			var containers = $("#webinar_tabs_container .webinar_tab_item");

			if (containers.length) {
				var last;
				var last_continer;

				containers.each(function (index) {
					var container = $(this);
					last_continer = container;
					var num = index + 1;
					last = num;

					var header = container.find(".auto_action_header h4");
					var header_num = header.find("span.index_holder");
					header_num.text(num);

					var webinar_tabs_name = container.find(".webinar_tabs_name");
					var webinar_tabs_type = container.find(".webinar_tabs_type");
					var webinar_tabs_content = container.find(".webinar_tabs_content");

					if (webinar_tabs_name.length) {
						webinar_tabs_name.attr("id", "webinar_tabs_name_" + index);
						webinar_tabs_name.attr("name", "webinar_tabs[" + index + "][name]");
					}

					if (webinar_tabs_type.length) {
						webinar_tabs_type.attr("id", "webinar_tabs_type_" + index);
						webinar_tabs_type.attr("name", "webinar_tabs[" + index + "][type]");
					}

					if (webinar_tabs_content.length) {
						var editorId = "webinar_tabs_content_" + index;
						webinar_tabs_content.attr("id", editorId);
						webinar_tabs_content.attr(
							"name",
							"webinar_tabs[" + index + "][content]"
						);

						wp.editor.remove(editorId);

						wp.editor.initialize(editorId, {
							tinymce: {
								height: 250,
								teeny: false,
								wpautop: false,
								plugins:
									"charmap colorpicker compat3x directionality fullscreen hr image lists media paste tabfocus textcolor wordpress wpautoresize wpdialogs wpeditimage wpemoji wpgallery wplink wptextpattern wpview",
								toolbar1:
									"formatselect bold italic | bullist numlist | blockquote wp_more | alignleft aligncenter alignright | link unlink | fullscreen | wp_adv",
								toolbar2:
									"alignjustify forecolor underline strikethrough hr | pastetext removeformat charmap | outdent indent | undo redo | wp_help",
							},
							quicktags: true,
							mediaButtons: true,
						});
					}
				});

				return last_continer;
			}
		}

		$(document.body).on("click", "#createTrackingTag", function () {
			var btn = $(this);
			var template = $(".tracking_tags_template_container").html();

			var container = $("#tracking_tags_container");

			make_last_added_tag_active();

			container.append(template);

			var last = reindex_tracking_tags();
			last.addClass("auto_action_item_active");

			var offset = last.offset();
			var topScroll = offset.top - 40;
			$("html, body").stop().animate({ scrollTop: topScroll }, 500);
		});

		$(document.body).on("click", ".cloneTrackingTag", function () {
			var btn = $(this);
			var cloned = btn.parents(".tracking_tag_item");

			var tracking_tags_time = cloned.find(".tracking_tags_time").val();
			var tracking_tags_name = cloned.find(".tracking_tags_name").val();
			var tracking_tags_slug = cloned.find(".tracking_tags_slug").val();
			var tracking_tags_pixel = cloned.find(".tracking_tags_pixel").text();

			var template = $(".tracking_tags_template_container").html();

			var container = $("#tracking_tags_container");

			make_last_added_tag_active();

			container.append(template);

			var last = reindex_tracking_tags();

			last
				.find(".tracking_tags_time")
				.val(tracking_tags_time)
				.trigger("change");
			last
				.find(".tracking_tags_name")
				.val(tracking_tags_name)
				.trigger("change");
			last
				.find(".tracking_tags_slug")
				.val(tracking_tags_slug)
				.trigger("change");
			last.find(".tracking_tags_pixel").text(tracking_tags_pixel);
			last.addClass("auto_action_item_active");

			var offset = last.offset();
			var topScroll = offset.top - 40;
			$("html, body").stop().animate({ scrollTop: topScroll }, 500);
		});

		function make_last_added_tag_active() {
			var items = $("#tracking_tags_container .tracking_tag_item");

			if (items.length) {
				items.each(function (index) {
					var item = $(this);

					item.removeClass("auto_action_item_active");
				});
			}
		}

		function reindex_tracking_tags() {
			var containers = $("#tracking_tags_container .tracking_tag_item");

			if (containers.length) {
				var last;
				var last_continer;

				containers.each(function (index) {
					var container = $(this);
					last_continer = container;
					var num = index + 1;
					last = num;

					var header = container.find(".auto_action_header h4");
					var header_num = header.find("span.index_holder");
					header_num.text(num);

					var tracking_tags_time = container.find(".tracking_tags_time");
					var tracking_tags_name = container.find(".tracking_tags_name");
					var tracking_tags_slug = container.find(".tracking_tags_slug");
					var tracking_tags_pixel = container.find(".tracking_tags_pixel");

					if (tracking_tags_time.length) {
						tracking_tags_time.attr("id", "tracking_tags_time_" + index);
						tracking_tags_time.attr(
							"name",
							"tracking_tags[" + index + "][time]"
						);
					}

					if (tracking_tags_name.length) {
						tracking_tags_time.attr("id", "tracking_tags_name_" + index);
						tracking_tags_name.attr(
							"name",
							"tracking_tags[" + index + "][name]"
						);
					}

					if (tracking_tags_slug.length) {
						tracking_tags_time.attr("id", "tracking_tags_slug_" + index);
						tracking_tags_slug.attr(
							"name",
							"tracking_tags[" + index + "][slug]"
						);
					}

					if (tracking_tags_pixel.length) {
						tracking_tags_pixel.attr("id", "tracking_tags_pixel_" + index);
						tracking_tags_pixel.attr(
							"name",
							"tracking_tags[" + index + "][pixel]"
						);
					}
				});

				return last_continer;
			}
		}

		$(document.body).on("click", ".deleteTrackingTag", function () {
			var btn = $(this);
			var container = btn.parents(".additional_auto_action_item");

			container.remove();

			var last = reindex_tracking_tags();

			var offset = last.offset();
			var topScroll = offset.top - 40;
			$("html, body").stop().animate({ scrollTop: topScroll }, 500);
		});

		$(document.body).on(
			"change paste keyup",
			".tracking_tags_time, .tracking_tags_name, .tracking_tags_slug",
			function () {
				var item = $(this).parents(".tracking_tag_item");
				var tracking_tags_time = item.find(".tracking_tags_time").val();
				var tracking_tags_name = item.find(".tracking_tags_name").val();
				var tracking_tags_slug = item.find(".tracking_tags_slug").val();

				var auto_action_desc_holder = item.find(".auto_action_desc_holder");
				var auto_action_desc = "";

				if ("" !== tracking_tags_time.trim()) {
					auto_action_desc = "(";
					auto_action_desc = auto_action_desc + tracking_tags_time.trim();
				}

				if ("" !== tracking_tags_name.trim()) {
					if ("" !== auto_action_desc.trim()) {
						auto_action_desc = auto_action_desc + " - ";
					} else {
						auto_action_desc = "(";
					}

					auto_action_desc = auto_action_desc + tracking_tags_name.trim();
				}

				if ("" !== auto_action_desc.trim()) {
					auto_action_desc = auto_action_desc + ")";
				}

				auto_action_desc_holder.text(auto_action_desc);
			}
		);

		$(document).on('click', '.auto_action_header', function( e ) {
			$(this).parent().find('.optionSelector').each(function() {
				var option = $(this);

				if ( option.hasClass('optionSelectorSelected') ) {
					option.trigger('click');
				}
			})
		});

		$(document.body).on("click", "#createAutoAction", function () {
			make_last_added_active();
			var template = $(".additional_auto_action_template_container").html();
			var container = $(".additional_auto_action_container");
			container.append(template);

			var last = reindex_additional_ctas();
		
			container
			.find("#additional-autoaction__cta_position__")
			.attr("id", "additional-autoaction__cta_position__" + last);


			container.find("#additional-autoaction__cta_position__"+last).attr("name", "additional-autoaction__cta_position__"+ last);

			var position = $("#additional-autoaction__cta_position__"+last).val();

			container.find('.opts-grp-additional-autoaction__cta_position__').each(function() {
				var $this = $(this);
				var newClass = 'opts-grp-additional-autoaction__cta_position__' + last;
				var oldDataId = 'additional-autoaction__cta_position__';
				var newDataId = 'additional-autoaction__cta_position__'+last;

				// Remove the old class and add the new class
				$this.removeClass(function(index, className) {
					return (className.match(/(^|\s)opts-grp-additional-autoaction__cta_position__\S+/g) || []).join(' ');
				}).addClass(newClass);
			
				if ($this.attr('data-id') === oldDataId) {
					$this.attr('data-id', newDataId);
				}

				console.log("Cusrrent position: ",position);
				// Check the data-value and click the current element if it matches
				if ($this.attr("data-value") === position) {
					setTimeout(function() {
						$this.click(); // Use $this, which refers to the current element
					}, 200);
				}
			});

			// Bug fix: this used to re-bind a NEW document-level '.optionSelector' click handler every
			// time a CTA is added, stacking duplicate handlers that fought with the primary handler
			// above (e.g. the evergreen "Toggle Video Source" YouTube/Iframe/Default buttons became
			// unreliable after adding CTAs). Namespaced off()+on() keeps exactly one binding.
			$(document).off('click.wiAutoActionOptionSelector').on('click.wiAutoActionOptionSelector', '.optionSelector', function (e) {
				e.preventDefault(); // Prevent default anchor behavior

				var clickedAnchor = $(this); // The clicked anchor tag
				var newValue = clickedAnchor.data('value'); // Get the data-value attribute
				var container = clickedAnchor.closest('.inputSection'); // Get the parent container
				var inputField = container.find('input[type="hidden"]'); // Find the hidden input field

				// Update the input field's value
				inputField.val(newValue).trigger('change');

				// Manage the selected state (optional)
				container.find('.optionSelector').removeClass('optionSelectorSelected'); // Remove 'selected' class from all
				clickedAnchor.addClass('optionSelectorSelected'); // Add 'selected' class to the clicked anchor
			});


			container
			.find("#additional-autoaction__cta_alignment__")
			.attr("id", "#additional-autoaction__cta_alignment__" + last);

			var Alignment = $("#additional-autoaction__cta_alignment__"+last).val();
			
			container.find("#additional-autoaction__cta_alignment__"+last).attr("name", "additional-autoaction__cta_alignment__"+ last);

			container.find('.opts-grp-additional-autoaction__cta_alignment__').each(function() {
				var $this = $(this);
				var newClass = 'opts-grp-additional-autoaction__cta_alignment__' + last;
				var oldDataId = 'additional-autoaction__cta_alignment__';
				var newDataId = 'additional-autoaction__cta_alignment__'+last;

				// Remove the old class and add the new class
				$this.removeClass(function(index, className) {
					return (className.match(/(^|\s)opts-grp-additional-autoaction__cta_alignment__\S+/g) || []).join(' ');
				}).addClass(newClass);
			
				if ($this.attr('data-id') === oldDataId) {
					$this.attr('data-id', newDataId);
				}

				// Check the data-value and click the current element if it matches
				if ($this.attr("data-value") === Alignment) {
					setTimeout(function() {
						$this.click(); // Use $this, which refers to the current element
					}, 200);
				}
			});

			$('#additional-autoaction__cta_position__'+last).on(
				"change",
				function () {
					// Get the current value of the input field
					var ctaPositionValue = $(this).val();
					// Check the value and toggle the display of .cta_alignement_new accordingly
					if (ctaPositionValue === "overlay") {
						$(".cta_alignement_new").css("display", "block"); // Show the element
						$(".dashboard-cta-width-cont").css("display", "block");
						$(".default_cta_alignement_new").css("display", "block"); // Show the element
						$(".default-dashboard-cta-width-cont").css("display", "block");
						$(".default-dashboard-cta-transparency-cont").css("display", "block");
					} else {
						$(".cta_alignement_new").css("display", "none"); // Hide the element
						$(".dashboard-cta-width-cont").css("display", "none");
						$(".default_cta_alignement_new").css("display", "none"); // Hide the element
						$(".default-dashboard-cta-width-cont").css("display", "none");
						$(".default-dashboard-cta-transparency-cont").css("display", "none");
					}
				}
			);
	
			$("#cta_position, #cta_position_additional").on("change", function () {
				// Get the current value of the input field
				var ctaPositionValue = $(this).val();
				if (ctaPositionValue === "overlay") {
					$(".default_cta_alignement_new").css("display", "block"); // Show the element
					$(".default-dashboard-cta-width-cont").css("display", "block");
				} else {
					$(".default_cta_alignement_new").css("display", "none"); // Hide the element
					$(".default-dashboard-cta-width-cont").css("display", "none");
				}
			});


			container.find(
					'.auto_action_item_active input[name^="additional-autoaction__auto_action_time__"]'
				)
				.inputmask({
					mask: "9{1,6}:59",
					definitions: { 5: { validator: "[0-5]" } },
				});
			container
				.find(
					'.auto_action_item_active input[name^="additional-autoaction__auto_action_time_end__"]'
				)
				.inputmask({
					mask: "9{1,6}:59",
					definitions: { 5: { validator: "[0-5]" } },
				});

			var newColorPicker = container.find(
				'.auto_action_item_active input[name^="additional-autoaction__replay_order_color__"]'
			);
			cloneCTAColorPicker(newColorPicker, "");

			scrollToLast(last);


			container.find('.opts-grp-cta_position_additional').each(function() {
				var option = $(this);

				if ( option.hasClass('optionSelectorSelected') ) {
					option.trigger('click');
				}
			});
		});

		$(document.body).on(
			"change paste keyup",
			'input[name^="additional-autoaction__auto_action_time__"], input[name^="additional-autoaction__auto_action_time_end__"], input[name^="additional-autoaction__auto_action_btn_copy__"]',
			function () {
				var container = $(this).parents(".auto_action_item");
				var clonedAuto_action_time = container
					.find('input[name^="additional-autoaction__auto_action_time__"]')
					.val();
				var clonedAuto_action_time_end = container
					.find('input[name^="additional-autoaction__auto_action_time_end__"]')
					.val();
				var clonedAuto_action_btn_copy = container
					.find('input[name^="additional-autoaction__auto_action_btn_copy__"]')
					.val();

				let auto_action_desc = "";

				if ("" !== clonedAuto_action_time) {
					auto_action_desc = auto_action_desc + clonedAuto_action_time;
				}

				if ("" !== clonedAuto_action_time_end) {
					if ("" !== auto_action_desc) {
						auto_action_desc = auto_action_desc + " - ";
					} else {
						auto_action_desc = auto_action_desc + "0:00 - ";
					}

					auto_action_desc = auto_action_desc + clonedAuto_action_time_end;
				}

				if ("" !== clonedAuto_action_btn_copy) {
					if ("" !== auto_action_desc) {
						auto_action_desc = auto_action_desc + " - ";
					}

					auto_action_desc = auto_action_desc + clonedAuto_action_btn_copy;
				}

				if ("" !== auto_action_desc) {
					auto_action_desc = "(" + auto_action_desc + ")";
				}

				container
					.find(".auto_action_header .auto_action_desc_holder")
					.text(auto_action_desc);
			}
		);

		$(document).on("change", "#auto_action", function () {
			let value = $(this).val(); // Get the value of the hidden input
			let ele = $("div.auto_action_header:nth-child(2) > h4 > span.auto_action_desc_holder");
		
			// Check the value and show or hide accordingly
			if (value === 'time') {
				ele.show();
			} else if (value === 'start') {
				ele.hide();
			}
		});

		$(document).on("click", ".cloneAutoAction", function () {
			var clonedContainer = $(this)
				.parents(".auto_action_item_active")
				.removeClass("auto_action_item_active")
				.clone();
			var indexHolder = clonedContainer.find(
				".auto_action_header > h4 > span.index_holder"
			);
			var oldCtaIndex = indexHolder.text();
			var container = $("#additional_auto_action_container");
			var newCtaIndex =
				container.children(".additional_auto_action_item").length + 1;
			indexHolder.text(newCtaIndex);
			container.append(clonedContainer);

			var editor_id_prefix = "additional-autoaction__auto_action_copy__";
			clonedContainer.find("input", "textarea").each(function (i, input) {
				let input_name = $(input).attr("name");
				if (input_name) {
					input_name = input_name.replace(
						"__" + oldCtaIndex,
						"__" + newCtaIndex
					);
					$(input).attr("name", input_name);
				}

				let input_id = $(input).attr("id");
				if (input_id) {
					input_id = input_id.replace("__" + oldCtaIndex, "__" + newCtaIndex);
					$(input).attr("id", input_id);
				}
			});

			clonedContainer
				.find(
					'a[class*="opts-grp-additional-autoaction__cta_position__"], a[class*="opts-grp-additional-autoaction__cta_iframe__"]'
				)
				.each(function () {
					let position_button = $(this);
					let position_button_id = position_button.data("id");

					if (position_button_id) {
						let has_same_class = position_button.hasClass(
							"opts-grp-" + position_button_id
						);
						position_button.removeClass("opts-grp-" + position_button_id);
						let position_button_id_array = position_button_id.split("__");
						position_button_id =
							position_button_id_array[0] +
							"__" +
							position_button_id_array[1] +
							"__" +
							newCtaIndex;
						position_button.attr("data-id", position_button_id);
						if (has_same_class) {
							position_button.addClass("opts-grp-" + position_button_id);
						}
					}
				});
			
			clonedContainer
				.find("#additional-autoaction__cta_alignment__" + oldCtaIndex)
				.attr("id", "#additional-autoaction__cta_alignment__" + newCtaIndex);

			var clonedAlignment = $("#additional-autoaction__cta_alignment__"+newCtaIndex).val();
			
			clonedContainer.find("#additional-autoaction__cta_alignment__"+newCtaIndex).attr("name", "additional-autoaction__cta_alignment__"+ newCtaIndex);

			clonedContainer.find('.opts-grp-additional-autoaction__cta_alignment__'+ oldCtaIndex).each(function() {
				var $this = $(this);
				var newClass = 'opts-grp-additional-autoaction__cta_alignment__' + newCtaIndex;
				var oldDataId = 'additional-autoaction__cta_alignment__'+oldCtaIndex;
				var newDataId = 'additional-autoaction__cta_alignment__'+newCtaIndex;

				// Remove the old class and add the new class
				$this.removeClass(function(index, className) {
					return (className.match(/(^|\s)opts-grp-additional-autoaction__cta_alignment__\S+/g) || []).join(' ');
				}).addClass(newClass);
			
				if ($this.attr('data-id') === oldDataId) {
					$this.attr('data-id', newDataId);
				}

				// Check the data-value and click the current element if it matches
				if ($this.attr("data-value") === clonedAlignment) {
					setTimeout(function() {
						$this.click(); // Use $this, which refers to the current element
					}, 200);
				}
			});

			$('#additional-autoaction__cta_position__'+newCtaIndex).on(
				"change",
				function () {
					// Get the current value of the input field
					var ctaPositionValue = $(this).val();
	
					// Check the value and toggle the display of .cta_alignement_new accordingly
					if (ctaPositionValue === "overlay") {
						$(".cta_alignement_new").css("display", "block"); // Show the element
						$(".dashboard-cta-width-cont").css("display", "block");
						$(".default_cta_alignement_new").css("display", "block"); // Show the element
						$(".default-dashboard-cta-width-cont").css("display", "block");
						$(".default-dashboard-cta-transparency-cont").css("display", "block");
					} else {
						$(".cta_alignement_new").css("display", "none"); // Hide the element
						$(".dashboard-cta-width-cont").css("display", "none");
						$(".default_cta_alignement_new").css("display", "none"); // Hide the element
						$(".default-dashboard-cta-width-cont").css("display", "none");
						$(".default-dashboard-cta-transparency-cont").css("display", "none");
					}
				}
			);
	
			$("#cta_position, #cta_position_additional").on("change", function () {
				// Get the current value of the input field
				var ctaPositionValue = $(this).val();
				if (ctaPositionValue === "overlay") {
					$(".default_cta_alignement_new").css("display", "block"); // Show the element
					$(".default-dashboard-cta-width-cont").css("display", "block");
				} else {
					$(".default_cta_alignement_new").css("display", "none"); // Hide the element
					$(".default-dashboard-cta-width-cont").css("display", "none");
				}
			});

			/* CTA IFRAME FIELD */
			clonedContainer
				.find("#additional-autoaction__cta_iframe__" + oldCtaIndex)
				.attr("id", "#additional-autoaction__cta_iframe__" + newCtaIndex);
			clonedContainer
				.find("#additional-autoaction__cta_iframe__" + oldCtaIndex + "_no")
				.attr("id", "additional-autoaction__cta_iframe__" + newCtaIndex + "_no")
				.attr("class", "additional-autoaction__cta_iframe__" + newCtaIndex);
			clonedContainer
				.find("#additional-autoaction__cta_iframe__" + oldCtaIndex + "_yes")
				.attr(
					"id",
					"additional-autoaction__cta_iframe__" + newCtaIndex + "_yes"
				)
				.attr("class", "additional-autoaction__cta_iframe__" + newCtaIndex);
			clonedContainer
				.find(
					'a[class*="opts-grp-additional-autoaction__cta_iframe__' +
					oldCtaIndex +
					'"]'
				)
				.attr(
					"class",
					"opts-grp-additional-autoaction__cta_iframe__" + newCtaIndex
				);
			clonedContainer
				.find("#additional-autoaction__cta_iframe_sc__" + oldCtaIndex)
				.attr("id", "#additional-autoaction__cta_iframe_sc__" + newCtaIndex);
			/* CTA IFRAME FIELD */

			clonedContainer
				.find(
					"#wp-additional-autoaction__auto_action_copy__" +
					oldCtaIndex +
					"-wrap"
				)
				.parent()
				.html("")
				.append(
					'<textarea id="' +
					editor_id_prefix +
					newCtaIndex +
					'" name="' +
					editor_id_prefix +
					newCtaIndex +
					'" class="wp-editor" style="width:100%"> ' +
					wp.editor.getContent(editor_id_prefix + oldCtaIndex) +
					"</textarea>"
				);

			wp.editor.initialize(editor_id_prefix + newCtaIndex, {
				tinymce: {
					height: 250,
					teeny: false,
					wpautop: false,
					plugins:
						"charmap colorpicker compat3x directionality fullscreen hr image lists media paste tabfocus textcolor wordpress wpautoresize wpdialogs wpeditimage wpemoji wpgallery wplink wptextpattern wpview",
					toolbar1:
						"formatselect bold italic | bullist numlist | blockquote wp_more | alignleft aligncenter alignright | link unlink | fullscreen | wp_adv",
					toolbar2:
						"alignjustify forecolor underline strikethrough hr | pastetext removeformat charmap | outdent indent | undo redo | wp_help",
				},
				quicktags: true,
				mediaButtons: true,
			});

			if (typeof window.tinyMCE !== "undefined") {
				tinyMCE.get(editor_id_prefix + newCtaIndex).remove();
				tinyMCE.execCommand(
					"mceAddEditor",
					false,
					editor_id_prefix + newCtaIndex
				);
			}

			clonedContainer
				.find(
					'input[name^="additional-autoaction__auto_action_time__"], input[name^="additional-autoaction__auto_action_time_end__"]'
				)
				.inputmask({
					mask: "9{1,6}:59",
					definitions: { 5: { validator: "[0-5]" } },
				});

			var newColorPicker = clonedContainer.find(
				'input[name^="additional-autoaction__replay_order_color__"]'
			);
			cloneCTAColorPicker(newColorPicker);

			clonedContainer.addClass("auto_action_item_active").trigger("click");
			scrollToLast(newCtaIndex);
		});

		$(document.body).on(
			"change paste keyup",
			"#auto_action_time, #auto_action_time_end, #auto_action_btn_copy",
			function () {
				var container = $(this).parents(".auto_action_item");
				var clonedAuto_action_time = $("input#auto_action_time").val();
				var clonedAuto_action_time_end = $("#auto_action_time_end").val();
				var clonedAuto_action_btn_copy = $("#auto_action_btn_copy").val();

				let auto_action_desc = "";

				if ("" !== clonedAuto_action_time) {
					auto_action_desc = auto_action_desc + clonedAuto_action_time;
				}

				if ("" !== clonedAuto_action_time_end) {
					if ("" !== auto_action_desc) {
						auto_action_desc = auto_action_desc + " - ";
					} else {
						auto_action_desc = auto_action_desc + "0:00 - ";
					}

					auto_action_desc = auto_action_desc + clonedAuto_action_time_end;
				}

				if ("" !== clonedAuto_action_btn_copy) {
					if ("" !== auto_action_desc) {
						auto_action_desc = auto_action_desc + " - ";
					}

					auto_action_desc = auto_action_desc + clonedAuto_action_btn_copy;
				}

				if ("" !== auto_action_desc) {
					auto_action_desc = "(" + auto_action_desc + ")";
				}

				container
					.find(".auto_action_header .auto_action_desc_holder")
					.text(auto_action_desc);
			}
		);

		$(document.body).on("click", "#cloneMainAutoAction", function () {
			var clonedAuto_action_time = $("input#auto_action_time").val();
			var clonedAuto_action_time_end = $("#auto_action_time_end").val();
			var clonedAuto_action_btn_copy = $("#auto_action_btn_copy").val();
			var clonedAuto_action_url = $("#auto_action_url").val();
			var clonedReplay_order_color = $("#replay_order_color").val();
			var clonedPosition = $("#cta_position").val();
			var clonedAlignment = $("#cta_alignment").val();
			var clonedIframe = $("#cta_iframe").val();
			var clonedIframeSC = $("#cta_iframe_sc").val();
			var clonedAuto_action_copy = tmce_getContent("auto_action_copy");
			var clonedWidth = $("#auto_action_max_width").val();
			var clonedTransparency = $("#auto_action_transparency").val();

			$(this)
				.parents(".default_auto_action_container")
				.removeClass("auto_action_item_active");

			var template = $(
				".additional_auto_action_template_container > .additional_auto_action_item"
			).clone();
			var container = $(".additional_auto_action_container");

			container.append(template);

			var last = reindex_additional_ctas();
			template.find(".auto_action_header > h4 > span.index_holder").text(last);
			template.find('a[data-value="' + clonedPosition + '"]').trigger("click");

			/* CTA IFRAME FIELD */
			template
				.find("#additional-autoaction__cta_iframe__" + last)
				.val(clonedIframe);
			template
				.find("#additional-autoaction__cta_iframe_sc__" + last)
				.val(clonedIframeSC);
			template
				.find("#additional-autoaction__cta_iframe___no")
				.attr("id", "additional-autoaction__cta_iframe__" + last + "_no")
				.attr("class", "additional-autoaction__cta_iframe__" + last);
			template
				.find("#additional-autoaction__cta_iframe___yes")
				.attr("id", "additional-autoaction__cta_iframe__" + last + "_yes")
				.attr("class", "additional-autoaction__cta_iframe__" + last);
			template
				.find(
					'a[class*="opts-grp-additional-autoaction__cta_iframe__' +
					last +
					'"][data-value="' +
					clonedIframe +
					'"]'
				)
				.trigger("click");
			/* CTA IFRAME FIELD */

			template.find("#additional-autoaction__cta_position__").attr("id", "additional-autoaction__cta_position__"+ last);
			template.find("#additional-autoaction__cta_position__"+last).attr("name", "additional-autoaction__cta_position__"+ last);
			
			$('#additional-autoaction__cta_position__'+last).on(
				"change",
				function () {
					// Get the current value of the input field
					var ctaPositionValue = $(this).val();
	
					// Check the value and toggle the display of .cta_alignement_new accordingly
					if (ctaPositionValue === "overlay") {
						$(".cta_alignement_new").css("display", "block"); // Show the element
						$(".dashboard-cta-width-cont").css("display", "block");
						$(".default_cta_alignement_new").css("display", "block"); // Show the element
						$(".default-dashboard-cta-width-cont").css("display", "block");
						$(".default-dashboard-cta-transparency-cont").css("display", "block");
					} else {
						$(".cta_alignement_new").css("display", "none"); // Hide the element
						$(".dashboard-cta-width-cont").css("display", "none");
						$(".default_cta_alignement_new").css("display", "none"); // Hide the element
						$(".default-dashboard-cta-width-cont").css("display", "none");
						$(".default-dashboard-cta-transparency-cont").css("display", "none");
					}
				}
			);


			$('.opts-grp-additional-autoaction__cta_position__').each(function() {
				var $this = $(this);
				var newClass = 'opts-grp-additional-autoaction__cta_position__' + last;

				// Remove the old class and add the new class
				$this.removeClass(function(index, className) {
					return (className.match(/(^|\s)opts-grp-additional-autoaction__cta_position__\S+/g) || []).join(' ');
				}).addClass(newClass);
			
				// Check the data-value and click the current element if it matches
				if ($this.attr("data-value") === clonedPosition) {
					setTimeout(function() {
						$this.click(); // Use $this, which refers to the current element
					}, 200);
				}
			});

			$(".opts-grp-additional-autoaction__cta_position__"+last).attr("data-id", "additional-autoaction__cta_position__"+last);

			template.find("#additional-autoaction__cta_alignment__").attr("id", "additional-autoaction__cta_alignment__"+ last);
			template.find("#additional-autoaction__cta_alignment__"+last).attr("name", "additional-autoaction__cta_alignment__"+ last);
			$('.opts-grp-additional-autoaction__cta_alignment__').each(function() {
				var $this = $(this);
				var newClass = 'opts-grp-additional-autoaction__cta_alignment__' + last;

				// Remove the old class and add the new class
				$this.removeClass(function(index, className) {
					return (className.match(/(^|\s)opts-grp-additional-autoaction__cta_alignment__\S+/g) || []).join(' ');
				}).addClass(newClass);
			
				// Check the data-value and click the current element if it matches
				if ($this.attr("data-value") === clonedAlignment) {
					setTimeout(function() {
						$this.click(); // Use $this, which refers to the current element
					}, 200);
				}
			});

			$(".opts-grp-additional-autoaction__cta_alignment__"+last).attr("data-id", "additional-autoaction__cta_alignment__"+last);
			template
				.find("#additional-autoaction__cta_alignment__" + last)
				.val(clonedAlignment);
			
			template
				.find("#additional-autoaction__auto_action_time__" + last)
				.val(clonedAuto_action_time)
				.inputmask({
					mask: "9{1,6}:59",
					definitions: { 5: { validator: "[0-5]" } },
				});
			template
				.find("#additional-autoaction__auto_action_time_end__" + last)
				.val(clonedAuto_action_time_end)
				.inputmask({
					mask: "9{1,6}:59",
					definitions: { 5: { validator: "[0-5]" } },
				});
			template
				.find("#additional-autoaction__auto_action_btn_copy__" + last)
				.val(clonedAuto_action_btn_copy);
			template
				.find("#additional-autoaction__auto_action_url__" + last)
				.val(clonedAuto_action_url);

			template
				.find("#additional-autoaction__auto_action_max_width__" + last)
				.val(clonedWidth);
			template
				.find("#additional-autoaction__auto_action_transparency__" + last)
				.val(clonedTransparency);

			let auto_action_desc = "";

			if ("" !== clonedAuto_action_time) {
				auto_action_desc = auto_action_desc + clonedAuto_action_time;
			}

			if ("" !== clonedAuto_action_time_end) {
				if ("" !== auto_action_desc) {
					auto_action_desc = auto_action_desc + " - ";
				} else {
					auto_action_desc = auto_action_desc + "0:00 - ";
				}

				auto_action_desc = auto_action_desc + clonedAuto_action_time_end;
			}

			if ("" !== clonedAuto_action_btn_copy) {
				if ("" !== auto_action_desc) {
					auto_action_desc = auto_action_desc + " - ";
				}

				auto_action_desc = auto_action_desc + clonedAuto_action_btn_copy;
			}

			if ("" !== auto_action_desc) {
				auto_action_desc = "(" + auto_action_desc + ")";
			}

			template
				.find(".auto_action_header .auto_action_desc_holder")
				.text(auto_action_desc);

			var newColorPicker = template.find(
				"#additional-autoaction__replay_order_color__" + last
			);
			cloneCTAColorPicker(newColorPicker, clonedReplay_order_color);

			var last_editorId = "additional-autoaction__auto_action_copy__" + last;

			wp.editor.remove(last_editorId);
			$("#" + last_editorId).val(clonedAuto_action_copy);
			wp.editor.initialize(last_editorId, {
			tinymce: {
				height: 250,
				teeny: false,
				wpautop: false,
				plugins:
					"charmap colorpicker compat3x directionality fullscreen hr image lists media paste tabfocus textcolor wordpress wpautoresize wpdialogs wpeditimage wpemoji wpgallery wplink wptextpattern wpview",
				toolbar1:
					"formatselect bold italic | bullist numlist | blockquote wp_more | alignleft aligncenter alignright | link unlink | fullscreen | wp_adv",
				toolbar2:
					"alignjustify forecolor underline strikethrough hr | pastetext removeformat charmap | outdent indent | undo redo | wp_help",
			},
				quicktags: true,
				mediaButtons: true,
			});

			scrollToLast(last);
		});

		/**
		 * Clone webinar CTA buttons color picker
		 * @param colorPicker (required) color picker dom element to clone
		 * @param colorValue (optional) color value in HEX string
		 */
		function cloneCTAColorPicker(colorPicker, colorValue) {
			if (colorValue) {
				colorPicker.val(colorValue);
			}
			colorPicker
				.parents(".inputSection > .wp-picker-container")
				.replaceWith(colorPicker);
			jQuery(colorPicker).wpColorPicker({
				clear: function () {
					jQuery(this).prev().find(".cp-picker").val("transparent");
				},
			});
		}

		function scrollToLast(last) {
			var p = $(
				"#additional_auto_action_container .additional_auto_action_item:last"
			);
			var offset = p.offset();
			var topScroll = offset.top - 40;
			$("html, body").stop().animate({ scrollTop: topScroll }, 500);
		}

		function tmce_getContent(editor_id, textarea_id) {
			if (typeof editor_id == "undefined") editor_id = wpActiveEditor;
			if (typeof textarea_id == "undefined") textarea_id = editor_id;

			if (
				jQuery("#wp-" + editor_id + "-wrap").hasClass("tmce-active") &&
				tinyMCE.get(editor_id)
			) {
				return tinyMCE.get(editor_id).getContent();
			} else {
				return jQuery("#" + textarea_id).val();
			}
		}

		function tmce_setContent(content, editor_id, textarea_id) {
			if (typeof editor_id == "undefined") editor_id = wpActiveEditor;
			if (typeof textarea_id == "undefined") textarea_id = editor_id;

			if (
				jQuery("#wp-" + editor_id + "-wrap").hasClass("tmce-active") &&
				tinyMCE.get(editor_id)
			) {
				tinyMCE.get(editor_id).setContent(content);
			} else {
				jQuery("#" + textarea_id).val(content);
			}
		}

		$(document.body).on("click", ".deleteAutoAction", function (e) {
			e.preventDefault();

			var additional_cta_deleted_item = $(this).parents(
				".additional_auto_action_item"
			);
			var additional_cta_deleted_item_index =
				additional_cta_deleted_item.index();

			additional_cta_deleted_item.remove();

			reindex_additional_ctas_after_delete(additional_cta_deleted_item_index);
		});

		$(document.body).on("click", ".auto_action_header", function () {
			var header = $(this);
			var parent_container = header.parents(".auto_action_item");
			var is_active = parent_container.hasClass("auto_action_item_active");
			var parent_section = header.parents(".we_edit_area");

			var containers = parent_section.find(".auto_action_item");

			if (containers.length) {
				containers.each(function () {
					var container = $(this);
					container.removeClass("auto_action_item_active");
				});
			}

			var indexHolder = header.find("h4 > span.index_holder");
			var currentCtaIndex = indexHolder.text().trim();
			
			$('#additional-autoaction__cta_position__'+currentCtaIndex).on(
				"change",
				function () {
					// Get the current value of the input field
					var ctaPositionValue = $(this).val();
	
					// Check the value and toggle the display of .cta_alignement_new accordingly
					if (ctaPositionValue === "overlay") {
						$(".cta_alignement_new").css("display", "block"); // Show the element
						$(".dashboard-cta-width-cont").css("display", "block");
						$(".default_cta_alignement_new").css("display", "block"); // Show the element
						$(".default-dashboard-cta-width-cont").css("display", "block");
						$(".default-dashboard-cta-transparency-cont").css("display", "block");
					} else {
						$(".cta_alignement_new").css("display", "none"); // Hide the element
						$(".dashboard-cta-width-cont").css("display", "none");
						$(".default_cta_alignement_new").css("display", "none"); // Hide the element
						$(".default-dashboard-cta-width-cont").css("display", "none");
						$(".default-dashboard-cta-transparency-cont").css("display", "none");
					}
				}
			);
	
			$("#cta_position, #cta_position_additional").on("change", function () {
				// Get the current value of the input field
				var ctaPositionValue = $(this).val();
				if (ctaPositionValue === "overlay") {
					$(".default_cta_alignement_new").css("display", "block"); // Show the element
					$(".default-dashboard-cta-width-cont").css("display", "block");
				} else {
					$(".default_cta_alignement_new").css("display", "none"); // Hide the element
					$(".default-dashboard-cta-width-cont").css("display", "none");
				}
			});

			if (!is_active) {
				parent_container.addClass("auto_action_item_active");

				var offset = header.offset();
				var topScroll = offset.top - 40;
				$("html, body").stop().animate({ scrollTop: topScroll }, 500);
			}
		});

		function make_last_added_active() {
			var containers = $("#we_edit_auto_actions .auto_action_item");

			if (containers.length && containers.length > 1) {
				containers.each(function (index) {
					var container = $(this);
					container.removeClass("auto_action_item_active");
				});
			}
		}

		function reindex_additional_ctas_after_delete(
			additional_cta_deleted_item_index
		) {
			var editor_id_prefix = "additional-autoaction__auto_action_copy__";
			var additional_cta_items = $(
				"#additional_auto_action_container .additional_auto_action_item"
			);

			// wp.editor.remove(editor_id_prefix + additional_cta_deleted_item_index);

			if (additional_cta_items.length > 0) {
				additional_cta_items.each(function (
					additional_cta_index,
					additional_cta_item
				) {
					if (additional_cta_index < additional_cta_deleted_item_index) return; //only process items after deleted index to reduce processing time and browser load

					var additional_cta_item = $(additional_cta_item);
					var indexHolder = $(additional_cta_item).find(
						".auto_action_header > h4 > span.index_holder"
					);
					var oldCtaIndex = indexHolder.text();
					var newCtaIndex = additional_cta_index + 1;

					indexHolder.text(newCtaIndex);

					additional_cta_item
						.find("input", "textarea")
						.each(function (i, input) {
							let input_name = $(input).attr("name");
							if (input_name) {
								input_name = input_name.replace(
									"__" + oldCtaIndex,
									"__" + newCtaIndex
								);
								$(input).attr("name", input_name);
							}

							let input_id = $(input).attr("id");
							if (input_id) {
								input_id = input_id.replace(
									"__" + oldCtaIndex,
									"__" + newCtaIndex
								);
								$(input).attr("id", input_id);
							}
						});

					additional_cta_item
						.find(
							'a[class*="opts-grp-additional-autoaction__cta_position__"], a[class*="opts-grp-additional-autoaction__cta_iframe__"]'
						)
						.each(function () {
							let position_button = $(this);
							let position_button_id = position_button.data("id");

							if (position_button_id) {
								let has_same_class = position_button.hasClass(
									"opts-grp-" + position_button_id
								);
								position_button.removeClass("opts-grp-" + position_button_id);
								let position_button_id_array = position_button_id.split("__");
								position_button_id =
									position_button_id_array[0] +
									"__" +
									position_button_id_array[1] +
									"__" +
									newCtaIndex;
								position_button.attr("data-id", position_button_id);
								if (has_same_class) {
									position_button.addClass("opts-grp-" + position_button_id);
								}
							}
						});

					wp.editor.remove(editor_id_prefix + oldCtaIndex);

					additional_cta_item.find("#" + editor_id_prefix + oldCtaIndex).attr({
						id: editor_id_prefix + newCtaIndex,
						name: editor_id_prefix + newCtaIndex,
						class: "wp-editor",
						style: "width:100%",
					});

					wp.editor.initialize(editor_id_prefix + newCtaIndex, {
						tinymce: {
							height: 250,
							teeny: false,
							wpautop: false,
							plugins:
								"charmap colorpicker compat3x directionality fullscreen hr image lists media paste tabfocus textcolor wordpress wpautoresize wpdialogs wpeditimage wpemoji wpgallery wplink wptextpattern wpview",
							toolbar1:
								"formatselect bold italic | bullist numlist | blockquote wp_more | alignleft aligncenter alignright | link unlink | fullscreen | wp_adv",
							toolbar2:
								"alignjustify forecolor underline strikethrough hr | pastetext removeformat charmap | outdent indent | undo redo | wp_help",
						},
						quicktags: true,
						mediaButtons: true,
					});

					if (typeof window.tinyMCE !== "undefined") {
						tinyMCE.get(editor_id_prefix + newCtaIndex).remove();
						tinyMCE.execCommand(
							"mceAddEditor",
							false,
							editor_id_prefix + newCtaIndex
						);
					}

					additional_cta_item
						.find(
							'input[name^="additional-autoaction__auto_action_time__"], input[name^="additional-autoaction__auto_action_time_end__"]'
						)
						.inputmask("remove");
					additional_cta_item
						.find(
							'input[name^="additional-autoaction__auto_action_time__"], input[name^="additional-autoaction__auto_action_time_end__"]'
						)
						.inputmask({
							mask: "9{1,6}:59",
							definitions: { 5: { validator: "[0-5]" } },
						});

					var newColorPicker = additional_cta_item.find(
						'input[name^="additional-autoaction__replay_order_color__"]'
					);
					cloneCTAColorPicker(newColorPicker);
				});
			}
		}

		function reindex_additional_ctas(cb) {
			var containers = $(
				"#additional_auto_action_container .additional_auto_action_item"
			);

			if (containers.length) {
				var last;

				containers.each(function (index) {
					var container = $(this);
					var num = index + 1;
					last = num;
					var header = container.find(".auto_action_header h4");
					var header_num = header.find("span.index_holder");
					header_num.text(num);

					var inputs = container.find(
						".inputField.elem, #additional-autoaction__cta_position, #additional-autoaction__cta_iframe"
					);

					if (inputs.length) {
						inputs.each(function () {
							var input = $(this);
							var id = input.attr("id");
							var id_array = id.split("__");
							id = id_array[0] + "__" + id_array[1] + "__" + num;
							input.attr("id", id);
							input.attr("name", id);
						});
					}

					container
						.find(
							"a.opts-grp-additional-autoaction__cta_position, a.opts-grp-additional-autoaction__cta_iframe"
						)
						.each(function () {
							let position_button = $(this);
							let position_button_id = position_button.data("id");

							if (position_button_id) {
								let has_same_class = position_button.hasClass(
									"opts-grp-" + position_button_id
								);
								position_button.removeClass("opts-grp-" + position_button_id);
								let position_button_id_array = position_button_id.split("__");
								position_button_id =
									position_button_id_array[0] +
									"__" +
									position_button_id_array[1] +
									"__" +
									num;
								position_button.attr("data-id", position_button_id);
								if (has_same_class) {
									position_button.addClass("opts-grp-" + position_button_id);
								}
							}
						});

					var editorId = "additional-autoaction__auto_action_copy__" + num;

					var textareas = container.find(".inputTextarea.elem");

					if (textareas.length) {
						textareas.each(function () {
							var input = $(this);
							var id = input.attr("id");
							var id_array = id.split("__");
							id = id_array[0] + "__" + id_array[1] + "__" + num;
							input.attr("id", id);
							input.attr("name", id);
						});
					}
				
					wp.editor.remove(editorId);
					wp.editor.initialize(editorId, {
						tinymce: {
							height: 250,
							teeny: false,
							wpautop: false,
							plugins:
								"charmap colorpicker compat3x directionality fullscreen hr image lists media paste tabfocus textcolor wordpress wpautoresize wpdialogs wpeditimage wpemoji wpgallery wplink wptextpattern wpview",
							toolbar1:
								"formatselect bold italic | bullist numlist | blockquote wp_more | alignleft aligncenter alignright | link unlink | fullscreen | wp_adv",
							toolbar2:
								"alignjustify forecolor underline strikethrough hr | pastetext removeformat charmap | outdent indent | undo redo | wp_help",
						},
						quicktags: true,
						mediaButtons: true,
					});
				});

				return last;
			}
		}

		function updateTimeFormat() {
			// Get the selected time format input
			var selectedFormat = $('input[name="time_format"]:checked');
			if (selectedFormat.length) {
				var newVal = selectedFormat.val();
				var examplePreview = selectedFormat.siblings(".format-i18n").text();
				$('input[name="time_format_custom"]').val(newVal);
				$("#time_format_preview").text(examplePreview);
			}
		}

		$('#time_format_custom').on("change keyup", function () {
			var customFormat = $('#time_format_custom').val().trim(); // Get and trim the custom format
			var selectedTime = $('#time_format_preview');             // Get the preview element
		
			// Get the current time
			var now = new Date();
		
			// Define a function to format the time based on the custom format
			function formatTime(date, format) {
				let hours = date.getHours();
				let minutes = date.getMinutes();
				let seconds = date.getSeconds();
		
				// Convert to 12-hour format for custom formats requiring it
				let period = hours >= 12 ? 'PM' : 'AM';
				let twelveHour = hours % 12 || 12;
		
				// Replace placeholders in the custom format
				return format
					.replace(/HH/g, hours < 10 ? '0' + hours : hours)   // 24-hour format with leading zero
					.replace(/H/g, hours)                              // 24-hour format without leading zero
					.replace(/hh/g, twelveHour < 10 ? '0' + twelveHour : twelveHour) // 12-hour format with leading zero
					.replace(/h/g, twelveHour)                         // 12-hour format without leading zero
					.replace(/g/g, twelveHour)                         // 12-hour format without leading zero (same as 'h')
					.replace(/mm/g, minutes < 10 ? '0' + minutes : minutes) // Minutes with leading zero
					.replace(/m/g, minutes)                            // Minutes without leading zero
					.replace(/i/g, minutes < 10 ? '0' + minutes : minutes) // Minutes with leading zero (same as 'mm')
					.replace(/ss/g, seconds < 10 ? '0' + seconds : seconds) // Seconds with leading zero
					.replace(/s/g, seconds)                            // Seconds without leading zero
					.replace(/AA/g, period.toUpperCase())              // AM/PM uppercase
					.replace(/A/g, period.toUpperCase())               // AM/PM uppercase
					.replace(/aa/g, period.toLowerCase())              // am/pm lowercase
					.replace(/a/g, period.toLowerCase());              // am/pm lowercase
			}
		
			try {
				// Clean up the format string if needed
				let cleanedFormat = customFormat.replace(/\s{2,}/g, ' '); // Remove excessive spaces
				selectedTime.text(formatTime(now, cleanedFormat));        // Update preview
			} catch (error) {
				selectedTime.text('Invalid format'); // Handle invalid format gracefully
			}
		});
		
		
	
		// Run the function on page load
		updateTimeFormat();
	
		// Bind the function to the click event
		$('input[name="time_format"]').on("click", function () {
			if ("time_format_custom_radio" !== $(this).attr("id")) {
				updateTimeFormat();
			}
		});

		$('input[name="time_format_custom"]').on("click input", function () {
			$("#time_format_custom_radio").prop("checked", true).val($(this).val());
		});

		$('input[name="date_format_custom_new"]').on("change", function () {
			var WI_CUSTOM_SENTINEL = '__WI_CUSTOM__';
			var val = $(this).val();
			// If a preset was selected, also reflect it in the legacy custom text field
			// so the preview stays correct; but only when NOT the custom sentinel.
			if ( val !== WI_CUSTOM_SENTINEL && val !== 'custom' ) {
				$('input[name="date_format_custom"]').val( val );
				$('#date_format_custom_radio').val( val );
			}
			// Select the custom radio (legacy hidden one) for backward compat.
			if ( val === WI_CUSTOM_SENTINEL || val === 'custom' ) {
				$('#date_format_custom_radio').prop('checked', true);
			}
			$('#wi_day_string_input input[type="radio"]').trigger("change");
		});

		//Input Day
		$('#wi_day_string_input input[type="radio"]').change(function (e) {
			$("#wi_day_string").text($(this).data("string"));
			$('input[name="wi_show_day"]').trigger("change");
		});

		$('input[name="wi_show_day"]').change(function (e) {
			var date_format = $('input[name="date_format_custom_new"]:checked').val();
			var day_string = $('#wi_day_string_input input[type="radio"]:checked').val();
			var custom_string = $('input[name="date_format_custom"]').val();
		
			// If custom format is selected, keep the existing format
			if (date_format === "custom") {
				date_format = custom_string; 
			}
			// Check if the "Show Day" checkbox is checked
			if (this.checked) {
				// Ensure there's no duplicate day format in `custom_string`
				custom_string = custom_string.replace(/\b(D|l)\b/g, '').trim(); 
				$('input[name="date_format_custom"]').val(day_string + " " + custom_string);
				$('#date_format_custom_radio').val(day_string + " " + custom_string);
			} else {
				// Remove any day format if "Show Day" is unchecked
				custom_string = custom_string.replace(/\b(D|l)\b/g, '').trim();
				$('input[name="date_format_custom"]').val(custom_string);
				$('#date_format_custom_radio').val(custom_string);
			}
		
			// Update the date format preview
			var custom_value = $('input[name="date_format_custom"]').val();
			var timezone = $("#apptz").val();

			// Check if the timezone is a numeric offset
			if (/^[+-]?\d{1,2}$/.test(timezone)) {
				// Convert to valid offset format like "+11:00"
				timezone = moment().utcOffset(parseInt(timezone) * 60).format('Z');
			}

			// Convert "+11:00" or "-05:00" into UTC
			if (/^[+-]\d{2}:\d{2}$/.test(timezone)) {
				var utcTime = moment().utcOffset(timezone).format('YYYY-MM-DD HH:mm:ss');
				console.log(`UTC Time: ${utcTime}`);
			}
			$("#date_format_preview").text(
				moment()
					.tz('UTC')
					.locale($("#applang").val())
					.format(phpToMoment(custom_value))
			);
		});

		// Create wizard: initial HTML stores base format only; sync prefix with Show Day + day_string.
		if ($(".createWrapper").length) {
			$('input[name="wi_show_day"]').trigger("change");
		}

		// A066: Tag-Button — prepend D/l once to custom string, select custom radio, refresh preview.
		$( document ).on( 'click', '#wi_add_day_btn', function () {
			var WI_CUSTOM_SENTINEL = '__WI_CUSTOM__';
			var ds     = $( 'input[name="day_string"]:checked' ).val() || 'D';
			var prefix = ds + ', ';
			var $cust  = $( '#date_format_custom' );
			var cur    = $cust.val() || '';
			// Strip any existing leading weekday token to avoid duplicates.
			cur = cur.replace( /^\s*[lD]\s*,\s*/, '' );
			var newFmt = prefix + cur;
			$cust.val( newFmt );
			// Select custom radio (new sentinel radio) — must set before preview reads it.
			$( 'input[name="date_format_custom_new"][value="' + WI_CUSTOM_SENTINEL + '"]' ).prop( 'checked', true );
			// Keep legacy hidden radio in sync.
			$( '#date_format_custom_radio' ).prop( 'checked', true ).val( newFmt );
			// Update day label in button.
			var $day_radio = $( 'input[name="day_string"]:checked' );
			$( '#wi_day_string' ).text( $day_radio.data('string') || ds );
			// Trigger input event so dependent listeners pick up the new value.
			$cust.trigger( 'input' );
			// Refresh preview directly with the new format.
			if ( typeof moment !== 'undefined' && typeof phpToMoment === 'function' ) {
				var tzVal = $( '#webinar_timezone' ).val() || $( '#apptz' ).val() || 'UTC';
				var mDate = moment.tz( moment.tz.zone(tzVal) ? tzVal : 'UTC' );
				if ( mDate.isValid() ) {
					var lang = $( '#applang' ).val() || document.documentElement.lang || 'en';
					var preview = mDate.locale( lang ).format( phpToMoment( newFmt ) );
					$( '#date_format_preview, #date_format_preview_tab' ).text( preview );
				}
			} else if ( typeof wiUpdateDateTimePreview === 'function' ) {
				wiUpdateDateTimePreview();
			}
		} );

		// A066: when Kurz/Lang radio changes, update the button label text.
		$( document ).on( 'change', 'input[name="day_string"]', function () {
			var str = $( this ).data( 'string' ) || $( this ).val();
			$( '#wi_day_string' ).text( str );
		} );

		$('input[name="date_format_custom"], input[name="time_format_custom"]').on(
			"input",
			function () {
				var format = $(this),
					fieldset = format.closest(".locale_formats"),
					preview = fieldset.find(".formatPreview"),
					spinner = fieldset.find(".spinner"),
					locale = $("#applang").val();

				clearTimeout($.data(this, "timer"));
				$(this).data(
					"timer",
					setTimeout(function () {
						var formatVal = format.val();

						if (formatVal) {
							spinner.addClass("is-active");
							$.post(
								ajaxurl,
								{
									action: "webinarignition_ajax_get_date_format",
									security: wp_nonce,
									format: formatVal,
									locale: locale,
								},
								function (d) {
									preview.text(d);
									spinner.removeClass("is-active");
								}
							);
						}
					}, 500)
				);
			}
		);

		if ( $( '.createWrapper #applang' ).length ) {
			// #Wizard-Sprache: baseline = locale the wizard was served with (its server-side
			// default radio stays pristine until the host actually changes the language).
			// doUpdateDateLocale() reads + updates this marker via data() so re-sync triggers
			// (cloneapp/type toggles with the same locale) never override the stored default.
			$( '.createWrapper #applang' ).data( 'wiAppliedDateLocale', $( '.createWrapper #applang' ).val() );
			$(".createWrapper #applang").on("change", function () {
				doUpdateDateLocale();
			});
			if ( $( '#wi_ai_language' ).length ) {
				$( '#wi_ai_language' ).val( '' );
				$( '#wi_ai_language' ).on( 'change', function () {
					var aiLang = $( this ).val();
					if ( aiLang ) {
						$( '#applang' ).val( aiLang ).trigger( 'change' );
					}
				} );
			}
			var date = $('#date_format_custom').val();
		}
		$('#date_format_custom').on('change', function () {
			
			$('#date_format_custom_radio').val($(this).val());
			
			// Update the date format preview
			var custom_value = $(this).val();
			console.log('custom value'+custom_value)
			$("#date_format_preview").text(
				moment()
					.tz($("#apptz").val())
					.locale($("#applang").val())
					.format(phpToMoment(custom_value))
			);
			// $('#wi_day_string_input input[type="radio"]').trigger("change");

		});

		function phpToMoment(str) {
			let replacements = {
				d: "DD",
				D: "ddd",
				j: "D",
				l: "dddd",
				N: "E",
				S: "o",
				w: "e",
				z: "DDD",
				W: "W",
				F: "MMMM",
				m: "MM",
				M: "MMM",
				n: "M",
				t: "", // no equivalent
				L: "", // no equivalent
				o: "YYYY",
				Y: "YYYY",
				y: "YY",
				a: "a",
				A: "A",
				B: "", // no equivalent
				g: "h",
				G: "H",
				h: "hh",
				H: "HH",
				i: "mm",
				s: "ss",
				u: "SSS",
				e: "zz", // deprecated since Moment.js 1.6.0
				I: "", // no equivalent
				O: "", // no equivalent
				P: "", // no equivalent
				T: "", // no equivalent
				Z: "", // no equivalent
				c: "", // no equivalent
				r: "", // no equivalent
				U: "X",
			};

			// #A301: honor PHP backslash escapes (e.g. Spanish "j \d\e F \d\e Y").
			// A "\" makes the next character a literal; Moment expresses literals as [x].
			// Without this, "\d\e" became "DD"/"zz" -> preview "30 DDzz junio DDzz 2026".
			let out = "";
			for (let i = 0; i < str.length; i++) {
				let chr = str[i];
				if (chr === "\\" && i + 1 < str.length) {
					out += "[" + str[i + 1] + "]";
					i++;
					continue;
				}
				out += chr in replacements ? replacements[chr] : chr;
			}
			return out;
		}

		function doUpdateDateLocale(e) {
			$("#wi_new_webinar_lang_select").addClass("is-active");
			// The handler runs from a jQuery change wrapper without a useful `this`,
			// so always read the select explicitly.
			var $langSelect = $(".createWrapper #applang");
			var locale = $langSelect.val();
			// Only a REAL change away from the locale that produced the current (server)
			// default may move the stored format; re-sync triggers with the same locale
			// leave the wizard's pristine default untouched.
			var appliedLocale = $langSelect.data("wiAppliedDateLocale");
			var localeChanged = (locale !== appliedLocale);

			$.post(
				ajaxurl,
				{
					action: "webinarignition_ajax_get_date_in_chosen_language",
					security: wp_nonce,
					locale: locale,
				},
				function (response) {
					if (response.data === "downloaded") {
						$langSelect.trigger("change");
						return;
					}

					var day_string = $(
						'#wi_day_string_input input[type="radio"]:checked'
					).val();

					$("#wi_day_string").text(
						response.data["date_in_chosen_day_" + day_string + "_locale"]
					);
					$('#wi_day_string_input input[name="day_string"]').each(function (
						index,
						input
					) {
						$(input).data(
							"string",
							response.data["date_in_chosen_day_" + $(input).val() + "_locale"]
						);
					});

					if (localeChanged) {
						// #Wizard-Sprache (THEMA-wi-wp-standard-sprache): the chosen language
						// must become the webinar's STORED date/time format, not just the
						// preview. The language default (php_date_format incl. short weekday)
						// goes into the custom text field and the __WI_CUSTOM__ radio is
						// selected, so the submitted date_format_custom_new no longer carries a
						// stale host-language preset. (Create saves the POST fields verbatim.)
						var fmt = response.data.php_date_format;
						if (fmt) {
							$('input[name="date_format_custom_new"]').prop("checked", false);
							$(
								'input[name="date_format_custom_new"][value="__WI_CUSTOM__"]'
							).prop("checked", true);
							$("#date_format_custom_radio").prop("checked", true).val(fmt);
							$('input[name="date_format"]').val(fmt).prop("checked", true);
							$('input[name="date_format_custom"]').val(fmt);
						}
						$langSelect.data("wiAppliedDateLocale", locale);

						// Localized sample rendered server-side in the chosen locale (incl. weekday).
						if (response.data.date_in_chosen_locale) {
							$("#date_format_preview").text(
								response.data.date_in_chosen_locale
							);
						}

						$('input[name="time_format"]').each(function() {
							if ($(this).val() === response.data.php_time_format) {
								$(this).prop("checked", true);
								$(this).parent().parent().prependTo('.wi-create-time-format');
							}
						});
						if (response.data.time_in_chosen_locale) {
							$("span#time_format_preview").text(
								response.data.time_in_chosen_locale
							);
						}
						$('input[name="time_format_custom"]').val(
							response.data.php_time_format
						);
					}
					$("#wi_new_webinar_lang_select").removeClass("is-active");
				}
			);
		}

		$(".createWrapper #cloneapp").on("change", function () {
			var webinarType = this.value;

			if (webinarType === "auto") {
				// $( 'input[name="date_format_custom"]' ).val( 'D    j. F Y' ).trigger("input");
				$("#wi_show_day_wrap").show();
				$('input[name="wi_show_day"]').prop("checked", true).trigger("change");
			} else {
				// HTML5 date input requires YYYY-MM-DD — set to current date in target tz.
				var tzVal = $("#apptz").val() || 'UTC';
				var curYmd = moment().tz( moment.tz.zone( tzVal ) ? tzVal : 'UTC' ).format( 'YYYY-MM-DD' );
				if ( ! $( "#webinar_date" ).val() ) {
					$( "#webinar_date" ).val( curYmd );
				}
			}
			// Refresh date/time preview (auto=today, live=event date).
			setTimeout( function () { $( '#webinar_date' ).trigger( 'change' ); }, 150 );
		});
		// wi_show_day: rely on the change handler (day_string + strip/prefix) — avoid duplicate D/l logic on click.

		const url = window.location.href;

		// Split the URL based on the '&' symbol
		const parts = url.split('&');


		if (parts.length > 1) {
			if(parts[1] == 'webinars'){
				$('.webinarIgnition_dashboard_webinar').css({
					'font-weight': 'bold',
					'color': 'white' 
				})
				$('.webinarIgnition_dashboard_main').closest('li').removeClass('current');
			}
			else if(parts[1] == 'create'){
				$('.webinarIgnition_dashboard_create').css({
					'font-weight': 'bold',
					'color': 'white' 
				})
				$('.webinarIgnition_dashboard_main').closest('li').removeClass('current');
			}
			else{
				$('.webinarIgnition_dashboard_webinar').css({
					'font-weight': 'normal',
					'color': 'rgba(240,246,252,.7)' 
				})
				$('.webinarIgnition_dashboard_create').css({
					'font-weight': 'normal',
					'color': 'rgba(240,246,252,.7)' 
				})
			}
		}
		// #Wizard-Sprache: no page-load #applang trigger — the server already rendered the
		// wizard in the host locale (radio + samples + preview). The old load-trigger ran
		// doUpdateDateLocale() with an empty locale and overwrote the pristine default with
		// an English/empty-locale fallback on every open.

		// Default registration page missing WI shortcode — explain + open editor (tab1).
		$(document).on("click", ".wi-reg-default-sc-warn", function (e) {
			e.preventDefault();
			e.stopPropagation();
			var $btn = $(this);
			var msg = $btn.data("wiMsg") || "";
			var editUrl = $btn.data("editUrl") || "";
			if (msg) {
				window.alert(msg);
			}
			if (editUrl) {
				window.open(editUrl, "_blank", "noopener,noreferrer");
			}
		});

		// ─────────────────────────────────────────────────────────────────────
		// A046: Tab1 <-> Tab6 Live Preview Bus + Post-Save Toast
		// ─────────────────────────────────────────────────────────────────────
		(function () {
			'use strict';

			// --- Format resolver (mirrors PHP WiEventSchedule::resolve_admin_format) ---
			// A066: if checked radio is __WI_CUSTOM__ sentinel, use the text field; else use preset.
			function wiResolveDateFormat() {
				var WI_CUSTOM_SENTINEL = '__WI_CUSTOM__';
				var checkedVal = $( 'input[name="date_format_custom_new"]:checked' ).val() || '';
				var fmt;
				if ( checkedVal === WI_CUSTOM_SENTINEL || checkedVal === 'custom' ) {
					fmt = $( 'input[name="date_format_custom"]' ).val() || '';
				} else if ( checkedVal ) {
					fmt = checkedVal;
				} else {
					// Fallback: custom text field, then saved PHP value.
					fmt = $( 'input[name="date_format_custom"]' ).val() || '';
				}
				if ( ! fmt && typeof WEBINARIGNITION !== 'undefined' ) {
					fmt = WEBINARIGNITION.webinar_date_format_php || 'F j, Y';
				}
				return fmt || 'F j, Y';
			}

			function wiResolveTimeFormat() {
				var fmt = $('input[name="time_format_custom"]').val();
				if ( ! fmt ) {
					fmt = $('input[name="time_format"]:checked').val() || '';
				}
				if ( ! fmt && typeof WEBINARIGNITION !== 'undefined' ) {
					fmt = WEBINARIGNITION.webinar_time_format_php || 'H:i';
				}
				return fmt || 'H:i';
			}

			// --- Tab1/Tab6 preview: Moment + phpToMoment in webinar TZ (matches Extra Settings preview, no Intl/IANA suffix).
			function wiFormatEventPreview() {
				var dateFmtPhp = wiResolveDateFormat();
				var timeFmtPhp = wiResolveTimeFormat();
				var tzIana     = $( '#webinar_timezone' ).val() || ( WEBINARIGNITION && WEBINARIGNITION.webinar_timezone_iana ) || 'UTC';

				if ( typeof moment === 'undefined' || typeof phpToMoment !== 'function' ) {
					return '';
				}

				// On the create page, always use today for the format preview.
				var $cloneapp = $( '#cloneapp' );
				var mDate;
				if ( $cloneapp.length ) {
					mDate = moment.tz( moment.tz.zone( tzIana ) ? tzIana : 'UTC' );
				} else {
					var dateRaw = $( '#webinar_date' ).val();
					var timeRaw = $( '#webinar_start_time' ).val();
					if ( ! dateRaw || ! timeRaw ) {
						return '';
					}
					var dateStr = dateRaw.length === 10 && dateRaw[4] === '-'
						? dateRaw
						: dateRaw.replace( /^(\d{2})-(\d{2})-(\d{4})$/, '$3-$1-$2' );
					mDate = moment.tz( dateStr + 'T' + timeRaw, tzIana );
				}
				if ( ! mDate || ! mDate.isValid() ) {
					return '';
				}

				var lang = $( '#applang' ).val() || document.documentElement.lang || 'en';
				var dm   = phpToMoment( dateFmtPhp );
				var tm   = phpToMoment( timeFmtPhp );
				var dTxt = mDate.clone().locale( lang ).format( dm );
				var tTxt = mDate.clone().locale( lang ).format( tm );
				return ( dTxt + ' ' + tTxt ).trim();
			}

			// --- Update all preview targets ---
			function wiUpdateDateTimePreview() {
				var preview = wiFormatEventPreview();
				var $dateInput = $( '#webinar_date' );
				var $timeInput = $( '#webinar_start_time' );
				var tzVal = $( '#webinar_timezone' ).val() || ( typeof WEBINARIGNITION !== 'undefined' && WEBINARIGNITION.webinar_timezone_iana ) || 'UTC';
				var dateRaw  = $dateInput.val() || '';
				var timeRaw  = $timeInput.val() || '';

				// On the create page the preview is a format example — always use today.
				// On the edit page (tab6), use the event date if visible.
				var $cloneapp = $( '#cloneapp' );
				var useEventDate = $cloneapp.length ? false : $dateInput.is( ':visible' );

				if ( typeof moment !== 'undefined' && typeof phpToMoment === 'function' ) {
					var mDate;
					if ( useEventDate && dateRaw && timeRaw ) {
						var dateStr = dateRaw.length === 10 && dateRaw[4] === '-'
							? dateRaw
							: dateRaw.replace( /^(\d{2})-(\d{2})-(\d{4})$/, '$3-$1-$2' );
						mDate = moment.tz( dateStr + 'T' + timeRaw, tzVal );
					} else {
						mDate = moment.tz( tzVal );
					}
					if ( mDate && mDate.isValid() ) {
						var lang = $( '#applang' ).val() || document.documentElement.lang || 'en';
						var dateFmtMoment = phpToMoment( wiResolveDateFormat() );
						var timeFmtMoment = phpToMoment( wiResolveTimeFormat() );
						$( '#date_format_preview, #date_format_preview_tab' ).text( mDate.clone().locale( lang ).format( dateFmtMoment ) );
						$( '#time_format_preview' ).text( mDate.clone().locale( lang ).format( timeFmtMoment ) );
					}
				}

				if ( preview ) {
					$( '#wi_event_datetime_caption' ).text( preview );
				}
			}

			// --- Toast (mirrors wiShowMasterSwitchNotice style) ---
			function wiShowDateTimeFormatNotice( message, isError ) {
				var slotId = 'wi-datetime-format-inline-notice';
				var $slot  = $( '#' + slotId );
				if ( ! $slot.length ) {
					$slot = $( '<div id="' + slotId + '" role="status" aria-live="polite"></div>' );
					$slot.css({
						'border-radius': '6px',
						'font-size': '13px',
						'font-weight': '600',
						'line-height': '1.35',
						'margin': '8px 0',
						'padding': '9px 11px',
						'display': 'none',
					});
					// Insert near the save button (first match in dash header area).
					var $saveBtn = $( '.saveIt, .weDashSave' ).first();
					if ( $saveBtn.length ) {
						$saveBtn.closest('.weDashSection, .weDashHeader, .editAppHeader').first().prepend( $slot );
					} else {
						$( '.innerContainer' ).first().prepend( $slot );
					}
				}
				$slot.stop( true, true ).css({
					background : isError ? '#fff4f4' : '#e9f7ef',
					border     : isError ? '1px solid #e59a9a' : '1px solid #76c893',
					color      : isError ? '#8a1f1f' : '#17663a',
				}).text( message ).show();
				window.setTimeout( function () {
					$slot.fadeOut( 300 );
				}, 2600 );
			}

			// --- Show post-save toast if we just came back from a save ---
			var urlParams = new URLSearchParams( window.location.search );
			if ( urlParams.get( 'webinar_saved' ) === 'true' ) {
				var savedPreview = wiFormatEventPreview();
				var wi18n = ( typeof WEBINARIGNITION !== 'undefined' && WEBINARIGNITION.translations ) || {};
				var toastMsg = ( wi18n.event_datetime_saved || 'Event saved, Display:' )
					+ ( savedPreview ? ' ' + savedPreview : '' );
				// Small delay so DOM is fully ready.
				window.setTimeout( function () {
					wiShowDateTimeFormatNotice( toastMsg, false );
				}, 400 );
			}

			// --- Bind live-bus listeners ---
			// Tab6 format fields -> update preview
			$( document ).on( 'change input',
				'input[name="date_format_custom"], input[name="time_format_custom"], '
				+ 'input[name="date_format_custom_new"], input[name="time_format"], '
				+ 'input[name="display_day"]',
				wiUpdateDateTimePreview
			);
			// Tab1 event fields -> update preview
			$( document ).on( 'change',
				'#webinar_date, #webinar_start_time, #webinar_timezone',
				wiUpdateDateTimePreview
			);
			// Webinar type switch -> update preview (auto uses today, live uses event date)
			$( document ).on( 'change', '#cloneapp', function () {
				setTimeout( wiUpdateDateTimePreview, 120 );
			});

			// Initial render.
			wiUpdateDateTimePreview();
		}());


		// Tab 8: live reminder offset/manual UI + send preview.
		(function wiMailNotifTab8Init() {
			var $cfg = $('#wi-mail-notif-tab8-config');
			if (!$cfg.length) {
				return;
			}

			function pad2(n) { return (n < 10 ? '0' : '') + n; }

			function wiMailNotifFormat(template, values) {
				var out = String(template || '');
				var i;
				for (i = 0; i < values.length; i++) {
					out = out.replace(new RegExp('%' + (i + 1) + '\\$[sd]', 'g'), values[i]);
				}
				return out;
			}

			function parseLiveStart() {
				var gmt = $cfg.attr('data-live-gmt');
				if (gmt) {
					var d = new Date(gmt.replace(' ', 'T') + 'Z');
					if (!isNaN(d.getTime())) {
						return d;
					}
				}
				var dateStr = $cfg.attr('data-live-date') || '';
				var timeStr = $cfg.attr('data-live-time') || '00:00';
				if (!dateStr) {
					return null;
				}
				var parts = dateStr.indexOf('-') === 4 ? dateStr.split('-') : dateStr.split(/[\/\-]/);
				var y, m, day;
				if (parts[0].length === 4) {
					y = parseInt(parts[0], 10); m = parseInt(parts[1], 10) - 1; day = parseInt(parts[2], 10);
				} else {
					m = parseInt(parts[0], 10) - 1; day = parseInt(parts[1], 10); y = parseInt(parts[2], 10);
				}
				var tp = (timeStr || '00:00').split(':');
				return new Date(y, m, day, parseInt(tp[0], 10) || 0, parseInt(tp[1], 10) || 0, 0);
			}

			function applyMode($slot) {
				var num = $slot.data('wi-slot');
				var mode = $('#email_notiff_schedule_mode_' + num).val() || 'offset';
				$('.wi-mail-notif-offset-block-' + num).toggle(mode !== 'manual');
				$('.wi-mail-notif-manual-block-' + num).toggle(mode === 'manual');
			}

			function offsetMs(num) {
				var val = parseInt($('#email_notiff_offset_value_' + num).val(), 10) || 0;
				var unit = $('#email_notiff_offset_unit_' + num).val() || 'hour';
				var dir = $('#email_notiff_offset_dir_' + num).val() || 'before';
				var mult = unit === 'day' ? 86400000 : (unit === 'min' ? 60000 : 3600000);
				var ms = val * mult;
				return dir === 'after' ? ms : -ms;
			}

			function durationPartsLabel(sec) {
				var t = (window.WEBINARIGNITION && window.WEBINARIGNITION.translations) || {};
				sec = Math.max(0, Math.floor(sec));
				var days = Math.floor(sec / 86400);
				sec -= days * 86400;
				var hours = Math.floor(sec / 3600);
				sec -= hours * 3600;
				var mins = Math.floor(sec / 60);
				if (!days && !hours && !mins && sec > 0) {
					mins = 1;
				}
				var parts = [];
				if (days) {
					parts.push(days + ' ' + (days === 1 ? (t.day_singular || 'day') : (t.day_plural || 'days')));
				}
				if (hours) {
					parts.push(hours + ' ' + (hours === 1 ? (t.hour_singular || 'hour') : (t.hour_plural || 'hours')));
				}
				if (mins) {
					parts.push(mins + ' ' + (mins === 1 ? (t.minute_singular || 'minute') : (t.minute_plural || 'minutes')));
				}
				return parts.join(' ');
			}

			function deltaToRelativeLiveLabel(deltaMs) {
				var t = (window.WEBINARIGNITION && window.WEBINARIGNITION.translations) || {};
				if (Math.abs(deltaMs) <= 60000) {
					return t.at_live_start || 'at live start';
				}
				var parts = durationPartsLabel(Math.abs(deltaMs) / 1000);
				if (!parts) {
					return t.at_live_start || 'at live start';
				}
				var dirWord = deltaMs > 0 ? (t.before || 'before') : (t.after || 'after');
				return wiMailNotifFormat(t.offset_parts_from_live || '%1$s %2$s live', [parts, dirWord]);
			}

			function parseManualSendTime(num) {
				var d = $('#email_notiff_date_' + num).val() || $('#email_notiff_date_' + num + '_submit').val() || '';
				var t = $('#email_notiff_time_' + num).val() || $('#email_notiff_time_' + num + '_submit').val() || '';
				if (!d || !t) {
					return null;
				}
				var parts = d.indexOf('-') === 4 ? d.split('-') : d.split(/[\/\-]/);
				var y, m, day;
				if (parts[0].length === 4) {
					y = parseInt(parts[0], 10); m = parseInt(parts[1], 10) - 1; day = parseInt(parts[2], 10);
				} else {
					m = parseInt(parts[0], 10) - 1; day = parseInt(parts[1], 10); y = parseInt(parts[2], 10);
				}
				var tp = (t || '00:00').split(':');
				return new Date(y, m, day, parseInt(tp[0], 10) || 0, parseInt(tp[1], 10) || 0, 0);
			}

			function offsetTriggerLabel(num) {
				var t = (window.WEBINARIGNITION && window.WEBINARIGNITION.translations) || {};
				var val = parseInt($('#email_notiff_offset_value_' + num).val(), 10) || 0;
				var unit = $('#email_notiff_offset_unit_' + num).val() || 'hour';
				var dir = $('#email_notiff_offset_dir_' + num).val() || 'before';
				if (dir === 'at' || val === 0) {
					return t.at_live_start || 'at live start';
				}
				var unitWord = unit === 'day' ? (val === 1 ? (t.day_singular || 'day') : (t.day_plural || 'days')) : (unit === 'min' ? (val === 1 ? (t.minute_singular || 'minute') : (t.minute_plural || 'minutes')) : (val === 1 ? (t.hour_singular || 'hour') : (t.hour_plural || 'hours')));
				var dirWord = dir === 'before' ? (t.before || 'before') : (t.after || 'after');
				return wiMailNotifFormat(t.offset_value_from_live || '%1$d %2$s %3$s live', [String(val), unitWord, dirWord]);
			}

			function updateAccordionTitle(num) {
				var t = (window.WEBINARIGNITION && window.WEBINARIGNITION.translations) || {};
				num = String(num);
				var $h = $('.editableSectionHeading[editSection="we_edit_email_signup_' + num + '"] .wi-heading');
				if (!$h.length) {
					return;
				}
				var mode = $('#email_notiff_schedule_mode_' + num).val() || 'offset';
				var suffix;
				if (mode === 'manual') {
					var live = parseLiveStart();
					var sendManual = parseManualSendTime(num);
					if (live && sendManual && !isNaN(sendManual.getTime())) {
						suffix = deltaToRelativeLiveLabel(live.getTime() - sendManual.getTime());
					} else {
						suffix = t.custom_date_time || 'custom date and time';
					}
				} else {
					suffix = offsetTriggerLabel(num);
				}
				$h.text(wiMailNotifFormat(t.reminder_title_format || 'Reminder #%1$d: %2$s', [num, suffix]));
			}

			function updatePreview(num) {
				var $prev = $('[data-wi-slot-preview="' + num + '"] .wi-mail-notif-send-preview-value');
				if (!$prev.length) {
					return;
				}
				var mode = $('#email_notiff_schedule_mode_' + num).val() || 'offset';
				if (mode === 'manual') {
					var d = $('#email_notiff_date_' + num).val() || $('#email_notiff_date_' + num + '_submit').val() || '';
					var t = $('#email_notiff_time_' + num).val() || $('#email_notiff_time_' + num + '_submit').val() || '';
					$prev.text(d && t ? (d + ' ' + t) : '—');
					return;
				}
				var live = parseLiveStart();
				if (!live) {
					$prev.text('—');
					return;
				}
				var send = new Date(live.getTime() + offsetMs(num));
				// A060-P1: display send time in webinar TZ (IANA), not browser-local hours.
				var ianaStr = $cfg.attr('data-live-tz') || '';
				if (ianaStr && typeof Intl !== 'undefined' && Intl.DateTimeFormat) {
					try {
						var fmtParts = new Intl.DateTimeFormat('en-CA', {
							timeZone: ianaStr, year: 'numeric', month: '2-digit',
							day: '2-digit', hour: '2-digit', minute: '2-digit', hour12: false
						}).formatToParts(send);
						var pmap = {};
						fmtParts.forEach(function (p) { pmap[p.type] = p.value; });
						$prev.text(
							(pmap.month || '00') + '-' + (pmap.day || '00') + '-' + (pmap.year || '0000') +
							' ' + (pmap.hour || '00').replace('24', '00') + ':' + (pmap.minute || '00')
						);
						return;
					} catch (e) { /* fall through to legacy display */ }
				}
				$prev.text(
					pad2(send.getMonth() + 1) + '-' + pad2(send.getDate()) + '-' + send.getFullYear() +
					' ' + pad2(send.getHours()) + ':' + pad2(send.getMinutes())
				);
			}

			$('.wi-mail-notif-schedule-mode, .wi-mail-notif-offset-block').each(function () {
				applyMode($(this));
			});

			$(document).on('click', '.wi-mail-notif-schedule-mode .optionSelector', function () {
				var id = $(this).data('id') || '';
				var m = id.match(/email_notiff_schedule_mode_(\d)/);
				if (m) {
					setTimeout(function () { applyMode($('.wi-mail-notif-schedule-mode[data-wi-slot="' + m[1] + '"]')); updatePreview(m[1]); updateAccordionTitle(m[1]); }, 50);
				}
			});

			$(document).on('change input', '[id^="email_notiff_offset_value_"], [id^="email_notiff_offset_unit_"], [id^="email_notiff_offset_dir_"], [id^="email_notiff_date_"], [id^="email_notiff_time_"]', function () {
				var id = this.id || '';
				var m = id.match(/_(\d)$/);
				if (m) {
					updatePreview(m[1]);
					updateAccordionTitle(m[1]);
				}
			});

			$(document).on('change', '#webinar_date, #webinar_start_time', function () {
				for (var n = 1; n <= 5; n++) {
					updatePreview(String(n));
					updateAccordionTitle(String(n));
				}
			});

			for (var i = 1; i <= 5; i++) {
				updatePreview(String(i));
				updateAccordionTitle(String(i));
			}
			window.wiMailNotifTab8Refresh = function () {
				$('.wi-mail-notif-schedule-mode, .wi-mail-notif-offset-block').each(function () {
					applyMode($(this));
				});
				for (var n = 1; n <= 5; n++) {
					updatePreview(String(n));
					updateAccordionTitle(String(n));
				}
			};
		}());

		// P9: Create flow — type cards sync with #cloneapp
		(function wiInitCreateTypeCards() {
			var $cards = $('#wi-create-type-cards .wi-create-type-card');
			var $select = $('#cloneapp');
			var $otherBtns = $('.wi-create-other-btn');
			var $dupSelect = $('#wi-create-clone-duplicate');
			if (!$select.length) {
				return;
			}
			var primaryTypes = ['ailive', 'aievergreen', 'new', 'auto'];
			var STORE_TYPE = 'wi_create_wizard_type';
			function wiSaveType(val) {
				try {
					if (window.sessionStorage) {
						sessionStorage.setItem(STORE_TYPE, String(val || ''));
					}
				} catch (e) { /* storage unavailable — nothing to persist */ }
			}
			function wiRestoreType() {
				var saved = '';
				try {
					if (window.sessionStorage) {
						saved = sessionStorage.getItem(STORE_TYPE) || '';
					}
				} catch (e) { /* ignore */ }
				return saved;
			}
			function wiSyncCreateCards(val) {
				if ($cards.length) {
					$cards.removeClass('is-selected');
					if (primaryTypes.indexOf(val) !== -1) {
						$cards.filter('[data-wi-create-type="' + val + '"]').addClass('is-selected');
					}
				}
				$otherBtns.removeClass('is-selected');
				if (val === 'import') {
					$otherBtns.filter('[data-wi-create-type="import"]').addClass('is-selected');
					if ($dupSelect.length) {
						$dupSelect.val('');
					}
				} else if (val && !isNaN(parseInt(val, 10))) {
					if ($dupSelect.length) {
						$dupSelect.val(val);
					}
				} else if (primaryTypes.indexOf(val) !== -1) {
					if ($dupSelect.length) {
						$dupSelect.val('');
					}
				}
			}
			$cards.on('click', function () {
				var val = $(this).data('wi-create-type');
				if (!val) {
					return;
				}
				$select.val(val).trigger('change');
				wiSyncCreateCards(val);
				wiSaveType(val);
			});
			$otherBtns.on('click', function () {
				var val = $(this).data('wi-create-type');
				if (!val) {
					return;
				}
				$select.val(val).trigger('change');
				wiSyncCreateCards(val);
				wiSaveType(val);
			});
			if ($dupSelect.length) {
				$dupSelect.on('change', function () {
					var val = $(this).val();
					if (!val) {
						return;
					}
					wiApplyDuplicateTitleFromSelect($dupSelect);
					$select.val(val).trigger('change');
					wiSyncCreateCards(val);
					wiSaveType(val);
				});
			}
			// Restore the previously chosen webinar type (sessionStorage) so coming back
			// from Appearance → Customize keeps the selection instead of resetting to default.
			var restoredType = wiRestoreType();
			if (restoredType && $select.find('option[value="' + restoredType + '"]').length) {
				$select.val(restoredType);
			}
			wiSyncCreateCards($select.val());
			$select.on('change', function () {
				wiSyncCreateCards($(this).val());
				wiSaveType($(this).val());
			});
		}());

		// Advanced "Other ways to create" submit (import / duplicate) — reuse the same
		// create handler as the main button so import code and clone id are honored.
		(function wiInitCreateOtherSubmit() {
			var $submit = $('.wi-create-other-submit');
			if (!$submit.length) {
				return;
			}
			$submit.on('click', function () {
				var $main = $('#createnewapp');
				if ($main.length) {
					$main.trigger('click');
				}
			});
		}());

		// #A1092: unified mode picker = compare columns (no separate top cards)
		// #A1073f: persist the chosen mode ("3 Wege") in sessionStorage so coming back from
		// Appearance → Customize (or a reload) keeps the selection instead of resetting.
		(function wiInitCreateModeCards() {
			var $modeInput = $('#wi_create_output_mode');
			var $modeCards = $('#wi-create-mode-compare .wi-create-mode-card[data-wi-create-mode]');
			if (!$modeInput.length || !$modeCards.length) {
				return;
			}
			var STORE_MODE = 'wi_create_wizard_mode';
			function wiSaveMode(mode) {
				try {
					if (window.sessionStorage) {
						sessionStorage.setItem(STORE_MODE, String(mode || ''));
					}
				} catch (e) { /* storage unavailable — nothing to persist */ }
			}
			function wiRestoreMode() {
				var saved = '';
				try {
					if (window.sessionStorage) {
						saved = sessionStorage.getItem(STORE_MODE) || '';
					}
				} catch (e) { /* ignore */ }
				return saved;
			}
			function wiSelectMode(mode) {
				if (!mode) {
					return;
				}
				if (!$modeCards.filter('[data-wi-create-mode="' + mode + '"]').length) {
					return;
				}
				$modeCards.removeClass('is-selected is-active').attr('aria-pressed', 'false');
				$modeCards.filter('[data-wi-create-mode="' + mode + '"]').addClass('is-selected is-active').attr('aria-pressed', 'true');
				$modeInput.val(mode);
				wiSaveMode(mode);
			}
			$modeCards.on('click', function () {
				wiSelectMode($(this).data('wi-create-mode'));
			});
			// Restore a previously chosen mode if it is still one of the available cards.
			var restoredMode = wiRestoreMode();
			if (restoredMode && $modeCards.filter('[data-wi-create-mode="' + restoredMode + '"]').length) {
				wiSelectMode(restoredMode);
			} else {
				wiSelectMode($modeCards.filter('.is-selected').data('wi-create-mode') || $modeInput.val());
			}
		}());

		// A1083: Create flow — "I already have a registration page" picker (page builder mode)
		(function wiInitCreateExistingPage() {
			var $wrap = $('#wi-create-existing-page');
			if (!$wrap.length) {
				return;
			}
			var $toggle = $('#wi-create-existing-page-toggle');
			var $search = $('#wi-create-existing-page-search');
			var $query = $('#wi-create-existing-page-query');
			var $select = $('#wi-create-existing-page-select');
			var $pageId = $('#wi_create_existing_page_id');
			var $modeInput = $('#wi_create_output_mode');
			var searchTimer = null;

			function wiSyncExistingPageVisibility() {
				var isBuilder = $modeInput.val() === 'wi_mode_page_builder';
				$wrap.toggle(isBuilder);
				if (!isBuilder) {
					$pageId.val('');
				} else if ($toggle.is(':checked')) {
					$pageId.val($select.val() || '');
				}
			}

			function wiRenderExistingPages(items) {
				$select.empty();
				$.each(items || [], function (i, item) {
					$select.append($('<option></option>').val(item.id).text(item.label || item.title));
				});
				$pageId.val('');
			}

			function wiSearchExistingPages(q) {
				if (typeof ajaxurl === 'undefined' || !ajaxurl) {
					return;
				}
				$.post(ajaxurl, {
					action: 'wi_create_search_pages',
					security: $wrap.data('nonce'),
					q: q || ''
				}, function (response) {
					if (response && response.success && response.data) {
						wiRenderExistingPages(response.data.items);
					}
				});
			}

			$toggle.on('change', function () {
				var on = $(this).is(':checked');
				$search.toggle(on);
				if (on) {
					wiSearchExistingPages($query.val());
				} else {
					$pageId.val('');
				}
			});
			$query.on('input', function () {
				var q = $(this).val();
				clearTimeout(searchTimer);
				searchTimer = setTimeout(function () {
					wiSearchExistingPages(q);
				}, 300);
			});
			$select.on('change', function () {
				$pageId.val($(this).val() || '');
			});
			$('#wi-create-mode-compare .wi-create-mode-card[data-wi-create-mode]').on('click', wiSyncExistingPageVisibility);
			wiSyncExistingPageVisibility();
		}());

		// #A1093/#A1096/#A1215: Admin timezone search — jQuery UI Autocomplete (bundled with
		// WordPress core, no extra download). Prior version filtered <option> via prop('hidden'),
		// which Safari does not honour on <option> elements: everything stayed visible but
		// disabled, so nothing was selectable. The <select> stays in the DOM as the value holder
		// so the field keeps working if JavaScript is off.
		(function wiInitAdminTimezoneSearch() {
			function wiNormalizeSearchText(value) {
				return String(value || '')
					.toLowerCase()
					.normalize('NFD')
					.replace(/[\u0300-\u036f]/g, '')
					.replace(/[\s\-_\.]+/g, '');
			}
			function wiTzSelectedLabel($sel) {
				var $opt = $sel.find('option:selected').first();
				if (!$opt.length || !$opt.val()) {
					return '';
				}
				return $.trim(String($opt.text() || $opt.val() || ''));
			}
			function wiTzSource($sel) {
				var items = [];
				$sel.find('option').each(function () {
					var $opt = $(this);
					var val = String($opt.val() || '');
					if (!val) {
						return;
					}
					var label = $.trim(String($opt.text() || val));
					var group = $opt.closest('optgroup').attr('label') || '';
					items.push({
						label: label,
						value: val,
						group: group,
						search: wiNormalizeSearchText(label + ' ' + group + ' ' + val)
					});
				});
				return items;
			}
			function wiEnsureTzSearch($sel) {
				if (!$sel || !$sel.length || $sel.data('wiAdminTzSearch') || typeof $.fn.autocomplete !== 'function') {
					return;
				}
				var sid = $sel.attr('id') || ('wi-tz-' + String(Math.random()).slice(2, 8));
				var $wrap = $('<div class="wi-admin-tz-search-wrap"></div>');
				var $input = $('<input type="text" class="inputField inputFieldDash elem wi-admin-tz-search" autocomplete="off" />');
				$input.attr('id', 'wi-admin-tz-search-' + sid);
				$input.attr('aria-label', 'Search timezone');
				$input.attr('placeholder', 'Search timezone…');
				$input.val(wiTzSelectedLabel($sel));
				$wrap.append($input);
				$sel.before($wrap);
				$sel.addClass('wi-admin-tz-select');
				$sel.attr('aria-hidden', 'true').attr('tabindex', '-1');
				$sel.data('wiAdminTzSearch', $input);

				var source = wiTzSource($sel);

				$input.autocomplete({
					minLength: 0,
					autoFocus: true,
					delay: 0,
					classes: {
						'ui-autocomplete': 'wi-admin-tz-autocomplete'
					},
					source: function (request, response) {
						var needle = wiNormalizeSearchText(request.term);
						var matches = needle
							? source.filter(function (item) {
								return item.search.indexOf(needle) !== -1;
							})
							: source;
						response(matches.slice(0, 60).map(function (item) {
							return {
								label: item.group ? (item.label + ' (' + item.group + ')') : item.label,
								value: item.label,
								wiValue: item.value
							};
						}));
					},
					select: function (event, ui) {
						event.preventDefault();
						$input.val(ui.item.label);
						if (String($sel.val() || '') !== ui.item.wiValue) {
							$sel.val(ui.item.wiValue).trigger('change');
						}
						return false;
					},
					change: function (event, ui) {
						if (!ui.item) {
							$input.val(wiTzSelectedLabel($sel));
						}
					}
				});
				$input.on('focus', function () {
					this.select();
					$input.autocomplete('search', $input.val());
				});
				$sel.on('change', function () {
					$input.val(wiTzSelectedLabel($sel));
				});
			}
			function wiBootAdminTzSearch() {
				$('#webinar_timezone, select.wi_webinar_timezone, select.wi_webinar_timezone_create, select.timezoneSelect, #auto_timezone_custom, #auto_timezone_fixed, #auto_timezone_delayed').each(function () {
					wiEnsureTzSearch($(this));
				});
			}
			wiBootAdminTzSearch();
			$(document).on('click', '.wi-tab, .nav-tab, .wiEarlyShowTab, a[href*="tab"]', function () {
				window.setTimeout(wiBootAdminTzSearch, 200);
			});
			window.setTimeout(wiBootAdminTzSearch, 800);
		}());

		// #A1095 B: Create color box — vertical before/after + logo pack.
		(function wiInitCreateColorBox() {
			var $box = $('#wi-create-color-box');
			if (!$box.length) {
				return;
			}
			var $packs = $('#wi-create-color-box-packs');
			var $hint = $('#wi-create-color-box-hint');
			var $after = $('#wi-create-color-box-after');
			var $afterScene = $after.find('.wi-create-color-box__scene');
			var $range = $('#wi-create-color-box-range');
			var $line = $('#wi-create-color-box-line');
			var $apply = $('#wi-create-color-box-apply');
			var $status = $('#wi-create-color-box-status');
			var $select = $('#wi-create-existing-page-select');
			var $picker = $('#wi-create-existing-page');
			var basePacks = [];
			try {
				var raw = $('#wi-create-color-box-base-packs').text();
				basePacks = raw ? JSON.parse(raw) : [];
			} catch (e) {
				basePacks = [];
			}
			var lastPageId = 0;
			var colorNonce = $picker.data('color-nonce') || $box.data('nonce');
			var brandTried = { logo: false, icon: false };
			var $pagePlaceholder = $('#wi-create-color-box-placeholder');
			// #A1073b: sessionStorage — remember the chosen color pack across visits so
			// returning from Appearance → Customize keeps the pick (no reload, no server save).
			var STORE_PACKS = 'wi_create_wizard_packs';
			var STORE_PACK_IDX = 'wi_create_wizard_pack_idx';
			function wiSaveColorState() {
				try {
					if (!window.sessionStorage) {
						return;
					}
					sessionStorage.setItem(STORE_PACKS, JSON.stringify(basePacks));
					var $r = selectedPack();
					sessionStorage.setItem(STORE_PACK_IDX, String($r.length ? $r.val() : ''));
				} catch (e) { /* storage unavailable */ }
			}
			function wiRestoreColorState() {
				var packs = [];
				var idx = '';
				try {
					if (!window.sessionStorage) {
						return { packs: [], idx: '' };
					}
					var raw = sessionStorage.getItem(STORE_PACKS);
					packs = raw ? JSON.parse(raw) : [];
					idx = sessionStorage.getItem(STORE_PACK_IDX) || '';
				} catch (e) { /* ignore */ }
				return { packs: packs, idx: idx };
			}

			function openExistingPagePicker() {
				var $toggle = $('#wi-create-existing-page-toggle');
				var $wrap = $('#wi-create-existing-page');
				if ($wrap.length && $wrap.is(':hidden')) {
					$wrap.show();
				}
				if ($toggle.length && !$toggle.is(':checked')) {
					$toggle.prop('checked', true).trigger('change');
				}
				var $q = $('#wi-create-existing-page-query');
				if ($q.length) {
					$q.trigger('focus');
				}
			}
			function setPlaceholderState(state) {
				if (!$pagePlaceholder.length) {
					return;
				}
				$pagePlaceholder.removeClass('is-loading is-hidden');
				if (state === 'hidden') {
					$pagePlaceholder.addClass('is-hidden');
				} else if (state === 'loading') {
					$pagePlaceholder.addClass('is-loading');
				}
			}
			function showPagePlaceholder(hintText) {
				setPlaceholderState('empty');
				if (hintText) {
					$hint.text(hintText);
				} else if ($box.data('placeholder-hint')) {
					$hint.text($box.data('placeholder-hint'));
				} else if ($box.data('default-hint')) {
					$hint.text($box.data('default-hint'));
				}
			}

			function selectedPack() {
				return $box.find('input[name="wi_create_color_pack"]:checked').first();
			}
			function paintScene($scene, pack) {
				if (!$scene.length || !pack) {
					return;
				}
				var tx = pack.text || '#1d2327';
				$scene.css({
					'--wi-cc-bg': pack.background || '#ffffff',
					'--wi-cc-tx': tx,
					'--wi-cc-hd': pack.heading || tx,
					'--wi-cc-bf': pack.button_fill || '#2271b1',
					'--wi-cc-bt': pack.button_text || '#ffffff'
				});
			}
			var revealAnim = null;
			function setReveal(pct) {
				pct = Math.max(0, Math.min(100, parseInt(pct, 10) || 0));
				$after.css('clip-path', 'inset(' + pct + '% 0 0 0)');
				$line.css('top', pct + '%');
				$range.val(pct).attr('aria-valuenow', pct);
			}
			function animateReveal(toPct, ms) {
				var target = Math.max(0, Math.min(100, parseInt(toPct, 10) || 0));
				var from = parseInt($range.val(), 10);
				if (isNaN(from)) {
					from = 72;
				}
				if (revealAnim && window.cancelAnimationFrame) {
					window.cancelAnimationFrame(revealAnim);
					revealAnim = null;
				}
				var dur = Math.max(120, parseInt(ms, 10) || 380);
				var start = (window.performance && performance.now) ? performance.now() : Date.now();
				function tick(now) {
					var t = Math.min(1, ((now || Date.now()) - start) / dur);
					var eased = t < 0.5 ? 2 * t * t : 1 - Math.pow(-2 * t + 2, 2) / 2;
					setReveal(Math.round(from + (target - from) * eased));
					if (t < 1) {
						revealAnim = window.requestAnimationFrame ? requestAnimationFrame(tick) : null;
						if (!revealAnim) {
							setReveal(target);
						}
					} else {
						revealAnim = null;
					}
				}
				if (window.requestAnimationFrame) {
					revealAnim = requestAnimationFrame(tick);
				} else {
					setReveal(target);
				}
			}
			function syncPreview() {
				var $r = selectedPack();
				if (!$r.length) {
					return;
				}
				paintScene($afterScene, {
					background: $r.data('background'),
					text: $r.data('text'),
					heading: $r.data('heading') || $r.data('text'),
					button_fill: $r.data('button-fill'),
					button_text: $r.data('button-text')
				});
			}
			function swatchBtn(hex, slot, title) {
				return $('<button type="button" class="wi-create-color-box__swatch-btn"></button>')
					.attr('data-slot', slot)
					.attr('title', title || '')
					.attr('aria-label', title || '')
					.css('background', hex || '#ffffff');
			}
			var activeSlot = '';
			var $slotStatus = $('#wi-create-color-box-slot-status');
			function slotTitle(slot) {
				if (slot === 'background') {
					return $box.data('slot-background') || '1. Background';
				}
				if (slot === 'text') {
					return $box.data('slot-text') || '2. Text';
				}
				return $box.data('slot-button') || '3. Button';
			}
			function swatchIsReadonly($btn) {
				return $btn.closest('.wi-create-color-box__pack').hasClass('is-readonly');
			}
			function updateSlotStatus() {
				if (!activeSlot) {
					if ($slotStatus.length) {
						$slotStatus.text($box.data('slot-none') || '');
					}
					$packs.find('.wi-create-color-box__swatch-btn').removeClass('is-active');
					return;
				}
				var tpl = $box.data('slot-editing') || 'Editing: %s';
				if ($slotStatus.length) {
					$slotStatus.text(String(tpl).replace('%s', slotTitle(activeSlot)));
				}
				$packs.find('.wi-create-color-box__swatch-btn').removeClass('is-active');
				selectedPack().closest('.wi-create-color-box__pack')
					.find('.wi-create-color-box__swatch-btn[data-slot="' + activeSlot + '"]')
					.addClass('is-active');
			}
			function renderPacks(packs, hintText, keepIndex) {
				packs = packs || [];
				var prefer = (keepIndex !== undefined && keepIndex !== null) ? parseInt(keepIndex, 10) : 0;
				if (isNaN(prefer) || prefer < 0 || prefer >= packs.length) {
					prefer = 0;
				}
				var $keptPlaceholder = $packs.find('#wi-create-color-box-placeholder').detach();
				$packs.empty();
				if ($keptPlaceholder.length) {
					$packs.append($keptPlaceholder);
					$pagePlaceholder = $keptPlaceholder;
				} else if ($pagePlaceholder.length) {
					$packs.prepend($pagePlaceholder);
				}
				$.each(packs, function (i, pack) {
					var readonly = (pack.source === 'site');
					var $label = $('<label class="wi-create-color-box__pack"></label>');
					if (readonly) {
						$label.addClass('is-readonly');
					}
					$('<input type="radio" name="wi_create_color_pack">')
						.val(i)
						.prop('checked', i === prefer)
						.attr('data-source', pack.source || '')
						.attr('data-background', pack.background)
						.attr('data-text', pack.text)
						.attr('data-heading', pack.heading || pack.text || '')
						.attr('data-button-fill', pack.button_fill)
						.attr('data-button-text', pack.button_text)
						.appendTo($label);
					$('<span class="wi-create-color-box__strip"></span>')
						.append(
							swatchBtn(pack.background, 'background', slotTitle('background')),
							swatchBtn(pack.text, 'text', slotTitle('text')),
							swatchBtn(pack.button_fill, 'button_fill', slotTitle('button_fill'))
						)
						.appendTo($label);
					if (readonly) {
						$label.find('.wi-create-color-box__swatch-btn')
							.addClass('is-readonly')
							.prop('disabled', true)
							.attr('aria-label', ($box.data('slot-locked') || 'Locked'));
					}
					var $packLabel = $('<span class="wi-create-color-box__pack-label"></span>');
					if ((pack.source === 'logo' || pack.source === 'icon') && pack.thumb) {
						$('<img class="wi-create-color-box__logo-thumb" alt="" />')
							.attr('src', pack.thumb)
							.appendTo($packLabel);
					}
					$packLabel.append(document.createTextNode(pack.label || ''));
					$packLabel.appendTo($label);
					$packs.append($label);
				});
				if (hintText) {
					$hint.text(hintText);
				}
				$status.text('');
				syncPreview();
				updateSlotStatus();
			}
			function mergePagePacks(pagePacks) {
				var out = [];
				var seen = {};
				$.each(pagePacks || [], function (i, pack) {
					var key = String(pack.button_fill || '').toLowerCase() + '|' + String(pack.text || '').toLowerCase();
					if (seen[key]) {
						return;
					}
					seen[key] = 1;
					out.push(pack);
				});
				$.each(basePacks, function (i, pack) {
					var key = String(pack.button_fill || '').toLowerCase() + '|' + String(pack.text || '').toLowerCase();
					if (seen[key]) {
						return;
					}
					seen[key] = 1;
					out.push(pack);
				});
				return out;
			}
			function loadForPage(pageId) {
				pageId = parseInt(pageId, 10) || 0;
				if (pageId === lastPageId) {
					return;
				}
				lastPageId = pageId;
				if (!pageId || typeof ajaxurl === 'undefined' || !ajaxurl) {
					renderPacks(basePacks, $box.data('default-hint') || '');
					showPagePlaceholder($box.data('default-hint') || '');
					return;
				}
				setPlaceholderState('loading');
				if ($slotStatus.length) {
					$slotStatus.text($box.data('looking-label') || 'Looking for colors on your page…');
				}
				$.post(ajaxurl, {
					action: 'wi_builder_page_colors',
					nonce: colorNonce,
					post_id: pageId
				}).done(function (response) {
					var pagePacks = (response && response.success && response.data && response.data.packs) ? response.data.packs : [];
					var msg = (response && response.data && response.data.message) ? response.data.message : '';
					if (pagePacks.length) {
						setPlaceholderState('hidden');
						renderPacks(mergePagePacks(pagePacks), $box.data('page-hint') || '');
					} else {
						renderPacks(basePacks, msg || $box.data('empty-label') || $box.data('default-hint') || '');
						showPagePlaceholder(msg || $box.data('empty-label') || '');
					}
				}).fail(function () {
					renderPacks(basePacks, $box.data('default-hint') || '');
					showPagePlaceholder($box.data('default-hint') || '');
				});
			}
			function rgbToHex(r, g, b) {
				function h(n) {
					var s = Math.max(0, Math.min(255, n | 0)).toString(16);
					return s.length === 1 ? '0' + s : s;
				}
				return '#' + h(r) + h(g) + h(b);
			}
			function contrastText(hex) {
				var m = /^#?([a-f\d]{2})([a-f\d]{2})([a-f\d]{2})$/i.exec(hex || '');
				if (!m) {
					return '#ffffff';
				}
				var r = parseInt(m[1], 16);
				var g = parseInt(m[2], 16);
				var b = parseInt(m[3], 16);
				var y = (0.299 * r + 0.587 * g + 0.114 * b) / 255;
				return y > 0.55 ? '#1d2327' : '#ffffff';
			}
			function extractLogoPack(url, source, label, done) {
				if (!url || !window.HTMLCanvasElement) {
					done(null);
					return;
				}
				var img = new Image();
				img.crossOrigin = 'anonymous';
				img.onload = function () {
					try {
						var canvas = document.createElement('canvas');
						var size = 64;
						canvas.width = size;
						canvas.height = size;
						var ctx = canvas.getContext('2d');
						if (!ctx) {
							done(null);
							return;
						}
						ctx.drawImage(img, 0, 0, size, size);
						var data = ctx.getImageData(0, 0, size, size).data;
						function collectBuckets(minSat) {
							var buckets = {};
							var i;
							for (i = 0; i < data.length; i += 8) {
								var a = data[i + 3];
								if (a < 200) {
									continue;
								}
								var r = data[i];
								var g = data[i + 1];
								var b = data[i + 2];
								var max = Math.max(r, g, b);
								var min = Math.min(r, g, b);
								var sat = max - min;
								// Skip near-white / near-black; keep soft brand greys/yellows above minSat.
								if (max > 245 && sat < 18) {
									continue;
								}
								if (max < 28 && sat < 18) {
									continue;
								}
								if (sat < minSat) {
									continue;
								}
								var key = (r >> 4) + ',' + (g >> 4) + ',' + (b >> 4);
								if (!buckets[key]) {
									buckets[key] = { n: 0, r: 0, g: 0, b: 0, sat: 0 };
								}
								buckets[key].n += 1;
								buckets[key].r += r;
								buckets[key].g += g;
								buckets[key].b += b;
								buckets[key].sat += sat;
							}
							return Object.keys(buckets).map(function (k) {
								var bucket = buckets[k];
								var avgSat = bucket.n ? bucket.sat / bucket.n : 0;
								bucket.score = bucket.n * (1 + avgSat / 28);
								return bucket;
							}).sort(function (a, b) {
								return b.score - a.score;
							});
						}
						// Prefer vivid hues; fall back for grey logos with a soft accent.
						var sorted = collectBuckets(18);
						if (!sorted.length) {
							sorted = collectBuckets(8);
						}
						if (!sorted.length) {
							sorted = collectBuckets(0);
						}
						if (!sorted.length) {
							done(null);
							return;
						}
						var top = sorted[0];
						var avgSat = top.n ? top.sat / top.n : 0;
						// Grey-only logos (no real brand hue) → no fake “logo color” kit.
						if (avgSat < 12) {
							done(null);
							return;
						}
						var fill = rgbToHex(Math.round(top.r / top.n), Math.round(top.g / top.n), Math.round(top.b / top.n));
						done({
							source: source || 'logo',
							label: label || ($box.data((source === 'icon' ? 'icon' : 'logo') + '-label') || 'From your logo'),
							thumb: url,
							background: '#ffffff',
							text: '#1d2327',
							heading: '#1d2327',
							button_fill: fill,
							button_text: contrastText(fill)
						});
					} catch (err) {
						done(null);
					}
				};
				img.onerror = function () {
					done(null);
				};
				img.src = url;
			}
			function maybeAddBrandPack(source) {
				source = (source === 'icon') ? 'icon' : 'logo';
				if (brandTried[source]) {
					return;
				}
				brandTried[source] = true;
				var sourceUrl = $box.data(source === 'icon' ? 'icon-url' : 'logo-url') || '';
				if (!sourceUrl) {
					return;
				}
				var label = $box.data(source === 'icon' ? 'icon-label' : 'logo-label');
				var onPack = function (pack) {
					if (!pack || !pack.button_fill) {
						if ($status.length && $box.data(source === 'icon' ? 'icon-missing' : 'logo-flat') && !$status.text()) {
							$status.addClass('wi-create-color-box__status--note').text($box.data(source === 'icon' ? 'icon-missing' : 'logo-flat'));
						}
						return;
					}
					var packIdx = -1;
					$.each(basePacks, function (i, p) {
						if ((p && p.source) === source) {
							packIdx = i;
						}
					});
					if (packIdx >= 0) {
						basePacks[packIdx] = pack;
					} else {
						basePacks.push(pack);
					}
					var checked = selectedPack().val();
					renderPacks(basePacks, $hint.text() || $box.data('default-hint') || '', checked);
					wiSaveColorState();
				};
				// Prefer the server-side sampler (CORS-safe). It resolves the brand image
				// from the attachment on the server, so it also works when the logo/favicon
				// is served cross-origin and a Canvas read would be tainted (#A1073d).
				if (typeof ajaxurl !== 'undefined' && ajaxurl) {
					$.post(ajaxurl, {
						action: 'wi_brand_color',
						nonce: $box.data('nonce') || '',
						kind: source
					}).done(function (response) {
						if (response && response.success && response.data && response.data.pack) {
							onPack(response.data.pack);
						} else {
							extractLogoPack(sourceUrl, source, label, onPack);
						}
					}).fail(function () {
						extractLogoPack(sourceUrl, source, label, onPack);
					});
					return;
				}
				extractLogoPack(sourceUrl, source, label, onPack);
			}

			// #A1077/#A1097: Eyedropper + per-slot Brand packs (flat wi_fse_confirmed_colors).
			function normalizeHex(raw) {
				var s = String(raw || '').trim();
				if (!s) {
					return '';
				}
				if (s.charAt(0) !== '#') {
					s = '#' + s;
				}
				if (/^#[0-9a-fA-F]{3}$/.test(s)) {
					s = '#' + s.charAt(1) + s.charAt(1) + s.charAt(2) + s.charAt(2) + s.charAt(3) + s.charAt(3);
				}
				return /^#[0-9a-fA-F]{6}$/.test(s) ? s.toLowerCase() : '';
			}
			function brandLabel(n) {
				var tpl = $box.data('brand-label') || 'My color %d';
				return String(tpl).replace('%d', String(n));
			}
			function packSlotHex(pack, slot) {
				if (!pack) {
					return '';
				}
				if (slot === 'background') {
					return normalizeHex(pack.background) || '#ffffff';
				}
				if (slot === 'text') {
					return normalizeHex(pack.text) || '#1d2327';
				}
				return normalizeHex(pack.button_fill) || '#2271b1';
			}
			function setPackSlot(pack, slot, hex) {
				hex = normalizeHex(hex);
				if (!pack || !hex) {
					return pack;
				}
				if (slot === 'background') {
					pack.background = hex;
				} else if (slot === 'text') {
					pack.text = hex;
					pack.heading = hex;
				} else {
					pack.button_fill = hex;
					pack.button_text = contrastText(hex);
				}
				return pack;
			}
			function swapPackSlots(idx, slotA, slotB) {
				if (idx < 0 || !basePacks[idx] || slotA === slotB) {
					return -1;
				}
				var pack = $.extend({}, basePacks[idx]);
				var hexA = packSlotHex(pack, slotA);
				var hexB = packSlotHex(pack, slotB);
				setPackSlot(pack, slotA, hexB);
				setPackSlot(pack, slotB, hexA);
				basePacks[idx] = pack;
				activeSlot = slotB;
				renderPacks(basePacks, $hint.text() || $box.data('default-hint') || '', idx);
				$('#wi-create-color-box-hex').val(packSlotHex(pack, activeSlot));
				if ($status.length && $box.data('swap-hint')) {
					$status.text($box.data('swap-hint'));
				}
				return idx;
			}
			function applyHexToPackIndex(idx, hex, slot) {
				hex = normalizeHex(hex);
				if (!hex || idx < 0 || !basePacks[idx]) {
					return -1;
				}
				slot = slot || activeSlot || 'button_fill';
				var pack = $.extend({}, basePacks[idx]);
				setPackSlot(pack, slot, hex);
				basePacks[idx] = pack;
				renderPacks(basePacks, $hint.text() || $box.data('default-hint') || '', idx);
				$('#wi-create-color-box-hex').val(hex);
				return idx;
			}
			function upsertBrandPack(fillHex, slot) {
				var fill = normalizeHex(fillHex);
				if (!fill) {
					return -1;
				}
				slot = slot || activeSlot || 'button_fill';
				var pack = {
					source: 'brand',
					label: brandLabel(1),
					background: '#ffffff',
					text: '#1d2327',
					heading: '#1d2327',
					button_fill: '#2271b1',
					button_text: '#ffffff'
				};
				if (slot === 'background') {
					pack.background = fill;
				} else if (slot === 'text') {
					pack.text = fill;
					pack.heading = fill;
				} else {
					pack.button_fill = fill;
					pack.button_text = contrastText(fill);
				}
				var brandIdx = [];
				$.each(basePacks, function (i, p) {
					if ((p && p.source) === 'brand') {
						brandIdx.push(i);
					}
				});
				var target = -1;
				if (brandIdx.length < 3) {
					pack.label = brandLabel(brandIdx.length + 1);
					basePacks.push(pack);
					target = basePacks.length - 1;
				} else {
					target = brandIdx[brandIdx.length - 1];
					pack.label = brandLabel(3);
					var prev = basePacks[target] || {};
					pack.background = slot === 'background' ? fill : (prev.background || pack.background);
					pack.text = slot === 'text' ? fill : (prev.text || pack.text);
					pack.heading = slot === 'text' ? fill : (prev.heading || pack.text);
					pack.button_fill = slot === 'button_fill' ? fill : (prev.button_fill || pack.button_fill);
					pack.button_text = slot === 'button_fill' ? contrastText(fill) : (prev.button_text || contrastText(pack.button_fill));
					basePacks[target] = pack;
				}
				renderPacks(basePacks, $hint.text() || $box.data('default-hint') || '', target);
				$('#wi-create-color-box-hex').val(fill);
				return target;
			}
			function applyPickedHex(hex) {
				hex = normalizeHex(hex);
				if (!hex) {
					$status.text($box.data('eyedrop-fail') || '');
					return -1;
				}
				$status.text('');
				if (!activeSlot) {
					return upsertBrandPack(hex);
				}
				var $r = selectedPack();
				var idx = $r.length ? parseInt($r.val(), 10) : -1;
				if (!isNaN(idx) && idx >= 0 && basePacks[idx] && basePacks[idx].source !== 'site') {
					return applyHexToPackIndex(idx, hex, activeSlot);
				}
				return upsertBrandPack(hex, activeSlot);
			}
			function wiOpenScreenPicker() {
				if (!navigator.mediaDevices || !navigator.mediaDevices.getDisplayMedia) {
					return false;
				}
				var overlay = document.createElement('div');
				overlay.className = 'wi-create-color-box__overlay';
				var status = $box.data('eyedrop-pick') || 'Select which screen to pick colors from';
				overlay.innerHTML =
					'<div class="wi-create-color-box__overlay-inner">' +
						'<div class="wi-create-color-box__overlay-top">' +
							'<strong class="wi-create-color-box__overlay-title">' + status + '</strong>' +
							'<button type="button" class="button wi-create-color-box__overlay-close">&times; ' + ($box.data('eyedrop-cancel') || 'Cancel') + '</button>' +
						'</div>' +
						'<canvas class="wi-create-color-box__overlay-canvas"></canvas>' +
						'<div class="wi-create-color-box__overlay-mag" hidden><canvas class="wi-create-color-box__overlay-magcanvas" width="125" height="125"></canvas><div class="wi-create-color-box__overlay-readout"><span class="wi-create-color-box__overlay-swatch"></span><code class="wi-create-color-box__overlay-hex"></code></div></div>' +
						'<div class="wi-create-color-box__overlay-guide">' +
							($box.data('eyedrop-guide') || 'Click anywhere to pick that color. Esc or right-click to cancel.') +
						'</div>' +
					'</div>';
				document.body.appendChild(overlay);
				// Keep the overlay hidden while getDisplayMedia captures the frame. If it
				// were visible, the frozen screenshot would include the overlay's black bar
				// and heading. It is revealed only after the frame is frozen (in onFrame).
				overlay.hidden = true;
				var $overlay = $(overlay);
				var $canvas = $overlay.find('.wi-create-color-box__overlay-canvas')[0];
				var $mag = $overlay.find('.wi-create-color-box__overlay-mag');
				var $swatch = $overlay.find('.wi-create-color-box__overlay-swatch');
				var $hex = $overlay.find('.wi-create-color-box__overlay-hex');
				var $magCanvas = $overlay.find('.wi-create-color-box__overlay-magcanvas')[0];
				var $close = $overlay.find('.wi-create-color-box__overlay-close');
				var ctx = $canvas.getContext('2d');
				var stream = null;
				var video = document.createElement('video');
				var picked = false;
				var dispose = function () {
					if (stream) {
						stream.getTracks().forEach(function (t) { t.stop(); });
					}
					$overlay.remove();
					$(document).off('.wiCreateScreenPicker');
					$box.find('#wi-create-color-box-eyedrop').removeAttr('disabled');
					updateSlotStatus();
				};
				var onFrame = function () {
					$canvas.width = video.videoWidth || 1;
					$canvas.height = video.videoHeight || 1;
					ctx.drawImage(video, 0, 0, $canvas.width, $canvas.height);
					// Freeze the captured frame so the user can move the mouse over it.
					video.srcObject = null;
					stream.getTracks().forEach(function (t) { t.stop(); });
					stream = null;
					$canvas.style.width = '100%';
					$canvas.style.height = '100%';
					overlay.hidden = false;
				};
				// Colour picker Lupe (magnifier): draw a 5x zoomed view of the pixels around the
				// cursor as a round lens, mark the exact centre with a small target ring, and
				// return that centre pixel's colour. The zoomed view lets the user aim
				// precisely, so the read colour is always the one under the target — never
				// the dominant colour of the region.
				var MAG_RADIUS = 12; // 25x25 source pixels.
				var MAG_ZOOM = 5; // px per source pixel → 5x magnifier.
				var MAG_SIZE = (MAG_RADIUS * 2 + 1) * MAG_ZOOM; // 125px round lens.
				var magCtx = $magCanvas.getContext('2d');
				var magRgb = function (x, y) {
					var sx = Math.max(0, Math.min($canvas.width - 1, Math.round(x)));
					var sy = Math.max(0, Math.min($canvas.height - 1, Math.round(y)));
					var x0 = Math.max(0, Math.min($canvas.width - 1 - MAG_RADIUS * 2, sx - MAG_RADIUS));
					var y0 = Math.max(0, Math.min($canvas.height - 1 - MAG_RADIUS * 2, sy - MAG_RADIUS));
					var region = ctx.getImageData(x0, y0, MAG_RADIUS * 2 + 1, MAG_RADIUS * 2 + 1).data;
					var size = MAG_RADIUS * 2 + 1;
					$magCanvas.width = MAG_SIZE;
					$magCanvas.height = MAG_SIZE;
					magCtx.fillStyle = '#000';
					magCtx.fillRect(0, 0, MAG_SIZE, MAG_SIZE);
					// Clip to the round lens so the corners stay transparent/black.
					magCtx.save();
					magCtx.beginPath();
					magCtx.arc(MAG_SIZE / 2, MAG_SIZE / 2, MAG_SIZE / 2 - 1, 0, Math.PI * 2);
					magCtx.clip();
					var i;
					for (i = 0; i < region.length; i += 4) {
						var px = (i / 4) % size;
						var py = Math.floor((i / 4) / size);
						var a = region[i + 3];
						magCtx.fillStyle = a < 128
							? '#000'
							: 'rgb(' + region[i] + ',' + region[i + 1] + ',' + region[i + 2] + ')';
						magCtx.fillRect(px * MAG_ZOOM, py * MAG_ZOOM, MAG_ZOOM, MAG_ZOOM);
					}
					// Subtle pixel grid so the user can see the individual screen pixels.
					magCtx.strokeStyle = 'rgba(255,255,255,0.10)';
					magCtx.lineWidth = 1;
					var g;
					for (g = 1; g < size; g++) {
						magCtx.beginPath();
						magCtx.moveTo(g * MAG_ZOOM - 0.5, 0);
						magCtx.lineTo(g * MAG_ZOOM - 0.5, MAG_SIZE);
						magCtx.stroke();
						magCtx.beginPath();
						magCtx.moveTo(0, g * MAG_ZOOM - 0.5);
						magCtx.lineTo(MAG_SIZE, g * MAG_ZOOM - 0.5);
						magCtx.stroke();
					}
					magCtx.restore();
					// Small target ring at the centre instead of full-width crosshair lines.
					var mid = MAG_SIZE / 2;
					var cx = sx - x0;
					var cy = sy - y0;
					magCtx.strokeStyle = 'rgba(255,0,0,0.9)';
					magCtx.lineWidth = 2;
					magCtx.beginPath();
					magCtx.arc(mid, mid, MAG_ZOOM * 0.55, 0, Math.PI * 2);
					magCtx.stroke();
					// The exact centre source pixel colour.
					var c = (cy * size + cx) * 4;
					var cr = region[c];
					var cg = region[c + 1];
					var cb = region[c + 2];
					return '#' + [cr, cg, cb].map(function (v) {
						return ('0' + v.toString(16)).slice(-2);
					}).join('');
				};
				$canvas.addEventListener('click', function (ev) {
					if (picked) { return; }
					picked = true;
					var rect = $canvas.getBoundingClientRect();
					var scaleX = $canvas.width / rect.width;
					var scaleY = $canvas.height / rect.height;
					var x = Math.min($canvas.width - 1, Math.max(0, Math.round((ev.clientX - rect.left) * scaleX)));
					var y = Math.min($canvas.height - 1, Math.max(0, Math.round((ev.clientY - rect.top) * scaleY)));
					var hex = normalizeHex(magRgb(x, y));
					dispose();
					applyPickedHex(hex);
				});
				$canvas.addEventListener('mousemove', function (ev) {
					if (picked) { return; }
					var rect = $canvas.getBoundingClientRect();
					var scaleX = $canvas.width / rect.width;
					var scaleY = $canvas.height / rect.height;
					var x = Math.min($canvas.width - 1, Math.max(0, Math.round((ev.clientX - rect.left) * scaleX)));
					var y = Math.min($canvas.height - 1, Math.max(0, Math.round((ev.clientY - rect.top) * scaleY)));
					var hex = magRgb(x, y);
					$swatch.css('background', hex);
					$hex.text(hex);
					var mw = $mag.outerWidth();
					var mh = $mag.outerHeight();
					var mpad = parseInt($mag.css('padding-left'), 10) || 0;
					var canvasW = $magCanvas.width;
					var canvasH = $magCanvas.height;
					// Anchor the crosshair (centre of the mag canvas) exactly under the
					// cursor. The mag is a column of [canvas, readout], so its centre is
					// NOT the canvas centre — offset by half the canvas from the top.
					var left = ev.clientX - mpad - canvasW / 2;
					var top = ev.clientY - mpad - canvasH / 2;
					if (left + mw > window.innerWidth) { left = ev.clientX - mw / 2; }
					if (left < 0) { left = 4; }
					if (top + mh > window.innerHeight) { top = ev.clientY - mh / 2; }
					if (top < 0) { top = 4; }
					$mag.css({ left: left + 'px', top: top + 'px' });
					$mag.removeAttr('hidden');
				});
				$(document).on('keydown.wiCreateScreenPicker', function (e) {
					if (e.key === 'Escape') {
						picked = true;
						dispose();
					}
				}).on('contextmenu.wiCreateScreenPicker', function (e) {
					if ($(e.target).closest('.wi-create-color-box__overlay').length) {
						e.preventDefault();
						picked = true;
						dispose();
					}
				});
				$close.on('click', function () {
					picked = true;
					dispose();
				});
				$box.find('#wi-create-color-box-eyedrop').attr('disabled', 'disabled');
				$status.text('');
				return navigator.mediaDevices.getDisplayMedia({ video: true })
					.then(function (s) {
						stream = s;
						video.srcObject = s;
						video.play().then(function () {
							setTimeout(onFrame, 150);
						}).catch(function () {
							picked = true;
							dispose();
						});
					})
					.catch(function () {
						picked = true;
						dispose();
						// Fall back to EyeDropper (Chromium, browser window only) if the
						// user denies screen capture or the API is unavailable.
						var EyeDropperCtor = window.EyeDropper;
						if (EyeDropperCtor) {
							var dropper = new EyeDropperCtor();
							dropper.open().then(function (result) {
								var hex = normalizeHex(result && result.sRGBHex);
								if (hex) { applyPickedHex(hex); }
							}).catch(function () {});
						} else {
							$status.text($box.data('eyedrop-unsupported') || '');
							$('#wi-create-color-box-hex').trigger('focus');
						}
					});
			}
			function pickFromScreen() {
				// Preferred: a full-screen picker via getDisplayMedia(). It captures the ENTIRE
				// screen — not just the browser window — so a user who shrinks the wizard and
				// keeps their homepage visible beside it can click any pixel anywhere. The
				// native EyeDropper below only reaches inside the browser window and only in
				// Chromium, so it is kept purely as a fallback when screen capture is denied.
				if (wiOpenScreenPicker()) {
					return;
				}
				var EyeDropperCtor = window.EyeDropper;
				if (!EyeDropperCtor) {
					$status.text($box.data('eyedrop-unsupported') || '');
					$('#wi-create-color-box-hex').trigger('focus');
					return;
				}
				updateSlotStatus();
				var dropper = new EyeDropperCtor();
				dropper.open().then(function (result) {
					var hex = normalizeHex(result && result.sRGBHex);
					if (!hex) {
						$status.text($box.data('eyedrop-fail') || '');
						return;
					}
					applyPickedHex(hex);
				}).catch(function () {
					$status.text($box.data('eyedrop-fail') || '');
				});
			}
			$('#wi-create-color-box-eyedrop').on('click', function (e) {
				e.preventDefault();
				pickFromScreen();
			});
			$('#wi-create-color-box-brand-add').on('click', function (e) {
				e.preventDefault();
				var hex = normalizeHex($('#wi-create-color-box-hex').val());
				if (!hex) {
					$('#wi-create-color-box-hex').trigger('focus');
					return;
				}
				$status.text('');
				upsertBrandPack(hex, activeSlot);
			});
			$('#wi-create-color-box-hex').on('keydown', function (e) {
				if (e.key === 'Enter' || e.keyCode === 13) {
					e.preventDefault();
					$('#wi-create-color-box-brand-add').trigger('click');
				}
			});
			// #A1101: click = select only; double-click or press-and-hold = swap (desktop + touch).
			var swatchSwapFrom = null;
			var swatchPressTimer = null;
			var swatchLongPressed = false;
			var swatchSuppressClickUntil = 0;
			function swatchSlotOf($btn) {
				var slot = $btn.attr('data-slot') || 'button_fill';
				if (slot !== 'background' && slot !== 'text' && slot !== 'button_fill') {
					return 'button_fill';
				}
				return slot;
			}
			function swatchSelect($btn) {
				var slot = swatchSlotOf($btn);
				var $pack = $btn.closest('.wi-create-color-box__pack');
				var $radio = $pack.find('input[name="wi_create_color_pack"]');
				if (slot !== activeSlot) {
					swatchSwapFrom = activeSlot;
				}
				$radio.prop('checked', true);
				activeSlot = slot;
				syncPreview();
				updateSlotStatus();
				return {
					idx: parseInt($radio.val(), 10),
					slot: slot
				};
			}
			function trySwapTo($btn, fromSlot) {
				var slot = swatchSlotOf($btn);
				var $pack = $btn.closest('.wi-create-color-box__pack');
				var $radio = $pack.find('input[name="wi_create_color_pack"]');
				var idx = parseInt($radio.val(), 10);
				var from = fromSlot || swatchSwapFrom || activeSlot;
				if (isNaN(idx) || !from || from === slot) {
					return false;
				}
				$radio.prop('checked', true);
				swapPackSlots(idx, from, slot);
				swatchSwapFrom = slot;
				return true;
			}
			$box.on('pointerdown', '.wi-create-color-box__swatch-btn', function () {
				var $btn = $(this);
				if (swatchIsReadonly($btn)) {
					return;
				}
				var fromAtPress = activeSlot;
				swatchLongPressed = false;
				if (swatchPressTimer) {
					clearTimeout(swatchPressTimer);
				}
				swatchPressTimer = setTimeout(function () {
					swatchPressTimer = null;
					swatchLongPressed = true;
					if (trySwapTo($btn, fromAtPress)) {
						swatchSuppressClickUntil = Date.now() + 500;
					}
				}, 550);
			});
			$box.on('pointerup pointerleave pointercancel', '.wi-create-color-box__swatch-btn', function () {
				if (swatchPressTimer) {
					clearTimeout(swatchPressTimer);
					swatchPressTimer = null;
				}
			});
			$box.on('click', '.wi-create-color-box__swatch-btn', function (e) {
				e.preventDefault();
				e.stopPropagation();
				if (swatchIsReadonly($(this)) || swatchLongPressed || Date.now() < swatchSuppressClickUntil) {
					swatchLongPressed = false;
					return;
				}
				swatchSelect($(this));
			});
			$box.on('dblclick', '.wi-create-color-box__swatch-btn', function (e) {
				e.preventDefault();
				e.stopPropagation();
				if (swatchIsReadonly($(this))) {
					return;
				}
				trySwapTo($(this), swatchSwapFrom);
			});

			$box.on('change', 'input[name="wi_create_color_pack"]', function () {
				syncPreview();
				updateSlotStatus();
				/* #A1074 C: after pack pick, open "your pick" in the top story preview */
				animateReveal(28, 420);
				wiSaveColorState();
			});
			$range.on('input change', function () {
				if (revealAnim && window.cancelAnimationFrame) {
					window.cancelAnimationFrame(revealAnim);
					revealAnim = null;
				}
				setReveal($(this).val());
			});
			setReveal($range.val() || 72);
			syncPreview();
			updateSlotStatus();
			maybeAddBrandPack('logo');
			maybeAddBrandPack('icon');

			// #A1073b: restore the previously chosen color pack (sessionStorage) so the
			// selection survives returning from Appearance → Customize. Run before the async
			// logo pack resolves so the restored pack is the active one.
			var restoredColor = wiRestoreColorState();
			if (restoredColor.packs && restoredColor.packs.length) {
				var savedIdx = parseInt(restoredColor.idx, 10);
				var restoreIdx = (savedIdx >= 0 && savedIdx < restoredColor.packs.length) ? savedIdx : 0;
				basePacks = restoredColor.packs;
				renderPacks(basePacks, $hint.text() || $box.data('default-hint') || '', restoreIdx);
			}

			// #A1073b: live brand re-sample. When the user returns to the wizard tab after
			// setting a logo/icon in Appearance → Customize, re-fetch the current brand source
			// and update the color pack in place — no reload, no server save.
			var brandSampleNonce = $box.data('nonce') || '';
			var sampledLogoUrl = $box.data('logo-url') || '';
			var sampledIconUrl = $box.data('icon-url') || '';
			function refreshBrandPack(source, url) {
				source = (source === 'icon') ? 'icon' : 'logo';
				if (url) {
					$box.data(source === 'icon' ? 'icon-url' : 'logo-url', url);
					$box.data(source === 'icon' ? 'icon-source' : 'logo-source', source);
					brandTried[source] = false;
					maybeAddBrandPack(source);
				}
			}
			function wiBrandSources() {
				if (typeof ajaxurl === 'undefined' || !ajaxurl) {
					return;
				}
				$.post(ajaxurl, {
					action: 'wi_brand_sources',
					nonce: brandSampleNonce
				}).done(function (response) {
					if (!response || !response.success || !response.data) {
						return;
					}
					var logoUrl = response.data.logo_url || '';
					var iconUrl = response.data.icon_url || '';
					if (logoUrl && logoUrl !== sampledLogoUrl) {
						sampledLogoUrl = logoUrl;
						refreshBrandPack('logo', logoUrl);
					}
					if (iconUrl && iconUrl !== sampledIconUrl) {
						sampledIconUrl = iconUrl;
						refreshBrandPack('icon', iconUrl);
					}
				});
			}
			var wiBrandVisible = true;
			if (document.addEventListener) {
				document.addEventListener('visibilitychange', function () {
					var hidden = document.hidden;
					if (!hidden && !wiBrandVisible) {
						wiBrandSources();
					}
					wiBrandVisible = !hidden;
				});
				window.addEventListener('pageshow', function (e) {
					if (e && e.persisted) {
						wiBrandSources();
					}
				});
				window.addEventListener('focus', function () {
					wiBrandSources();
				});
			}

			$apply.on('click', function (e) {
				e.preventDefault();
				var $r = selectedPack();
				if (!$r.length || typeof ajaxurl === 'undefined' || !ajaxurl) {
					return;
				}
				$apply.prop('disabled', true);
				$.post(ajaxurl, {
					action: 'wi_fse_confirm_colors',
					nonce: $box.data('nonce'),
					background: $r.data('background'),
					text: $r.data('text'),
					button_fill: $r.data('button-fill'),
					button_text: $r.data('button-text')
				}).done(function (response) {
					$apply.prop('disabled', false);
					if (response && response.success) {
						setReveal(8);
						if ($status.length) {
							$status.removeClass('wi-create-color-box__status--note').text($box.data('confirmed-label') || '');
						}
					}
				}).fail(function () {
					$apply.prop('disabled', false);
				});
			});

			// #A1073c: click-to-change brand image straight from the wizard. The logo/icon
			// thumbnail in "What you already have" is clickable — it opens the WP media
			// library, saves the new logo (custom_logo) or icon (site_icon) via AJAX, then
			// re-samples the brand colors in place. No reload, no trip through Customize.
			var inventory = document.getElementById('wi-create-inventory');
			if (inventory) {
				var inventoryNonce = inventory.getAttribute('data-brand-nonce') || brandSampleNonce || '';
				function openBrandUploader(kind) {
					if (typeof wp === 'undefined' || !wp.media) {
						return;
					}
					var title = kind === 'logo'
						? (inventory.getAttribute('data-logo-upload-title') || '')
						: (inventory.getAttribute('data-icon-upload-title') || '');
					var uploader = wp.media({
						title: title,
						library: { type: 'image' },
						button: { text: title },
						multiple: false
					}).on('select', function () {
						var attachment = uploader.state().get('selection').first().toJSON();
						if (!attachment || !attachment.id) {
							return;
						}
						saveBrand(kind, attachment.id);
					}).open();
				}
				function saveBrand(kind, attachmentId) {
					if (typeof ajaxurl === 'undefined' || !ajaxurl || !inventoryNonce) {
						return;
					}
					$.post(ajaxurl, {
						action: 'wi_set_brand',
						nonce: inventoryNonce,
						kind: kind,
						attachment_id: attachmentId
					}).done(function (response) {
						if (!response || !response.success || !response.data) {
							return;
						}
						// #A1073g: server returns logo_url and icon_url separately. Update only
						// the source the user just changed, refresh its pack and thumbnail in
						// place — no reload, no stale fallback from the other source.
						var source = (kind === 'icon') ? 'icon' : 'logo';
						var newUrl = source === 'icon' ? (response.data.icon_url || '') : (response.data.logo_url || '');
						if (newUrl) {
							if (source === 'icon') {
								sampledIconUrl = newUrl;
							} else {
								sampledLogoUrl = newUrl;
							}
							$box.data(source === 'icon' ? 'icon-url' : 'logo-url', newUrl);
							$box.data(source === 'icon' ? 'icon-source' : 'logo-source', source);
							brandTried[source] = false;
							maybeAddBrandPack(source);
						}
						// #A1073f: refresh the moved-down thumbnail (Logo/Favicon) in "2. Choose a
						// source" so a just-uploaded image shows up without reloading the page.
						var thumbWrap = document.getElementById('wi-create-color-box-brand-thumbs');
						if (thumbWrap && newUrl) {
							var kindLabel = kind === 'logo' ? 'Logo' : 'Favicon';
							var thumbBtn = thumbWrap.querySelector('[data-wi-brand-kind="' + kind + '"]');
							if (!thumbBtn) {
								thumbBtn = document.createElement('button');
								thumbBtn.type = 'button';
								thumbBtn.className = 'wi-create-color-box__brand-thumb';
								thumbBtn.setAttribute('data-wi-brand-kind', kind);
								thumbBtn.title = kind === 'logo' ? 'Click to change the site logo' : 'Click to change the site icon (favicon)';
								thumbBtn.innerHTML = '<span class="wi-create-color-box__brand-thumb-label"></span>';
								thumbWrap.appendChild(thumbBtn);
							}
							var thumbImg = thumbBtn.querySelector('.wi-create-color-box__brand-thumb-img');
							if (!thumbImg) {
								// The button was an "Add…" placeholder without an image; give it one
								// now that an image exists, so the new logo/favicon shows instantly.
								thumbImg = document.createElement('img');
								thumbImg.className = 'wi-create-color-box__brand-thumb-img';
								thumbImg.alt = '';
								thumbBtn.insertBefore(thumbImg, thumbBtn.firstChild);
							}
							thumbImg.src = newUrl;
							var thumbLbl = thumbBtn.querySelector('.wi-create-color-box__brand-thumb-label');
							if (thumbLbl) {
								thumbLbl.textContent = kindLabel;
							}
						}
						wiBrandSources();
					});
				}
				document.addEventListener('click', function (e) {
					var btn = e.target.closest('[data-wi-brand-kind]');
					if (btn) {
						e.preventDefault();
						openBrandUploader(btn.getAttribute('data-wi-brand-kind') || 'logo');
					}
				});
			}

			if ($select.length) {
				$select.on('change', function () {
					loadForPage($(this).val());
				});
			}
			$('#wi-create-existing-page-toggle').on('change', function () {
				if (!$(this).is(':checked')) {
					lastPageId = 0;
					renderPacks(basePacks, $box.data('default-hint') || '');
					showPagePlaceholder($box.data('default-hint') || '');
				}
			});
			$box.on('click', '#wi-create-color-box-placeholder', function (e) {
				e.preventDefault();
				openExistingPagePicker();
			});
			showPagePlaceholder($box.data('default-hint') || '');
		}());


		var wiDefaultRegistrationUi = (function () {
			var saveTimer = null;
			// Every switch the host flipped while the debounce was still running. One shared timer
			// used to drop all but the last one, and with it the page that switch would have put
			// online — two quick ticks left the first page offline without a word.
			var pendingToggles = {};
			var ajaxUrl = (window.WEBINARIGNITION && window.WEBINARIGNITION.ajaxurl) ? window.WEBINARIGNITION.ajaxurl : (window.ajaxurl || '');

			$('input[name="default_registration_page"]').not('.wi_selected_pages_links input').each(function () {
				$(this).removeAttr('name').attr('data-wi-legacy-default-reg', '1');
			});

			function getWebinarId() {
				var $panel = $('#wi-reg-pages-panel');
				if ($panel.length) {
					return parseInt($panel.data('webinar-id'), 10) || 0;
				}
				var $box = $('.wi_selected_pages_links_container');
				if ($box.length) {
					return parseInt($box.data('webinar-id'), 10) || 0;
				}
				var $chk = $('#wi-setup-checklist');
				if ($chk.length) {
					return parseInt($chk.data('webinar-id'), 10) || 0;
				}
				return 0;
			}

			function getNonce() {
				var $panel = $('#wi-reg-pages-panel');
				if ($panel.length) {
					return String($panel.data('nonce') || '');
				}
				var $box = $('.wi_selected_pages_links_container');
				if ($box.length) {
					return String($box.data('reg-nonce') || '');
				}
				return '';
			}

			function wiAppendOneClickParams(baseUrl, params) {
				if (!baseUrl || !params) {
					return baseUrl || '';
				}
				try {
					var urlObj = new URL(decodeURI(baseUrl), window.location.origin);
					String(params).replace(/^\?/, '').split('&').forEach(function (pair) {
						if (!pair) {
							return;
						}
						var parts = pair.split('=');
						urlObj.searchParams.set(parts[0], parts.length > 1 ? parts.slice(1).join('=') : '');
					});
					return urlObj.toString();
				} catch (err) {
					return decodeURI(baseUrl) + (String(baseUrl).indexOf('?') === -1 ? '?' : '&') + String(params).replace(/^\?/, '');
				}
			}

			function applyDefault(pageId) {
				pageId = parseInt(pageId, 10);
				if (!pageId) {
					return;
				}
				var pageIdStr = String(pageId);

				$('#wi-reg-pages-panel .wi-reg-pages-panel__row').each(function () {
					var $row = $(this);
					var rid = parseInt($row.data('page-id'), 10);
					var isDefault = rid === pageId;
					$row.toggleClass('is-default', isDefault);
					if (isDefault) {
						$row.find('.wi-reg-pages-panel__default-pick').prop('checked', true);
					}
				});

				$('.wi_selected_pages_links input[name="wi_sidebar_default_registration_page"]').each(function () {
					this.checked = parseInt(this.value, 10) === pageId;
				});

				$('.wi_webinar_preview_box').removeClass('checked');
				$('.wi_webinar_preview_box i.icon').removeClass('icon-circle').addClass('icon-circle-blank');
				var $box = $('.wi_webinar_preview_box_' + pageId);
				$box.addClass('checked');
				$box.find('i.icon').removeClass('icon-circle-blank').addClass('icon-circle');

				var url = '';
				var $sideInput = $('.wi_selected_pages_links .wi_webinar_preview_box_' + pageId + ' input[name="wi_sidebar_default_registration_page"]');
				if ($sideInput.length) {
					url = $sideInput.data('page_url') || '';
				}
				if (url) {
					$('#custom_registration_page-shareUrl-1').val(decodeURI(url));
					var $wiPrevLink = $('.custom_registration_page-webinarPreviewLinkDefaultHolder-1');
					$wiPrevLink.attr('href', wiRegPreviewHref(url, $wiPrevLink.attr('data-default-href')));
					if ($('#auto_registration_page-shareUrl-1').length && typeof webinarignitionoegparama !== 'undefined') {
						$('#auto_registration_page-shareUrl-1').val(wiAppendOneClickParams(url, webinarignitionoegparama));
					}
					if ($('#auto_registration_page-shareUrl-2').length && typeof webinarignitiononeclickparama !== 'undefined') {
						$('#auto_registration_page-shareUrl-2').val(wiAppendOneClickParams(url, webinarignitiononeclickparama));
					}
				}
			}

			function collectActiveIds() {
				var ids = [];
				$('#wi-reg-pages-panel .wi-reg-pages-panel__active-cb:checked').each(function () {
					var id = parseInt($(this).val(), 10);
					if (id) {
						ids.push(id);
					}
				});
				if (ids.length) {
					return ids;
				}
				$('.wi_selected_pages_links .wi_webinar_preview_box').each(function () {
					var $inp = $(this).find('input[name="wi_sidebar_default_registration_page"]');
					var id = $inp.length ? parseInt($inp.val(), 10) : 0;
					if (id) {
						ids.push(id);
					}
				});
				return ids;
			}

			function escapeHtml(str) {
				return String(str == null ? '' : str)
					.replace(/&/g, '&amp;')
					.replace(/</g, '&lt;')
					.replace(/>/g, '&gt;')
					.replace(/"/g, '&quot;');
			}

			// Der Chip nennt seit Fund 6 den Renderer ("Shows the form · Oxygen Builder"). Das wird
			// in der schmalen Zeile zu lang, deshalb hier dieselbe Kürzung wie in PHP
			// (wi_page_render_chip_text): abschneiden, voller Satz in den title.
			function wiChipText(label, max) {
				var full = String(label == null ? '' : label).trim();
				var limit = parseInt(max, 10) || 44;
				if (!full) {
					return { text: '', full: '' };
				}
				if (full.length <= limit) {
					return { text: full, full: full };
				}
				return { text: full.slice(0, limit - 1).replace(/\s+$/, '') + '…', full: full };
			}

			function wiNormalizeSearchText(value) {
				return String(value || '')
					.toLowerCase()
					.normalize('NFD')
					.replace(/[\u0300-\u036f]/g, '')
					.replace(/[\s\-_\.]+/g, '');
			}

			var wiRegSearchResults = [];

			function renderAttachOptions(attachable) {
				var $sel = $('#wi-reg-pages-attach-select');
				var $query = $('#wi-reg-pages-attach-query');
				if (!$sel.length) {
					return;
				}
				var mixedLabel = wiGetTranslation('reg_attach_mixed', 'mixed shortcodes: fix in editor');
				var draftLabel = wiGetTranslation('reg_attach_draft', 'Draft');
				var list = [];
				(attachable || []).forEach(function (item) {
					if (!item || !item.id) {
						return;
					}
					var label = String(item.id) + ' - ' + (item.title || '');
					if (item.mixed) {
						label += ' (' + mixedLabel + ')';
					} else if (item.is_draft) {
						label += ' (' + draftLabel + ')';
					}
					var canAttach = item.attachable === undefined ? !item.mixed : !!item.attachable;
					list.push({
						id: item.id,
						title: item.title || '',
						label: label,
						state: item.mixed ? 'mixed' : (canAttach ? 'attachable' : 'mixed'),
						is_draft: !!item.is_draft,
						edit_url: ''
					});
				});
				$sel.data('wiAttachAll', list);

				// Merge lazily-loaded search results (needs_insert / mixed / attachable found by ID or title).
				var unified = {};
				list.forEach(function (item) {
					unified[item.id] = item;
				});
				(wiRegSearchResults || []).forEach(function (r) {
					if (!r || !r.id) {
						return;
					}
					if (unified[r.id]) {
						if (r.edit_url && !unified[r.id].edit_url) {
							unified[r.id].edit_url = r.edit_url;
						}
						return;
					}
					var lbl = String(r.id) + ' - ' + (r.title || '');
					if (r.state === 'mixed') {
						lbl += ' (' + mixedLabel + ')';
					}
					unified[r.id] = {
						id: r.id,
						title: r.title || '',
						label: lbl,
						state: r.state || 'needs_insert',
						is_draft: !!r.is_draft,
						edit_url: r.edit_url || ''
					};
				});

				var needle = wiNormalizeSearchText($query.length ? $query.val() : '');
				var ready = '';
				var insert = '';
				var shown = 0;
				Object.keys(unified).forEach(function (key) {
					var item = unified[key];
					var hay = wiNormalizeSearchText(String(item.id) + ' ' + item.label);
					if (needle && hay.indexOf(needle) === -1) {
						return;
					}
					shown += 1;
					if (item.state === 'needs_insert') {
						insert += '<option value="' + escapeHtml(item.id) + '" data-state="needs_insert"' +
							(item.edit_url ? ' data-edit-url="' + escapeHtml(item.edit_url) + '"' : '') +
							(item.is_draft ? ' data-draft="1"' : '') +
							'>' + escapeHtml(item.label) + '</option>';
					} else {
						var isMixed = item.state === 'mixed';
						ready += '<option value="' + escapeHtml(item.id) + '" data-state="' + (isMixed ? 'mixed' : 'attachable') + '"' +
							(isMixed ? ' disabled data-mixed="1"' : '') +
							(item.is_draft ? ' data-draft="1"' : '') +
							'>' + escapeHtml(item.label) + '</option>';
					}
				});

				var html = '<option value="">' + escapeHtml(wiGetTranslation('reg_attach_placeholder', '-- Pages with this webinar registration shortcode --')) + '</option>';
				if (ready) {
					html += '<optgroup label="' + escapeHtml(wiGetTranslation('reg_attach_group_ready', 'Ready to attach')) + '">' + ready + '</optgroup>';
				}
				if (insert) {
					html += '<optgroup label="' + escapeHtml(wiGetTranslation('reg_attach_group_insert', 'Shortcode not inserted yet. Open to add it')) + '">' + insert + '</optgroup>';
				}
				if (needle && shown === 0) {
					html += '<option value="" disabled>' + escapeHtml(wiGetTranslation('reg_attach_empty', 'No matching pages found.')) + '</option>';
				}
				$sel.html(html);
				updateAttachButton();
			}

			function updateAttachButton() {
				var $sel = $('#wi-reg-pages-attach-select');
				if (!$sel.length) {
					return;
				}
				var $opt = $sel.find('option:selected');
				var state = $opt.attr('data-state') || '';
				var $attach = $('.wi-reg-pages-panel__attach-btn');
				var $open = $('.wi-reg-pages-panel__open-insert-btn');
				if (state === 'needs_insert') {
					$attach.hide();
					$open.attr('data-edit-url', $opt.attr('data-edit-url') || '').show();
				} else {
					$open.hide();
					$attach.show();
				}
			}

			function searchCandidates(term) {
				term = $.trim(String(term || ''));
				var $sel = $('#wi-reg-pages-attach-select');
				var base = ($sel.length ? $sel.data('wiAttachAll') : null) || [];
				if (term.length < 2) {
					wiRegSearchResults = [];
					renderAttachOptions(base);
					return;
				}
				var webinarId = getWebinarId();
				var nonce = getNonce();
				if (!ajaxUrl || !webinarId || !nonce) {
					return;
				}
				$.post(ajaxUrl, {
					action: 'wi_registration_pages_search',
					webinar_id: webinarId,
					nonce: nonce,
					search: term
				}).done(function (resp) {
					wiRegSearchResults = (resp && resp.success && resp.data && resp.data.results) ? resp.data.results : [];
					var latest = ($sel.length ? $sel.data('wiAttachAll') : null) || [];
					renderAttachOptions(latest);
				}).fail(function () {
					wiRegSearchResults = [];
				});
			}

			function seedAttachOptionsFromDom() {
				var $sel = $('#wi-reg-pages-attach-select');
				if (!$sel.length || $sel.data('wiAttachAll')) {
					return;
				}
				var list = [];
				$sel.find('option').each(function () {
					var id = parseInt($(this).val(), 10) || 0;
					if (!id) {
						return;
					}
					var label = $.trim($(this).text() || '');
					list.push({
						id: id,
						title: label.replace(/^\d+\s*-\s*/, ''),
						label: label,
						mixed: $(this).attr('data-mixed') === '1',
						attachable: !$(this).prop('disabled'),
						is_draft: $(this).attr('data-draft') === '1'
					});
				});
				$sel.data('wiAttachAll', list);
			}

			function renderPanelRows(pages, attachable) {
				var $panel = $('#wi-reg-pages-panel');
				var $list = $panel.find('.wi-reg-pages-panel__list');
				if (!$panel.length || !$list.length) {
					return;
				}
				var radioHint = $panel.attr('data-wi-radio-hint') || '';
				var html = '';
				(pages || []).forEach(function (row) {
					if (!row || !row.id) {
						return;
					}
					var title = row.title || ('Template ' + (row.number || ''));
					var isMixed = !!row.is_mixed;
					var isDraft = !!row.is_draft;
					// Labels come translated from PHP (wi_page_role_admin_label / status_label /
					// render_label) so this row looks the same as the one the server renders. The
					// literals stay only as a fallback for payloads from an older plugin version.
					var liveLabel = row.status_label || (isMixed ? 'Mixed' : (row.is_active ? 'Live' : 'Draft'));
					var roleLabel = row.role_label || '';
					var renderLabel = row.render_label || '';
					var renderState = row.render_state || 'ok';
					// The verdict decides whether "Active" can do anything at all. An older
					// payload has no can_activate, so fall back to the old mixed/draft rule.
					var hasVerdict = (typeof row.can_activate !== 'undefined');
					var canActivate = hasVerdict ? !!parseInt(row.can_activate, 10) : (!isMixed && !isDraft);
					var blockReason = row.activate_blocked_reason || '';
					// Gesperrt wird nur das Einschalten (Fund 2). Eine Seite, die aktiv ist und
					// gerade nichts rendert, muss der Host abwählen können, sonst bleibt eine leere
					// Seite für Teilnehmer online und es gibt keinen Weg zurück.
					var lockActive = !row.is_active && !canActivate;
					// Der Grund steht da, wo das Häkchen wirklich gesperrt ist.
					var showWhy = lockActive && !!blockReason;
					var whyId = 'wi-reg-page-why-' + row.id;
					// Das Standard-Radio ist wieder gesperrt, wenn die Seite nichts anzeigt (vierter
					// Durchgang, Fund 4); die Warnzeile unten erklärt es sichtbar.
					var radioWhyId = 'wi-reg-page-radio-why-' + row.id;
					var showRadioWhy = !!row.is_active && !canActivate;
					// Seit Scheibe B kann eine andere Seite ausgeliefert werden; dann sagt der Satz
					// aus PHP, welche. Er kommt fertig übersetzt im Payload, nicht als Schlüssel.
					var servedNote = row.served_note || '';
					var showRadioReason = showRadioWhy || !!servedNote;
					var rowClass = 'wi-reg-pages-panel__row' +
						(isMixed ? ' is-mixed' : (row.is_active ? ' is-active' : ' is-draft')) +
						(renderState === 'editor_off' ? ' is-paused' : '') +
						(row.is_default ? ' is-default' : '');
					html += '<li class="' + rowClass + '" data-page-id="' + escapeHtml(row.id) + '" data-detachable="' + (row.detachable ? '1' : '0') + '" data-can-activate="' + (canActivate ? '1' : '0') + '">';
					html += '<span class="wi-reg-pages-panel__active"><label>';
					html += '<input type="checkbox" class="wi-reg-pages-panel__active-cb" value="' + escapeHtml(row.id) + '"' + (row.is_active && !isMixed && !isDraft ? ' checked' : '') + (lockActive ? ' disabled' : '') + (showWhy ? ' title="' + escapeHtml(blockReason) + '" aria-describedby="' + escapeHtml(whyId) + '"' : '') + ' /> Active';
					html += '</label></span>';
					html += '<span class="wi-reg-pages-panel__title"><span class="wi-reg-page-title-clip" title="' + escapeHtml(title) + '"><strong class="wi-reg-page-title-text">' + escapeHtml(title) + '</strong></span>';
					if (row.has_number) {
						html += '<span class="wi-reg-page-template-num">Template ' + escapeHtml(row.number || '') + '</span>';
					}
					if (roleLabel) {
						html += '<span class="wi-reg-page-type" data-role="' + escapeHtml(row.role || '') + '">' + escapeHtml(roleLabel) + '</span>';
					}
					// The chip is the main statement: does a visitor see a form? The WordPress
					// status stays small next to it. The renderer is part of the text now, so it
					// is shortened here and spelled out in the title.
					if (renderLabel) {
						var chip = wiChipText(renderLabel);
						html += '<span class="wi-reg-page-render wi-reg-page-render--' + escapeHtml(renderState) + '" title="' + escapeHtml(chip.full) + '">' + escapeHtml(chip.text) + '</span>';
					}
					html += '<span class="wi-reg-pages-panel__status">' + escapeHtml(liveLabel) + '</span></span>';
					// Gesperrt, wenn die Seite nicht aktiv ist, und wieder gesperrt, wenn sie nichts
					// anzeigt (vierter Durchgang, Fund 4). Der Grund steht als Warnzeile darunter,
					// nicht als Tooltip.
					var radioDisabled = !row.is_active || !canActivate;
					var radioTitle = !row.is_active ? radioHint : '';
					html += '<span class="wi-reg-pages-panel__pick"><label>';
					html += '<input type="radio" name="wi_registration_template_default" class="wi-reg-pages-panel__default-pick wi-reg-default-input" value="' + escapeHtml(row.id) + '"' + (row.is_default ? ' checked' : '') + (radioDisabled ? ' disabled' : '') + (radioDisabled && radioTitle ? ' title="' + escapeHtml(radioTitle) + '"' : '') + (showRadioReason ? ' aria-describedby="' + escapeHtml(radioWhyId) + '"' : '') + ' /> Default fallback';
					html += '</label></span>';
					html += '<span class="wi-reg-pages-panel__actions">';
					if (row.edit_url) {
						html += '<a class="button button-small" href="' + escapeHtml(row.edit_url) + '" target="_blank" rel="noopener noreferrer">Edit</a>';
					}
					if (row.view_url) {
						html += '<a class="button button-small" href="' + escapeHtml(row.view_url) + '" target="_blank" rel="noopener noreferrer">Preview</a>';
					}
					if (isDraft) {
						html += '<button type="button" class="button button-small wi-reg-pages-panel__publish" data-page-id="' + escapeHtml(row.id) + '">Publish</button>';
					}
					if (row.detachable) {
						html += '<button type="button" class="button button-small wi-reg-pages-panel__detach" data-page-id="' + escapeHtml(row.id) + '">Detach</button>';
					}
					html += '</span>';
					// Der Grund stand bisher nur im title: auf dem Handy unsichtbar, und ein
					// gesperrtes Häkchen ohne Grund ist ein stiller Klick (Fund 2).
					if (showWhy) {
						html += '<span class="wi-reg-pages-panel__why" id="' + escapeHtml(whyId) + '">' + escapeHtml(blockReason) + '</span>';
					}
					if (servedNote) {
						html += '<span class="wi-reg-pages-panel__why wi-reg-pages-panel__why--radio" data-served="1" id="' + escapeHtml(radioWhyId) + '">' + escapeHtml(servedNote) + '</span>';
					} else if (showRadioWhy) {
						html += '<span class="wi-reg-pages-panel__why wi-reg-pages-panel__why--radio" id="' + escapeHtml(radioWhyId) + '">' + escapeHtml(wiGetTranslation('reg_page_no_form', 'Participants do not see a form on this page. Pick a page that shows it.')) + '</span>';
					}
					html += '</li>';
				});
				$list.html(html);
				renderAttachOptions(attachable);
			}

			// The "Not a registration page" block is a sibling of the row list, so refreshing
			// the list alone leaves it standing with stale rows and a stale Detach button.
			// The markup comes finished from the server (same renderer as the page itself);
			// rebuilding it here would be a second copy that drifts apart again.
			function renderNotRegBlock(html) {
				var $panel = $('#wi-reg-pages-panel');
				var $list = $panel.find('.wi-reg-pages-panel__list');
				if (!$panel.length || !$list.length) {
					return;
				}
				var $block = $panel.find('.wi-reg-pages-panel__notreg:not(.wi-reg-pages-panel__notreg--missing):not(.wi-reg-pages-panel__notreg--shortcodes):not(.wi-reg-pages-panel__notreg--stale):not(.wi-reg-pages-panel__notreg--paused)');
				if (!html) {
					$block.remove();
					return;
				}
				if ($block.length) {
					$block.replaceWith(html);
				} else {
					$list.after(html);
				}
			}

			// Same for the "Not part of this campaign" block: it is its own sibling and gets its
			// own answer from the server (stale_html), so a detach there cannot leave a button
			// for a page that is already loose.
			function renderStaleBlock(html) {
				var $panel = $('#wi-reg-pages-panel');
				var $list = $panel.find('.wi-reg-pages-panel__list');
				if (!$panel.length || !$list.length) {
					return;
				}
				var $block = $panel.find('.wi-reg-pages-panel__notreg--stale');
				if (!html) {
					$block.remove();
					return;
				}
				if ($block.length) {
					$block.replaceWith(html);
				} else {
					var $notReg = $panel.find('.wi-reg-pages-panel__notreg:not(.wi-reg-pages-panel__notreg--missing):not(.wi-reg-pages-panel__notreg--shortcodes):not(.wi-reg-pages-panel__notreg--stale):not(.wi-reg-pages-panel__notreg--paused)');
					if ($notReg.length) {
						$notReg.last().after(html);
					} else {
						$list.after(html);
					}
				}
			}

			// Paused pages (Fund 7): derselbe Block, derselbe Grund. Eine pausierte Seite steht als
			// Zeile und hier; ohne Neuschreiben nach einer AJAX-Aktion stand hier der alte Stand,
			// und dieselbe Seite war zweimal zu sehen, einmal davon falsch.
			function renderPausedBlock(html) {
				var $panel = $('#wi-reg-pages-panel');
				var $list = $panel.find('.wi-reg-pages-panel__list');
				if (!$panel.length || !$list.length) {
					return;
				}
				var $block = $panel.find('.wi-reg-pages-panel__notreg--paused');
				if (!html) {
					$block.remove();
					return;
				}
				if ($block.length) {
					$block.replaceWith(html);
				} else {
					var $stale = $panel.find('.wi-reg-pages-panel__notreg--stale');
					if ($stale.length) {
						$stale.last().after(html);
					} else {
						$list.after(html);
					}
				}
			}

			function updatePanelRows(pages, attachable) {
				var $panel = $('#wi-reg-pages-panel');
				if (!$panel.length) {
					return;
				}
				if (pages && pages.length && pages[0] && (pages[0].title || pages[0].edit_url || typeof pages[0].detachable !== 'undefined')) {
					renderPanelRows(pages, attachable);
					return;
				}
				if (!pages || !pages.length) {
					renderPanelRows([], attachable);
					return;
				}
				pages.forEach(function (row) {
					var $row = $panel.find('.wi-reg-pages-panel__row[data-page-id="' + row.id + '"]');
					if (!$row.length) {
						return;
					}
					var hasVerdict = (typeof row.can_activate !== 'undefined');
					var canActivate = hasVerdict ? !!parseInt(row.can_activate, 10) : true;
					var blockReason = row.activate_blocked_reason || '';
					// Nur das Einschalten ist gesperrt (Fund 2); eine aktive Seite bleibt abwählbar.
					var lockActive = !row.is_active && !canActivate;
					// Der Grund steht da, wo das Häkchen wirklich gesperrt ist.
					var showWhy = lockActive && !!blockReason;
					var whyId = 'wi-reg-page-why-' + row.id;
					// Das Standard-Radio ist gesperrt, wenn die Seite nicht aktiv ist oder nichts
					// anzeigt (vierter Durchgang, Fund 4). Der Grund steht als Warnzeile darunter;
					// der Tooltip erklärt nur das „erst aktivieren".
					var radioWhyId = 'wi-reg-page-radio-why-' + row.id;
					var showRadioWhy = !!row.is_active && !canActivate;
					// Scheibe B: derselbe Satz wie in renderPanelRows. Fehlt der Schlüssel im Payload
					// (Teil-Antwort), bleibt ein bereits gezeigter Ersatz-Satz stehen: eine wahre
					// Zeile darf nicht verschwinden, nur weil die Antwort sie nicht mitschickt.
					var hasServedNote = (typeof row.served_note === 'string');
					var servedNote = hasServedNote ? row.served_note : '';
					var radioReason = servedNote || wiGetTranslation('reg_page_no_form', 'Participants do not see a form on this page. Pick a page that shows it.');
					var showRadioReason = showRadioWhy || !!servedNote;
					$row.attr('data-can-activate', canActivate ? '1' : '0');
					$row.find('.wi-reg-pages-panel__active-cb')
						.prop('checked', !!row.is_active)
						.prop('disabled', lockActive)
						.attr('title', showWhy ? blockReason : null)
						.attr('aria-describedby', showWhy ? whyId : null);
					var $why = $row.find('.wi-reg-pages-panel__why:not(.wi-reg-pages-panel__why--radio)');
					if (showWhy) {
						if (!$why.length) {
							$why = $('<span class="wi-reg-pages-panel__why"></span>');
							$row.append($why);
						}
						$why.attr('id', whyId).text(blockReason);
					} else if ($why.length) {
						$why.remove();
					}
					var $radioWhy = $row.find('.wi-reg-pages-panel__why--radio');
					if (showRadioReason) {
						if (!$radioWhy.length) {
							$radioWhy = $('<span class="wi-reg-pages-panel__why wi-reg-pages-panel__why--radio"></span>');
							$row.append($radioWhy);
						}
						$radioWhy.attr('id', radioWhyId).text(radioReason);
						if (servedNote) {
							$radioWhy.attr('data-served', '1');
						} else {
							$radioWhy.removeAttr('data-served');
						}
					} else if ($radioWhy.length && (hasServedNote || $radioWhy.attr('data-served') !== '1')) {
						$radioWhy.remove();
					}
					$row.toggleClass('is-active', !!row.is_active).toggleClass('is-draft', !row.is_active);
					if (typeof row.render_state !== 'undefined') {
						$row.toggleClass('is-paused', row.render_state === 'editor_off');
						var $chip = $row.find('.wi-reg-page-render');
						if (row.render_label) {
							if (!$chip.length) {
								$chip = $('<span class="wi-reg-page-render"></span>');
								$row.find('.wi-reg-pages-panel__status').before($chip);
							}
							var chip = wiChipText(row.render_label);
							$chip.attr('class', 'wi-reg-page-render wi-reg-page-render--' + (row.render_state || 'ok'));
							$chip.text(chip.text);
							$chip.attr('title', chip.full);
						}
					}
					// Translated by PHP (status_label). The literals below are only a fallback for
					// a payload from an older plugin version; writing them unconditionally is how
					// an English "Draft" used to overwrite a translated label.
					if (row.status_label) {
						$row.find('.wi-reg-pages-panel__status').text(row.status_label);
					} else {
						$row.find('.wi-reg-pages-panel__status').text(row.is_active ? 'Live' : 'Draft');
					}
					// Gesperrt, wenn die Seite nicht aktiv ist oder nichts anzeigt (vierter Durchgang,
					// Fund 4). Die Warnzeile darunter erklärt den zweiten Fall.
					var radioDisabled = !row.is_active || !canActivate;
					$row.find('.wi-reg-pages-panel__default-pick')
						.prop('disabled', radioDisabled)
						.attr('title', (!row.is_active && radioDisabled) ? ($panel.attr('data-wi-radio-hint') || null) : null)
						.attr('aria-describedby', showRadioReason ? radioWhyId : null);
					if (row.is_default) {
						$row.find('.wi-reg-pages-panel__default-pick').prop('checked', true);
						$row.addClass('is-default');
					} else {
						$row.removeClass('is-default');
					}
				});
				if (attachable) {
					renderAttachOptions(attachable);
				}
			}

			var saveNoteTimer = null;

			function wiRegDefaultSetNote($noteEl, state, message) {
				if (!$noteEl || !$noteEl.length) {
					return;
				}
				$noteEl
					.removeClass('wi-reg-default-save-note--ok wi-reg-default-save-note--error wi-reg-default-save-note--saving')
					.text(message || '');
				if (state === 'ok') {
					$noteEl.addClass('wi-reg-default-save-note--ok');
				} else if (state === 'error') {
					$noteEl.addClass('wi-reg-default-save-note--error');
				} else if (state === 'saving') {
					$noteEl.addClass('wi-reg-default-save-note--saving');
				}
				if (saveNoteTimer) {
					window.clearTimeout(saveNoteTimer);
					saveNoteTimer = null;
				}
				if (state === 'ok') {
					saveNoteTimer = window.setTimeout(function () {
						wiRegDefaultSetNote($noteEl, '', '');
					}, 3200);
				}
			}

			// Die abgelehnten Seiten in einem Satz: „Not activated: Titel (#id): Grund · …". Dieselbe
			// Zeile für „Rest gespeichert, diese Seite nicht" und für die ganz abgelehnte Anfrage
			// (vierter Durchgang, Fund 1), damit der Host den Grund in beiden Fällen sieht.
			function wiRegBlockedText(rows) {
				if (!rows || !rows.length) {
					return '';
				}
				var parts = [];
				rows.forEach(function (row) {
					var name = row && row.title ? (row.title + ' (#' + row.page_id + ')') : ('#' + (row ? row.page_id : ''));
					parts.push(row && row.reason ? (name + ': ' + row.reason) : name);
				});
				return wiGetTranslation('reg_activate_blocked', 'Not activated:') + ' ' + parts.join(' · ');
			}

			// Eine abgelehnte Anfrage nennt den Grund und, falls vorhanden, die Seiten mit Grund.
			// Steht der Grund schon in der Meldung (Publish-Knopf), wird er nicht doppelt gesagt.
			function wiRegRefusalText(data, fallback) {
				data = data || {};
				var msg = data.message || fallback;
				var blockedText = wiRegBlockedText(data.blocked);
				if (blockedText && data.blocked && data.blocked.length && msg !== (data.blocked[0].reason || '')) {
					msg = msg + ' ' + blockedText;
				}
				return msg;
			}

			function save(defaultId, activeIds, $noteEl, extra) {
				var webinarId = getWebinarId();
				var nonce = getNonce();
				if (!ajaxUrl || !webinarId || !nonce) {
					return;
				}
				extra = extra || {};
				var op = extra.op || 'sync';
				defaultId = parseInt(defaultId, 10);
				activeIds = activeIds || collectActiveIds();
				if (op === 'sync') {
					if (!activeIds.length && defaultId) {
						activeIds = [defaultId];
					}
					if (!activeIds.length) {
						wiRegDefaultSetNote($noteEl, 'error', 'Keep at least one template active.');
						return;
					}
					if (!defaultId) {
						defaultId = activeIds[activeIds.length - 1] || activeIds[0];
					}
				}

				var $panel = $('#wi-reg-pages-panel');
				var $sidebar = $('.wi_selected_pages_links_container');
				if ($panel.length) {
					$panel.addClass('is-saving');
				}
				if ($sidebar.length) {
					$sidebar.addClass('is-saving');
				}
				wiRegDefaultSetNote($noteEl, 'saving', wiGetTranslation('reg_default_save_saving', 'Saving…'));

				var postData = {
					action: 'wi_registration_pages_usage_save',
					webinar_id: webinarId,
					active_page_ids: activeIds,
					default_page_id: defaultId,
					nonce: nonce,
					op: op
				};
				if (extra.page_id) {
					postData.page_id = parseInt(extra.page_id, 10);
				}
				// Name the one page the host just switched. Without this the server had to read
				// absence from active_page_ids as intent, which took every unticked page offline
				// on any save — even one that only moved the default radio.
				if (extra.toggle_page_id) {
					postData.toggle_page_id = parseInt(extra.toggle_page_id, 10);
					postData.toggle_active = extra.toggle_active ? 1 : 0;
				}
				// All switches of this save, not only the last one. toggle_page_id above stays for
				// an older plugin build that has not learned the list yet.
				if (extra.toggles && extra.toggles.length) {
					postData.toggles = extra.toggles;
				}

				$.post(ajaxUrl, postData).done(function (resp) {
					if (resp && resp.success && resp.data) {
						wiRegSearchResults = [];
						updatePanelRows(resp.data.pages || [], resp.data.attachable || []);
						// Only when the answer carries the block. An older plugin version does not
						// send it, and wiping a block we cannot rebuild would be worse than stale.
						if (typeof resp.data.not_reg_html === 'string') {
							renderNotRegBlock(resp.data.not_reg_html);
						}
						if (typeof resp.data.stale_html === 'string') {
							renderStaleBlock(resp.data.stale_html);
						}
						if (typeof resp.data.paused_html === 'string') {
							renderPausedBlock(resp.data.paused_html);
						}
						if (resp.data.default) {
							applyDefault(resp.data.default);
						} else if (defaultId) {
							applyDefault(defaultId);
						}
						if (resp.data.share_url) {
							$('#custom_registration_page-shareUrl-1').val(decodeURI(resp.data.share_url));
							var $wiPrevLink = $('.custom_registration_page-webinarPreviewLinkDefaultHolder-1');
							$wiPrevLink.attr('href', wiRegPreviewHref(resp.data.preview_url || resp.data.share_url, $wiPrevLink.attr('data-default-href')));
						}
						var okMsg = wiGetTranslation('reg_default_save_saved', 'Registration pages updated. No need to use Save & Update above.');
						if (op === 'attach') {
							okMsg = wiGetTranslation('reg_attach_saved', 'Page attached.');
						} else if (op === 'detach') {
							okMsg = wiGetTranslation('reg_detach_saved', 'Page detached.');
						}
						// Der Server hat Seiten abgelehnt, deren Häkchen der Host gerade gesetzt hat
						// (dritter Durchgang): sie sind weder veröffentlicht noch in der Auswahl. Das
						// gehört als Fehler in die Notizzeile, nicht als „gespeichert" daneben.
						var blockedText = wiRegBlockedText(resp.data.blocked);
						if (blockedText) {
							wiRegDefaultSetNote($noteEl, 'error', blockedText);
						} else {
							wiRegDefaultSetNote($noteEl, 'ok', okMsg);
						}
					} else {
						// A refusal now carries the unchanged rows. Without repainting them the
						// panel would keep the checkbox the host just moved, claiming a page is
						// offline that the server left perfectly public.
						if (resp && resp.data && resp.data.pages) {
							updatePanelRows(resp.data.pages, resp.data.attachable || []);
							if (typeof resp.data.stale_html === 'string') {
								renderStaleBlock(resp.data.stale_html);
							}
							if (typeof resp.data.paused_html === 'string') {
								renderPausedBlock(resp.data.paused_html);
							}
							if (resp.data.default) {
								applyDefault(resp.data.default);
							}
						}
						wiRegDefaultSetNote($noteEl, 'error', wiRegRefusalText(resp && resp.data, 'Could not save registration page choice.'));
					}
				}).fail(function (xhr) {
					var msg = wiRegRefusalText(xhr && xhr.responseJSON && xhr.responseJSON.data, 'Could not save registration page choice.');
					if (xhr && xhr.responseJSON && xhr.responseJSON.data) {
						if (xhr.responseJSON.data.pages) {
							updatePanelRows(xhr.responseJSON.data.pages, xhr.responseJSON.data.attachable || []);
							if (xhr.responseJSON.data.default) {
								applyDefault(xhr.responseJSON.data.default);
							}
						}
					}
					wiRegDefaultSetNote($noteEl, 'error', msg);
				}).always(function () {
					$panel.removeClass('is-saving');
					$sidebar.removeClass('is-saving');
				});
			}

			function saveDebounced(defaultId, activeIds, $noteEl, extra) {
				extra = extra || {};
				var togglePageId = parseInt(extra.toggle_page_id, 10) || 0;
				if (togglePageId) {
					pendingToggles[togglePageId] = extra.toggle_active ? 1 : 0;
				}
				if (saveTimer) {
					window.clearTimeout(saveTimer);
				}
				// Say it right away. The request itself only leaves after the debounce, and until
				// then the panel looked idle while the host was already waiting for an answer.
				wiRegDefaultSetNote($noteEl, 'saving', wiGetTranslation('reg_default_save_saving', 'Saving…'));
				saveTimer = window.setTimeout(function () {
					var toggles = [];
					Object.keys(pendingToggles).forEach(function (id) {
						toggles.push({ page_id: parseInt(id, 10), active: pendingToggles[id] });
					});
					pendingToggles = {};
					save(defaultId, activeIds, $noteEl, $.extend({}, extra, { toggles: toggles }));
				}, 300);
			}

			return {
				applyDefault: applyDefault,
				save: save,
				saveDebounced: saveDebounced,
				collectActiveIds: collectActiveIds,
				updatePanelRows: updatePanelRows,
				renderPanelRows: renderPanelRows,
				renderStaleBlock: renderStaleBlock,
				renderPausedBlock: renderPausedBlock,
				renderAttachOptions: renderAttachOptions,
				seedAttachOptionsFromDom: seedAttachOptionsFromDom,
				searchCandidates: searchCandidates,
				updateAttachButton: updateAttachButton,
				setNote: wiRegDefaultSetNote
			};
		})();

		window.wiDefaultRegistrationUi = wiDefaultRegistrationUi;

		function wiRegPagesPanelInit() {
			var $panel = $('#wi-reg-pages-panel');
			if (!$panel.length) {
				return;
			}
			var $note = $panel.find('.wi-reg-pages-panel__note');

			function wiRegPagesSyncDefaultState() {
				$panel.find('.wi-reg-pages-panel__row').each(function () {
					var $row = $(this);
					var active = $row.find('.wi-reg-pages-panel__active-cb').is(':checked');
					$row.toggleClass('is-active', active).toggleClass('is-draft', !active);
					// The status word is not written here. It says whether the page is published
					// in WordPress, and only the server knows that after the save has run — this
					// ran on every page load and on every click and wrote a hardcoded English
					// "Draft" over the translated label the server had just rendered.
					// Das Radio bleibt gesperrt, wenn die Seite nichts anzeigen kann (vierter
					// Durchgang, Fund 4): data-can-activate kommt vom Server bzw. aus der letzten
					// Antwort. Ohne diese Bedingung hätte jeder Klick die Sperre wieder aufgehoben.
					var canActivate = $row.attr('data-can-activate') !== '0';
					$row.find('.wi-reg-pages-panel__default-pick').prop('disabled', !active || !canActivate);
					$row.toggleClass('is-default', $row.find('.wi-reg-pages-panel__default-pick').is(':checked'));
				});
			}

			$panel.on('change', '.wi-reg-pages-panel__active-cb', function () {
				var $cb = $(this);
				if (!$cb.is(':checked') && $panel.find('.wi-reg-pages-panel__active-cb:checked').length === 0) {
					$cb.prop('checked', true);
					wiDefaultRegistrationUi.setNote($note, 'error', 'Keep at least one template active.');
					return;
				}
				wiRegPagesSyncDefaultState();
				var defaultId = parseInt($panel.find('.wi-reg-pages-panel__default-pick:checked').val(), 10) || 0;
				wiDefaultRegistrationUi.saveDebounced(defaultId, wiDefaultRegistrationUi.collectActiveIds(), $note, {
					toggle_page_id: parseInt($cb.val(), 10) || 0,
					toggle_active: $cb.is(':checked') ? 1 : 0
				});
			});

			$panel.on('change', '.wi-reg-pages-panel__default-pick', function () {
				var $radio = $(this);
				var $row = $radio.closest('.wi-reg-pages-panel__row');
				$row.find('.wi-reg-pages-panel__active-cb').prop('checked', true);
				wiRegPagesSyncDefaultState();
				wiDefaultRegistrationUi.applyDefault(parseInt($radio.val(), 10));
				// The only page this may put online is the new fallback itself — it is where a wrong
				// or expired link lands, so it cannot be offline. Every other page keeps its status.
				wiDefaultRegistrationUi.saveDebounced(parseInt($radio.val(), 10), wiDefaultRegistrationUi.collectActiveIds(), $note, {
					toggle_page_id: parseInt($radio.val(), 10) || 0,
					toggle_active: 1
				});
			});

			$panel.on('click', '.wi-reg-pages-panel__detach', function (e) {
				e.preventDefault();
				var pageId = parseInt($(this).data('page-id'), 10) || 0;
				if (!pageId) {
					return;
				}
				var defaultId = parseInt($panel.find('.wi-reg-pages-panel__default-pick:checked').val(), 10) || 0;
				wiDefaultRegistrationUi.save(defaultId, wiDefaultRegistrationUi.collectActiveIds(), $note, { op: 'detach', page_id: pageId });
			});

			$panel.on('click', '.wi-reg-pages-panel__publish', function (e) {
				e.preventDefault();
				var pageId = parseInt($(this).data('page-id'), 10) || 0;
				if (!pageId) {
					return;
				}
				var defaultId = parseInt($panel.find('.wi-reg-pages-panel__default-pick:checked').val(), 10) || 0;
				wiDefaultRegistrationUi.save(defaultId, wiDefaultRegistrationUi.collectActiveIds(), $note, { op: 'publish', page_id: pageId });
			});

			// "Create default pages" from the HC-artifact alarm: the host's explicit repair click.
			// One request that provisions the standard pages and repaints the panel from the answer.
			$panel.on('click', '.wi-reg-pages-panel__provision-defaults', function (e) {
				e.preventDefault();
				var $btn = $(this);
				// Read straight from the panel / global: getWebinarId(), getNonce() and ajaxUrl
				// live inside the wiDefaultRegistrationUi IIFE and are NOT in scope here.
				var webinarId = parseInt($btn.data('webinar-id'), 10) || parseInt($panel.data('webinar-id'), 10) || 0;
				var nonce = String($panel.data('nonce') || '');
				var postUrl = (window.WEBINARIGNITION && window.WEBINARIGNITION.ajaxurl) ? window.WEBINARIGNITION.ajaxurl : (window.ajaxurl || '');
				if (!postUrl || !webinarId || !nonce) {
					return;
				}
				$btn.prop('disabled', true);
				wiDefaultRegistrationUi.setNote($note, 'saving', wiGetTranslation('reg_provision_saving', 'Creating pages…'));
				$.post(postUrl, {
					action: 'wi_registration_pages_provision_defaults',
					webinar_id: webinarId,
					nonce: nonce
				}).done(function (resp) {
					var created = (resp && resp.data) ? (parseInt(resp.data.created, 10) || 0) : 0;
					// Only a real creation is success. created=0 comes back with success:true and an
					// explanatory message — painting that green and dropping the alarm block would
					// hide the repair hint until the next reload.
					if (resp && resp.success && resp.data && created > 0) {
						wiDefaultRegistrationUi.updatePanelRows(resp.data.pages || [], resp.data.attachable || []);
						if (resp.data.default) {
							wiDefaultRegistrationUi.applyDefault(resp.data.default);
						}
						// Die Blöcke unter der Liste kommen fertig vom Server; ohne Neuschreiben
						// stünde hier der Stand von vor dem Klick (Fund 7).
						if (typeof resp.data.stale_html === 'string') {
							wiDefaultRegistrationUi.renderStaleBlock(resp.data.stale_html);
						}
						if (typeof resp.data.paused_html === 'string') {
							wiDefaultRegistrationUi.renderPausedBlock(resp.data.paused_html);
						}
						if (resp.data.share_url) {
							$('#custom_registration_page-shareUrl-1').val(decodeURI(resp.data.share_url));
						}
						$panel.find('.wi-reg-pages-panel__notreg--artifact').remove();
						wiDefaultRegistrationUi.setNote($note, 'ok', resp.data.message || wiGetTranslation('reg_provision_done', 'Standard pages created.'));
					} else {
						wiDefaultRegistrationUi.setNote($note, 'error', (resp && resp.data && resp.data.message) ? resp.data.message : 'Could not create the pages.');
					}
				}).fail(function (xhr) {
					var msg = 'Could not create the pages.';
					if (xhr && xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message) {
						msg = xhr.responseJSON.data.message;
					}
					wiDefaultRegistrationUi.setNote($note, 'error', msg);
				}).always(function () {
					$btn.prop('disabled', false);
				});
			});

			$panel.on('click', '.wi-reg-pages-panel__attach-btn', function (e) {
				e.preventDefault();
				var pageId = parseInt($panel.find('.wi-reg-pages-panel__attach-select').val(), 10) || 0;
				if (!pageId) {
					wiDefaultRegistrationUi.setNote($note, 'error', wiGetTranslation('reg_attach_pick', 'Select a published page to attach.'));
					return;
				}
				var defaultId = parseInt($panel.find('.wi-reg-pages-panel__default-pick:checked').val(), 10) || 0;
				wiDefaultRegistrationUi.save(defaultId, wiDefaultRegistrationUi.collectActiveIds(), $note, { op: 'attach', page_id: pageId });
			});

			wiDefaultRegistrationUi.seedAttachOptionsFromDom();
			var wiRegOpenedInsertTab = false;
			var wiRegSearchTimer = null;
			$panel.on('input', '#wi-reg-pages-attach-query', function () {
				var term = $.trim($(this).val() || '');
				var all = $('#wi-reg-pages-attach-select').data('wiAttachAll') || [];
				wiDefaultRegistrationUi.renderAttachOptions(all);
				if (wiRegSearchTimer) {
					window.clearTimeout(wiRegSearchTimer);
				}
				wiRegSearchTimer = window.setTimeout(function () {
					wiDefaultRegistrationUi.searchCandidates(term);
				}, 250);
			});
			$panel.on('change', '#wi-reg-pages-attach-select', function () {
				wiDefaultRegistrationUi.updateAttachButton();
			});
			$panel.on('click', '.wi-reg-pages-panel__open-insert-btn', function (e) {
				e.preventDefault();
				var $sel = $('#wi-reg-pages-attach-select');
				var url = $(this).attr('data-edit-url') || $sel.find('option:selected').attr('data-edit-url') || '';
				if (!url) {
					return;
				}
				wiRegOpenedInsertTab = true;
				window.open(url, '_blank', 'noopener');
			});
			$(document).on('visibilitychange.wiRegInsert', function () {
				if (document.visibilityState !== 'visible' || !wiRegOpenedInsertTab) {
					return;
				}
				wiRegOpenedInsertTab = false;
				var term = $.trim($('#wi-reg-pages-attach-query').val() || '');
				if (term.length >= 2) {
					wiDefaultRegistrationUi.searchCandidates(term);
				}
			});

			wiRegPagesSyncDefaultState();
			var $initial = $panel.find('.wi-reg-pages-panel__default-pick:checked');
			if ($initial.length) {
				wiDefaultRegistrationUi.applyDefault(parseInt($initial.val(), 10));
			}
		}

		function wiDefaultRegistrationSidebarInit() {
			var $container = $('.wi_selected_pages_links_container');
			if (!$container.length) {
				return;
			}
			var $note = $container.find('.wi-reg-default-save-note');
			$container.on('click', '.wi_page_link', function (e) {
				e.stopPropagation();
			});
			$container.on('change', 'input[name=wi_sidebar_default_registration_page]', function () {
				var pageId = parseInt($(this).val(), 10);
				if (!pageId) {
					return;
				}
				wiDefaultRegistrationUi.applyDefault(pageId);
				wiDefaultRegistrationUi.saveDebounced(pageId, wiDefaultRegistrationUi.collectActiveIds(), $note);
			});
			$container.on('click', '.wi_webinar_preview_box', function (e) {
				if (e.target.localName === 'a' || (e.target.localName === 'i' && e.target.className === 'icon-external-link')) {
					return;
				}
				if (e.target.localName === 'button' || $(e.target).closest('.wi-reg-default-sc-warn').length) {
					return;
				}
				var $box = $(this);
				var $radio = $box.find('input[type=radio][name=wi_sidebar_default_registration_page]');
				if (!$radio.length || $radio.is(':checked')) {
					return;
				}
				$radio.prop('checked', true).trigger('change');
			});
			var $checked = $container.find('.wi_webinar_preview_box.checked input[name="wi_sidebar_default_registration_page"]');
			if ($checked.length) {
				wiDefaultRegistrationUi.applyDefault(parseInt($checked.val(), 10));
			}
		}

				function wiSetupChecklistInit() {
			var $box = $('#wi-setup-checklist');
			if (!$box.length) {
				return;
			}
			var webinarId = $box.data('webinar-id');
			var nonce = $box.data('nonce');
			var collapseNonce = $box.data('collapse-nonce') || '';
			var ajaxUrl = (window.WEBINARIGNITION && window.WEBINARIGNITION.ajaxurl) ? window.WEBINARIGNITION.ajaxurl : (window.ajaxurl || '');
			var $toggle = $box.find('.wi-setup-checklist__toggle');

			function wiSetupChecklistRequiredCounts() {
				var total = parseInt($box.data('required-total'), 10) || $box.find('.wi-setup-checklist__checkbox[data-wi-setup-group="required"]').length;
				var done = 0;
				$box.find('.wi-setup-checklist__checkbox[data-wi-setup-group="required"]').each(function () {
					var $cb = $(this);
					if ($cb.is(':checked')) {
						done++;
					}
				});
				var pct = total ? Math.round((done / total) * 100) : 0;
				return { done: done, total: total, pct: pct };
			}

			function wiSetupChecklistApplySpread(isComplete) {
				$box.find('.wi-setup-checklist__spread-tease').prop('hidden', !!isComplete);
				$box.find('.wi-setup-checklist__spread-complete').prop('hidden', !isComplete);
			}

			function wiSetupChecklistApplyProgress(done, total, pct, isComplete) {
				var complete = typeof isComplete === 'boolean' ? isComplete : (total > 0 && done >= total);
				var completeMessage = $box.data('complete-message') || '';
				$box.find('.wi-setup-checklist__progress').text(
					complete && completeMessage ? completeMessage : (done + ' of ' + total + ' done')
				);
				$box.find('.wi-setup-checklist__bar').attr({ 'aria-valuenow': done, 'aria-valuemax': total });
				$box.find('.wi-setup-checklist__bar-fill').css('width', pct + '%');
				$box.toggleClass('is-complete', complete);
				wiSetupChecklistApplySpread(complete);
			}

			function wiSetupChecklistSetCollapsed(collapsed, persist, slow) {
				if (collapsed) {
					$box.addClass('is-collapsed');
				} else {
					$box.removeClass('is-collapsed');
				}
				$toggle.attr('aria-expanded', collapsed ? 'false' : 'true');
				if (persist && ajaxUrl && webinarId && collapseNonce) {
					var persistFn = function () {
						$.post(ajaxUrl, {
							action: 'wi_setup_checklist_collapse',
							webinar_id: webinarId,
							collapsed: collapsed ? 1 : 0,
							nonce: collapseNonce
						});
					};
					if (slow && collapsed) {
						setTimeout(persistFn, 700);
					} else {
						persistFn();
					}
				}
			}

			function wiSetupChecklistAutoCollapseSlow() {
				setTimeout(function () {
					wiSetupChecklistSetCollapsed(true, true, true);
				}, 500);
			}

			function wiSetupChecklistSyncFromDom() {
				var counts = wiSetupChecklistRequiredCounts();
				wiSetupChecklistApplyProgress(counts.done, counts.total, counts.pct);
				$box.find('.wi-setup-checklist__item').each(function () {
					var $item = $(this);
					$item.toggleClass('is-done', $item.find('.wi-setup-checklist__check > .wi-setup-checklist__checkbox').is(':checked'));
				});
				$box.find('.wi-setup-checklist__subitem').each(function () {
					var $sub = $(this);
					$sub.toggleClass('is-done', $sub.find('.wi-setup-checklist__checkbox').is(':checked'));
				});
			}

			$toggle.on('click', function () {
				wiSetupChecklistSetCollapsed(!$box.hasClass('is-collapsed'), true);
			});

			$box.on('click', '.wi-setup-checklist__spread-copy', function () {
				var $input = $box.find('.wi-setup-checklist__spread-url');
				var url = $input.val() || $box.data('reg-url') || '';
				if (!url) {
					return;
				}
				if (navigator.clipboard && navigator.clipboard.writeText) {
					navigator.clipboard.writeText(url);
				} else {
					$input.trigger('focus').trigger('select');
					document.execCommand('copy');
				}
			});

			$box.on('change', '.wi-setup-checklist__checkbox', function () {
				if (window.wiPreflightAutoSyncing) {
					return;
				}
				var $cb = $(this);
				var stepId = $cb.data('wi-setup-step');
				var isDone = $cb.is(':checked');
				wiSetupChecklistSyncFromDom();
				if (!ajaxUrl || !webinarId || !nonce || !stepId) {
					return;
				}
				$.post(ajaxUrl, {
					action: 'wi_setup_checklist_save',
					webinar_id: webinarId,
					step_id: stepId,
					done: isDone ? 1 : 0,
					nonce: nonce
				}).done(function (resp) {
					if (resp && resp.success && resp.data && resp.data.auto_collapse) {
						wiSetupChecklistSetCollapsed(true, false);
					}
					wiSetupChecklistSyncFromDom();
				});
			});

			wiSetupChecklistSyncFromDom();
			window.wiSetupChecklistSyncFromDom = wiSetupChecklistSyncFromDom;
			window.wiSetupChecklistApplyProgress = wiSetupChecklistApplyProgress;
			window.wiSetupChecklistSetCollapsed = wiSetupChecklistSetCollapsed;
		}
		wiRegPagesPanelInit();
		wiDefaultRegistrationSidebarInit();
		wiSetupChecklistInit();

		$(document).on('click', '.wi-setup-checklist__cta', function (e) {
			var $cta = $(this);
			if ($cta.attr('target') === '_blank') {
				return;
			}
			var tab = $cta.data('wi-setup-tab') || '';
			var section = $cta.data('wi-setup-section') || '';
			var scroll = $cta.data('wi-setup-scroll') || '';
			if (!tab && !section && !scroll) {
				return;
			}
			e.preventDefault();
			wi_setupChecklistNavigate({ tab: tab, section: section, scroll: scroll });
		});

		//**** @CodeBasketClosed ****//
	});
	
})(jQuery);
