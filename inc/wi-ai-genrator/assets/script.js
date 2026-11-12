jQuery(document).ready(function($) {
    'use strict';

    // Store session key in window scope
    window.wiSessionKey = null;

    // Icons ship with the plugin and arrive as ready-made markup in wiAiGen.icons, so no
    // emoji character ever reaches the DOM — WordPress would swap those for images pulled
    // from an external CDN. Returns '' when the map is unavailable, which simply omits
    // the icon rather than breaking the message.
    function wiIcon(name) {
        return (typeof wiAiGen !== 'undefined' && wiAiGen.icons && wiAiGen.icons[name]) ? wiAiGen.icons[name] : '';
    }

    // #A1073d: remember the AI wizard fields in sessionStorage (same tab), so a user
    // who leaves mid-flow and returns (or accidentally refreshes) keeps their input.
    var WI_AI_STORE = 'wi_ai_wizard_fields';
    var wiAiFields = {
        text: ['webinar_title', 'target_audience', 'primary_goal', 'host_name', 'website_url', 'social_urls'],
        select: ['wi_ai_language', 'webinar_type']
    };

    function wiAiSaveFields() {
        try {
            var data = {};
            $.each(wiAiFields.text, function (i, id) {
                data[id] = $('#' + id).val();
            });
            $.each(wiAiFields.select, function (i, id) {
                data[id] = $('#' + id).val();
            });
            if (typeof sessionStorage !== 'undefined') {
                sessionStorage.setItem(WI_AI_STORE, JSON.stringify(data));
            }
        } catch (e) { /* storage unavailable */ }
    }

    function wiAiRestoreFields() {
        try {
            if (typeof sessionStorage === 'undefined') {
                return;
            }
            var raw = sessionStorage.getItem(WI_AI_STORE);
            if (!raw) {
                return;
            }
            var data = JSON.parse(raw);
            if (!data || typeof data !== 'object') {
                return;
            }
            $.each(wiAiFields.text.concat(wiAiFields.select), function (i, id) {
                var val = (typeof data[id] !== 'undefined') ? data[id] : '';
                var $el = $('#' + id);
                if ($el.length && $el.val() !== val) {
                    $el.val(val);
                }
            });
        } catch (e) { /* corrupt / unavailable */ }
    }

    function wiAiBindFieldPersistence() {
        wiAiRestoreFields();
        var all = wiAiFields.text.concat(wiAiFields.select);
        $.each(all, function (i, id) {
            var $el = $('#' + id);
            if ($el.length) {
                $el.on('change wiAiInput', function () {
                    wiAiSaveFields();
                }).on('input', function () {
                    wiAiSaveFields();
                });
            }
        });
    }

    wiAiBindFieldPersistence();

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

    // =================== STEP 2: ATTACHED FILES (Bilder + PDF/Office) ===================
    // Mirror of the backend agent (assets/wi-agent-admin.js): local pdf.js + JSZip lazy-loaded
    // only when needed (no CDN, wp.org #8). Images are kept as {name, media_type, data} with
    // RAW base64 (no data: prefix); PDF/Office text is extracted client-side and capped.
    var WI_AI_MAX_IMAGE_BYTES = 5 * 1024 * 1024; // 5 MB decoded per image.
    var WI_AI_MAX_DOC_BYTES   = 5 * 1024 * 1024; // 5 MB per PDF/Office file.
    var WI_AI_MAX_IMAGES      = 5;
    var WI_AI_EXTRACT_MAX     = 50000;            // cap extracted PDF/Office text.
    // #B2: POST-Body-Budget. PHP post_max_size kommt als wiAiGen.postMaxBytes (Bytes) vom Server;
    // ohne Wert 7 MB Default. Die gesamte base64-Groesse aller angehaengten Bilder darf das
    // Limit minus 1 MB Reserve (Nachrichtentext + Form-Overhead) nicht ueberschreiten.
    var WI_AI_POST_MAX_BYTES = (wiAiGen.postMaxBytes && wiAiGen.postMaxBytes > 0) ? wiAiGen.postMaxBytes : (7 * 1024 * 1024);
    var WI_AI_POST_SAFETY_BYTES = 1024 * 1024;   // 1 MB Reserve fuer Nachrichtentext + Overhead.
    function wiAiPendingBase64Bytes() {
        var n = 0;
        wiPendingImages.forEach(function (im) { n += (im.data ? im.data.length : 0); });
        return n;
    }
    var wiPendingImages       = [];               // {name, media_type, data}
    var wiAttachedDocs        = [];               // {name, text}

    function wiAiVendorUrl(rel) {
        return (wiAiGen.vendorUrl || '') + rel;
    }
    var wiAiVendorCache = {};
    function wiAiLoadVendorScript(url) {
        if (wiAiVendorCache[url]) { return wiAiVendorCache[url]; }
        wiAiVendorCache[url] = new Promise(function (resolve, reject) {
            var s = document.createElement('script');
            s.src = url;
            s.async = true;
            s.onload = function () { resolve(); };
            s.onerror = function () { delete wiAiVendorCache[url]; reject(new Error('vendor load failed: ' + url)); };
            document.head.appendChild(s);
        });
        return wiAiVendorCache[url];
    }
    var wiAiPdfReady = null;
    function wiAiLoadPdfJs() {
        if (wiAiPdfReady) { return wiAiPdfReady; }
        wiAiPdfReady = wiAiLoadVendorScript(wiAiVendorUrl('pdfjs/pdf.min.js')).then(function () {
            var lib = (typeof window.pdfjsLib !== 'undefined') ? window.pdfjsLib : null;
            if (!lib) { throw new Error('pdf.js not available'); }
            if (lib.GlobalWorkerOptions) { lib.GlobalWorkerOptions.workerSrc = wiAiVendorUrl('pdfjs/pdf.worker.min.js'); }
            return lib;
        }).catch(function (e) { wiAiPdfReady = null; throw e; });
        return wiAiPdfReady;
    }
    var wiAiJszipReady = null;
    function wiAiLoadJszip() {
        if (wiAiJszipReady) { return wiAiJszipReady; }
        wiAiJszipReady = wiAiLoadVendorScript(wiAiVendorUrl('jszip/jszip.min.js')).then(function () {
            var J = (typeof window.JSZip !== 'undefined') ? window.JSZip : null;
            if (!J) { throw new Error('JSZip not available'); }
            return J;
        }).catch(function (e) { wiAiJszipReady = null; throw e; });
        return wiAiJszipReady;
    }
    function wiAiFileLooksImage(file) {
        var t = (file && file.type ? file.type : '').toLowerCase();
        if (/^image\/(png|jpe?g|webp|gif)$/.test(t)) { return true; }
        return /\.(png|jpe?g|webp|gif)$/.test((file && file.name ? file.name : '').toLowerCase());
    }
    function wiAiFileLooksPdf(file) {
        var t = (file && file.type ? file.type : '').toLowerCase();
        if (t === 'application/pdf') { return true; }
        return /\.pdf$/.test((file && file.name ? file.name : '').toLowerCase());
    }
    function wiAiFileLooksOffice(file) {
        return /\.(docx|pptx|xlsx|odt)$/.test((file && file.name ? file.name : '').toLowerCase());
    }
    function wiAiStatus(msg) {
        var $el = $('#wi-attach-status');
        if ($el.length) { $el.text(msg || ''); }
    }
    function wiAiEsc(s) {
        return String(s == null ? '' : s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }
    function wiAiRenderAttachments() {
        var $wrap = $('#wi-attachments');
        if (!$wrap.length) { return; }
        var html = '';
        wiPendingImages.forEach(function (im, i) {
            html += '<span class="wi-attach-chip wi-attach-chip--image" data-kind="image" data-i="' + i + '">'
                + '<img class="wi-attach-chip__thumb" src="data:' + im.media_type + ';base64,' + im.data + '" alt="" loading="lazy">'
                + '<span class="wi-attach-chip__name">' + wiAiEsc(im.name || 'image') + '</span>'
                + '<button type="button" class="wi-attach-chip__remove" data-remove="image:' + i + '" aria-label="' + wiAiEsc(wiAiGen.removeFile || 'Remove file') + '" title="' + wiAiEsc(wiAiGen.removeFile || 'Remove file') + '">&times;</button>'
                + '</span>';
        });
        wiAttachedDocs.forEach(function (d, i) {
            html += '<span class="wi-attach-chip wi-attach-chip--doc" data-kind="doc" data-i="' + i + '">'
                + '<span class="wi-attach-chip__doc-icon">&#128196;</span>'
                + '<span class="wi-attach-chip__name">' + wiAiEsc(d.name || 'document') + '</span>'
                + '<button type="button" class="wi-attach-chip__remove" data-remove="doc:' + i + '" aria-label="' + wiAiEsc(wiAiGen.removeFile || 'Remove file') + '" title="' + wiAiEsc(wiAiGen.removeFile || 'Remove file') + '">&times;</button>'
                + '</span>';
        });
        if (wiPendingImages.length || wiAttachedDocs.length) {
            $wrap.html('<span class="wi-attach-privacy">' + wiAiEsc(wiAiGen.attachPrivacy || 'Your image goes to the AI service for analysis. Do not attach personal data such as contact lists or card numbers.') + '</span>' + html).show();
        } else {
            $wrap.html('').hide();
        }
        $wrap.find('[data-remove]').on('click', function () {
            var key = String($(this).attr('data-remove') || '');
            var parts = key.split(':');
            var kind = parts[0], idx = parseInt(parts[1], 10);
            if (kind === 'image' && !isNaN(idx) && idx >= 0 && idx < wiPendingImages.length) {
                wiPendingImages.splice(idx, 1);
            } else if (kind === 'doc' && !isNaN(idx) && idx >= 0 && idx < wiAttachedDocs.length) {
                wiAttachedDocs.splice(idx, 1);
            }
            wiAiRenderAttachments();
        });
    }
    function wiAiClearAttachments() {
        if (!wiPendingImages.length && !wiAttachedDocs.length) { return; }
        wiPendingImages = [];
        wiAttachedDocs = [];
        wiAiRenderAttachments();
        wiAiStatus('');
    }
    function wiAiReadUploadImage(file) {
        if (file.size > WI_AI_MAX_IMAGE_BYTES) {
            wiAiStatus((wiAiGen.imageTooBig || '%s is over 5 MB. Please use a smaller image.').replace('%s', file.name || ''));
            return;
        }
        if (wiPendingImages.length >= WI_AI_MAX_IMAGES) {
            wiAiStatus(wiAiGen.maxImages || 'Up to 5 images. Remove one first.');
            return;
        }
        wiAiStatus((wiAiGen.reading || 'Reading %s…').replace('%s', file.name || ''));
        var reader = new FileReader();
        reader.onload = function () {
            var result = String(reader.result || '');
            var m = /^data:([^;,]+);base64,(.*)$/.exec(result);
            if (!m) { wiAiStatus(wiAiGen.attachError || 'That file could not be read.'); return; }
            var media_type = m[1].toLowerCase();
            if (!/^image\/(png|jpe?g|webp|gif)$/.test(media_type)) {
                wiAiStatus((wiAiGen.imageUnsupported || '%s is not a supported image.').replace('%s', file.name || ''));
                return;
            }
            try {
                if ((m[2].length * 3) / 4 > WI_AI_MAX_IMAGE_BYTES + 1024) {
                    wiAiStatus((wiAiGen.imageTooBig || '%s is over 5 MB. Please use a smaller image.').replace('%s', file.name || ''));
                    return;
                }
            } catch (e) { /* ignore */ }
            if (wiPendingImages.length >= WI_AI_MAX_IMAGES) { wiAiStatus(wiAiGen.maxImages || 'Up to 5 images. Remove one first.'); return; }
            // #B2: Gesamt-base64-Budget gegen post_max_size. Die Bilder reisen base64-in-Form,
            // also zaehlt die SUMME aller Datenlaengen — nicht nur die Einzel-Bild-Groesse.
            if (wiAiPendingBase64Bytes() + (m[2] ? m[2].length : 0) > (WI_AI_POST_MAX_BYTES - WI_AI_POST_SAFETY_BYTES)) {
                wiAiStatus(wiAiGen.attachPostLimit || 'Too many or too large images for the server upload limit. Remove one first.');
                return;
            }
            wiPendingImages.push({ name: file.name || '', media_type: media_type, data: m[2] });
            wiAiRenderAttachments();
            wiAiStatus((wiAiGen.imageAdded || 'Image added — it goes with the webinar when you generate.').replace('%s', file.name || ''));
        };
        reader.onerror = function () { wiAiStatus(wiAiGen.attachError || 'That file could not be read.'); };
        reader.readAsDataURL(file);
    }
    function wiAiExtractPdfText(file) {
        return wiAiLoadPdfJs().then(function (pdfjsLib) {
            return new Promise(function (resolve, reject) {
                var fr = new FileReader();
                fr.onload = function () {
                    try {
                        var data = new Uint8Array(fr.result);
                        pdfjsLib.getDocument({ data: data }).promise.then(function (pdf) {
                            var tasks = [];
                            for (var p = 1; p <= pdf.numPages; p++) {
                                tasks.push(pdf.getPage(p).then(function (page) {
                                    return page.getTextContent().then(function (tc) {
                                        var parts = [];
                                        (tc.items || []).forEach(function (it) { if (it && it.str) { parts.push(it.str); } });
                                        return parts.join(' ');
                                    });
                                }));
                            }
                            Promise.all(tasks).then(function (texts) {
                                var joined = texts.join('\n').replace(/[ \t]+\n/g, '\n').replace(/\n{2,}/g, '\n').trim();
                                if (joined.length > WI_AI_EXTRACT_MAX) { joined = joined.slice(0, WI_AI_EXTRACT_MAX); }
                                resolve(joined);
                            }, reject);
                        }, reject);
                    } catch (e) { reject(e); }
                };
                fr.onerror = function () { reject(new Error('read error')); };
                fr.readAsArrayBuffer(file);
            });
        });
    }
    function wiAiSlideNumber(n) {
        var m = /([0-9]+)\.xml$/.exec(n);
        return m ? parseInt(m[1], 10) : 0;
    }
    function wiAiOfficeTargets(name, names) {
        var lower = (name || '').toLowerCase();
        var out = [];
        if (/\.docx$/.test(lower)) {
            if (names.indexOf('word/document.xml') > -1) { out.push('word/document.xml'); }
        } else if (/\.pptx$/.test(lower)) {
            names.filter(function (n) { return /^ppt\/slides\/slide[0-9]+\.xml$/.test(n); })
                .sort(function (a, b) { return wiAiSlideNumber(a) - wiAiSlideNumber(b); })
                .forEach(function (n) { out.push(n); });
        } else if (/\.xlsx$/.test(lower)) {
            if (names.indexOf('xl/sharedStrings.xml') > -1) { out.push('xl/sharedStrings.xml'); }
            names.filter(function (n) { return /^xl\/worksheets\/sheet[0-9]+\.xml$/.test(n); })
                .sort(function (a, b) { return wiAiSlideNumber(a) - wiAiSlideNumber(b); })
                .forEach(function (n) { out.push(n); });
        } else if (/\.odt$/.test(lower)) {
            if (names.indexOf('content.xml') > -1) { out.push('content.xml'); }
        }
        return out;
    }
    function wiAiXmlToText(xml) {
        var txt = String(xml == null ? '' : xml);
        txt = txt.replace(/<\/(w:p|w:tr|w:tc|a:p|text:p|text:h|text:tab)>/gi, '\n');
        txt = txt.replace(/<(w:tab|text:tab)\s*\/?>/gi, '\t');
        txt = txt.replace(/<[^>]+>/g, ' ');
        txt = txt.replace(/&lt;/g, '<').replace(/&gt;/g, '>').replace(/&quot;/g, '"').replace(/&apos;/g, "'").replace(/&amp;/g, '&');
        txt = txt.replace(/&#x([0-9a-f]+);/gi, function (m, h) { return String.fromCodePoint(parseInt(h, 16)); });
        txt = txt.replace(/&#([0-9]+);/g, function (m, d) { return String.fromCodePoint(parseInt(d, 10)); });
        txt = txt.replace(/[ \t]+/g, ' ').replace(/ *\n */g, '\n').replace(/\n{2,}/g, '\n').trim();
        return txt;
    }
    function wiAiExtractOfficeText(file, name) {
        return wiAiLoadJszip().then(function (JSZip) {
            return new Promise(function (resolve, reject) {
                var fr = new FileReader();
                fr.onload = function () {
                    JSZip.loadAsync(fr.result).then(function (zip) {
                        var names = Object.keys(zip.files || {});
                        var targets = wiAiOfficeTargets(name, names);
                        if (!targets.length) { resolve(''); return; }
                        Promise.all(targets.map(function (t) { return zip.file(t).async('string'); })).then(function (xmls) {
                            var text = xmls.map(wiAiXmlToText).join('\n').replace(/\n{2,}/g, '\n').trim();
                            if (text.length > WI_AI_EXTRACT_MAX) { text = text.slice(0, WI_AI_EXTRACT_MAX); }
                            resolve(text);
                        }, reject);
                    }, reject);
                };
                fr.onerror = function () { reject(new Error('read error')); };
                fr.readAsArrayBuffer(file);
            });
        });
    }
    function wiAiReadUploadDoc(file) {
        if (file.size > WI_AI_MAX_DOC_BYTES) {
            wiAiStatus((wiAiGen.docTooBig || '%s is over 5 MB. Paste the key parts instead.').replace('%s', file.name || ''));
            return;
        }
        var reading = wiAiGen.pdfReading || 'Reading the text in %s…';
        var noText = wiAiGen.pdfNoText || '%s: no text found.';
        if (wiAiFileLooksOffice(file)) { reading = wiAiGen.officeReading || 'Reading %s…'; noText = wiAiGen.officeNoText || 'No text found in %s.'; }
        wiAiStatus(reading.replace('%s', file.name || ''));
        var extract = wiAiFileLooksPdf(file) ? wiAiExtractPdfText(file) : wiAiExtractOfficeText(file, file.name || '');
        extract.then(function (text) {
            if (!text) {
                wiAiStatus(noText.replace('%s', file.name || ''));
                return;
            }
            wiAttachedDocs.push({ name: file.name || '', text: text });
            wiAiRenderAttachments();
            wiAiStatus((wiAiGen.docAdded || '%s added — its text is read and used as reference.').replace('%s', file.name || ''));
        }).catch(function () {
            wiAiStatus(noText.replace('%s', file.name || ''));
        });
    }
    function wiAiReadUploadFile(file) {
        if (!file) { return; }
        if (wiAiFileLooksImage(file)) { wiAiReadUploadImage(file); return; }
        if (wiAiFileLooksPdf(file) || wiAiFileLooksOffice(file)) { wiAiReadUploadDoc(file); return; }
        wiAiStatus((wiAiGen.fileUnsupported || '%s is not supported.').replace('%s', file.name || ''));
    }
    function wiAiHandleFileList(files) {
        if (!files) { return; }
        Array.prototype.forEach.call(files, wiAiReadUploadFile);
    }
    function wiAiWireFileArea() {
        var $zone = $('#wi-attach-zone');
        var $input = $('#wi-attach-file');
        if (!$zone.length || !$input.length) { return; }
        $zone.on('click', function (e) {
            if (e.target && e.target.classList && e.target.classList.contains('wi-attach-chip__remove')) { return; }
            $input.trigger('click');
        });
        $input.on('change', function () {
            wiAiHandleFileList(this.files);
            this.value = '';
        });
        $zone.on('dragover', function (e) { e.preventDefault(); $zone.addClass('is-dragover'); });
        $zone.on('dragleave', function () { $zone.removeClass('is-dragover'); });
        $zone.on('drop', function (e) {
            e.preventDefault();
            $zone.removeClass('is-dragover');
            wiAiHandleFileList(e.originalEvent && e.originalEvent.dataTransfer ? e.originalEvent.dataTransfer.files : null);
        });
        // Paste: intercept an image pasted anywhere inside step 2 (e.g. into the URL fields).
        $('#wi-step-2').on('paste', function (e) {
            var items = (e.originalEvent && e.originalEvent.clipboardData && e.originalEvent.clipboardData.items) ? e.originalEvent.clipboardData.items : null;
            if (!items) { return; }
            var found = null;
            for (var i = 0; i < items.length; i++) {
                var it = items[i];
                if (it && it.kind === 'file' && it.type && /^image\/(png|jpe?g|webp|gif)$/i.test(it.type)) {
                    try { found = it.getAsFile(); } catch (err) { found = null; }
                    if (found) { break; }
                }
            }
            if (found) { e.preventDefault(); wiAiReadUploadImage(found); }
        });
    }
    wiAiWireFileArea();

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
        $btn.prop('disabled', true).text(wiAiGen.generateBtnmsg || 'Generating...');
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
                // Attached files (Bilder + PDF/Office-Text). Images ride as base64 in a JSON
                // string (form-encoded AJAX); PDF/Office text is already extracted + capped.
                attached_images: JSON.stringify(wiPendingImages.map(function (im) { return { media_type: im.media_type, data: im.data }; })),
                attached_text: wiAttachedDocs.map(function (d) { return '--- ' + d.name + ' ---\n' + d.text; }).join('\n\n'),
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
                        console.error('No content received from server');
                        alert(wiAiGen.noContentmsg || 'Error: No content was generated. Please try again.');
                        $('#wi-loading').hide();
                        $btn.prop('disabled', false).text(wiAiGen.generatewebinarBtnmsg || 'Generate Webinar →');
                        return;
                    }

                    // On success the attachments were consumed — clear them for the next run.
                    // On any failure above (empty content) they stay for a retry.
                    wiAiClearAttachments();

                    // Hide loading
                    $('#wi-loading').hide();

                    // Ein Hinweis von einem frueheren Lauf gilt nicht mehr: dieser ist durch.
                    $('#wi-ai-notice').prop('hidden', true).empty();

                    // Show edit button popup
                    showPublishPathStep(jsonContent);
                } else {
                    const errorMsg = response.data.message || (wiAiGen.unknownErrormsg || 'Unknown error occurred');
                    console.error('Generation failed:', errorMsg);

                    $('#wi-loading').hide();
                    $btn.prop('disabled', false).text(wiAiGen.generatewebinarBtnmsg || 'Generate Webinar →');

                    // Ein Hinweis des Relays (Verbindung, Lizenz, Update) ist eine Meldung mit
                    // naechstem Schritt, kein Technik-Fehler: Satz unter dem Knopf zeigen und
                    // die Chips anbieten, statt einen alert vor die Lage zu setzen.
                    if (response.data && response.data.notice) {
                        showGenerationNotice(response.data);
                    } else {
                        alert((wiAiGen.errorPrefix || 'Error: ') + errorMsg);
                    }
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

                alert((wiAiGen.errorPrefixShort || '') + errorMsg);

                $('#wi-loading').hide();
                $btn.prop('disabled', false).text(wiAiGen.generatewebinarBtnmsg || 'Generate Webinar →');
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
     * Zeigt die Meldung des Relays (Verbindung, Lizenz, Update) unter dem Generieren-Knopf,
     * mit den vorhandenen Chips als naechsten Schritt.
     *
     * Der Relay schickt in diesen Faellen keinen Modell-Text, sondern einen Satz plus
     * `notice` ("connect", "license", "update" …). Ein alert() nahm dem Gastgeber den
     * naechsten Schritt weg; hier bleibt er stehen und ist klickbar.
     *
     * Fehlt der Kasten (aeltere Vorlage im Browser-Cache), bleibt es beim alert, damit
     * die Meldung nie verschluckt wird.
     */
    function showGenerationNotice(data) {
        const $box = $('#wi-ai-notice');
        const text = (data && data.text) ? data.text : ((data && data.message) ? data.message : '');

        if (!$box.length) {
            alert(text);
            return;
        }

        $box.empty().append($('<p class="wi-ai-notice__text"></p>').text(text));

        const chips = (data && data.chips && data.chips.length) ? data.chips : [];
        if (chips.length) {
            const $chips = $('<div class="wi-ai-notice__chips"></div>');
            chips.forEach(function (chip) {
                const href = chip ? (chip.url || chip.href || '') : '';
                if (!chip || !chip.label || !href) {
                    return;
                }
                const $a = $('<a class="button"></a>')
                    .addClass(chip.primary ? 'button-primary' : 'button-secondary')
                    .attr('href', href)
                    .text(chip.label);
                if (chip.new_tab) {
                    $a.attr('target', '_blank').attr('rel', 'noopener noreferrer');
                }
                $chips.append($a);
            });
            if ($chips.children().length) {
                $box.append($chips);
            }
        }

        $box.prop('hidden', false);
        if ($box[0] && typeof $box[0].scrollIntoView === 'function') {
            $box[0].scrollIntoView({ behavior: 'smooth', block: 'center' });
        }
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
            const $btn = $(this);
            if ($btn.prop('disabled') || $btn.hasClass('is-busy')) {
                return;
            }
            const path = $('input[name="wi_publish_path"]:checked').val() || '';
            if (!path) {
                alert(wiAiGen.publishPathPickRequiredMsg || 'Please choose how you want to publish registration.');
                return;
            }
            setPageOutputPath(path);
            const busyLabel = wiAiGen.loadingmsg || 'Loading...';
            if (!$btn.data('wi-label')) {
                $btn.data('wi-label', $btn.text());
            }
            $btn.prop('disabled', true).addClass('is-busy').attr('aria-busy', 'true').text(busyLabel);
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
            console.error('No content provided to fillTextarea');
            alert(wiAiGen.noContentToFillmsg || 'Error: No content available to fill the textarea.');
            return;
        }

        const $textarea = $('#importcode');
        if ($textarea.length) {
            $textarea.val(jsonContent);
            // Show success message
            $('#wi-success-message').html(
                '<p style="color: green; font-weight: bold;">' + wiIcon('check') + ' ' + (wiAiGen.textareaSuccessTitle || 'Webinar generated successfully!') + '</p>' +
                '<p>' + (wiAiGen.textareaSuccessBody || 'JSON content has been filled in the importcode textarea.') + '</p>'
            ).show();
            console.log('Filled importcode textarea with JSON content');
        } else {
            console.warn('Textarea #importcode not found, will retry after delay');
            // Retry after a short delay in case the textarea hasn't loaded yet
            setTimeout(function() {
                const $retryTextarea = $('#importcode');
                if ($retryTextarea.length) {
                    $retryTextarea.val(jsonContent);
                    $('#wi-success-message').html(
                        '<p style="color: green; font-weight: bold;">' + wiIcon('check') + ' ' + (wiAiGen.textareaSuccessTitle || 'Webinar generated successfully!') + '</p>' +
                        '<p>' + (wiAiGen.textareaSuccessBody || 'JSON content has been filled in the importcode textarea.') + '</p>'
                    ).show();
                    console.log('Filled importcode textarea on retry');
                } else {
                    console.error('Textarea #importcode still not found after retry');
                    alert(wiAiGen.textareaNotFoundmsg || 'Textarea #importcode not found. Please check the page.');
                }
            }, 500);
        }
    }
});
