<?php
/**
 * HCR — YouTube oEmbed aspect (width/height) for proportional video box.
 *
 * @package WebinarIgnition\HCR
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'wi_hcr_parse_youtube_video_id' ) ) {
	/**
	 * Parse a YouTube video ID from a watch/embed/short URL string.
	 *
	 * @param string $yt_url Raw URL or embed URL.
	 * @return string Non-empty ID or ''.
	 */
	function wi_hcr_parse_youtube_video_id( $yt_url ) {
		$yt_url = trim( (string) $yt_url );
		if ( '' === $yt_url ) {
			return '';
		}
		$video_id = '';
		if ( strpos( $yt_url, 'v=' ) !== false ) {
			$query = wp_parse_url( $yt_url, PHP_URL_QUERY );
			if ( is_string( $query ) && '' !== $query ) {
				parse_str( $query, $q );
				$video_id = isset( $q['v'] ) ? (string) $q['v'] : '';
			}
		} elseif ( strpos( $yt_url, 'youtu.be/' ) !== false ) {
			$path = wp_parse_url( $yt_url, PHP_URL_PATH );
			$video_id = is_string( $path ) ? basename( rtrim( $path, '/' ) ) : '';
		} elseif ( strpos( $yt_url, 'youtube.com/embed/' ) !== false ) {
			$path = wp_parse_url( $yt_url, PHP_URL_PATH );
			$video_id = is_string( $path ) ? basename( rtrim( $path, '/' ) ) : '';
		}
		// YouTube IDs are case-sensitive for the IFrame API; do not use sanitize_key() (lowercases).
		return preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $video_id );
	}
}

if ( ! function_exists( 'wi_hcr_get_youtube_oembed_aspect' ) ) {
	/**
	 * Return embed-reported width/height for a YouTube video (cached).
	 *
	 * @param string $video_id YouTube video ID.
	 * @return array{w:int,h:int} Positive dimensions; fallback 16x9.
	 */
	function wi_hcr_get_youtube_oembed_aspect( $video_id ) {
		$video_id = preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $video_id );
		$default  = array(
			'w' => 16,
			'h' => 9,
		);
		if ( '' === $video_id ) {
			return $default;
		}

		$cache_key = 'wi_hcr_yt_oembed_' . md5( $video_id );
		$cached    = get_transient( $cache_key );
		if ( is_array( $cached ) && isset( $cached['w'], $cached['h'] ) ) {
			$w = (int) $cached['w'];
			$h = (int) $cached['h'];
			if ( $w > 0 && $h > 0 ) {
				return array( 'w' => $w, 'h' => $h );
			}
		}

		$watch    = 'https://www.youtube.com/watch?v=' . rawurlencode( $video_id );
		$oembed   = 'https://www.youtube.com/oembed?format=json&url=' . rawurlencode( $watch );
		$response = wp_remote_get(
			$oembed,
			array(
				'timeout'   => 6,
				'headers'   => array( 'Accept' => 'application/json' ),
			)
		);

		if ( is_wp_error( $response ) ) {
			return $default;
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( $code < 200 || $code >= 300 ) {
			return $default;
		}

		$body = wp_remote_retrieve_body( $response );
		$data = json_decode( $body, true );
		if ( ! is_array( $data ) ) {
			return $default;
		}

		$w = isset( $data['width'] ) ? (int) $data['width'] : 0;
		$h = isset( $data['height'] ) ? (int) $data['height'] : 0;
		if ( $w < 1 || $h < 1 ) {
			return $default;
		}

		$out = array( 'w' => $w, 'h' => $h );
		set_transient( $cache_key, $out, 12 * HOUR_IN_SECONDS );

		return $out;
	}
}
