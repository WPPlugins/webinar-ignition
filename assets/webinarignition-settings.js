(function($) {
	$(document).on('ready', function() {
		var urlParam = function(name){
			var results = new RegExp('[\?&]' + name + '=([^&#]*)').exec(window.location.href);
			if (results==null) {
				return null;
			}
			return decodeURI(results[1]) || 0;
		}

		var activeTab = ( urlParam( 'tab' ) ) ? urlParam( 'tab' ) : 'general' ;

		/* ================================================= */
		/* General Settings.
		/* ================================================= */
		if ( 'general' === activeTab ) {
			var affiliate_button_text = window?.WEBINARIGNITION?.settings?.general_settings?.affiliate_button_text;
			var powered_by_button_text = window?.WEBINARIGNITION?.settings?.general_setting?.powered_by_button_text;
			var powered_by_text_alert = window?.WEBINARIGNITION?.settings?.general_setting?.powered_by_text_alert;
			$('.color_picker').wpColorPicker();
			const show_hide_branding_settings = $('#show_hide_branding_settings');
			$(":checkbox").on('change', function () {
				if (this.checked) {
					this.value = 1;
				} else {
					this.value = '';
				}
			});
			$('#webinarignition_show_footer_branding').on('change', function (e) {
				if (this.checked) {
					show_hide_branding_settings.show();
				} else {
					show_hide_branding_settings.hide();
				}
			});
			const $webinarignition_affiliate_link = $('input#webinarignition_affiliate_link');
			const $webinarignition_affiliate_link_val_before = $('input#webinarignition_affiliate_link').val();
			$webinarignition_affiliate_link.on("blur", function () {
					const $webinarignition_affiliate_link_val = $('input#webinarignition_affiliate_link').val();

					if ($webinarignition_affiliate_link_val.length && $webinarignition_affiliate_link_val.indexOf("https://r.freemius.com") < 0) {
						alert(affiliate_button_text);

					if ($webinarignition_affiliate_link_val_before.indexOf("https://r.freemius.com") < 0) {
						$webinarignition_affiliate_link.val('');
					} else {
						$webinarignition_affiliate_link.val($webinarignition_affiliate_link_val_before);
					}
				}
			});
			var $webinarignition_branding_text = $('input#webinarignition_branding_copy');
			var acceptedWords = /Webinarignition|WebinarIgnition|webinarignition/;
			$webinarignition_branding_text.on("blur", function () {
			const $webinarignition_branding_text_val = $('input#webinarignition_branding_copy').val();
			if ($webinarignition_branding_text_val.length && !acceptedWords.test($webinarignition_branding_text_val)) {
				alert(powered_by_text_alert);
				$webinarignition_branding_text.val(powered_by_button_text);
			}
			});

			$(document).on('change', '#webinarignition_registration_auto_login', function (e) {
				if ($(this).is(':checked')) {
					$('#wi-auto-login-password-email, #wi-use-webinar-cookie-row').slideDown();
				} else {
					$('#wi-auto-login-password-email, #wi-use-webinar-cookie-row').slideUp();
				}
			});

			$('#wi-auto-login-password-email').trigger('change');
		}

		/* ================================================= */
		/* Email Settings.
		/* ================================================= */
		if ( 'email-templates' === activeTab ) {
			var media_uploader_title = window?.WEBINARIGNITION?.settings?.email_settings?.media_upload_title;
			var media_updater_title = window?.WEBINARIGNITION?.settings?.email_settings?.media_update_title;
			var livePreviewConfig = window?.WEBINARIGNITION?.settings?.email_settings?.live_preview || {};
			var themeColorsConfig = window?.WEBINARIGNITION?.settings?.email_settings?.theme_colors || {};
			var wiEmailThemeColorsApplying = false;
			var livePreviewTimer = null;
			var livePreviewRequest = null;

			const form = $('#emailSettingsForm');
			const header_img_settings_container = $('#headerImgSettingsCont');
			const show_hide_header_settings = $('#show_hide_header_settings');
			const previewFrame = $('#wi-email-live-preview-frame');

			const previewViewport = $('#wi-email-live-preview-viewport');
			const previewDeviceButtons = $('.wi-email-preview-device-btn');

			function wiEmailNormalizeHex(hex) {
				if (!hex) {
					return '';
				}
				return String(hex).trim().toLowerCase();
			}

			function wiEmailRefreshPaletteSwatchActiveStates() {
				$('.wi-email-palette-swatches').each(function() {
					var $row = $(this);
					var fieldName = $row.data('wi-email-field');
					var $input = form.find('input.color_picker[name="' + fieldName + '"]');
					var current = wiEmailNormalizeHex($input.val());
					$row.find('.wi-email-palette-swatch').each(function() {
						var $swatch = $(this);
						var match = wiEmailNormalizeHex($swatch.data('color')) === current;
						$swatch.toggleClass('is-active', match);
					});
				});
			}

			function wiEmailRefreshColorPickersFromInputs() {
				form.find('input.color_picker').each(function() {
					var $input = $(this);
					var fieldName = $input.attr('name');
					var hex = $input.val();
					if (!fieldName || !hex) {
						return;
					}
					wiSetEmailColorField(fieldName, hex);
				});
			}

			function wiEmailFlushColorPickersForSubmit() {
				form.find('input.color_picker').each(function() {
					var $input = $(this);
					var picker = $input.data('wp-wpColorPicker');
					if (picker && picker.color) {
						$input.val(picker.color.toString());
					}
				});
			}

			function wiSetEmailColorField(fieldName, hex) {
				var $input = form.find('input.color_picker[name="' + fieldName + '"]');
				if (!$input.length || !hex) {
					return;
				}
				$input.val(hex);
				if ($input.hasClass('wp-color-picker')) {
					try {
						$input.wpColorPicker('color', hex);
					} catch (e) {
						$input.trigger('change');
					}
				}
			}

			function wiSetEmailFormField(fieldName, value) {
				var $input = form.find('[name="' + fieldName + '"]');
				if (!$input.length || value === undefined || value === null || value === '') {
					return;
				}
				$input.val(value);
			}

			function wiApplyEmailStyleMap(map) {
				if (!map) {
					return;
				}
				wiEmailThemeColorsApplying = true;
				$.each(map, function(fieldName, value) {
					if (form.find('input.color_picker[name="' + fieldName + '"]').length) {
						wiSetEmailColorField(fieldName, value);
					} else {
						wiSetEmailFormField(fieldName, value);
					}
				});
				wiEmailThemeColorsApplying = false;
			}

			function wiEmailPauseThemeColorSync() {
				var $sync = $('#webinarignition_email_sync_site_editor_colors');
				if ($sync.length && $sync.is(':checked')) {
					$sync.prop('checked', false);
					$('#wi-email-theme-colors-sync-paused').show();
				}
			}

			function wiFetchAndApplySiteEditorEmailColors() {
				var applyAction = themeColorsConfig.apply_action || 'wi_email_apply_site_editor_colors';
				if (!livePreviewConfig.nonce) {
					wiApplyEmailStyleMap(themeColorsConfig.map || {});
					wiScheduleEmailLivePreview();
					return $.Deferred().resolve().promise();
				}
				return $.post(ajaxurl, {
					action: applyAction,
					nonce: livePreviewConfig.nonce
				}).done(function(response) {
					if (response && response.success && response.data && response.data.map) {
						themeColorsConfig.map = response.data.map;
						if (response.data.sync_enabled) {
							$('#webinarignition_email_sync_site_editor_colors').prop('checked', true);
							$('#wi-email-theme-colors-sync-paused').hide();
						}
						wiApplyEmailStyleMap(response.data.map);
						wiScheduleEmailLivePreview();
					}
				});
			}

			$('#wi-email-apply-site-editor-colors').on('click', function() {
				var $btn = $(this);
				$btn.prop('disabled', true);
				wiFetchAndApplySiteEditorEmailColors().always(function() {
					$btn.prop('disabled', false);
				});
			});

			$('#webinarignition_email_sync_site_editor_colors').on('change', function() {
				if ($(this).is(':checked')) {
					$('#wi-email-theme-colors-sync-paused').hide();
					wiFetchAndApplySiteEditorEmailColors();
				}
			});

			$(document).on('click', '.wi-email-palette-swatch', function() {
				var $swatch = $(this);
				var color = $swatch.data('color');
				var fieldName = $swatch.closest('.wi-email-palette-swatches').data('wi-email-field');
				if (!fieldName || !color) {
					return;
				}
				wiEmailThemeColorsApplying = true;
				wiSetEmailColorField(fieldName, color);
				wiEmailThemeColorsApplying = false;
				wiEmailPauseThemeColorSync();
				wiEmailRefreshPaletteSwatchActiveStates();
				wiScheduleEmailLivePreview();
			});


			function wiSetEmailPreviewDevice(device) {
				var mode = device === 'mobile' ? 'mobile' : 'desktop';
				previewViewport
					.removeClass('wi-email-preview-view-desktop wi-email-preview-view-mobile')
					.addClass(mode === 'mobile' ? 'wi-email-preview-view-mobile' : 'wi-email-preview-view-desktop');
				previewDeviceButtons.each(function() {
					var isActive = $(this).data('wi-preview-device') === mode;
					$(this).toggleClass('is-active', isActive).attr('aria-pressed', isActive ? 'true' : 'false');
				});
				try {
					sessionStorage.setItem('wiEmailPreviewDevice', mode);
				} catch (e) {}
			}

			previewDeviceButtons.on('click', function() {
				wiSetEmailPreviewDevice($(this).data('wi-preview-device'));
			});

			try {
				var savedDevice = sessionStorage.getItem('wiEmailPreviewDevice');
				if (savedDevice) {
					wiSetEmailPreviewDevice(savedDevice);
				}
			} catch (e) {}

			const previewDock = $('#wi-email-preview-dock');
			const previewPanel = $('#wi-email-live-preview-panel');
			const previewOverlay = $('#wi-email-preview-overlay');
			const previewOverlayBody = $('#wi-email-preview-overlay-body');
			const previewFab = $('#wi-email-preview-fab');
			const wiEmailPreviewOverlayBp = 1200;
			var wiEmailPreviewResizeTimer = null;

			function wiEmailPreviewIsOverlayMode() {
				return window.innerWidth < wiEmailPreviewOverlayBp;
			}

			function wiEmailPreviewDockPanel() {
				if (previewPanel.length && previewDock.length && !previewPanel.parent().is(previewDock)) {
					previewPanel.appendTo(previewDock);
				}
			}

			function wiEmailPreviewCloseOverlay() {
				wiEmailPreviewDockPanel();
				previewOverlay.removeClass('is-open').attr('aria-hidden', 'true');
				previewFab.attr('aria-expanded', 'false');
				$('body').removeClass('wi-email-preview-overlay-open');
			}

			function wiEmailPreviewOpenOverlay() {
				if (!wiEmailPreviewIsOverlayMode()) {
					return;
				}
				previewPanel.appendTo(previewOverlayBody);
				previewOverlay.addClass('is-open').attr('aria-hidden', 'false');
				previewFab.attr('aria-expanded', 'true');
				$('body').addClass('wi-email-preview-overlay-open');
			}

			function wiEmailPreviewLayoutSync() {
				if (wiEmailPreviewIsOverlayMode()) {
					previewFab.show();
				} else {
					wiEmailPreviewCloseOverlay();
				}
			}

			previewFab.on('click', function() {
				wiEmailPreviewOpenOverlay();
			});

			$('.wi-email-preview-overlay-close, .wi-email-preview-overlay-backdrop').on('click', function() {
				wiEmailPreviewCloseOverlay();
			});

			$(document).on('keydown.wiEmailPreviewOverlay', function(e) {
				if (e.key === 'Escape') {
					wiEmailPreviewCloseOverlay();
				}
			});

			$(window).on('resize.wiEmailPreviewOverlay', function() {
				clearTimeout(wiEmailPreviewResizeTimer);
				wiEmailPreviewResizeTimer = setTimeout(wiEmailPreviewLayoutSync, 150);
			});

			wiEmailPreviewLayoutSync();

			function wiOpenEmailFullPreview(e) {
				if (e && e.preventDefault) {
					e.preventDefault();
				}
				var $link = $('#wi-email-open-full-preview');
				var previewUrl = $link.data('preview-url') || $link.attr('href');
				if (!previewUrl || previewUrl === '#' || !form.length) {
					return false;
				}

				if (typeof tinymce !== 'undefined') {
					var signatureEditorSave = tinymce.get('webinarignition_email_signature');
					if (signatureEditorSave) {
						signatureEditorSave.save();
					}
				}

				var previewTarget = 'wi-email-full-preview-' + Date.now();
				var previewWindow = window.open('', previewTarget);
				if (!previewWindow) {
					return false;
				}

				var $postForm = $('<form>', {
					method: 'post',
					action: previewUrl,
					target: previewTarget
				});

				$postForm.append($('<input>', {
					type: 'hidden',
					name: 'preview-webinarignition-template',
					value: 'true'
				}));

				form.find('input, select, textarea').each(function() {
					var $field = $(this);
					var name = $field.attr('name');
					if (!name) {
						return;
					}
					var type = ($field.attr('type') || '').toLowerCase();
					if (type === 'file' || type === 'submit' || type === 'button') {
						return;
					}
					if (type === 'checkbox' || type === 'radio') {
						if (!$field.is(':checked')) {
							return;
						}
					}
					$postForm.append($('<input>', {
						type: 'hidden',
						name: name,
						value: $field.val()
					}));
				});

				$postForm.css('display', 'none').appendTo('body');
				$postForm[0].submit();
				setTimeout(function() {
					$postForm.remove();
				}, 1000);
				return false;
			}

			$('#wi-email-open-full-preview').on('click', wiOpenEmailFullPreview);


			function wiGetEmailPreviewScroll() {
				var frameEl = previewFrame[0];
				if (!frameEl || !frameEl.contentWindow) {
					return { top: 0, left: 0 };
				}
				try {
					var doc = frameEl.contentDocument || frameEl.contentWindow.document;
					var el = doc.scrollingElement || doc.documentElement || doc.body;
					return {
						top: el ? el.scrollTop : 0,
						left: el ? el.scrollLeft : 0
					};
				} catch (e) {
					return { top: 0, left: 0 };
				}
			}

			function wiRestoreEmailPreviewScroll(scrollPos) {
				var frameEl = previewFrame[0];
				if (!frameEl || !frameEl.contentWindow || !scrollPos) {
					return;
				}
				try {
					var doc = frameEl.contentDocument || frameEl.contentWindow.document;
					var el = doc.scrollingElement || doc.documentElement || doc.body;
					if (el) {
						el.scrollTop = scrollPos.top;
						el.scrollLeft = scrollPos.left;
					}
				} catch (e) {}
			}

			function wiRefreshEmailLivePreview() {
				if (!previewFrame.length || !livePreviewConfig.action || !livePreviewConfig.nonce) {
					return;
				}

				if (livePreviewRequest && livePreviewRequest.abort) {
					livePreviewRequest.abort();
				}

				if (typeof tinymce !== 'undefined') {
					var signatureEditorSave = tinymce.get('webinarignition_email_signature');
					if (signatureEditorSave) {
						signatureEditorSave.save();
					}
				}

				var savedScroll = wiGetEmailPreviewScroll();
				previewFrame.css('opacity', '0.55');
				livePreviewRequest = $.post(ajaxurl, form.serialize() + '&action=' + encodeURIComponent(livePreviewConfig.action) + '&nonce=' + encodeURIComponent(livePreviewConfig.nonce))
					.done(function(response) {
						if (response && response.success && response.data && response.data.html) {
							var restoreScroll = function() {
								wiRestoreEmailPreviewScroll(savedScroll);
							};
							previewFrame.off('load.wiEmailPreviewScroll').one('load.wiEmailPreviewScroll', restoreScroll);
							previewFrame.attr('srcdoc', response.data.html);
							setTimeout(restoreScroll, 60);
							setTimeout(restoreScroll, 180);
						}
					})
					.always(function() {
						previewFrame.css('opacity', '1');
						livePreviewRequest = null;
					});
			}

			function wiScheduleEmailLivePreview() {
				clearTimeout(livePreviewTimer);
				livePreviewTimer = setTimeout(wiRefreshEmailLivePreview, 250);
			}

			$('.webinarignition_yes_no_switch').on('click', function(e) {

				if ($(this).hasClass('btn-primary')) {
					return;
				}

				var input = header_img_settings_container.find("input[type=hidden]");
				header_img_settings_container.find('.webinarignition_yes_no_switch').toggleClass('btn-primary');

				if ($(this).data('enable') === 1) {

					show_hide_header_settings.show();
					$(input).val(1);

				} else {

					show_hide_header_settings.hide();
					$(input).val(0);
				}

				wiScheduleEmailLivePreview();
			});



			form.on('submit', function() {
				wiEmailFlushColorPickersForSubmit();
			});

			form.on('change input', '.wi-email-site-editor-sync-field', function() {
				if (!wiEmailThemeColorsApplying) {
					wiEmailPauseThemeColorSync();
				}
			});

			$('.color_picker').wpColorPicker({
				change: function() {
					if (!wiEmailThemeColorsApplying) {
						wiEmailPauseThemeColorSync();
					}
					wiScheduleEmailLivePreview();
				},
				clear: function() {
					if (!wiEmailThemeColorsApplying) {
						wiEmailPauseThemeColorSync();
					}
					wiScheduleEmailLivePreview();
				}
			});

			if (themeColorsConfig.sync_enabled && themeColorsConfig.available && themeColorsConfig.map) {
				wiApplyEmailStyleMap(themeColorsConfig.map);
				wiScheduleEmailLivePreview();
			} else {
				if (!$('#webinarignition_email_sync_site_editor_colors').is(':checked')) {
					$('#wi-email-theme-colors-sync-paused').show();
				}
				wiEmailRefreshColorPickersFromInputs();
				wiEmailRefreshPaletteSwatchActiveStates();
				wiScheduleEmailLivePreview();
			}


			$(document.body).on('click', '.wi_upload_image_btn', function() {

				var btn = $(this);
				var container = btn.parents('.form-group');
				var input = container.find('.imgUrlField');
				var delete_btn = container.find('.wi_delete_image_btn');

				var custom_uploader = wp.media({
					title: media_uploader_title,
					library: {
						type: 'image'
					},
					button: {
						text: media_updater_title
					},
					multiple: false
				}).on('select', function() {
					var attachment = custom_uploader.state().get('selection').first().toJSON();
					var url = attachment.url;

					input.val(url);
					delete_btn.show();
					wiScheduleEmailLivePreview();
				}).open();

			});

			$(document.body).on('click', '.wi_delete_image_btn', function() {

				var btn = $(this);
				var container = btn.parents('.form-group');
				var input = container.find('.imgUrlField');

				btn.hide();
				input.val('');
				wiScheduleEmailLivePreview();

			});

			form.on('change input keyup', 'input, select, textarea', function() {
				wiScheduleEmailLivePreview();
			});

			$(document.body).on('change', 'input[name=webinarignition_enable_header_img_max_width]', function() {
				var btn = $(this);
				var max_width_div = $('#enable_header_img_max_width_div');

				if (btn.is(":checked")) {
					max_width_div.show();
				} else {
					max_width_div.hide();
				}
			});

			if (typeof tinymce !== 'undefined') {
				var signatureEditor = tinymce.get('webinarignition_email_signature');
				if (signatureEditor) {
					signatureEditor.on('change keyup', function() {
						wiScheduleEmailLivePreview();
					});
				} else {
					$(document).on('tinymce-editor-init', function(event, editor) {
						if ('webinarignition_email_signature' === editor.id) {
							editor.on('change keyup', function() {
								wiScheduleEmailLivePreview();
							});
						}
					});
				}
			}

			const testMailBtn = $('#wi-email-send-test-mail');
			const testMailStatus = $('#wi-email-test-mail-status');
			const testMailRecipient = $('#wi-email-test-mail-recipient');
			var testMailRequest = null;

			function wiSendEmailTestMail() {
				if (!testMailBtn.length || !livePreviewConfig.nonce) {
					return;
				}
				var testAction = livePreviewConfig.test_mail_action || 'wi_email_template_send_test_mail';
				if (testMailRequest && testMailRequest.abort) {
					testMailRequest.abort();
				}
				if (typeof tinymce !== 'undefined') {
					var signatureEditorSave = tinymce.get('webinarignition_email_signature');
					if (signatureEditorSave) {
						signatureEditorSave.save();
					}
				}
				testMailBtn.prop('disabled', true);
				testMailStatus.text('');
				testMailRequest = $.post(ajaxurl, form.serialize() + '&action=' + encodeURIComponent(testAction) + '&nonce=' + encodeURIComponent(livePreviewConfig.nonce) + '&wi_email_test_recipient=' + encodeURIComponent(testMailRecipient.val() || ''))
					.done(function(response) {
						if (response && response.success && response.data && response.data.message) {
							testMailStatus.text(response.data.message);
						} else {
							testMailStatus.text(((window.wiUiText && window.wiUiText.mailTestFailed) || 'Could not send the test email.'));
						}
					})
					.fail(function(xhr) {
						var msg = ((window.wiUiText && window.wiUiText.mailTestFailed) || 'Could not send the test email.');
						if (xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message) {
							msg = xhr.responseJSON.data.message;
						}
						testMailStatus.text(msg);
					})
					.always(function() {
						testMailBtn.prop('disabled', false);
					});
			}

			testMailBtn.on('click', wiSendEmailTestMail);

			wiScheduleEmailLivePreview();
		}

		/* ================================================= */
		/* Smtp Settings.
		/* ================================================= */
		if ( 'smtp-settings' === activeTab ) {
			const show_hide_smtp_settings   = $('#show_hide_smtp_settings');        
			var port                        = $('#webinarignition_smtp_port'); 
			const fromEmail                 = document.getElementById('fromEmail');

			$('.webinarignition_smtp_protocol').on('click', function (e) {
				var thisChoice = $(this).val(); 
				
				if( 'ssl' === thisChoice ){
					port.val(465);
				} 
				
				if( 'tls' === thisChoice ){
					port.val(587);
				}
				
				if( 'none' === thisChoice ){
					port.val(25);
				}           
			});

			$('.webinarignition_yes_no_switch').on('click', function (e) {
				if( $(this).hasClass( 'btn-primary') ) { return; }
				
				var parent = $(this).parent();
				var input = $(parent).find("input[type=hidden]");
				$(parent).find('.webinarignition_yes_no_switch').toggleClass('btn-primary');

				if( $(this).data('enable') === 1) { 
					if( $(this).hasClass( 'enable_disable_wi_smtp') ) { show_hide_smtp_settings.show(); } 
					$(input).val( 1 );
					fromEmail.disabled = true; 
				} else { 
					if( $(this).hasClass( 'enable_disable_wi_smtp') ) { show_hide_smtp_settings.hide(); } 
					$(input).val( 0 );
					fromEmail.disabled = false; 
				}
			});
		}
		
		/* ================================================= */
		/* Webhooks Settings.
		/* ================================================= */
		if ( 'webhooks' === activeTab ) {
			var confirm_delete_text = window?.WEBINARIGNITION?.settings?.webhooks_settings?.confirm_delete;
			var condition_table = $('#wi_webhooks_condition_table');

			$('#wi_webhooks_condition_add').on('click', function(e) {
				e.preventDefault();

				let condition_row = $('#wi_webhooks_condition_row').clone().removeAttr('id').addClass('wi-webhook-condition-row').show();
				condition_table.append(condition_row);

				if( condition_table.find('.wi-webhook-condition-row').length > 0) {
					$('.wi-webhook-condition-no-rows-message').hide();
					let tableDiv = $(condition_table).parent('div');
					$(tableDiv).animate({
						scrollTop: $(tableDiv)[0].scrollHeight - $(tableDiv)[0].clientHeight
					}, 1000);
				}
			});

			$(document).on('click', '.wi_webhooks_condition_delete', function(e) {
				e.preventDefault();

				var result = confirm(confirm_delete_text);

				if (result) {
					$(this).closest('tr', condition_table).remove();
					if (condition_table.find('.wi-webhook-condition-row').length === 0) {
						$('.wi-webhook-condition-no-rows-message').show();
					}
				}
			});

			$(document).on('change', '.wi_webhooks_condition_operator > select', function(e) {
				let this_value = $(this).val();
				let condition_value_input = $(this).closest('tr', condition_table).find('.wi_webhooks_condition_value input');
				let condition_new_field_value_input = $(this).closest('tr', condition_table).find('.wi_webhooks_condition_new_field_value input');
				if(this_value === 'map') {
					condition_value_input.val('').attr('readonly', true);
					condition_new_field_value_input.val('').attr('readonly', true);
				} else {
					condition_value_input.attr('readonly', false);
					condition_new_field_value_input.attr('readonly', false);
				}
			});

			$('#webinar_ignition_test_webhook').on('click', function(e) {
				e.preventDefault();
				var form_data = $(this).parent('form').serialize();

				$.ajax({
					url: ajaxurl,
					method: 'POST',
					data: form_data
				}).done(function(response) {
					console.log(response);
				});
			});
		}
		
	});
})(jQuery)