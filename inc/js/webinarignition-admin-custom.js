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

// Wird erst nach DCL geladen, darf die Accordion-Initialisierung nicht verpassen:
// lazy registrieren (siehe Ende der Funktion).
async function wiAdminCustomInit() {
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
	let wi100msJoinRoleRepairs = [];
	let wi100msCurrentMode = "unknown";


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

	const deriveJoinRoleFallback = function (roles, kind, mode, excludeName) {
		const rows = (Array.isArray(roles) ? roles : []).filter(function (role) {
			return role && role.name && role.name !== excludeName;
		});
		const has = function (name) {
			return rows.some(function (role) {
				return role.name === name;
			});
		};
		if (kind === "admin") {
			const preferred = ["host", "broadcaster", "stage"];
			for (let i = 0; i < preferred.length; i++) {
				if (has(preferred[i])) {
					return preferred[i];
				}
			}
			const hostRow = rows.find(function (role) {
				return role.suggested_for === "host";
			});
			return hostRow ? hostRow.name : rows.length ? rows[0].name : "";
		}
		const direct = ["guest", "participant"];
		for (let i = 0; i < direct.length; i++) {
			if (has(direct[i])) {
				return direct[i];
			}
		}
		let attendees = rows.filter(function (role) {
			return role.suggested_for === "attendee" || role.suggested_for === "language_stream";
		});
		if (!attendees.length) {
			attendees = rows.filter(function (role) {
				return role.name.indexOf("viewer") === 0 || role.name.indexOf("participant-") === 0;
			});
		}
		if (mode === "conference") {
			const publishing = attendees.find(function (role) {
				return !!role.can_publish;
			});
			if (publishing) {
				return publishing.name;
			}
		} else if (mode === "webinar") {
			const watching = attendees.find(function (role) {
				return !role.can_publish;
			});
			if (watching) {
				return watching.name;
			}
		}
		if (attendees.length) {
			return attendees[0].name;
		}
		return rows.length ? rows[0].name : "";
	};

	const populateJoinRoleSelect = function (selectEl, roles, preferredValue, fallbackValue, kind, excludeName) {
		if (!selectEl) {
			return "";
		}
		const names = [];
		(Array.isArray(roles) ? roles : []).forEach(function (role) {
			if (role && role.name && names.indexOf(role.name) === -1) {
				names.push(role.name);
			}
		});
		if (!names.length) {
			return selectEl.value || preferredValue || "";
		}
		let keep = String(preferredValue || selectEl.value || "");
		if (keep && names.indexOf(keep) === -1) {
			// Derive from the roles in front of us: a suggestion stored in the payload may come
			// from an older rule set and must not win over the real role list.
			let fallback = deriveJoinRoleFallback(roles, kind || "participant", wi100msCurrentMode, excludeName || "");
			if (!fallback || names.indexOf(fallback) === -1) {
				fallback = fallbackValue && names.indexOf(fallbackValue) !== -1 ? fallbackValue : "";
			}
			if (names.indexOf(fallback) === -1) {
				fallback = names[0];
			}
			wi100msJoinRoleRepairs.push({ saved: keep, used: fallback });
			keep = fallback;
		}
		if (!keep) {
			keep = names[0];
		}
		selectEl.innerHTML = "";
		names.forEach(function (name) {
			const opt = document.createElement("option");
			opt.value = name;
			opt.textContent = name;
			selectEl.appendChild(opt);
		});
		selectEl.value = keep;
		return keep;
	};

	const renderJoinRoleWarnings = function () {
		const wrap = document.getElementById("wi-100ms-join-role-warnings");
		if (!wrap) {
			return;
		}
		wrap.innerHTML = "";
		wi100msJoinRoleRepairs.forEach(function (repair) {
			const p = document.createElement("p");
			p.className = "wi-100ms-insights-warn description";
			p.textContent = (
				hmsI18n.join_role_repaired ||
				'Saved join role "%1$s" does not exist in this template. Using "%2$s" instead.'
			)
				.replace("%1$s", repair.saved)
				.replace("%2$s", repair.used);
			wrap.appendChild(p);
		});
	};

	const updateModeVerdict = function () {
		const verdictEl = document.getElementById("wi-100ms-mode-verdict");
		if (!verdictEl) {
			return;
		}
		const textEl = verdictEl.querySelector(".wi-100ms-mode-verdict-text");
		const partRole = participantRoleSel ? String(participantRoleSel.value || "") : "";
		const role = partRole ? wi100msRolesByName[partRole] : null;
		const canPublish = role ? !!role.can_publish : null;
		const roleText = partRole || "—";
		let tone = "neutral";
		let text = "";
		if (!Object.keys(wi100msRolesByName).length) {
			tone = "neutral";
			text =
				hmsI18n.mode_roles_missing ||
				"Template roles not loaded yet. Load templates from 100ms to see how this webinar behaves for participants.";
		} else if (wi100msCurrentMode === "webinar") {
			tone = "success";
			text = (hmsI18n.mode_webinar_stage || 'Webinar: only the stage sends. Participants join as "%s" and watch.').replace(
				"%s",
				roleText
			);
		} else if (wi100msCurrentMode === "conference") {
			if (canPublish) {
				tone = "success";
				text = (
					hmsI18n.mode_conference_open ||
					'Conference: everyone can send and watch. The participant role "%s" may publish audio and video.'
				).replace("%s", roleText);
			} else {
				tone = "warning";
				text = (
					hmsI18n.mode_conference_view_only ||
					'Conference: participants watch only. The role "%s" cannot publish audio or video.'
				).replace("%s", roleText);
			}
		} else if (canPublish) {
			tone = "info";
			text = (
				hmsI18n.mode_unknown_publish ||
				'Style not detected. The participant role "%s" may publish audio and video.'
			).replace("%s", roleText);
		} else {
			tone = "warning";
			text = (
				hmsI18n.mode_unknown_view_only ||
				'Style not detected. The participant role "%s" cannot publish audio or video.'
			).replace("%s", roleText);
		}
		verdictEl.setAttribute("data-tone", tone);
		if (textEl) {
			textEl.textContent = text;
		}
	};

	const applyRolesBtn = document.getElementById("wi-100ms-apply-suggested-roles");
	const roomsListEl = document.getElementById("wi-100ms-language-rooms-list");
	const wi100msMaxRooms = (function () {
		let n =
			typeof wi_admin_100ms_ajax !== "undefined" && wi_admin_100ms_ajax
				? parseInt(wi_admin_100ms_ajax.max_rooms, 10)
				: 0;
		if ((!n || n < 1) && roomsListEl) {
			n = parseInt(roomsListEl.getAttribute("data-max-rooms"), 10) || 0;
		}
		return n > 0 ? n : 24;
	})();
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

	const has100msAppCredentials = function () {
		return (
			typeof wi_admin_100ms_ajax !== "undefined" &&
			wi_admin_100ms_ajax &&
			!!wi_admin_100ms_ajax.has_app_credentials
		);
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
		wi100msJoinRoleRepairs = [];
		wi100msCurrentMode = data.template_mode || "unknown";
		populateJoinRoleSelect(adminRoleSel, data.roles, savedAdminRole, wi100msSuggestedAdminRole, "admin", savedParticipantRole);
		populateJoinRoleSelect(participantRoleSel, data.roles, savedParticipantRole, wi100msSuggestedParticipantRole, "participant", adminRoleSel ? adminRoleSel.value : savedAdminRole);
		wi100msRolesByName = {};
		(Array.isArray(data.roles) ? data.roles : []).forEach(function (role) {
			if (role && role.name) {
				wi100msRolesByName[role.name] = role;
			}
		});
		renderJoinRoleWarnings();
		updateJoinRolePublishHints();
		updateModeVerdict();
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
				(hmsI18n.template_mode_line || "Template: %1$s, detected: %2$s")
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
		if (token) {
			body.append("management_token", token);
		}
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
		const hasOption = function (selectEl, value) {
			if (!selectEl || !value) {
				return false;
			}
			return Array.prototype.some.call(selectEl.options, function (opt) {
				return opt.value === value;
			});
		};
		if (adminRoleSel) {
			const adminValue = hasOption(adminRoleSel, wi100msSuggestedAdminRole)
				? wi100msSuggestedAdminRole
				: deriveJoinRoleFallback(
						Array.from(adminRoleSel.options).map(function (opt) {
							return { name: opt.value };
						}),
						"admin",
						wi100msCurrentMode,
						participantRoleSel ? participantRoleSel.value : ""
					);
			if (adminValue) {
				adminRoleSel.value = adminValue;
			}
		}
		if (participantRoleSel) {
			const partValue = hasOption(participantRoleSel, wi100msSuggestedParticipantRole)
				? wi100msSuggestedParticipantRole
				: deriveJoinRoleFallback(
						Array.from(participantRoleSel.options).map(function (opt) {
							return { name: opt.value };
						}),
						"participant",
						wi100msCurrentMode,
						adminRoleSel ? adminRoleSel.value : ""
					);
			if (partValue) {
				participantRoleSel.value = partValue;
			}
		}
		updateJoinRolePublishHints();
		updateModeVerdict();
		if (!wi100msSuggestedStreams.length) {
			return;
		}
		wi100msSuggestedStreams.forEach(function (stream, index) {
			if (index >= wi100msMaxRooms) {
				return;
			}
			ensureLanguageRow(index);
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
		participantRoleSel.addEventListener("change", function () {
			updateJoinRolePublishHints();
			updateModeVerdict();
		});
	}
	if (applyRolesBtn) {
		applyRolesBtn.addEventListener("click", function (event) {
			event.preventDefault();
			applySuggestedRoles();
		});
	}

	const roomSwitcherCheckbox = document.getElementById("wi_100ms_multilingual_enabled");
	const roomSwitcherPanels = document.querySelectorAll(".wi-100ms-room-switcher-panel");
	let wi100msRoomsReadyUi = false;
	const syncRoomSwitcherStreamSection = function () {
		const enabled = !roomSwitcherCheckbox || roomSwitcherCheckbox.checked;
		roomSwitcherPanels.forEach(function (panel) {
			if (panel.id === "wi-100ms-create-rooms-section" && wi100msRoomsReadyUi) {
				panel.style.display = "none";
			} else {
				panel.style.display = enabled ? "" : "none";
			}
			panel.setAttribute("aria-hidden", enabled ? "false" : "true");
		});
		if (applyRolesBtn && wi100msRoomsReadyUi) {
			applyRolesBtn.style.display = "none";
		}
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
			if (!token && !has100msAppCredentials()) {
				setTemplatesStatusText(
					typeof webinarignitionTranslations !== "undefined"
						? webinarignitionTranslations.someWrong || "Paste token first."
						: "Paste token first."
				);
				return;
			}
			// P91 #A1071: only hit the 100ms API when the JWT is not already expired.
			if (token && decodeTokenExp(token).expired && !has100msAppCredentials()) {
				updateTokenExpBadge();
				setTemplatesStatusTokenExpired({
					developer_url:
						typeof wi_admin_100ms_ajax !== "undefined" && wi_admin_100ms_ajax
							? wi_admin_100ms_ajax.developer_url
							: undefined,
				});
				return;
			}
			loadTBtn.disabled = true;
			setTemplatesStatusText("...");
			try {
				const body = new URLSearchParams();
				body.append("action", "wi_100ms_fetch_templates");
				body.append("security", nonce100);
				if (token) {
					body.append("management_token", token);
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

	// --------------------------------------------------------------------------
	// P91 #A1071 :: 100ms Admin UX (local tabs, token exp badge, inline rooms).
	// --------------------------------------------------------------------------

	const integrationRoot = document.getElementById("wi_100_ms_integration");

	// --- Local tabs (Status | Setup | Rooms) --------------------------------
	if (integrationRoot) {
		const tabButtons = integrationRoot.querySelectorAll(".wi-100ms-localtab");
		const tabPanels = integrationRoot.querySelectorAll(".wi-100ms-localtab-panel");
		const activateTab = function (name) {
			tabButtons.forEach(function (btn) {
				btn.classList.toggle("is-active", btn.getAttribute("data-wi-100ms-tab") === name);
			});
			tabPanels.forEach(function (panel) {
				panel.classList.toggle("is-active", panel.getAttribute("data-wi-100ms-panel") === name);
			});
		};
		tabButtons.forEach(function (btn) {
			btn.addEventListener("click", function () {
				activateTab(btn.getAttribute("data-wi-100ms-tab"));
			});
		});

		// Deep link from the live-room hint (#wi-100ms-app): open the phone-app tab, then scroll.
		if (window.location.hash === "#wi-100ms-app") {
			activateTab("phone");
			window.setTimeout(function () {
				var phoneTarget = document.getElementById("wi-100ms-app");
				if (phoneTarget && phoneTarget.scrollIntoView) {
					phoneTarget.scrollIntoView({ block: "center" });
				}
			}, 60);
		}
	}

	// --- Token exp badge (client-side JWT decode) ---------------------------
	const decodeTokenExp = function (token) {
		token = String(token || "").trim();
		if (!token) {
			return { hasToken: false, exp: null, expired: true };
		}
		const parts = token.split(".");
		if (parts.length < 2) {
			return { hasToken: true, exp: null, expired: false };
		}
		try {
			const json = atob(parts[1].replace(/-/g, "+").replace(/_/g, "/"));
			const payload = JSON.parse(json);
			if (payload && payload.exp) {
				const exp = parseInt(payload.exp, 10);
				return { hasToken: true, exp: exp, expired: exp * 1000 < Date.now() };
			}
		} catch (e) {
			// Not a decodable JWT: treat as no-exp (mirrors server behaviour).
		}
		return { hasToken: true, exp: null, expired: false };
	};
	const isTokenExpiredClient = function () {
		return decodeTokenExp(get100msToken()).expired;
	};
	const expBadge = document.getElementById("wi-100ms-token-exp-badge");
	const updateTokenExpBadge = function () {
		if (!expBadge) {
			return;
		}
		const meta = decodeTokenExp(get100msToken());
		if (!meta.hasToken) {
			expBadge.textContent = "";
			expBadge.style.color = "";
			return;
		}
		if (meta.expired) {
			expBadge.textContent =
				hmsI18n.token_expired_badge ||
				"Token expired. Paste a fresh token to load templates or create rooms.";
			expBadge.style.color = "#b32d2e";
			return;
		}
		if (meta.exp) {
			const d = new Date(meta.exp * 1000);
			const tpl = hmsI18n.token_valid_until || "Token valid until %s.";
			expBadge.textContent = tpl.replace("%s", d.toLocaleString());
			expBadge.style.color = "#1a7f37";
			return;
		}
		expBadge.textContent = hmsI18n.token_no_exp || "Token has no expiry date.";
		expBadge.style.color = "#50575e";
	};
	if (tokInput) {
		tokInput.addEventListener("input", updateTokenExpBadge);
		tokInput.addEventListener("change", updateTokenExpBadge);
	}
	updateTokenExpBadge();

	// --- Language room rows (add / remove, honour max) ----------------------
	const roomsList = roomsListEl;
	const addRoomBtn = document.getElementById("wi-100ms-add-language-room");
	const addRoomAdvisory = document.getElementById("wi-100ms-add-room-advisory");
	const softAdvisory = roomsList ? parseInt(roomsList.getAttribute("data-soft-advisory"), 10) || 12 : 12;
	const countLanguageRows = function () {
		return roomsList ? roomsList.querySelectorAll(".wi-100ms-language-row").length : 0;
	};
	const buildLanguageRow = function (index) {
		const row = document.createElement("div");
		row.className = "wi-100ms-language-row";
		row.setAttribute("data-wi-100ms-row", String(index));
		const base = "wi_100ms_language_streams[" + index + "]";
		row.innerHTML =
			'<div class="wi-100ms-language-default"><label>' +
			(hmsI18n.row_default || "Default stream") +
			'</label><input type="radio" name="wi_100ms_language_default" value="' + index + '"></div>' +
			'<div><label>' + (hmsI18n.row_label || "Room label") + '</label>' +
			'<input type="text" name="' + base + '[label]" value=""></div>' +
			'<div><label>' + (hmsI18n.row_code || "Code") + '</label>' +
			'<input type="text" name="' + base + '[language_code]" value=""></div>' +
			'<div><label>' + (hmsI18n.row_role || "Template role (optional)") + '</label>' +
			'<input type="text" name="' + base + '[hms_role]" value=""></div>' +
			'<div class="wi-100ms-language-status" data-wi-100ms-status-cell="' + index + '"><label>' +
			(hmsI18n.row_status || "Status") + '</label>' +
			'<input type="hidden" name="' + base + '[hms_room_id]" value="">' +
			'<span class="wi-100ms-status-ready" style="color:#1a7f37;font-weight:600;display:none;">' +
			(hmsI18n.room_ready || "Room ready") + '</span>' +
			'<span class="wi-100ms-status-missing"><span style="color:#b32d2e;font-weight:600;">' +
			(hmsI18n.no_room_yet || "No room yet") + '</span></span></div>' +
			'<div class="wi-100ms-language-remove"><button type="button" class="button-link wi-100ms-remove-language-room" style="color:#b32d2e;">' +
			(hmsI18n.remove_room || "Remove") + '</button></div>';
		return row;
	};
	function ensureLanguageRow(index) {
		if (!roomsList) {
			return;
		}
		if (document.querySelector('input[name="wi_100ms_language_streams[' + index + '][label]"]')) {
			return;
		}
		const anchor = addRoomBtn ? addRoomBtn.closest("p") : null;
		const row = buildLanguageRow(index);
		if (anchor && anchor.parentNode === roomsList) {
			roomsList.insertBefore(row, anchor);
		} else {
			roomsList.appendChild(row);
		}
	}
	const updateAddRoomState = function () {
		const count = countLanguageRows();
		if (addRoomBtn) {
			addRoomBtn.disabled = count >= wi100msMaxRooms;
		}
		if (addRoomAdvisory) {
			if (count >= wi100msMaxRooms) {
				addRoomAdvisory.textContent = (hmsI18n.max_rooms_reached || "Maximum number of rooms reached (%d).").replace("%d", String(wi100msMaxRooms));
			} else if (count >= softAdvisory) {
				addRoomAdvisory.textContent = (hmsI18n.add_room_advisory || "Around %d rooms is a practical maximum to manage live.").replace("%d", String(softAdvisory));
			} else {
				addRoomAdvisory.textContent = "";
			}
		}
	};
	if (addRoomBtn) {
		addRoomBtn.addEventListener("click", function (event) {
			event.preventDefault();
			if (countLanguageRows() >= wi100msMaxRooms) {
				updateAddRoomState();
				return;
			}
			ensureLanguageRow(countLanguageRows());
			updateAddRoomState();
			wi100msRoomsReadyUi = false;
		});
	}
	if (roomsList) {
		roomsList.addEventListener("click", function (event) {
			const btn = event.target.closest ? event.target.closest(".wi-100ms-remove-language-room") : null;
			if (!btn) {
				return;
			}
			event.preventDefault();
			if (countLanguageRows() <= 1) {
				return;
			}
			if (!window.confirm(hmsI18n.remove_confirm || "Remove this room row?")) {
				return;
			}
			const row = btn.closest(".wi-100ms-language-row");
			if (row) {
				row.parentNode.removeChild(row);
			}
			updateAddRoomState();
		});
	}
	updateAddRoomState();

	// --- Apply-suggested / Create / Recreate visibility ---------------------
	const createSection = document.getElementById("wi-100ms-create-rooms-section");
	const createBtn = document.getElementById("wi-100ms-create-rooms-now");
	const recreateBtn = document.getElementById("wi-100ms-recreate-rooms-now");
	const createStatus = document.getElementById("wi-100ms-create-rooms-status");
	const applyExtras = document.getElementById("wi-100ms-room-switcher-extras");
	const setCreateVisibility = function (roomsReady) {
		wi100msRoomsReadyUi = !!roomsReady;
		// When every language row already has a live room, hide create/apply/recreate noise.
		// They reappear when a row is incomplete or the host adds another room.
		if (createBtn) {
			createBtn.style.display = roomsReady ? "none" : "";
		}
		if (recreateBtn) {
			recreateBtn.style.display = roomsReady ? "none" : "";
		}
		if (createSection) {
			const switcherOn = !roomSwitcherCheckbox || roomSwitcherCheckbox.checked;
			createSection.style.display = roomsReady || !switcherOn ? "none" : "";
		}
		if (applyRolesBtn) {
			applyRolesBtn.style.display = roomsReady ? "none" : "";
		}
	};

	const setCreateStatus = function (message, isError) {
		if (!createStatus) {
			return;
		}
		createStatus.textContent = message || "";
		createStatus.style.color = isError ? "#b32d2e" : "#1a7f37";
	};

	const renderSaveNotices = function (notices) {
		const box = document.getElementById("wi-100ms-save-notices");
		if (!box) {
			return;
		}
		box.innerHTML = "";
		if (!notices) {
			return;
		}
		const add = function (cls, text) {
			const div = document.createElement("div");
			div.className = "notice " + cls + " inline";
			div.style.cssText = "margin:12px 0 18px;padding:12px 15px;";
			const p = document.createElement("p");
			p.textContent = text;
			div.appendChild(p);
			box.appendChild(div);
		};
		if (notices.token_failed) {
			add("notice-warning", hmsI18n.notice_token_failed || "100ms rejected the management token. Paste a fresh token and create rooms again.");
		}
		const created = parseInt(notices.created, 10) || 0;
		const missing = Array.isArray(notices.missing) ? notices.missing.filter(Boolean) : [];
		if (created > 0 && !missing.length) {
			add("notice-success", (hmsI18n.notice_created || "%d new 100ms room(s) created and codes stored.").replace("%d", String(created)));
		} else if (missing.length) {
			add("notice-warning", (hmsI18n.notice_missing || "Still missing a 100ms room and codes: %s.").replace("%s", missing.join(", ")));
		}
	};

	// Expose a hydrate entry point for the save flow (admin-dashboard.js) and the inline create.
	window.wiApply100msAdminPayload = function (payload) {
		if (!payload || typeof payload !== "object") {
			return;
		}
		const roomsRoot =
			document.getElementById("wi-100ms-language-rooms-list") ||
			integrationRoot ||
			document;
		const applyStreamStatus = function (stream) {
			const idx = parseInt(stream.index, 10);
			if (isNaN(idx)) {
				return;
			}
			const hidden = roomsRoot.querySelector(
				'input[name="wi_100ms_language_streams[' + idx + '][hms_room_id]"]'
			);
			if (hidden) {
				hidden.value = stream.room_id || "";
			}
			const cell = roomsRoot.querySelector('[data-wi-100ms-status-cell="' + idx + '"]');
			if (cell) {
				const ready = cell.querySelector(".wi-100ms-status-ready");
				const miss = cell.querySelector(".wi-100ms-status-missing");
				if (ready) {
					ready.style.display = stream.ready ? "" : "none";
				}
				if (miss) {
					miss.style.display = stream.ready ? "none" : "";
				}
			}
		};
		const streams = Array.isArray(payload.streams) ? payload.streams : [];
		streams.forEach(applyStreamStatus);
		if (Array.isArray(payload.streams_full)) {
			payload.streams_full.forEach(applyStreamStatus);
		}
		setCreateVisibility(!!payload.rooms_ready);
		// Status pill + summary.
		const pill = document.getElementById("wi-100ms-status-pill");
		if (pill) {
			pill.classList.toggle("is-ready", !!payload.rooms_ready);
			pill.classList.toggle("is-pending", !payload.rooms_ready);
			pill.textContent = payload.rooms_ready
				? hmsI18n.status_ready || "Ready"
				: hmsI18n.status_pending || "Setup needed";
		}
		if (payload.notices) {
			renderSaveNotices(payload.notices);
		}
	};

	const createRooms = async function (recreate) {
		if (!ajaxBase) {
			return;
		}
		if (isTokenExpiredClient() && !has100msAppCredentials()) {
			updateTokenExpBadge();
			setCreateStatus(hmsI18n.token_expired_badge || "Token expired. Paste a fresh token to load templates or create rooms.", true);
			return;
		}
		const confirmMsg = recreate
			? hmsI18n.recreate_confirm || "Recreate all 100ms rooms now? Existing room links will stop working after this."
			: hmsI18n.create_confirm || "Create 100ms rooms and join codes now?";
		if (!window.confirm(confirmMsg)) {
			return;
		}
		const webinarIdInput = document.querySelector('input[name="id"]');
		const webinarId = webinarIdInput ? webinarIdInput.value : "";
		if (!webinarId) {
			return;
		}
		if (createBtn) {
			createBtn.disabled = true;
		}
		if (recreateBtn) {
			recreateBtn.disabled = true;
		}
		setCreateStatus(hmsI18n.creating || "Creating rooms...", false);
		try {
			const body = new URLSearchParams();
			body.append("action", "wi_100ms_create_room");
			body.append("security", nonce100);
			body.append("webinar_id", webinarId);
			const createToken = get100msToken();
			if (createToken) {
				body.append("management_token", createToken);
			}
			body.append("recreate", recreate ? "yes" : "no");
			// Include unsaved Add-room rows so Create can provision rooms before Save & Update.
			body.append(
				"wi_100ms_multilingual_enabled",
				roomSwitcherCheckbox && roomSwitcherCheckbox.checked ? "yes" : "no"
			);
			const defaultRadio = document.querySelector('input[name="wi_100ms_language_default"]:checked');
			if (defaultRadio) {
				body.append("wi_100ms_language_default", defaultRadio.value);
			}
			const roomsFormRoot =
				document.getElementById("wi-100ms-language-rooms-list") ||
				integrationRoot ||
				document;
			roomsFormRoot
				.querySelectorAll('input[name^="wi_100ms_language_streams["]')
				.forEach(function (input) {
					if (!input.name || input.type === "radio") {
						return;
					}
					body.append(input.name, input.value || "");
				});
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
					updateTokenExpBadge();
				}
				setCreateStatus(data.message || hmsI18n.create_failed || "Could not create rooms.", true);
				return;
			}
			window.wiApply100msAdminPayload(json.data || {});
			const createdCount = json.data && json.data.notices ? parseInt(json.data.notices.created, 10) || 0 : 0;
			const stillMissing =
				json.data && json.data.notices && Array.isArray(json.data.notices.missing)
					? json.data.notices.missing.filter(Boolean)
					: [];
			if (stillMissing.length) {
				setCreateStatus(
					(hmsI18n.notice_missing || "Still missing a 100ms room and codes: %s.").replace(
						"%s",
						stillMissing.join(", ")
					),
					true
				);
			} else {
				setCreateStatus(
					createdCount > 0
						? hmsI18n.create_done || "Rooms created."
						: hmsI18n.create_done || "Rooms created.",
					false
				);
			}
		} catch (e) {
			setCreateStatus(e.message || hmsI18n.create_failed || "Could not create rooms.", true);
		} finally {
			if (createBtn) {
				createBtn.disabled = false;
			}
			if (recreateBtn) {
				recreateBtn.disabled = false;
			}
		}
	};
	if (createBtn) {
		createBtn.addEventListener("click", function (event) {
			event.preventDefault();
			createRooms(false);
		});
	}
	if (recreateBtn) {
		recreateBtn.addEventListener("click", function (event) {
			event.preventDefault();
			createRooms(true);
		});
	}
	if (addRoomBtn) {
		addRoomBtn.addEventListener("click", function () {
			setCreateVisibility(false);
		});
	}

	// Initial visibility: hide the create-missing action when every row is already live.
	(function () {
		if (!createSection) {
			return;
		}
		let allReady = true;
		let rowCount = 0;
		integrationRoot &&
			integrationRoot.querySelectorAll(".wi-100ms-language-status").forEach(function (cell) {
				rowCount++;
				const ready = cell.querySelector(".wi-100ms-status-ready");
				if (!ready || ready.style.display === "none") {
					allReady = false;
				}
			});
		setCreateVisibility(rowCount > 0 && allReady);
	})();
}

if ( document.readyState === 'loading' ) {
	document.addEventListener( 'DOMContentLoaded', wiAdminCustomInit );
} else {
	wiAdminCustomInit();
}


// --------------------------------------------------------------------------
// Daily.co :: create the webinar's room from the Daily settings tab.
// --------------------------------------------------------------------------
async function wiAdminDailyInit() {
	const root = document.getElementById("wi_daily_integration_root");
	const createBtn = document.getElementById("wi-daily-create-room");
	if (!root || !createBtn) {
		return;
	}
	let i18n = {};
	if (root.dataset && root.dataset.wiDailyI18n) {
		try {
			i18n = JSON.parse(root.dataset.wiDailyI18n) || {};
		} catch (e) {
			i18n = {};
		}
	}
	const ajaxBase =
		typeof ajaxurl !== "undefined" && ajaxurl
			? ajaxurl
			: typeof wi_admin_100ms_ajax !== "undefined" && wi_admin_100ms_ajax && wi_admin_100ms_ajax.url
				? wi_admin_100ms_ajax.url
				: "";
	const nonce =
		typeof webinarignitionTranslations !== "undefined" && webinarignitionTranslations.ajax_nonce
			? webinarignitionTranslations.ajax_nonce
			: "";
	const statusEl = document.getElementById("wi-daily-create-status");
	const pill = document.getElementById("wi-daily-room-pill");
	const summary = document.getElementById("wi-daily-status-summary");

	const setStatus = function (message, isError) {
		if (!statusEl) {
			return;
		}
		statusEl.textContent = message || "";
		statusEl.style.color = isError ? "#b32d2e" : "#1a7f37";
	};

	createBtn.addEventListener("click", async function (event) {
		event.preventDefault();
		if (!ajaxBase) {
			setStatus(i18n.create_failed || "Could not create the room.", true);
			return;
		}
		if (!window.confirm(i18n.create_confirm || "Create the Daily room for this webinar now?")) {
			return;
		}
		const webinarIdInput = document.querySelector('input[name="id"]');
		const webinarId = webinarIdInput ? webinarIdInput.value : root.dataset.wiDailyWebinar;
		if (!webinarId) {
			setStatus(i18n.create_failed || "Could not create the room.", true);
			return;
		}
		createBtn.disabled = true;
		setStatus(i18n.creating || "Creating room...", false);
		try {
			const body = new URLSearchParams();
			body.append("action", "wi_daily_create_room");
			body.append("security", nonce);
			body.append("webinar_id", webinarId);
			["wi_daily_api_key", "wi_daily_domain", "wi_daily_region"].forEach(function (name) {
				const field = document.getElementById(name);
				if (field && field.value) {
					body.append(name, field.value);
				}
			});
			const res = await fetch(ajaxBase, {
				method: "POST",
				headers: { "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8" },
				body,
				credentials: "same-origin",
			});
			const json = await res.json();
			if (!json.success) {
				const data = json.data || {};
				setStatus(data.message || i18n.create_failed || "Could not create the room.", true);
				return;
			}
			const payload = json.data || {};
			setStatus(i18n.created || "Room created.", false);
			if (pill) {
				pill.classList.toggle("is-ready", !!payload.room_ready);
				pill.classList.toggle("is-pending", !payload.room_ready);
				pill.textContent = payload.room_ready
					? i18n.status_ready || "Ready"
					: i18n.status_pending || "Not ready";
			}
			// The whole panel is server-rendered, so update every visible line here: the host
			// should see the finished state without reloading the page.
			const connectionPill = document.getElementById("wi-daily-connection-pill");
			if (connectionPill && payload.configured) {
				connectionPill.classList.remove("is-pending");
				connectionPill.classList.add("is-ready");
				connectionPill.textContent = i18n.status_connected || "Connected";
			}
			if (summary) {
				summary.textContent = payload.room_ready
					? i18n.status_summary_ready ||
						"This webinar has its own Daily room. Saving the webinar keeps it."
					: i18n.status_summary_pending ||
						"Enter the two values and save, or create the room right away with the button below.";
			}
			if (payload.room_name) {
				let roomLine = document.getElementById("wi-daily-room-url");
				if (!roomLine) {
					roomLine = document.createElement("p");
					roomLine.className = "description";
					roomLine.id = "wi-daily-room-url";
					roomLine.style.margin = "6px 0 0";
					if (summary && summary.parentNode) {
						summary.parentNode.insertBefore(roomLine, summary.nextSibling);
					}
				}
				roomLine.textContent = (i18n.room_label || "Room:") + " ";
				const code = document.createElement("code");
				code.textContent = payload.room_name;
				roomLine.appendChild(code);
			}
			// Everything was written server-side, so the form is clean again: drop the dirty flag
			// that colours the floating Save button (assets/webinarignition-admin.js).
			const editApp = document.getElementById("editApp");
			if (editApp) {
				editApp.classList.remove("dirty");
			}
			if (typeof jQuery !== "undefined") {
				jQuery(document).trigger("wi_daily_room_created", [payload]);
			}
		} catch (e) {
			setStatus(i18n.create_failed || "Could not create the room.", true);
		} finally {
			createBtn.disabled = false;
		}
	});
}

if ( document.readyState === 'loading' ) {
	document.addEventListener( 'DOMContentLoaded', wiAdminDailyInit );
} else {
	wiAdminDailyInit();
}
