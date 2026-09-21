<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// #D2: "What's new in <version>" banner — shown once per version per site after an update.
// Rendered only on the webinar list view (included by UI/webinars-list.php).
$wi_whats_new_ver = (string) get_option( 'wi_just_updated_to', '' );
if ( '' === $wi_whats_new_ver || ! defined( 'WEBINARIGNITION_VERSION' ) || (string) WEBINARIGNITION_VERSION !== $wi_whats_new_ver ) {
	return;
}
$wi_whats_new_seen_key = 'wi_whats_new_seen_' . sanitize_key( $wi_whats_new_ver );
if ( get_option( $wi_whats_new_seen_key, 0 ) ) {
	return;
}
$wi_whats_new_items = get_option( 'wi_whats_new_' . sanitize_key( $wi_whats_new_ver ), array() );
if ( ! is_array( $wi_whats_new_items ) || empty( $wi_whats_new_items ) ) {
	return;
}

$wi_whats_new_changelog_url = admin_url( 'admin.php?page=webinarignition_changelog' );
$wi_agent_enabled = ( ! function_exists( 'wi_agent_is_enabled' ) || wi_agent_is_enabled() );
if ( isset( $count_all ) && 0 === (int) $count_all ) {
	if ( $wi_agent_enabled ) {
		// No webinar yet — the "what's new" CTA points at the same first step as the hero.
		$wi_whats_new_cta_url = admin_url( 'admin.php?page=webinarignition_agent' );
		$wi_whats_new_cta_txt = __( 'Create your first webinar with the AI Agent', 'webinar-ignition' );
	} else {
		// AI Agent disabled on this site — never point at a dead admin page.
		$wi_whats_new_cta_url = admin_url( 'admin.php?page=webinarignition-dashboard&create' );
		$wi_whats_new_cta_txt = __( 'Create your first webinar', 'webinar-ignition' );
	}
} else {
	$wi_whats_new_cta_url = admin_url( 'admin.php?page=webinarignition-dashboard&create' );
	$wi_whats_new_cta_txt = __( 'Add a new webinar', 'webinar-ignition' );
}
$wi_whats_new_dismiss_url = wp_nonce_url(
	admin_url( 'admin-post.php?action=wi_whats_new_dismiss&ver=' . rawurlencode( $wi_whats_new_ver ) ),
	'wi_whats_new_dismiss'
);
?>
<div class="wi-whats-new" role="region" aria-label="<?php esc_attr_e( 'What is new in this WebinarIgnition update', 'webinar-ignition' ); ?>">
	<h3 class="wi-whats-new__title">
		<?php
		/* translators: %s: WebinarIgnition version number */
		echo esc_html( sprintf( __( 'What is new in WebinarIgnition %s', 'webinar-ignition' ), $wi_whats_new_ver ) );
		?>
	</h3>
	<ul class="wi-whats-new__items">
		<?php foreach ( $wi_whats_new_items as $wi_whats_new_item ) : ?>
			<li><?php echo esc_html( (string) $wi_whats_new_item ); ?></li>
		<?php endforeach; ?>
	</ul>
	<p class="wi-whats-new__actions">
		<a class="button button-secondary" href="<?php echo esc_url( $wi_whats_new_changelog_url ); ?>">
			<?php esc_html_e( 'Details in the changelog', 'webinar-ignition' ); ?>
		</a>
		<a class="button button-primary" href="<?php echo esc_url( $wi_whats_new_cta_url ); ?>">
			<?php echo esc_html( $wi_whats_new_cta_txt ); ?>
		</a>
		<a class="wi-whats-new__dismiss" href="<?php echo esc_url( $wi_whats_new_dismiss_url ); ?>">
			<?php esc_html_e( 'Got it, hide this', 'webinar-ignition' ); ?>
		</a>
	</p>
</div>
