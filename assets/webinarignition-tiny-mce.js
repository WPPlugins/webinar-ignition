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
                { text: 'Full Name', value: '{FULLNAME}' },
                { text: 'Phone No', value: '{PHONENUM}' },
                { text: 'Custom Field1', value: '{CUSTOM1}' },
                { text: 'Custom Field2', value: '{CUSTOM2}' },
                { text: 'Custom Field3', value: '{CUSTOM3}' },
                { text: 'Custom Field4', value: '{CUSTOM4}' },
                { text: 'Custom Field5', value: '{CUSTOM5}' },
                { text: 'Custom Field6', value: '{CUSTOM6}' },
                { text: 'Custom Field7', value: '{CUSTOM7}' },
                { text: 'Custom Field15', value: '{CUSTOM15}' },
                { text: 'Custom Field16', value: '{CUSTOM16}' },
                { text: 'Custom Field17', value: '{CUSTOM17}' },
                { text: 'Custom Field18', value: '{CUSTOM18}' }
            ]
        });
    });
})();