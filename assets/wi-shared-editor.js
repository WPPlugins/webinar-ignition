/**
 * WI lazy profiled editors — in-place wp.editor per field (P39b).
 */
(function (window, document, $) {
	'use strict';

	function usesHtmlFallback() {
		if (window.wiEditorHostUseHtmlFallback && window.wiEditorHostUseHtmlFallback()) {
			return true;
		}
		if (window.wiEditorHostUseLite && window.wiEditorHostUseLite()) {
			return true;
		}
		return false;
	}

	// Tobias 2026-09-15: date tags are mail-only ("im webinar macht es keinen sinn") — CTA
	// editors filter the shared dashboard payload (which also feeds the mail editors).
	function stripMailOnly(items) {
		if (!Array.isArray(items)) {
			return items;
		}
		return items.filter(function (it) {
			return !(it && it.mail_only);
		});
	}

	function defaultPlaceholderItems(profile) {
		var items = [];
		// The Date & time group belongs to the mail editors only — never offered in a CTA.
		if (profile !== 'cta') {
			items.push({ text: 'Date & time', menu: [
				{ text: 'Date (full)', value: '{DATE}' },
				{ text: 'Date only', value: '{DATE_ONLY}' },
				{ text: 'Time', value: '{TIME}' },
				{ text: 'Time zone', value: '{TZ}' },
				{ text: 'Calendar link', value: '{CALENDAR}' },
				{ text: 'Calendar link (custom label)', value: '{CALENDAR:Add to calendar}' }
			] });
		}
		items.push(
			{ text: 'Join & links', menu: [
				{ text: 'Webinar HTML link', value: '{LINK}' },
				{ text: 'Webinar URL', value: '{WEBINARURL}' }
			] },
			{ text: 'Webinar', menu: [
				{ text: 'Title', value: '{TITLE}' },
				{ text: 'Host', value: '{HOST}' }
			] },
			{ text: 'Participant', menu: [
				{ text: 'Full Name', value: '{FULLNAME}' },
				{ text: 'First Name', value: '{FIRSTNAME}' },
				{ text: 'Email Address', value: '{EMAIL}' }
			] }
		);
		return items;
	}

	function getProfileConfig(profile) {
		var mergeItems = window.WEBINARIGNITION && window.WEBINARIGNITION.custom_dropdown_items
			? window.WEBINARIGNITION.custom_dropdown_items
			: null;
		var base = {
			height: 250,
			wpautop: false,
			quicktags: true,
			mediaButtons: true,
			teeny: false,
			placeholders: true,
			custom_dropdown_items: mergeItems
		};
		if (profile === 'footer' || profile === 'mail-footer-local') {
			return $.extend({}, base, {
				teeny: true,
				mediaButtons: false,
				height: 150,
				toolbar1: 'bold,italic,underline,link,unlink',
				toolbar2: ''
			});
		}
		if (profile === 'cta') {
			// Tobias 2026-09-15: date tags are mail-only — filter the shared dashboard
			// payload for the CTA profile before it reaches the placeholder button.
			base.custom_dropdown_items = stripMailOnly(base.custom_dropdown_items);
			return $.extend({}, base, {
				teeny: false,
				height: 200,
				wpautop: false,
				toolbar1: 'formatselect custom_dropdown | bold italic | bullist numlist | blockquote | alignleft aligncenter alignright | link unlink | fullscreen | wp_adv',
				toolbar2: 'alignjustify forecolor underline strikethrough hr | pastetext removeformat charmap | outdent indent | undo redo | wp_help'
			});
		}
		if (profile === 'mail-body') {
			return $.extend({}, base, {
				toolbar1: 'formatselect custom_dropdown | bold italic | bullist numlist | blockquote | alignleft aligncenter alignright | link unlink | fullscreen | wp_adv',
				toolbar2: 'alignjustify forecolor underline strikethrough hr | pastetext removeformat charmap | outdent indent | undo redo | wp_help'
			});
		}
		return $.extend({}, base, {
			toolbar1: 'formatselect custom_dropdown | bold italic | bullist numlist | blockquote wp_more | alignleft aligncenter alignright | link unlink | fullscreen | wp_adv',
			toolbar2: 'alignjustify forecolor underline strikethrough hr | pastetext removeformat charmap | outdent indent | undo redo | wp_help'
		});
	}

	function setupPlaceholderButton(editor, setting, profile) {
		var dynamicValues = [];
		if (setting) {
			if (typeof setting === 'string') {
				try { dynamicValues = JSON.parse(setting); } catch (e) {}
			} else if (Array.isArray(setting)) {
				dynamicValues = setting;
			} else if (typeof setting === 'object') {
				dynamicValues = Object.keys(setting).map(function (k) { return setting[k]; });
			}
		}
		if (profile === 'cta') {
			// Tobias 2026-09-15: date tags are mail-only — a CTA editor never offers them.
			dynamicValues = stripMailOnly(dynamicValues);
		}
		if (!dynamicValues.length) {
			dynamicValues = defaultPlaceholderItems(profile);
		}
		editor.addButton('custom_dropdown', {
			type: 'listbox',
			text: 'Insert Placeholder',
			icon: false,
			onselect: function () {
				// Group items have no value — only insert real leaf tokens.
				if (typeof this.value() === 'string' && this.value() !== '') {
					editor.insertContent(this.value());
				}
				this.value(null);
			},
			values: dynamicValues
		});
	}

	function cleanupTabSlots(tabId) {
		var tab = document.getElementById(tabId);
		if (!tab) {
			return;
		}
		$(tab).find('.wi-shared-editor-slot').remove();
		var legacyMount = document.getElementById('wi-shared-editor-mount');
		if (legacyMount) {
			if (typeof wp !== 'undefined' && wp.editor && typeof wp.editor.remove === 'function') {
				try { wp.editor.remove('wi-shared-editor-mount'); } catch (removeErr) {}
			}
			var legacyWrap = legacyMount.closest('.wi-shared-editor-slot');
			if (legacyWrap) {
				legacyWrap.remove();
			}
		}
		$(tab).find('textarea.wi-lazy-wpeditor').removeClass('wi-shared-source-active');
	}

	function buildCoreExternalPlugins(baseUrl, pluginsCsv) {
		var external = {};
		if (!baseUrl || !pluginsCsv) {
			return external;
		}
		var base = String(baseUrl).replace(/\/$/, '');
		String(pluginsCsv).split(/[\s,]+/).forEach(function (slug) {
			if (!slug) {
				return;
			}
			external[slug] = base + '/plugins/' + slug + '/plugin.js';
		});
		return external;
	}

	function isEmptyEditorHtml(html) {
		if (html == null) {
			return true;
		}
		var s = String(html).replace(/<[^>]+>/g, '').replace(/&nbsp;|\u00a0/g, ' ').replace(/\s+/g, ' ').trim();
		return !s;
	}

	/**
	 * Ehrliche Nachsicht nach wp.editor.initialize(): "kein Editor da" ist der BEWEIS, dass der
	 * Aufbau still abgebrochen ist — z. B. wenn ein Buendel-/Cache-Plugin (Autoptimize `_jb_static`,
	 * WP-Optimize `wpo-minify`) TinyMCE unter einen Cache-Pfad legt und der Editor Theme/Skin/
	 * Plugins nicht laden kann. Dann uebernimmt der bewaehrte Lite-Editor (window.wiRichTextLite).
	 *
	 * Zwei Ausfall-Formen (gemessen 2026-10-06): (a) tinymce.get(id) ist null, oder (b) es gibt
	 * ein Editor-Objekt, aber das Eingabe-iframe (id + '_ifr') wird nie gebaut. Beide sind tot.
	 *
	 * Zwei Blicke (600 ms + 600 ms) statt sofort: ein langsam nachladender TinyMCE (defer) darf
	 * fertig werden, damit ein gesunder Host seinen echten Editor behaelt. Die Funktion tut nichts,
	 * solange ein TinyMCE-Editor mit Eingabefeld existiert oder Lite bereits laeuft.
	 */
	function wiVerifyEditorOrFallbackLite(ta, profile, options, looksLeft) {
		window.setTimeout(function () {
			if (!ta || !ta.parentNode) {
				return;
			}
			if (ta.getAttribute('data-wi-rtl-inited') === '1') {
				return; // Lite laeuft schon.
			}
			if (typeof tinymce !== 'undefined' && tinymce.get(ta.id) && document.getElementById(ta.id + '_ifr')) {
				return; // Der echte Editor steht und hat ein Eingabefeld.
			}
			if (looksLeft > 1) {
				wiVerifyEditorOrFallbackLite(ta, profile, options, looksLeft - 1);
				return;
			}
			if (!window.wiRichTextLite || typeof window.wiRichTextLite.init !== 'function') {
				return;
			}
			try { wp.editor.remove(ta.id); } catch (removeErr) {}
			var wrapEl = document.getElementById('wp-' + ta.id + '-wrap');
			if (wrapEl && wrapEl.parentNode) {
				wrapEl.parentNode.removeChild(wrapEl);
			}
			var value = ta.value;
			ta.removeAttribute('data-wi-editor-inited');
			window.wiRichTextLite.init(ta.id, {
				profile: profile,
				placeholderItems: options && options.placeholderItems,
				placeholders: !(options && options.placeholders === false)
			});
			ta.value = value;
			ta.setAttribute('data-wi-editor-inited', '1');
		}, 600);
	}

	function applyWpcomTinyMceCorePaths(tinymceCfg, pluginsCsv) {
		if (!window.wiTinymceCorePaths || !window.wiTinymceCorePaths.base_url) {
			return;
		}
		var base = window.wiTinymceCorePaths.base_url;
		if (window.tinyMCEPreInit) {
			window.tinyMCEPreInit.baseURL = base;
		}
		if (typeof tinymce !== 'undefined' && tinymce) {
			tinymce.baseURL = base;
		}
		tinymceCfg.baseURL = base;
		if (window.wiTinymceCorePaths.skin_url) {
			tinymceCfg.skin_url = window.wiTinymceCorePaths.skin_url;
		}
		if (window.wiTinymceCorePaths.theme_url) {
			tinymceCfg.theme_url = window.wiTinymceCorePaths.theme_url;
		}
		tinymceCfg.external_plugins = buildCoreExternalPlugins(base, pluginsCsv);
	}

	function initField(textareaId, options) {
		options = options || {};
		var ta = typeof textareaId === 'string' ? document.getElementById(textareaId) : textareaId;
		if (!ta || !ta.id) {
			return false;
		}
		if (ta.getAttribute('data-wi-editor-inited') === '1') {
			return true;
		}
		var profile = options.profile || ta.getAttribute('data-wi-editor-profile') || 'content';
		if (profile === 'plain') {
			return false;
		}

		if (usesHtmlFallback() || profile === 'html-fallback') {
			if (window.wiRichTextLite && typeof window.wiRichTextLite.init === 'function') {
				window.wiRichTextLite.init(ta.id, {
					profile: profile,
					placeholderItems: options.placeholderItems,
					placeholders: options.placeholders !== false
				});
				ta.setAttribute('data-wi-editor-inited', '1');
				return true;
			}
			return false;
		}

		if (typeof wp === 'undefined' || !wp.editor || typeof wp.editor.initialize !== 'function') {
			return false;
		}

		var snapshot = ta.value;
		try { wp.editor.remove(ta.id); } catch (removeErr) {}
		if (snapshot && isEmptyEditorHtml(ta.value)) {
			ta.value = snapshot;
		}

		var cfg = getProfileConfig(profile);
		var pluginList = 'charmap colorpicker compat3x directionality fullscreen hr image lists media paste tabfocus textcolor wordpress wpautoresize wpdialogs wpeditimage wpemoji wpgallery wplink wptextpattern wpview';
		var tinymceCfg = {
			height: cfg.height,
			teeny: cfg.teeny,
			wpautop: cfg.wpautop,
			plugins: pluginList,
			toolbar1: cfg.toolbar1,
			toolbar2: cfg.toolbar2,
			custom_dropdown_items: cfg.custom_dropdown_items,
			setup: function (editor) {
				if (cfg.placeholders) {
					setupPlaceholderButton(editor, editor.settings.custom_dropdown_items, profile);
				}
			}
		};
		applyWpcomTinyMceCorePaths(tinymceCfg, pluginList);
		wp.editor.initialize(ta.id, {
			tinymce: tinymceCfg,
			quicktags: cfg.quicktags,
			mediaButtons: cfg.mediaButtons
		});
		ta.setAttribute('data-wi-editor-inited', '1');
		wiVerifyEditorOrFallbackLite(ta, profile, options, 2);
		if (snapshot && !isEmptyEditorHtml(snapshot)) {
			window.setTimeout(function () {
				if (isEmptyEditorHtml(ta.value)) {
					ta.value = snapshot;
				}
				if (typeof tinymce !== 'undefined') {
					var ed = tinymce.get(ta.id);
					if (ed && isEmptyEditorHtml(ed.getContent())) {
						try { ed.setContent(snapshot); } catch (setErr) {}
					}
				}
			}, 50);
		}
		return true;
	}

	function initInContainer(container) {
		var root = typeof container === 'string' ? document.getElementById(container) : container;
		if (!root) {
			return 0;
		}
		var count = 0;
		$(root).find('textarea.wi-lazy-wpeditor').each(function () {
			if (!this.id || this.getAttribute('data-wi-editor-profile') === 'plain') {
				return;
			}
			if (initField(this.id)) {
				count++;
			}
		});
		return count;
	}

	function initVisibleInTab(tabId) {
		var count = 0;
		$('#' + tabId).find('.we_edit_area:visible').each(function () {
			count += initInContainer(this);
		});
		return count;
	}

	function setupTab(tabId) {
		cleanupTabSlots(tabId);
		var $tab = $('#' + tabId);
		if (!$tab.length) {
			return;
		}
		initVisibleInTab(tabId);
		$tab.off('click.wiSharedEditor').on('click.wiSharedEditor', '.editableSectionHeading:not(.editableSectionHeadingDASH)', function () {
			var sectionId = $(this).attr('editSection') || $(this).attr('editsection');
			if (!sectionId) {
				return;
			}
			window.setTimeout(function () {
				var panel = document.getElementById(sectionId);
				if (panel && $(panel).is(':visible')) {
					initInContainer(panel);
				}
			}, 350);
		});
		$tab.on('click.wiSharedEditor', '.additional_auto_action_item .accordion-toggle, .auto_action_head', function () {
			var $block = $(this).closest('.additional_auto_action_item');
			window.setTimeout(function () {
				if ($block.length && $block.find('.auto_action_body').is(':visible')) {
					initInContainer($block.get(0));
				}
			}, 350);
		});
	}

	function syncAll() {
		if (typeof tinymce !== 'undefined' && tinymce.editors && tinymce.editors.length) {
			tinymce.editors.forEach(function (ed) {
				if (ed && typeof ed.save === 'function') {
					try { ed.save(); } catch (saveErr) {}
				}
			});
		}
		$('textarea.wi-lazy-wpeditor[data-wi-editor-inited="1"]').each(function () {
			var id = this.id;
			if (!id || this.getAttribute('data-wi-rtl-inited') === '1') {
				return;
			}
			if (typeof wp !== 'undefined' && wp.editor && typeof wp.editor.save === 'function') {
				try { wp.editor.save(id); } catch (saveErr) {}
			}
		});
		if (window.wiRichTextLite && typeof window.wiRichTextLite.syncAll === 'function') {
			window.wiRichTextLite.syncAll();
		}
	}

	function getContent(textareaId) {
		var ta = document.getElementById(textareaId);
		if (!ta) {
			return '';
		}
		if (ta.getAttribute('data-wi-rtl-inited') === '1' && window.wiRichTextLite) {
			return window.wiRichTextLite.getContent(textareaId) || '';
		}
		if (typeof tinymce !== 'undefined') {
			var ed = tinymce.get(textareaId);
			if (ed) {
				try {
					if (!ed.isHidden()) {
						return ed.getContent() || '';
					}
					ed.save();
				} catch (tinyErr) {}
			}
		}
		if (ta.getAttribute('data-wi-editor-inited') === '1' && typeof wp !== 'undefined' && wp.editor && typeof wp.editor.save === 'function') {
			try { wp.editor.save(textareaId); } catch (saveErr) {}
		}
		if (ta.getAttribute('data-wi-editor-inited') === '1' && typeof wp !== 'undefined' && wp.editor && typeof wp.editor.getContent === 'function') {
			try {
				return wp.editor.getContent(textareaId) || ta.value || '';
			} catch (getErr) {}
		}
		return ta.value || '';
	}

	function setContent(textareaId, html) {
		var ta = document.getElementById(textareaId);
		if (!ta) {
			return;
		}
		if (ta.getAttribute('data-wi-editor-inited') === '1' && typeof wp !== 'undefined' && wp.editor && typeof wp.editor.setContent === 'function') {
			try {
				wp.editor.setContent(textareaId, html == null ? '' : html);
				return;
			} catch (setErr) {}
		}
		if (window.wiRichTextLite) {
			window.wiRichTextLite.setContent(textareaId, html);
		}
		ta.value = html == null ? '' : html;
	}

	function insertAtTextareaCursor(textarea, text) {
		if (!textarea || !text) {
			return false;
		}
		var start = textarea.selectionStart;
		var end = textarea.selectionEnd;
		var val = textarea.value || '';
		if (typeof start === 'number' && typeof end === 'number') {
			textarea.value = val.slice(0, start) + text + val.slice(end);
			textarea.selectionStart = textarea.selectionEnd = start + text.length;
		} else {
			textarea.value = val + text;
		}
		try {
			textarea.dispatchEvent(new Event('input', { bubbles: true }));
		} catch (evtErr) {}
		try {
			textarea.dispatchEvent(new Event('change', { bubbles: true }));
		} catch (evtErr) {}
		textarea.focus();
		return true;
	}

	function insertAtCursor(textareaId, text) {
		if (!text) {
			return false;
		}
		var ta = document.getElementById(textareaId);
		if (!ta) {
			return false;
		}
		if (ta.getAttribute('data-wi-rtl-inited') === '1' && window.wiRichTextLite && typeof window.wiRichTextLite.insertAtCursor === 'function') {
			window.wiRichTextLite.insertAtCursor(textareaId, text);
			return true;
		}
		if (typeof tinymce !== 'undefined') {
			var ed = tinymce.get(textareaId);
			if (ed) {
				try {
					if (!ed.isHidden()) {
						ed.focus();
						ed.insertContent(text);
						return true;
					}
					ed.save();
				} catch (tinyErr) {}
			}
		}
		if (insertAtTextareaCursor(ta, text)) {
			return true;
		}
		setContent(textareaId, getContent(textareaId) + text);
		return true;
	}

	window.wiSharedEditor = {
		initField: initField,
		initInContainer: initInContainer,
		initVisibleInTab: initVisibleInTab,
		setupTab: setupTab,
		cleanupTabSlots: cleanupTabSlots,
		syncAll: syncAll,
		getContent: getContent,
		setContent: setContent,
		insertAtCursor: insertAtCursor,
		getProfileConfig: getProfileConfig,
		mount: setupTab,
		bind: initField
	};
})(window, document, jQuery);
