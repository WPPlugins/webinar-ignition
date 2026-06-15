(function( $ ) {
    $(document).ready(function() {	
        $(document.body).on('click', '.wi_upload_media_btn', function() {
            var btn = $(this);
            var container = btn.parents('.inputSection');
            var input = container.find('.inputField');
            var delete_btn = container.find('.wi_delete_media_btn');

            var custom_uploader = wp.media({
                title: webinarignitionTranslations.wpMediaVidTitle,
                library : {
                    // uncomment the next line if you want to attach image to the current post
                    // uploadedTo : wp.media.view.settings.post.id,
                    type : 'video'
                },
                button: {
                    text: webinarignitionTranslations.wpMediaVidButtonText // button label text
                },
                multiple: false // for multiple image selection set to true
            }).on('select', function() {
                var attachment = custom_uploader.state().get('selection').first().toJSON();
                var url = attachment.url;

                input.val(url);
                delete_btn.show();
                if ('auto_video_url' === input.attr('id')) {
                    input.trigger('change');
                }
            }).open();
        });
        /**
         * When set this on click listner outside of jQuery document.ready function
         * it do not works properly so best paractice would be first we should let the page loads properly 
         * and then set this click listner on Delete button
         */
        $(document.body).on('click', '.wi_delete_media_btn', function() {
            var btn = $(this);
            var container = btn.parents('.inputSection');
            var input = container.find('.inputField');
    
            btn.hide();
            input.val('');
        });
    });
    

    $(document.body).on('click', '.wi_upload_image_btn', function() {
        var btn = $(this);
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

    $(document.body).on('click', '.wi_delete_image_btn', function() {
        var btn = $(this);
        var container = btn.parents('.inputSection');
        var img_holder = container.find('.input_image_holder');
        var input = container.find('.inputField');

        btn.hide();
        img_holder.empty();
        input.val('');
    });

    $(document.body).on('click', '#wi_activate_freemius', function() {
        var btn = $(this);

        var data = {action: 'webinarignition_activate_freemius', security: webinarignitionTranslations.ajax_nonce};

        ajaxRequest(data, function() {}, function() {});
    });

    // $(document.body).on('change', '.inputFieldTemplateSelect', function() {
    //     var select = $(this);
    //     var container = select.parents('.editSection');
    //     var val = select.val();
    //     var url = '';

    //     return;

    //     if ('' !== val.trim()) {
    //         var webinar_access = select.data('webinar-access');
    //         var url_type = webinar_access + '-url';

    //         url = select.find(':selected').data(url_type);
    //     }

    //     var preview = container.find('.webinarPreviewLinkInput');
    //     preview.val(url);

    //     update_custom_template_urls();
    // });

    $(document).ready(function() {
        $(document.body).on('click', '.code-example-copy', function() {
            var $control = $(this);
            var $parent = $control.parents('.code-example');
            var $message = $parent.find('.code-example-copied');
            var $toCopy = $parent.find('.code-example-value');

            var $temp = $("<input>");
            $("body").append($temp);
            $temp.val($toCopy.text()).select();
            document.execCommand("copy");
            $temp.remove();

            $toCopy.addClass('copied');
            $control.hide();
            $message.show();

            setTimeout(function() {
                $toCopy.removeClass('copied');
                $control.show();
                $message.hide();
            }, 2000);
        });
    });

    $(document).ready(function(){
        $('.min_sec_mask_field').inputmask({
            mask: "9{1,6}:59",
            definitions: {'5': {validator: "[0-5]"}}
        });  //static mask

        // $('.cp-picker').inputmask({
        //     mask: "RCCCCCC",
        //     definitions: {'C': {validator: "[a-fA-F0-9]"},'R': {validator: "#"}}
        // });  //static mask
        //#b53e3e

        update_custom_template_urls();
    });

    function update_custom_template_urls() {
        var custom_templates_urls = $('.webinarPreviewLinkInput');

        if (custom_templates_urls.length) {
            custom_templates_urls.each(function() {
                var url = $(this).val();
                var page = $(this).data('page');

                var defaults_to_update = $('.' + page + '-webinarPreviewLinkDefaultHolder');
                var share_to_update = $('#' + page + '-shareUrl');

                if (defaults_to_update.length) {
                    defaults_to_update.each(function() {
                        var default_to_update = $(this);
                        var default_url = default_to_update.data('default-href');

                        if ('custom_thankyou_page' === page && '' !== url) {
                            default_to_update.attr('href', url);
                        } else if ('' == url) {
                            // default_to_update.attr('href', default_url);
                        } else {
                            // default_to_update.attr('href', url);
                        }
                    });
                }

                if (share_to_update.length) {
                    share_to_update.each(function() {
                        var reg_url = '';
                        if(url == '') {
                            reg_url = $(this).data('default-value');
                        } else {
                            reg_url = url;
                        }

                        //Remove preview parameter from "Registation Page URL" input field value on first tab
                        reg_url = reg_url.replace(/\?preview=true/g, '');
                        reg_url = reg_url.replace(/&preview=true/g, '');

                        $(this).val(reg_url);

                        $(this).attr('readonly', false);
                    });
                }



                var custom_to_update = $('.' + page + '-webinarPreviewLinkHolder');
                if ('custom_thankyou_page' === page) {
                    custom_to_update = custom_to_update.not('.wi-ty-preview-btn');
                }
                custom_to_update.attr('href', url);

                var custom_empty_to_update = $('.' + page + '-webinarPreviewLinkEmptyHolder');

                if ('' == url) {
                    custom_to_update.hide();
                    custom_empty_to_update.show();
                } else {
                    custom_empty_to_update.hide();
                    custom_to_update.show();
                }
            });
        }
    }

    function ajaxRequest(data, cb, cbError) {
        $.ajax({
            type: 'post',
            url: ajaxurl,
            data: data,
            success: function (response) {
                var decoded;

                try {
                    decoded = JSON.parse(response);
                } catch(err) {
                    console.log(err);
                    decoded = false;
                }

                if (decoded) {
                    if (decoded.success) {
                        if (decoded.message) {
                            alert(decoded.message);
                        }

                        if (decoded.url) {
                            window.location.replace(decoded.url);
                        } else if (decoded.reload) {
                            window.location.reload();
                        }

                        if (typeof cb === 'function') {
                            cb();
                        }
                    } else {
                        if (decoded.message) {
                            alert(decoded.message);
                        }

                        if (typeof cbError === 'function') {
                            cbError();
                        }
                    }
                } else {
                    alert(webinarignitionTranslations.someWrong);
                }
            }
        });
    }

    $(document).ready(function() {
        var $urlInput = $('#auto_video_url');
        if (!$urlInput.length) {
            return;
        }
        var lengthIds = ['auto_video_length_default', 'auto_video_length'];
        var probeTimer = null;
        function getLengthInputs() {
            var out = [];
            lengthIds.forEach(function(id) {
                var $el = $('#' + id);
                if ($el.length) {
                    out.push($el);
                }
            });
            return out;
        }
        function getLengthSection() {
            var $input = $('#auto_video_length_default');
            if (!$input.length) {
                $input = $('#auto_video_length');
            }
            if ($input.length) {
                return $input.closest('.editSection');
            }
            return $();
        }
        function ensureHintInLengthSection() {
            var $hint = $('#wi_auto_video_length_probe_hint');
            if (!$hint.length) {
                $hint = $('<div id="wi_auto_video_length_probe_hint" class="wi-auto-video-length-probe-hint" style="display:none;"></div>');
            }
            var $section = getLengthSection();
            if ($section.length && !$section.find('#wi_auto_video_length_probe_hint').length) {
                $section.find('.inputSection').append($hint);
            }
            return $hint;
        }
        function pulseLengthSection($section) {
            if (!$section.length) {
                return;
            }
            var pulses = 0;
            var iv = setInterval(function() {
                $section.toggleClass('wi-video-length-detected-glow');
                pulses++;
                if (pulses >= 6) {
                    clearInterval(iv);
                    $section.removeClass('wi-video-length-detected-glow');
                }
            }, 350);
        }
        function revealDetected(minutes, seconds, applyFn, applied) {
            var $section = getLengthSection();
            var $hint = ensureHintInLengthSection();
            var msg = 'Detected: ' + minutes + ' min (' + seconds + ' s).';
            var renderHint = function(isApplied) {
                $hint.empty();
                var label = isApplied ? (msg + ' Video length filled.') : msg;
                $hint.append($('<strong class="wi-auto-video-length-probe-hint__title"></strong>').text(label));
                if (typeof applyFn === 'function' && !isApplied) {
                    var $link = $('<a href="#" class="wi-auto-video-length-probe-hint__apply"></a>').text('Apply');
                    $link.on('click', function(e) {
                        e.preventDefault();
                        applyFn();
                        renderHint(true);
                        pulseLengthSection($section);
                    });
                    $hint.append(document.createTextNode(' '));
                    $hint.append($link);
                }
                $hint.show();
            };
            if ($section.length && $section[0].scrollIntoView) {
                $section[0].scrollIntoView({ behavior: 'smooth', block: 'center' });
            }
            setTimeout(function() {
                renderHint(!!applied);
                pulseLengthSection($section);
            }, 450);
        }
        function applyMinutes(minutes, seconds) {
            getLengthInputs().forEach(function($inp) {
                $inp.val(String(minutes));
            });
            revealDetected(minutes, seconds, null, true);
        }
        function probeUrl(url) {
            url = (url || '').trim();
            if (!url || !/\.mp4(\?|$)/i.test(url)) {
                return;
            }
            var video = document.createElement('video');
            video.preload = 'metadata';
            video.style.display = 'none';
            var cleanup = function() {
                video.removeAttribute('src');
                if (video.parentNode) {
                    video.parentNode.removeChild(video);
                }
            };
            video.addEventListener('loadedmetadata', function() {
                var sec = Math.ceil(video.duration || 0);
                if (sec < 1) {
                    cleanup();
                    return;
                }
                var min = Math.ceil(sec / 60);
                var empty = true;
                getLengthInputs().forEach(function($inp) {
                    var v = parseInt($inp.val(), 10);
                    if (v > 0) {
                        empty = false;
                    }
                });
                if (empty) {
                    applyMinutes(min, sec);
                } else {
                    revealDetected(min, sec, function() {
                        applyMinutes(min, sec);
                    }, false);
                }
                cleanup();
            });
            video.addEventListener('error', function() {
                cleanup();
            });
            document.body.appendChild(video);
            video.src = url;
        }
        $urlInput.on('change blur input', function() {
            clearTimeout(probeTimer);
            probeTimer = setTimeout(function() {
                probeUrl($urlInput.val());
            }, 300);
        });
    });

})( jQuery );

document.addEventListener('DOMContentLoaded', async function() {
    const accordions = document.querySelectorAll('.wi_accordeon_section');


                function wiSyncIntegrationVideoControlsInputs(activePanel) {
                    document.querySelectorAll('.wi-integration-video-controls-panel').forEach(function(panel) {
                        var isActive = panel.getAttribute('data-wi-video-controls-panel') === activePanel;
                        panel.querySelectorAll('input[name="webinar_live_overlay"]').forEach(function(input) {
                            input.disabled = !isActive;
                        });
                    });
                }

    accordions.forEach((accordion) => {
        const controlItems = accordion.querySelectorAll('.wi_accordeon_control_items li');
        const contentItems = accordion.querySelectorAll('.wi_accordeon_item');
        controlItems.forEach((item) => {
            item.addEventListener('click', function() {
                controlItems.forEach((li) => li.classList.remove('wi_accordeon_control_active'));
                this.classList.add('wi_accordeon_control_active');

                const inputTargetId = this.getAttribute('data-input-target');
                const inputElem = accordion.querySelector(`#${inputTargetId}`);
                if (inputElem) {
                    inputElem.value = this.getAttribute('data-value') || '';
                }

                const videoType = this.getAttribute('data-video-type');
                if (videoType) {
                    const videoTypeInput = accordion.querySelector('#webinar_video_type_toggle');
                    if (videoTypeInput) {
                        videoTypeInput.value = videoType;
                    }
                }

                const targetId = this.getAttribute('data-target');
                contentItems.forEach((content) => {
                    content.style.display = content.id === targetId ? 'block' : 'none';
                });
                const wiControlsPanel = this.getAttribute('data-video-type');
                if (wiControlsPanel === 'iframe' || wiControlsPanel === 'youtube') {
                    wiSyncIntegrationVideoControlsInputs(wiControlsPanel);
                }
            });
        });

        const initialItem = accordion.querySelector('.wi_accordeon_control_active') || controlItems[0];
        if (initialItem) {
            initialItem.click();
            const wiInitType = initialItem.getAttribute('data-video-type');
            if (wiInitType === 'iframe' || wiInitType === 'youtube') {
                wiSyncIntegrationVideoControlsInputs(wiInitType);
            }
        }
    });

    const selectElement = document.getElementById("videoSdkUsersList");
    const hostList = document.getElementById("videoSdkHosts");
    const hiddenInput = document.querySelector("input[name='video_sdk_hosts']");

    function updateHiddenInput() {
		if(hostList){
			const ids = Array.from(hostList.querySelectorAll("li span")).map(
				(span) => span.dataset.id
			);
			hiddenInput.value = ids.join("|");
		}
    }

    function checkRemoveButtonState() {
		if(hostList){
			const removeButtons = hostList.querySelectorAll(".wi_editable_item_remove");
			removeButtons.forEach((btn) => {
				btn.style.pointerEvents = removeButtons.length === 1 ? "none" : "auto";
				btn.style.opacity = removeButtons.length === 1 ? "0.5" : "1";
			});
		}
    }
	if(selectElement){
		selectElement.addEventListener("change", function () {
			const selectedOption = selectElement.options[selectElement.selectedIndex];
			const userId = selectedOption.value;
			const userName = selectedOption.textContent.trim();
	
			if (userId && !hostList.querySelector(`span[data-id="${userId}"]`)) {
				// Create new LI element
				const newListItem = document.createElement("li");
				newListItem.innerHTML = `
					${userName}
					<span class="wi_editable_item_remove" data-id="${userId}">×</span>
				`;
	
				hostList.appendChild(newListItem);
				selectedOption.disabled = true;
	
				updateHiddenInput();
				checkRemoveButtonState();
			}
	
			selectElement.selectedIndex = 0; // Reset selection
		});
	}
	if(hostList){
		hostList.addEventListener("click", function (event) {
			if (event.target.classList.contains("wi_editable_item_remove")) {
				const userId = event.target.dataset.id;
				event.target.parentElement.remove();
	
				// Enable option back in the select list
				const optionToEnable = selectElement.querySelector(`option[value="${userId}"]`);
				if (optionToEnable) {
					optionToEnable.disabled = false;
				}
	
				updateHiddenInput();
				checkRemoveButtonState();
			}
		});
	}

    // Initialize remove button state on load
    checkRemoveButtonState();

	const loadTBtn = document.getElementById("wi-100ms-load-templates");
	const statusEl = document.getElementById("wi-100ms-templates-status");
	const tokInput = document.getElementById("hundered_ms_token");
	const tplSel = document.getElementById("hunderedms_template");
	const subdomainInput = document.getElementById("hundered_ms_template_subdomain");
	const pairingStatus = document.getElementById("wi-100ms-subdomain-pairing-status");
	let templateSubdomainMap = {};
	if (tplSel && tplSel.dataset && tplSel.dataset.subdomainMap) {
		try {
			templateSubdomainMap = JSON.parse(tplSel.dataset.subdomainMap) || {};
		} catch (e) {
			templateSubdomainMap = {};
		}
	}
	let lastTemplateValue = tplSel ? tplSel.value : "";
	const setPairingStatus = function (message, isWarning) {
		if (!pairingStatus) {
			return;
		}
		pairingStatus.textContent = message || "";
		pairingStatus.style.color = isWarning ? "#b32d2e" : "#2271b1";
	};
	const update100msSubdomainPairingStatus = function (options) {
		if (!tplSel || !subdomainInput) {
			return;
		}
		const selectedTemplate = String(tplSel.value || "").trim();
		const currentSubdomain = String(subdomainInput.value || "").trim();
		const knownSubdomain = selectedTemplate ? String(templateSubdomainMap[selectedTemplate] || "").trim() : "";
		const switchedTemplate = Boolean(options && options.switchedTemplate);
		const matchedTemplateForSubdomain = Object.keys(templateSubdomainMap).find(function (templateId) {
			return String(templateSubdomainMap[templateId] || "").trim() === currentSubdomain;
		});

		if (!selectedTemplate) {
			setPairingStatus("", false);
			lastTemplateValue = selectedTemplate;
			return;
		}

		if (knownSubdomain) {
			if (!currentSubdomain || (switchedTemplate && lastTemplateValue !== selectedTemplate && currentSubdomain !== knownSubdomain)) {
				subdomainInput.value = knownSubdomain;
				setPairingStatus("Known pairing: subdomain filled for this 100ms template.", false);
			} else if (currentSubdomain === knownSubdomain) {
				setPairingStatus("Known pairing: this subdomain belongs to the selected 100ms template.", false);
			} else {
				setPairingStatus("Possible mismatch: this template was previously saved with a different subdomain.", true);
			}
		} else if (currentSubdomain && matchedTemplateForSubdomain && matchedTemplateForSubdomain !== selectedTemplate) {
			setPairingStatus("Possible mismatch: this subdomain was previously saved with another 100ms template.", true);
		} else if (currentSubdomain && switchedTemplate) {
			setPairingStatus("Please verify: this template has no saved subdomain yet, and the current field may still contain the previous template's subdomain.", true);
		} else if (currentSubdomain) {
			setPairingStatus("New pairing: save the webinar to remember this subdomain for the selected template.", false);
		} else {
			setPairingStatus("Add the subdomain from the selected 100ms template. WebinarIgnition will remember it after saving.", false);
		}

		lastTemplateValue = selectedTemplate;
	};
	if (tplSel && subdomainInput) {
		tplSel.addEventListener("change", function () {
			update100msSubdomainPairingStatus({ switchedTemplate: true });
		});
		subdomainInput.addEventListener("input", function () {
			update100msSubdomainPairingStatus();
		});
		update100msSubdomainPairingStatus();
	}
	const ajaxBase =
		typeof ajaxurl !== "undefined" && ajaxurl
			? ajaxurl
			: typeof wi_admin_100ms_ajax !== "undefined" && wi_admin_100ms_ajax && wi_admin_100ms_ajax.url
				? wi_admin_100ms_ajax.url
				: "";
	const nonce100 =
		typeof webinarignitionTranslations !== "undefined" && webinarignitionTranslations.ajax_nonce
			? webinarignitionTranslations.ajax_nonce
			: typeof wi_admin_100ms_ajax !== "undefined" && wi_admin_100ms_ajax && wi_admin_100ms_ajax.nonce
				? wi_admin_100ms_ajax.nonce
				: "";
	const hmsI18n =
		typeof wi_admin_100ms_ajax !== "undefined" && wi_admin_100ms_ajax && wi_admin_100ms_ajax.i18n
			? wi_admin_100ms_ajax.i18n
			: {};
	const insightsWrap = document.getElementById("wi-100ms-template-insights");
	const insightsModeLine = document.getElementById("wi-100ms-template-mode-line");
	const insightsChatExplainer = document.getElementById("wi-100ms-chat-explainer");
	const insightsRolesBody = document.querySelector("#wi-100ms-roles-table tbody");
	const insightsWarnings = document.getElementById("wi-100ms-insights-warnings");

	const joinRolesWrap = document.getElementById("wi-100ms-join-roles");
	const adminRoleSel = document.getElementById("wi_100ms_admin_role");
	const participantRoleSel = document.getElementById("wi_100ms_participant_role");


	const updateJoinRolePublishHints = function () {
		const hintEl = document.getElementById("wi-100ms-join-role-publish-hint");
		if (!hintEl) {
			return;
		}
		const adminRole = adminRoleSel ? adminRoleSel.value : "";
		const partRole = participantRoleSel ? participantRoleSel.value : "";
		const line = function (roleName) {
			const role = wi100msRolesByName[roleName];
			if (!roleName || !role) {
				return "";
			}
			const pubLabel = role.can_publish
				? hmsI18n.join_role_publish_yes || "Publish in 100ms template: Yes"
				: hmsI18n.join_role_publish_no || "Publish in 100ms template: No";
			return roleName + ": " + pubLabel;
		};
		const parts = [line(adminRole), line(partRole)].filter(function (s) {
			return !!s;
		});
		hintEl.textContent = parts.join(" · ");
	};

	const populateJoinRoleSelect = function (selectEl, roles, preferredValue) {
		if (!selectEl) {
			return;
		}
		const keep = preferredValue || selectEl.value || "";
		selectEl.innerHTML = "";
		const names = [];
		(Array.isArray(roles) ? roles : []).forEach(function (role) {
			if (role && role.name && names.indexOf(role.name) === -1) {
				names.push(role.name);
			}
		});
		if (keep && names.indexOf(keep) === -1) {
			names.unshift(keep);
		}
		if (!names.length && keep) {
			names.push(keep);
		}
		names.forEach(function (name) {
			const opt = document.createElement("option");
			opt.value = name;
			opt.textContent = name;
			selectEl.appendChild(opt);
		});
		if (keep) {
			selectEl.value = keep;
		}
	};

	const applyRolesBtn = document.getElementById("wi-100ms-apply-suggested-roles");
	let wi100msSuggestedStreams = [];
	let wi100msSuggestedAdminRole = "host";
	let wi100msRolesByName = {};
	let wi100msSuggestedParticipantRole = "guest";

	const setTemplatesStatusText = function (message) {
		if (statusEl) {
			statusEl.textContent = message || "";
		}
	};

	const setTemplatesStatusTokenExpired = function (payload) {
		if (!statusEl) {
			return;
		}
		statusEl.textContent = "";
		const url = (payload && payload.developer_url) || "https://dashboard.100ms.live/developer";
		const span = document.createElement("span");
		span.textContent = hmsI18n.token_expired || "Token expired. Generate a new management token and paste it above. ";
		const link = document.createElement("a");
		link.href = url;
		link.target = "_blank";
		link.rel = "noopener noreferrer";
		link.textContent = hmsI18n.developer_link || "100ms developer dashboard";
		statusEl.appendChild(span);
		statusEl.appendChild(link);
	};

	const get100msToken = function () {
		return tokInput ? String(tokInput.value || "").trim() : "";
	};

	const getCachedTemplateDetails = function (templateId) {
		if (
			templateId &&
			typeof wi_admin_100ms_ajax !== "undefined" &&
			wi_admin_100ms_ajax &&
			wi_admin_100ms_ajax.template_details_snapshot &&
			wi_admin_100ms_ajax.template_details_snapshot.template_id === templateId
		) {
			return wi_admin_100ms_ajax.template_details_snapshot;
		}
		const cache =
			typeof wi_admin_100ms_ajax !== "undefined" &&
			wi_admin_100ms_ajax &&
			wi_admin_100ms_ajax.template_details_cache
				? wi_admin_100ms_ajax.template_details_cache
				: {};
		return templateId && cache && cache[templateId] ? cache[templateId] : null;
	};

	const applyTemplateDetailsData = function (data, templateId) {
		if (!data) {
			return false;
		}
		wi100msSuggestedStreams = Array.isArray(data.suggested_streams) ? data.suggested_streams : [];
		wi100msSuggestedAdminRole = data.suggested_admin_role || "host";
		wi100msSuggestedParticipantRole = data.suggested_participant_role || "guest";
		const savedAdminRole = data.saved_admin_role || (adminRoleSel ? adminRoleSel.value : "");
		const savedParticipantRole = data.saved_participant_role || (participantRoleSel ? participantRoleSel.value : "");
		populateJoinRoleSelect(adminRoleSel, data.roles, savedAdminRole || wi100msSuggestedAdminRole);
		populateJoinRoleSelect(participantRoleSel, data.roles, savedParticipantRole || wi100msSuggestedParticipantRole);
		wi100msRolesByName = {};
		(Array.isArray(data.roles) ? data.roles : []).forEach(function (role) {
			if (role && role.name) {
				wi100msRolesByName[role.name] = role;
			}
		});
		updateJoinRolePublishHints();
		if (joinRolesWrap) {
			joinRolesWrap.style.display = "";
		}
		if (insightsWrap) {
			insightsWrap.style.display = "";
		}
		if (insightsModeLine) {
			const mode = data.template_mode || "unknown";
			const name = data.template_name || templateId;
			const modeLabel =
				mode === "conference"
					? hmsI18n.mode_conference || "Conference-style"
					: mode === "webinar"
						? hmsI18n.mode_webinar || "Webinar-style"
						: hmsI18n.mode_unknown || "Unknown style";
			insightsModeLine.textContent =
				(hmsI18n.template_mode_line || "Template: %1$s — detected: %2$s")
					.replace("%1$s", name)
					.replace("%2$s", modeLabel);
		}
		if (insightsChatExplainer) {
			const chatNote = data.chat_note || hmsI18n.chat_explainer || "";
			if (chatNote) {
				insightsChatExplainer.textContent = chatNote;
				insightsChatExplainer.style.display = "";
			} else {
				insightsChatExplainer.textContent = "";
				insightsChatExplainer.style.display = "none";
			}
		}
		const chatLabel = function (hint) {
			if (hint === "yes") {
				return hmsI18n.chat_expected_yes || "Yes";
			}
			if (hint === "no") {
				return hmsI18n.chat_expected_no || "No";
			}
			return hmsI18n.chat_expected_unclear || "Unclear";
		};
		if (insightsRolesBody) {
			insightsRolesBody.innerHTML = "";
			(Array.isArray(data.roles) ? data.roles : []).forEach(function (role) {
				const tr = document.createElement("tr");
				const notes = [];
				if (role.view_only) {
					notes.push(hmsI18n.role_view_only || "View-only");
				}
				if (role.permissions && role.permissions.pollWrite) {
					notes.push(hmsI18n.role_poll_write || "Poll write");
				}
				if (role.suggested_for === "host") {
					notes.push(hmsI18n.role_host || "Host");
				}
				tr.innerHTML =
					"<td>" +
					(role.name || "") +
					"</td><td>" +
					(role.can_publish ? hmsI18n.yes || "Yes" : hmsI18n.no || "No") +
					"</td><td>" +
					chatLabel(role.chat_hint || "") +
					"</td><td>" +
					(notes.join(", ") || "—") +
					"</td>";
				insightsRolesBody.appendChild(tr);
			});
		}
		if (insightsWarnings) {
			insightsWarnings.innerHTML = "";
			(Array.isArray(data.warnings) ? data.warnings : []).forEach(function (warn) {
				const p = document.createElement("p");
				p.className = "wi-100ms-insights-warn description";
				p.textContent = warn;
				insightsWarnings.appendChild(p);
			});
		}
		return true;
	};

	const hydrateTemplateDetailsFromCache = function (templateId) {
		const cached = getCachedTemplateDetails(templateId);
		if (!cached) {
			return false;
		}
		return applyTemplateDetailsData(cached, templateId);
	};

	const fetchTemplateDetails = async function (options) {
		options = options || {};
		const showTokenExpired = !!options.showTokenExpired;
		const templateId = tplSel ? String(tplSel.value || "").trim() : "";
		if (!templateId || !ajaxBase) {
			if (insightsWrap) {
				insightsWrap.style.display = "none";
			}
			return;
		}
		if (!options.preferFetch && hydrateTemplateDetailsFromCache(templateId)) {
			return;
		}
		const token = get100msToken();
		const body = new URLSearchParams();
		body.append("action", "wi_100ms_fetch_template_details");
		body.append("security", nonce100);
		body.append("management_token", token);
		body.append("template_id", templateId);
		const webinarIdInput = document.querySelector('input[name="id"]');
		if (webinarIdInput && webinarIdInput.value) {
			body.append("webinar_id", webinarIdInput.value);
		}
		const res = await fetch(ajaxBase, {
			method: "POST",
			headers: { "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8" },
			body,
			credentials: "same-origin",
		});
		const json = await res.json();
		if (!json.success) {
			const data = json.data || {};
			if (data.code === "token_expired" && hydrateTemplateDetailsFromCache(templateId)) {
				return;
			}
			if (data.code === "token_expired" && showTokenExpired) {
				setTemplatesStatusTokenExpired(data);
			}
			if (
				!hydrateTemplateDetailsFromCache(templateId) &&
				insightsWrap &&
				insightsWrap.getAttribute("data-wi-ssr-hydrated") !== "1" &&
				!templateId
			) {
				insightsWrap.style.display = "none";
			}
			return;
		}
		const data = json.data || {};
		applyTemplateDetailsData(data, templateId);
		if (
			typeof wi_admin_100ms_ajax !== "undefined" &&
			wi_admin_100ms_ajax &&
			wi_admin_100ms_ajax.template_details_cache
		) {
			wi_admin_100ms_ajax.template_details_cache[templateId] = data;
		}
	};

	const applySuggestedRoles = function () {
		if (adminRoleSel && wi100msSuggestedAdminRole) {
			adminRoleSel.value = wi100msSuggestedAdminRole;
		}
		if (participantRoleSel && wi100msSuggestedParticipantRole) {
			participantRoleSel.value = wi100msSuggestedParticipantRole;
		}
		updateJoinRolePublishHints();
		if (!wi100msSuggestedStreams.length) {
			return;
		}
		wi100msSuggestedStreams.forEach(function (stream, index) {
			if (index > 3) {
				return;
			}
			const labelInput = document.querySelector(
				'input[name="wi_100ms_language_streams[' + index + '][label]"]'
			);
			const codeInput = document.querySelector(
				'input[name="wi_100ms_language_streams[' + index + '][language_code]"]'
			);
			const roleInput = document.querySelector(
				'input[name="wi_100ms_language_streams[' + index + '][hms_role]"]'
			);
			const defaultRadio = document.querySelector(
				'input[name="wi_100ms_language_default"][value="' + index + '"]'
			);
			if (labelInput && stream.label) {
				labelInput.value = stream.label;
			}
			if (codeInput && stream.language_code) {
				codeInput.value = stream.language_code;
			}
			if (roleInput && stream.hms_role) {
				roleInput.value = stream.hms_role;
			}
			if (defaultRadio && stream.is_default) {
				defaultRadio.checked = true;
			}
		});
	};

	if (adminRoleSel) {
		adminRoleSel.addEventListener("change", updateJoinRolePublishHints);
	}
	if (participantRoleSel) {
		participantRoleSel.addEventListener("change", updateJoinRolePublishHints);
	}
	if (applyRolesBtn) {
		applyRolesBtn.addEventListener("click", function (event) {
			event.preventDefault();
			applySuggestedRoles();
		});
	}

	const roomSwitcherCheckbox = document.getElementById("wi_100ms_multilingual_enabled");
	const roomSwitcherPanels = document.querySelectorAll(".wi-100ms-room-switcher-panel");
	const syncRoomSwitcherStreamSection = function () {
		const enabled = !roomSwitcherCheckbox || roomSwitcherCheckbox.checked;
		roomSwitcherPanels.forEach(function (panel) {
			panel.style.display = enabled ? "" : "none";
			panel.setAttribute("aria-hidden", enabled ? "false" : "true");
		});
	};
	if (roomSwitcherCheckbox) {
		roomSwitcherCheckbox.addEventListener("change", syncRoomSwitcherStreamSection);
	}
	syncRoomSwitcherStreamSection();

	if (tplSel && ajaxBase) {
		tplSel.addEventListener("change", function () {
			update100msSubdomainPairingStatus({ switchedTemplate: true });
			fetchTemplateDetails({ preferFetch: true, showTokenExpired: false }).catch(function () {});
		});
		if (tplSel.value) {
			if (!hydrateTemplateDetailsFromCache(tplSel.value)) {
				fetchTemplateDetails({ showTokenExpired: false }).catch(function () {});
			} else if (joinRolesWrap) {
				joinRolesWrap.style.display = "";
			}
		}
	}

	if (loadTBtn && tplSel && ajaxBase) {
		loadTBtn.addEventListener("click", async function () {
			const token = get100msToken();
			if (!token) {
				setTemplatesStatusText(
					typeof webinarignitionTranslations !== "undefined"
						? webinarignitionTranslations.someWrong || "Paste token first."
						: "Paste token first."
				);
				return;
			}
			loadTBtn.disabled = true;
			setTemplatesStatusText("...");
			try {
				const body = new URLSearchParams();
				body.append("action", "wi_100ms_fetch_templates");
				body.append("security", nonce100);
				body.append("management_token", token);
				const res = await fetch(ajaxBase, {
					method: "POST",
					headers: { "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8" },
					body,
					credentials: "same-origin",
				});
				const json = await res.json();
				if (!json.success) {
					const data = json.data || {};
					if (data.code === "token_expired") {
						setTemplatesStatusTokenExpired(data);
						return;
					}
					throw new Error(data.message || hmsI18n.request_failed || "Request failed");
				}
				if (!json.data || !Array.isArray(json.data.templates)) {
					throw new Error(hmsI18n.request_failed || "Request failed");
				}
				const keep = tplSel.value;
				const firstLabel = tplSel.options[0] ? tplSel.options[0].textContent : "";
				tplSel.innerHTML = "";
				const opt0 = document.createElement("option");
				opt0.value = "";
				opt0.textContent = firstLabel || "";
				tplSel.appendChild(opt0);
				json.data.templates.forEach(function (t) {
					const o = document.createElement("option");
					o.value = t.id;
					o.textContent = t.name || t.id;
					if (keep && keep === t.id) {
						o.selected = true;
					}
					tplSel.appendChild(o);
				});
				update100msSubdomainPairingStatus();
				const count =
					typeof json.data.count === "number" ? json.data.count : json.data.templates.length;
				if (count > 0) {
					const tpl =
						hmsI18n.loaded_templates || "Loaded %d template(s).";
					setTemplatesStatusText(tpl.replace("%d", String(count)));
					await fetchTemplateDetails({ preferFetch: true, showTokenExpired: true });
				} else {
					setTemplatesStatusText(
						hmsI18n.no_templates || "No templates returned. Check your 100ms account or token."
					);
					if (insightsWrap) {
						insightsWrap.style.display = "none";
					}
				}
			} catch (e) {
				setTemplatesStatusText(e.message || "Error");
			} finally {
				loadTBtn.disabled = false;
			}
		});
	}
});

