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
				alert('Please select a file first.');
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
					};
		
					$.post(ajaxurl, data, function (response_data) {
						window.location = wi_dashboardUrlAfterCreate(response_data);
					});
				});
		
				return false; // Prevent form submission immediately; handle it in .then()
			}
		
			// Fallback for non-cloneapp="new"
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
			};
			if ( $cloneapp === 'ailive' || $cloneapp === 'aievergreen' ) {
				data.wi_page_output_path = $( '#wi_page_output_path' ).val() || 'standard';
			}

			$.post(ajaxurl, data, function (response_data) {
				window.location = wi_dashboardUrlAfterCreate(response_data);
			});
		
			return false;
		});
		



		function wi_webinarsListUrl() {
			if (WEBINARIGNITION.url && WEBINARIGNITION.url.webinars_list) {
				return WEBINARIGNITION.url.webinars_list;
			}
			return (WEBINARIGNITION.url.admin_page || WEBINARIGNITION.url.dashboard);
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
			if (path === 'page_builder') {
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
					
							showCsvMappingUI(headers, filePath, previewRow);
						} else {
							alert(response.data.message || 'Failed to preview CSV.');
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

			function showCsvMappingUI(headers, filePath, previewRow) {
				headers.unshift('');
				previewRow.unshift('');
				const requiredFields = (WEBINARIGNITION.webinar_map_fields && WEBINARIGNITION.webinar_map_fields.length)
					? WEBINARIGNITION.webinar_map_fields
					: (WEBINARIGNITION.webinar_map_labels || []).map(function (label) {
						return { key: label, label: label };
					});
				let html = '<table><thead><tr><th>Field</th><th>CSV Column</th><th>First Row Value</th></tr></thead><tbody>';
			
				requiredFields.forEach(function (field) {
					const fieldKey = field.key || field.label || field;
					const fieldLabel = field.label || field.key || field;
					const guessedHeader = wiCsvGuessHeader(headers.slice(1), field);
					html += `<tr>
						<td><strong>${fieldLabel}</strong></td>
						<td>
							<select name="map[${fieldKey}]">` +
								headers.map((h, i) => {
									const isSelected = (h === fieldKey || h === fieldLabel || (guessedHeader && h === guessedHeader)) ? 'selected' : '';
									return `<option value="${h}" ${isSelected}>${h}</option>`;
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
					const previewValue = previewRow[previewIndex] || '';
			
					const fieldKey = $(this).attr('name').match(/\[(.*?)\]/)[1];
					$(`.preview-cell[data-field="${fieldKey}"]`).text(previewValue);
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
						alert('Please map at least one CSV column before importing.');
						return;
					}
					const needsEmail = requiredFields.some(function (field) {
						return (field.key || field.label || field) === 'optEmail';
					});
					if (needsEmail && !mapping.optEmail) {
						alert('Please map the E-Mail column before importing.');
						return;
					}
					console.log('mapping:', mapping);
					uploadCsvWithMapping(filePath, mapping);
				});
			}
			
			function uploadCsvWithMapping(filePath, mapping) {
				$.ajax({
					url: ajaxurl,
					type: 'POST',
					data: {
						action: 'reh_wi_handle_csv_upload_mapped',
						security: window.wiRegJS.ajax_nonce,
						id:$('input[name="webinarignition_webinar_id"]').val(),
						mapping: mapping,
						file: filePath
					},
					success: function(response) {
						if (response.success) {
							var stats = response.data || {};
							var imported = parseInt(stats.imported, 10) || 0;
							var skippedDup = parseInt(stats.skipped_duplicate, 10) || 0;
							var skippedEmpty = parseInt(stats.skipped_empty_email, 10) || 0;
							var skippedBad = parseInt(stats.skipped_malformed, 10) || 0;
							var msg = '';
							if (imported < 1) {
								msg = 'No new leads imported.';
							} else {
								msg = 'Imported ' + imported + ' lead(s) successfully.';
							}
							if (skippedDup > 0) {
								msg += ' ' + skippedDup + ' duplicate email(s) skipped.';
							}
							if (skippedEmpty > 0) {
								msg += ' ' + skippedEmpty + ' row(s) missing a valid email.';
							}
							if (skippedBad > 0) {
								msg += ' ' + skippedBad + ' malformed row(s) skipped.';
							}
							alert(msg.trim());
							window.location.reload();
						} else {
							var errMsg = (response.data && response.data.message) ? response.data.message : response.data;
							alert(errMsg || 'Failed to import CSV.');
						}
					},
					error: function(xhr) {
						var errMsg = 'Failed to import CSV.';
						if (xhr.responseJSON && xhr.responseJSON.data) {
							errMsg = xhr.responseJSON.data.message || xhr.responseJSON.data;
						}
						alert(errMsg);
						console.log(xhr);
					}
				});
			}
			// DELETE LEAD
			$(".delete_lead").on("click", function () {
				if (!wiConsoleCanDeleteLeads()) {
					alert(WEBINARIGNITION.translations.del_leads_admin_only || 'Only a site administrator can delete registrants. You can still import leads.');
					return false;
				}
				$ID = $(this).attr("lead_id");
				webinar_id = $('input[name="webinarignition_webinar_id"]').val();
				webinarignition_confirmation2($ID, webinar_id );

				return false;
			});

			function webinarignition_confirmation2($LEAD, $webinar_id) {
				var answer = confirm(WEBINARIGNITION.translations.delete_lead_confirm);
				if (answer) {
					var data = {
						action: "webinarignition_delete_lead",
						id: "" + $LEAD + "",
						webinar_id: "" + $webinar_id + "",
						security: wiConsoleLeadDeleteNonce(),
					};

					$.post(ajaxurl, data, function (results) {
						if (results && results.success) {
							$("#table_lead_" + $LEAD).fadeOut("fast");
							return;
						}
						var msg = (results && results.data && results.data.message) ? results.data.message : 'Something went wrong';
						alert(msg);
					}).fail(function (xhr) {
						alert(wiConsoleAjaxErrorMessage(xhr, 'Something went wrong'));
					});
				} else {
				}
			}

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
			$("#webinar_date, #webinar_start_time").trigger("change");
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

		window.webinarignition_saveIt = function (cbf, $sourceButton) {
			if (window.wiSavingInProgress) {
				return;
			}
			window.wiSavingInProgress = true;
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
					
					var formData = $("#editApp")
					.find("select, input, textarea") // Find all form elements
					.not("#additional_auto_time_template select") // Exclude select elements inside #additional_auto_time_template div
					.serializeArray();
					var webinarStatus = $("#webinar_status").prop("checked")
						? "published"
						: "draft";
					formData.push({ name: "webinar_status", value: webinarStatus });

					$.post(ajaxurl, formData, null, "json")
					.done(function (data) {
						// fix :: dirty-forms :: sync (clean)
						$(function () {
							$("form").areYouSure();
							$("form.dirty-check").areYouSure();
							$("form").areYouSure({
								message: WEBINARIGNITION.translations.changes_not_saved_warning,
							});
						});

						if (typeof cbf === "function") {
							cbf(data);
							window.wiSavingInProgress = false;
							wiSetSaveButtonsState("saved", $sourceButton);
						} else {
							window.onbeforeunload = null;
							$(window).off("beforeunload");
							window.onbeforeunload = function () {
								return null; // return null to avoid pop up
							};
							if (data && data.success && data.data && data.data.reload_required) {
								window.wiSavingInProgress = false;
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
							if (data && data.success && data.data && data.data.webinar) {
								wiHydrateSavedWebinar(data.data.webinar);
								wiApplyPostSaveAdminUi(data.data);
								window.wiSavingInProgress = false;
								wiSetSaveButtonsState("saved", $sourceButton);
							} else {
								window.wiSavingInProgress = false;
								wiSetSaveButtonsState("idle", $sourceButton);
								wiShowMasterSwitchNotice($( ".saveIt" ).first(), (data && data.data && data.data.message) || wiGetTranslation("save_error", "Could not save settings."), true);
							}
						}
					})
					.fail(function () {
						window.wiSavingInProgress = false;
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
			if( $( this ).hasClass( 'disabled-date-time' ) ) {
				alert(save_past_message);
			}else{
				wiStashReopenAfterSaveFromUi();
				webinarignition_saveIt(null, $( this ));
			}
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

		function wiTabNeedsPickerStack(tabId) {
			return tabId === "tab3" || tabId === "tab5" || $("#" + tabId + " .dp-date, #" + tabId + " .timepicker").length > 0;
		}

		function wiTabNeedsEditorStack(tabId) {
			return tabId === "tab3" || tabId === "tab5" || tabId === "tab6" || tabId === "tab8";
		}

		window.wiEnsurePickerStack = function (callback) {
			var cfg = window.wiLazyAssets || {};
			if (typeof window.Picker !== "undefined" || cfg.needsPicker === "1") {
				if (callback) {
					callback();
				}
				return Promise.resolve();
			}
			if (window.wiPickerStackLoading) {
				return window.wiPickerStackLoading.then(function () {
					if (callback) {
						callback();
					}
				});
			}
			var version = cfg.pickerVersion || "";
			window.wiPickerStackLoading = wiLoadScript(cfg.pickerJs, version)
				.then(function () { return wiLoadScript(cfg.pickerDateJs, version); })
				.then(function () { return wiLoadScript(cfg.pickerTimeJs, version); })
				.then(function () {
					if (callback) {
						callback();
					}
				})
				.catch(function () {
					window.wiPickerStackLoading = null;
				});
			return window.wiPickerStackLoading;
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
				if (callback) {
					callback();
				}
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

		function wiInitPickatimeFieldsInTab(tabId) {
			if (!wiTabNeedsPickerStack(tabId)) {
				return;
			}
			window.wiEnsurePickerStack(function () {
				if (typeof $.fn.pickatime !== "function") {
					return;
				}
				var $wi_timepickers = $("#" + tabId + " .timepicker").not("[data-wi-nopickatime]");
				if (!$wi_timepickers.length || $wi_timepickers.first().data("pickatime")) {
					return;
				}
				var time_format = $wi_timepickers.data("time-format");
				$wi_timepickers.pickatime({
					format: time_format === "H" ? "H:i" : "h:i A",
					formatSubmit: "hh:i A",
					editable: true,
					interval: 1,
					clear: "",
				});
				$(document).trigger("wi:pickatime-init-done");
			});
		}

		// when the URL already has ?wi_editor=1 (perf gate, see class-admin-scripts.php). Without
		// that param wp.editor never becomes available, no matter how long we wait. This does a
		// one-time reload adding the param (and the current tab) so the server sends the TinyMCE
		// stack; afterwards wi_editor=1 stays in the URL so every further tab switch works without
		// another reload. Guarded so we only ever reload once per page view.
		function wiLoadEditorStackFor(tabId, sectionId) {
			if (window.wiEditorStackReloadTriggered) {
				return false;
			}
			if (window.wiEditorHostUseLite && window.wiEditorHostUseLite()) {
				wiInitLiteEditorsIn(tabId);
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
			function wiRunLazyEditorInit() {
				if (window.wiSharedEditor && typeof window.wiSharedEditor.setupTab === "function") {
					if (typeof wp === "undefined" || !wp.editor || typeof wp.editor.initialize !== "function") {
						var wiHasEditorParam = false;
						try {
							wiHasEditorParam = new URL(window.location.href).searchParams.get('wi_editor') === '1';
						} catch (wiEditorParamErr) {}
						if (!wiHasEditorParam && retries >= 2) {
							wiLoadEditorStackFor(tabId);
							return;
						}
						var wiEditorRetryMax = wiHasEditorParam ? 60 : 12;
						if (retries < wiEditorRetryMax) {
							window.setTimeout(function () { wiInitLazyEditorsIn(tabId, retries + 1); }, 100);
							return;
						}
						if (!wiHasEditorParam) {
							wiLoadEditorStackFor(tabId);
						}
						return;
					}
					window.wiSharedEditor.setupTab(tabId);
					return;
				}
				if (window.wiEditorHostUseLite && window.wiEditorHostUseLite()) {
					wiInitLiteEditorsIn(tabId);
					return;
				}
				wiLoadEditorStackFor(tabId);
			}
			if (window.wiSharedEditor && typeof window.wiSharedEditor.setupTab === "function") {
				wiRunLazyEditorInit();
				return;
			}
			if (wiTabNeedsEditorStack(tabId) || $lazyEditors.length) {
				if (window.wiEditorHostUseLite && window.wiEditorHostUseLite()) {
					window.wiEnsureSharedEditorStack(wiRunLazyEditorInit);
					return;
				}
				wiRunLazyEditorInit();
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
			function wiAfterTabAssets() {
				wiInitPickatimeFieldsInTab(tabId);
				wiInitColorPickersIn(tabId);
				wiInitLazyEditorsIn(tabId);
			}
			if (wiTabNeedsPickerStack(tabId)) {
				window.wiEnsurePickerStack(wiAfterTabAssets);
			} else {
				wiAfterTabAssets();
			}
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
				checkIfMovedForward()
					.then(function(isFuture) {
						if ( isFuture === null ) {
							// Do not lock save on transport/parse ambiguity.
							$('#saveIt').removeClass('disabled-date-time');
							return;
						}
						originalValues = {
							date: $("[name='webinar_date']").val() || $("[name='webinar_date_submit']").val() || "",
							time: wiReadCurrentTime(),
							timezone: $("[name='webinar_timezone']").val()
						};
						if (isFuture) {
						$('#date-change-message').remove();
						$('#saveIt').removeClass('disabled-date-time');
						$( ".webinarStatusFirst[data-wi-webinar-switch='countdown']" ).trigger( "click" );
					} else {
						$('#date-change-message').remove();
						$('#saveIt').addClass('disabled-date-time');
					}
					})
					.catch(function(error) {
						console.error('Error checking webinar time:', error);
						$('#saveIt').removeClass('disabled-date-time');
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
					alert("Re-notification could not be started.");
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

		// A046: exclude HTML5 time inputs (data-wi-nopickatime=1) from pickatime init.
		var $wi_timepickers = $(".timepicker").not('[data-wi-nopickatime]');
		if ( $wi_timepickers.length && typeof $.fn.pickatime === "function" ) {
			var time_format = $wi_timepickers.data("time-format");
			$wi_timepickers.pickatime({
				format: time_format === "H" ? "H:i" : "h:i A",
				formatSubmit: "hh:i A",
				editable: true,
				interval: 1,
				clear: "",
				onSet: function () {
					var chosenTime = this.get("select"),
						elementId = this.get("id");
					var $picker_1_elem = $("#email_notiff_time_1");

					if ($picker_1_elem.length && elementId === "webinar_start_time") {
						let date = new Date();
						date.setHours(chosenTime.hour, chosenTime.mins);

						//day-before
						var $picker_1 = $("#email_notiff_time_1").pickatime("picker");
						$picker_1.set("select", [chosenTime.hour, chosenTime.mins]);

						//hour-before
						var $picker_2 = $("#email_notiff_time_2").pickatime("picker");
						var $picker_2Date = new Date(date.getTime());
						$picker_2Date.setHours(date.getHours() - 1);
						$picker_2.set("select", [
							$picker_2Date.getHours(),
							$picker_2Date.getMinutes(),
						]);

						//live hour
						var $picker_3 = $("#email_notiff_time_3").pickatime("picker");
						$picker_3.set("select", [chosenTime.hour, chosenTime.mins]);

						//hour-after
						var $picker_4 = $("#email_notiff_time_4").pickatime("picker");
						var $picker_4Date = new Date(date.getTime());
						$picker_4Date.setHours(date.getHours() + 1);
						$picker_4.set("select", [
							$picker_4Date.getHours(),
							$picker_4Date.getMinutes(),
						]);

						//day-after
						var $picker_5 = $("#email_notiff_time_5").pickatime("picker");
						$picker_5.set("select", [chosenTime.hour, chosenTime.mins]);
					}
				},
			});
		}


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

		function wi_lastOpenedSection() {
			// Select the element that has an editsection attribute equal to sectionId
			const sectionId = wiStorageUtil.get("wi_lastOpenedSection");
			if(!isLocalStorageAvailable || !sectionId) return;

			const section = $('[editsection="' + sectionId + '"]');
			if(!section.length) return;
			$("#" + sectionId).slideToggle();
			section.addClass("editableSectionHeading_open");
			// tackle icon
			section
			  .find(".toggleIcon")
			  .toggleClass("icon-chevron-up icon-chevron-down");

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
				$status.text(label ? ("Using default — " + label) : "Using default thank-you page");
			} else if (label) {
				$status.text("Using custom — " + label);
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
				$btn.text("Copied!");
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
		function wiShowMasterSwitchNotice($source, message, isError) {
			var $slot = $("#wi-master-switch-confirm");
			if ($slot.length) {
				$slot
					.stop(true, true)
					.removeClass("wi-master-switch-confirm--ok wi-master-switch-confirm--error")
					.addClass(isError ? "wi-master-switch-confirm--error" : "wi-master-switch-confirm--ok")
					.text(message)
					.show();
				window.setTimeout(function () {
					$slot.fadeOut(300, function () {
						$slot.text("").show().removeClass("wi-master-switch-confirm--ok wi-master-switch-confirm--error");
					});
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
					var errMsg = "Network error — could not update webinar status.";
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
					$("#settings_language")
						.prop("disabled", false)
						.find("option")
						.prop("disabled", false);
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
		var tz = jstz.determine_timezone();
		var tzname = tz.timezone.olson_tz;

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

			$(document).on('click', '.optionSelector', function (e) {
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

		function resetPickadateSelection(phpDateFormat) {
			if ($(".createWrapper").length) {
				// HTML5 date input on Create page — no Pickadate widget.
				if ( ! $(".dp-date").length ) { return; }
				var $input = $(".dp-date").first();
				var picker = $input.pickadate("picker");
				if ( ! picker ) { return; }
				var selectedDate = picker.get("select");
				if ( ! selectedDate || ! selectedDate.obj ) { return; }
				var selectedDateObject = new Date(selectedDate.obj.getTime());
				var disp = $input.attr("data-wi-pickadate-display") || "yyyy-mm-dd";
				picker.component.settings.format = disp;
				picker.set("select", selectedDateObject);
			}
		}

		function resetPickatimeSelection(time_format) {
			// Guard: no Pickatime on Create page (HTML5 time input is used instead).
			if ( ! $(".timepicker").length || typeof $(".timepicker").pickatime !== 'function' ) {
				return;
			}
			var $input = $(".timepicker").pickatime(),
				picker = $input.pickatime("picker");
			if ( ! picker ) { return; }
			selectedTime = picker.get("select");

			$.post(
				ajaxurl,
				{
					action: "webinarignition_ajax_convert_wp_to_js_time_format",
					security: wp_nonce,
					time_format: time_format,
				},
				function (response) {
					picker.component.settings.format = response.data.time_format;
					picker.set("select", [selectedTime.hour, selectedTime.mins]);
				}
			);
		}

		function updateTimeFormat() {
			// Get the selected time format input
			var selectedFormat = $('input[name="time_format"]:checked');
			if (selectedFormat.length) {
				var newVal = selectedFormat.val();
				var examplePreview = selectedFormat.siblings(".format-i18n").text();
				$('input[name="time_format_custom"]').val(newVal);
				$("#time_format_preview").text(examplePreview);
	
				if ($(".createWrapper").length) {
					resetPickatimeSelection(newVal);
				}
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

						if (formatVal && $(".createWrapper").length) {
							resetPickadateSelection(formatVal);
						}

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
			var select_element = $(this);
			var locale = this.value;

			var default_date_radio_label = $("#default_date_radio_label");

			// Guard: Pickadate/Pickatime only exist on the Settings page, not on Create (HTML5 inputs).
			var date_picker = null, selectedDateDateObject = null;
			var time_picker = null;
			if ( $(".dp-date").length ) {
				var $input = $(".dp-date").pickadate();
				date_picker = $input.pickadate("picker");
				if ( date_picker ) {
					var selectedDate = date_picker.get("select");
					if ( selectedDate && selectedDate.obj ) {
						selectedDateDateObject = new Date(selectedDate.obj.getTime());
					}
				}
			}
			var default_time_radio_label = $("#default_time_radio_label");
			if ( $(".timepicker").length && typeof $(".timepicker").pickatime === 'function' ) {
				var $timeInput = $(".timepicker").pickatime();
				time_picker = $timeInput.pickatime("picker");
				if ( time_picker ) {
					selectedTime = time_picker.get();
				}
			}

			$.post(
				ajaxurl,
				{
					action: "webinarignition_ajax_get_date_in_chosen_language",
					security: wp_nonce,
					locale: locale,
				},
				function (response) {
					if (response.data === "downloaded") {
						select_element.trigger("change");
						return;
					}

					$(".dp-date").each(function () {
						var $in = $(this);
						var pickerInst = $in.pickadate("picker");
						if (!pickerInst) {
							return;
						}
						var disp = $in.attr("data-wi-pickadate-display") || "mm-dd-yyyy";
						pickerInst.component.settings.format = disp;
						pickerInst.component.settings.monthsFull = response.data.monthsFull;
						pickerInst.component.settings.weekdaysFull = response.data.weekdaysFull;
						pickerInst.component.settings.weekdaysShort = response.data.weekdaysShort;
					});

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

					default_date_radio_label
						.find(".date-time-text")
						.text(response.data.date_in_chosen_locale);
					// $('span#date_format_preview').text( response.data['date_in_chosen_day_' + day_string + '_locale'] + ' ' + response.data.date_in_chosen_locale );
					$("strong.preview_text").text(response.data.preview_text);
					$("span.date-time-text.date-time-custom-text").text(
						response.data.custom_text
					);
					default_date_radio_label
						.find("code")
						.text(response.data.php_date_format);
					default_date_radio_label
						.find('input[name="date_format"]')
						.val(response.data.php_date_format)
						.prop("checked", true);
					$('input[name="date_format_custom"]').val(
						response.data.php_date_format
					);
					// $('input[name="date_format_custom_new"]').val(
					// 	response.data.php_date_format
					// );
					if ( date_picker && selectedDateDateObject ) {
						date_picker.set("select", selectedDateDateObject);
					}
					$('input[name="wi_show_day"]').trigger("change");

					$('input[name="time_format"]').each(function() {
						if ($(this).val() === response.data.php_time_format) {
							$(this).prop("checked", true);
							$(this).parent().parent().prependTo('.wi-create-time-format');
						}
					});
					$("span#time_format_preview").text(
						response.data.time_in_chosen_locale
					);
					if ( time_picker ) {
						time_picker.component.settings.format = response.data.js_time_format;
						time_picker.set("select", [selectedTime.hour, selectedTime.mins]);
					}
					$('input[name="time_format_custom"]').val(
						response.data.php_time_format
					);
					$("#settings_language")
						.val("yes");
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
		//apply language settings on load
		$("#applang").trigger("change");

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
				var toastMsg = ( wi18n.event_datetime_saved || 'Event saved — Display:' )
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

			// --- Exclude the HTML5 time input from pickatime init ---
			// pickatime is initialised on .timepicker; our input has data-wi-nopickatime=1.
			// Re-run after potential late pickatime init to ensure exclusion.
			$( document ).on( 'wi:pickatime-init-done', function () {
				var $h5 = $( '#webinar_start_time[data-wi-nopickatime]' );
				if ( $h5.length && $h5.data( 'pickatime' ) ) {
					try { $h5.pickatime( 'stop' ); } catch (e) {}
				}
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
				$h.text(wiMailNotifFormat(t.reminder_title_format || 'Reminder #%1$d — %2$s', [num, suffix]));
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
			});
			$otherBtns.on('click', function () {
				var val = $(this).data('wi-create-type');
				if (!val) {
					return;
				}
				$select.val(val).trigger('change');
				wiSyncCreateCards(val);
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
				});
			}
			wiSyncCreateCards($select.val());
			$select.on('change', function () {
				wiSyncCreateCards($(this).val());
			});
		}());


		var wiDefaultRegistrationUi = (function () {
			var saveTimer = null;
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
					$('.custom_registration_page-webinarPreviewLinkDefaultHolder-1').attr('href', url);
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

			function updatePanelRows(pages) {
				var $panel = $('#wi-reg-pages-panel');
				if (!$panel.length || !pages || !pages.length) {
					return;
				}
				pages.forEach(function (row) {
					var $row = $panel.find('.wi-reg-pages-panel__row[data-page-id="' + row.id + '"]');
					if (!$row.length) {
						return;
					}
					$row.find('.wi-reg-pages-panel__active-cb').prop('checked', !!row.is_active);
					$row.toggleClass('is-active', !!row.is_active).toggleClass('is-draft', !row.is_active);
					$row.find('.wi-reg-pages-panel__status').text(row.is_active ? 'Live' : 'Draft');
					$row.find('.wi-reg-pages-panel__default-pick').prop('disabled', !row.is_active);
					if (row.is_default) {
						$row.find('.wi-reg-pages-panel__default-pick').prop('checked', true);
						$row.addClass('is-default');
					} else {
						$row.removeClass('is-default');
					}
				});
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

			function save(defaultId, activeIds, $noteEl) {
				var webinarId = getWebinarId();
				var nonce = getNonce();
				if (!ajaxUrl || !webinarId || !nonce) {
					return;
				}
				defaultId = parseInt(defaultId, 10);
				activeIds = activeIds || collectActiveIds();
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

				var $panel = $('#wi-reg-pages-panel');
				var $sidebar = $('.wi_selected_pages_links_container');
				if ($panel.length) {
					$panel.addClass('is-saving');
				}
				if ($sidebar.length) {
					$sidebar.addClass('is-saving');
				}
				wiRegDefaultSetNote($noteEl, 'saving', wiGetTranslation('reg_default_save_saving', 'Saving default page…'));

				$.post(ajaxUrl, {
					action: 'wi_registration_pages_usage_save',
					webinar_id: webinarId,
					active_page_ids: activeIds,
					default_page_id: defaultId,
					nonce: nonce
				}).done(function (resp) {
					if (resp && resp.success && resp.data) {
						updatePanelRows(resp.data.pages || []);
						if (resp.data.default) {
							applyDefault(resp.data.default);
						} else if (defaultId) {
							applyDefault(defaultId);
						}
						if (resp.data.share_url) {
							$('#custom_registration_page-shareUrl-1').val(decodeURI(resp.data.share_url));
							$('.custom_registration_page-webinarPreviewLinkDefaultHolder-1').attr('href', resp.data.share_url);
						}
						wiRegDefaultSetNote($noteEl, 'ok', wiGetTranslation('reg_default_save_saved', 'Default registration page saved. No need to use Save & Update above.'));
					} else {
						wiRegDefaultSetNote($noteEl, 'error', (resp && resp.data && resp.data.message) ? resp.data.message : 'Could not save registration page choice.');
					}
				}).fail(function () {
					wiRegDefaultSetNote($noteEl, 'error', 'Could not save registration page choice.');
				}).always(function () {
					$panel.removeClass('is-saving');
					$sidebar.removeClass('is-saving');
				});
			}

			function saveDebounced(defaultId, activeIds, $noteEl) {
				if (saveTimer) {
					window.clearTimeout(saveTimer);
				}
				saveTimer = window.setTimeout(function () {
					save(defaultId, activeIds, $noteEl);
				}, 300);
			}

			return {
				applyDefault: applyDefault,
				save: save,
				saveDebounced: saveDebounced,
				collectActiveIds: collectActiveIds,
				updatePanelRows: updatePanelRows,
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
					$row.find('.wi-reg-pages-panel__status').text(active ? 'Live' : 'Draft');
					$row.find('.wi-reg-pages-panel__default-pick').prop('disabled', !active);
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
				wiDefaultRegistrationUi.saveDebounced(defaultId, wiDefaultRegistrationUi.collectActiveIds(), $note);
			});

			$panel.on('change', '.wi-reg-pages-panel__default-pick', function () {
				var $radio = $(this);
				var $row = $radio.closest('.wi-reg-pages-panel__row');
				$row.find('.wi-reg-pages-panel__active-cb').prop('checked', true);
				wiRegPagesSyncDefaultState();
				wiDefaultRegistrationUi.applyDefault(parseInt($radio.val(), 10));
				wiDefaultRegistrationUi.saveDebounced(parseInt($radio.val(), 10), wiDefaultRegistrationUi.collectActiveIds(), $note);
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
