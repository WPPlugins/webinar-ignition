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

                        if ('' == url) {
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
})( jQuery );

document.addEventListener('DOMContentLoaded', async function() {
    const accordions = document.querySelectorAll('.wi_accordeon_section');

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

                const targetId = this.getAttribute('data-target');
                contentItems.forEach((content) => {
                    content.style.display = content.id === targetId ? 'block' : 'none';
                });
            });
        });

        const initialItem = accordion.querySelector('.wi_accordeon_control_active') || controlItems[0];
        if (initialItem) {
            initialItem.click();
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
	if (loadTBtn && tplSel && ajaxBase) {
		loadTBtn.addEventListener("click", async function () {
			const token = tokInput ? String(tokInput.value || "").trim() : "";
			if (!token) {
				if (statusEl) {
					statusEl.textContent =
						typeof webinarignitionTranslations !== "undefined"
							? webinarignitionTranslations.someWrong || "Paste token first."
							: "Paste token first.";
				}
				return;
			}
			const nonce = nonce100;
			loadTBtn.disabled = true;
			if (statusEl) {
				statusEl.textContent = "...";
			}
			try {
				const body = new URLSearchParams();
				body.append("action", "wi_100ms_fetch_templates");
				body.append("security", nonce);
				body.append("management_token", token);
				const res = await fetch(ajaxBase, {
					method: "POST",
					headers: { "Content-Type": "application/x-www-form-urlencoded; charset=UTF-8" },
					body,
					credentials: "same-origin",
				});
				const json = await res.json();
				if (!json.success || !json.data || !Array.isArray(json.data.templates)) {
					throw new Error(
						(json.data && json.data.message) ||
							(typeof webinarignitionTranslations !== "undefined"
								? webinarignitionTranslations.someWrong
								: "Request failed")
					);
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
				if (statusEl) {
					statusEl.textContent = "OK";
				}
			} catch (e) {
				if (statusEl) {
					statusEl.textContent = e.message || "Error";
				}
			} finally {
				loadTBtn.disabled = false;
			}
		});
	}
});

