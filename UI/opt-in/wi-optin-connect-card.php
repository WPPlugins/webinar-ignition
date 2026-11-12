<?php
/**
 * Verbinden-Karte im Assistenten (Tobias 2026-11-09).
 *
 * WARUM: Eine nicht verbundene Seite konnte bisher nur ueber einen Seitenwechsel verbunden
 * werden (Dashboard, Anker #opt-in-box). Der Host stand im Assistenten, der Assistent sagte
 * "verbinde die Seite" und schickte ihn weg. Diese Karte steht an derselben Stelle, an der der
 * Hinweis steht: dieselbe Kopffassung wie die grosse Opt-in-Karte, ein E-Mail-Feld, ein Knopf.
 *
 * KEINE EIGENE SEITE, KEINE EIGENEN STYLES: gerendert von inc/wi-agent-rest.php in
 * #wi-agent-connect-card-slot und von assets/wi-agent-admin.js nur aufgedeckt. Die Formular-
 * Verarbeitung ist die vorhandene (admin-post.php -> wi_optin_email_capture,
 * inc/wi-optin-email-capture.php): kein zweiter Weg, keine zweite Wahrheit.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly
}

// Kopffassung: derselbe Text wie die grosse Karte, damit der Host nicht zwei verschiedene
// Erklaerungen fuer dieselbe Sache liest. Die Funktion liefert fertiges HTML (escaped).
$wi_connect_intro = function_exists( 'wi_optin_ab_render_connect_message' )
	? (string) wi_optin_ab_render_connect_message( '', 'connect' )
	: '';

// Die Adresse im Feld ist die des angemeldeten Hosts: er bestaetigt sie meist nur.
$wi_connect_email = '';
$wi_connect_user  = wp_get_current_user();
if ( $wi_connect_user instanceof WP_User && '' !== (string) $wi_connect_user->user_email ) {
	$wi_connect_email = (string) $wi_connect_user->user_email;
}

// Nach dem Eintragen ueber die Karte gilt die dort eingetragene Adresse (Tobias 2026-11-12):
// dorthin ging die Mail, die Profiladresse ist dann die falsche, und der Host sucht im
// falschen Postfach.
$wi_connect_email_known = false;
if ( function_exists( 'wi_optin_confirmation_email' ) ) {
	$wi_connect_stored = wi_optin_confirmation_email();
	if ( '' !== $wi_connect_stored ) {
		$wi_connect_email       = $wi_connect_stored;
		$wi_connect_email_known = true;
	}
}

// Steht die Installation schon, ist die Freemius-Adresse die Wahrheit: das WP-Profil kann
// noch die alte Adresse tragen, weil der Opt-in sie bewusst nicht ueberschreibt.
if ( ! $wi_connect_email_known && ! empty( $wi_connect_mode ) && 'pending' === $wi_connect_mode && function_exists( 'webinarignition_fs' ) ) {
	$wi_connect_fs = webinarignition_fs();
	if ( is_object( $wi_connect_fs ) && method_exists( $wi_connect_fs, 'get_user' ) ) {
		$wi_connect_fs_user = $wi_connect_fs->get_user();
		if ( is_object( $wi_connect_fs_user ) && ! empty( $wi_connect_fs_user->email ) ) {
			$wi_connect_email = (string) $wi_connect_fs_user->email;
		}
	}
}

// Knopf-Etikett aus der vorhandenen A/B-Quelle (dieselben Texte wie die grosse Karte). Fehlt
// sie, bleibt der schlichte Satz. Nie ein leeres Etikett.
$wi_connect_label = '';
if ( function_exists( 'wi_optin_ab_buttons' ) ) {
	$wi_connect_labels = wi_optin_ab_buttons( function_exists( 'wi_optin_ab_get_variant' ) ? wi_optin_ab_get_variant() : null );
	if ( is_array( $wi_connect_labels ) && ! empty( $wi_connect_labels['connect'] ) ) {
		$wi_connect_label = (string) $wi_connect_labels['connect'];
	}
}
if ( '' === $wi_connect_label ) {
	$wi_connect_label = __( 'Connect now', 'webinar-ignition' );
}

// Status der letzten Absendung (z. B. "Danke, bitte bestaetige die Mail"). Kommt als Text
// ohne HTML, wird hier escaped.
// Tobias 2026-11-11: das Ergebnis des erneuten Sendens steht VOR der alten Meldung aus dem
// Eintragen. Sonst blieb nach dem Klick "Danke, schau in dein Postfach" stehen, und niemand
// sah, ob die neue Mail wirklich angefordert wurde.
$wi_connect_status = function_exists( 'wi_freemius_resend_confirmation_message' )
	? (string) wi_freemius_resend_confirmation_message( $wi_connect_email )
	: '';
if ( '' === $wi_connect_status && function_exists( 'wi_optin_email_capture_message' ) ) {
	$wi_connect_status = (string) wi_optin_email_capture_message();
}
// Kompakt (Tobias 2026-11-10): im Assistenten steht der Satz schon im Hinweis darueber.
// Dann faellt die zweite Ueberschrift weg, und es bleibt: ein Feld, ein Knopf, ein Status.
$wi_connect_compact = ! empty( $wi_connect_compact );

// Zwei Lagen, eine Karte (Tobias 2026-11-11): ohne Installation heisst der Knopf "verbinden",
// mit angelegter, aber unbestatigter Installation "Bestaetigung erneut senden". Feld und
// Verarbeitung bleiben, nur das Ziel wechselt. Beides nutzt vorhandene Texte.
$wi_connect_mode = isset( $wi_connect_mode ) ? (string) $wi_connect_mode : 'capture';
if ( 'pending' === $wi_connect_mode ) {
	$wi_connect_form_action  = 'wi_freemius_resend_confirmation';
	$wi_connect_nonce_action = 'wi_freemius_resend_confirmation';
	$wi_connect_field_name   = 'wi_fs_resend_email';
	$wi_connect_button       = __( 'Resend confirmation email', 'webinar-ignition' );
	$wi_connect_intro        = '<p>'
		. sprintf(
			/* translators: %s: admin email address */
			__( 'We sent a short confirmation to <strong>%s</strong>. One click in that email connects setup tips, live help, and updates. Product activity only, never participant data.', 'webinar-ignition' ),
			esc_html( (string) $wi_connect_email )
		)
		. '</p>';
} else {
	$wi_connect_form_action  = 'wi_optin_email_capture';
	$wi_connect_nonce_action = 'wi_optin_email_capture';
	$wi_connect_field_name   = 'wi_optin_capture_email';
	$wi_connect_button       = $wi_connect_label;
}
?>
<div class="wi-connect-card<?php echo $wi_connect_compact ? ' wi-connect-card--compact' : ''; ?>">
	<?php if ( ! $wi_connect_compact || 'pending' === $wi_connect_mode ) : ?>
	<div class="wi-connect-card__intro">
		<?php echo $wi_connect_intro; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fertiges, escaped HTML aus wi_optin_ab_render_connect_message(). ?>
	</div>
	<?php endif; ?>
	<form class="wi-connect-card__form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="<?php echo esc_attr( $wi_connect_form_action ); ?>" />
		<?php wp_nonce_field( $wi_connect_nonce_action ); ?>
		<label class="screen-reader-text" for="wi-connect-card-email"><?php esc_html_e( 'Email', 'webinar-ignition' ); ?></label>
		<input
			type="email"
			name="<?php echo esc_attr( $wi_connect_field_name ); ?>"
			id="wi-connect-card-email"
			value="<?php echo esc_attr( $wi_connect_email ); ?>"
			required
			autocomplete="email"
			placeholder="<?php echo esc_attr__( 'you@company.com', 'webinar-ignition' ); ?>"
		/>
		<button type="submit" class="button button-primary"><?php echo esc_html( $wi_connect_button ); ?></button>
	</form>
	<?php if ( '' !== $wi_connect_status ) : ?>
		<p class="wi-connect-card__status" role="status"><?php echo esc_html( $wi_connect_status ); ?></p>
	<?php endif; ?>
	<?php if ( 'pending' !== $wi_connect_mode && $wi_connect_compact && function_exists( 'wi_optin_pending_ui_should_show_banner' ) && wi_optin_pending_ui_should_show_banner() ) : ?>
		<?php // Die Mail ist unterwegs, aber nicht angekommen: erneut senden, und zwar hier statt auf dem Dashboard. ?>
		<form class="wi-connect-card__resend" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="wi_freemius_resend_confirmation" />
			<?php wp_nonce_field( 'wi_freemius_resend_confirmation' ); ?>
			<input type="hidden" name="wi_fs_resend_email" value="<?php echo esc_attr( $wi_connect_email ); ?>" />
			<button type="submit" class="button-link"><?php esc_html_e( 'Resend confirmation email', 'webinar-ignition' ); ?></button>
		</form>
	<?php endif; ?>
	<?php if ( ! $wi_connect_compact ) : ?>
	<p class="wi-connect-card__manual">
		<a href="<?php echo esc_url( admin_url( 'admin.php?page=webinarignition-dashboard&create' ) ); ?>"><?php esc_html_e( 'Build it step by step manually', 'webinar-ignition' ); ?></a>
	</p>
	<?php endif; ?>
</div>
