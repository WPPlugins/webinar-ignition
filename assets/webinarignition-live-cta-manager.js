(function ($) {
    function wiNormalizeCtaBoxWidthValue(raw) {
        if (raw === null || raw === undefined) {
            return '60%';
        }
        var v = String(raw).trim();
        if (!v || v === '0') {
            return '60%';
        }
        if (/^\d+$/.test(v)) {
            return v + 'px';
        }
        if (/^\d+p$/i.test(v)) {
            return v.replace(/p$/i, '') + 'px';
        }
        return v;
    }
    class CTAManager {
        constructor(containerSelector, templateSelector, existingCTAs = {}) {
            this.$container = $(containerSelector);
            this.template = $(templateSelector).html();
            this.ctaCounter = 0;
            this.existingCTAs = existingCTAs;
            this.nextId = this.getNextAvailableId();
            this.$console = $('#webinarignition_console');
            this.webinarId = this.$console.attr("data-webinar-id") || null;
            this.proNoticeTemplate = $("#pro-cta-notice-template").html();
            this.isPremium = window.WEBINARIGNITION ? window.WEBINARIGNITION.can_use_multi_cta : false;
            
            // Track if we need to enforce restrictions for existing multiple CTAs
            this.shouldRestrictExistingCTAs = !this.isPremium && Object.keys(this.existingCTAs).length > 1;
            
            if (!this.webinarId) {
                console.error("Webinar ID is missing!");
                return;
            }
            if (!this.template) {
                console.error("CTA Template not found!");
                return;
            }

            this.init();
        }

        getNextAvailableId() {
            if (!this.existingCTAs || Object.keys(this.existingCTAs).length === 0) {
                return 1;
            }
            const maxId = Math.max(...Object.keys(this.existingCTAs).map(Number));
            return maxId + 1;
        }

        init() {
            this.bindEvents();
            this.loadExistingCTAs();
            this.initToggleSwitches();
            this.initCopyCodeButtons();
        }

        // Proper sequential reindexing after deletion
        reindexCTAs() {
            const $blocks = this.$container.find('.additional_auto_action_item');
            const blocksData = [];

            // First collect all existing data
            $blocks.each((index, block) => {
                const $block = $(block);
                const editorId = 'aircodyEditor' + $block.data('cta-id');
                let editorContent = $block.find('#' + editorId).val() || '';
                const blockData = this.getBlockData($block);
                blockData.response = editorContent;
                // Preserve the air_toggle status - use explicit check
                const toggleStatus = $block.data('air-toggle-status');
                blockData.air_toggle = (toggleStatus !== undefined && toggleStatus !== null)
                    ? toggleStatus
                    : 'off';
                console.log(`reindexCTAs: Preserving CTA ${$block.data('cta-id')} air_toggle = ${blockData.air_toggle}`);
                blocksData.push(blockData);
            });

            // Clear container
            this.$container.empty();

            // Recreate all CTAs with sequential IDs
            blocksData.forEach((data, index) => {
                const newId = index + 1;
                console.log(`reindexCTAs: Creating CTA ${newId} with air_toggle = ${data.air_toggle}`);
                this.addCTA({
                    ...data,
                    ctaId: newId,
                    openOnAdd: false
                });
                setTimeout(() => {
                    const newEditorId = 'aircodyEditor' + newId;
                    $('#' + newEditorId).val(data.response || '');
                }, 100);
            });

            // Reinitialize toggles after all CTAs are added
            this.initToggleSwitches();


            // Update nextId
            this.nextId = $blocks.length + 1;

            return $blocks.length;
        }

        // Helper to update all ID/name/class references in a block
        updateBlockReferences($block, oldId, newId) {
            // Update IDs
            $block.find('[id]').each(function () {
                $(this).attr('id', $(this).attr('id').replace(oldId, newId));
            });

            $block.find('[for]').each(function () {
                $(this).attr('for', $(this).attr('for').replace(oldId, newId));
            });

            // Update names
            $block.find('[name]').each(function () {
                $(this).attr('name', $(this).attr('name').replace(oldId, newId));
            });

            // Update classes
            $block.find('[class*="' + oldId + '"]').each(function () {
                $(this).attr('class', $(this).attr('class').replace(oldId, newId));
            });
        }


        bindEvents() {
            $('#add-cta').on('click', (e) => {
                e.preventDefault();
                // this.addCTA();
                // Check if user is premium or if they can add more CTAs
                if (this.isPremium == true || this.$container.find('.additional_auto_action_item').length === 0) {
                    this.addCTA();
                } else {
                    this.showProNotice();
                }
            });

            // Accordion toggle handled globally in webinarignition-frontend.js
            // (single source of truth: closes other CTAs, slideToggles current).

            this.$container.on('click', '.remove_cta', (e) => {
                e.preventDefault();
                e.stopPropagation();
                // if (this.deleteCTA(e)) {
                //     this.reindexCTAs(); // Only reindex after deletion
                // }
                if (this.isPremium == true || this.$container.find('.additional_auto_action_item').length > 1) {
                    this.deleteCTA(e)
                }

            });

            this.$container.on('click', '.clone-cta', (e) => {
                e.preventDefault();
                e.stopPropagation();
                // this.cloneCTA(e);
                if (this.isPremium == true) {
                    this.cloneCTA(e);
                } else {
                    this.showProNotice();
                }
            });

            this.$container.on('change', '.live_webinar_ctas_position_radios', (e) => {
                this.handlePositionChange($(e.target).closest('.additional_auto_action_item'));
            });

            this.$container.on('change', '.live_webinar_ctas_alignment_radios', (e) => {
                this.handleAlignmentChange($(e.target).closest('.additional_auto_action_item'));
            });

            this.$container.on('input', '[id^="air_tab_copy"]', (e) => {
                const $input = $(e.target);
                const ctaId = $input.attr('id').replace('air_tab_copy', '');
                const tabText = $input.val();
                $(`.additional_auto_action_item[data-cta-id="${ctaId}"] .auto_action_desc_holder`).text(tabText);
                $(`.additional_auto_action_item[data-cta-id="${ctaId}"] .cta_position_desc_holder_comma`).text(",");
                if (tabText.trim() === '') {
                    $(`.additional_auto_action_item[data-cta-id="${ctaId}"] .cta_position_desc_holder_comma`).text("");
                }
            });

            this.$container.on('click', '.copy-code', (e) => {
                e.preventDefault();
                this.insertCodeIntoEditor($(e.currentTarget));
            });

            $('#wi-close-notification').off('click.wiCtaNotice').on('click.wiCtaNotice', (e) => {
                e.preventDefault();
                this.hideNotification();
            });

            $('#save-cta').on('click', (e) => {
                $("#saveAirText").text(WEBINARIGNITION.translations.text_saving);
                e.preventDefault();
                // Validate all CTAs before saving
                if (!this.validateCTAs()) {
                    return; // Stop if validation fails
                }

                // First, fetch the latest air_toggle values from the database
                this.fetchLatestAirToggleAndSave();
            });
        }

        wiCtaEditorFocus(editorId) {
            if (typeof wp !== 'undefined' && wp.editor && typeof wp.editor.focus === 'function') {
                try {
                    wp.editor.focus(editorId);
                    return;
                } catch (focusErr) {}
            }
            const $ta = $('#' + editorId);
            if ($ta.length) {
                $ta.trigger('focus');
            }
        }

        wiCtaConsoleTinymceBroken() {
            // (1) Ein Buendel-/Cache-Plugin hat die TinyMCE-Assets unter einen Cache-Pfad gelegt.
            //     Autoptimize nutzt `_jb_static`, WP-Optimize `wpo-minify`. Ein Script/Link, das
            //     dort auf tinymce/editor/theme/skin/plugin zeigt, ist der belegte Hinweis.
            var nodes = document.querySelectorAll('script[src*="_jb_static"], link[href*="_jb_static"], script[src*="wpo-minify"], link[href*="wpo-minify"]');
            for (var i = 0; i < nodes.length; i++) {
                var src = nodes[i].src || nodes[i].href || '';
				if (/tinymce|editor\.min|theme\.js|skins\/|plugins\//i.test(src)) {
                    return true;
                }
            }
            // (2) TinyMCE selbst hat seine Basis-URL in einen Minify-/Cache-Pfad verschoben.
            //     Genau das tut WP-Optimize: es setzt tinymce.baseURL auf
            //     /wp-content/cache/wpo-minify/<hash>/assets. Danach laedt der Editor Theme, Skin
            //     und Plugins aus dem Cache und wp.editor.initialize() bricht STILL ab — kein
            //     JS-Fehler, kein Editor, nur ein totes <textarea>. Gemessen am 2026-10-06 auf
            //     lebedeinenlebenstraum.com. Nur enge Muster, damit ein normaler WP-Host
            //     (/wp-includes/js/tinymce) unberuehrt bleibt.
            var wiTinymceBases = [];
            if (typeof tinymce !== 'undefined' && tinymce && tinymce.baseURL) {
                wiTinymceBases.push(String(tinymce.baseURL));
            }
            if (window.tinyMCEPreInit && window.tinyMCEPreInit.baseURL) {
                wiTinymceBases.push(String(window.tinyMCEPreInit.baseURL));
            }
            for (var b = 0; b < wiTinymceBases.length; b++) {
                if (/(\/cache\/|wpo-minify|_jb_static|minify)/i.test(wiTinymceBases[b])) {
                    return true;
                }
            }
            return false;
        }

        getCtaPlaceholderDropdownItems() {
            var dynamicValues = [];
            var setting = window.WEBINARIGNITION && window.WEBINARIGNITION.custom_dropdown_items
                ? window.WEBINARIGNITION.custom_dropdown_items
                : null;
            if (setting) {
                if (typeof setting === 'string') {
                    try {
                        dynamicValues = JSON.parse(setting);
                    } catch (parseErr) {}
                } else if (Array.isArray(setting)) {
                    dynamicValues = setting;
                } else if (typeof setting === 'object') {
                    dynamicValues = Object.keys(setting).map(function (k) {
                        return setting[k];
                    });
                }
            }
            // Tobias 2026-09-15: date tags are mail-only ("im webinar macht es keinen sinn") —
            // the dashboard payload is shared with the mail editors, so the CTA reader drops
            // the mail_only group itself (top-level items only; groups live at the top level).
            if (Array.isArray(dynamicValues)) {
                dynamicValues = dynamicValues.filter(function (it) {
                    return !(it && it.mail_only);
                });
            }
            if (!dynamicValues || dynamicValues.length === 0) {
                dynamicValues = [
                    { text: 'Join & links', menu: [
                        { text: 'Webinar HTML link', value: '{LINK}' },
                        { text: 'Webinar URL', value: '{WEBINARURL}' },
                        { text: 'Webinar Description', value: '{WEBINARDESC}' }
                    ] },
                    { text: 'Webinar', menu: [
                        { text: 'Title', value: '{TITLE}' },
                        { text: 'Host', value: '{HOST}' }
                    ] },
                    { text: 'Participant', menu: [
                        { text: 'Full Name', value: '{FULLNAME}' },
                        { text: 'First Name', value: '{FIRSTNAME}' },
                        { text: 'Last Name', value: '{LASTNAME}' },
                        { text: 'Email Address', value: '{EMAIL}' },
                        { text: 'Phone No', value: '{PHONENUM}' }
                    ] }
                ];
            }
            return dynamicValues;
        }

        setupPlainCtaEditor($block) {
            const ctaId = $block.data('cta-id');
            const editorId = 'aircodyEditor' + ctaId;
            const $editor = $block.find('#' + editorId);
            if (!$editor.length) {
                console.error('Editor container not found:', editorId);
                return;
            }
            $('#wp-' + editorId + '-wrap').remove();
            if (typeof wp !== 'undefined' && wp.editor && wp.editor.remove) {
                try {
                    wp.editor.remove(editorId);
                } catch (removeErr) {}
            }
            if (typeof tinymce !== 'undefined' && tinymce.get(editorId)) {
                try {
                    tinymce.get(editorId).remove();
                } catch (removeErr) {}
            }
            $editor.removeClass('wp-editor-area').addClass('form-control wi-cta-content-textarea')
                .prop('readonly', false).prop('disabled', false).show()
                .css({ width: '100%', minHeight: '160px' });
            $block.data('editorId', editorId);
            $block.data('wi-editor-mode', 'plain');
        }

        initWpEditor($block) {
            const ctaId = $block.data('cta-id');
            const editorId = 'aircodyEditor' + ctaId;
            const $editor = $block.find('#' + editorId);
            if (!$editor.length) {
                console.error('Editor container not found:', editorId);
                return false;
            }

            const savedContent = $editor.val() || '';

            // #CTA-code-view (2026-10-07, Tobias): "solltest du nur die WOO Editoren reduzieren auf
            // den Code. Und die anderen sollten natürlich so bleiben. Also woo flag heißt nur
            // normalen Code Editor. Sonst geht code da unter und wird gekürzt."
            //
            // NUR der Woo-Offer-Block bekommt den reinen Code-View. Der Grund: Sein Inhalt ist
            // langer Markup-Code (Stufen, advanced_iframe, wi_at-Platzhalter, data-Attribute), den
            // der visuelle Editor beim Umschalten zerkürzt und umformatiert — gemessen an CTA 14
            // ("Manual WOO"): aus einem 4146-Zeichen-Block wurde dreimal der nackte
            // advanced_iframe-Shortcode, das Offer war kaputt.
            //
            // Erkannt wird er an seiner eigenen Marke: 'wi-commerce-cta-ours' schreiben
            // ausschließlich die beiden Generatoren des Woo-Weges. Ein CTA des Hosts (Text, Bild,
            // Poll, Kalender) trägt sie nicht und geht den unveränderten Rich-Text-Weg weiter —
            // dort ist der visuelle Editor hilfreich und nichts geht verloren.
            const isWooOffer = savedContent.indexOf('wi-commerce-cta-ours') !== -1;
            if (isWooOffer) {
                this.setupPlainCtaEditor($block);
                $editor.val(savedContent);
                $block.data('wi-editor-mode', 'plain');
                return true;
            }

            $editor.addClass('wi-lazy-wpeditor').attr('data-wi-editor-profile', 'cta');

            if (this.wiCtaConsoleTinymceBroken() && window.wiRichTextLite && window.wiRichTextLite.init) {
                window.wiRichTextLite.init(editorId, {
                    profile: 'cta',
                    placeholderItems: this.getCtaPlaceholderDropdownItems()
                });
                $editor.val(savedContent);
                $block.data('wi-editor-mode', 'lite');
                $block.data('editorId', editorId);
                return true;
            }

            if (window.wiSharedEditor && typeof window.wiSharedEditor.initField === 'function') {
                window.wiSharedEditor.initField(editorId, {
                    profile: 'cta',
                    placeholderItems: this.getCtaPlaceholderDropdownItems()
                });
                if (savedContent) {
                    window.wiSharedEditor.setContent(editorId, savedContent);
                }
                const self = this;
                window.setTimeout(function () {
                    self.wiCtaConsoleEnsureEditorOrLite($block, editorId, savedContent, true);
                }, 600);
                $block.data('wi-editor-mode', 'inplace');
                $block.data('editorId', editorId);
                return true;
            }

            if (window.wiRichTextLite && window.wiRichTextLite.init) {
                window.wiRichTextLite.init(editorId, {
                    profile: 'cta',
                    placeholderItems: this.getCtaPlaceholderDropdownItems()
                });
                $editor.val(savedContent);
                $block.data('wi-editor-mode', 'lite');
                $block.data('editorId', editorId);
                return true;
            }

            this.setupPlainCtaEditor($block);
            $editor.val(savedContent);
            return false;
        }

        /**
         * Nach dem Versuch, den echten WP-Editor zu bauen, ehrlich nachsehen, ob er wirklich da
         * ist. "Kein Editor da" ist der BEWEIS (nicht die Vermutung), dass wp.editor.initialize()
         * still abgebrochen ist — dann uebernimmt der bewaehrte Lite-Editor (window.wiRichTextLite).
         *
         * Gemessen am 2026-10-06 auf lebedeinenlebenstraum.com gibt es zwei Ausfall-Formen:
         *   (a) tinymce.get(id) ist null (Aufbau still abgebrochen), und
         *   (b) tinymce.get(id) liefert ein Editor-Objekt, aber das Eingabe-iframe
         *       (id + '_ifr') wird nie gebaut — man sieht nur Leiste und leere Flaeche.
         * Beide sind tot, beide werden hier erkannt. Ein gesunder Host hat beides.
         *
         * Warum zwei Blicke: Es gibt einen legitimen Zustand, in dem `!ed` gilt und TinyMCE
         * trotzdem noch korrekt nachkommt — wenn ein Buendel-/Defer-Plugin (z. B. WP-Optimize
         * mit enable_defer_js) die TinyMCE-Skripte erst kurz nach dem Klick ausliefert. Dann
         * waere ein sofortiges Umschalten das Wegwerfen eines guten Editors. Deshalb: erster Blick
         * nach 600 ms, zweiter nach weiteren 600 ms, erst dann Lite. So bleibt ein gesunder Host
         * byte-gleich (dort steht der Editor beim ersten Blick schon) und ein gebrochener Host
         * bekommt spaetestens nach ~1,2 s ein schreibbares Feld.
         */
        wiCtaConsoleEnsureEditorOrLite($block, editorId, savedContent, firstLook) {
            if (!window.wiRichTextLite || typeof window.wiRichTextLite.init !== 'function') {
                return;
            }
            if ($block.data('wi-editor-mode') === 'lite') {
                return;
            }
            const ed = typeof tinymce !== 'undefined' ? tinymce.get(editorId) : null;
            const hasEditorFrame = !!document.getElementById(editorId + '_ifr');
            if (ed && hasEditorFrame) {
                return; // Der echte Editor steht — alles gut, nichts umschalten.
            }
            if (firstLook) {
                const self = this;
                window.setTimeout(function () {
                    self.wiCtaConsoleEnsureEditorOrLite($block, editorId, savedContent, false);
                }, 600);
                return;
            }
            const $editor = $block.find('#' + editorId);
            if (!$editor.length) {
                return;
            }
            try { wp.editor.remove(editorId); } catch (removeErr) {}
            $('#wp-' + editorId + '-wrap').remove();
            $editor.removeAttr('data-wi-editor-inited');
            window.wiRichTextLite.init(editorId, {
                profile: 'cta',
                placeholderItems: this.getCtaPlaceholderDropdownItems()
            });
            $editor.val(savedContent);
            $block.data('wi-editor-mode', 'lite');
        }

        ensureWpEditor($block, retries) {
            if (!$block || !$block.length) {
                return;
            }
            const $body = $block.find('.auto_action_body');
            if ($body.length && !$body.is(':visible')) {
                return;
            }
            if ($block.data('wi-editor-init')) {
                return;
            }
            $block.data('wi-editor-pending', false);
            const ok = this.initWpEditor($block);
            if (ok) {
                $block.data('wi-editor-init', true);
                return;
            }
            retries = (typeof retries === 'number') ? retries : 0;
            if (retries < 20) {
                const self = this;
                window.setTimeout(function () {
                    self.ensureWpEditor($block, retries + 1);
                }, 150);
            }
        }

        insertCodeIntoEditor($code) {
            const code = $code.data('code') || $code.text();
            const $block = $code.closest('.additional_auto_action_item');
            const ctaId = $block.data('cta-id');
            const editorId = 'aircodyEditor' + ctaId;

            if (!code || !ctaId) {
                return;
            }

            this.ensureWpEditor($block);

            let inserted = false;
            if (window.wiSharedEditor && typeof window.wiSharedEditor.insertAtCursor === 'function') {
                inserted = window.wiSharedEditor.insertAtCursor(editorId, code);
            } else if (typeof tinymce !== 'undefined') {
                const ed = tinymce.get(editorId);
                if (ed && !ed.isHidden()) {
                    ed.focus();
                    ed.insertContent(code);
                    inserted = true;
                }
            }
            if (!inserted) {
                const $editor = $block.find('#' + editorId);
                if ($block.data('wi-editor-mode') === 'lite' && window.wiRichTextLite && typeof window.wiRichTextLite.insertAtCursor === 'function') {
                    window.wiRichTextLite.insertAtCursor(editorId, code);
                    inserted = true;
                } else if ($editor.length) {
                    const current = $editor.val() || '';
                    const start = $editor[0].selectionStart;
                    const end = $editor[0].selectionEnd;
                    if (typeof start === 'number' && typeof end === 'number') {
                        $editor.val(current.slice(0, start) + code + current.slice(end));
                        $editor[0].selectionStart = $editor[0].selectionEnd = start + code.length;
                    } else {
                        const separator = current && !/\s$/.test(current) ? '\n' : '';
                        $editor.val(current + separator + code);
                    }
                    $editor.trigger('change');
                    inserted = true;
                }
            }
            if (!inserted) {
                return;
            }
            this.wiCtaEditorFocus(editorId);

            const $notice = $block.find('.wi-copy-code-inserted');
            if ($notice.length) {
                $notice.remove();
            }
            $('<span class="wi-copy-code-inserted" style="display:inline-block;margin-left:8px;color:#17663a;font-weight:600;">Inserted</span>')
                .insertAfter($code)
                .delay(1400)
                .fadeOut(250, function () {
                    $(this).remove();
                });
        }

        getAjaxUrl() {
            return window.ajaxurl || this.$console.data('ajax-url') || (window.WEBINARIGNITION && window.WEBINARIGNITION.ajax_url) || '';
        }

        getAjaxNonce() {
            return (window.wiRegJS && window.wiRegJS.ajax_nonce) || this.$console.data('ajax-nonce') || (window.WEBINARIGNITION && (window.WEBINARIGNITION.ajax_nonce || window.WEBINARIGNITION.nonce)) || '';
        }

        hideNotification() {
            $("#wi-notification-box").fadeOut(200, function () {
                $(this).addClass("wi-hidden");
            });
            $("#wi-notification-overlay").fadeOut(200, function () {
                $(this).addClass("wi-hidden");
            });
        }

        scheduleNotificationAutoHide() {
            clearTimeout(this.notificationAutoHideTimer);
            this.notificationAutoHideTimer = setTimeout(() => {
                this.hideNotification();
            }, 3000);
        }

        fetchLatestAirToggleAndSave() {
            console.log('Fetching latest air_toggle values from database...');

            // Fetch latest air_toggle values from the database
            $.ajax({
                url: this.getAjaxUrl(),
                type: 'GET',
                data: {
                    action: 'webinarignition_get_latest_air_toggle',
                    id: this.webinarId,
                    nonce: this.getAjaxNonce()
                },
                success: (response) => {
                    if (response.success && response.data.air_toggle_values) {
                        const latestAirToggleValues = response.data.air_toggle_values;
                        console.log('Latest air_toggle values from DB:', latestAirToggleValues);

                        // Update the data attributes with latest values
                        this.$container.find('.additional_auto_action_item').each((i, blockEl) => {
                            const $block = $(blockEl);
                            const ctaId = $block.data('cta-id');

                            // If we have a latest value for this CTA, update the data attribute
                            if (latestAirToggleValues[ctaId] !== undefined) {
                                const oldValue = $block.data('air-toggle-status');
                                const newValue = latestAirToggleValues[ctaId];

                                if (oldValue !== newValue) {
                                    console.log(`CTA ${ctaId}: Updating air_toggle from "${oldValue}" to "${newValue}" (from live page)`);
                                    $block.data('air-toggle-status', newValue);
                                } else {
                                    console.log(`CTA ${ctaId}: air_toggle already up-to-date ("${oldValue}")`);
                                }
                            }
                        });

                        // Now proceed with saving
                        this.saveCtaData();
                    } else {
                        console.warn('Failed to fetch latest air_toggle values, proceeding with save anyway');
                        // If fetch fails, still proceed with save (use current values)
                        this.saveCtaData();
                    }
                },
                error: (xhr, status, error) => {
                    console.error('Error fetching latest air_toggle values:', error);
                    // If fetch fails, still proceed with save (use current values)
                    this.saveCtaData();
                }
            });
        }

        saveCtaData() {
            if (window.wiSharedEditor && typeof window.wiSharedEditor.syncAll === 'function') {
                window.wiSharedEditor.syncAll();
            }
            let data = this.generateData();

            // Log the air_toggle status for each CTA being saved
            console.log('Saving CTAs with air_toggle status:',
                Object.entries(data).map(([key, cta]) => ({
                    ctaId: key,
                    air_toggle: cta.air_toggle,
                    tab_text: cta.tab_text,
                    cta_position: cta.cta_position
                }))
            );

            console.log(data);

            // §7 (Tobias 2026-09-29): hier wurde der Datensatz still auf das ERSTE CTA gekuerzt,
            // wenn der Plan das Mehrfach-CTA nicht darf. Der Host sah danach "Saved" und sein
            // zweites CTA war weg — ohne ein Wort. Jetzt geht der volle Stand an den Server (er
            // entscheidet und antwortet mit `restricted` + `dropped`), und diese Antwort wird
            // angezeigt statt verschwiegen. Das Hinzufuegen selbst bleibt fuer Plaene ohne das
            // Merkmal gesperrt (bindEvents → showProNotice), also aendert sich am Weg nichts.

            // Save the data
            // ARCHIVIERT 2026-10-01 (Tobias): die Warnung vor dem Speichern ist stillgelegt.
            // Gemessen (plans/abnahme-beweise/2026-09-30-cta-live-warnung-wortlaut/BEWEIS.md): der
            // Inhalts-Speichern laedt den Rahmen NICHT neu, der Warenkorb bleibt byte-gleich, die
            // Aenderung steht sofort im Raum — die Nachfrage war ueberfluessig. Nicht wieder
            // anschliessen: die (archivierten) Methoden weiter unten bleiben nur zur Nachvollziehbarkeit.
            this.postCtaData(data);
        }

        /**
         * ARCHIVIERT 2026-10-01 (Tobias) — NICHT MEHR AUFGERUFEN. Der Speichern-Knopf ruft direkt
         * `this.postCtaData(data)` (siehe saveCtaData()). Erhalten statt geloescht (Haus-Regel:
         * archivieren statt loeschen).
         *
         * Tobias 2026-09-30 — die Warnung im Live-Moment, vor dem Speichern.
         *
         * Warum genau hier: der Speichern-Knopf ist die einzige Stelle, an der der Host weiss, was
         * er gerade tut. Er sitzt in der Live-Konsole (inc/lp/console/air.php); der Backend-Editor
         * hat keinen eigenen Speichern-Knopf fuer die Live-CTAs (gemessen 2026-09-30: `#save-cta`
         * kommt nur dort vor).
         *
         * Gemessen (Demo, 30.09.2026), und das ist die Wahrheit, die in der Frage stehen muss:
         *   - Der Inhalts-Speichern laedt den Rahmen NICHT neu. Die Aenderung wird an Ort und Stelle
         *     nachgezogen (patchCtaCopyHtmlKeepingFrames, webinarignition-cta-live-frontend-a312.js)
         *     und steht ~2 s spaeter im Raum.
         *   - Der Warenkorb bleibt IMMER — er liegt in der Woo-Sitzung, nicht im Rahmen.
         *   - Verloren gehen kann nur ein halb ausgefuelltes Kassenformular, und auch das nur, wenn
         *     das Angebot wirklich neu geladen werden muss.
         *
         * Gezeigt wird sie nur, wenn wirklich etwas auf dem Spiel steht:
         *   - Das Webinar laeuft nicht -> keine Frage (der Server entscheidet das, siehe
         *     wi_cta_live_guard_switch_is_live() in inc/callback.php: nur der Master-Schalter `live`).
         *   - Es laeuft und NIEMAND ist im Raum -> keine Frage (dann ist nichts zu verlieren).
         *   - Es laeuft und der Server kann nicht sagen, ob jemand da ist -> Frage (ein ueberfluessiger
         *     Klick wiegt weniger als eine geloeschte Bestellung).
         *   - Der Speichervorgang aendert nichts, was im Raum ankommt -> keine Frage (Tobias'
         *     Wortlaut: "der die CTA ... aendern will"; ein Klick auf Speichern ohne Aenderung ist
         *     keine Aenderung).
         * Antwortet die Nachfrage selbst nicht (Endpunkt/Netz kaputt), wird gespeichert wie bisher:
         * eine Zutat darf das Arbeiten nie blockieren.
         *
         * @param {Object}   data    Datensatz aus generateData() — das, was gespeichert werden soll.
         * @param {Function} proceed Wird ausgefuehrt, wenn gespeichert werden soll.
         */
        confirmCtaSaveWhileLive(data, proceed) {
            const done = () => {
                try {
                    proceed();
                } catch (err) {
                    console.error('CTA save proceed failed', err);
                    $("#saveAirText").text((WEBINARIGNITION.translations || {}).save_on_air || 'Save');
                }
            };
            // Erst die billige Frage: kommt ueberhaupt etwas anderes in den Raum? Nein -> speichern
            // wie sonst auch, ohne Nachfrage. Bei Zweifel (kein Vergleich moeglich) wird gefragt.
            if (!this.ctaSaveChangesRoom(data)) {
                done();
                return;
            }
            $.ajax({
                url: this.getAjaxUrl(),
                type: 'POST',
                dataType: 'json',
                data: {
                    action: 'webinarignition_cta_live_guard',
                    id: this.webinarId,
                    nonce: this.getAjaxNonce()
                }
            }).done((resp) => {
                const state = (resp && resp.success && resp.data) ? resp.data : null;
                if (!state || !state.live) {
                    done();
                    return;
                }
                const people = (state.participants === null || typeof state.participants === 'undefined')
                    ? null
                    : parseInt(state.participants, 10);
                if (people === 0) {
                    done();
                    return;
                }
                this.showCtaLiveSaveDialog(state, done);
            }).fail(() => {
                done();
            });
        }

        /**
         * ARCHIVIERT 2026-10-01 (Tobias) — NICHT MEHR AUFGERUFEN. Nur noch von der ebenfalls
         * archivierten confirmCtaSaveWhileLive() benutzt. Erhalten statt geloescht (Haus-Regel).
         *
         * Aendert dieser Speichervorgang ueberhaupt etwas, das im Raum ankommt? (Tobias 2026-09-30:
         * "der die CTA waehrend des Webinars live ist und waehrenddessen Teilnehmer drin sind")
         *
         * Verglichen wird der Stand, mit dem die Konsole geladen wurde (`this.existingCTAs`, genau
         * die Zeilen aus der Datenbank), gegen das, was jetzt gespeichert werden soll. Gleich heisst:
         * die Nachfrage kommt nicht — es gibt nichts zu verlieren.
         *
         * Bewusst grosszuegig in beide Richtungen:
         *   - Ist kein Vergleich moeglich (kein Ausgangsstand), wird GEFRAGT — ein ueberfluessiger
         *     Klick wiegt weniger als eine stille Aenderung im laufenden Verkauf.
         *   - Ein neuer oder entfernter CTA zaehlt immer als Aenderung.
         *
         * @param {Object} data Datensatz aus generateData().
         * @return {boolean} True = es aendert sich etwas (oder es ist nicht zu beurteilen).
         */
        ctaSaveChangesRoom(data) {
            if (!data || typeof data !== 'object') {
                return true;
            }
            if (!this.existingCTAs || typeof this.existingCTAs !== 'object') {
                return true;
            }
            const want = Object.keys(data);
            const have = Object.keys(this.existingCTAs);
            if (want.length !== have.length) {
                return true;
            }
            for (let i = 0; i < want.length; i++) {
                const id = want[i];
                if (!this.existingCTAs[id]) {
                    return true;
                }
                if (this.ctaRoomFingerprint(data[id]) !== this.ctaRoomFingerprint(this.existingCTAs[id])) {
                    return true;
                }
            }
            return false;
        }

        /**
         * Der Fingerabdruck eines CTA: alles, was der Teilnehmer sehen oder anklicken kann.
         *
         * Zwei Werte werden dabei auf die DATENBANK-Form gebracht, sonst waere jedes Speichern eine
         * "Aenderung" (gemessen auf der Demo am 30.09.2026):
         *   - `isAdvaceIframeActive` / `air_amelia_toggle`: das Formular liefert '1'/'0', gespeichert
         *     liegt 'on'/'off' (der Server normalisiert beim Speichern).
         *   - `bg_transparency`: leer und '0' sind derselbe Wert.
         * Reihenfolge und Leerraum im HTML werden ebenfalls eingeebnet (der Editor darf
         * umformatieren, ohne dass daraus eine "Aenderung" wird).
         *
         * @param {Object} cta CTA-Zeile.
         * @return {string}
         */
        ctaRoomFingerprint(cta) {
            if (!cta || typeof cta !== 'object') {
                return '';
            }
            const html = String(cta.response === undefined || cta.response === null ? '' : cta.response)
                .replace(/\s+/g, ' ')
                .trim();
            const flat = (v) => String(v === undefined || v === null ? '' : v).trim().toLowerCase();
            const onOff = (v) => {
                const s = flat(v);
                return (s === '1' || s === 'on' || s === 'yes' || s === 'true') ? 'on' : 'off';
            };
            const num = (v) => {
                const raw = String(v === undefined || v === null ? '' : v).trim();
                if ('' === raw) {
                    return '0';
                }
                const n = parseFloat(raw);
                return isNaN(n) ? '' : String(n);
            };
            return JSON.stringify([
                html,
                flat(cta.air_toggle),
                flat(cta.cta_position),
                flat(cta.tab_text),
                flat(cta.isTabNameAvailable === undefined ? '0' : cta.isTabNameAvailable),
                flat(cta.button_text),
                flat(cta.button_url),
                flat(cta.button_color),
                flat(cta.box_width),
                num(cta.bg_transparency),
                flat(cta.box_alignment),
                onOff(cta.isAdvaceIframeActive),
                onOff(cta.air_amelia_toggle),
                onOff(cta.iframe_user_set)
            ]);
        }

        /**
         * ARCHIVIERT 2026-10-01 (Tobias) — NICHT MEHR AUFGERUFEN. Der Dialog erschien am
         * Speichern-Knopf; der ruft jetzt direkt `this.postCtaData(data)`. Erhalten statt geloescht
         * (Haus-Regel). Die Wortlaut-Schluessel `cta_live_save_*` sind in allen drei Text-Orten
         * ebenfalls archiviert (auskommentiert).
         *
         * Die Rueckfrage selbst. "Abbrechen" ist die Vorauswahl: sie hat den Fokus und damit die
         * Eingabetaste, der Klick auf den Hintergrund und Escape schliessen ebenfalls ab.
         *
         * @param {Object}   state Server-Antwort (reason, participants, participants_source).
         * @param {Function} onConfirm Ausgefuehrt bei "Trotzdem speichern".
         */
        showCtaLiveSaveDialog(state, onConfirm) {
            const T = (WEBINARIGNITION.translations || {});
            const title = T.cta_live_save_title || 'You are live right now';
            const body = T.cta_live_save_body || 'The change is in the room right away — nobody loses their cart, only a half-filled checkout form can start over if the offer has to be reloaded. Fatal error: save anyway. Cosmetic detail: it can wait.';
            const cancelText = T.cta_live_save_cancel || 'Cancel';
            const confirmText = T.cta_live_save_confirm || 'Save anyway';

            $('#wi-cta-live-save-guard').remove();
            const $overlay = $('<div id="wi-cta-live-save-guard"></div>').css({
                position: 'fixed', inset: '0', background: 'rgba(0,0,0,0.55)',
                zIndex: 100000, display: 'flex', alignItems: 'center', justifyContent: 'center'
            });
            const $box = $('<div role="dialog" aria-modal="true" aria-labelledby="wi-cta-live-save-guard-title"></div>').css({
                background: '#fff', color: '#111', maxWidth: '520px', width: 'calc(100% - 40px)',
                borderRadius: '8px', padding: '20px 22px', boxShadow: '0 12px 40px rgba(0,0,0,0.35)',
                fontFamily: 'inherit', textAlign: 'left'
            });
            $('<div id="wi-cta-live-save-guard-title"></div>')
                .css({ fontWeight: '700', fontSize: '17px', marginBottom: '10px', color: '#b32d0f' })
                .text(title)
                .appendTo($box);
            $('<div></div>').css({ fontSize: '14px', lineHeight: '1.55', marginBottom: '16px' }).text(body).appendTo($box);

            // Die Zahl, wenn der Server sie kennt — sie macht die Warnung greifbar.
            if (state.participants !== null && typeof state.participants !== 'undefined' && parseInt(state.participants, 10) > 0) {
                $('<div></div>')
                    .css({ fontSize: '13px', color: '#555', marginBottom: '16px' })
                    .text(
                        (T.cta_live_save_count_prefix || 'In the room right now:') + ' ' + parseInt(state.participants, 10)
                    )
                    .appendTo($box);
            }

            const $row = $('<div></div>').css({ display: 'flex', gap: '10px', justifyContent: 'flex-end', flexWrap: 'wrap' }).appendTo($box);
            const $cancel = $('<button type="button"></button>')
                .attr('id', 'wi-cta-live-save-cancel')
                .text(cancelText)
                .css({
                    padding: '9px 16px', borderRadius: '5px', border: '1px solid #b32d0f',
                    background: '#b32d0f', color: '#fff', fontWeight: '700', cursor: 'pointer'
                });
            const $confirm = $('<button type="button"></button>')
                .attr('id', 'wi-cta-live-save-confirm')
                .text(confirmText)
                .css({
                    padding: '9px 16px', borderRadius: '5px', border: '1px solid #ccc',
                    background: '#f4f4f4', color: '#333', cursor: 'pointer'
                });
            $row.append($cancel).append($confirm);

            const close = () => {
                $(document).off('keydown.wiCtaLiveSaveGuard');
                $overlay.remove();
                // Abgebrochen: der Speichern-Knopf steht wieder auf "Save", gespeichert wird nichts.
                $("#saveAirText").text(T.save_on_air || 'Save');
            };
            $cancel.on('click', close);
            $overlay.on('click', (e) => {
                if (e.target === $overlay[0]) {
                    close();
                }
            });
            $confirm.on('click', () => {
                $(document).off('keydown.wiCtaLiveSaveGuard');
                $overlay.remove();
                $("#saveAirText").text(T.text_saving || 'Save');
                onConfirm();
            });
            $(document).on('keydown.wiCtaLiveSaveGuard', (e) => {
                if (e.key === 'Escape') {
                    close();
                }
            });

            $('body').append($overlay.append($box));
            // Vorauswahl = Abbrechen (Tobias 2026-09-30).
            $cancel.trigger('focus');
        }

        /**
         * Der eigentliche Speicher-Request (unveraendert der Weg von vorher).
         *
         * @param {Object} data CTA-Datensatz aus generateData().
         */
        postCtaData(data) {
            $.ajax({
                url: this.getAjaxUrl(),
                type: 'POST',
                data: {
                    action: 'webinarignition_save_air',
                    ctas: JSON.stringify(data),
                    id: this.webinarId,
                    nonce: this.getAjaxNonce()
                },
                success: (response) => {
                    var restricted = (response && response.data && response.data.restricted) ? response.data.restricted : '';
                    var dropped    = (response && response.data && response.data.dropped) ? parseInt(response.data.dropped, 10) : 0;
                    var message    = WEBINARIGNITION.translations.save_broadcast;

                    if (restricted === 'multi_cta' && dropped > 0) {
                        // Die Wahrheit statt "Saved": der Server hat nur das erste CTA behalten.
                        message = (response.data && response.data.message) ? response.data.message : message;
                        $("#wi-notification-message").text(message);
                        $("#wi-notification-message").css("color", "#8a1f11");
                        $("#wi-close-notification").css("background-color", "#e64f1d");
                        $("#wi-close-notification").css("color", "#fff");
                    } else {
                        $("#wi-notification-message").text(message);
                        $("#wi-notification-message").css("color", "black");
                        $("#wi-close-notification").css("background-color", "#457a1a");
                        $("#wi-close-notification").css("color", "#fff");
                    }


                    $("#wi-notification-box").removeClass("wi-hidden").fadeIn();

                    $("#wi-notification-overlay").removeClass("wi-hidden").fadeIn();
                    this.scheduleNotificationAutoHide();

                    // Der gespeicherte Stand ist ab jetzt der Vergleichsmassstab fuer die naechste
                    // Nachfrage (ctaSaveChangesRoom, Tobias 2026-09-30) — sonst gaelte der eben
                    // gespeicherte Inhalt weiter als "anders als gespeichert".
                    if (response && response.data && response.data.ctas && typeof response.data.ctas === 'object') {
                        this.existingCTAs = response.data.ctas;
                    }

                    $("#saveAirText").text(WEBINARIGNITION.translations.save_on_air);
                },
                error: () => {
                    alert(WEBINARIGNITION.translations.error_saving_ctas);
                    $("#saveAirText").text(WEBINARIGNITION.translations.save_on_air);
                }
            });
        }

        showProNotice() {
            const ctaId = this.nextId++;
            const newHTML = this.proNoticeTemplate.replace(/\{\{ctaId\}\}/g, ctaId);
            const $block = $(newHTML).attr('data-cta-id', ctaId);
            this.$container.append($block);
            $block.find('.auto_action_header').trigger('click');

            // Show the notice briefly then remove it
            setTimeout(() => {
                $block.fadeOut(500, () => {
                    $block.remove();
                });
            }, 3000);
        }


        // Add this new validation method:
        validateCTAs() {
            let isValid = true;
            const errors = [];

            this.$container.find('.additional_auto_action_item').each((index, blockEl) => {
                const $block = $(blockEl);
                const ctaId = $block.data('cta-id');
                const position = $block.find(`input[name="ctaPosition${ctaId}"]:checked`).val();
                const tabName = $block.find('#air_tab_copy' + ctaId).val();
                const isAdvaceIframeActive = $block.find('#isAdvaceIframeActive' + ctaId).val();
                const wiCtaIframeToggle = $block.find('#wiCtaIframeToggle' + ctaId).val();
                if (position === 'outer' && !tabName) {
                    const message = WEBINARIGNITION.translations.tabName_required;
                    errors.push(`CTA ${ctaId}: ${message}`);
                    isValid = false;

                    // Highlight the problematic field
                    $block.find('#air_tab_copy' + ctaId)
                        .css('border-color', 'red')
                        .attr('placeholder', 'This field is required!');
                    $("#wi-notification-message").html(errors.join('<br>'));
                    $("#wi-notification-box").removeClass("wi-hidden").fadeIn();
                    $("#wi-notification-overlay").removeClass("wi-hidden").fadeIn();
                    $("#saveAirText").text(WEBINARIGNITION.translations.save_on_air);
                }

                // Check if content contains any shortcode using a generic regex
                var show_alert = true;
                let contenta_lower = this.getEditorContent($block, ctaId);

                // Extract all shortcodes
                let shortcodes = [...contenta_lower.matchAll(/\[([a-z_]+)[^\]]*\]/g)].map(match => match[1]);

                const hasWiWebinarBlock = shortcodes.some(code => code.startsWith('wi_webinar_block'));

                // Check for specific Freemius checkout advanced_iframe shortcode
                const hasFreemiusAdvancedIframe = /\[advanced_iframe[^>]*src="https:\/\/checkout\.freemius\.com\/[^"]*"[^\]]*\]/i.test(contenta_lower);

                // Check for <iframe> tag
                let contains_iframe = /<iframe\b[^>]*>/i.test(contenta_lower);

                // Allowed shortcodes
                let allowed = ['advanced_iframe', 'embedded'];

                // Check if ALL found shortcodes are allowed
                let only_allowed_shortcodes = shortcodes.every(shortcode => allowed.includes(shortcode));

                // Set show_alert based on conditions
                show_alert = !(only_allowed_shortcodes && (contains_iframe || shortcodes.length > 0));
                if (this.checkContentForShortcodesOrIframes(contenta_lower)) show_alert = false;

                // If the content contains a generic WP shortcode but no own iframe
                // (advanced_iframe / <iframe>), always load the CTA in an iframe —
                // laden im iframe schadet nicht. This prevents the "advance iframe"
                // warning from blocking the save and stops the repetitive message.
                // The manual toggle stays visible for content the host wants to
                // iframe explicitly.
                const ctaHasOwnIframe = contains_iframe || shortcodes.includes('advanced_iframe');
                if (!ctaHasOwnIframe && shortcodes.length > 0 && this.hasGenericWpShortcode(contenta_lower)) {
                    this.updateCtaIframeToggleUI($block, ctaId, 'on');
                    show_alert = false;
                }

                if (!hasWiWebinarBlock && shortcodes.includes("advanced_iframe") && !hasFreemiusAdvancedIframe && WEBINARIGNITION.show_advance_iframe_message) {
                    var message = WEBINARIGNITION.translations.adv_ifram_plus_not_working_shortcode;
                    errors.push(`CTA ${ctaId}: ${message}`);
                    isValid = false;
                    $("#wi-notification-message").text(`CTA ${ctaId}: ` + message);
                    $("#wi-notification-message").css("color", "red");
                    $("#wi-close-notification").css("background-color", "red");
                    $("#wi-close-notification").css("color", "#fff");

                    $("#wi-notification-box").removeClass("wi-hidden").fadeIn();
                    $("#wi-notification-overlay").removeClass("wi-hidden").fadeIn();

                    var link = WEBINARIGNITION.translations.adv_iframe_activate_link;
                    var pluginLink = WEBINARIGNITION.home_url + '/wp-admin/admin.php?page=webinarignition-dashboard-pricing&trial=true&currency=auto';

                    var anchor = $('<a></a>')
                        .attr('href', pluginLink)
                        .text(link)
                        .attr('target', '_blank')
                        .attr('rel', 'noopener noreferrer');
                    $("#wi-notification-message").append(anchor);
                    $("#saveAirText").text(WEBINARIGNITION.translations.save_on_air);
                    return;
                }
                // The old "mix of iframe and non-iframe shortcodes" gate is gone (Tobias 2026-09-29).
                // It fired on shortcode COUNT, so it blocked every CTA with two shortcodes — even
                // two identical [advanced_iframe …] where no mix exists — and because WI's own Woo
                // CTA already ships one [advanced_iframe … name="wibuy…"], every addition beside
                // it was refused.
                //
                // It guarded nothing real:
                //  - The CTA body is rendered through do_shortcode() in one pass
                //    (inc/lp/partials/print_cta.php:168), so an iframe shortcode and a countdown
                //    shortcode next to each other both render, like any other two shortcodes.
                //  - The advice in the old message ("add it via a second CTA") cannot be followed
                //    on Free and Essential: multi_cta is false there (inc/wi-plan-matrix.php), and
                //    the save silently drops the second CTA (inc/callback.php:3433).
                // The real gates stay untouched: an [advanced_iframe] without the required licence
                // is still refused below with the upgrade link, and so is a raw <iframe>.

                // Check for specific Freemius checkout iframe tag
                const hasFreemiusIframe = /<iframe[^>]*src="https:\/\/checkout\.freemius\.com\/[^"]*"[^>]*>/i.test(contenta_lower);
                // Apply same restrictions to regular iframe tags (excluding Freemius) - identical to advanced_iframe logic
                if (!hasWiWebinarBlock && contains_iframe && !hasFreemiusIframe && WEBINARIGNITION.show_advance_iframe_message) {
                    var message = WEBINARIGNITION.translations.adv_ifram_plus_not_working_shortcode;
                    errors.push(`CTA ${ctaId}: ${message}`);
                    isValid = false;
                    $("#wi-notification-message").text(`CTA ${ctaId}: ` + message);
                    $("#wi-notification-message").css("color", "red");
                    $("#wi-close-notification").css("background-color", "red");
                    $("#wi-close-notification").css("color", "#fff");

                    $("#wi-notification-box").removeClass("wi-hidden").fadeIn();
                    $("#wi-notification-overlay").removeClass("wi-hidden").fadeIn();

                    var link = WEBINARIGNITION.translations.adv_iframe_activate_link;
                    var pluginLink = WEBINARIGNITION.home_url + '/wp-admin/admin.php?page=webinarignition-dashboard-pricing&trial=true&currency=auto';

                    var anchor = $('<a></a>')
                        .attr('href', pluginLink)
                        .text(link)
                        .attr('target', '_blank')
                        .attr('rel', 'noopener noreferrer');
                    $("#wi-notification-message").append(anchor);
                    $("#saveAirText").text(WEBINARIGNITION.translations.save_on_air);
                    return;
                }
                // Same false gate for a raw <iframe> plus a shortcode (see the note above): the
                // mixed content renders, so it is no longer blocked here.

                if (show_alert && !hasWiWebinarBlock) {
                    if (isAdvaceIframeActive === "0") {
                        var message = WEBINARIGNITION.translations.adv_iframe_activate;
                        errors.push(`CTA ${ctaId}: ${message}`);
                        isValid = false;
                        $("#wi-notification-message").text("CTA " + ctaId + ": " + message + " ");
                        $("#wi-notification-message").css("color", "red");
                        $("#wi-close-notification").css("background-color", "red");
                        $("#wi-close-notification").css("color", "#fff");

                        $("#wi-notification-box").removeClass("wi-hidden").fadeIn();
                        $("#wi-notification-overlay").removeClass("wi-hidden").fadeIn();

                        var link = WEBINARIGNITION.translations.adv_iframe_activate_link;
                        var pluginLink = WEBINARIGNITION.home_url + '/wp-admin/plugin-install.php?tab=plugin-information&plugin=advanced-iframe';

                        var anchor = $('<a></a>')
                            .attr('href', pluginLink)
                            .text(link)
                            .attr('target', '_blank')
                            .attr('rel', 'noopener noreferrer');

                        $("#saveAirText").text(WEBINARIGNITION.translations.save_on_air);
                        $("#wi-notification-message").append(anchor);
                        return;

                    } else {
                        if (wiCtaIframeToggle !== 'on') {
                            var message = WEBINARIGNITION.translations.adv_iframe_on;
                            errors.push(`CTA ${ctaId}: ${message}`);
                            isValid = false;
                            $("#wi-notification-message").text(`CTA ${ctaId}: ` + message);
                            $("#wi-notification-message").css("color", "red");
                            $("#wi-close-notification").css("background-color", "red");
                            $("#wi-close-notification").css("color", "#fff");

                            $("#wi-notification-box").removeClass("wi-hidden").fadeIn();
                            $("#wi-notification-overlay").removeClass("wi-hidden").fadeIn();
                            $("#saveAirText").text(WEBINARIGNITION.translations.save_on_air);
                            return;
                        }
                    }
                }

            });

            if (!isValid) {
                // Show all errors in an alert
                // alert('Please fix the following errors:\n\n' + errors.join('\n'));

                // $("#wi-notification-message").html(errors.join('<br>'));
                // $("#wi-notification-box").removeClass("wi-hidden").fadeIn();
                // $("#wi-notification-overlay").removeClass("wi-hidden").fadeIn();
                // $("#saveAirText").text(WEBINARIGNITION.translations.save_on_air);
                //  // stop the entire function

                // Scroll to the first error
                // this.$container.find('input[style*="border-color: red"]').first().get(0)?.scrollIntoView({
                //     behavior: 'smooth',
                //     block: 'center'
                // });
            }

            return isValid;
        }


        wiNormalizeBtnColor(color) {
            if (color && /^#[0-9A-Fa-f]{6}$/.test(color)) {
                return color;
            }
            return '#205392';
        }

        addCTA(settings = {}) {
            // this.ctaCounter++;
            let ctaId;
            if (settings.ctaId) {
                ctaId = settings.ctaId;
            } else {
                ctaId = this.nextId++;
            }

            const newHTML = this.template.replace(/\{\{ctaId\}\}/g, ctaId);

            const $block = $(newHTML).attr('data-cta-id', ctaId);

            // Store the air_toggle status from settings
            // Use explicit check to differentiate between undefined/null and the string 'off'
            const airToggleStatus = (settings.air_toggle !== undefined && settings.air_toggle !== null)
                ? settings.air_toggle
                : 'off';
            $block.data('air-toggle-status', airToggleStatus);

            console.log(`addCTA: CTA ${ctaId} created with air_toggle = ${airToggleStatus} (from settings: ${settings.air_toggle}), position = ${settings.cta_position || 'default'}`);

            // Initialize toggles for new block
            this.initToggleSwitches($block);

            // Apply settings if provided
            if (Object.keys(settings).length > 0) {
                this.applySettingsToBlock($block, settings);
            } else {
                $block.find('#TabPos' + ctaId).prop('checked', true);
            }

            const wiColorInput = $block.find('#air_btn_color' + ctaId);
            wiColorInput.val(this.wiNormalizeBtnColor(wiColorInput.val()));
            this.$container.append($block);
            this.handlePositionChange($block);
            this.handleAlignmentChange($block);
            $block.data('wi-editor-pending', true);
            this.initCopyCodeButtons();
            if (settings.tab_text) {
                $block.find('.cta_position_desc_holder_comma').text(",");
                $block.find('.auto_action_desc_holder').text(settings.tab_text);
            }

            if (settings.openOnAdd !== false) {
                $block.find('.auto_action_header').trigger('click');
            } else {
                $block.find('.auto_action_body, .auto_action_footer').hide();
                $block.find('.icon-arrow-up').hide();
                $block.find('.icon-arrow-down').show();
            }
            // this.toggleAddButton();

            return $block;
        }

        deleteCTA(e) {
            const $block = $(e.target).closest('.additional_auto_action_item');
            if (confirm(WEBINARIGNITION.translations.delete_cta_confirm)) {
                // const deletedData = this.getBlockData($block);
                const editorId = 'aircodyEditor' + $block.data('cta-id');
                $('#wp-' + editorId + '-wrap').remove();
                if (typeof wp !== 'undefined' && wp.editor && wp.editor.remove) {
                    try {
                        wp.editor.remove(editorId);
                    } catch (removeErr) {}
                }
                $block.remove();
                this.reindexCTAs();

                return true;
            }
            return false;
        }

        cloneCTA(e) {
            const $original = $(e.target).closest('.additional_auto_action_item');
            const settings = this.getBlockData($original);
            settings.ctaId = this.nextId++; // New unique ID for clone
            // Console has no visibility toggle; clones always start hidden (Live-Bar controls show/hide).
            settings.air_toggle = 'off';
            console.log(`cloneCTA: CTA ${settings.ctaId} cloned with air_toggle = off`);
            // Get editor content if it exists
            const originalEditorId = 'aircodyEditor' + $original.data('cta-id');
            settings.contenta = this.getEditorContent($original, $original.data('cta-id'));
            this.addCTA(settings);
        }

        applySettingsToBlock($block, settings) {
            // Main toggle
            // if (settings.air_toggle === "on") {
            //     $block.find('#airToggle' + $block.data('cta-id')).val('on');
            //     $block.find('#airToggleLableOn' + $block.data('cta-id')).addClass('selected');
            //     $block.find('#airToggleLableOff' + $block.data('cta-id')).removeClass('selected');
            // }

            // Iframe toggle
            if (settings.iframe_user_set === '1' || settings.iframe_user_set === 1) {
                $block.data('wi-iframe-user-set', 1);
            }
            if (settings.air_amelia_toggle === "on") {
                $block.find('#wiCtaIframeToggle' + $block.data('cta-id')).val('on');
                $block.find('#wiCtaIframeToggleLabelOn' + $block.data('cta-id')).addClass('selected');
                $block.find('#wiCtaIframeToggleLabelOff' + $block.data('cta-id')).removeClass('selected');
            }

            // Position
            if (settings.cta_position) {
                const position = settings.cta_position;
                const ctaId = $block.data('cta-id');

                // Set the radio button
                $block.find(`input[name="ctaPosition${ctaId}"][value="${position}"]`).prop('checked', true);

                // Update label active states
                $block.find('.live_webinar_ctas_position_label').removeClass('active');

                // Add active class to the correct label
                if (position === 'overlay') {
                    $block.find('#OverlayLabel' + ctaId).addClass('active');
                } else { // outer
                    $block.find('#TabLabel' + ctaId).addClass('active');
                }
            }

            // Tab name
            if (settings.tab_text) {
                $block.find('#air_tab_copy' + $block.data('cta-id')).val(settings.tab_text);
                $block.find('.cta_position_desc_holder_comma').text(",");
                $block.find('.auto_action_desc_holder').text(settings.tab_text);
            }

            // Button settings
            if (settings.button_text) {
                $block.find('#air_btn_copy' + $block.data('cta-id')).val(settings.button_text);
            }
            if (settings.button_url) {
                $block.find('#air_btn_url' + $block.data('cta-id')).val(settings.button_url);
            }
            {
                const wiCtaColorId = $block.data('cta-id');
                const wiColor = this.wiNormalizeBtnColor(settings.button_color || $block.find('#air_btn_color' + wiCtaColorId).val());
                $block.find('#air_btn_color' + wiCtaColorId).val(wiColor);
            }

            // Broadcast settings
            if (settings.bg_transparency) {
                $block.find('#air_broadcast_message_bg_transparency' + $block.data('cta-id')).val(settings.bg_transparency);
            }
            if (settings.box_width) {
                $block.find('#air_broadcast_message_width' + $block.data('cta-id')).val(settings.box_width);
            }
            if (settings.box_alignment) {
                $block.find(`input[name="alignment${$block.data('cta-id')}"][value="${settings.box_alignment}"]`).prop('checked', true);
            }

            //response
            if (settings.response) {
                const editorId = 'aircodyEditor' + $block.data('cta-id');
                $block.find('#' + editorId).val(settings.response);
                if (window.wiSharedEditor && typeof window.wiSharedEditor.setContent === 'function') {
                    window.wiSharedEditor.setContent(editorId, settings.response);
                }
            }
        }

        getEditorContent($block, ctaId) {
            const id = ctaId || $block.data('cta-id');
            const editorId = 'aircodyEditor' + id;
            if (typeof tinymce !== 'undefined') {
                const ed = tinymce.get(editorId);
                if (ed) {
                    try {
                        if (!ed.isHidden()) {
                            return ed.getContent() || '';
                        }
                        ed.save();
                    } catch (tinyErr) {}
                }
            }
            if (window.wiSharedEditor && typeof window.wiSharedEditor.getContent === 'function') {
                return window.wiSharedEditor.getContent(editorId) || $block.find('#' + editorId).val() || '';
            }
            if ($block.data('wi-editor-mode') === 'lite') {
                if (window.wiRichTextLite && typeof window.wiRichTextLite.getContent === 'function') {
                    return window.wiRichTextLite.getContent(editorId) || '';
                }
            }
            if ($block.data('wi-editor-mode') === 'tinymce' || $block.data('wi-editor-mode') === 'quicktags') {
                if (typeof wp !== 'undefined' && wp.editor && typeof wp.editor.getContent === 'function') {
                    try {
                        return wp.editor.getContent(editorId) || '';
                    } catch (getErr) {}
                }
            }
            return $block.find('#' + editorId).val() || '';
        }

        getBlockData($block) {
            const ctaId = $block.data('cta-id');
            const editorContent = this.getEditorContent($block, ctaId);

            // Try to get air_toggle from multiple sources in priority order:
            // 1. Data attribute (most reliable)
            // 2. Hidden input (if it exists)
            // 3. Default to 'off'
            let airToggleStatus = $block.data('air-toggle-status');

            // If data attribute doesn't exist, try hidden input
            if (!airToggleStatus) {
                const hiddenInput = $block.find('#airToggle' + ctaId);
                if (hiddenInput.length) {
                    airToggleStatus = hiddenInput.val();
                }
            }

            // Final fallback
            if (!airToggleStatus) {
                airToggleStatus = 'off';
            }

            console.log(`getBlockData for CTA ${ctaId}: air_toggle = ${airToggleStatus}`);

            return {
                ctaId: ctaId,
                air_toggle: airToggleStatus, // Preserve the current on/off status
                isAdvaceIframeActive: $block.find('#isAdvaceIframeActive' + ctaId).val(),
                air_amelia_toggle: $block.find('#wiCtaIframeToggle' + ctaId).val(),
                iframe_user_set: ($block.data('wi-iframe-user-set') === 1 || $block.data('wi-iframe-user-set') === '1') ? '1' : '0',
                cta_position: $block.find(`input[name="ctaPosition${ctaId}"]:checked`).val(),
                tab_text: $block.find('#air_tab_copy' + ctaId).val(),
                isTabNameAvailable: $block.find('#isTabNameAvailable' + ctaId).val(),
                button_text: $block.find('#air_btn_copy' + ctaId).val(),
                button_url: $block.find('#air_btn_url' + ctaId).val(),
                button_color: $block.find('#air_btn_color' + ctaId).val(),
                box_width: wiNormalizeCtaBoxWidthValue($block.find('#air_broadcast_message_width' + ctaId).val()),
                bg_transparency: $block.find('#air_broadcast_message_bg_transparency' + ctaId).val(),
                box_alignment: $block.find(`input[name="alignment${ctaId}"]:checked`).val() || 'center',
                response: editorContent
            };
        }

        hasGenericWpShortcode(content) {
            if (!content) {
                return false;
            }
            const regex = /\[[a-z][a-z0-9_-]*[\s\]/]/gi;
            let match;
            while ((match = regex.exec(content)) !== null) {
                const tag = match[0].slice(1).replace(/[\s\]/].*/, '').toLowerCase();
                if (tag !== 'advanced_iframe') {
                    return true;
                }
            }
            return false;
        }

        generateData() {
            const data = {};

            this.$container.find('.additional_auto_action_item').each((i, blockEl) => {
                const $block = $(blockEl);
                let ctaId = $block.data('cta-id');

                // Try to get air_toggle from multiple sources in priority order:
                // 1. Data attribute (most reliable)
                // 2. Hidden input (if it exists)
                // 3. Default to 'off'
                let airToggleStatus = $block.data('air-toggle-status');

                // If data attribute doesn't exist, try hidden input
                if (!airToggleStatus) {
                    const hiddenInput = $block.find('#airToggle' + ctaId);
                    if (hiddenInput.length) {
                        airToggleStatus = hiddenInput.val();
                    }
                }

                // Final fallback
                if (!airToggleStatus) {
                    airToggleStatus = 'off';
                }

                console.log(`generateData for CTA ${ctaId}: air_toggle = ${airToggleStatus}`);

                // Get the box_width value and log it for debugging
                const boxWidth = wiNormalizeCtaBoxWidthValue($block.find('#air_broadcast_message_width' + ctaId).val());
                console.log(`generateData for CTA ${ctaId}: box_width = ${boxWidth}`);

                let editorContent = this.getEditorContent($block, ctaId);
                if (editorContent) {
                    console.log(editorContent);
                }

                // If content already embeds its own iframe ([advanced_iframe ...] or <iframe>), never wrap again.
                let wiCtaIframeToggle = $block.find('#wiCtaIframeToggle' + ctaId).val();
                const iframeUserSet = $block.data('wi-iframe-user-set') === 1 || $block.data('wi-iframe-user-set') === '1';
                const trimmedContent = (editorContent || '').trim();
                const hasOwnIframe = trimmedContent.includes('[advanced_iframe') || /<iframe[\s>]/i.test(trimmedContent);
                if (hasOwnIframe) {
                    console.log(`CTA ${ctaId}: Content embeds its own iframe, forcing air_amelia_toggle to OFF`);
                    wiCtaIframeToggle = 'off';

                    // Update UI to reflect the change
                    this.updateCtaIframeToggleUI($block, ctaId, 'off');
                } else if (this.hasGenericWpShortcode(editorContent)) {
                    wiCtaIframeToggle = 'on';
                    this.updateCtaIframeToggleUI($block, ctaId, 'on');
                }

                // Get all current values from the UI
                // Use ctaId as the key instead of index to ensure correct mapping
                data[ctaId] = {
                    ctaId: ctaId,
                    air_toggle: airToggleStatus, // Preserve the current on/off status
                    isAdvaceIframeActive: $block.find('#isAdvaceIframeActive' + ctaId).val(),
                    air_amelia_toggle: wiCtaIframeToggle, // Updated value based on content check
                    iframe_user_set: iframeUserSet ? '1' : '0',
                    cta_position: $block.find(`input[name="ctaPosition${ctaId}"]:checked`).val() || 'outer',
                    tab_text: $block.find('#air_tab_copy' + ctaId).val(),
                    isTabNameAvailable: $block.find('#isTabNameAvailable' + ctaId).val(),
                    button_text: $block.find('#air_btn_copy' + ctaId).val(),
                    button_url: $block.find('#air_btn_url' + ctaId).val(),
                    button_color: $block.find('#air_btn_color' + ctaId).val(),
                    box_width: boxWidth,
                    bg_transparency: $block.find('#air_broadcast_message_bg_transparency' + ctaId).val(),
                    box_alignment: $block.find(`input[name="alignment${ctaId}"]:checked`).val() || 'center',
                    // Add any other fields you need to capture
                    response: editorContent
                };
            });

            return data;
        }

        /**
         * Update the CTA iFrame Toggle UI elements
         * @param {jQuery} $block - The CTA block element
         * @param {string} ctaId - The CTA ID
         * @param {string} status - 'on' or 'off'
         */
        updateCtaIframeToggleUI($block, ctaId, status) {
            // Update the hidden input value
            $block.find('#wiCtaIframeToggle' + ctaId).val(status);
            
            // Update the label classes
            const $onLabel = $block.find('#wiCtaIframeToggleLabelOn' + ctaId);
            const $offLabel = $block.find('#wiCtaIframeToggleLabelOff' + ctaId);
            
            if (status === 'off') {
                $onLabel.removeClass('selected');
                $offLabel.addClass('selected');
            } else {
                $onLabel.addClass('selected');
                $offLabel.removeClass('selected');
            }
            
            console.log(`Updated CTA ${ctaId} CTA iFrame Toggle UI to: ${status}`);
        }

        // #0p Teil 2: label CTA slot 1 as an example while it still carries our shipped
        // Freemius content (inc/lp/console/air.php computes wiStockCtaExampleHint from the
        // saved data, comparing it against the same default the slot was seeded with — never
        // shown for participants, admin-console only, and gone as soon as the host's own
        // content is saved into that slot).
        applyStockCtaExampleHint($block, ctaId) {
            if (typeof wiStockCtaExampleHint !== 'undefined' && wiStockCtaExampleHint && wiStockCtaExampleHint.show &&
                $block && $block.length && String(ctaId) === String(wiStockCtaExampleHint.ctaId) &&
                !$block.find('.wi-stock-cta-example-hint').length) {
                const $hint = $('<p class="airSwitchInfo wi-stock-cta-example-hint"></p>').text(wiStockCtaExampleHint.text);
                $block.find('.auto_action_header').first().after($hint);
            }

            // #0s: same "still our untouched example" hint for CTA slot 2's Democracy Poll
            // (inc/lp/console/air.php computes wiStockCtaPollExampleHint) — shows an install
            // link instead of the plain text when the Democracy Poll plugin isn't active.
            if (typeof wiStockCtaPollExampleHint !== 'undefined' && wiStockCtaPollExampleHint && wiStockCtaPollExampleHint.show &&
                $block && $block.length && String(ctaId) === String(wiStockCtaPollExampleHint.ctaId) &&
                !$block.find('.wi-stock-cta-example-hint').length) {
                const $hint = $('<p class="airSwitchInfo wi-stock-cta-example-hint"></p>');
                if (wiStockCtaPollExampleHint.pluginActive) {
                    $hint.text(wiStockCtaPollExampleHint.text);
                } else {
                    $hint.append(
                        $('<a target="_blank" class="wi-advanced-iframe-btn"></a>')
                            .attr('href', wiStockCtaPollExampleHint.installUrl)
                            .text(wiStockCtaPollExampleHint.installText)
                    );
                }
                $block.find('.auto_action_header').first().after($hint);
            }
        }

        loadExistingCTAs() {
            if (!this.existingCTAs || Object.keys(this.existingCTAs).length === 0) {
                return;
            }

            console.log('Loading existing CTAs with air_toggle status:',
                Object.entries(this.existingCTAs).map(([ctaId, ctaData]) => ({
                    ctaId: ctaId,
                    air_toggle: ctaData.air_toggle,
                    cta_position: ctaData.cta_position,
                    tab_text: ctaData.tab_text
                }))
            );

            let ctaIndex = 0;
            Object.entries(this.existingCTAs).forEach(([ctaId, ctaData]) => {
                console.log(`Loading CTA ${ctaId}: air_toggle = ${ctaData.air_toggle}, position = ${ctaData.cta_position}`);
                const $addedBlock = this.addCTA({
                    ctaId: ctaId,
                    ...ctaData,
                    openOnAdd: false
                });
                this.applyStockCtaExampleHint($addedBlock, ctaId);

                // Verify the data attribute was set correctly after adding
                const $verifyBlock = this.$container.find(`.additional_auto_action_item[data-cta-id="${ctaId}"]`);
                const verifyStatus = $verifyBlock.data('air-toggle-status');
                console.log(`Verified CTA ${ctaId} after adding: data attribute = ${verifyStatus}`);
                console.log("this.ispremius L ", this.isPremium);
                // Apply restrictions for free users with multiple existing CTAs
                if (this.shouldRestrictExistingCTAs && ctaIndex > 0) {
                    console.log("disableing the ctas")
                    this.disableCTABlock($addedBlock, ctaId);
                }
                
                ctaIndex++;
            });
        }

        handlePositionChange($block) {
            const ctaId = $block.data('cta-id');
            const $radio = $block.find(`input[name="ctaPosition${ctaId}"]:checked`);
            const position = $radio.val();
            // const position = $block.find(`input[name="ctaPosition${$block.data('cta-id')}"]:checked`).val();

            const airToggleBefore = $block.data('air-toggle-status');
            console.log(`handlePositionChange for CTA ${ctaId}: position = ${position}, air_toggle before = ${airToggleBefore}`);

            if (position === 'overlay') {
                $block.find('.console-if-overlay-container' + $block.data('cta-id')).show();
                $block.find('.console-if-outer-container' + $block.data('cta-id')).hide();
            } else {
                $block.find('.console-if-overlay-container' + $block.data('cta-id')).hide();
                $block.find('.console-if-outer-container' + $block.data('cta-id')).show();
            }

            // Update label active states
            $block.find('.live_webinar_ctas_position_label').removeClass('active');
            if (position === 'overlay') {
                $block.find('#OverlayLabel' + ctaId).addClass('active');
                $block.find('.cta_position_desc_holder').text(position);
            } else {
                $block.find('#TabLabel' + ctaId).addClass('active');
                $block.find('.cta_position_desc_holder').text('Sidebar');

            }

            const airToggleAfter = $block.data('air-toggle-status');
            console.log(`handlePositionChange for CTA ${ctaId}: air_toggle after = ${airToggleAfter}`);
        }

        handleAlignmentChange($block) {
            const ctaId = $block.data('cta-id');
            const $alignmentRadio = $block.find(`input[name="alignment${ctaId}"]:checked`);
            const ctaAlignment = $alignmentRadio.val();
            $block.find('.live_webinar_ctas_alignment_label').removeClass('active');
            if (ctaAlignment === 'center') {
                $block.find('#centerLabel' + ctaId).addClass('active');
            } else if (ctaAlignment === 'flex-start') {
                $block.find('#LeftLabel' + ctaId).addClass('active');
            } else {
                $block.find('#rightLabel' + ctaId).addClass('active');
            }
        }

        initToggleSwitches($container = null) {
            const $context = $container || $(document);

            // $context.find('.airToggleO').off('click').on('click', function() {
            //     const $this = $(this);
            //     const isOn = $this.hasClass('cb-enable');
            //     const $container = $this.closest('.airSwitchRight');

            //     $this.addClass('selected').siblings('.airToggleO').removeClass('selected');
            //     $container.find('input[type="hidden"][id^="airToggle"]').val(isOn ? 'on' : 'off');
            // });

            // Iframe toggle switch
            $context.find('.wiCtaIframeToggleBtn').off('click').on('click', function () {
                const $this = $(this);
                const isOn = $this.hasClass('cb-enable');
                const $container = $this.closest('.airSwitchRight');

                // Update visual state
                $this.addClass('selected').siblings('.wiCtaIframeToggleBtn').removeClass('selected');

                const $ctaBlock = $this.closest('.additional_auto_action_item');
                $ctaBlock.data('wi-iframe-user-set', 1);

                // Update both hidden inputs
                $container.find('#wiCtaIframeToggle' + $ctaBlock.data('cta-id')).val(isOn ? 'on' : 'off');
                // $container.find('#isAdvaceIframeActive' + $ctaBlock.data('cta-id')).val(isOn ? '1' : '0');
            });
        }

        initCopyCodeButtons(selector = ".copy-code") {
            $(selector).css("cursor", "pointer");
        }

        checkContentForShortcodesOrIframes(contenta_lower) {
            // Regular expressions to check for WordPress shortcodes and iframe tags
            const shortcodeRegex = /\[[^\]]+\]/; // Matches anything inside []
            const iframeRegex = /<iframe[\s\S]*?>[\s\S]*?<\/iframe>/i; // Matches iframe tags

            // Check if content contains either shortcodes or iframes
            const hasShortcode = shortcodeRegex.test(contenta_lower);
            const hasIframe = iframeRegex.test(contenta_lower);

            // Set variable to false if neither is found
            const containsNeither = !hasShortcode && !hasIframe;

            return containsNeither;
        }

        /**
         * Disable a CTA block for free users - grey out UI and prevent interaction
         * @param {jQuery} $block - The CTA block element
         * @param {string} ctaId - The CTA ID
         */
        disableCTABlock($block, ctaId) {
            // Add visual styling to indicate disabled state
            $block.css({
                'opacity': '0.5',
                'position': 'relative'
            });

            // Disable all form inputs
            $block.find('input, textarea, select, button').prop('disabled', true);
            // Add a disabled overlay
            if ($block.find('.wi-disabled-overlay').length === 0) {
                const overlay = $(`
                    <div class="wi-disabled-overlay" style="
                        position: absolute;
                        top: 0;
                        left: 0;
                        right: 0;
                        bottom: 0;
                        background: rgba(255, 255, 255, 0.2);
                        display: flex;
                        align-items: center;
                        justify-content: center;
                        z-index: 10;
                        border-radius: 4px;
                    ">
                        <div style="
                            background: #e64f1d;
                            color: white;
                            padding: 0px 40px;
                            border-radius: 4px;
                            font-size: 12px;
                            text-align: center;
                        ">
                            <strong>${WEBINARIGNITION.translations.free_plan_limit || 'Free Plan Limit'}</strong><br>
                            ${WEBINARIGNITION.translations.multiple_ctas_require_ultimate || 'Multiple CTAs require Ultimate plan'}<br>
                            <a href="/wp-admin/admin.php?page=webinarignition-dashboard-pricing" target="_blank" style="color: white; text-decoration: underline;">${WEBINARIGNITION.translations.upgrade_now || 'Upgrade Now'}</a>
                        </div>
                    </div>
                `);
                $block.append(overlay);
            }

            console.log(`CTA ${ctaId} has been disabled for free plan user`);
        }
    }

    $(document).ready(function ($) {
        const wiConfig = window.WEBINARIGNITION || {};
        const isConsolePage = wiConfig.webinar_page === "console" || $('#webinarignition_console').length > 0;
        if (!isConsolePage) {
            return;
        }
        const ctas = typeof existingCTAs !== 'undefined' ? existingCTAs : {};
        window.wiLiveCtaManager = new CTAManager('#cta-container', '#cta-template', ctas);
    });
})(jQuery);