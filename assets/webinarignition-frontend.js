(function ($) {
	$(document).on("ready", function () {
		var webinar = window.WEBINARIGNITION.webinar;
		var current_user_can = window.WEBINARIGNITION.current_user_can;
		var home_url = window.WEBINARIGNITION.home_url;
		var current_user = window.WEBINARIGNITION.current_user;
		var translations = window.WEBINARIGNITION.translations;
		var webinar_user_role = window.WEBINARIGNITION.webinar_user_roles;
		var ajax_url = window.WEBINARIGNITION.ajax_url;
		var nonce = window.WEBINARIGNITION.nonce;
		var webinar_type = window.WEBINARIGNITION.webinar_type;
		var order_id = window.WEBINARIGNITION.order_id;
		var watermark = (window.WEBINARIGNITION.assets) ? window.WEBINARIGNITION.assets.watermark : '';
		var is_support = window.WEBINARIGNITION.is_support;
		var wiSupportDisplayName = (window.WEBINARIGNITION.support_display_name || '') || (current_user && current_user.data && current_user.data.display_name) || '';

		// Data getting from html custom attributes will goes here
		let webinarId = $('div[rel="js-webinar-id"]').attr("data-webinar-id");
		let thankYouSection = $('section[rel="js-thank-you-url"]');
		let dataProvider = document.querySelector('[rel="js-data-provider"]');

		if (typeof webinar !== "undefined" && typeof webinar.webinar_qa !== "undefined" && "hide" !== webinar.webinar_qa) {
			$("#main-content").addClass("et_smooth_scroll_disabled");
		}
		if (typeof window.WEBINARIGNITION !== "undefined" && typeof window.WEBINARIGNITION.current_webinar_page !== "undefined" && "thank_you" == window.WEBINARIGNITION.current_webinar_page && !window.WEBINARIGNITION.is_preview ) {
			var ty_webinar_id = $('.tyCountdown').attr('data_webinar_id');
			console.log('webinarId: ', ty_webinar_id);
			// setInterval(function () {
			// 	$.ajax({
			// 		type: "post",
			// 		url: ajax_url,
			// 		data: {
			// 			id: ty_webinar_id,
			// 			action: "webinarignition_get_master_switch_status",
			// 			security: nonce,
			// 		},
			// 		success: function (response) {
			// 			if (
			// 				response &&
			// 				response.webinar_switch_status &&
			// 				response.webinar_switch_status !== "countdown"
			// 			) {
			// 				window.location.href = $("#webbyURL").val();
			// 			}
			// 		},
			// 		error: function () {
			// 			console.log('AJAX failed');
			// 		}
			// 	});
			// }, 5000); // 3000 ms = 3 seconds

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

		if (typeof webinar !== "undefined" && typeof webinar.webinar_ld_share !== "undefined" && webinar.webinar_ld_share === "on") {
			// IN.init({
			// 	lang: "en_US",
			// 	url: webinar.webinar_permalink,
			// 	counter: "right",
			// });
		}

		// if (typeof webinar !== "undefined" && typeof webinar.webinar_status !== "undefined" && "draft" === webinar.webinar_status && !current_user_can.edit_posts) {
		// 	setTimeout(function () {
		// 		window.location = home_url;
		// 	}, 20000);
		// }
		if($('#user-purchase-cookie').length){
		$.post(
			ajax_url,
			{
				action: 'webinarignition_track_order',
				security: nonce,
				id: webinar.id,
				lead: $.cookie('we-trk-' + webinar.id )
			}
		);
		}
		// facebook share
		window.fbAsyncInit = function () {
			FB.init({
				appId: "178580152294594",
				status: true,
				cookie: true,
				xfbml: true,
			});

			// FACEBOOK LIKE/SHARE
			FB.Event.subscribe("edge.create", function (response) {
				$(".sharePRE").hide();
				$(".shareREVEAL").show();
				jQuery(".sharePRE").hide();
				jQuery(".shareREVEAL").show();
			});
		};

		(function() {
			var fbRoot = document.getElementById("fb-root");

			if (fbRoot) {
				var e = document.createElement("script");
				e.async = true;
				e.src = document.location.protocol + "//connect.facebook.net/en_US/all.js";
				fbRoot.appendChild(e);
			}
		})();

		//Twitter Widgets JS
		// window.twttr = (function (d, s, id) {
		// 	var t,
		// 		js,
		// 		fjs = d.getElementsByTagName(s)[0];
		// 	if (d.getElementById(id)) return;
		// 	js = d.createElement(s);
		// 	js.id = id;
		// 	js.src = "https://platform.twitter.com/widgets.js";
		// 	fjs.parentNode.insertBefore(js, fjs);
		// 	return (
		// 		window.twttr ||
		// 		(t = {
		// 			_e: [],
		// 			ready: function (f) {
		// 				t._e.push(f);
		// 			},
		// 		})
		// 	);
		// })(document, "script", "twitter-wjs");

		//Once twttr is ready, bind a callback function to the tweet event
		// twttr.ready(function (twttr) {
		// 	twttr.events.bind("tweet", function (event) {
		// 		jQuery(".sharePRE").hide();
		// 		jQuery(".shareREVEAL").show();
		// 	});
		// });

		// Questions.php
		(function ($) {
			$(document.body).on("click", ".email-qa-enable", function () {
				var parent = jQuery(this).parents(".switch");
				parent.find(".email-qa-disable").removeClass("selected");
				$(this).addClass("selected");
				$("#EmailQAToggle").val("on");
				$("#EmailQAContainer").show();
			});

			$(document.body).on("click", ".email-qa-disable", function () {
				var parent = $(this).parents(".switch");
				parent.find(".email-qa-enable").removeClass("selected");
				$(this).addClass("selected");
				$("#EmailQAToggle").val("off");
				$("#EmailQAContainer").hide();
			});

			$(document.body).on("click", ".email-qaMore-enable", function () {
				var parent = jQuery(this).parents(".switch");
				parent.find(".email-qaMore-disable").removeClass("selected");
				$(this).addClass("selected");
				$("#EmailQAMoreToggle").val("on");
				$("#EmailQAMoreContainer").show();
			});

			$(document.body).on("click", ".email-qaMore-disable", function () {
				var parent = $(this).parents(".switch");
				parent.find(".email-qaMore-enable").removeClass("selected");
				$(this).addClass("selected");
				$("#EmailQAMoreToggle").val("off");
				$("#EmailQAMoreContainer").hide();
			});
		})(jQuery);

		jQuery(document).ready(function ($) {
			var overLay = $("#overlay"),
				answerForm = $("#answerForm"),
				answerFormContainer = $("#answerFormContainer"),
				closeAnswerForm = $("#closeAnswerForm");

			var answerMoreForm = $("#answerMoreForm"),
				answerMoreFormContainer = $("#answerMoreFormContainer"),
				closeAnswerMoreForm = $("#closeAnswerMoreForm");

			let wiConsoleAnsweringQuestionId = null;

			/**
			 * Keep WordPress editor textarea and TinyMCE in sync on the live console Q&A forms.
			 * Clearing only TinyMCE leaves the previous answer visible in "Code" / Quicktags mode.
			 */
			function wiConsoleWpEditorSetContent(editorId, content) {
				content = content || "";
				var ed = null;
				if (typeof window.tinymce !== "undefined" && window.tinymce.get(editorId)) {
					ed = window.tinymce.get(editorId);
				} else if (typeof window.tinyMCE !== "undefined" && window.tinyMCE.get(editorId)) {
					ed = window.tinyMCE.get(editorId);
				}
				var $ta = $("#" + editorId);
				if ($ta.length) {
					$ta.val(content);
				}
				if (ed) {
					ed.setContent(content);
				}
			}

			function wiConsoleWpEditorGetContent(editorId) {
				if (typeof wp !== "undefined" && wp.editor && wp.editor.getContent) {
					var viaWp = wp.editor.getContent(editorId);
					if (viaWp) {
						return viaWp;
					}
				}
				var ed = null;
				if (typeof window.tinymce !== "undefined") {
					ed = window.tinymce.get(editorId);
				} else if (typeof window.tinyMCE !== "undefined") {
					ed = window.tinyMCE.get(editorId);
				}
				if (ed && !ed.isHidden()) {
					return ed.getContent();
				}
				var $ta = $("#" + editorId);
				return $ta.length ? $ta.val() : "";
			}

			function wiConsoleFocusAnswerField(editorId) {
				var $ta = $("#" + editorId);
				if (!$ta.length) {
					return;
				}
				$("#wp-" + editorId + "-wrap").remove();
				$ta.removeClass("wp-editor-area").prop("readonly", false).prop("disabled", false).show().trigger("focus");
			}

			function wiConsoleWpEditorFocus(editorId) {
				if (editorId === "answerText" || editorId === "answerMoreText") {
					wiConsoleFocusAnswerField(editorId);
					return;
				}
				var ed = null;
				if (typeof window.tinymce !== "undefined") {
					ed = window.tinymce.get(editorId);
				} else if (typeof window.tinyMCE !== "undefined") {
					ed = window.tinyMCE.get(editorId);
				}
				if (!ed) {
					var $ta = $("#" + editorId);
					if ($ta.length) {
						$ta.trigger("focus");
					}
					return;
				}
				try {
					ed.focus();
				} catch (err) {
					window.setTimeout(function () {
						try {
							if (ed && !ed.destroyed) {
								ed.focus();
							}
						} catch (e2) {
							$("#" + editorId).trigger("focus");
						}
					}, 120);
				}
			}

			function showInlineAnswerNotice(message) {
				var text = message || translations.answer_sent_successfully;
				var notice = $("#wi-answer-inline-notice");
				if (!notice.length) {
					notice = $('<div id="wi-answer-inline-notice" role="status" aria-live="polite"></div>');
					notice.css({
						"background": "#e9f7ef",
						"border": "1px solid #76c893",
						"border-radius": "6px",
						"color": "#17663a",
						"font-weight": "600",
						"margin": "0 0 14px",
						"padding": "10px 12px",
					});
					var target = $("#QAActive").length ? $("#QAActive") : $(".consoleTabs").first();
					if (target.length) {
						target.before(notice);
					} else {
						$("body").prepend(notice);
					}
				}
				notice.stop(true, true).text(text).show();
				window.setTimeout(function () {
					notice.fadeOut(300);
				}, 2200);
			}

			// QA Tabs
			$("#qa-done").on("click", function () {
				$(".questionTabIt").removeClass("questionTabSelected");
				$(this).addClass("questionTabSelected");
				$("#QAActive").hide();
				$("#QADone").show();
				return false;
			});

			$("#qa-active").on("click", function () {
				$(".questionTabIt").removeClass("questionTabSelected");
				$(this).addClass("questionTabSelected");
				$("#QADone").hide();
				$("#QAActive").show();
				return false;
			});

			/**
			 * @todo temporarily writing if statement but later we should transfer the console
			 * code to a sepereate file e.g webinarignition-console.js
			 *
			 * @Faheem
			 */

			$(".qa-lead-search").on("click", function () {
				var $getEmail = $(this).text();
				if (typeof window.wiConsoleFilterLeads === "function") {
					window.wiConsoleFilterLeads($getEmail);
				} else if (oTable && oTable.fnFilter) {
					oTable.fnFilter($getEmail);
				}
				$(".consoleTabs").hide();
				$("#leadTab").show();
				$(".dashTopBTN").removeClass("success");
				$(".dashTopBTN").addClass("secondary");
				$(".dashTopBTN").addClass("lc-btn");
				$("#leadTabBTN").addClass("secondary");
				$("#leadTabBTN").removeClass("lc-btn");
				$("#leadTabBTN").addClass("success");
				return false;
			});


			function wiConsoleUpdateChatStatusBadge(chatStatus) {
				var $badge = jQuery("#wi-console-chat-status-badge");
				if (!$badge.length || !chatStatus) {
					return;
				}
				var state = String(chatStatus.state || "off");
				$badge
					.removeClass(
						"wi-console-chat-status-badge--off wi-console-chat-status-badge--on wi-console-chat-status-badge--onshow"
					)
					.addClass("wi-console-chat-status-badge--" + state)
					.attr("title", String(chatStatus.tip || ""))
					.css("background", String(chatStatus.bg || ""))
					.text(String(chatStatus.label || ""));
			}

			function wiConsoleGetWebinarId() {
				var $c = jQuery("#webinarignition_console");
				if ($c.length) {
					var fromAttr = parseInt($c.attr("data-webinar-id"), 10);
					if (fromAttr > 0) {
						return fromAttr;
					}
					var fromData = parseInt($c.data("webinar-id"), 10);
					if (fromData > 0) {
						return fromData;
					}
				}
				if (typeof webinar !== "undefined" && webinar && webinar.id) {
					return parseInt(webinar.id, 10) || webinar.id;
				}
				if (window.WEBINARIGNITION && WEBINARIGNITION.webinar && WEBINARIGNITION.webinar.id) {
					return parseInt(WEBINARIGNITION.webinar.id, 10) || WEBINARIGNITION.webinar.id;
				}
				return 0;
			}

			function wiConsoleExpectedSiteKey() {
				var c = window.WEBINARIGNITION || {};
				return String(c.siteKey || c.site_key || "");
			}

			var wiConsoleQuestionsPollTimer = null;
			var wiConsoleQuestionsSocketAuthenticated = false;

			function wiConsoleIsNodeRelayEnabled() {
				var wi = window.WEBINARIGNITION || {};
				if (!wi.node_socket_base_url) {
					return false;
				}
				return wi.enable_third_party_server === 1 ||
					wi.enable_third_party_server === '1' ||
					wi.enable_third_party_server === true;
			}

			function wiConsoleGetQuestionsPollMs() {
				var wi = window.WEBINARIGNITION || {};
				var sec = parseInt(wi.qa_chat_refresh, 10);
				return sec > 0 ? sec * 1000 : 3000;
			}

			function wiConsoleStopQuestionsPoll() {
				if (wiConsoleQuestionsPollTimer) {
					window.clearInterval(wiConsoleQuestionsPollTimer);
					wiConsoleQuestionsPollTimer = null;
				}
			}

			function wiConsoleStartQuestionsPollFallback() {
				wiConsoleStopQuestionsPoll();
				wiConsoleQuestionsPollTimer = window.setInterval(function () {
					wiConsoleRefreshQuestionsFromServer();
				}, wiConsoleGetQuestionsPollMs());
			}

			function wiConsoleUpdateQuestionsPollMode() {
				if (!wiConsoleIsNodeRelayEnabled()) {
					wiConsoleStartQuestionsPollFallback();
					return;
				}
				if (
					window.wiConsoleQuestionsSocket &&
					window.wiConsoleQuestionsSocket.connected &&
					wiConsoleQuestionsSocketAuthenticated
				) {
					wiConsoleStopQuestionsPoll();
					return;
				}
				wiConsoleStartQuestionsPollFallback();
			}

			function wiConsoleSocketPayloadMatches(payload, webinarId) {
				if (!payload || typeof payload !== "object") {
					return false;
				}
				var cur = String(webinarId);
				var wid = payload.webinar_id !== undefined ? String(payload.webinar_id) : "";
				if (wid && wid !== cur) {
					return false;
				}
				if (!wid && payload.id !== undefined) {
					var s = String(payload.id);
					var m = /^webinarID-(\d+)$/i.exec(s);
					if (m && m[1] !== cur) {
						return false;
					}
					if (!m && s !== cur) {
						return false;
					}
				}
				var sk = wiConsoleExpectedSiteKey();
				if (sk && payload.site_key !== undefined && String(payload.site_key) !== sk) {
					return false;
				}
				return true;
			}

			function wiConsoleInitQuestionsSocket() {
				if (!jQuery("#webinarignition_console").length) {
					return;
				}
				if (typeof io === "undefined") {
					return;
				}
				if (window.wiConsoleQuestionsSocket && window.wiConsoleQuestionsSocket.connected) {
					return;
				}
				var base = window.WEBINARIGNITION && WEBINARIGNITION.node_socket_base_url;
				if (!base) {
					return;
				}
				var wid = wiConsoleGetWebinarId();
				if (!wid) {
					return;
				}
				var url = String(base).replace(/\/$/, "") + "/";
				var socketToken = (WEBINARIGNITION && WEBINARIGNITION.node_socket_token) || "";
				var licenseToken = (WEBINARIGNITION && WEBINARIGNITION.node_license_token) || "";
				var consoleSocketAuth = {};
				if (socketToken) {
					consoleSocketAuth.token = socketToken;
				}
				if (licenseToken) {
					consoleSocketAuth.license_token = licenseToken;
				}
				var socket = io(url, {
					transports: ["websocket", "polling"],
					auth: consoleSocketAuth,
				});
				socket.on("connect", function () {
					var auth = { webinar_id: wid, nonce: nonce, user_role: "admin" };
					var sk = wiConsoleExpectedSiteKey();
					if (sk) {
						auth.site_key = sk;
					}
					socket.emit("authenticate", auth);
					var join = { webinar_id: wid };
					if (sk) {
						join.site_key = sk;
					}
					socket.emit("join_webinar", join);
				});
				socket.on("authenticated", function () {
					wiConsoleQuestionsSocketAuthenticated = true;
					wiConsoleUpdateQuestionsPollMode();
				});
				socket.on("disconnect", function () {
					wiConsoleQuestionsSocketAuthenticated = false;
					wiConsoleUpdateQuestionsPollMode();
				});
				socket.on("questions_refresh", function (data) {
					var p = data;
					if (p && p.data && typeof p.data === "object") {
						p = jQuery.extend({}, p, p.data);
					}
					if (!wiConsoleSocketPayloadMatches(p, wid)) {
						return;
					}
					jQuery(document.body).trigger("wi_node_questions_tick", [p]);
				});
				window.wiConsoleQuestionsSocket = socket;
			}

			function wiConsoleRefreshQuestionsFromServer(forceRefresh, onDone) {
				if (!jQuery("#active_questions").length) {
					return;
				}
				// Avoid wiping the DOM while the host is composing an answer (TinyMCE / overlay).
				if (
					!forceRefresh &&
					(
						jQuery("#answerFormContainer").is(":visible") ||
						jQuery("#answerMoreFormContainer").is(":visible") ||
						wiConsoleAnsweringQuestionId
					)
				) {
					return;
				}
				var wiConsoleWid = wiConsoleGetWebinarId();
				if (!wiConsoleWid) {
					return;
				}
				var wiConsoleType = webinar_type;
				var $wiConsoleEl = jQuery("#webinarignition_console");
				if ($wiConsoleEl.length && $wiConsoleEl.attr("data-webinar-type")) {
					wiConsoleType = $wiConsoleEl.attr("data-webinar-type");
					}
				jQuery.ajax({
					type: "post",
					url: ajax_url,
					dataType: "json",
					data: {
						id: wiConsoleWid,
						action: "webinarignition_get_questions",
						security: nonce,
						webinar_type: wiConsoleType,
						limit: 1000,
						offset: 0,
						is_support:
							webinar_user_role && webinar_user_role.is_support
								? webinar_user_role.is_support
								: false,
					},
					success: function (response) {
						if (!response || response.success !== true || !response.data) {
							return;
						}
						var activeCount = parseInt(
							response.data.total_active_questions,
							10
						);
						var doneCount = parseInt(
							response.data.total_done_questions,
							10
						);
						if (typeof response.data.active_questions !== "undefined") {
							if (
								activeCount > 0 ||
								(response.data.active_questions &&
									String(response.data.active_questions).length > 0)
							) {
								jQuery("#active_questions").html(
									response.data.active_questions
								);
							} else if (activeCount === 0) {
								jQuery("#active_questions").html("");
							}
						}

						if (typeof response.data.answered_questions !== "undefined") {
							if (
								doneCount > 0 ||
								(response.data.answered_questions &&
									String(response.data.answered_questions).length > 0)
							) {
								jQuery("#answered_questions").html(
									response.data.answered_questions
								);
							} else if (doneCount === 0) {
								jQuery("#answered_questions").html("");
							}
						}

						if (response.data) {
							if (typeof response.data.total_questions !== "undefined") {
								jQuery("#dashTotalQ").text(response.data.total_questions);
							}
							if (
								typeof response.data.total_active_questions !== "undefined"
							) {
								jQuery("#dashTotalActiveQ").text(
									response.data.total_active_questions
								);
								jQuery("#totalQAActive").text(
									response.data.total_active_questions
								);
							}
							if (
								typeof response.data.total_done_questions !== "undefined"
							) {
								jQuery("#totalQADone").text(
									response.data.total_done_questions
								);
							}
							if (response.data.chat_status) {
								wiConsoleUpdateChatStatusBadge(response.data.chat_status);
							}
						}
						if (typeof onDone === "function") {
							onDone(response);
						}
					},
				});
			}

			function wiConsoleAfterQuestionAnswered() {
				wiConsoleAnsweringQuestionId = null;
				jQuery("#answerFormContainer").hide();
				wiConsoleRefreshQuestionsFromServer(true, function () {
					showInlineAnswerNotice();
				});
			}

			wiConsoleRefreshQuestionsFromServer();

			// Poll only when Node relay is off or socket is unavailable; push via questions_refresh otherwise.
			if (jQuery("#webinarignition_console").length && jQuery("#active_questions").length) {
				function wiConsoleTryInitSocket() {
					if (typeof io !== "undefined") {
						wiConsoleInitQuestionsSocket();
						window.setTimeout(wiConsoleUpdateQuestionsPollMode, 1500);
						return;
					}
					window.setTimeout(wiConsoleTryInitSocket, 400);
				}
				wiConsoleTryInitSocket();
				if (!wiConsoleIsNodeRelayEnabled()) {
					wiConsoleStartQuestionsPollFallback();
				} else {
					window.setTimeout(wiConsoleUpdateQuestionsPollMode, 5000);
				}
				jQuery(window).on("beforeunload", function () {
					wiConsoleStopQuestionsPoll();
				});
			}

			jQuery(document.body).on("wi_node_questions_tick", function (e, payload) {
				var wid = wiConsoleGetWebinarId();
				if (!payload || !wid) {
					return;
				}
				if (!wiConsoleSocketPayloadMatches(payload, wid)) {
					return;
				}
				if (!jQuery("#webinarignition_console").length || !jQuery("#active_questions").length) {
					return;
				}
				wiConsoleRefreshQuestionsFromServer();
			});

			let objectifyForm = function (formArray) {
				let returnObj = {};
				for (let i = 0, len = formArray.length; i < len; i++) {
					returnObj[formArray[i]["name"]] = formArray[i]["value"];
				}
				return returnObj;
			};

			let holdOrReleaseConsoleQuestion = function (questionId, hold) {
				let questionData = {};
				questionData.action =
					"webinarignition_hold_or_release_console_question";
				questionData.webinarId = webinar.id;
				questionData.security = nonce;
				questionData.questionId = questionId;
				questionData.hold = hold;
				questionData.supportName = wiSupportDisplayName;
				questionData.supportId = (current_user && current_user.ID) ? current_user.ID : 0;

				return $.post(ajax_url, questionData, null, "json");
			};

			function wiConsoleBeginAnsweringQuestion(questionId) {
				if (!questionId) {
					return;
				}
				wiConsoleAnsweringQuestionId = questionId;
			}

			function wiConsoleHideQuestionBlockWhileAnswering(questionId) {
				if (!questionId) {
					return;
				}
				jQuery("#QA-BLOCK-" + questionId)
					.addClass("wi-qa-block-hidden-while-answering")
					.hide();
			}

			function wiConsoleShowQuestionBlockAfterAnswering(questionId) {
				var qid = questionId || wiConsoleAnsweringQuestionId;
				if (!qid) {
					return;
				}
				jQuery("#QA-BLOCK-" + qid)
					.removeClass("wi-qa-block-hidden-while-answering")
					.show();
				if (wiConsoleAnsweringQuestionId === qid) {
					wiConsoleAnsweringQuestionId = null;
				}
			}


			function wiConsoleReplaceAnswerPlaceholder(body, answerText) {
				var text = String(body || "");
				var answer = String(answerText || "");
				return text.replace(/\{ANSWER\}/g, function (_match, offset, full) {
					var prev = full.charAt(offset - 1);
					if (prev === '"' || prev === "\u201d") {
						return " " + answer;
					}
					return answer;
				});
			}

			function wiConsoleHideOverlay() {
				overLay.hide();
			}

			function wiConsolePostAnswer(answerData, onSuccess) {
				overLay.show();
				$.post(ajax_url, answerData)
					.done(function (response) {
						if (response && response.success) {
							if (typeof onSuccess === 'function') {
								onSuccess(response, answerData);
							}
						}
					})
					.fail(function () {
						console.log('webinarignition_answer_attendee_question failed');
					})
					.always(function () {
						wiConsoleHideOverlay();
					});
			}

			closeAnswerForm.on("click", function () {
				$(".questionOnHold").remove();
				answerFormContainer.hide();
				let questionId = $("#questionId").val();
				wiConsoleShowQuestionBlockAfterAnswering(questionId);
				holdOrReleaseConsoleQuestion(questionId, false);
			});

			closeAnswerMoreForm.on("click", function () {
				answerMoreFormContainer.hide();
			});

			answerForm.on("submit", function (event) {
				event.preventDefault();

				let formData = answerForm.serializeArray();
				let answerData = objectifyForm(formData);

				var answer = $("#answerContent").val() || "";
				var answerText = wiConsoleWpEditorGetContent("answerText");

				answer = wiConsoleReplaceAnswerPlaceholder(answer, answerText);

				answerData.action = "webinarignition_answer_attendee_question";
				answerData.webinarId = webinar.id;
				answerData.security = nonce;
				answerData.answer = answer;
				answerData.answerText = answerText;
				answerData.attendeeQuestion = $("#attendeeQuestion").val();

				if (!answerData.answerText) {
					return;
				}

				wiConsolePostAnswer(answerData, function () {
					wiConsoleWpEditorSetContent("answerContent", "");
					wiConsoleWpEditorSetContent("answerText", "");
					wiConsoleAfterQuestionAnswered();
				});
			});

			if (answerMoreForm.length) {
				answerMoreForm.on("submit", function (event) {
					event.preventDefault();

					let formData = answerMoreForm.serializeArray();
					let answerData = objectifyForm(formData);

					answer = $("#answerMoreContent").val() || "";
					answerText = wiConsoleWpEditorGetContent("answerMoreText");
					
					answer = wiConsoleReplaceAnswerPlaceholder(answer, answerText);

					answerData.action = "webinarignition_answer_attendee_question";
					answerData.webinarId = webinar.id;
					answerData.security = nonce;
					answerData.answer = answer;
					answerData.answerText = answerText;
					answerData.attendeeQuestion = $("#attendeeMoreQuestion").val();
					answerData.isAnswerMore = "on";

					if (!answerData.answerText) {
						return;
					}

					wiConsolePostAnswer(answerData, function () {
						wiConsoleWpEditorSetContent("answerMoreContent", "");
						wiConsoleWpEditorSetContent("answerMoreText", "");
						jQuery("#answerMoreFormContainer").hide();
						wiConsoleRefreshQuestionsFromServer(true, function () {
							showInlineAnswerNotice();
						});
					});
				});
			}

			if ($("a.answerMoreAttendee")) { 
				$("body").on("click", "a.answerMoreAttendee", function () {
					var attendeeEmail = $(this).data("attendeeEmail"),
						attendeeName = $(this).data("attendeeName"),
						questionId = $(this).data("questionid"),
						question = $(this)
							.parents(".questionBlockWrapperDone")
							.find(".questionBlockContainer")
							.find(".questionBlockQuestionText")
							.html();

					wiConsoleWpEditorSetContent("answerMoreContent", "");
					wiConsoleWpEditorSetContent("answerMoreText", "");

					var data = {
						action: "webinarignition_get_answer_template",
						webinarId: webinar.id,
						questionId: questionId,
						security: nonce,
					};

					$("#questionMoreId").val(questionId);
					$("#attendeeMoreEmail").val(attendeeEmail);
					$("#attendeeMoreQuestion").val(question);
					answerMoreFormContainer.show();

					$.post(ajax_url, data, function (response) {
						var attendeeNameResolved = (response.data && response.data.attendee_display_name) ? response.data.attendee_display_name : attendeeName;
						var HTMLstring = response["data"]["template"];
						HTMLstring = HTMLstring.replace("{ATTENDEE}", attendeeNameResolved);
						(HTMLstring = HTMLstring.replace("{QUESTION}", question)),
							(HTMLstring = HTMLstring.replace(
								"{SUPPORTNAME}",
								wiSupportDisplayName
							));

						wiConsoleWpEditorSetContent("answerMoreContent", HTMLstring);
						window.setTimeout(function () {
							wiConsoleFocusAnswerField("answerMoreText");
						}, 100);

						$("#attendeeMoreEmail").val(attendeeEmail);

						$(".attendeeName").text(attendeeNameResolved);
						answerMoreFormContainer.show();
					});
				});
			}

			$("body").on("click", "a.answerAttendee", function (e) {
				e.preventDefault();
				var $link = $(this);
				var attendeeEmail = $link.data("attendeeEmail"),
					attendeeName = $link.data("attendeeName"),
					questionId = $link.data("questionid"),
					question = $link
						.parents(".questionBlockWrapper")
						.find(".questionBlockQuestion")
						.find(".questionBlockText")
						.html();

				if (
					answerFormContainer.is(":visible") &&
					$("#questionId").val() &&
					$("#questionId").val() != questionId
				) {
					closeAnswerForm.trigger("click");
				}

				wiConsoleWpEditorSetContent("answerContent", "");
				wiConsoleWpEditorSetContent("answerText", "");
				$(".questionOnHold").remove();

				wiConsoleBeginAnsweringQuestion(questionId);

				holdOrReleaseConsoleQuestion(questionId, true)
					.done(function (response) {
						if (!response || !response.success) {
							wiConsoleShowQuestionBlockAfterAnswering(questionId);
							var holder =
								response &&
								response.data &&
								response.data.holder
									? response.data.holder
									: "";
							var msg =
								translations.question_held_by_other ||
								"This question is already being answered.";
							if (holder) {
								msg =
									holder +
									" " +
									(translations.is_answering_question ||
										"is answering this question...");
							}
							alert(msg);
							return;
						}

						$("#questionId").val(questionId);
						$("#attendeeEmail").val(attendeeEmail);
						$("#attendeeQuestion").val(question);

						var data = {
							action: "webinarignition_get_answer_template",
							webinarId: webinar.id,
							questionId: questionId,
							security: nonce,
						};

						$.post(ajax_url, data, function (response) {
							if (!response || !response.data) {
								wiConsoleShowQuestionBlockAfterAnswering(
									questionId
								);
								holdOrReleaseConsoleQuestion(
									questionId,
									false
								);
								return;
							}
							var attendeeNameResolved =
								response.data &&
								response.data.attendee_display_name
									? response.data.attendee_display_name
									: attendeeName;
							var HTMLstring = response["data"]["template"];
							HTMLstring = HTMLstring.replace(
								"{ATTENDEE}",
								attendeeNameResolved
							);
							HTMLstring = HTMLstring.replace(
								"{QUESTION}",
								question
							);
							HTMLstring = HTMLstring.replace(
								"{SUPPORTNAME}",
								wiSupportDisplayName
							);

							$(".attendeeName").text(attendeeNameResolved);
							wiConsoleHideQuestionBlockWhileAnswering(questionId);
							answerFormContainer.show();

							wiConsoleWpEditorSetContent(
								"answerContent",
								HTMLstring
							);
							window.setTimeout(function () {
								wiConsoleFocusAnswerField("answerText");
							}, 100);
						}).fail(function () {
							wiConsoleShowQuestionBlockAfterAnswering(
								questionId
							);
							holdOrReleaseConsoleQuestion(questionId, false);
						});
					})
					.fail(function () {
						wiConsoleShowQuestionBlockAfterAnswering(questionId);
						alert(
							translations.question_hold_failed ||
								"Could not lock this question. Please try again."
						);
					});
			});

			// Clicking anywhere on the question card (outside the icon actions) opens the answer form.
			$("body").on("click", ".questionBlockWrapperActive", function (e) {
				if ($(e.target).closest(".questionActions").length) {
					return;
				}
				var $link = $(this).find("a.answerAttendee");
				if ($link.length) {
					$link.trigger("click");
				}
			});

			if (webinar_user_role 
				&& !webinar_user_role.is_support) {
				// Delete Question
				$("body").on("click", ".qbi-remove, .qbi-removeDone", function () {
					var deleteConfirm = confirm(
						translations.del_question_confirmation || "Delete this question?"
					);

					if (!deleteConfirm) {
						return;
					}

					closeAnswerForm.trigger("click");

					var thisElem = $(this);
					var $ID = thisElem.attr("qaID");

					var data = {
						action: "webinarignition_delete_question",
						id: "" + $ID + "",
						security: nonce,
					};

					$.post(ajax_url, data, function (results) {
						$("#QA-BLOCK-" + $ID).fadeOut("fast");

						if (thisElem.hasClass("qbi-remove")) {
							$totalActive = $("#totalQAActive").text();
							$totalActive = parseInt($totalActive);
							$totalQ = $("#dashTotalQ").text();
							$totalQ = parseInt($totalQ);
							$dashTotalActiveQ = $("#dashTotalActiveQ").text();
							$dashTotalActiveQ = parseInt($dashTotalActiveQ);

							if ($totalActive != 0) {
								$totalActive = $totalActive - 1;
								$("#totalQAActive").text($totalActive);
								$totalQ = $totalQ - 1;
								$("#dashTotalQ").text($totalQ);
								$dashTotalActiveQ = $dashTotalActiveQ - 1;
								$("#dashTotalActiveQ").text($dashTotalActiveQ);
							}
						}

						if (thisElem.hasClass("qbi-removeDone")) {
							$totalQADone = $("#totalQADone").text();
							$totalQADone = parseInt($totalQADone);
							$totalQ = $("#dashTotalQ").text();
							$totalQ = parseInt($totalQ);

							if ($totalQADone != 0) {
								$totalQADone = $totalQADone - 1;
								$("#totalQADone").text($totalQADone);
								$totalQ = $totalQ - 1;
								$("#dashTotalQ").text($totalQ);
							}
						}
					});

					return false;
				});

				$("body").on("click", ".wi-delete-all-questions", function (e) {
					e.preventDefault();
					var scope = $(this).data("scope") || "active";
					var confirmMsg =
						scope === "answered"
							? (translations.del_all_answered_questions_confirmation || "Delete all answered questions? This cannot be undone.")
							: (translations.del_all_active_questions_confirmation || "Delete all active questions? This cannot be undone.");
					if (!confirm(confirmMsg)) {
						return false;
					}
					closeAnswerForm.trigger("click");
					var webinarId =
						typeof webinar !== "undefined" && webinar.id
							? webinar.id
							: $("#webinarignition_console").data("webinar-id") || 0;
					$.post(
						ajax_url,
						{
							action: "webinarignition_delete_all_questions",
							id: webinarId,
							scope: scope,
							security: nonce,
						},
						function (response) {
							if (response && response.success) {
								window.location.reload();
							}
						}
					);
					return false;
				});
			}
		});

		//custom-dates.php
		var wi_webinar_id = typeof webinar !== "undefined" && typeof webinar.id !== "undefined" ? webinar.id : 0;
		var wi_user_id = (current_user && current_user.ID) ? current_user.ID : 0;
		var wi_cookie_name =
			"wi_selected_date" + "_" + wi_webinar_id + "_" + wi_user_id;
		var wi_selected_date = "";
		var wi_selected_time = "";

		/**
		 * When the DOM is ready:
		 */
		$(function () {
			var wi_selected_datetime = null;
			if (typeof $.cookie === "function") {
				wi_selected_datetime = $.cookie(wi_cookie_name);
			}
			if (wi_selected_datetime) {
				wi_selected_datetime = wi_selected_datetime.split(" ");
				wi_selected_date = wi_selected_datetime[0];
				wi_selected_time = wi_selected_datetime[1];
			}

			$(".webinar_start_date").one("DOMSubtreeModified", function () {
				setTimeout(function () {
					if (order_id) {
						$(".webinar_start_date").val(wi_selected_date).change();
						$("#webinar_start_time").val(wi_selected_time).change();
						$.removeCookie(wi_cookie_name);
					}

					$(".webinar_start_date, #webinar_start_time").change(function (e) {
						wi_selected_date = $(".webinar_start_date").val();
						wi_selected_time = $("#webinar_start_time").val();
						if (wi_selected_date !== "instant_access") {
							wi_selected_date += " ";
							wi_selected_date += wi_selected_time;
						}

						$.cookie(wi_cookie_name, wi_selected_date, { expires: 1 });
					});
				}, 100);
			});
		});

		// tw_share_js.php
		// !(function (d, s, id) {
		// 	var js,
		// 		fjs = d.getElementsByTagName(s)[0],
		// 		p = /^http:/.test(d.location) ? "http" : "https";
		// 	if (!d.getElementById(id)) {
		// 		js = d.createElement(s);
		// 		js.id = id;
		// 		js.src = p + "://platform.twitter.com/widgets.js";
		// 		fjs.parentNode.insertBefore(js, fjs);
		// 	}
		// })(document, "script", "twitter-wjs");

		// fb_share_js.php
		// (function (d, s, id) {
		// 	var js,
		// 		fjs = d.getElementsByTagName(s)[0];
		// 	if (d.getElementById(id)) return;
		// 	js = d.createElement(s);
		// 	js.id = id;
		// 	js.src =
		// 		"//connect.facebook.net/en_US/all.js#xfbml=1&appId=203159309749638";
		// 	fjs.parentNode.insertBefore(js, fjs);
		// })(document, "script", "facebook-jssdk");

		if ( Boolean( window.WEBINARIGNITION.branding ) ) {
			setTimeout(() => {
				$(".autoReplay-dimensions").append(
					'<a href="https://webinarignition.com/" target="_blank"><img style="position: absolute; z-index: 99999999999; bottom: 24px; width: 47px; right: 11px;" src="' +
					watermark +
					'" /></a>'
				);
			}, 1000);
		}

		// register-support.php
		$(document.body).on("click", "#registerSupport_button", function () {
			var btn = $(this);
			var formData = $("#registerSupport_form").serializeArray();
			var data = {
				action: "webinarignition_register_support",
				formData: formData,
				security: nonce,
				nonce : nonce,
			};
			var fields = $(".registerSupport_row");

			fields.each(function () {
				$(this).removeClass("errored");
			});

			ajaxRequest(
				data,
				function (response) {
					console.log(response);
				},
				function (response) {
					if (response.errors) {
						$.each(response.errors, function (field, error) {
							$("#registerSupport_" + field).addClass("errored");
						});
					}
					console.log(response);
				}
			);
		});

		function ajaxRequest(data, cb, cbError) {
			$.ajax({
				type: "post",
				url: ajax_url,
				data: data,
				success: function (response) {
					var decoded;

					try {
						decoded = $.parseJSON(response);
					} catch (err) {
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

							if (typeof cb === "function") {
								cb(decoded);
							}
						} else {
							if (decoded.message) {
								alert(decoded.message);
							}

							if (typeof cbError === "function") {
								cbError(decoded);
							}
						}
					} else {
						alert(translations.something_went_wrong);
					}
				},
			});
		}

		/**
		 * Code Starts...
		 * wi-js-103
		 * @ByFaheem
		 */ 
		jQuery(document).ready(function ($) {
			$(document).on('click', '.auto_action_header', function (e) {
				if ($(e.target).closest('.wi-cta-header-actions, .clone-cta, .remove_cta').length) {
					return;
				}
				const $current = $(this);
			
				// Close all other opened blocks
				$('.auto_action_header').not($current).each(function () {
					const $header = $(this);
					$header.removeClass('active');
					$header.find('.icon-arrow-up').hide();
					$header.find('.icon-arrow-down').show();
					$header.nextAll('.auto_action_body, .auto_action_footer').slideUp();
				});
			
				// Toggle current one
				$current.toggleClass('active');
				const isOpen = $current.hasClass('active');
				$current.find('.icon-arrow-up').toggle(isOpen);
				$current.find('.icon-arrow-down').toggle(!isOpen);
				$current.nextAll('.auto_action_body, .auto_action_footer').slideToggle(400, function () {
					if (isOpen && window.wiLiveCtaManager && typeof window.wiLiveCtaManager.ensureWpEditor === 'function') {
						window.setTimeout(function () {
							window.wiLiveCtaManager.ensureWpEditor($current.closest('.additional_auto_action_item'));
						}, 100);
					}
				});
			});

			$('label.cb-enable, label.cb-disable').on('click', function () {
				// Find the parent container of the clicked label
				var parentContainer = $(this).closest('.field.switch');
		
				// Find the hidden input field within the same container
				var hiddenInput = parentContainer.find('input[type="hidden"]');
		
				// Determine the new value based on the clicked label's class
				var newValue = $(this).hasClass('cb-enable') ? 'on' : 'off';
		
				// Update the hidden input field's value
				hiddenInput.val(newValue);
		
				// Update the selected state of the labels
				$(this).addClass('selected').siblings('label').removeClass('selected');
		
				// Log the updated value for debugging
			});

			$("#wi-close-notification, #wi-notification-overlay").click(function () {
				$("#wi-notification-box").fadeOut().addClass("wi-hidden");
				$("#wi-notification-overlay").fadeOut().addClass("wi-hidden");
			});


			// Function to update container visibility for a specific CTA item
			function updateContainerVisibility(ctaId) {
				var isOuter = $('#TabPos' + ctaId).is(':checked');
				$('.console-if-outer-container' + ctaId).toggle(isOuter);
				$('.console-if-overlay-container' + ctaId).toggle(!isOuter);
			}			

			// Initialize visibility for all CTA items on page load
			$('.additional_auto_action_item').each(function() {
				var ctaId = $(this).data('cta-id');
				updateContainerVisibility(ctaId);
			});

			// Handle radio button changes with event delegation
			$(document).on('change', '.live_webinar_ctas_position_radios', function() {
				// Extract the CTA ID from the radio button's name or ID
				var ctaId = $(this).attr('name').replace('ctaPosition', '');
				updateContainerVisibility(ctaId);
			});
			
		});

		/**
		 * Code Starts.
		 * wi-js-104
		 * @ByFaheem
		 * @thankYouSection declared at top
		 */
		if (thankYouSection.length) {
			// If the section exists, get the value of the data-thank-you-page-url attribute

			var thank_you_url = thankYouSection.attr("data-thank-you-page-url");

			$("#ar_submit_iframe").load(function () {
				if (!$(this).data("can_load")) return false;

				window.location.href = thank_you_url;
			});

			if (document.getElementById("AR-INTEGRATION")) {
				$("#ar_submit_iframe").data("can_load", "true");

				HTMLFormElement.prototype.submit.call(
					document.getElementById("AR-INTEGRATION")
				);
			} else {
				window.location.href = thank_you_url;
			}
		} else {
			// Log a message if the section does not exist
			//   Section with rel="js-thank-you-url" does not exist.
			//   console.error('Section with rel="js-thank-you-url" does not exist.');
		}

		/**
		 * Code Starts.
		 * wi-js-105
		 * @ByFaheem
		 */
		window.webinarignitionExportLeads = function(type) {
			document
				.getElementById("webinarignition_leads_type")
				.setAttribute("value", type);

			document.getElementById("webinarignition_export_leads_form").submit();
		}

		window.webinarignitionExportLeadsExample = function(type) {
			document
				.getElementById("webinarignition_leads_type")
				.setAttribute("value", type);

			document.getElementById("webinarignition_export_example_leads_form").submit();
		}

		window.wiShowTab = function($ID){
			$(".consoleTabs").hide();
			$("#" + $ID).show();
			wiStorageUtil.set("wiLastOpenTab"+ wi_webinar_id, $ID);

			if ($ID === 'onairTab' && window.wiLiveCtaManager && typeof window.wiLiveCtaManager.ensureWpEditor === 'function') {
				window.setTimeout(function () {
					$('.additional_auto_action_item').each(function () {
						var $item = $(this);
						if ($item.find('.auto_action_body').is(':visible')) {
							window.wiLiveCtaManager.ensureWpEditor($item);
						}
					});
				}, 200);
			}

				if ($('#onairTab').is(':visible') && typeof window.tinymce !== 'undefined') {
					// Bootstrap colorpicker 2012 entfernt (WP-Weg): Die CTA-Farbe der Live-Console
					// ist ein natives <input type="color"> (air.php), es gibt kein
					// .color-field-picker-Markup mehr — der Init war tote Altlast.
					const storageKey = "airCopy_editor_content";

					// Save editor content to localStorage
					const saveContentToLocalStorage = () => {
						const editor = window.tinymce.get("airCopy_editor");
						if (editor) {
							const content = editor.getContent();
							localStorage.setItem(storageKey, content);
						}
					};

					const loadContentFromLocalStorage = () => {
						const savedContent = localStorage.getItem(storageKey);
						const editor = window.tinymce.get("airCopy_editor");
						if (editor && savedContent) {
						  editor.setContent(savedContent);
						}
					};

					const waitForEditor = (callback) => {
						const interval = setInterval(() => {
						const editor = window.tinymce.get("airCopy_editor");
						if (editor) {
							clearInterval(interval);
							callback(editor);
						}
						}, 100);
					};

					const editor = window.tinymce.get("airCopy_editor");
					if (editor) {
						waitForEditor((editor) => {
							loadContentFromLocalStorage();
						});

						editor.on("change keyup", () => {
							saveContentToLocalStorage();
						});
					}
				}

			// Style Link
			$(".dashTopBTN")
				.removeClass("success")
				.addClass("secondary")
				.addClass("lc-btn");
		}


		/**
		 * Code Starts.
		 * wi-js-106
		 * @ByFaheem
		 */
		if (dataProvider) {
			// Retrieve and assign data attributes to window properties

			window.webinarId = dataProvider.getAttribute("data-webinar-id");

			window.webinarType = dataProvider.getAttribute("data-webinar-type");

			window.ajaxurl = dataProvider.getAttribute("data-ajax-url");

			window.adminPostUrl = dataProvider.getAttribute("data-post-url");

			window.webinarUrl = dataProvider.getAttribute("data-webinar-url");

			window.webinarIgnitionUrl = dataProvider.getAttribute(
				"data-webinarignition-url"
			);

			window.wiRegJS = {};

			window.wiRegJS.ajax_nonce = dataProvider.getAttribute("data-ajax-nonce");

			window.is_support =
				dataProvider.getAttribute("data-is-support") === "true";
		}

		if (!is_support && dataProvider)


			

			$(".dashTopBTN").on("click", function () {
				$ID = $(this).attr("tabID");
				wiShowTab($ID);
				// Tobias 2026-10-07: Vorher bekam nur der geklickte Knopf "success",
				// die anderen behielten ihren alten Zustand — man konnte nicht sehen,
				// welcher Reiter gerade offen ist. Erst ALLE zuruecksetzen, dann den
				// geklickten als aktiv markieren.
				$(".dashTopBTN").removeClass("success").addClass("secondary").addClass("lc-btn");
				$(this).addClass("secondary success").removeClass("lc-btn");
				return false;
			});

			
				
				const lastOpenTabKey =typeof webinar !== "undefined" && typeof webinar.id !== "undefined" ? "wiLastOpenTab" +  WEBINARIGNITION.webinar.id : "";
				const lastOpenTab = wiStorageUtil.get(lastOpenTabKey);
				const tab = lastOpenTab || "dashboardTab";
				wiShowTab(tab);
				$('[tabid="' + tab + '"]').addClass("success").removeClass("lc-btn");

			

			
		// TotalEvents

		var $totalEvent = 0;

		$(".checkEvent").each(function () {
			var $check = $(this).text();

			if ($check == "Yes") {
				$totalEvent = $totalEvent + 1;
				$("#eventTotal").text($totalEvent);

				// Get Conversion
				var $totalLeads = $("#leadTotal").text();
				$totalLeads = parseInt($totalLeads);
				var $conversion = Math.round(($totalEvent / $totalLeads) * 100);
				//$("#conversion1").text($conversion + "%");
			}
		});

		// TotalReplay
		/*var $totalReplay = 0;
			$('.checkReplay').each(function () {
			var $check = $(this).text();
			if ($check == "Yes") {
			$totalReplay = $totalReplay + 1;
			$("#replayTotal").text($totalReplay);
			// Get Conversion
			$conversion = Math.round(($totalReplay / $totalEvent) * 100);
			//$("#conversion2").text($conversion + "%");
			}
			});*/

		// TotalOrder
		$totalOrder = 0;
		$(".checkOrder").each(function () {
			var $check = $(this).text();

			if ($check == "Yes") {
				$totalOrder = $totalOrder + 1;
				$("#orderTotal").text($totalOrder);

				// Get Conversion
				$totalLeads = $("#leadTotal").text();
				$totalLeads = parseInt($totalLeads);
				$conversion = Math.round(($totalOrder / $totalLeads) * 100);
				//$("#conversion3").text($conversion + "%");
			}
		});

		// LEADS - DASHBOARD
		var oTable = null;
		if ($("#leads").length && $.fn.dataTable) {
			try {
				var $leadsTable = $("#leads");
				if (typeof $.fn.dataTable.isDataTable === "function" && $.fn.dataTable.isDataTable($leadsTable)) {
					oTable = $leadsTable.DataTable();
				} else {
					oTable = $leadsTable.dataTable({
						iDisplayLength: 10,
						aaSorting: [],
						language: {
							emptyTable: WEBINARIGNITION.translations.empty_table,
							info: WEBINARIGNITION.translations.info,
							infoEmpty: WEBINARIGNITION.translations.info_empty,
							lengthMenu: WEBINARIGNITION.translations.length_menu,
							loadingRecords: WEBINARIGNITION.translations.loading_records,
							processing: WEBINARIGNITION.translations.text_processing,
							search: WEBINARIGNITION.translations.search,
							zeroRecords: WEBINARIGNITION.translations.zero_records,
							paginate: {
								first: WEBINARIGNITION.translations.paginate_first,
								last: WEBINARIGNITION.translations.paginate_last,
								next: WEBINARIGNITION.translations.paginate_next,
								previous: WEBINARIGNITION.translations.paginate_previous,
							},
						},
					});
				}
				$("#leads_filter")
					.find("input")
					.attr("placeholder", WEBINARIGNITION.translations.search_your_leads);
			} catch (wiDataTableErr) {
				if (window.console && console.warn) {
					console.warn("WI: leads DataTable init skipped", wiDataTableErr);
				}
			}
		}

		// DELETE LEAD

		function wiConsoleCanDeleteLeads() {
			var $console = $("#webinarignition_console");
			if ($console.length) {
				var flag = $console.attr("data-can-delete-leads");
				if (flag === "true") {
					return true;
				}
				if ($console.data("can-delete-leads") === true) {
					return true;
				}
			}
			return !!(window.WEBINARIGNITION && WEBINARIGNITION.can_delete_leads === true);
		}

		$("body").on("click", ".delete_lead", function () {
			if (!wiConsoleCanDeleteLeads()) {
				alert(WEBINARIGNITION.translations.del_leads_admin_only || "Only a site administrator can delete registrants. You can still import leads.");
				return false;
			}
			var lead_id = $(this).attr("lead_id");
			var answer = confirm(WEBINARIGNITION.translations.del_lead_confirmation);
			var action =
				window.webinarType == "evergreen"
					? "webinarignition_delete_lead_auto"
					: "webinarignition_delete_lead";

			if (answer) {
				var data = {
					security: window.wiRegJS.ajax_nonce,
					action: action,
					id: "" + lead_id + "",
				};

				$.ajax({
					type: "post",
					url: window.ajaxurl,
					data: data,
					success: function () {
						$("#table_lead_" + lead_id).fadeOut("fast");
					},
				});
			}

			return false;
		});

		// setInterval(function () {
		// 	$.ajax({
		// 		type: "post",
		// 		url: ajax_url,
		// 		data: {
		// 			webinar_id: window.webinarId,
		// 			webinar_type: window.webinarType,
		// 			action: "webinarignition_get_users_online",
		// 			security: nonce,
		// 		},
		// 		success: function (response) {
		// 			var count = "0";
		// 			var decoded;

		// 			try {
		// 				decoded = $.parseJSON(response);

		// 				if (decoded.count) {
		// 					count = decoded.count;
		// 				}
		// 			} catch (err) {
		// 				console.log(err);
		// 				count = response;
		// 			}

		// 			$("#usersOnlineCount").html(count);
		// 		},
		// 	});
		// }, 5000);

		function wiGetOrderTrackingCode() {
			var $console = $("#webinarignition_console");
			var snippet = $console.length ? ($console.attr("data-order-track-snippet") || $console.data("order-track-snippet") || "") : "";
			if (snippet) {
				return snippet;
			}
			var trackUrl = $console.length ? ($console.attr("data-order-track-url") || $console.data("order-track-url") || "") : "";
			if (trackUrl) {
				return "<img src='" + trackUrl + "' width='1' height='1' style='display:none;'>";
			}
			var base = (window.webinarUrl || ($console.length ? $console.data("webinar-url") : "") || "").toString();
			var id = (window.webinarId || ($console.length ? $console.data("webinar-id") : "") || "").toString();
			if (!base || !id) {
				return (window.WEBINARIGNITION && WEBINARIGNITION.translations && WEBINARIGNITION.translations.order_track_url_unavailable)
					? WEBINARIGNITION.translations.order_track_url_unavailable
					: "Order tracking URL is not available yet. Save a registration page for this webinar first.";
			}
			var sep = base.indexOf("?") !== -1 ? "&" : "?";
			return (
				"<img src='" +
				base +
				sep +
				"trkorder=" +
				id +
				"' width='1' height='1' style='display:none;'>"
			);
		}

		function wiToggleOrderCodeArea() {
			var $area = $(".orderCodeArea");
			var code = wiGetOrderTrackingCode();
			$area.find("#orderTrackingCode").val(code);
			$(".importCSVArea").not(".orderCodeArea").hide();
			$area.toggle();
		}

		$("body").on("click", "#showtrackingcode", function (event) {
			event.preventDefault();
			event.stopPropagation();
			wiToggleOrderCodeArea();
			return false;
		});

		$("body").on("click", "#copyOrderTrackingCode", function (event) {
			event.preventDefault();
			var code = $("#orderTrackingCode").val() || wiGetOrderTrackingCode();
			if (navigator.clipboard && navigator.clipboard.writeText) {
				navigator.clipboard.writeText(code).catch(function () {
					$("#orderTrackingCode").trigger("focus").trigger("select");
				});
			} else {
				$("#orderTrackingCode").trigger("focus").trigger("select");
			}
			return false;
		});

		$("body").on("click", "#importLeads", function (event) {
			event.preventDefault();
			event.stopPropagation();
			$(".orderCodeArea").hide();
			$(".importCSVArea").not(".orderCodeArea").toggle();
			return false;
		});

		function wiImportCsvLeadsFromConsole() {
			var $csv = ($("#importCSV").val() || "").trim();
			if (!$csv) {
				alert(
					(WEBINARIGNITION.translations && WEBINARIGNITION.translations.empty_table) ||
						"Please paste CSV data first."
				);
				return;
			}
			var webinarId = window.webinarId || $("#webinarignition_console").data("webinar-id");
			var ajaxUrl = window.ajaxurl || $("#webinarignition_console").data("ajax-url");
			var nonce =
				(window.wiRegJS && window.wiRegJS.ajax_nonce) ||
				$("#webinarignition_console").data("ajax-nonce");
			$.post(ajaxUrl, {
				action: "webinarignition_import_csv_leads",
				id: webinarId,
				csv: $csv,
				security: nonce,
			})
				.done(function () {
					location.reload();
				})
				.fail(function (xhr) {
					if (window.console && console.error) {
						console.error("WI: CSV import failed", xhr);
					}
					alert(translations.import_failed_csv);
				});
		}

		$("body").on("click", "#addCSV", function (event) {
			event.preventDefault();
			event.stopPropagation();
			wiImportCsvLeadsFromConsole();
			return false;
		});
	}); //end doc.ready
})(jQuery);