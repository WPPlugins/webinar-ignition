/**
 * WI HTML editor fallback — textarea + Insert Placeholder (P39, no jSuites).
 */
(function (window, document) {
	'use strict';

	var instances = {};

	function wiEditorHostUseHtmlFallback() {
		if (window.WEBINARIGNITION && String(window.WEBINARIGNITION.wi_editor_html_fallback) === '1') {
			return true;
		}
		if (typeof wp === 'undefined' || !wp.editor || typeof wp.editor.initialize !== 'function') {
			if (document.querySelector('script[src*="_jb_static"], link[href*="_jb_static"]')) {
				return true;
			}
		}
		return false;
	}

	function parsePlaceholderItems(items) {
		if (!items) {
			return [];
		}
		if (typeof items === 'string') {
			try {
				items = JSON.parse(items);
			} catch (parseErr) {
				return [];
			}
		}
		if (Array.isArray(items)) {
			return items;
		}
		if (typeof items === 'object') {
			return Object.keys(items).map(function (k) {
				return items[k];
			});
		}
		return [];
	}

	function getFooterPlaceholderItems() {
		return [
			{ text: 'Site title', value: '{site_title}' },
			{ text: 'Year', value: '{year}' },
			{ text: 'Imprint', value: '{imprint}' },
			{ text: 'Privacy policy', value: '{privacy_policy}' },
			{ text: 'Site description', value: '{site_description}' }
		];
	}

	function getCtaPlaceholderItems() {
		var setting = window.WEBINARIGNITION && window.WEBINARIGNITION.custom_dropdown_items
			? window.WEBINARIGNITION.custom_dropdown_items
			: null;
		var items = parsePlaceholderItems(setting);
		if (items.length) {
			return items;
		}
		return [
			{ text: 'Email', value: '{EMAIL}' },
			{ text: 'First Name', value: '{FIRSTNAME}' },
			{ text: 'Last Name', value: '{LASTNAME}' },
			{ text: 'Full Name', value: '{FULLNAME}' }
		];
	}

	function getPlaceholderItemsFromGlobal(profile) {
		if (profile === 'footer' || profile === 'mail-footer-local') {
			return getFooterPlaceholderItems();
		}
		if (profile === 'cta') {
			return getCtaPlaceholderItems();
		}
		var setting = window.WEBINARIGNITION && window.WEBINARIGNITION.custom_dropdown_items
			? window.WEBINARIGNITION.custom_dropdown_items
			: null;
		var items = parsePlaceholderItems(setting);
		if (items.length) {
			return items;
		}
		return [
			{ text: 'Webinar HTML link', value: '{LINK}' },
			{ text: 'Webinar URL', value: '{WEBINARURL}' },
			{ text: 'Webinar Description', value: '{WEBINARDESC}' },
			{ text: 'Date', value: '{DATE}' },
			{ text: 'Title', value: '{TITLE}' },
			{ text: 'Host', value: '{HOST}' },
			{ text: 'Full Name', value: '{FULLNAME}' },
			{ text: 'First Name', value: '{FIRSTNAME}' },
			{ text: 'Last Name', value: '{LASTNAME}' },
			{ text: 'Email Address', value: '{EMAIL}' },
			{ text: 'Phone No', value: '{PHONENUM}' }
		];
	}

	function insertAtTextareaCursor(textarea, text) {
		if (!textarea || !text) {
			return;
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
		textarea.focus();
	}

	function buildPlaceholderBar(wrap, items, textarea) {
		var bar = document.createElement('div');
		bar.className = 'wi-rtl-placeholder-bar';
		var label = document.createElement('span');
		label.className = 'wi-rtl-placeholder-label';
		label.textContent = 'Insert Placeholder';
		var sel = document.createElement('select');
		sel.className = 'wi-rtl-placeholder';
		var defaultOpt = document.createElement('option');
		defaultOpt.value = '';
		defaultOpt.textContent = 'Choose…';
		sel.appendChild(defaultOpt);
		items.forEach(function (item) {
			if (!item || !item.value) {
				return;
			}
			var opt = document.createElement('option');
			opt.value = item.value;
			opt.textContent = item.text || item.value;
			sel.appendChild(opt);
		});
		sel.addEventListener('change', function () {
			if (sel.value) {
				insertAtTextareaCursor(textarea, sel.value);
				sel.value = '';
			}
		});
		bar.appendChild(label);
		bar.appendChild(sel);
		wrap.insertBefore(bar, textarea);
		return bar;
	}

	function init(textareaOrId, options) {
		options = options || {};
		var textarea = typeof textareaOrId === 'string' ? document.getElementById(textareaOrId) : textareaOrId;
		if (!textarea || textarea.getAttribute('data-wi-rtl-inited') === '1') {
			return !!instances[textarea && textarea.id];
		}
		if (!textarea.id) {
			return false;
		}

		var profile = options.profile || textarea.getAttribute('data-wi-editor-profile') || 'content';
		var showPlaceholders = options.placeholders !== false && profile !== 'plain';
		var items = parsePlaceholderItems(options.placeholderItems);
		if (!items.length && showPlaceholders) {
			items = getPlaceholderItemsFromGlobal(profile);
		}

		var wrap = document.createElement('div');
		wrap.className = 'wi-rtl-wrap wi-rtl-html';
		wrap.setAttribute('data-wi-rtl-for', textarea.id);
		textarea.parentNode.insertBefore(wrap, textarea);
		wrap.appendChild(textarea);
		textarea.classList.add('wi-rtl-textarea');
		textarea.setAttribute('data-wi-rtl-inited', '1');

		if (showPlaceholders && items.length) {
			buildPlaceholderBar(wrap, items, textarea);
		}

		if (typeof window.QTags !== 'undefined' && !textarea.getAttribute('data-wi-qtags-inited')) {
			try {
				window.QTags.addButton('wi_b', 'b', '<strong>', '</strong>', '', 'Bold', 1);
				window.QTags.addButton('wi_i', 'i', '<em>', '</em>', '', 'Italic', 2);
				window.QTags.addButton('wi_link', 'link', '<a href="">', '</a>', '', 'Link', 3);
				textarea.setAttribute('data-wi-qtags-inited', '1');
			} catch (qtagsErr) {}
		}

		instances[textarea.id] = { profile: profile };
		return true;
	}

	function destroy(textareaOrId) {
		var textarea = typeof textareaOrId === 'string' ? document.getElementById(textareaOrId) : textareaOrId;
		if (!textarea) {
			return;
		}
		delete instances[textarea.id];
		var wrap = textarea.closest('.wi-rtl-wrap');
		if (wrap && wrap.parentNode) {
			wrap.parentNode.insertBefore(textarea, wrap);
			wrap.parentNode.removeChild(wrap);
		}
		textarea.classList.remove('wi-rtl-textarea');
		textarea.removeAttribute('data-wi-rtl-inited');
	}

	function getContent(textareaOrId) {
		var id = typeof textareaOrId === 'string' ? textareaOrId : textareaOrId.id;
		var textarea = document.getElementById(id);
		return textarea ? textarea.value || '' : '';
	}

	function setContent(textareaOrId, html) {
		var textarea = typeof textareaOrId === 'string' ? document.getElementById(textareaOrId) : textareaOrId;
		if (textarea) {
			textarea.value = html == null ? '' : html;
		}
	}

	function syncAll() {
		Object.keys(instances).forEach(function (id) {
			var textarea = document.getElementById(id);
			if (textarea) {
				try {
					textarea.dispatchEvent(new Event('input', { bubbles: true }));
				} catch (evtErr) {}
			}
		});
	}

	function insertAtCursor(textareaOrId, text) {
		var textarea = typeof textareaOrId === 'string' ? document.getElementById(textareaOrId) : textareaOrId;
		if (textarea && text) {
			insertAtTextareaCursor(textarea, text);
		}
	}

	window.wiEditorHostUseLite = wiEditorHostUseHtmlFallback;
	window.wiEditorHostUseHtmlFallback = wiEditorHostUseHtmlFallback;
	window.wiRichTextLite = {
		init: init,
		destroy: destroy,
		getContent: getContent,
		setContent: setContent,
		syncAll: syncAll,
		insertAtCursor: insertAtCursor,
		getPlaceholderItems: getPlaceholderItemsFromGlobal,
		parsePlaceholderItems: parsePlaceholderItems
	};
})(window, document);
