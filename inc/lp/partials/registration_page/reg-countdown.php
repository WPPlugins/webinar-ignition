<?php
/**
 * Registration page countdown block.
 *
 * Live campaigns only: an evergreen visitor has no slot before signing up,
 * so webinarignition_wi_event_countdown_anchor() returns null and nothing renders.
 *
 * @var $webinar_data
 * @var $uid
 * @var $webinarignition_shortcode_params
 */

if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly

global $webinarignition_shortcode_params;

$wi_reg_cd_anchor = function_exists( 'webinarignition_wi_event_countdown_anchor' )
	? webinarignition_wi_event_countdown_anchor( $webinar_data, null )
	: null;

if ( empty( $wi_reg_cd_anchor ) ) {
	return;
}

$wi_reg_cd_style = '';
if ( function_exists( 'wi_get_shortcode_background_color_style' ) ) {
	$wi_reg_cd_style = (string) wi_get_shortcode_background_color_style( $webinarignition_shortcode_params, $webinar_data->id );
}
if ( function_exists( 'wi_get_shortcode_contrast_color_style' ) ) {
	$wi_reg_cd_contrast = (string) wi_get_shortcode_contrast_color_style( $webinarignition_shortcode_params, $webinar_data->id );
	if ( '' !== $wi_reg_cd_contrast ) {
		$wi_reg_cd_style = '' !== $wi_reg_cd_style ? $wi_reg_cd_style . '; ' . $wi_reg_cd_contrast : $wi_reg_cd_contrast;
	}
}

echo webinarignition_render_wi_event_countdown( array( //phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	'target_unix'   => $wi_reg_cd_anchor['target'],
	'server_unix'   => $wi_reg_cd_anchor['server'],
	'surface'       => 'reg',
	'variant'       => 'panel',
	'precision'     => 'minute',
	'label'         => _x( 'Webinar starts in:', 'user_journey', 'webinar-ignition' ),
	'started_label' => _x( 'The webinar has started', 'user_journey', 'webinar-ignition' ),
	'show_elapsed'  => false,
	'extra_class'   => isset( $uid ) ? (string) $uid : '',
	'style'         => $wi_reg_cd_style,
) );
