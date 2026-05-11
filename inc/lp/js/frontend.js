(function( $ ) {
    $( window ).on( "load", function() {
		setTimeout(function () {
			$('#webinarLoader').hide();
		}, 500);
        if ($('.wi_phone_number').length > 0) {
            $.get(window.location.protocol + "//ipinfo.io", function (response) {
                $(".wi_phone_number").intlTelInput({
                    defaultCountry: response.country.toLowerCase()
                });
            }, "jsonp");
        }
    });

})( jQuery );
