<?php
/**
 * Shared event countdown element (page-agnostic).
 *
 * Pure presentation: expects every value to be resolved by the caller.
 * Never reuses the thank-you page IDs (#defaultCountdown / #wiTyCountdownPanel).
 *
 * @var int    $wi_cd_target_unix   Event start, unix UTC. No output when <= 0.
 * @var int    $wi_cd_server_unix   Server "now", unix UTC, from the same anchor.
 * @var string $wi_cd_surface       room|reg|grid|admin.
 * @var string $wi_cd_variant       inline|panel.
 * @var string $wi_cd_precision     second|minute.
 * @var string $wi_cd_label         Pre-start label, already translated. '' = none.
 * @var string $wi_cd_elapsed_label Post-start prefix, already translated.
 * @var string $wi_cd_started_label Shown after start when $wi_cd_show_elapsed is false.
 * @var bool   $wi_cd_show_elapsed  true = flip to counting up at zero.
 * @var string $wi_cd_extra_class   Optional extra class on the root.
 * @var string $wi_cd_style         Optional inline style on the root.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}

$wi_cd_target_unix = isset( $wi_cd_target_unix ) ? (int) $wi_cd_target_unix : 0;
if ( $wi_cd_target_unix <= 0 ) {
	return;
}

$wi_cd_server_unix   = isset( $wi_cd_server_unix ) ? (int) $wi_cd_server_unix : time();
$wi_cd_surface       = isset( $wi_cd_surface ) ? (string) $wi_cd_surface : 'reg';
$wi_cd_variant       = isset( $wi_cd_variant ) ? (string) $wi_cd_variant : 'inline';
$wi_cd_precision     = isset( $wi_cd_precision ) ? (string) $wi_cd_precision : 'second';
$wi_cd_label         = isset( $wi_cd_label ) ? (string) $wi_cd_label : '';
$wi_cd_elapsed_label = isset( $wi_cd_elapsed_label ) ? (string) $wi_cd_elapsed_label : '';
$wi_cd_started_label = isset( $wi_cd_started_label ) ? (string) $wi_cd_started_label : '';
$wi_cd_show_elapsed  = ! empty( $wi_cd_show_elapsed );
$wi_cd_extra_class   = isset( $wi_cd_extra_class ) ? (string) $wi_cd_extra_class : '';
$wi_cd_style         = isset( $wi_cd_style ) ? (string) $wi_cd_style : '';

// Surfaces that do not count up (registration, grid) stay silent once the event is over —
// a past card should look exactly as it did before this component.
//
// The markup is still rendered, marked pending: a page that was cached before the start and is
// served after it must be able to bring the countdown back if the webinar is moved, and that
// needs an element to bring back. The live channel removes the pending class (see
// inc/lp/js/wi-live-channel.js). Without JavaScript the class keeps it invisible, exactly like
// the old early return.
$wi_cd_pending = ( ! $wi_cd_show_elapsed && $wi_cd_target_unix <= $wi_cd_server_unix );

$wi_cd_id = function_exists( 'wp_unique_id' ) ? wp_unique_id( 'wiEventCd-' ) : 'wiEventCd-' . wp_rand( 1000, 999999 );

$wi_cd_classes = 'wi-event-countdown wi-event-countdown--' . $wi_cd_surface . ' wi-event-countdown--' . $wi_cd_variant;
if ( $wi_cd_pending ) {
	$wi_cd_classes .= ' wi-cd-pending';
}
if ( '' !== $wi_cd_extra_class ) {
	$wi_cd_classes .= ' ' . $wi_cd_extra_class;
}
?>
<div id="<?php echo esc_attr( $wi_cd_id ); ?>"
	class="<?php echo esc_attr( $wi_cd_classes ); ?>"
	data-wi-cd-target-unix="<?php echo esc_attr( (string) $wi_cd_target_unix ); ?>"
	data-wi-cd-server-unix="<?php echo esc_attr( (string) $wi_cd_server_unix ); ?>"
	data-wi-cd-precision="<?php echo esc_attr( $wi_cd_precision ); ?>"
	data-wi-cd-elapsed="<?php echo $wi_cd_show_elapsed ? '1' : '0'; ?>"
	data-wi-cd-elapsed-label="<?php echo esc_attr( $wi_cd_elapsed_label ); ?>"
	data-wi-cd-started-label="<?php echo esc_attr( $wi_cd_started_label ); ?>"
	<?php echo '' !== $wi_cd_style ? 'style="' . esc_attr( $wi_cd_style ) . '"' : ''; ?>
	aria-live="off">
	<?php if ( '' !== $wi_cd_label ) : ?>
	<span class="wi-event-countdown-label"><?php echo esc_html( $wi_cd_label ); ?></span>
	<?php endif; ?>
	<span class="wi-event-countdown-value"></span>
</div>
