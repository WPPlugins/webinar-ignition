(function() {
    tinymce.PluginManager.add('custom_dropdown', function(editor) {
        editor.addButton('custom_dropdown', {
            type: 'listbox',
            text: 'Insert Placeholder',
            icon: false,
            onselect: function(e) {
                // Insert selected value at cursor
                editor.insertContent(this.value());
                // Reset dropdown after selection
                this.value(null);
            },
            values: [
                { text: 'Email Adress', value: '{EMAIL}' },
                { text: 'Webinar Link', value: '{LINK}' },
                { text: 'Date', value: '{DATE}' },
                { text: 'Title', value: '{TITLE}' },
                { text: 'Host', value: '{HOST}' },
                { text: 'First Name', value: '{FIRSTNAME}' }
            ]
        });
    });
})();