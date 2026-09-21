<?php
/**
 * Tab 2 — Meet & stream (100ms) upsell placeholder.
 *
 * Shown only in the wp.org Free build ( ! webinarignition_fs()->is__premium_only() ),
 * gated via wi_tab2_show_100ms_free_placeholder(). Explains that 100ms is a Premium
 * feature and points the user at their upgrade URL, while making clear the webinar
 * still works with YouTube / embedded video.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Upgrade URL from the licence / Freemius get_upgrade_url(), with a constant fallback.
$wi_100ms_upgrade_url = '';
if ( function_exists( 'wi_premium_live_admin_watch_upgrade_url' ) ) {
	$wi_100ms_upgrade_url = (string) wi_premium_live_admin_watch_upgrade_url();
}
if ( '' === $wi_100ms_upgrade_url && function_exists( 'webinarignition_fs' ) ) {
	$wi_100ms_fs = webinarignition_fs();
	if ( is_object( $wi_100ms_fs ) && method_exists( $wi_100ms_fs, 'get_upgrade_url' ) ) {
		$wi_100ms_upgrade_url = (string) $wi_100ms_fs->get_upgrade_url();
	}
}
if ( '' === $wi_100ms_upgrade_url && defined( 'WEBINARIGNITION_UPGRADE_LINK' ) ) {
	$wi_100ms_upgrade_url = (string) WEBINARIGNITION_UPGRADE_LINK;
}
?>
<div class="wi-100ms-placeholder">
	<p>
		<?php esc_html_e( 'Meet & stream with 100ms is available on WebinarIgnition Premium plans (Essential with daily limits, Unlimited, Plus, and Plus VIP). Upgrade to configure 100ms here. You can still run this webinar with YouTube or embedded video below.', 'webinar-ignition' ); ?>
	</p>
	<?php if ( '' !== $wi_100ms_upgrade_url ) : ?>
		<p>
			<a class="wiButton wiButton-primary" href="<?php echo esc_url( $wi_100ms_upgrade_url ); ?>" target="_blank" rel="noopener noreferrer">
				<?php esc_html_e( 'View plans & upgrade', 'webinar-ignition' ); ?>
			</a>
		</p>
	<?php endif; ?>
</div>
<?php
unset( $wi_100ms_upgrade_url, $wi_100ms_fs );
