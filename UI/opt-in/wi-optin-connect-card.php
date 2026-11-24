<?php
/**
 * Verbinden-Karte im Assistenten (Tobias 2026-11-09).
 *
 * WARUM: Eine nicht verbundene Seite konnte bisher nur ueber einen Seitenwechsel verbunden
 * werden (Dashboard, Anker #opt-in-box). Der Host stand im Assistenten, der Assistent sagte
 * "verbinde die Seite" und schickte ihn weg. Diese Karte steht an derselben Stelle, an der der
 * Hinweis steht: Kopf, ein Feldpaar, ein Knopf, ein Status.
 *
 * EINE KARTE, DREI FLAECHEN (Tobias 2026-11-21): dieselbe Markup-Struktur traegt Studio,
 * Dashboard-Mini und Frontend-Mini. Kein Balken, kein eigener Pending-Zweig, keine Panel-Flaeche
 * in der Karte: `capture` und `pending` laufen durch dasselbe Formular, nur der Status kommt
 * beim zweiten Zustand aus dem Merker statt aus der Adresse.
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

// Der Aufrufer setzt den Modus: `capture` ohne angelegte Installation, `pending` mit angelegter,
// aber unbestatigter Installation. Die Zeile steht VOR dem ersten Lesen.
$wi_connect_mode = isset( $wi_connect_mode ) ? (string) $wi_connect_mode : 'capture';

// Kopf am GRUND, nicht am Zustand allein (Tobias 2026-11-21): die drei Zeilen der Karte sagen
// "deine drei freien Antworten sind aufgebraucht". Das stimmt nur, wenn der Zaehler das sagt.
// Wer sich mit freien Antworten verbindet, liest sonst einen falschen Satz. EINE Quelle, den
// Zaehler lesen auch Chat, Leiste und Menue.
$wi_connect_quota_used = true;
if ( function_exists( 'wi_ai_relay_free_turns_state' ) ) {
	$wi_connect_free_turns = wi_ai_relay_free_turns_state();
	if ( is_array( $wi_connect_free_turns ) && isset( $wi_connect_free_turns['remaining'] ) ) {
		$wi_connect_quota_used = 0 === (int) $wi_connect_free_turns['remaining'];
	}
}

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

// 21.11.2026 (Tobias): nach einer Ablehnung steht die Eingabe wieder da. Der Handler legt vor
// der Weiterleitung einen kurzlebigen Entwurf ab (10 Minuten, je Nutzer), weil die Ablehnung
// ohne den eingetippten Text zurueckspringt. Hier wird er gelesen und sofort geloescht: er gilt
// genau fuer diese eine Karte, danach wieder Profil und gemerkte Adresse. Keine Adresse in der
// URL, kein Zustand, der laenger lebt als der eine Ruecksprung.
$wi_connect_draft = function_exists( 'wi_optin_card_draft_take' )
	? wi_optin_card_draft_take()
	: array( 'first' => '', 'email' => '' );
if ( isset( $wi_connect_draft['email'] ) && is_email( (string) $wi_connect_draft['email'] ) ) {
	// Die abgelehnte Adresse ist die, von der der Host spricht: sie gehoert ins Feld, auch
	// wenn Profil oder Freemius eine andere nennen.
	$wi_connect_email       = (string) $wi_connect_draft['email'];
	$wi_connect_email_known = true;
}

// Kompakt (Tobias 2026-11-10): der Mini steht im Assistenten und im Dashboard. Kompakt heisst
// nur noch: schmalere Karte und kein Handweg am Ende. Kopf, Feld, Knopf, Status und Rechtszeile
// stehen in beiden Modi, damit der Host nicht zwei Erklaerungen fuer dieselbe Sache liest.
$wi_connect_compact = ! empty( $wi_connect_compact );

// Entscheidung B (Tobias 2026-11-21): der Haken "trotzdem fortsetzen" steht nur da, wenn die
// letzte Absendung an der Wegwerf-Liste gescheitert ist. Kein Dauerangebot: nach dem Neuladen
// mit einem anderen Status ist er weg, und ein Absenden ohne Haken bleibt blockiert.
$wi_connect_disposable = false;
if ( isset( $_GET['wi_optin_capture'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Status aus der Weiterleitung, kein Zustand.
	$wi_connect_capture_key = sanitize_key( wp_unslash( $_GET['wi_optin_capture'] ) );
	$wi_connect_disposable  = 'disposable_domain' === ( function_exists( 'wi_optin_status_normalize' ) ? wi_optin_status_normalize( $wi_connect_capture_key ) : $wi_connect_capture_key );
}

// Zaehler und Etikett aus EINER Quelle (wi_optin_resend_button_state), damit Leiste,
// Karte und Antwort ohne Seitenwechsel denselben Wortlaut tragen. Der Zaehler kommt vom Server,
// deshalb steht das Etikett auch nach einem Neuladen so da.
// 22.11.2026 (OPTIN-39, Schritt 19): die Referenz ist die gemerkte Adresse, nie das Feld. Das
// Etikett haengt am Referenzvergleich, nicht mehr am Zaehler und nicht am Modus `pending`:
// der Grundwert (first oder same) reist als Attribut mit, `new` gilt erst, wenn das Feld von
// der gemerkten Adresse abweicht.
$wi_connect_tries = function_exists( 'wi_optin_send_attempts' )
	? (int) wi_optin_send_attempts( $wi_connect_email )
	: 0;
$wi_connect_resend_labels = function_exists( 'wi_optin_resend_button_labels' )
	? wi_optin_resend_button_labels()
	: array(
		'first' => __( 'Send confirmation', 'webinar-ignition' ),
		'same'  => __( 'Resend confirmation email', 'webinar-ignition' ),
		'new'   => __( 'Send confirmation to the new address', 'webinar-ignition' ),
	);
$wi_connect_reference = function_exists( 'wi_optin_resend_reference_email' )
	? (string) wi_optin_resend_reference_email()
	: '';
$wi_connect_button_state = function_exists( 'wi_optin_resend_button_state' )
	? (string) wi_optin_resend_button_state( $wi_connect_email, $wi_connect_reference, $wi_connect_tries )
	: 'same';
$wi_connect_base_state = function_exists( 'wi_optin_resend_button_state' )
	? (string) wi_optin_resend_button_state( $wi_connect_reference, $wi_connect_reference, $wi_connect_tries )
	: 'same';
$wi_connect_button = isset( $wi_connect_resend_labels[ $wi_connect_button_state ] )
	? (string) $wi_connect_resend_labels[ $wi_connect_button_state ]
	: '';
$wi_connect_label_base = isset( $wi_connect_resend_labels[ $wi_connect_base_state ] )
	? (string) $wi_connect_resend_labels[ $wi_connect_base_state ]
	: $wi_connect_button;

// Status-Ermittlung: zuerst aus der Weiterleitung, je nach Weg unter `wi_fs_resend` (erneut
// senden) oder `wi_optin_capture` (Adresse eintragen). Ist beides leer und steht die Karte im
// Modus `pending`, kommt der Status aus dem Merker: dort wartet die Bestaetigungsmail, und die
// Karte soll das sagen, ohne dass eine Adresse in der URL steht.
$wi_connect_status_key     = '';
$wi_connect_from_resend    = false;
if ( ! empty( $_GET['wi_fs_resend'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Status aus der Weiterleitung, kein Zustand.
	$wi_connect_status_key  = sanitize_key( wp_unslash( $_GET['wi_fs_resend'] ) );
	$wi_connect_from_resend = true;
} elseif ( ! empty( $_GET['wi_optin_capture'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Status aus der Weiterleitung, kein Zustand.
	$wi_connect_status_key = sanitize_key( wp_unslash( $_GET['wi_optin_capture'] ) );
}
if ( function_exists( 'wi_optin_status_normalize' ) ) {
	$wi_connect_status_key = (string) wi_optin_status_normalize( $wi_connect_status_key );
}
if ( '' === $wi_connect_status_key && 'pending' === $wi_connect_mode ) {
	$wi_connect_status_key = function_exists( 'wi_optin_last_pending_status' )
		? (string) wi_optin_last_pending_status()
		: 'site_pending';
}

// Satz und Titel aus je EINER Quelle. Die Adresse ist immer die, an die die Mail ging: der
// Entwurf, die gemerkte Adresse, die Freemius-Adresse oder das Profil, in dieser Reihenfolge.
$wi_connect_status       = '';
$wi_connect_status_title = '';
if ( '' !== $wi_connect_status_key ) {
	// 21.11.2026: der Weg entscheidet ueber die Quelle. Ein Ergebnis aus "erneut senden" kennt
	// Namen, die das Eintragen nicht kennt (`cooldown`, `other_address`, `invalid_email`,
	// `not_pending`); sie liegen alle in wi_freemius_resend_status_text(), einer Stelle. Ohne
	// diesen Zweig stand die Karte nach einem Resend aus der Leiste stumm da (drei von drei
	// Faellen gemessen). Der Hinweis bei `cooldown` gehoert an den Knopf und wird hier zur
	// Zeile, weil die Karte keinen Knopf-Hinweis druckt.
	if ( $wi_connect_from_resend && function_exists( 'wi_freemius_resend_status_text' ) ) {
		$wi_connect_status = (string) wi_freemius_resend_status_text( $wi_connect_status_key );
		if ( '' === $wi_connect_status && function_exists( 'wi_freemius_resend_hint_text' ) ) {
			$wi_connect_status = (string) wi_freemius_resend_hint_text( $wi_connect_status_key );
		}
	} elseif ( function_exists( 'wi_optin_email_capture_status_text' ) ) {
		$wi_connect_status = (string) wi_optin_email_capture_status_text( $wi_connect_status_key, $wi_connect_tries, $wi_connect_email );
	}
	if ( function_exists( 'wi_optin_email_capture_status_title' ) ) {
		$wi_connect_status_title = (string) wi_optin_email_capture_status_title( $wi_connect_status_key );
	}
}

// Der zweite Satz der Karte, EINE Quelle fuer Server und Skript (Plan 39): dieselbe Funktion, die
// bisher die Zeile ueber der Karte lieferte. Ist sie leer oder fehlt sie, steht hier der Satz aus
// der Parallelfassung. Kein neuer Kundensatz, keine neue msgid.
$wi_connect_head = function_exists( 'wi_agent_connect_card_line' ) ? (string) wi_agent_connect_card_line() : '';
if ( '' === $wi_connect_head ) {
	$wi_connect_head = __( 'Connect this site for the assistant', 'webinar-ignition' );
}

// EIN Kopfknoten je Karte, zwei Varianten darin (Tobias 2026-11-21, Planer-Entscheidung):
//   quota    die drei Zeilen, wenn das freie Kontingent verbraucht ist,
//   fallback die eine Zeile aus wi_agent_connect_card_line().
// Sichtbarkeit und Inhalt kommen aus EINER Quelle, dem Zaehler. Der Server waehlt den Anfang,
// die Skripte ziehen nach. Traegt bei freiem Kontingent der Statussatz den Titel, bleibt der
// Knoten hidden: dann ist der Status der Kopf und es steht nie ein zweiter daneben.
$wi_connect_head_variant = $wi_connect_quota_used ? 'quota' : 'fallback';
$wi_connect_head_hidden  = ! $wi_connect_quota_used && '' !== $wi_connect_status_title;

// OPTIN-49 (Tobias 2026-11-23): nach einem Widerruf traegt der Kopf IMMER den Opt-out-Satz,
// nie den Kontingent-Kopf. Bei 3 von 3 verbrauchten Antworten behauptete der sonst eine
// gemerkte Frage ("I'll answer your saved question"), und die gibt es hier nicht. Die Eingabe
// kommt vom Aufrufer (Studio: inc/wi-agent-rest.php, Mini: inc/wi-frontend-edit-agent.php).
// Kein zweiter Markup-Pfad: derselbe Knoten, nur die Variante und die Sichtbarkeit stehen fest,
// und `data-wi-head-lock` sagt den beiden Skripten, dass der Server entschieden hat.
$wi_connect_opted_out = isset( $wi_connect_opted_out ) ? (bool) $wi_connect_opted_out : false;
if ( $wi_connect_opted_out ) {
	$wi_connect_head_variant = 'fallback';
	$wi_connect_head_hidden  = false;
}

$wi_connect_form_action  = 'wi_optin_email_capture';
$wi_connect_nonce_action = 'wi_optin_email_capture';
$wi_connect_field_name   = 'wi_optin_capture_email';

// A3 (Tobias 2026-11-23): im Widerruf traegt dieselbe Karte einen anderen Weg. Sie fragt keinen
// Namen und keine Adresse ab, sondern zwei Freigaben, und ihr Handler schreibt sie direkt
// (`wi_optin_consent_restore` in inc/wi-optin-email-capture.php). Keine zweite Karte, kein
// zweiter Markup-Pfad: ein Formular, zwei Fuellungen.
if ( $wi_connect_opted_out ) {
	$wi_connect_form_action  = 'wi_optin_consent_restore';
	$wi_connect_nonce_action = 'wi_optin_consent_restore';
}

// §5.10, Schritt 37 (Tobias 2026-11-23): die Karte zeigt nur die Haken, die der Host noch nicht
// gegeben hat. "Gegeben" heisst gespeichert und wahr, nicht der SDK-Standard (eine Stelle fragt
// das SDK, siehe inc/wi-freemius-usage-insights-permission.php). Usage bleibt immer sichtbar,
// sie ist der Grund der Karte. Ohne den Leser (aeltere Fassung, ein Ladeweg ohne die Datei)
// faellt der Waechter auf "zeigen" zurueck; dann bleibt die Anzeige wie vorher.
$wi_connect_show_newsletter = true;
$wi_connect_show_diagnostic = true;
if ( $wi_connect_opted_out && function_exists( 'wi_freemius_permission_given' ) && class_exists( 'FS_Permission_Manager' ) ) {
	$wi_connect_show_newsletter = ! wi_freemius_permission_given( FS_Permission_Manager::PERMISSION_NEWSLETTER );
	$wi_connect_show_diagnostic = ! wi_freemius_permission_given( FS_Permission_Manager::PERMISSION_DIAGNOSTIC );
}

// Plan 42g (Tobias 2026-11-17): die Flaeche reist als verstecktes Feld, nicht als Adresse. Der
// Server prueft gegen die Werte aus wi_optin_return_surface_names() und die Kennung durch absint.
// 21.11.2026 (S9): auch die Frontend-Seite setzt ihren Ruecksprung; sie ist die fuenfte Flaeche
// `frontend`, und der Server laesst sie nur auf dem eigenen Host zu.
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
} else {
	// 21.11.2026 (S9): der Mini auf einer Frontend-Seite. Der Chat laeuft dort, also kehrt der
	// Klick in der Mail auf genau diese Seite zurueck (Adresse siehe unten). Vorher blieb beides
	// leer und der Host landete im Admin.
	$wi_connect_return_surface = 'frontend';
}

// 21.11.2026 (Tobias): die genaue Adresse dieser Seite reist mit. Der Ruecksprung nach dem
// Klick in der Mail landet damit auf DERSELBEN Seite: Mini dort, wo er offen war, Studio im
// offenen Webinar oder im Create-Webinar-Schirm, und auf einer Frontend-Seite auf genau dieser
// Seite. Die Adresse wird serverseitig geprueft (gleicher Host, Pfad nicht leer), nie roh
// uebernommen.
$wi_connect_return_url = '';
if ( function_exists( 'wi_optin_return_surface_page_url' ) ) {
	$wi_connect_host = isset( $_SERVER['HTTP_HOST'] ) ? (string) wp_unslash( $_SERVER['HTTP_HOST'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nur Host, wird geprueft.
	$wi_connect_uri  = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- wird durch clean_url geprueft.
	if ( '' !== $wi_connect_host && '' !== $wi_connect_uri ) {
		// 22.11.2026 (OPTIN-42): die Seite, nicht die Editor-Canvas. Die eine Funktion fragt den
		// Editor-Kontext und nimmt bei einer Builder-Canvas den Permalink der Seite.
		$wi_connect_return_url = wi_optin_return_surface_page_url( ( is_ssl() ? 'https://' : 'http://' ) . $wi_connect_host . $wi_connect_uri );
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
// 21.11.2026 (Tobias): der eingetippte Vorname gewinnt gegen das Profil, solange der Entwurf
// aus der Ablehnung lebt. Sonst sprang die Karte auf den Profilstand zurueck und der Host
// tippte denselben Namen erneut.
if ( isset( $wi_connect_draft['first'] ) && '' !== (string) $wi_connect_draft['first'] ) {
	$wi_connect_first = (string) $wi_connect_draft['first'];
}
?>
<div class="wi-connect-card<?php echo $wi_connect_compact ? ' wi-connect-card--compact' : ''; ?>">
	<?php
	// EIN Kopfknoten je Karte, immer im Markup (Tobias 2026-11-21), zwei Varianten darin, genau
	// eine sichtbar:
	//   data-wi-head="quota"    die drei Zeilen, wenn das freie Kontingent verbraucht ist,
	//   data-wi-head="fallback" die eine Zeile aus wi_agent_connect_card_line().
	// Der Server waehlt den Anfang (Kontingent verbraucht -> quota, sonst fallback). Ist das
	// Kontingent frei und traegt der Statussatz den Titel, bleibt der ganze Knoten hidden.
	// Die Skripte (feaSyncConnectHead, wiSyncConnectHead) wechseln Variante und Sichtbarkeit
	// dieses einen Knotens nach dem Zaehler; sie decken nie ein zweites Element auf.
	?>
	<div class="wi-connect-card__intro"<?php echo $wi_connect_head_hidden ? ' hidden' : ''; ?><?php echo $wi_connect_opted_out ? ' data-wi-head-lock="1"' : ''; ?>>
		<div class="wi-connect-card__head" data-wi-head="quota"<?php echo 'quota' === $wi_connect_head_variant ? '' : ' hidden'; ?>>
			<p class="wi-connect-card__title"><strong><?php esc_html_e( 'Your three free answers are used up.', 'webinar-ignition' ); ?></strong></p>
			<p class="wi-connect-card__lead"><?php esc_html_e( 'Enter your name and email, confirm the address, and I\'ll answer your saved question.', 'webinar-ignition' ); ?></p>
			<p class="wi-connect-card__note"><?php esc_html_e( 'Freemius manages the account and licence. After you confirm, your site carries the same address as your account. Freemius does not accept throwaway addresses.', 'webinar-ignition' ); ?></p>
		</div>
		<div class="wi-connect-card__head" data-wi-head="fallback"<?php echo 'fallback' === $wi_connect_head_variant ? '' : ' hidden'; ?>>
			<p class="wi-connect-card__title"><strong><?php echo esc_html( $wi_connect_head ); ?></strong></p>
		</div>
	</div>
	<form class="wi-connect-card__form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"<?php echo $wi_connect_opted_out ? ' data-wi-consent="1"' : ''; ?>>
		<input type="hidden" name="action" value="<?php echo esc_attr( $wi_connect_form_action ); ?>" />
		<?php wp_nonce_field( $wi_connect_nonce_action ); ?>
		<?php if ( '' !== $wi_connect_return_surface ) : ?>
		<input type="hidden" name="wi_optin_return_surface" value="<?php echo esc_attr( $wi_connect_return_surface ); ?>" />
		<input type="hidden" name="wi_optin_return_webinar" value="<?php echo esc_attr( (string) $wi_connect_return_webinar ); ?>" />
		<?php endif; ?>
		<?php
		// 22.11.2026 (OPTIN-42): die Adresse geht mit, sobald sie da ist. Auf einer
		// Builder-Seite loest die Flaeche nicht auf, die Adresse schon.
		?>
		<?php if ( '' !== $wi_connect_return_url ) : ?>
		<input type="hidden" name="wi_optin_return_url" value="<?php echo esc_url( $wi_connect_return_url ); ?>" />
		<?php endif; ?>
		<?php if ( $wi_connect_opted_out ) : ?>
		<?php
		// A3 (Tobias 2026-11-23): der Rueckweg. Bis zu drei Kaestchen, gespiegelt aus dem
		// Freemius-Panel, alle leer. `site` ist Pflicht und oeffnet den Chat, `newsletter` und
		// `diagnostic` sind freiwillig und stehen nur da, wo der Host sie noch nicht gegeben hat
		// (§5.10, Schritt 37). Kein Name, keine Adresse: beides ist bestaetigt und wird hier
		// nicht erneut abgefragt. Reihenfolge von Tobias (23.11., "alle guten Dinge sind drei"):
		// Usage, Help, Diagnostic, die E-Mail-Freigabe in der Mitte.
		// Kein zusaetzlicher Absatz: der Kartenkopf darueber nennt Grund und Weg.
		// KEIN `required` (bewusst): die Pflicht prueft der Server, und er sagt den Grund in der
		// Karte (`consent_required`, ein Satz aus einer Quelle). Ein HTML-Zwang davor braechte
		// eine zweite Stimme in der Sprache des Browsers und machte den Satz unerreichbar.
		// A3b (Tobias 2026-11-23): der Pflicht-Haken traegt einen Stern, der Knopf bleibt grau,
		// bis er sitzt. Die Skripte setzen `disabled`; ohne JavaScript bleibt der Knopf offen
		// und der Server antwortet wie bisher mit demselben Satz.
		?>
		<label class="wi-connect-card__consent wi-connect-card__consent--required">
			<input type="checkbox" name="wi_optin_consent_site" value="1" data-wi-required="1" aria-required="true" />
			<span><?php esc_html_e( 'Allow usage signals from this site', 'webinar-ignition' ); ?><span class="wi-connect-card__req" aria-hidden="true">*</span></span>
		</label>
		<?php if ( $wi_connect_show_newsletter ) : ?>
		<label class="wi-connect-card__consent">
			<input type="checkbox" name="wi_optin_consent_newsletter" value="1" />
			<span><?php esc_html_e( 'Help and updates for WebinarIgnition, plus offers for stronger webinars.', 'webinar-ignition' ); ?></span>
		</label>
		<?php endif; ?>
		<?php if ( $wi_connect_show_diagnostic ) : ?>
		<?php
		// Der dritte Haken (Tobias 2026-11-23): WordPress- und PHP-Version, Website-Sprache und
		// Seitentitel, damit ein Update die Seite nicht bricht. Dieselbe Freigabe, die das
		// Freemius-Panel als "View Diagnostic Info" fuehrt (`PERMISSION_DIAGNOSTIC`), hier in
		// Host-Sprache statt im SDK-Jargon.
		?>
		<label class="wi-connect-card__consent">
			<input type="checkbox" name="wi_optin_consent_diagnostic" value="1" />
			<span><?php esc_html_e( 'WordPress and PHP versions, site language and title, so updates do not break your site.', 'webinar-ignition' ); ?></span>
		</label>
		<?php endif; ?>
		<p class="wi-connect-card__consent-hint" data-wi-req-hint hidden><?php echo esc_html( function_exists( 'wi_optin_consent_required_text' ) ? wi_optin_consent_required_text() : '' ); ?></p>
		<button type="submit" class="button button-primary"><?php esc_html_e( 'Bring the assistant back', 'webinar-ignition' ); ?></button>
		<?php else : ?>
		<?php // Die Gruppenbeschriftung ist sichtbar, die zwei Labels darunter bleiben fuer die Vorlesehilfe. ?>
		<p class="wi-connect-card__field-label"><?php esc_html_e( 'First name and email address', 'webinar-ignition' ); ?></p>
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
		<button type="submit" class="button button-primary"
			data-wi-label-first="<?php echo esc_attr( (string) $wi_connect_resend_labels['first'] ); ?>"
			data-wi-label-same="<?php echo esc_attr( (string) $wi_connect_resend_labels['same'] ); ?>"
			data-wi-label-new="<?php echo esc_attr( (string) $wi_connect_resend_labels['new'] ); ?>"
			data-wi-label-base="<?php echo esc_attr( $wi_connect_label_base ); ?>"
			data-wi-address="<?php echo esc_attr( $wi_connect_reference ); ?>"><?php echo esc_html( $wi_connect_button ); ?></button>
		<?php endif; ?>
		<?php
		// 21.11.2026 (Tobias): die Antwort steht nach dem Knopf, neutral, nie rot. Der Titel
		// kommt aus derselben Quelle wie der Satz; die Klasse `wi-connect-card__status` bleibt,
		// weil das Skript die Zeile dort sucht (assets/wi-agent-admin.js:4727) und an Ort und
		// Stelle aktualisiert. Das Formular ist ein Flex-Kasten: die Zeile nimmt eine eigene
		// Reihe ein.
		if ( '' !== $wi_connect_status ) :
			?>
		<p class="wi-connect-card__status wi-connect-card__alert" role="status">
			<?php if ( '' !== $wi_connect_status_title ) : ?>
			<span class="wi-connect-card__alert-title"><?php echo esc_html( $wi_connect_status_title ); ?></span>
			<?php endif; ?>
			<span class="wi-connect-card__alert-text"><?php echo esc_html( $wi_connect_status ); ?></span>
		</p>
		<?php endif; ?>
		<?php // Entscheidung B (Tobias 2026-11-21): der Haken steht unter dem Status, nicht neben dem Knopf. ?>
		<?php if ( ! $wi_connect_opted_out ) : ?>
		<label class="wi-connect-card__override"<?php echo $wi_connect_disposable ? '' : ' hidden'; ?>>
			<input type="checkbox" name="wi_optin_disposable_override" value="1" />
			<span><?php esc_html_e( 'Connect it anyway.', 'webinar-ignition' ); ?></span>
		</label>
		<?php endif; ?>
	</form>
	<?php
	// 20.11.2026 (Tobias), 21.11.2026 vereinfacht: die Rechtszeile steht jetzt IMMER und genau
	// einmal. Vorher trugen sie im nicht-kompakten Modus der Intro-Block und im kompakten diese
	// Zeile; mit dem einen Kopf gibt es nur noch einen Ort. Eine Quelle: die Funktion liefert
	// fertiges, escaped HTML.
	?>
	<div class="wi-connect-card__legal"><?php echo function_exists( 'wi_optin_connect_legal_line' ) ? wi_optin_connect_legal_line() : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fertiges, escaped HTML. ?></div>
	<?php if ( ! $wi_connect_compact ) : ?>
	<p class="wi-connect-card__manual">
		<a href="<?php echo esc_url( admin_url( 'admin.php?page=webinarignition-dashboard&create' ) ); ?>"><?php esc_html_e( 'Build it step by step manually', 'webinar-ignition' ); ?></a>
	</p>
	<?php endif; ?>
</div>
