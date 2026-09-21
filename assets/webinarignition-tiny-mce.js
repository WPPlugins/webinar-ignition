(function() {
    tinymce.PluginManager.add('custom_dropdown', function(editor) {

        var dynamicValues = [];
        var setting = editor.settings.custom_dropdown_items;
        if (setting) {
            // Case: string (JSON)
            if (typeof setting === 'string') {
                try {
                    dynamicValues = JSON.parse(setting);
                } catch (e) {
                    console.warn('custom_dropdown_items: failed to JSON.parse', e);
                }
            }
            // Case: already an array
            else if (Array.isArray(setting)) {
                dynamicValues = setting;
            }
            // Case: object (numeric keys) -> convert to array
            else if (typeof setting === 'object') {
                dynamicValues = Object.keys(setting).map(function(k) {
                    return setting[k];
                });
            }
        }

        // Fallback (only used if nothing valid found)
        if (!dynamicValues || dynamicValues.length === 0) {
            // 'Date & time' is intentionally absent from this emergency list: those merge tags are
            // mail-only (Tobias 2026-09-15) and this fallback must never offer them on a CTA screen.
            // Mail keeps the group via the server/shared-editor path (wi_merge_tag_dropdown_items).
            dynamicValues = [
                { text: 'Join & links', menu: [
                    { text: 'Webinar HTML link', value: '{LINK}' },
                    { text: 'Join button (custom label)', value: '{LINK:Join now}' },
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
                    { text: 'Email Address', value: '{EMAIL}' }
                ] }
            ];
        }

        editor.addButton('custom_dropdown', {
            type: 'listbox',
            text: 'Insert Placeholder',
            icon: false,
            onselect: function() {
                // Group items have no value — only insert real leaf tokens.
                if (typeof this.value() === 'string' && this.value() !== '') {
                    editor.insertContent(this.value());
                }
                this.value(null); // reset after selection
            },
            values: dynamicValues
        });
    });
})();
