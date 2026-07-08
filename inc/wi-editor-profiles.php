<?php
/**
 * Editor profile slugs for wiSharedEditor (P39).
 *
 * @package Webinar_Ignition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Allowed editor profile identifiers.
 *
 * @return string[]
 */
function wi_editor_profile_slugs() {
	return array(
		'plain',
		'footer',
		'mail-body',
		'mail-footer-local',
		'content',
		'cta',
		'html-fallback',
	);
}

/**
 * Sanitize profile slug.
 *
 * @param string $profile Raw profile.
 * @return string
 */
function wi_editor_sanitize_profile( $profile ) {
	$profile = sanitize_key( (string) $profile );
	if ( in_array( $profile, wi_editor_profile_slugs(), true ) ) {
		return $profile;
	}
	return 'content';
}
