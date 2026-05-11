// ! This file is just a back for finding references and delete this file before submit.
/**
 * StartOfSnack
 * Js wi-102 Copied From wi-frontend-templates-functions.php 
 * @ByFaheem
 */

var playerRoot = document.getElementById( 'wi_ctaVideoPlayer' );

if ( playerRoot ) {
	var wi_ctaVideoPlayer = videojs("wi_ctaVideoPlayer", {
		fluid: true,
		playsinline: true,
		muted: true,
		bigPlayButton: false,
		controls: false,
		controlBar: false
	});

	function wi_videojs_do_autoplay(player, muted, success_cb, error_cb) {

		player.muted(muted);

		var played_promise = player.play();

		if ( played_promise !== undefined ) {

			if( success_cb === null ) {
				success_cb = function() {}
			}

			if( error_cb === null ) {
				error_cb = function() {}
			}

			played_promise.then(success_cb).catch(error_cb);
		}
	}

	// Autoplay muted only; on load show Unmute only (see assets/webinarignition-thank-you-page.js).
	wi_ctaVideoPlayer.ready(function() {
		setTimeout(function() {

			wi_ctaVideoPlayer.fluid('true');

			jQuery('#wi_ctaVideo > .wi_videoPlayerUnmute').hide();
			jQuery('#wi_ctaVideo > .wi_videoPlayerMute').hide();

			wi_videojs_do_autoplay(wi_ctaVideoPlayer, true, function() {
				jQuery('#wi_ctaVideo > .wi_videoPlayerMute').hide();
				jQuery('#wi_ctaVideo > .wi_videoPlayerUnmute').show();
			}, function(error) {
				console.log(error);
				jQuery('#wi_ctaVideo > .wi_videoPlayerMute').hide();
				jQuery('#wi_ctaVideo > .wi_videoPlayerUnmute').show();
			});

		}, 500);
	});

	jQuery('#wi_ctaVideo > .wi_videoPlayerUnmute').click(function(e) {
		e.preventDefault();
		wi_ctaVideoPlayer.muted(false);
		jQuery(this).hide();
		jQuery('#wi_ctaVideo > .wi_videoPlayerMute').show();
	});

	jQuery('#wi_ctaVideo > .wi_videoPlayerMute').click(function(e) {
		e.preventDefault();
		wi_ctaVideoPlayer.muted(true);
		jQuery(this).hide();
		jQuery('#wi_ctaVideo > .wi_videoPlayerUnmute').show();
	});
}