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

// Zwei Lagen, eine Karte (Tobias 2026-11-11): ohne Installation heisst der Knopf "verbinden",
// mit angelegter, aber unbestatigter Installation steht die gemeinsame Opt-in-Flaeche
// (Tobias 2026-11-13, §10). Der Aufrufer setzt den Modus.
// Plan 41g (Tobias 2026-11-17): die Zeile steht VOR dem ersten Lesen. Sie stand weiter unten,
// während Zeile 49 den Modus schon las, und der Freemius-Zweig griff deshalb nie.
$wi_connect_mode = isset( $wi_connect_mode ) ? (string) $wi_connect_mode : 'capture';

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

// Entscheidung B (Tobias 2026-11-21): der Haken "trotzdem fortsetzen" steht nur da, wenn die
// letzte Absendung an der Wegwerf-Liste gescheitert ist. Kein Dauerangebot: nach dem Neuladen
// mit einem anderen Status ist er weg, und ein Absenden ohne Haken bleibt blockiert.
$wi_connect_disposable = false;
if ( isset( $_GET['wi_optin_capture'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Status aus der Weiterleitung, kein Zustand.
	$wi_connect_capture_key = sanitize_key( wp_unslash( $_GET['wi_optin_capture'] ) );
	$wi_connect_disposable  = 'disposable_domain' === ( function_exists( 'wi_optin_status_normalize' ) ? wi_optin_status_normalize( $wi_connect_capture_key ) : $wi_connect_capture_key );
}

// Zwei Lagen, eine Karte (Tobias 2026-11-11): mit angelegter, aber unbestatigter Installation
// steht die gemeinsame Opt-in-Flaeche
// (Tobias 2026-11-13, §10): Inhalt aus dem Freemius-Opt-in, "Erneut senden" ohne Neuladen,
// dieselbe Flaeche wie im Assistenten und im Dashboard-Banner.
if ( 'pending' === $wi_connect_mode ) {
	if ( ! function_exists( 'wi_optin_panel' ) ) {
		return;
	}
	// OPTIN-33, Entscheidung (Tobias 2026-11-13): hier steht KEIN Vornamenfeld. Der Name wird
	// dort gefragt, wo das Konto entsteht (Karte im Chat, grosse Karte im Dashboard), und reist
	// von Freemius ueber den Webhook nach Groundhogg (OPTIN-21). Ein Feld an dieser Stelle
	// koennte nur die Adresse aendern und die Mail erneut senden; ein Vorname von hier muesste
	// nach Freemius geschrieben werden, und dafuer gibt es keinen Weg. Ein Feld, das nichts
	// speichert, waere eine Luege. Wer hier steht, hat die Adresse schon eingetragen.
	$wi_connect_dismiss = function_exists( 'wi_optin_pending_ui_dismiss_url' ) ? wi_optin_pending_ui_dismiss_url() : '';
	echo '<div class="wi-connect-card wi-connect-card--pending">';
	echo wi_optin_panel( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fertiges, escaped HTML aus UI/opt-in/wi-optin-panel.php.
		array(
			'place'     => 'card',
			'email'     => (string) $wi_connect_email,
			'later'     => '' !== (string) $wi_connect_dismiss,
			'later_url' => (string) $wi_connect_dismiss,
			'compact'   => (bool) $wi_connect_compact,
		)
	);
	if ( ! $wi_connect_compact ) {
		echo '<p class="wi-connect-card__manual"><a href="' . esc_url( admin_url( 'admin.php?page=webinarignition-dashboard&create' ) ) . '">' . esc_html__( 'Build it step by step manually', 'webinar-ignition' ) . '</a></p>';
	}
	echo '</div>';
	return;
}
$wi_connect_form_action  = 'wi_optin_email_capture';
$wi_connect_nonce_action = 'wi_optin_email_capture';
$wi_connect_field_name   = 'wi_optin_capture_email';
$wi_connect_button       = $wi_connect_label;

// Plan 41e (Tobias 2026-11-17): nach dem ersten Absenden heisst derselbe Knopf "Resend
// confirmation email". Kein zweites Formular, kein zweiter Endpunkt: nur das Etikett wechselt,
// weil der Resend-Kern bei bekannter Konto-Adresse nichts sendet (der Absenden sendet).
// Der Zaehler kommt vom Server, deshalb steht das Etikett auch nach einem Neuladen so da.
$wi_connect_tries = function_exists( 'wi_optin_send_attempts' )
	? (int) wi_optin_send_attempts( $wi_connect_email )
	: 0;
// 20.11.2026: das Etikett kommt aus EINER Quelle (wi_optin_resend_button_labels), damit
// Leiste, Karte und Antwort ohne Seitenwechsel denselben Wortlaut tragen.
$wi_connect_resend_labels = function_exists( 'wi_optin_resend_button_labels' )
	? wi_optin_resend_button_labels()
	: array( 'same' => __( 'Resend confirmation email', 'webinar-ignition' ), 'new' => __( 'Send confirmation to the new address', 'webinar-ignition' ) );
if ( $wi_connect_tries >= 1 ) {
	$wi_connect_button = (string) $wi_connect_resend_labels['same'];
}

// Plan 42g (Tobias 2026-11-17): die Flaeche reist als verstecktes Feld, nicht als Adresse. Der
// Server prueft gegen die Werte aus wi_optin_return_surface_names() und die Kennung durch absint.
// Ausserhalb von wp-admin bleibt beides leer: die Frontend-Karte setzt keinen Ruecksprung
// (Plan 42, Grenze).
$wi_connect_return_surface = '';
$wi_connect_return_webinar = 0;
if ( is_admin() ) {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Kennung der Seite, kein Zustand.
	$wi_connect_return_webinar = isset( $_GET['wi_start'] ) ? absint( wp_unslash( $_GET['wi_start'] ) ) : 0;
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Seitenkennung, kein Zustand.
	$wi_connect_page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
	if ( function_exists( 'wi_agent_is_embed' ) && wi_agent_is_embed() ) {
		$wi_connect_return_surface = 'embed';
	} elseif ( 'webinarignition-dashboard' === $wi_connect_page ) {
		// 21.11.2026: der Mini im Dashboard ist die Flaeche, auf der der Chat lief. Er stand
		// bisher auf 'agent' und warf den Host nach dem Klick in den grossen Assistenten.
		// `id` ist auf der Uebersicht 0, im Editor die offene Kampagne; beides traegt `embed`.
		$wi_connect_return_surface = 'embed';
		if ( $wi_connect_return_webinar < 1 ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Kampagnenkennung der offenen Seite.
			$wi_connect_return_webinar = isset( $_GET['id'] ) ? absint( wp_unslash( $_GET['id'] ) ) : 0;
		}
	} elseif ( 'webinarignition_settings' === $wi_connect_page ) {
		// 20.11.2026: dieselbe Klasse eine Flaeche weiter. Der Mini laeuft auf den Einstellungen
		// (`inc/wi-frontend-edit-agent.php:371-379`), fiel hier aber auf 'agent' und schickte
		// den Host aus den Einstellungen in den Assistenten.
		$wi_connect_return_surface = 'settings';
	} elseif ( $wi_connect_return_webinar > 0 ) {
		$wi_connect_return_surface = 'webinar';
	} else {
		$wi_connect_return_surface = 'agent';
	}
}

// 21.11.2026 (Tobias): die genaue Adresse dieser Seite reist mit. Der Ruecksprung nach dem
// Klick in der Mail landet damit auf DERSELBEN Seite: Mini dort, wo er offen war, Studio im
// offenen Webinar oder im Create-Webinar-Schirm. Die Adresse wird serverseitig geprueft
// (gleicher Host, Pfad unter /wp-admin/), nie roh uebernommen.
$wi_connect_return_url = '';
if ( is_admin() && function_exists( 'wi_optin_return_surface_clean_url' ) ) {
	$wi_connect_host = isset( $_SERVER['HTTP_HOST'] ) ? (string) wp_unslash( $_SERVER['HTTP_HOST'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nur Host, wird geprueft.
	$wi_connect_uri  = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- wird durch clean_url geprueft.
	if ( '' !== $wi_connect_host && '' !== $wi_connect_uri ) {
		$wi_connect_return_url = wi_optin_return_surface_clean_url( ( is_ssl() ? 'https://' : 'http://' ) . $wi_connect_host . $wi_connect_uri );
	}
}

// OPTIN-33 (Tobias 2026-11-13): Vorname und E-Mail werden im Chat zusammen abgefragt. Der
// Vorname geht als zweites Argument an Freemius und von dort ueber den Webhook an Groundhogg
// (OPTIN-21). Steht im Profil schon ein Vorname, ist das Feld damit gefuellt.
$wi_connect_first_name = 'wi_optin_capture_first';
$wi_connect_first      = '';
$wi_connect_wp_user    = wp_get_current_user();
if ( $wi_connect_wp_user instanceof WP_User && '' !== (string) $wi_connect_wp_user->first_name ) {
	$wi_connect_first = (string) $wi_connect_wp_user->first_name;
}
?>
<div class="wi-connect-card<?php echo $wi_connect_compact ? ' wi-connect-card--compact' : ''; ?>">
	<?php if ( ! $wi_connect_compact ) : ?>
	<div class="wi-connect-card__intro">
		<?php echo $wi_connect_intro; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fertiges, escaped HTML aus wi_optin_ab_render_connect_message(). ?>
	</div>
	<?php endif; ?>
	<form class="wi-connect-card__form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="<?php echo esc_attr( $wi_connect_form_action ); ?>" />
		<?php wp_nonce_field( $wi_connect_nonce_action ); ?>
		<?php if ( '' !== $wi_connect_return_surface ) : ?>
		<input type="hidden" name="wi_optin_return_surface" value="<?php echo esc_attr( $wi_connect_return_surface ); ?>" />
		<input type="hidden" name="wi_optin_return_webinar" value="<?php echo esc_attr( (string) $wi_connect_return_webinar ); ?>" />
		<?php if ( '' !== $wi_connect_return_url ) : ?>
		<input type="hidden" name="wi_optin_return_url" value="<?php echo esc_url( $wi_connect_return_url ); ?>" />
		<?php endif; ?>
		<?php endif; ?>
		<label class="screen-reader-text" for="wi-connect-card-first"><?php esc_html_e( 'First name', 'webinar-ignition' ); ?></label>
		<input
			type="text"
			name="<?php echo esc_attr( $wi_connect_first_name ); ?>"
			id="wi-connect-card-first"
			value="<?php echo esc_attr( $wi_connect_first ); ?>"
			required
			autocomplete="given-name"
			placeholder="<?php echo esc_attr__( 'Jane', 'webinar-ignition' ); ?>"
		/>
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
		<label class="wi-connect-card__override"<?php echo $wi_connect_disposable ? '' : ' hidden'; ?>>
			<input type="checkbox" name="wi_optin_disposable_override" value="1" />
			<span><?php esc_html_e( 'Connect it anyway.', 'webinar-ignition' ); ?></span>
		</label>
	</form>
	<?php
	// 20.11.2026 (Tobias): die Rechtszeile fehlte genau dort, wo die Adresse eingetragen wird.
	// Im kompakten Modus (Assistent, Dashboard) faellt der Intro-Block weg, und mit ihm AGB und
	// Datenschutz. Hier steht sie einmal unter dem Formular. Nicht-kompakt bleibt unveraendert:
	// dort traegt der Intro-Block sie schon, eine zweite waere eine Dopplung.
	if ( $wi_connect_compact && function_exists( 'wi_optin_ab_build_legal_line' ) ) :
		?>
	<div class="wi-connect-card__legal"><?php echo wi_optin_ab_build_legal_line(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fertiges, escaped HTML aus inc/wi-optin-ab-test.php. ?></div>
	<?php endif; ?>
	<?php if ( '' !== $wi_connect_status ) : ?>
		<p class="wi-connect-card__status" role="status"><?php echo esc_html( $wi_connect_status ); ?></p>
	<?php endif; ?>
	<?php if ( $wi_connect_compact && function_exists( 'wi_optin_pending_ui_should_show_banner' ) && wi_optin_pending_ui_should_show_banner() ) : ?>
		<?php // Die Mail ist unterwegs, aber nicht angekommen: erneut senden, und zwar hier statt auf dem Dashboard. ?>
		<form class="wi-connect-card__resend" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="wi_freemius_resend_confirmation" />
			<?php wp_nonce_field( 'wi_freemius_resend_confirmation' ); ?>
			<input type="hidden" name="wi_fs_resend_email" value="<?php echo esc_attr( $wi_connect_email ); ?>" />
			<button type="submit" class="button-link"><?php echo esc_html( (string) $wi_connect_resend_labels['same'] ); ?></button>
		</form>
		<?php
		// 20.11.2026: der Hinweis ("Please wait a minute ...") steht am Knopf, nicht in der
		// Statuszeile. Dieselbe Quelle wie Panel und Leiste.
		$wi_connect_hint = function_exists( 'wi_freemius_resend_confirmation_hint' ) ? (string) wi_freemius_resend_confirmation_hint() : '';
		if ( '' !== $wi_connect_hint ) :
			?>
			<p class="wi-connect-card__hint" role="status"><?php echo esc_html( $wi_connect_hint ); ?></p>
		<?php endif; ?>
	<?php endif; ?>
	<?php if ( ! $wi_connect_compact ) : ?>
	<p class="wi-connect-card__manual">
		<a href="<?php echo esc_url( admin_url( 'admin.php?page=webinarignition-dashboard&create' ) ); ?>"><?php esc_html_e( 'Build it step by step manually', 'webinar-ignition' ); ?></a>
	</p>
	<?php endif; ?>
</div>
