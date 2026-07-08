<?php
/**
 * Host detection for WI editor strategy (TinyMCE vs HTML fallback).
 *
 * @package Webinar_Ignition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Legacy: true only when filter forces HTML fallback (not default on WP.com after P39).
 */
function wi_editor_host_prefers_lite() {
	return (bool) apply_filters( 'wi_editor_host_prefers_lite', false );
}

/**
 * Enqueue HTML textarea fallback (placeholder bar only — no jSuites).
 *
 * @param array $script_deps Optional script dependencies.
 */
function wi_enqueue_rich_text_lite( $script_deps = array() ) {
	wp_enqueue_style(
		'wi-rich-text-lite',
		WEBINARIGNITION_URL . 'css/wi-rich-text-lite.css',
		array(),
		WEBINARIGNITION_VERSION
	);
	wp_enqueue_script(
		'wi-rich-text-lite',
		WEBINARIGNITION_URL . 'assets/wi-rich-text-lite.js',
		array_merge( array( 'jquery' ), $script_deps ),
		WEBINARIGNITION_VERSION,
		true
	);
}

/**
 * Shared editor + HTML fallback on dashboard/console.
 *
 * @param array $script_deps Optional script dependencies.
 */
function wi_enqueue_shared_editor( $script_deps = array() ) {
	wi_enqueue_rich_text_lite( $script_deps );
	wp_enqueue_style(
		'wi-shared-editor',
		WEBINARIGNITION_URL . 'css/wi-shared-editor.css',
		array( 'wi-rich-text-lite' ),
		WEBINARIGNITION_VERSION
	);
	wp_enqueue_script(
		'wi-shared-editor',
		WEBINARIGNITION_URL . 'assets/wi-shared-editor.js',
		array_merge( array( 'jquery', 'wi-rich-text-lite' ), $script_deps ),
		WEBINARIGNITION_VERSION,
		true
	);
}
