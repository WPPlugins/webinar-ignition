<?php 

if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly

/**
 * @var $webinarId
 * @var $webinar_data
 * @var $data
 * @var $leadId
 * @var $instantTest
 * @var $autoDate_format
 * @var $autoTime
 * @var $liveEventMonth
 * @var $liveEventDateDigit
 */

if ( 'custom' === $webinar_data->ty_ticket_webinar_option ) {
	?><?php webinarignition_display( $webinar_data->ty_webinar_option_custom_title, _x( 'Session title', 'user_journey', 'webinar-ignition' ) ); ?><?php
} else {
	?><?php webinarignition_display( $webinar_data->webinarURLName2, _x( 'Session title', 'user_journey', 'webinar-ignition' ) ); ?><?php
}
