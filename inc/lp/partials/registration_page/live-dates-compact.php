<?php
/**
 * Compact live dates.
 *
 * Same data as the full row (calendar icon, date, time, duration, timezone line and its
 * hidden fields, data attributes, shortcode colors) — only set tighter via the
 * `wi-live-dates-wrap--compact` modifier. One template, so both cannot drift apart again.
 *
 * @var $webinar_data
 * @var $uid
 * @var $liveEventMonth
 * @var $liveEventDateDigit
 * @var $autoDate_format
 * @var $autoTime
 * @var $is_compact
 */

 if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly

require WEBINARIGNITION_PATH . 'inc/lp/partials/registration_page/live-dates.php';
