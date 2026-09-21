
(function ($) {
    var wiSharedObj = (typeof wiJsObj !== 'undefined') ? wiJsObj : {};

    function wiSharedData() {
        return window.webinarData || window.WEBINARIGNITION || {};
    }

    function wiSharedAjaxUrl() {
        var data = wiSharedData();
        return wiSharedObj.ajaxurl || data.ajaxurl || data.ajax_url || window.ajaxurl || '/wp-admin/admin-ajax.php';
    }

    function wiSharedNonce() {
        var data = wiSharedData();
        return wiSharedObj.ajax_nonce || data.nonce || data.ajax_nonce || data.security || '';
    }

    function wiSharedLang() {
        var data = wiSharedData();
        return wiSharedObj.webinar_lang || data.webinar_lang || '';
    }

    var chatStarted = false;
    var chatBlocked = false;
    var chatRefreshTimer = null;
    var chatRefreshInFlight = false;
    var chatRefreshErrorCount = 0;
    var chatNodeHeartbeatMs = 300000;
    var chatNodeFallbackMinMs = 3000;
    var chatNodeFallbackMaxMs = 15000;
    var wiChatInitialLoadDone = false;
    var wiChatLoadHasCompletedOnce = false;
    var wiChatUnreadCount = 0;
    var wiChatImpulseAt = 0;
    var wiChatVisibilityCheckTimer = null;
    var wiChatWasDisplayed = false;

    $(document).on('click', '#chatQuestion', function (event) {
        if (event) {
            event.preventDefault();
            event.stopPropagation();
        }
        var btn = $(this);

        var question = $("#question").val().trim();

        if (question === "") {
            $("#question").addClass("errorField");
        } else {
            $("#question").removeClass("errorField");

            var name = $("#optName").val();
            var email = $("#optEmail").val();
            var lead = $("#leadID").val();
            var app_id = btn.data('app_id');
            var video_live_time = btn.data('video_live_time');
                video_live_time        = new Date(video_live_time).getTime();
            var timeNow                = Date.now();
            var timeDifference         = timeNow - video_live_time;
            var webinarTime            = ( isFinite(timeDifference) ? (timeDifference) / 60000 : null );
            var is_first_question      = localStorage.getItem('webinar_'+app_id+'_question_submitted') ? false : true;
            var last_message = false;

            var last_message_container = $('#chatQAMessages .wi_msg_container:last-child');

            if (last_message_container.length) {
                last_message = $(last_message_container[0]).data('id');
            }

            var data = {
                action: 'webinarignition_submit_chat_question',
                app_id: app_id,
                security: wiSharedNonce(),
                name: name,
                email: email,
                question: question,
                lead: lead,
                is_first_question: lead,
                webinarTime: ( webinarTime !== null && isFinite(webinarTime) ? webinarTime.toFixed() : '' )
            };

            if (last_message) {
                data.last_message = last_message;
            }

            ajaxRequest(data, function(response) {
                if(is_first_question && response) {
                    localStorage.setItem('webinar_'+app_id+'_question_submitted', true);
                }

                if (response.chat_messages && response.chat_messages.length) {
                    $.each(response.chat_messages, function(i, message) {
                        appendChatMessage(message);
                    });

                    $("#chatQAMessages").scrollTop($("#chatQAMessages")[0].scrollHeight);
                }

                if (response.chat_messages_deleted && response.chat_messages_deleted.length) {
                    deleteChatMessages(response.chat_messages_deleted);
                }

                $("#question").val('');

                chatStarted = true;
            }, function(response) {
                console.log(response);
            });
        }

        return false;
    });

    $(document).ready(function () {
        loadChatMessages();
    });

    $(window).on('resize', function () {});

    $(window).on('load', function () {
        if (!wiChatInitialLoadDone && $('#chatQAMessages .wi_msg_container').length === 0) {
            loadChatMessages();
        }
    });

    $(window).on('scroll', function (event) {});

    $(document).on('wi_ajax_request_event', function (e) {
      ajaxRequest(e.originalEvent.detail);
    });

    function loadChatMessages() {
        var chatQArea = $('#chatQArea');
        if (!chatQArea.length) return true;

        var app_id = chatQArea.data('app_id');
        var email = chatQArea.data('email');
        var hostView = chatQArea.data('host-view') === 1 || chatQArea.data('host-view') === '1';

        ajaxRequest({
            action: 'webinarignition_load_chat_messages',
            app_id: app_id,
            email: email,
            lead: $('#leadID').val() || chatQArea.data('lead') || '',
            host_view: hostView ? '1' : '0',
            security: wiSharedNonce()
        }, function(response) {
            wiChatInitialLoadDone = true;
            if (response.chat_messages && response.chat_messages.length) {
                var wiIncomingCount = 0;
                $.each(response.chat_messages, function(i, message) {
                    var wiIsNew = !(message.ID && $('#wi_msg_' + message.ID).length);
                    appendChatMessage(message);
                    if (wiIsNew && 'incoming' === message.type && wiChatLoadHasCompletedOnce) {
                        wiIncomingCount++;
                    }
                });

                scrollChatToBottom();

                if (wiIncomingCount > 0 && wiChatLoadHasCompletedOnce) {
                    wiChatAnswerArrived(wiIncomingCount);
                }
            }

            wiChatLoadHasCompletedOnce = true;

            if (chatHasParticipantIdentity(chatQArea)) {
                chatStarted = true;
            }

            scrollChatToBottom();
            scheduleChatRefresh(getNextChatRefreshDelay());
            wiApplyChatBubblePaint();
        }, function(response) {
            wiChatInitialLoadDone = true;
            if (chatHasParticipantIdentity(chatQArea)) {
                chatStarted = true;
            }
            scheduleChatRefresh(getNextChatRefreshDelay());
            console.log(response);
        });
    }

    function getChatBasePeriod() {
        var chatQArea = $('#chatQArea');
        var period = parseInt(chatQArea.data('refresh'), 10) * 1000;

        return period > 0 ? period : 10000;
    }

    function getNodeConnectionStatus() {
        if (
            window.wiLiveCtaManager &&
            typeof window.wiLiveCtaManager.getConnectionStatus === 'function'
        ) {
            return window.wiLiveCtaManager.getConnectionStatus();
        }

        return null;
    }

    function isNodeRelayEnabled() {
        var wi = window.WEBINARIGNITION || {};
        return wi.enable_third_party_server === 1 ||
            wi.enable_third_party_server === '1' ||
            wi.enable_third_party_server === true;
    }

    function isNodeChatHealthy() {
        var status = getNodeConnectionStatus();

        return isNodeRelayEnabled() &&
            !!status &&
            (status.isConnected || status.state === 'authenticated');
    }

    function chatHasParticipantIdentity(chatQArea) {
        if (!chatQArea || !chatQArea.length) {
            return false;
        }

        var lead = String(chatQArea.data('lead') || '').trim();
        if (lead.length >= 20) {
            return true;
        }

        var email = String(chatQArea.data('email') || '').trim();
        return email.length > 0 && email.indexOf('@') > 0;
    }

    function getNextChatRefreshDelay() {
        var basePeriod = getChatBasePeriod();

        if (isNodeChatHealthy()) {
            return Math.max(basePeriod * 3, 15000);
        }

        if (isNodeRelayEnabled()) {
            return Math.min(
                chatNodeFallbackMaxMs,
                Math.max(chatNodeFallbackMinMs, basePeriod) * Math.max(1, chatRefreshErrorCount + 1)
            );
        }

        return basePeriod;
    }

    function scheduleChatRefresh(delay) {
        if (chatRefreshTimer) {
            clearTimeout(chatRefreshTimer);
        }

        chatRefreshTimer = setTimeout(function() {
            refreshChatMessages();
        }, delay);
    }

    function getLastMessageId() {
        var last_message = false;
        var last_message_container = $('#chatQAMessages .wi_msg_container:last-child');

        if (last_message_container.length) {
            last_message = $(last_message_container[0]).data('id');
        }

        return last_message;
    }

    function buildChatRefreshData() {
        var chatQArea = $('#chatQArea');
        var hostView = chatQArea.data('host-view') === 1 || chatQArea.data('host-view') === '1';
        var data = {
            action: 'webinarignition_refresh_chat_messages',
            app_id: chatQArea.data('app_id'),
            email: chatQArea.data('email'),
            lead: $('#leadID').val() || chatQArea.data('lead') || '',
            host_view: hostView ? '1' : '0',
            security: wiSharedNonce()
        };
        var last_message = getLastMessageId();

        if (last_message) {
            data.last_message = last_message;
        }

        return data;
    }

    function handleChatRefreshResponse(response) {
        if (response.chat_messages && response.chat_messages.length) {
            var wiIncomingCount = 0;
            $.each(response.chat_messages, function(i, message) {
                var wiIsNew = !(message.ID && $('#wi_msg_' + message.ID).length);
                appendChatMessage(message);
                if (wiIsNew && 'incoming' === message.type) {
                    wiIncomingCount++;
                }
            });

            scrollChatToBottom();

            if (wiIncomingCount > 0 && chatStarted) {
                wiChatAnswerArrived(wiIncomingCount);
            }
        }

        if (response.chat_messages_deleted && response.chat_messages_deleted.length) {
            deleteChatMessages(response.chat_messages_deleted);
        }
    }

    function scrollChatToBottom() {
        var messages = $('#chatQAMessages');
        if (!messages.length || !messages[0]) {
            return;
        }

        function applyScroll() {
            messages.scrollTop(messages[0].scrollHeight);
        }

        applyScroll();
        if (window.requestAnimationFrame) {
            window.requestAnimationFrame(applyScroll);
        }
        setTimeout(applyScroll, 80);
    }

    function wiChatTabLink() {
        var chatQArea = $('#chatQArea');
        var pane = chatQArea.length ? chatQArea.closest('.wi-tab-pane') : $();
        if (!pane.length || !pane.attr('id')) {
            return $();
        }
        return $('a[data-toggle="tab"][href="#' + pane.attr('id') + '"]');
    }

    function wiChatTabIsActive() {
        var link = wiChatTabLink();
        return link.length && link.hasClass('active');
    }

    function wiChatHostView() {
        var chatQArea = $('#chatQArea');
        return chatQArea.data('host-view') === 1 || chatQArea.data('host-view') === '1';
    }

    function wiChatPreviewMode() {
        try {
            return new URLSearchParams(window.location.search).get('preview') === 'true';
        } catch (e) {
            return false;
        }
    }

    function wiChatUpdateBadge() {
        var link = wiChatTabLink();
        if (!link.length) {
            return;
        }
        if (wiChatUnreadCount > 0) {
            var badge = link.find('.wi-chat-unread-badge');
            if (!badge.length) {
                badge = $('<span class="wi-chat-unread-badge" style="display:inline-block;background:#e02424;color:#fff;border-radius:999px;min-width:18px;height:18px;line-height:18px;text-align:center;font-size:11px;font-weight:700;padding:0 5px;margin-left:6px;vertical-align:top;"></span>');
                link.append(badge);
            }
            badge.text(wiChatUnreadCount > 99 ? '99+' : String(wiChatUnreadCount)).show();
        } else {
            link.find('.wi-chat-unread-badge').remove();
        }
    }

    function wiChatResetUnread() {
        wiChatUnreadCount = 0;
        wiChatUpdateBadge();
    }

    function wiChatShowTab() {
        var link = wiChatTabLink();
        if (!link.length || !link.closest('li').is(':visible')) {
            return;
        }
        if ($.fn && $.fn.tab) {
            link.tab('show');
        } else {
            link.trigger('click');
        }
    }

    function wiChatTabLinkVisible() {
        var link = wiChatTabLink();
        if (!link.length) {
            return false;
        }
        var li = link.closest('li');
        if (!li.length || !li.is(':visible') || li.hasClass('wi-qa-tab-hidden')) {
            return false;
        }
        return true;
    }

    function wiChatDisplayed() {
        var chatQArea = $('#chatQArea');
        if (!chatQArea.length || !$('#chatQAMessages').length) {
            return false;
        }
        var link = wiChatTabLink();
        if (link.length) {
            var li = link.closest('li');
            if (!li.length || li.hasClass('wi-qa-tab-hidden') || !li.is(':visible')) {
                return false;
            }
        }
        var pane = chatQArea.closest('.wi-tab-pane');
        if (pane.length && pane.hasClass('wi-qa-tab-hidden')) {
            return false;
        }
        if (link.length && !link.hasClass('active')) {
            return false;
        }
        return chatQArea.is(':visible') && $('#chatQAMessages').is(':visible');
    }

    function ensureChatVisibilityCheck() {
        if (wiChatVisibilityCheckTimer !== null) {
            return;
        }
        wiChatWasDisplayed = wiChatDisplayed();
        wiChatVisibilityCheckTimer = window.setInterval(function () {
            if (!chatStarted || !$('#chatQArea').length) {
                return;
            }
            var displayed = wiChatDisplayed();
            if (displayed && !wiChatWasDisplayed) {
                wiChatWasDisplayed = true;
                refreshChatMessages();
                return;
            }
            wiChatWasDisplayed = displayed;
        }, 2000);
    }

    function wiChatBringChatToFront() {
        var mgr = window.wiLiveCtaManager;
        if (mgr && typeof mgr.applyLiveQaSidebarVisibility === 'function') {
            mgr.applyLiveQaSidebarVisibility(true, true);
        }
        wiChatWasDisplayed = true;
        refreshChatMessages();
    }

    function wiChatAnswerArrived(count) {
        if (wiChatHostView() && !wiChatPreviewMode()) {
            return;
        }
        if (!wiChatTabLinkVisible()) {
            wiChatBringChatToFront();
        }
        wiChatUnreadCount += count;
        wiChatUpdateBadge();
        var now = Date.now();
        if (!wiChatTabIsActive() && now - wiChatImpulseAt > 10000) {
            wiChatImpulseAt = now;
            wiChatShowTab();
        }
    }

    function refreshChatMessages() {
        var chatQArea = $('#chatQArea');
        if (!chatQArea.length) return true;
        if (!chatStarted) {
            loadChatMessages();
            return;
        } else if (!wiChatDisplayed()) {
            ensureChatVisibilityCheck();
            return;
        } else if (chatRefreshInFlight) {
            scheduleChatRefresh(getNextChatRefreshDelay());
        } else {
            chatRefreshInFlight = true;
            ajaxRequest(buildChatRefreshData(), function(response) {
                chatRefreshErrorCount = 0;
                chatRefreshInFlight = false;
                handleChatRefreshResponse(response);
                scheduleChatRefresh(getNextChatRefreshDelay());
            }, function(response) {
                chatRefreshErrorCount++;
                chatRefreshInFlight = false;
                scheduleChatRefresh(getNextChatRefreshDelay());
                console.log(response);
            });
        }
    }

    function refetchChatMessagesFromNodeTick() {
        if (chatRefreshInFlight) {
            return;
        }

        chatRefreshInFlight = true;
        ajaxRequest(buildChatRefreshData(), function (response) {
            chatRefreshErrorCount = 0;
            chatRefreshInFlight = false;
            handleChatRefreshResponse(response);
            scheduleChatRefresh(getNextChatRefreshDelay());
        }, function (response) {
            chatRefreshErrorCount++;
            chatRefreshInFlight = false;
            scheduleChatRefresh(getNextChatRefreshDelay());
            console.log(response);
        });
    }

    function ajaxRequest(data, cb, cbError) {
        $.ajax({
            type: 'post',
            url: wiSharedAjaxUrl(),
            data: data,
            success: function (response) {
                var decoded;

                try {
                    decoded = $.parseJSON(response);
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
                            var _wiOnTy = window.location.search.indexOf('confirmed=') !== -1 || window.location.search.indexOf('thankyou=') !== -1;
                            if (!_wiOnTy) {
                                window.location.reload();
                            }
                        }

                        if (typeof cb === 'function') {
                            cb(decoded);
                        }
                    } else {
                        if (decoded.message) {
                            // Guard: only strip-URL-redirect when a ?lid= is present.
                            // Without lid the visitor has no valid session; redirecting to the
                            // base URL just reloads the same error → infinite loop (e.g. HCR
                            // room visited during countdown without a lead id).
                            const _hasLidParam = window.location.search.indexOf('lid=') !== -1;
                            const _wiPreview = window.location.search.indexOf('preview=true') !== -1;
                            const _wiAdminEl = document.getElementById('is-user-admin');
                            const _wiIsAdmin = _wiAdminEl && _wiAdminEl.value === '1';
                            const _wiQaSubmit = data && data.action === 'webinarignition_submit_chat_question';
                            if (_hasLidParam && !_wiPreview && !_wiIsAdmin && !_wiQaSubmit) {
                                let currentUrl = window.location.href;
                                // Remove variables (query string)
                                let cleanUrl = currentUrl.split('?')[0];
                                window.location.href = cleanUrl;
                            }
                        }

                        if (typeof cbError === 'function') {
                            cbError(decoded);
                        }
                        if (decoded.message && data && data.action === 'webinarignition_submit_chat_question') {
                            var _wiQaErr = document.getElementById('wi-qa-submit-error');
                            if (!_wiQaErr) {
                                _wiQaErr = document.createElement('div');
                                _wiQaErr.id = 'wi-qa-submit-error';
                                _wiQaErr.setAttribute('role', 'alert');
                                _wiQaErr.style.marginTop = '8px';
                                _wiQaErr.style.color = '#b00020';
                                var _chatSubmit = document.getElementById('chatQASubmit');
                                if (_chatSubmit && _chatSubmit.parentNode) {
                                    _chatSubmit.parentNode.appendChild(_wiQaErr);
                                }
                            }
                            _wiQaErr.textContent = decoded.message;
                        }
                    }
                } else {
                    alert(wiSharedObj.someWrong || 'Something went wrong');
                }
            }
        });
    }

    function deleteChatMessages(messages) {
        if (messages.length) {
            $.each(messages, function(i, message) {
                var message_to_delete = $('#wi_msg_'+message.ID);

                if (message_to_delete.length) {
                    message_to_delete.remove();
                }
            });
        }
    }

    /**
     * Q&A chat bubbles follow the visible submit CTA, including FSE/theme button variables.
     * Falls back to #chatQAMessages data-wimsg-* when submit is absent (e.g. non-chat layouts).
     */
    function wiChatBubblePaintFromSubmit() {
        var submit = document.getElementById('chatQuestion');
        var fallbackBg = $('#chatQAMessages').data('wimsg-bg');
        var fallbackColor = $('#chatQAMessages').data('wimsg-color');
        if (!submit || typeof window.getComputedStyle !== 'function') {
            return { bg: fallbackBg, color: fallbackColor };
        }
        var cs = window.getComputedStyle(submit);
        var readVar = function (name) {
            var value = cs.getPropertyValue(name);
            return value ? String(value).trim() : '';
        };
        var raw = cs.backgroundColor || readVar('--wi-cta-bg') || readVar('--wi-fse-cta-fill') || readVar('--wi-fse-p');
        if (!raw || raw === 'transparent' || raw === 'rgba(0, 0, 0, 0)') {
            raw = cs.getPropertyValue('background-color');
        }
        if (!raw || String(raw).indexOf('var(') !== -1) {
            raw = readVar('--wi-cta-bg') || readVar('--wi-fse-cta-fill') || readVar('--wi-fse-p');
        }
        var labelColor = readVar('--wi-cta-color') || readVar('--wi-fse-cta-text') || readVar('--wi-fse-c') || cs.color || fallbackColor;
        if (!raw) {
            return { bg: fallbackBg, color: fallbackColor };
        }
        return {
            bg: raw,
            color: labelColor || fallbackColor
        };
    }

    function wiApplyChatBubblePaint() {
        var paint = wiChatBubblePaintFromSubmit();
        var answerBgColor = paint.bg || $('#chatQAMessages').data('wimsg-bg');
        var answerTextColor = paint.color || $('#chatQAMessages').data('wimsg-color');

        if (!answerBgColor && !answerTextColor) {
            return;
        }

        $('#chatQAMessages .wi_msg').each(function () {
            if (answerBgColor) {
                this.style.setProperty('background-color', answerBgColor, 'important');
            }
            if (answerTextColor) {
                this.style.setProperty('color', answerTextColor, 'important');
                this.style.setProperty('-webkit-text-fill-color', answerTextColor, 'important');
            }
            $(this).find('*').each(function () {
                if (answerTextColor) {
                    this.style.setProperty('color', answerTextColor, 'important');
                    this.style.setProperty('-webkit-text-fill-color', answerTextColor, 'important');
                }
                this.style.setProperty('background-image', 'none', 'important');
                this.style.setProperty('-webkit-background-clip', 'border-box', 'important');
                this.style.setProperty('background-clip', 'border-box', 'important');
            });
        });
    }


    function wiChatDisplayTimezone() {
        if (window.WiRegistrantTz && typeof WiRegistrantTz.getStoredTimezone === 'function') {
            return WiRegistrantTz.getStoredTimezone();
        }
        if (window.Intl && typeof Intl.DateTimeFormat === 'function') {
            try {
                return Intl.DateTimeFormat().resolvedOptions().timeZone || '';
            } catch (err) {
                return '';
            }
        }
        return '';
    }

    function wiFormatChatCreatedDisplay(message) {
        var iso = message.created_utc || '';
        if (iso && window.WiRegistrantTz && typeof WiRegistrantTz.formatInstantForTz === 'function') {
            var tz = wiChatDisplayTimezone();
            var locale = wiSharedLang();
            if (tz) {
                var formatted = WiRegistrantTz.formatInstantForTz(iso, tz, locale);
                if (formatted) {
                    return formatted;
                }
            }
        }
        return message.created || '';
    }

    function wiReformatChatCreatedTimestamps() {
        $('#chatQAMessages .wi_msg_created').each(function () {
            var $el = $(this);
            var iso = $el.data('created-utc');
            if (iso) {
                $el.text(wiFormatChatCreatedDisplay({ created_utc: iso }));
            }
        });
    }

    function appendChatMessage(message) {
        var messages_container = $('#chatQAMessages');
        var type = 'outgoing';

        if (message.ID && $('#wi_msg_' + message.ID).length) {
            return;
        }

        if (message.type) {
            type = message.type;
        }

        var html = '';
            html += '<div id="wi_msg_'+message.ID+'" class="wi_msg_container wi_msg_'+type+'" data-id="'+message.ID+'">';
            html += '<div class="wi_msg">';

            if (message.author) {
                html += '<div class="wi_msg_author">'+message.author+'</div>';
            }

            html += message.question+'</div>';

            if (message.created) {
                html += '<div class="wi_msg_clear"></div>';
                html += '<div class="wi_msg_meta">';

                if (message.created || message.created_utc) {
                    var wiCreatedDisplay = wiFormatChatCreatedDisplay(message);
                    var wiCreatedAttr = message.created_utc ? ' data-created-utc="'+message.created_utc+'"' : '';
                    html += '<div class="wi_msg_created"'+wiCreatedAttr+'>'+wiCreatedDisplay+'</div>';
                }

                html += '</div>';
            }

            html += '</div>';

        messages_container.append(html);
        wiApplyChatBubblePaint();

    }

    $(document).on('wi_registrant_tz_changed', function () {
        wiReformatChatCreatedTimestamps();
    });

    /**
     * Node relay tick: refetch chat deltas via WordPress (no chat text over Node).
     */
    $(document.body).on('wi_node_questions_tick', function (e, payload) {
        var chatQArea = $('#chatQArea');
        if (!chatQArea.length || !$('#chatQAMessages').length) {
            return;
        }
        if (!chatStarted && !chatHasParticipantIdentity(chatQArea)) {
            return;
        }
        var app_id = chatQArea.data('app_id');
        if (!payload || String(payload.webinar_id) !== String(app_id)) {
            return;
        }

        if (payload.scope === 'lead' && payload.lead_hash) {
            var leadHash = String(chatQArea.data('lead-hash') || '');
            if (!leadHash || String(payload.lead_hash) !== leadHash) {
                return;
            }
        }

        refetchChatMessagesFromNodeTick();
    });

    $(document).on('click', '#webinarTabs a[data-toggle="tab"]', function (e) {
        if (!e.originalEvent) {
            return;
        }
        var chatLink = wiChatTabLink();
        if (chatLink.length && this === chatLink[0]) {
            wiChatResetUnread();
        }
    });

    $(document).on('shown.bs.tab', '#webinarTabs a[data-toggle="tab"]', function () {
        var chatLink = wiChatTabLink();
        if (chatLink.length && this === chatLink[0]) {
            wiChatWasDisplayed = true;
            refreshChatMessages();
        }
    });

    $(document).on('focus', '#question', function () {
        wiChatResetUnread();
    });

    $(document).on('click', '#chatQuestion', function () {
        wiChatResetUnread();
    });
})(jQuery);

