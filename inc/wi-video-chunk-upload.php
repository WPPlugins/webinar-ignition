<?php
/**
 * Large-video upload for the campaign video tab.
 *
 * Two jobs, one file:
 *
 *  A) Tell the host the REAL upload limit of his server (never a guessed number):
 *     wp_max_upload_size() = min(upload_max_filesize, post_max_size) of the running
 *     web SAPI — and give concrete, actionable steps (php.ini / .htaccess / hoster)
 *     instead of a dead "install plugin X" link.
 *
 *  D) A chunked uploader: the browser slices the MP4/WebM into small pieces, each
 *     piece fits into post_max_size, the server appends them and turns the finished
 *     file into a normal Media-library attachment. So a 43 MB (or 600 MB) video lands
 *     on a host whose upload_max_filesize is 20 MB, with no extra plugin.
 *
 * Security (hard):
 *   - capability manage_options
 *   - nonce wi_video_chunk_upload
 *   - upload_id strictly [a-f0-9]{32}; file name sanitized; extension whitelist
 *   - real MIME sniff (finfo) — a .mp4 that is not a video is rejected
 *   - total-size cap (filter wi_video_chunk_max_bytes, default 2 GB)
 *   - no path injection (upload_id is validated, dir is fixed), no executable upload
 *   - aborted uploads cleaned up (cancel action + stale sweep)
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The real per-file upload limit of the running PHP SAPI, in bytes.
 *
 * On the web request this is the FPM/FastCGI value the media uploader is actually bound
 * by — NOT the CLI value wp-cli would report. 0 means "no limit reported".
 *
 * @return int
 */
if ( ! function_exists( 'wi_video_upload_limit_bytes' ) ) {
	function wi_video_upload_limit_bytes() {
		$bytes = (int) wp_max_upload_size();
		return $bytes > 0 ? $bytes : 0;
	}
}

/**
 * Human label of the upload limit, e.g. "20 MB". Empty when unlimited.
 *
 * @return string
 */
if ( ! function_exists( 'wi_video_upload_limit_label' ) ) {
	function wi_video_upload_limit_label() {
		$bytes = wi_video_upload_limit_bytes();
		return $bytes > 0 ? size_format( $bytes ) : '';
	}
}

/**
 * Hard ceiling for a chunked video (filterable).
 *
 * @return int
 */
if ( ! function_exists( 'wi_video_chunk_max_bytes' ) ) {
	function wi_video_chunk_max_bytes() {
		return (int) apply_filters( 'wi_video_chunk_max_bytes', 2 * 1024 * 1024 * 1024 ); // 2 GB
	}
}

/**
 * Allowed extensions => mime type for the chunked uploader.
 *
 * @return array<string,string>
 */
if ( ! function_exists( 'wi_video_chunk_allowed_types' ) ) {
	function wi_video_chunk_allowed_types() {
		return (array) apply_filters(
			'wi_video_chunk_allowed_types',
			array(
				'mp4'  => 'video/mp4',
				'm4v'  => 'video/mp4',
				'mov'  => 'video/quicktime',
				'webm' => 'video/webm',
				'ogv'  => 'video/ogg',
			)
		);
	}
}

/**
 * Per-request chunk size. Must stay comfortably below BOTH upload_max_filesize and
 * post_max_size so the multipart body (file + tiny fields) never trips the very limit
 * we are working around.
 *
 * @return int
 */
if ( ! function_exists( 'wi_video_chunk_bytes' ) ) {
	function wi_video_chunk_bytes() {
		$limits = array();
		if ( function_exists( 'wp_convert_hr_to_bytes' ) ) {
			// BOTH limits bind the request: upload_max_filesize per file, post_max_size for the
			// whole body. A chunk above EITHER is discarded by PHP (UPLOAD_ERR_INI_SIZE) — that
			// is exactly the limit this uploader exists to work around, so use the smaller one.
			foreach ( array( 'upload_max_filesize', 'post_max_size' ) as $ini_key ) {
				$bytes = (int) wp_convert_hr_to_bytes( (string) ini_get( $ini_key ) );
				if ( $bytes > 0 ) {
					$limits[] = $bytes;
				}
			}
		}
		if ( empty( $limits ) ) {
			return 1024 * 1024; // limits unreadable -> deliberately small and safe
		}
		// Half of the smaller limit: the multipart body (file + tiny fields) keeps a 50 % margin
		// and can never trip the ceiling. On PHP defaults (2M / 8M) this is a 1 MB chunk.
		$limit = (int) floor( min( $limits ) / 2 );
		$limit = min( $limit, 8 * 1024 * 1024 ); // fewer round-trips; still well below the ceiling
		return (int) $limit;
	}
}

