(function ($) {
	$(document).on("ready", function () {

		// Initialise when the TY template output an HTML5 player (ty MP4, shortcode URL, or LP registration video fallback).
		// Do not rely on webinar.ty_cta_* alone — LP fallback can render #wi_ctaVideoPlayer while ty_cta_type is still "html".
		if ( jQuery( '#wi_ctaVideoPlayer' ).length && typeof videojs !== 'undefined' ) {
			jQuery(function() {
				window.wiEnsureCtaVideoSrc = window.wiEnsureCtaVideoSrc || function ( el ) {
					if ( ! el ) {
						return;
					}
					var fallbacks = [ 'data-wi-cta-url', 'data-breeze', 'data-src', 'data-lazy-src', 'data-lazyload', 'data-original' ];
					var url = '';
					var i;
					for ( i = 0; i < fallbacks.length; i++ ) {
						url = el.getAttribute( fallbacks[ i ] ) || '';
						if ( url ) {
							break;
						}
					}
					if ( url && el.getAttribute( 'src' ) !== url ) {
						el.setAttribute( 'src', url );
					}
					var sourceEl = el.querySelector( 'source' );
					if ( sourceEl ) {
						var sourceUrl = '';
						for ( i = 0; i < fallbacks.length; i++ ) {
							sourceUrl = sourceEl.getAttribute( fallbacks[ i ] ) || '';
							if ( sourceUrl ) {
								break;
							}
						}
						if ( ! sourceUrl ) {
							sourceUrl = url;
						}
						if ( sourceUrl && sourceEl.getAttribute( 'src' ) !== sourceUrl ) {
							sourceEl.setAttribute( 'src', sourceUrl );
						}
					}
				};
				window.wiEnsureCtaVideoSrc( document.getElementById( 'wi_ctaVideoPlayer' ) );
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

				// Autoplay: use muted only (policy-safe). On load show Unmute only; after unmute, show Mute.
				wi_ctaVideoPlayer.ready(function() {
					setTimeout(function() {

						wi_ctaVideoPlayer.fluid('true');

						jQuery('#wi_ctaVideo > .wi_videoPlayerUnmute').hide();
						jQuery('#wi_ctaVideo > .wi_videoPlayerMute').hide();
						jQuery('#wi_ctaVideo > .wi_videoPlayerReplay').hide();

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

				wi_ctaVideoPlayer.on('ended', function() {
					jQuery('#wi_ctaVideo > .wi_videoPlayerMute').hide();
					jQuery('#wi_ctaVideo > .wi_videoPlayerUnmute').hide();
					jQuery('#wi_ctaVideo > .wi_videoPlayerReplay').show();
				});

				jQuery('#wi_ctaVideo > .wi_videoPlayerReplay').click(function(e) {
					e.preventDefault();
					jQuery(this).hide();
					wi_ctaVideoPlayer.currentTime(0);
					wi_videojs_do_autoplay(wi_ctaVideoPlayer, wi_ctaVideoPlayer.muted(), function() {
						if (wi_ctaVideoPlayer.muted()) {
							jQuery('#wi_ctaVideo > .wi_videoPlayerUnmute').show();
							jQuery('#wi_ctaVideo > .wi_videoPlayerMute').hide();
						} else {
							jQuery('#wi_ctaVideo > .wi_videoPlayerMute').show();
							jQuery('#wi_ctaVideo > .wi_videoPlayerUnmute').hide();
						}
					}, function(error) {
						console.log(error);
						jQuery('#wi_ctaVideo > .wi_videoPlayerUnmute').show();
						jQuery('#wi_ctaVideo > .wi_videoPlayerMute').hide();
					});
				});
			});
		}
	});
})(jQuery);