// Countdown timer
function createCountdownTimer() {
  return {
    FULL_DASH_ARRAY: 283,
    COLOR_CODES: {
      info: { color: 'green' },
      warning: { color: 'orange', threshold: 10 },
      alert: { color: 'red', threshold: 5 },
    },
    timerContainer: null,
    totalTime: 0,
    timeLeft: 0,
    timerInterval: null,
    timeUpCb: null,

    init: function (containerId, initialValue, maxValue, timeUpCb = null) {
      this.timerContainer = document.getElementById(containerId);
      this.totalTime = maxValue;
      this.timeLeft = initialValue;
      this.timeUpCb = timeUpCb;
      this.createTimer();
      this.updateTimerDisplay();
    },

    start: function () {
      console.log('Timer starts');
      if (this.timerContainer) this.timerContainer.style.display = 'block';

      this.timerInterval = setInterval(() => {
        if (this.timeLeft > 0) {
          this.timeLeft--;
          this.updateTimerDisplay();
        } else {
          this.handleTimeUp();
        }
      }, 1000);
    },

    stop: function () {
      clearInterval(this.timerInterval);
    },

    createTimer: function () {
      this.timerContainer.innerHTML = `
        <div class="wi_base-timer">
          <svg class="wi_base-timer__svg" viewBox="0 0 100 100">
            <g class="wi_base-timer__circle">
              <circle class="wi_base-timer__path-elapsed" cx="50" cy="50" r="45"></circle>
              <path id="wi_base-timer-path-remaining" stroke-dasharray="${
                this.FULL_DASH_ARRAY
              }" class="wi_base-timer__path-remaining ${
        this.COLOR_CODES.info.color
      }" d="M 50, 50 m -45, 0 a 45,45 0 1,0 90,0 a 45,45 0 1,0 -90,0"></path>
            </g>
          </svg>
          <span id="wi_base-timer-label" class="wi_base-timer__label">${this.formatTime(this.timeLeft)}</span>
        </div>`;
    },

    formatTime: function (time) {
      const minutes = Math.floor(time / 60);
      const seconds = String(time % 60).padStart(2, '0');
      return `${minutes}:${seconds}`;
    },

    calculateTimeFraction: function () {
      return this.timeLeft / this.totalTime;
    },

    setCircleDasharray: function () {
      const circleDasharray = `${(this.calculateTimeFraction() * this.FULL_DASH_ARRAY).toFixed(0)} 283`;
      const element = document.getElementById('wi_base-timer-path-remaining');
      if (element) element.setAttribute('stroke-dasharray', circleDasharray);
    },

    setRemainingPathColor: function () {
      const path = document.getElementById('wi_base-timer-path-remaining');
      if (!path) return;

      path.classList.remove(this.COLOR_CODES.info.color, this.COLOR_CODES.warning.color, this.COLOR_CODES.alert.color);

      if (this.timeLeft <= this.COLOR_CODES.alert.threshold) {
        path.classList.add(this.COLOR_CODES.alert.color);
      } else if (this.timeLeft <= this.COLOR_CODES.warning.threshold) {
        path.classList.add(this.COLOR_CODES.warning.color);
      } else {
        path.classList.add(this.COLOR_CODES.info.color);
      }
    },

    updateTimerDisplay: function () {
      const label = document.getElementById('wi_base-timer-label');
      if (label) label.innerHTML = this.formatTime(this.timeLeft);
      this.setCircleDasharray();
      this.setRemainingPathColor();
    },

    handleTimeUp: function () {
      clearInterval(this.timerInterval);
      if (this.timeUpCb) this.timeUpCb();
    },
  };
}

// Make available globally
window.createCountdownTimer = createCountdownTimer;


