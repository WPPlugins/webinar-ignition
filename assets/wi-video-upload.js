/**
 * Chunked video upload for the campaign video tab.
 *
 * Works around a small upload_max_filesize / post_max_size: the file is sliced in the
 * browser and sent piece by piece to admin-ajax (action wi_video_chunk_upload). The last
 * piece makes the server assemble the file and return a Media-library URL, which is then
 * written into the target input (the MP4 field) — exactly like the normal media picker.
 *
 * Config comes from wp_localize_script as window.wiVideoUpload.
 */
( function () {
	'use strict';

	var cfg = window.wiVideoUpload;
	if ( ! cfg || ! cfg.ajaxUrl ) {
		return;
	}

	var I18N = cfg.i18n || {};

	// wp_localize_script may deliver these as strings — coerce once, or "start + chunkBytes"
	// would concatenate instead of add (a 4 MB chunk became the whole rest of the file).
	var CHUNK_BYTES = parseInt( cfg.chunkBytes, 10 );
	if ( ! CHUNK_BYTES || CHUNK_BYTES < 1 ) {
		CHUNK_BYTES = 4 * 1024 * 1024;
	}
	var MAX_BYTES = parseInt( cfg.maxBytes, 10 );
	if ( ! MAX_BYTES || MAX_BYTES < 1 ) {
		MAX_BYTES = 2 * 1024 * 1024 * 1024;
	}

	function injectStyle() {
		if ( document.getElementById( 'wi-video-chunk-style' ) ) {
			return;
		}
		var style = document.createElement( 'style' );
		style.id = 'wi-video-chunk-style';
		style.textContent =
			'.wi-video-limit{margin:10px 0 14px;padding:10px 12px;border-left:4px solid #dba617;background:#fcf9e8;max-width:820px;}' +
			'.wi-video-limit__line{margin:0 0 4px;}' +
			'.wi-video-limit__hint{margin:0;color:#50575e;}' +
			'.wi-video-limit__guide{margin-top:6px;}' +
			'.wi-video-limit__steps{margin:6px 0 0 18px;}' +
			'.wi-video-chunk{margin:6px 0 14px;max-width:820px;}' +
			'.wi-video-chunk__hint{color:#646970;margin-left:8px;}' +
			'.wi-video-chunk__bar{margin-top:8px;height:10px;background:#dcdcde;border-radius:6px;overflow:hidden;max-width:420px;}' +
			'.wi-video-chunk__bar-fill{display:block;height:100%;width:0;background:#2271b1;transition:width .15s linear;}' +
			'.wi-video-chunk__status{margin-top:6px;}' +
			'.wi-video-chunk__status.is-ok{color:#008a20;}' +
			'.wi-video-chunk__status.is-err{color:#d63638;}' +
			'.wi-video-chunk__cancel{margin-top:6px;}';
		document.head.appendChild( style );
	}

	function fmtBytes( n ) {
		if ( ! n || n < 0 ) {
			return '';
		}
		if ( n >= 1073741824 ) {
			return ( Math.round( ( n / 1073741824 ) * 10 ) / 10 ) + ' GB';
		}
		if ( n >= 1048576 ) {
			return Math.round( n / 1048576 ) + ' MB';
		}
		if ( n >= 1024 ) {
			return Math.round( n / 1024 ) + ' KB';
		}
		return n + ' B';
	}

	function randomId() {
		var bytes = new Uint8Array( 16 );
		if ( window.crypto && window.crypto.getRandomValues ) {
			window.crypto.getRandomValues( bytes );
		} else {
			for ( var i = 0; i < 16; i++ ) {
				bytes[ i ] = Math.floor( Math.random() * 256 );
			}
		}
		var out = '';
		for ( var j = 0; j < 16; j++ ) {
			out += ( '0' + bytes[ j ].toString( 16 ) ).slice( -2 );
		}
		return out;
	}

	function extOf( name ) {
		var dot = String( name || '' ).lastIndexOf( '.' );
		return dot >= 0 ? String( name ).slice( dot + 1 ).toLowerCase() : '';
	}

	function allowed( name ) {
		var exts = cfg.extensions || [ 'mp4', 'webm' ];
		return exts.indexOf( extOf( name ) ) !== -1;
	}

	function parseJson( response ) {
		return response.json().catch( function () {
			return { success: false, data: { message: I18N.failed } };
		} );
	}

	function startUpload( box, file ) {
		var input    = document.getElementById( box.getAttribute( 'data-wi-target' ) || '' );
		var bar      = box.querySelector( '.wi-video-chunk__bar' );
		var fill     = box.querySelector( '.wi-video-chunk__bar-fill' );
		var status   = box.querySelector( '.wi-video-chunk__status' );
		var btn      = box.querySelector( '.wi-video-chunk__btn' );
		var cancel   = box.querySelector( '.wi-video-chunk__cancel' );
		var fileInput = box.querySelector( '.wi-video-chunk__file' );

		function setStatus( text, kind ) {
			if ( ! status ) {
				return;
			}
			status.textContent = text || '';
			status.className = 'wi-video-chunk__status' + ( kind ? ' is-' + kind : '' );
		}

		function setProgress( pct ) {
			if ( bar ) {
				bar.hidden = false;
			}
			if ( fill ) {
				fill.style.width = Math.max( 0, Math.min( 100, pct ) ) + '%';
			}
		}

		if ( ! allowed( file.name ) ) {
			setStatus( I18N.badtype || 'Please choose an MP4 or WebM video.', 'err' );
			// Reset so picking the very same file again still fires 'change'.
			if ( fileInput ) {
				fileInput.value = '';
			}
			return;
		}
		if ( file.size > MAX_BYTES ) {
			setStatus( I18N.toobig || 'This file is larger than the allowed maximum.', 'err' );
			if ( fileInput ) {
				fileInput.value = '';
			}
			return;
		}

		var total     = Math.max( 1, Math.ceil( file.size / CHUNK_BYTES ) );
		var uploadId  = randomId();
		var cancelled = false;
		var controller = window.AbortController ? new AbortController() : null;

		if ( btn ) {
			btn.disabled = true;
		}
		if ( cancel ) {
			cancel.hidden = false;
		}
		setStatus( ( I18N.uploading || 'Uploading…' ) + ' 0%' );
		setProgress( 0 );

		function sendChunk( i ) {
			var start = i * CHUNK_BYTES;
			var end   = Math.min( file.size, start + CHUNK_BYTES );

			var fd = new FormData();
			fd.append( 'action', cfg.action );
			fd.append( 'nonce', cfg.nonce );
			fd.append( 'upload_id', uploadId );
			fd.append( 'chunk_index', String( i ) );
			fd.append( 'chunk_total', String( total ) );
			fd.append( 'file_name', file.name );
			fd.append( 'file_size', String( file.size ) );
			fd.append( 'chunk', file.slice( start, end ), file.name );

			var opts = { method: 'POST', body: fd, credentials: 'same-origin' };
			if ( controller ) {
				opts.signal = controller.signal;
			}

			return fetch( cfg.ajaxUrl, opts )
				.then( parseJson )
				.then( function ( res ) {
					if ( cancelled ) {
						throw new Error( 'canceled' );
					}
					if ( ! res || ! res.success ) {
						throw new Error( ( res && res.data && res.data.message ) || I18N.failed || 'Upload failed.' );
					}
					var pct = Math.round( ( ( i + 1 ) / total ) * 100 );
					setProgress( pct );
					setStatus( ( I18N.uploading || 'Uploading…' ) + ' ' + pct + '%' );

					if ( res.data && res.data.url ) {
						if ( input ) {
							input.value = res.data.url;
							if ( window.jQuery ) {
								window.jQuery( input ).trigger( 'change' );
							}
						}
						var doneMsg = ( I18N.done || 'Video uploaded (%s).' ).replace( '%s', res.data.size_label || fmtBytes( file.size ) );
						setStatus( doneMsg, 'ok' );
						finish();
						return;
					}
					return sendChunk( i + 1 );
				} );
		}

		function finish() {
			if ( btn ) {
				btn.disabled = false;
			}
			if ( cancel ) {
				cancel.hidden = true;
				// {once:true} does not remove the listener when the upload simply finishes —
				// drop it here, or a later upload would stack a stale cancel for this upload id.
				cancel.removeEventListener( 'click', cancelUpload );
			}
			if ( fileInput ) {
				fileInput.value = '';
			}
		}

		function cancelUpload() {
			if ( cancelled ) {
				return;
			}
			cancelled = true;
			if ( controller ) {
				controller.abort();
			}
			var fd = new FormData();
			fd.append( 'action', cfg.cancelAction );
			fd.append( 'nonce', cfg.nonce );
			fd.append( 'upload_id', uploadId );
			fetch( cfg.ajaxUrl, { method: 'POST', body: fd, credentials: 'same-origin' } ).catch( function () {} );
			setStatus( I18N.canceled || 'Upload canceled.', 'err' );
			finish();
		}

		if ( cancel ) {
			cancel.addEventListener( 'click', cancelUpload, { once: true } );
		}

		sendChunk( 0 ).catch( function ( err ) {
			if ( cancelled ) {
				return;
			}
			setStatus( ( err && err.message ) || I18N.failed || 'Upload failed.', 'err' );
			finish();
		} );
	}

	function init() {
		injectStyle();
		var boxes = document.querySelectorAll( '[data-wi-chunk-upload]' );
		if ( ! boxes.length ) {
			return;
		}
		Array.prototype.forEach.call( boxes, function ( box ) {
			var btn   = box.querySelector( '.wi-video-chunk__btn' );
			var input = box.querySelector( '.wi-video-chunk__file' );
			if ( ! btn || ! input ) {
				return;
			}
			btn.addEventListener( 'click', function () {
				input.click();
			} );
			input.addEventListener( 'change', function () {
				if ( input.files && input.files[ 0 ] ) {
					startUpload( box, input.files[ 0 ] );
				}
			} );
		} );
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
} )();