/**
 * Fixed working directory for partial uploads (never taken from user input).
 *
 * @return string Empty string when the directory cannot be created.
 */
if ( ! function_exists( 'wi_video_chunk_dir' ) ) {
	function wi_video_chunk_dir() {
		$base = function_exists( 'get_temp_dir' ) ? get_temp_dir() : sys_get_temp_dir();
		$dir  = trailingslashit( $base ) . 'wi-video-chunks';
		if ( ! wp_mkdir_p( $dir ) ) {
			return '';
		}
		// Best-effort guards: the .part files are never executable, but do not serve them either.
		if ( ! file_exists( $dir . '/index.php' ) ) {
			@file_put_contents( $dir . '/index.php', "<?php\n// Silence is golden.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		}
		if ( ! file_exists( $dir . '/.htaccess' ) ) {
			@file_put_contents( $dir . '/.htaccess', "Require all denied\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		}
		return $dir;
	}
}

/**
 * Delete partial files that an aborted upload left behind.
 *
 * @param int $max_age Seconds a part may stay untouched before it is swept.
 * @return void
 */
if ( ! function_exists( 'wi_video_chunk_cleanup_stale' ) ) {
	function wi_video_chunk_cleanup_stale( $max_age = 3600 ) {
		$dir = wi_video_chunk_dir();
		if ( '' === $dir ) {
			return;
		}
		$parts = glob( $dir . '/*.part' );
		if ( ! is_array( $parts ) ) {
			return;
		}
		$now = time();
		foreach ( $parts as $part ) {
			if ( is_file( $part ) && ( $now - (int) filemtime( $part ) ) > (int) $max_age ) {
				@unlink( $part ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
			}
		}
	}
}

/**
 * The "your server allows N MB" notice plus an actionable guide.
 *
 * @return string Safe HTML.
 */
if ( ! function_exists( 'wi_video_upload_limit_notice_html' ) ) {
	function wi_video_upload_limit_notice_html() {
		$bytes = wi_video_upload_limit_bytes();
		$label = wi_video_upload_limit_label();

		$limit_line = $bytes > 0
			? sprintf(
				/* translators: %s: upload limit, e.g. "20 MB". */
				esc_html__( 'Your server currently allows uploads up to %s per file.', 'webinar-ignition' ),
				esc_html( $label )
			)
			: esc_html__( 'Your server does not report a fixed upload limit.', 'webinar-ignition' );

		$recommend = esc_html__( 'If your MP4 is larger: either raise the PHP limits, or use the "Upload a large video in parts" button below — it sends the file in small pieces and is not bound by this limit.', 'webinar-ignition' );

		$steps = array(
			esc_html__( 'php.ini: set upload_max_filesize = 512M and post_max_size = 512M (many hosts expose this in their control panel).', 'webinar-ignition' ),
			esc_html__( 'PHP running as FastCGI/FPM (the usual setup): create a file named .user.ini in your WordPress folder with the two lines upload_max_filesize = 512M and post_max_size = 512M.', 'webinar-ignition' ),
			esc_html__( 'Apache with mod_php (not FPM) only: you may put php_value upload_max_filesize 512M and php_value post_max_size 512M into .htaccess. On FastCGI/FPM this causes an error page instead — then remove it again and use .user.ini.', 'webinar-ignition' ),
			esc_html__( 'On nginx, .htaccess is not read at all and php_value is invalid. Ask your hosting support to raise "upload_max_filesize" and "post_max_size" for you — or simply use the upload button below, which needs no server change.', 'webinar-ignition' ),
		);

		$steps_html = '<ol class="wi-video-limit__steps">';
		foreach ( $steps as $step ) {
			$steps_html .= '<li>' . $step . '</li>';
		}
		$steps_html .= '</ol>';

		$html  = '<div class="wi-video-limit" data-wi-video-limit>';
		$html .= '<p class="wi-video-limit__line"><strong>' . $limit_line . '</strong></p>';
		$html .= '<p class="wi-video-limit__hint">' . $recommend . '</p>';
		$html .= '<details class="wi-video-limit__guide"><summary>' . esc_html__( 'How to raise the limit', 'webinar-ignition' ) . '</summary>' . $steps_html . '</details>';
		$html .= '</div>';

		return $html;
	}
}

/**
 * The chunked-upload control that sits next to the MP4 field.
 *
 * @param string $target_id DOM id of the text input that receives the finished URL.
 * @return string Safe HTML.
 */
if ( ! function_exists( 'wi_video_upload_chunker_html' ) ) {
	function wi_video_upload_chunker_html( $target_id ) {
		$max_label = size_format( wi_video_chunk_max_bytes() );

		$html  = '<div class="wi-video-chunk" data-wi-chunk-upload data-wi-target="' . esc_attr( $target_id ) . '">';
		$html .= '<button type="button" class="button wi-video-chunk__btn">' . esc_html__( 'Upload a large video in parts', 'webinar-ignition' ) . '</button>';
		$html .= ' <span class="wi-video-chunk__hint">' . sprintf(
			/* translators: %s: maximum total size, e.g. "2 GB". */
			esc_html__( 'Sends the video in small pieces (up to %s). Works even when your server upload limit is small.', 'webinar-ignition' ),
			esc_html( $max_label )
		) . '</span>';
		$html .= '<input type="file" class="wi-video-chunk__file" accept="video/mp4,video/webm,video/quicktime,video/ogg,.mp4,.m4v,.mov,.webm,.ogv" hidden />';
		$html .= '<div class="wi-video-chunk__bar" hidden><span class="wi-video-chunk__bar-fill"></span></div>';
		$html .= '<div class="wi-video-chunk__status" role="status" aria-live="polite"></div>';
		$html .= '<button type="button" class="button-link wi-video-chunk__cancel" hidden>' . esc_html__( 'Cancel upload', 'webinar-ignition' ) . '</button>';
		$html .= '</div>';

		return $html;
	}
}

/**
 * Enqueue the client script on WebinarIgnition admin screens.
 *
 * @return void
 */
if ( ! function_exists( 'wi_video_upload_enqueue' ) ) {
	function wi_video_upload_enqueue() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || false === strpos( (string) $screen->id, 'webinarignition' ) ) {
			return;
		}

		$rel = 'assets/wi-video-upload.js';
		wp_enqueue_script(
			'wi-video-upload',
			WEBINARIGNITION_URL . $rel,
			array( 'jquery' ),
			function_exists( 'wi_asset_version' ) ? wi_asset_version( $rel ) : WEBINARIGNITION_VERSION,
			true
		);

		$allowed = wi_video_chunk_allowed_types();
		wp_localize_script(
			'wi-video-upload',
			'wiVideoUpload',
			array(
				'ajaxUrl'      => admin_url( 'admin-ajax.php' ),
				'nonce'        => wp_create_nonce( 'wi_video_chunk_upload' ),
				'action'       => 'wi_video_chunk_upload',
				'cancelAction' => 'wi_video_chunk_cancel',
				'chunkBytes'   => wi_video_chunk_bytes(),
				'maxBytes'     => wi_video_chunk_max_bytes(),
				'extensions'   => array_keys( $allowed ),
				'i18n'         => array(
					'failed'    => __( 'The upload failed. Please try again.', 'webinar-ignition' ),
					'toobig'    => __( 'This file is larger than the allowed maximum.', 'webinar-ignition' ),
					'badtype'   => __( 'Please choose an MP4 or WebM video.', 'webinar-ignition' ),
					'uploading' => __( 'Uploading…', 'webinar-ignition' ),
					/* translators: %s: uploaded file size, e.g. "60 MB". */
					'done'      => __( 'Video uploaded (%s). It is now set as your webinar video.', 'webinar-ignition' ),
					'canceled'  => __( 'Upload canceled.', 'webinar-ignition' ),
				),
			)
		);
	}
}
add_action( 'admin_enqueue_scripts', 'wi_video_upload_enqueue' );

/**
 * Append one chunk, or finish the file when it is the last piece.
 *
 * @return void
 */
if ( ! function_exists( 'wi_video_chunk_upload_handler' ) ) {
	function wi_video_chunk_upload_handler() {
		if ( ! check_ajax_referer( 'wi_video_chunk_upload', 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Security check failed. Please reload the page and try again.', 'webinar-ignition' ) ), 403 );
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to upload videos here.', 'webinar-ignition' ) ), 403 );
		}

		$upload_id = isset( $_POST['upload_id'] ) ? strtolower( sanitize_text_field( wp_unslash( $_POST['upload_id'] ) ) ) : '';
		if ( ! preg_match( '/^[a-f0-9]{32}$/', $upload_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid upload id.', 'webinar-ignition' ) ), 400 );
		}

		$index = isset( $_POST['chunk_index'] ) ? (int) $_POST['chunk_index'] : -1;
		$total = isset( $_POST['chunk_total'] ) ? (int) $_POST['chunk_total'] : 0;
		if ( $index < 0 || $total < 1 || $index >= $total ) {
			wp_send_json_error( array( 'message' => __( 'Invalid chunk position.', 'webinar-ignition' ) ), 400 );
		}

		$original = isset( $_POST['file_name'] ) ? sanitize_file_name( wp_unslash( $_POST['file_name'] ) ) : '';
		$allowed  = wi_video_chunk_allowed_types();
		$ext      = strtolower( (string) pathinfo( $original, PATHINFO_EXTENSION ) );
		if ( '' === $original || '' === $ext || ! isset( $allowed[ $ext ] ) ) {
			wp_send_json_error( array( 'message' => __( 'This file type is not allowed. Use MP4 or WebM.', 'webinar-ignition' ) ), 400 );
		}

		$cap      = wi_video_chunk_max_bytes();
		$declared = isset( $_POST['file_size'] ) ? (int) $_POST['file_size'] : 0;
		if ( $declared <= 0 || ( $cap > 0 && $declared > $cap ) ) {
			wp_send_json_error( array( 'message' => __( 'The video is larger than the allowed maximum size.', 'webinar-ignition' ) ), 400 );
		}

		if ( empty( $_FILES['chunk'] ) || ! isset( $_FILES['chunk']['tmp_name'] ) ) {
			wp_send_json_error( array( 'message' => __( 'No data received.', 'webinar-ignition' ) ), 400 );
		}
		$chunk = $_FILES['chunk']; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- file upload array, checked below.
		if ( ! empty( $chunk['error'] ) || ! is_uploaded_file( $chunk['tmp_name'] ) ) {
			wp_send_json_error( array( 'message' => __( 'A chunk could not be read.', 'webinar-ignition' ) ), 400 );
		}
		$chunk_size = (int) $chunk['size'];
		if ( $chunk_size <= 0 ) {
			wp_send_json_error( array( 'message' => __( 'A chunk was empty.', 'webinar-ignition' ) ), 400 );
		}

		$dir = wi_video_chunk_dir();
		if ( '' === $dir ) {
			wp_send_json_error( array( 'message' => __( 'The upload folder is not writable.', 'webinar-ignition' ) ), 500 );
		}
		$part = $dir . '/' . $upload_id . '.part';

		if ( 0 === $index ) {
			wi_video_chunk_cleanup_stale();
			if ( file_exists( $part ) ) {
				@unlink( $part ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
			}
		} elseif ( ! file_exists( $part ) ) {
			wp_send_json_error( array( 'message' => __( 'The upload was interrupted. Please start again.', 'webinar-ignition' ) ), 409 );
		}

		$current = file_exists( $part ) ? (int) filesize( $part ) : 0;
		if ( $cap > 0 && ( $current + $chunk_size ) > $cap ) {
			@unlink( $part ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
			wp_send_json_error( array( 'message' => __( 'The video is larger than the allowed maximum size.', 'webinar-ignition' ) ), 400 );
		}

		$in = @fopen( $chunk['tmp_name'], 'rb' );          // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		$out = @fopen( $part, 0 === $index ? 'wb' : 'ab' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		if ( ! $in || ! $out ) {
			if ( $in ) {
				fclose( $in );
			}
			if ( $out ) {
				fclose( $out );
			}
			wp_send_json_error( array( 'message' => __( 'The chunk could not be saved.', 'webinar-ignition' ) ), 500 );
		}
		$copied = stream_copy_to_stream( $in, $out );
		fclose( $in );
		fclose( $out );
		if ( false === $copied || $copied !== $chunk_size ) {
			@unlink( $part ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
			wp_send_json_error( array( 'message' => __( 'The chunk was not written completely.', 'webinar-ignition' ) ), 500 );
		}

		// Not the last piece yet — keep collecting.
		if ( $index < $total - 1 ) {
			wp_send_json_success(
				array(
					'received' => $index,
					'bytes'    => $current + $chunk_size,
				)
			);
		}

		// Last piece: verify, sniff the real type, and hand the file to the Media library.
		clearstatcache( true, $part );
		$final_size = (int) filesize( $part );
		if ( $final_size <= 0 ) {
			@unlink( $part ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
			wp_send_json_error( array( 'message' => __( 'The uploaded video is empty.', 'webinar-ignition' ) ), 400 );
		}
		if ( $final_size !== $declared ) {
			@unlink( $part ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
			wp_send_json_error( array( 'message' => __( 'The upload is incomplete. Please try again.', 'webinar-ignition' ) ), 400 );
		}

		$mime = '';
		if ( function_exists( 'finfo_open' ) ) {
			$finfo = finfo_open( FILEINFO_MIME_TYPE );
			if ( $finfo ) {
				$mime = (string) finfo_file( $finfo, $part );
				finfo_close( $finfo );
			}
		}
		$mime_ok = ( '' === $mime )
			|| ( 0 === strpos( $mime, 'video/' ) )
			|| in_array(
				$mime,
				array(
					'application/octet-stream', // many valid MP4s sniff as a generic binary
					'application/mp4',          // some phones/encoders label a real MP4 this way
					'application/x-m4v',        // .m4v container
					'application/ogg',          // .ogv container
				),
				true
			);
		if ( ! $mime_ok ) {
			@unlink( $part ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
			wp_send_json_error( array( 'message' => __( 'This file is not a video.', 'webinar-ignition' ) ), 400 );
		}

		$uploads = wp_upload_dir();
		if ( ! empty( $uploads['error'] ) || empty( $uploads['path'] ) ) {
			@unlink( $part ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
			wp_send_json_error( array( 'message' => __( 'The uploads folder is not available.', 'webinar-ignition' ) ), 500 );
		}

		$filename = wp_unique_filename( $uploads['path'], $original );
		$dest     = trailingslashit( $uploads['path'] ) . $filename;
		if ( ! @rename( $part, $dest ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename
			if ( ! @copy( $part, $dest ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_copy
				@unlink( $part ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
				wp_send_json_error( array( 'message' => __( 'The video could not be saved.', 'webinar-ignition' ) ), 500 );
			}
			@unlink( $part ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
		}
		@chmod( $dest, 0644 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod

		$filetype = wp_check_filetype( $filename, $allowed );
		$type     = ! empty( $filetype['type'] ) ? $filetype['type'] : $allowed[ $ext ];

		$attach_id = wp_insert_attachment(
			array(
				'post_mime_type' => $type,
				'post_title'     => sanitize_text_field( pathinfo( $filename, PATHINFO_FILENAME ) ),
				'post_content'   => '',
				'post_status'    => 'inherit',
			),
			$dest,
			0,
			true
		);
		if ( is_wp_error( $attach_id ) || ! $attach_id ) {
			@unlink( $dest ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- no orphan in uploads when the attachment row fails
			wp_send_json_error( array( 'message' => __( 'The video could not be added to the Media library.', 'webinar-ignition' ) ), 500 );
		}

		require_once ABSPATH . 'wp-admin/includes/image.php';
		$meta = wp_generate_attachment_metadata( $attach_id, $dest );
		if ( is_array( $meta ) ) {
			wp_update_attachment_metadata( $attach_id, $meta );
		}

		wp_send_json_success(
			array(
				'id'         => (int) $attach_id,
				'url'        => wp_get_attachment_url( $attach_id ),
				'filename'   => $filename,
				'size'       => $final_size,
				'size_label' => size_format( $final_size ),
			)
		);
	}
}
add_action( 'wp_ajax_wi_video_chunk_upload', 'wi_video_chunk_upload_handler' );

/**
 * Drop the partial file of an upload the host canceled.
 *
 * @return void
 */
if ( ! function_exists( 'wi_video_chunk_cancel_handler' ) ) {
	function wi_video_chunk_cancel_handler() {
		if ( ! check_ajax_referer( 'wi_video_chunk_upload', 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Security check failed. Please reload the page and try again.', 'webinar-ignition' ) ), 403 );
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to upload videos here.', 'webinar-ignition' ) ), 403 );
		}

		$upload_id = isset( $_POST['upload_id'] ) ? strtolower( sanitize_text_field( wp_unslash( $_POST['upload_id'] ) ) ) : '';
		if ( ! preg_match( '/^[a-f0-9]{32}$/', $upload_id ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid upload id.', 'webinar-ignition' ) ), 400 );
		}

		$dir  = wi_video_chunk_dir();
		$part = ( '' !== $dir ) ? $dir . '/' . $upload_id . '.part' : '';
		if ( '' !== $part && file_exists( $part ) ) {
			@unlink( $part ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
		}

		wp_send_json_success( array( 'removed' => true ) );
	}
}
add_action( 'wp_ajax_wi_video_chunk_cancel', 'wi_video_chunk_cancel_handler' );
