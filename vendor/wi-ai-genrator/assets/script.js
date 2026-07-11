jQuery(document).ready(function($) {
    'use strict';

    // Store session key in window scope
    window.wiSessionKey = null;

    function wiCreateHideAdvancedPanels() {
        $('.wi-create-other-ways, .wi-create-more-options, .wi-create-datetime-options').hide();
        $('#wi-create-new-webinar-btn-wrap').hide();
    }

    // =================== STEP 1: BASIC INFO ===================

    $('#wi-btn-start').on('click', function(e) {
        e.preventDefault();

        const audience = $('#target_audience').val().trim();
        const goal = $('#primary_goal').val().trim();
        const title = $('#webinar_title').val().trim();
        const hostName = $('#host_name').val().trim();
        const aiLanguage = $('#wi_ai_language').val() || '';

        // Validation
        if (!title || !audience || !goal) {
            alert(wiAiGen.fillFieldsmsg || 'Please fill all fields');
            return;
        }

        // Disable button
        $(this).prop('disabled', true).text(wiAiGen.loadingmsg || 'Loading...');

        // AJAX: Start wizard
        $.ajax({
            url: wiAiGen.ajax_url,
            type: 'POST',
            dataType: 'json',
            data: {
                action: 'wi_start_wizard',
                target_audience: audience,
                primary_goal: goal,
				webinar_title: title,
                host_name: hostName,
                wi_ai_language: aiLanguage,
                nonce: wiAiGen.nonce
            },
            success: function(response) {
                if (response.success) {
                    window.wiSessionKey = response.data.session_key;
                    console.log('Session created:', window.wiSessionKey);

                    wiCreateHideAdvancedPanels();
                    // Move to step 2
                    $('#wi-step-1').fadeOut(300, function() {
                        $('#wi-step-2').fadeIn(300);
                    });
                    } else {
                    alert((wiAiGen.errorPrefix || 'Error: ') + (response.data.message || (wiAiGen.unknownErrormsg || 'Unknown error')));
                    $('#wi-btn-start').prop('disabled', false).text(wiAiGen.continueBtnmsg || 'Continue →');
                }
            },
            error: function(xhr, status, error) {
                console.error('AJAX Error:', error, xhr.responseText);
                alert((wiAiGen.connectionErrorPrefix || 'Connection error: ') + error);
                $('#wi-btn-start').prop('disabled', false).text(wiAiGen.continueBtnmsg || 'Continue →');
            }
        });
    });

    // =================== STEP 2: CONTENT URLS & GENERATE ===================

    $('#wi-btn-generate').on('click', function(e) {
        e.preventDefault();

        if (!window.wiSessionKey) {
            alert(wiAiGen.sessionExpiredmsg || 'Session expired. Please start over.');
            return;
        }

        const websiteUrl = $('#website_url').val().trim();
        const socialUrls = $('#social_urls').val().trim();
        const webinarType = $('#webinar_type').val() || 'live';

        wiCreateHideAdvancedPanels();
        // Show loading state
        const $btn = $(this);
        $btn.prop('disabled', true).text(wiAiGen.generateBtnmsg || '🤖 Generating...');
        $('#wi-loading').show();

        // AJAX: Generate webinar
        $.ajax({
            url: wiAiGen.ajax_url,
            type: 'POST',
            dataType: 'json',
            data: {
                action: 'wi_confirm_and_generate',
                session_key: window.wiSessionKey,
                website_url: websiteUrl,
                webinar_type: webinarType,
                social_urls: socialUrls,
                nonce: wiAiGen.nonce
            },
            timeout: 120000, // 2 minutes timeout
            success: function(response) {
                console.log('Generation response:', response);

                if (response.success) {
                    const jsonContent = response.data.content || null;

                    // Log for debugging
                    console.log('JSON content available:', !!jsonContent);
                    console.log('JSON content length:', jsonContent ? jsonContent.length : 0);

                    if (!jsonContent || jsonContent.trim().length === 0) {
                        console.error('❌ No content received from server');
                        alert(wiAiGen.noContentmsg || '❌ Error: No content was generated. Please try again.');
                        $('#wi-loading').hide();
                        $btn.prop('disabled', false).text(wiAiGen.generatewebinarBtnmsg || '🤖 Generate Webinar →');
                        return;
                    }

                    // Hide loading
                    $('#wi-loading').hide();

                    // Show edit button popup
                    showPublishPathStep(jsonContent);
                } else {
                    const errorMsg = response.data.message || (wiAiGen.unknownErrormsg || 'Unknown error occurred');
                    console.error('Generation failed:', errorMsg);
                    alert((wiAiGen.errorPrefix || '❌ Error: ') + errorMsg);

                    $('#wi-loading').hide();
                    $btn.prop('disabled', false).text(wiAiGen.generatewebinarBtnmsg || '🤖 Generate Webinar →');
                }
            },
            error: function(xhr, status, error) {
                console.error('AJAX Error:', error, xhr.responseText);

                let errorMsg = 'Connection error: ' + error;

                // Try to parse error response
                try {
                    const response = JSON.parse(xhr.responseText);
                    if (response.data && response.data.message) {
                        errorMsg = response.data.message;
                    }
                } catch (e) {
                    // Response is not JSON
                }

                alert((wiAiGen.errorPrefixShort || '❌ ') + errorMsg);

                $('#wi-loading').hide();
                $btn.prop('disabled', false).text(wiAiGen.generatewebinarBtnmsg || '🤖 Generate Webinar →');
            }
        });
    });

    // =================== HELPER FUNCTIONS ===================

    /**
     * Validate email format
     */
    function isValidEmail(email) {
        const re = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
        return re.test(email);
    }

    function setPageOutputPath(path) {
        const value = (path === 'page_builder') ? 'page_builder' : (path === 'standard' ? 'standard' : '');
        window.wiPageOutputPath = value;
        const $hidden = $('#wi_page_output_path');
        if ($hidden.length) {
            $hidden.val(value);
        }
    }

    function publishPathRecommendBuiltIn() {
        if (typeof wiAiGen !== 'undefined' && wiAiGen.publishPathRecommendBuiltIn !== undefined) {
            return wiAiGen.publishPathRecommendBuiltIn === 1 || wiAiGen.publishPathRecommendBuiltIn === true;
        }
        const $step = $('#wi-step-3');
        return !$step.length || $step.attr('data-wi-recommend-builtin') === '1';
    }

    function syncPublishPathContinueBtn() {
        const $btn = $('#wi-btn-publish-continue');
        if (!$btn.length) {
            return;
        }
        if (publishPathRecommendBuiltIn()) {
            $btn.prop('disabled', false);
            return;
        }
        const picked = $('input[name="wi_publish_path"]:checked').length > 0;
        $btn.prop('disabled', !picked);
    }

    function bindPublishPathCards() {
        $('.wi-publish-path-card').off('click.wiPath').on('click.wiPath', function() {
            const path = $(this).data('wi-publish-path') || 'standard';
            $('.wi-publish-path-card').removeClass('is-selected');
            $(this).addClass('is-selected');
            $(this).find('input[type="radio"]').prop('checked', true);
            setPageOutputPath(path);
            syncPublishPathContinueBtn();
        });
        $('input[name="wi_publish_path"]').off('change.wiPath').on('change.wiPath', function() {
            setPageOutputPath($(this).val());
            $('.wi-publish-path-card').removeClass('is-selected');
            $('.wi-publish-path-card[data-wi-publish-path="' + $(this).val() + '"]').addClass('is-selected');
            syncPublishPathContinueBtn();
        });
    }

    function renderFirstWebinarReference() {
        const ref = wiAiGen.firstWebinarReference || null;
        const $el = $('#wi-publish-path-reference');
        if (!$el.length || !ref || !ref.reg_view_url) {
            return;
        }
        const label = wiAiGen.pathReferencePrefix || 'Reference from your latest AI webinar:';
        const title = ref.title || ('#' + ref.id);
        let html = label + ' <a href="' + ref.reg_view_url + '" target="_blank" rel="noopener noreferrer">' + title + '</a>';
        if (ref.ty_view_url) {
            html += ' · <a href="' + ref.ty_view_url + '" target="_blank" rel="noopener noreferrer">' + (wiAiGen.pathReferenceTy || 'Thank-you') + '</a>';
        }
        $el.html(html).show();
    }

    /**
     * Step 3: built-in vs page builder, then create webinar.
     */
    function showPublishPathStep(jsonContent) {
        fillTextarea(jsonContent);
        if (publishPathRecommendBuiltIn()) {
            setPageOutputPath('standard');
        } else {
            setPageOutputPath('');
            $('input[name="wi_publish_path"]').prop('checked', false);
            $('.wi-publish-path-card').removeClass('is-selected');
        }
        bindPublishPathCards();
        renderFirstWebinarReference();
        syncPublishPathContinueBtn();
        $('#wi-step-2').fadeOut(300, function() {
            $('#wi-step-3').fadeIn(300);
        });
        $('#wi-btn-publish-continue').off('click.wiPublish').on('click.wiPublish', function(e) {
            e.preventDefault();
            const path = $('input[name="wi_publish_path"]:checked').val() || '';
            if (!path) {
                alert(wiAiGen.publishPathPickRequiredMsg || 'Please choose how you want to publish registration.');
                return;
            }
            setPageOutputPath(path);
            $(this).prop('disabled', true);
            clickCreateNewAppBtn();
        });
    }

    /**
     * Click the createnewappBTN button
     */
    function clickCreateNewAppBtn() {
        const $btn = $('#createnewappBTN');
        if ($btn.length) {
            $btn.trigger('click');
            console.log('Clicked createnewappBTN button');
        } else {
            console.warn('Button #createnewappBTN not found');
        }
    }

    /**
     * Fill the external textarea with JSON content
     */
    function fillTextarea(jsonContent) {
        console.log('fillTextarea called with:', {
            hasContent: !!jsonContent,
            contentLength: jsonContent ? jsonContent.length : 0
        });

        if (!jsonContent || jsonContent.trim().length === 0) {
            console.error('❌ No content provided to fillTextarea');
            alert(wiAiGen.noContentToFillmsg || 'Error: No content available to fill the textarea.');
            return;
        }

        const $textarea = $('#importcode');
        if ($textarea.length) {
            $textarea.val(jsonContent);
            // Show success message
            $('#wi-success-message').html(
                '<p style="color: green; font-weight: bold;">' + (wiAiGen.textareaSuccessTitle || '✅ Webinar generated successfully!') + '</p>' +
                '<p>' + (wiAiGen.textareaSuccessBody || 'JSON content has been filled in the importcode textarea.') + '</p>'
            ).show();
            console.log('✅ Filled importcode textarea with JSON content');
        } else {
            console.warn('⚠️ Textarea #importcode not found, will retry after delay');
            // Retry after a short delay in case the textarea hasn't loaded yet
            setTimeout(function() {
                const $retryTextarea = $('#importcode');
                if ($retryTextarea.length) {
                    $retryTextarea.val(jsonContent);
                    $('#wi-success-message').html(
                        '<p style="color: green; font-weight: bold;">' + (wiAiGen.textareaSuccessTitle || '✅ Webinar generated successfully!') + '</p>' +
                        '<p>' + (wiAiGen.textareaSuccessBody || 'JSON content has been filled in the importcode textarea.') + '</p>'
                    ).show();
                    console.log('✅ Filled importcode textarea on retry');
                } else {
                    console.error('❌ Textarea #importcode still not found after retry');
                    alert(wiAiGen.textareaNotFoundmsg || 'Textarea #importcode not found. Please check the page.');
                }
            }, 500);
        }
    }
});
