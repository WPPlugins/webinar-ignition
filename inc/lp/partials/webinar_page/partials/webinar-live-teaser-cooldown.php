<?php
/**
 * Shown when the lead hit the daily teaser cap or is in the post-session cooldown (live / replay).
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$wi_cd_sec = 0;
$wi_teaser_quota_global = isset( $wi_teaser_quota_global ) ? (bool) $wi_teaser_quota_global : false;
if ( isset( $wi_teaser_lead_id ) && is_string( $wi_teaser_lead_id ) && function_exists( 'wi_live_watch_lead_cooldown_remaining_seconds' ) ) {
	$wi_cd_sec = (int) wi_live_watch_lead_cooldown_remaining_seconds( $wi_teaser_lead_id, $wi_teaser_quota_global );
}
$wi_cd_mins = $wi_cd_sec > 0 ? max( 1, (int) ceil( $wi_cd_sec / MINUTE_IN_SECONDS ) ) : 0;
$wi_upgrade = defined( 'WEBINARIGNITION_UPGRADE_LINK' ) ? (string) WEBINARIGNITION_UPGRADE_LINK : '';
?>
<div class="wi-live-teaser-cooldown" style="max-width:560px;margin:2em auto;padding:1.5em;border:1px solid #ddd;border-radius:8px;background:#fafafa;text-align:center;">
	<h3 style="margin-top:0;"><?php esc_html_e( 'Your preview time is up', 'webinar-ignition' ); ?></h3>
	<?php if ( $wi_cd_sec > 0 ) : ?>
		<p>
			<?php
			printf(
				/* translators: %d: approximate minutes remaining in cooldown */
				esc_html__( 'Live and replay stay off for about %d more minutes. After that you can reload this page — your daily test allowance stays used until midnight (site time).', 'webinar-ignition' ),
				(int) $wi_cd_mins
			);
			?>
		</p>
	<?php else : ?>
		<p><?php esc_html_e( 'You have used today’s test window for this plan. Come back tomorrow or upgrade for unlimited streaming.', 'webinar-ignition' ); ?></p>
	<?php endif; ?>
	<?php if ( '' !== $wi_upgrade ) : ?>
		<p><a class="wiButton wiButton-lg" href="<?php echo esc_url( $wi_upgrade ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Upgrade to Unlimited Plus', 'webinar-ignition' ); ?></a></p>
	<?php endif; ?>
</div>
