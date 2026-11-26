<?php 

if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly

/**
 * @var $webinar_data
 * @var $assets
 * @var $paid_check
 * @var $loginUrl
 * @var $user - Who is user
 */
?>

<?php

/**
 * The Below code is fully copied from auto-register.php
 * no changes made in functionality only improve the UI of the box that took verification code from the user
 *
 * If the login attribute contains false or something else
 * I will prefer the functionality of previous developers
 */
$email = '';
$user_full_name = '';
$user_first_name = '';
$user_last_name = '';
$user_salutation = '';
$user_reason = '';
$webinar_user_email = '';
$applang = $webinar_data->webinar_lang;

// KAMPAGNEN-SPRACHE ZUERST (Tobias 2026-10-02): Diese Datei gibt gleich ihre festen Texte aus
// (Pflichtfeld-Hinweis ab ~Zeile 377, Feld-Labels, Datenschutz-Label, Fehlermeldungen). Die
// Aufrufer armen die Sprache zwar über webinarignition_get_lp_block_template(), aber dieser
// Partial kann auch direkt (Builder, Direkt-Render) erreicht werden. Der vorhandene, idempotente
// Arm setzt die Kampagnen-Sprache hier genau einmal und lädt die .mo, bevor das erste Wort
// erscheint — kein englisches Restwort. Er maßt sich nichts an: ist bereits eine
// Teilnehmer-Sprache gesetzt, bleibt sie unverändert (kein zweiter Frame, kein Überschreiben).
if ( ! empty( $webinar_data ) && class_exists( 'WebinarignitionManager' ) ) {
	WebinarignitionManager::webinarignition_arm_participant_campaign_locale( $webinar_data );
}
global $webinarignition_shortcode_params;
// intl-tel-input (frontend.js) wartet auf data-wi-country am .wi_phone_number als Fallback,
// wenn der ipinfo-Lookup scheitert. Nur gesetzt, wenn die Webinar-Sprache eindeutig ein Land
// nennt — sonst bleibt der Globus-Zustand (die UI rät nie ein Land).
$wi_phone_country = WebinarignitionManager::webinarignition_get_webinar_phone_country( $webinar_data );

$wi_admin_registration_test_prefill = is_user_logged_in()
	&& current_user_can( 'activate_plugins' )
	&& isset( $_GET['artest'] )
	&& '1' === (string) wp_unslash( $_GET['artest'] );
$wi_host_profile_registration_prefill = is_user_logged_in()
	&& function_exists( 'wi_is_host_wp_profile_cta_context' )
	&& wi_is_host_wp_profile_cta_context( $webinar_data );
// Post-payment return from the Stripe checkout: ?<paidcode>&payment=success&sremail=<email>
// (&sname=<name>&slname=<last>). The participant just paid, so name + e-mail are known and must
// be pre-filled instead of making them type everything again (#238).
// Guard is deliberately strict: paid_check='yes' alone is NOT enough — it is also the normal state
// of every FREE campaign. Only a paid Stripe campaign on the already-paid URL (paid code present,
// paid_check='yes') with a valid e-mail unlocks the prefill. A forged marker on the still-unpaid
// checkout page or on any free campaign changes nothing.
$wi_paid_payment_success_prefill = isset( $paid_check ) && 'yes' === $paid_check
	&& isset( $webinar_data->paid_status ) && 'paid' === $webinar_data->paid_status
	&& function_exists( 'webinarignition_usingStripePaymentOption' ) && webinarignition_usingStripePaymentOption( $webinar_data )
	&& isset( $_GET['payment'] ) && 'success' === sanitize_text_field( wp_unslash( $_GET['payment'] ) ) // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	&& isset( $_GET['sremail'] ) && is_email( trim( sanitize_text_field( wp_unslash( $_GET['sremail'] ) ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
$wi_registration_query_prefill_allowed = isset( $_GET['register-now'] ) || $wi_admin_registration_test_prefill || $wi_host_profile_registration_prefill || $wi_paid_payment_success_prefill;

// Only get the required values from INPUT_GET
// #PREFILL (2026-10-05, Tobias): the address is filled from `e` when the link is a prefill link
// (?register-now&e=…) — it does NOT require login=true. login=true used to be demanded here as
// well, so a prefill link arrived on the page with the name filled and the address empty. The
// address is only taken when it really is one (is_email), which is stricter than the old login
// branch; login=true keeps working exactly as before.
$wi_prefill_login_ok = isset( $_GET['login'] ) && wp_validate_boolean( wp_unslash( $_GET['login'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
// The address may also be filled WITHOUT login=true — but only on a real prefill link
// (?register-now&e=…). The other three flags (admin test, host profile, paid-success return)
// keep their old rule: they still need login=true to fill `e`, so nothing about them changes.
$wi_prefill_register_now_link = isset( $_GET['register-now'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
$wi_prefill_email_ok = $wi_registration_query_prefill_allowed && isset( $_GET['e'] ) // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    && ( $wi_prefill_login_ok || ( $wi_prefill_register_now_link && is_email( trim( sanitize_text_field( wp_unslash( $_GET['e'] ) ) ) ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
if ( $wi_prefill_email_ok ) {
    $maybe_email = trim( sanitize_text_field( wp_unslash( $_GET['e'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    if ( ! function_exists( 'wi_is_cta_placeholder_literal' ) || ! wi_is_cta_placeholder_literal( $maybe_email ) ) {
        $email = $maybe_email;
    }
}

$webinar_user_email = ( $wi_registration_query_prefill_allowed && isset( $_GET['email'] ) && ! empty( $_GET['email'] ) ) ? trim( sanitize_text_field( $_GET['email'] ) ) : '';
// #EMPTY (2026-09-30): auch hier erst der rohe Wert — `email=EMAIL` würde sonst als base64
// dekodiert und als Datenmüll ins Feld laufen. Kein Wert → Feld leer, nie das Wort.
if ( function_exists( 'wi_is_cta_placeholder_literal' ) && wi_is_cta_placeholder_literal( $webinar_user_email ) ) {
	$webinar_user_email = '';
}
$user_last_name = ( $wi_registration_query_prefill_allowed && isset( $_GET['ln'] ) && ! empty( $_GET['ln'] ) ) ? trim( sanitize_text_field( $_GET['ln'] ) ) : '';
$user_salutation = ( $wi_registration_query_prefill_allowed && isset( $_GET['sal'] ) && ! empty( $_GET['sal'] ) ) ? trim( sanitize_text_field( $_GET['sal'] ) ) : '';
$user_reason = ( $wi_registration_query_prefill_allowed && isset( $_GET['r'] ) && ! empty( $_GET['r'] ) ) ? trim( sanitize_text_field( $_GET['r'] ) ) : '';
$user_full_name = ( $wi_registration_query_prefill_allowed && isset( $_GET['first'] ) && ! empty( $_GET['first'] ) ) ? trim( sanitize_text_field( $_GET['first'] ) ) : '';
// #EMPTY (2026-09-30): erst der rohe Wert — ein unaufgelöstes `first=FULLNAME` würde sonst
// base64-dekodiert und als Datenmüll im Feld landen (Tobias: "niemals ein Platzhalter-Wort").
if ( function_exists( 'wi_is_cta_placeholder_literal' ) && wi_is_cta_placeholder_literal( $user_full_name ) ) {
	$user_full_name = '';
}
$user_full_name = is_email( $webinar_user_email ) ? $user_full_name : base64_decode( $user_full_name );
$webinar_user_email = is_email( $webinar_user_email ) ? $webinar_user_email : base64_decode( $webinar_user_email );
$wi_maybe_name = ( $wi_registration_query_prefill_allowed && isset( $_GET['n'] ) ) ? trim( sanitize_text_field( wp_unslash( (string) $_GET['n'] ) ) ) : '';
if ( '' !== $wi_maybe_name && ( ! function_exists( 'wi_is_cta_placeholder_literal' ) || ! wi_is_cta_placeholder_literal( $wi_maybe_name ) ) ) {
	$user_full_name = $wi_maybe_name;
}
if ( function_exists( 'wi_is_cta_placeholder_literal' ) ) {
	if ( wi_is_cta_placeholder_literal( $user_reason ) ) {
		$user_reason = '';
	}
	if ( wi_is_cta_placeholder_literal( $webinar_user_email ) ) {
		$webinar_user_email = '';
	}
	// #EMPTY (2026-09-30): Nachname und Anrede wurden als Einzige nicht geprüft — ein
	// `ln=LASTNAME` / `sal=SALUTATION` (die klickbare 1-Klick-Adresse aus der Konsole, die
	// erst ein fremdes Mail-Programm füllt) landete deshalb als WORT im Formular und von dort
	// in die Rechnung des Zahlungsanbieters. Gleiche Regel wie oben: kein Wert → Feld leer.
	if ( wi_is_cta_placeholder_literal( $user_last_name ) ) {
		$user_last_name = '';
	}
	if ( wi_is_cta_placeholder_literal( $user_salutation ) ) {
		$user_salutation = '';
	}
}

if ( function_exists( 'wi_lead_row_from_participant_session' ) ) {
	$wi_optin_session_lead = wi_lead_row_from_participant_session( $webinar_data );
	if ( is_object( $wi_optin_session_lead ) ) {
		// Orphan lids carry a synthetic <hash>@wi-qa.link identity for Q&A. Prefilling it here put an
		// address in the form that the form itself rejects — leave the field empty instead.
		$wi_optin_session_email = ! empty( $wi_optin_session_lead->email ) ? (string) $wi_optin_session_lead->email : '';
		if ( '' !== $wi_optin_session_email
			&& function_exists( 'wi_qa_is_synthetic_attendee_email' )
			&& wi_qa_is_synthetic_attendee_email( $wi_optin_session_email ) ) {
			$wi_optin_session_email = '';
		}
		if ( '' === $webinar_user_email && '' !== $wi_optin_session_email ) {
			$webinar_user_email = sanitize_email( $wi_optin_session_email );
			$email              = $webinar_user_email;
		}
		if ( '' === $user_full_name && ! empty( $wi_optin_session_lead->name ) ) {
			$user_full_name = sanitize_text_field( (string) $wi_optin_session_lead->name );
		}
		if ( function_exists( 'wi_cta_load_lead_regform_meta' ) ) {
			$wi_optin_session_meta = wi_cta_load_lead_regform_meta( $wi_optin_session_lead, $webinar_data );
			if ( is_array( $wi_optin_session_meta ) ) {
				if ( '' === $user_reason && function_exists( 'wi_lead_regform_field_value' ) ) {
					$user_reason = wi_lead_regform_field_value( $wi_optin_session_meta, 'optReason' );
				}
				if ( '' === $user_last_name && function_exists( 'wi_lead_regform_field_value' ) ) {
					$user_last_name = wi_lead_regform_field_value( $wi_optin_session_meta, 'optLName' );
				}
				if ( '' === $user_salutation && function_exists( 'wi_lead_regform_field_value' ) ) {
					$user_salutation = wi_lead_regform_field_value( $wi_optin_session_meta, 'optSalutation' );
				}
			}
		}
	}
}

// Post-payment prefill: the just-paid e-mail (and the name carried on the return URL) beat an
// empty form. Only fills what is still empty — an existing lead/session prefill keeps priority.
if ( $wi_paid_payment_success_prefill ) {
	if ( '' === $webinar_user_email ) {
		$webinar_user_email = trim( sanitize_text_field( wp_unslash( $_GET['sremail'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$email              = $webinar_user_email;
	}
	if ( '' === $user_full_name && isset( $_GET['sname'] ) ) {
		$user_full_name = trim( sanitize_text_field( wp_unslash( $_GET['sname'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	}
	if ( '' === $user_last_name && isset( $_GET['slname'] ) ) {
		$user_last_name = trim( sanitize_text_field( wp_unslash( $_GET['slname'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	}
}

// All values the participant filled before paying (phone, salutation, reason, custom fields and
// the GDPR/TC/ML consent) are read back from the short-lived transient written by the
// PaymentIntent call, through the random one-time token that came back on the URL. Whitelisted +
// sanitised again on read.
$wi_paid_prefill = array();
if ( $wi_paid_payment_success_prefill && function_exists( 'wi_paid_reg_prefill_key' ) && function_exists( 'wi_paid_reg_prefill_sanitize' ) && ! empty( $_GET['prefill_token'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$wi_paid_prefill_token = preg_replace( '/[^A-Za-z0-9]/', '', (string) wp_unslash( $_GET['prefill_token'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	if ( '' !== $wi_paid_prefill_token ) {
		$wi_paid_prefill = wi_paid_reg_prefill_sanitize( get_transient( wi_paid_reg_prefill_key( $wi_paid_prefill_token ) ) );
	}
}


$order_id = WebinarignitionManager::webinarignition_is_paid_webinar( $webinar_data ) && 
            WebinarignitionManager::webinarignition_get_paid_webinar_type( $webinar_data ) === 'woocommerce' && 
            WebinarignitionManager::webinarignition_url_has_valid_wc_order_id();
$disable_reg_fields = false;
if ( $order_id ) {
    $disable_reg_fields = true;
	$paid_check = true;
    $user = WebinarignitionManager::webinarignition_get_user_from_wc_order_id();
} elseif ( is_user_logged_in() && ! ( function_exists( 'wi_has_real_participant_session' ) && wi_has_real_participant_session( $webinar_data ) ) ) {
    $user = wp_get_current_user();
}


/*
 * This check is important; otherwise, due to the plugin structure, 
 * sometimes when we visit wp-admin it tries to check these functions,
 * and if they’re not found, it throws an error.
 */

$wi_shortcode_background_color = ''; // Define empty variable to prevent undefined variable errors
$wi_shortcode_contrast_color   = ''; // Define empty variable to prevent undefined variable errors

if ( function_exists( 'wi_get_shortcode_background_color_style' ) ) {
    $wi_shortcode_background_color = wi_get_shortcode_background_color_style( $webinarignition_shortcode_params, $webinar_data->id );
}

if ( function_exists( 'wi_get_shortcode_contrast_color_style' ) ) {
    $wi_shortcode_contrast_color = wi_get_shortcode_contrast_color_style( $webinarignition_shortcode_params, $webinar_data->id );
    $wi_shortcode_contrast_color_code_only = wi_get_shortcode_contrast_color_style( $webinarignition_shortcode_params, $webinar_data->id, true );
	
}



?>

<div 
	class="optinFormArea optin-form-area"  
	<?php
		// Build inline style dynamically
		$inline_style = '';

		// Hide the registration form while the visitor still has to pay — the old model showed a
		// separate Stripe form above and hid this one. Stripe now lives INSIDE this form (the
		// price + card sit under the fields), so it must stay visible and becomes the checkout.
		$wi_form_is_stripe = function_exists( 'webinarignition_usingStripePaymentOption' ) && webinarignition_usingStripePaymentOption( $webinar_data );
		if ( isset( $paid_check ) && $paid_check === 'no' && ! $wi_form_is_stripe ) {
			$inline_style .= 'display:none;';
		}

		// Append background color if available
		if ( ! empty( $wi_shortcode_background_color ) ) {
			$inline_style .= $wi_shortcode_background_color;
		}

		// Output final style attribute if style exists
		if ( ! empty( $inline_style ) ) {
			echo 'style="' . esc_attr( $inline_style ) . '"';
		}
	?>
>

<?php
/**
 * A participant link whose lead no longer exists (re-registered with the same address, campaign
 * without a thank-you page, expired test link) used to land here silently: the sign-up form again,
 * no word about why. Say it plainly instead of letting them guess.
 */
$wi_stale_link_notice = false;
$wi_link_lid          = isset( $_GET['lid'] ) ? trim( sanitize_text_field( wp_unslash( $_GET['lid'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
if ( '' !== $wi_link_lid
	&& ( isset( $_GET['confirmed'] ) || isset( $_GET['thankyou'] ) || isset( $_GET['live'] ) || isset( $_GET['webinar'] ) || isset( $_GET['wi_state'] ) ) // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	&& ( ! function_exists( 'wi_participant_lid_is_placeholder' ) || ! wi_participant_lid_is_placeholder( $wi_link_lid ) )
	&& ( function_exists( 'webinarignition_get_lead_info' ) || function_exists( 'wi_resolve_participant_lead' ) ) ) {
	// Hash-gate: a numeric ?lid is not identity — the guarded resolver answers null and the
	// stale-link notice shows instead of silently pretending the link is fine.
	$wi_link_lead = function_exists( 'wi_resolve_participant_lead' )
		? wi_resolve_participant_lead( $wi_link_lid, $webinar_data, false )
		: webinarignition_get_lead_info( $wi_link_lid, $webinar_data, false );
	if ( ! is_object( $wi_link_lead ) ) {
		$wi_stale_link_notice = true;
	}
}
if ( $wi_stale_link_notice ) :
	?>
	<div class="wi-stale-link-notice" role="status" style="margin:0 0 1rem;padding:.85rem 1rem;border-radius:.5rem;border:1px solid currentColor;font-size:.95em;line-height:1.45;opacity:.85">
		<?php echo esc_html_x( 'This link is no longer valid. Please sign up again below. It only takes a moment, and you will get a fresh link right away.', 'user_journey', 'webinar-ignition' ); ?>
	</div>
	<?php
endif;

// Evergreen post-payment: only the slot picker is left to do — name/e-mail are pre-filled and
// the remaining field rows are hidden (display:none keeps the values in the form, so they are
// still submitted). Live keeps the full form visible. Stripe-only is guaranteed by the prefill
// gate above (PayPal/Woo never match it).
$wi_post_payment_eg_hide = $wi_paid_payment_success_prefill
	&& isset( $webinar_data->webinar_date ) && webinarignition_is_auto( $webinar_data );
if ( $wi_post_payment_eg_hide && empty( $GLOBALS['wi_post_payment_eg_hide_css_printed'] ) ) {
	$GLOBALS['wi_post_payment_eg_hide_css_printed'] = true;
	echo '<style id="wi-post-payment-eg-hide">.wi-post-payment-eg .wiFormGroup,.wi-post-payment-eg .wiFormCheckbox,.wi-post-payment-eg .customFieldDiv,.wi-post-payment-eg .wi-required-text{display:none!important}</style>';
}
?>
<form class="wi-optin-form<?php echo $wi_post_payment_eg_hide ? ' wi-post-payment-eg' : ''; ?>"<?php echo ! empty( $wi_paid_prefill ) ? ' data-wi-prefill="' . esc_attr( wp_json_encode( $wi_paid_prefill ) ) . '"' : ''; ?> action="#" method="post" novalidate="novalidate"<?php echo ! empty( $webinar_data->webinar_lang ) ? ' lang="' . esc_attr( str_replace( '_', '-', (string) $webinar_data->webinar_lang ) ) . '"' : ''; ?>>
<?php
// Add hidden fields for webinar ID and type so each form can work independently
$webinar_type = ( isset( $webinar_data->webinar_date ) && webinarignition_is_auto( $webinar_data ) ) ? 'evergreen' : 'live';

// Get the thank you page URL via canonical builder (engine-aware, never Reg SC page).
if ( function_exists( 'wi_url_thankyou_base_for_auto_register' ) ) {
	$thankYouPageUrl = wi_url_thankyou_base_for_auto_register( $webinar_data );
} else {
	$thankYouPageUrl = class_exists( 'WebinarignitionManager' )
		? WebinarignitionManager::webinarignition_get_permalink( $webinar_data, 'thank_you' )
		: '';
	if ( '' === (string) $thankYouPageUrl ) {
		$thankYouPageUrl = $webinar_data->webinar_permalink;
	}
	$thankYouPageUrl = ( ( strpos( $thankYouPageUrl, '?' ) !== false ) ? "$thankYouPageUrl&" : "$thankYouPageUrl?" );
	$thankYouPageUrl = $thankYouPageUrl . 'confirmed';
}

$useCustomThankYouUrl = false;
if ( isset( $webinar_data->custom_ty_url_state ) && $webinar_data->custom_ty_url_state === 'show' && ! empty( $webinar_data->custom_ty_url ) ) {
	$useCustomThankYouUrl = true;
	$thankYouPageUrl      = $webinar_data->custom_ty_url;
}
$wi_eg_redirect = array(
	'join_url'        => '',
	'slot_unix'       => 0,
	'redirect_target' => '',
);
if ( 'evergreen' === $webinar_type && function_exists( 'wi_resolve_evergreen_redirect' ) ) {
	$wi_eg_redirect = wi_resolve_evergreen_redirect( $webinar_data );
}
// Live campaigns need the room base too: without it buildLiveJoinUrl() falls back to whichever
// campaign the page localized, and a registrant lands in a foreign webinar (238 → 174 on staging).
if ( '' === (string) $wi_eg_redirect['join_url'] && function_exists( 'wi_resolve_webinar_room_base_url' ) ) {
	$wi_eg_redirect['join_url'] = esc_url_raw( wi_resolve_webinar_room_base_url( $webinar_data ) );
}
?>
<input type="hidden" name="wi_webinar_id" id="wi_webinar_id" value="<?php echo esc_attr( $webinar_data->id ); ?>" />
<input type="hidden" name="wi_webinar_type" id="wi_webinar_type" value="<?php echo esc_attr( $webinar_type ); ?>" />
<input type="hidden" name="wi_webinar_ty_url" id="wi_webinar_ty_url" value="<?php echo esc_url_raw( $thankYouPageUrl ); ?>" />
<input type="hidden" name="wi_webinar_join_url" id="wi_webinar_join_url" value="<?php echo esc_url_raw( $wi_eg_redirect['join_url'] ); ?>" />
<input type="hidden" name="wi_webinar_redirect_target" id="wi_webinar_redirect_target" value="<?php echo esc_attr( $wi_eg_redirect['redirect_target'] ); ?>" />
<input type="hidden" name="wi_webinar_slot_unix" id="wi_webinar_slot_unix" value="<?php echo esc_attr( (string) (int) $wi_eg_redirect['slot_unix'] ); ?>" />
<?php
if ( ! empty( $user ) ) {
    $user_full_name  = $user->display_name;
    $user_first_name = $user->first_name;
    $user_last_name  = $user->last_name;
    if ( empty( $webinar_user_email ) ) {
        $webinar_user_email = $user->user_email;
    }
}
$user_first_name = $user_first_name != '' ? $user_first_name : $user_full_name;


// Admin-only AR tests need unique sample data; normal admin previews should match visitors.
if( $wi_admin_registration_test_prefill ) {
			

	// Manually format date and time
	$todays_date = wp_date( 'mdY', time() ); // Format: mmddyyyy
	$todays_time = current_time('Hi');  // Format: 24-hour time without colon (e.g., 0000)

	$wi_test_email_domain = 'gmail.com';
	$wi_admin_email = get_option( 'admin_email' );
	if ( is_email( $wi_admin_email ) ) {
		$wi_admin_email_parts = explode( '@', $wi_admin_email );
		$wi_admin_email_domain = strtolower( (string) end( $wi_admin_email_parts ) );
		if ( '' !== $wi_admin_email_domain && false === strpos( $wi_admin_email_domain, 'example.' ) && ( ! function_exists( 'checkdnsrr' ) || checkdnsrr( $wi_admin_email_domain, 'MX' ) ) ) {
			$wi_test_email_domain = $wi_admin_email_domain;
		}
	}

	// Create a unique AR-test identity without using the staging site's no-MX domain.
	$webinar_user_email = "{$todays_time}-{$todays_date}@{$wi_test_email_domain}";
	$user_first_name = "{$todays_time}-{$todays_date}";
	$user_full_name = "{$todays_time}-{$todays_date}";
} else {
	$wi_new_regisration_tab = 'webhook_data_registration_url';
}

$WPreadOnlyMethod = 'wp_readonly';
if ( ! function_exists( $WPreadOnlyMethod ) ) {
    $WPreadOnlyMethod = 'readonly';
}
if ( $wi_registration_query_prefill_allowed && isset( $_GET['n'] ) && ! empty( $_GET['n'] ) ) {
    $user_full_name = trim( sanitize_text_field( $_GET['n'] ) );
} elseif ( $wi_registration_query_prefill_allowed && isset( $_GET['first'] ) && ! empty( $_GET['first'] ) ) {
    $user_full_name = trim( sanitize_text_field( $_GET['first'] ) );
}
// #EMPTY (2026-09-30): dieselbe Zuweisung gibt es oben schon (Zeile ~79) — dort wird der
// Token geprüft, hier wurde er es nicht, und `n=FIRSTNAME` / `first=FULLNAME` überschrieb den
// geprüften Wert wieder mit dem WORT. Gleiche Regel: kein Wert → Feld leer.
if ( function_exists( 'wi_is_cta_placeholder_literal' ) && wi_is_cta_placeholder_literal( $user_full_name ) ) {
    $user_full_name = '';
}
?>
<p
	class="wi-required-text"
	<?php
		// Apply inline contrast color if available
		if ( ! empty( $wi_shortcode_contrast_color ) ) {
			echo 'style="' . esc_attr( $wi_shortcode_contrast_color ) . '"';
		}
	?>
><?php
	// KAMPAGNEN-OVERRIDE (Tobias 2026-10-03): diese Formularzeile wird als EINZIGE der
	// Standard-Labels direkt hier gerendert (nicht in den Seitenspeicher geschrieben, also
	// greift der the_content-Ersatz nicht). Deshalb laeuft sie ueber dieselbe Quelle wie die
	// uebrigen Labels: ein pro Kampagne gesetzter Wert schlaegt die Uebersetzung; ohne Override
	// bleibt die Uebersetzung unveraendert.
	if ( function_exists( 'wi_get_participant_default_label' ) ) {
		echo esc_html( wi_get_participant_default_label( 'required_fields', isset( $webinar_data->id ) ? (int) $webinar_data->id : 0 ) );
	} else {
		esc_html_e( 'Please fill the required fields *', 'webinar-ignition' );
	}
	?></p>


<?php
$webinar_user_email = ( $wi_registration_query_prefill_allowed && isset( $_GET['e'] ) && ! empty( $_GET['e'] ) ) ? trim( sanitize_text_field( $_GET['e'] ) ) : $webinar_user_email;
// #EMPTY (2026-09-30, Tobias): "Fehlt ein Wert, bleibt das Feld LEER — niemals ein
// Platzhalter-Wort oder ein Rest ({EMAIL}, EMAIL, TITLE, 0)." Hier wurde `e` bis heute OHNE
// Prüfung übernommen: der 1-Klick-Link aus der Konsole (`&e=EMAIL`, damit ein fremdes
// Mail-Programm ihn füllt) setzte bei einem Teilnehmer, der ihn vorher öffnete, das WORT
// "EMAIL" in das E-Mail-Feld — und von dort in die Rechnung des Zahlungsanbieters.
// Vorher/Nachher auf Staging gemessen: ?register-now&e=EMAIL → Feld "EMAIL" (vorher) / leer (jetzt).
if ( function_exists( 'wi_is_cta_placeholder_literal' ) && wi_is_cta_placeholder_literal( $webinar_user_email ) ) {
	$webinar_user_email = '';
}
if ( ! empty( $webinar_data->ar_fields_order ) && is_array( $webinar_data->ar_fields_order ) ) {
    $alreadyAddedFields = array();
    $wi_showingGDPRHeading = false;
	$webinarignition_enable_honeypot_field        = absint(get_option('webinarignition_enable_honeypot_field', 1));
	$webinarignition_enable_honeypot_field        = $webinarignition_enable_honeypot_field == 1 ? true : false;
	if ( $webinarignition_enable_honeypot_field ) {
		?>
		<span style="display:none;">
			<input type="text" id="full_name_pot" class="full_name_pot" name="full_name" value="" autocomplete="off" >
		</span>
		<?php
	}
	if ( function_exists( 'wi_turnstile_render_widget' ) ) {
		wi_turnstile_render_widget();
	}

	if(class_exists('NextendSocialLogin')) {
		$webinarignition_registration_shortcode		  	= get_option( 'webinarignition_registration_shortcode', '[nextend_social_login]' );
	}else{
		$webinarignition_registration_shortcode		  	= get_option( 'webinarignition_registration_shortcode', '' );
	}
	if(isset($webinarignition_registration_shortcode) || $webinarignition_registration_shortcode != '') {
		$social_login = do_shortcode( $webinarignition_registration_shortcode );
		echo wp_kses_post($social_login);
	}

	// $rowOpen = true; // tracks if we're inside a row multi col
?>
<?php
// <div class="wi-reg-row wi-flex wi-gap-4 wi-mb-3">
?>
<?php
	// When Privacy Policy visibility is not "never", ensure the PP field is rendered even if the host
	// did not add it in the form builder (gdpr_field_visibility / EU visibility only apply to this field).
	$wi_ar_fields_order = is_array( $webinar_data->ar_fields_order ) ? $webinar_data->ar_fields_order : array();
	$wi_gdpr_vis_order = isset( $webinar_data->gdpr_field_visibility ) ? sanitize_key( (string) $webinar_data->gdpr_field_visibility ) : 'eu_only';
	if ( ! in_array( $wi_gdpr_vis_order, array( 'always', 'eu_only', 'never' ), true ) ) {
		$wi_gdpr_vis_order = 'eu_only';
	}
	if ( 'never' !== $wi_gdpr_vis_order && ! in_array( 'ar_privacy_policy', $wi_ar_fields_order, true ) ) {
		$wi_ar_fields_order[] = 'ar_privacy_policy';
	}
    foreach ( $wi_ar_fields_order as $_field ) {
        if ( in_array( $_field, $alreadyAddedFields ) ) {
            continue;
        }
        $alreadyAddedFields[] = $_field;
		




		// new added code for multicolumn
		
		// 💡 Check if this field should start a new row
		// $isNewRow = isset($webinar_data->ar_new_row_fields) 
		// 			&& is_array($webinar_data->ar_new_row_fields)
		// 			&& in_array($_field, $webinar_data->ar_new_row_fields, true);

		// If we need a new row, close the previous one (if open)
		// if ($isNewRow) {
		// 	if ($rowOpen) {
		// 		echo '</div>'; // close previous row
		// 		$rowOpen = false;
		// 	}
		// 	echo '<div class="wi-reg-row wi-flex wi-gap-4 wi-mb-3">'; // open new row
		// 	$rowOpen = true;
		// }
	// 
		


        switch ( $_field ) {
            case 'ar_name':
                $required = ( isset( $webinar_data->ar_required_fields ) && is_array( $webinar_data->ar_required_fields ) && in_array( 'ar_name', $webinar_data->ar_required_fields ) ) ? true : false;

                if ( ! in_array( 'ar_lname', $webinar_data->ar_fields_order ) && false ) {
                    ?>
                    <div class="wiFormGroup wiFormGroup-lg">
						<label class="wi-label" for="optName">
							<?php esc_html_e( 'Full Name', 'webinar-ignition' ); ?>
							<?php if ( $required ) : ?>
								<span aria-hidden="true">*</span>
							<?php endif; ?>
						</label>
						
						<input 
							type="text" 
							class="wi-mb-2 wi_optin_name_a radius fieldRadius wiRegForm wiFormControl <?php echo $required ? ' required' : ''; ?>" 
							id="optName"
							name="optName"
							aria-label="<?php esc_attr_e( 'Full Name', 'webinar-ignition' ); ?>"
							placeholder="<?php
								webinarignition_display( function_exists( 'wi_participant_field_text' ) ? wi_participant_field_text( 'name', isset( $webinar_data->lp_optin_name ) ? $webinar_data->lp_optin_name : '', $webinar_data ) : $webinar_data->lp_optin_name, _x( 'Your name', 'user_journey', 'webinar-ignition' ) );
								echo $required ? '*' : '';
							?>"
							value="<?php echo esc_html( $user_full_name ); ?>" 
							autocomplete="off"
							<?php if ( $required ) : ?>
								required aria-required="true" 
							<?php endif; ?>
							
						>
						
						<span id="fullNameError" class="wi-error-message" aria-live="assertive" role="alert">
							<?php esc_html_e( 'Full name required', 'webinar-ignition' ); ?>
						</span>
					</div>

                    <?php
                } else {
                    ?>
                    <div class="wiFormGroup wiFormGroup-lg">
					<label
						class="wi-label"
						for="optName"
						<?php
							// Apply inline contrast color if available
							if ( ! empty( $wi_shortcode_contrast_color ) ) {
								echo 'style="' . esc_attr( $wi_shortcode_contrast_color ) . '"';
							}
						?>
					><?php esc_html_e( 'First Name', 'webinar-ignition' ); ?><?php if ( $required ) : ?><span aria-hidden="true">*</span><?php endif; ?></label>
						<input 
							type="text" 
							class="radius testclass fieldRadius wiRegForm optNamer wiFormControl <?php echo $required ? 'required' : ''; ?>" 
							id="optName" 
							name="optName" 
							aria-label="<?php esc_attr_e( 'First Name', 'webinar-ignition' ); ?>"
							placeholder="<?php
								webinarignition_display( function_exists( 'wi_participant_field_text' ) ? wi_participant_field_text( 'name', isset( $webinar_data->lp_optin_name ) ? $webinar_data->lp_optin_name : '', $webinar_data ) : $webinar_data->lp_optin_name, _x( 'Your first name', 'user_journey', 'webinar-ignition' ) );
							?>"
							value="<?php echo esc_html( $user_first_name ); ?>" 
							autocomplete="off"
							<?php if ( $required ) : ?>
								required aria-required="true"
							<?php endif; ?>
						
						>
						<span id="firstNameError" class="wi-error-message" role="alert" aria-live="assertive" style="display:none;">
							<?php esc_html_e( 'First name required', 'webinar-ignition' ); ?>
						</span>
					</div>
                    <?php
                }
                break;
				case 'ar_lname':
					$required = ( isset( $webinar_data->ar_required_fields ) && is_array( $webinar_data->ar_required_fields ) && in_array( 'ar_lname', $webinar_data->ar_required_fields, true ) ) ? true : false;
					?>
					<div class="wiFormGroup wiFormGroup-lg">
						<label 
								class="wi-label" 
								for="optLName"
								<?php 
									// Apply inline contrast color if available
									if ( ! empty( $wi_shortcode_contrast_color ) ) {
										echo 'style="' . esc_attr( $wi_shortcode_contrast_color ) . '"';
									}
								?>
							>
								<?php 
									echo esc_html(
										WebinarignitionManager::webinarignition_ar_field_translated_name(
											'optLName',
											esc_html( $applang )
										)
									);
								?>

								<?php if ( $required ) : ?>
									<span aria-hidden="true">*</span>
								<?php endif; ?>
							</label>


						<input 
							type="text" 
							<?php $WPreadOnlyMethod( $disable_reg_fields, true, true ); ?> 
							class="radius fieldRadius wiRegForm optNamer wiFormControl <?php echo $required ? 'required' : ''; ?>" 
							id="optLName"
							name="optLName"
							aria-label="<?php echo esc_attr( WebinarignitionManager::webinarignition_ar_field_translated_name( 'optLName', $applang ) ); ?>"
							placeholder="<?php
								webinarignition_display( $webinar_data->lp_optin_lname, WebinarignitionManager::webinarignition_ar_field_translated_name('optLName', $applang) );
							?>"
							value="<?php echo esc_html( $user_last_name ); ?>" 
							autocomplete="family-name"
							<?php if ( $required ) : ?>
								required aria-required="true" 
							<?php endif; ?>
							
						>

						<span id="lastNameError" class="wi-error-message" role="alert" aria-live="assertive" style="display:none;">
							<?php esc_html_e( 'Last name required', 'webinar-ignition' ); ?>
						</span>
					</div>
					<?php
					break;

			case 'ar_salutation':
				$required = ( isset( $webinar_data->ar_required_fields ) && is_array( $webinar_data->ar_required_fields ) && in_array( 'ar_salutation', $webinar_data->ar_required_fields, true ) ) ? true : false;
				?>
				<div class="wiFormGroup wiFormGroup-lg">
					<label 
						class="wi-label" 
						for="optSalutation"
						<?php 
							if ( ! empty( $wi_shortcode_contrast_color ) ) {
								echo 'style="' . esc_attr( $wi_shortcode_contrast_color ) . '"';
							}
						?>
					>
						<?php // webinarignition_display( $webinar_data->lp_optin_salutation, 'Salutation'); ?>
						<?php // Stufe 5 (26.11.2026): Feld optSalutation ist die Anrede (Herr/Frau, autocomplete
						// honorific-prefix), kein Titel. Vorher stand hier 'Title' wie bei der Webinar-
						// Ueberschrift; eine Uebersetzung konnte nur eine der beiden Stellen treffen.
						// Eigener msgid, damit kein Katalog zwei Bedeutungen auf eine Zeile legt. ?>
						<?php esc_html_e( 'Salutation', 'webinar-ignition' ); ?>
						<?php if ( $required ) : ?>
							<span aria-hidden="true">*</span>
						<?php endif; ?>
					</label>


					<input 
						type="text" 
						<?php $WPreadOnlyMethod( $disable_reg_fields, true, true ); ?> 
						class="radius fieldRadius wiRegForm wiFormControl <?php echo $required ? 'required' : ''; ?>" 
						id="optSalutation"
						name="optSalutation"
						aria-label="<?php esc_attr_e( 'Salutation', 'webinar-ignition' ); ?>"
						placeholder="<?php
							webinarignition_display( $webinar_data->lp_optin_salutation, 'Salutation');
							
						?>"
						value="<?php echo esc_html( $user_salutation ?? '' ); ?>" 
						autocomplete="honorific-prefix"
						<?php if ( $required ) : ?>
							required aria-required="true"
						<?php endif; ?>
						
					>

					<span id="salutationError" class="wi-error-message" role="alert" aria-live="assertive" style="display:none;">
						<?php esc_html_e( 'Salutation required', 'webinar-ignition' ); ?>
					</span>
				</div>

				<?php
				break;
			case 'ar_reason':
				$required = ( isset( $webinar_data->ar_required_fields ) && is_array( $webinar_data->ar_required_fields ) && in_array( 'ar_reason', $webinar_data->ar_required_fields, true ) ) ? true : false;
				?>
				<div class="wiFormGroup wiFormGroup-lg">
					<label 
						class="wi-label" 
						for="optReason"
						<?php 
							if ( ! empty( $wi_shortcode_contrast_color ) ) {
								echo 'style="' . esc_attr( $wi_shortcode_contrast_color ) . '"';
							}
						?>
					>
						<?php // webinarignition_display( $webinar_data->lp_optin_reason, 'Reason'); ?>
						<?php esc_html_e( 'Participation Reason', 'webinar-ignition' ); ?>
						<?php if ( $required ) : ?>
							<span aria-hidden="true">*</span>
						<?php endif; ?>
					</label>


					<input 
						type="text" 
						<?php $WPreadOnlyMethod( $disable_reg_fields, true, true ); ?> 
						class="radius fieldRadius wiRegForm wiFormControl <?php echo $required ? 'required' : ''; ?>" 
						id="optReason"
						name="optReason"
						aria-label="<?php esc_attr_e( 'Participation Reason', 'webinar-ignition' ); ?>"
						placeholder="<?php
							webinarignition_display( $webinar_data->lp_optin_reason, 'Reason');
							
						?>"
						value="<?php echo esc_html( $user_reason ?? '' ); ?>" 
						autocomplete="honorific-prefix"
						<?php if ( $required ) : ?>
							required aria-required="true"
						<?php endif; ?>
						
					>

					<span id="reasonError" class="wi-error-message" role="alert" aria-live="assertive" style="display:none;">
						<?php esc_html_e( 'Reason required', 'webinar-ignition' ); ?>
					</span>
				</div>

				<?php
				break;
            case 'ar_email':
                // Checking if the current shortcode is autofill registration block.
                // Checking if the email is readonly.
                global $webinarignition_shortcode_params;

                /**
                 * The email readonly should check from url instead of from webinar data.
                 */
                $readonly_email = ( isset( $_GET['readonly'] ) && ! empty( $_GET['readonly'] ) ) ? 
				filter_var( trim( sanitize_text_field( $_GET['readonly'] ) ), 
				FILTER_VALIDATE_BOOLEAN ) : 
				false;

                // URL parameter ko check karen
				$readonly_email = false; // Default value
				if ( isset( $_GET['readonly'] ) && ! empty( $_GET['readonly'] ) ) {
					$readonly_email = filter_var( trim( sanitize_text_field( $_GET['readonly'] ) ), FILTER_VALIDATE_BOOLEAN );
					
				} elseif ( ! empty( $webinarignition_shortcode_params[ $webinar_data->id ] ) && 
						! empty( $webinarignition_shortcode_params[ $webinar_data->id ]['block'] ) && 
						isset( $webinarignition_shortcode_params[ $webinar_data->id ]['readonly'] ) ) {
					// Agar URL me value nahi hai, to shortcode ki value use karen
					$readonly_email = wp_validate_boolean( $webinarignition_shortcode_params[ $webinar_data->id ]['readonly'] );
				}
				
                ?>
                <div class="wiFormGroup wiFormGroup-lg">
					<label
						class="wi-label"
						for="optEmail"
						<?php
							// Apply inline contrast color if available
							if ( ! empty( $wi_shortcode_contrast_color ) ) {
								echo 'style="' . esc_attr( $wi_shortcode_contrast_color ) . '"';
							}
						?>
					><?php
						echo esc_html(
							WebinarignitionManager::webinarignition_ar_field_translated_name(
								'optEmail',
								esc_html( $applang )
							)
						);
						?><span aria-hidden="true">*</span></label>


					<input 
						type="email" 
						class="radius fieldRadius wiRegForm wiFormControl" 
						id="optEmail"
						name="optEmail"
						aria-label="<?php echo esc_attr( WebinarignitionManager::webinarignition_ar_field_translated_name( 'optEmail', $applang ) ); ?>"
						placeholder="<?php
							webinarignition_display(
								function_exists( 'wi_participant_field_text' )
									? wi_participant_field_text( 'email', isset( $webinar_data->lp_optin_email ) ? $webinar_data->lp_optin_email : '', $webinar_data )
									: $webinar_data->lp_optin_email,
								WebinarignitionManager::webinarignition_ar_field_translated_name('optEmail', $applang)
							);
						?>"
						value="<?php echo esc_html( $webinar_user_email ); ?>" 
						autocomplete="email"
						required aria-required="true"
						
						<?php echo $readonly_email || $disable_reg_fields ? 'readonly' : ''; ?>
					>

					<span id="wiEmailError" class="wi-error-message" role="alert" aria-live="assertive" style="display:none;">
						<?php esc_html_e('Email required', 'webinar-ignition'); ?>
					</span>
				</div>


                <?php
                break;
            case 'ar_phone':
                ?>
                <div class="wiFormGroup wiFormGroup-lg">
					<label 
						class="wi-label" 
						for="optPhone"
						<?php 
							if ( ! empty( $wi_shortcode_contrast_color ) ) {
								echo 'style="' . esc_attr( $wi_shortcode_contrast_color ) . '"';
							}
						?>
					>
						<?php esc_html_e( 'Phone', 'webinar-ignition' ); ?>

						<?php
						//  webinarignition_display( 
						// 	$webinar_data->lp_optin_phone, 
						// 	WebinarignitionManager::webinarignition_ar_field_translated_name('optPhone', $applang) 
						// );
						?>

						<?php if ( isset( $webinar_data->ar_required_fields ) && is_array( $webinar_data->ar_required_fields ) && in_array( 'ar_phone', $webinar_data->ar_required_fields, true ) ) : ?>
							<span aria-hidden="true">*</span>
						<?php endif; ?>
					</label>


					<input 
						type="tel" 
						class="radius fieldRadius wiRegForm wi_phone_number wiFormControl <?php echo ( isset( $webinar_data->ar_required_fields ) && is_array( $webinar_data->ar_required_fields ) && in_array( 'ar_phone', $webinar_data->ar_required_fields, true ) ) ? ' required' : ''; ?>" 
						id="optPhone"
						name="optPhone"
						aria-label="<?php esc_attr_e( 'Phone', 'webinar-ignition' ); ?>"
						<?php echo '' !== $wi_phone_country ? ' data-wi-country="' . esc_attr( $wi_phone_country ) . '"' : ''; ?>
						placeholder="<?php
							webinarignition_display( 
								$webinar_data->lp_optin_phone, 
								WebinarignitionManager::webinarignition_ar_field_translated_name('optPhone', $applang) 
							);
							// echo ( isset( $webinar_data->ar_required_fields ) && is_array( $webinar_data->ar_required_fields ) && in_array( 'ar_phone', $webinar_data->ar_required_fields, true ) ) ? '*' : '';
						?>"
						value="<?php echo esc_html( $user_phone ?? '' ); ?>"
						autocomplete="tel"
						<?php if ( isset( $webinar_data->ar_required_fields ) && is_array( $webinar_data->ar_required_fields ) && in_array( 'ar_phone', $webinar_data->ar_required_fields, true ) ) : ?>
							required aria-required="true"
						<?php endif; ?>
						
						pattern="^\+?[0-9\s\-\(\)]{7,}$"
					>

					<span id="phoneError" class="wi-error-message" role="alert" aria-live="assertive" style="display:none;">
						<?php esc_html_e( 'Phone number required', 'webinar-ignition' ); ?>
					</span>
				</div>

                <?php
                break;

				case 'ar_custom_1':
					
					?> 
					
					<div class="wiFormGroup wiFormGroup-lg">
						<label 
							class="wi-label" 
							for="optCustom_1"
							<?php 
								if ( ! empty( $wi_shortcode_contrast_color ) ) {
									echo 'style="' . esc_attr( $wi_shortcode_contrast_color ) . '"';
								}
							?>
						>
							<?php echo esc_html( $webinar_data->lp_optin_custom_1 ); ?>
							<?php if ( isset( $webinar_data->ar_required_fields ) && is_array( $webinar_data->ar_required_fields ) && in_array( 'ar_custom_1', $webinar_data->ar_required_fields, true ) ) : ?>
								<span aria-hidden="true">*</span>
							<?php endif; ?>
						</label>


						<input 
							type="text" 
							class="radius fieldRadius wiRegForm wi_optCustom_1 wiFormControl <?php echo ( isset($webinar_data->ar_required_fields) && is_array($webinar_data->ar_required_fields) && in_array('ar_custom_1', $webinar_data->ar_required_fields, true) ) ? 'required' : ''; ?>" 
							id="optCustom_1"
							name="optCustom_1"
							aria-label="<?php echo esc_attr( $webinar_data->lp_optin_custom_1 ); ?>"
							placeholder="<?php
								webinarignition_display($webinar_data->lp_optin_custom_1, '');
							?>"
							<?php if ( isset($webinar_data->ar_required_fields) && is_array($webinar_data->ar_required_fields) && in_array('ar_custom_1', $webinar_data->ar_required_fields, true) ) : ?>
								required aria-required="true"
							<?php endif; ?>
							
						>

						<span id="custom1Error" class="wi-error-message" role="alert">
							<?php esc_html_e('Field required', 'webinar-ignition'); ?>
						</span>
					</div>

					<?php
					break;

				case 'ar_custom_2':
					?>
					<div class="wiFormGroup wiFormGroup-lg">
						<label 
							class="wi-label" 
							for="optCustom_2"
							<?php 
								if ( ! empty( $wi_shortcode_contrast_color ) ) {
									echo 'style="' . esc_attr( $wi_shortcode_contrast_color ) . '"';
								}
							?>
						>
							<?php echo esc_html( $webinar_data->lp_optin_custom_2 ); ?>
							<?php if ( isset( $webinar_data->ar_required_fields ) && is_array( $webinar_data->ar_required_fields ) && in_array( 'ar_custom_2', $webinar_data->ar_required_fields, true ) ) : ?>
								<span aria-hidden="true">*</span>
							<?php endif; ?>
						</label>


						<input 
							type="text" 
							class="radius fieldRadius wiRegForm wi_optCustom_2 wiFormControl <?php echo ( isset($webinar_data->ar_required_fields) && is_array($webinar_data->ar_required_fields) && in_array('ar_custom_2', $webinar_data->ar_required_fields, true) ) ? 'required' : ''; ?>" 
							id="optCustom_2"
							name="optCustom_2" 
							aria-label="<?php echo esc_attr( $webinar_data->lp_optin_custom_2 ); ?>"
							placeholder="<?php
								webinarignition_display($webinar_data->lp_optin_custom_2, '');
							?>"
							<?php if ( isset($webinar_data->ar_required_fields) && is_array($webinar_data->ar_required_fields) && in_array('ar_custom_2', $webinar_data->ar_required_fields, true) ) : ?>
								required aria-required="true"
							<?php endif; ?>
							
						>

						<span id="custom2Error" class="wi-error-message" role="alert">
							<?php esc_html_e('Field required', 'webinar-ignition'); ?>
						</span>
					</div>

					<?php
					break;

				case 'ar_custom_3':
					?>
					<div class="wiFormGroup wiFormGroup-lg">
						<label 
							class="wi-label" 
							for="optCustom_3"
							<?php 
								if ( ! empty( $wi_shortcode_contrast_color ) ) {
									echo 'style="' . esc_attr( $wi_shortcode_contrast_color ) . '"';
								}
							?>
						>
							<?php echo esc_html( $webinar_data->lp_optin_custom_3 ); ?>
							<?php if ( isset( $webinar_data->ar_required_fields ) && is_array( $webinar_data->ar_required_fields ) && in_array( 'ar_custom_3', $webinar_data->ar_required_fields, true ) ) : ?>
								<span aria-hidden="true">*</span>
							<?php endif; ?>
						</label>


						<input 
							type="text" 
							class="radius fieldRadius wiRegForm wi_optCustom_3 wiFormControl <?php echo ( isset($webinar_data->ar_required_fields) && is_array($webinar_data->ar_required_fields) && in_array('ar_custom_3', $webinar_data->ar_required_fields, true) ) ? 'required' : ''; ?>" 
							id="optCustom_3"
							name="optCustom_3"
							aria-label="<?php echo esc_attr( $webinar_data->lp_optin_custom_3 ); ?>"
							placeholder="<?php
								webinarignition_display($webinar_data->lp_optin_custom_3, '');
							?>"
							<?php if ( isset($webinar_data->ar_required_fields) && is_array($webinar_data->ar_required_fields) && in_array('ar_custom_3', $webinar_data->ar_required_fields, true) ) : ?>
								required aria-required="true"
							<?php endif; ?>
							
						>

						<span id="custom3Error" class="wi-error-message" role="alert">
							<?php esc_html_e('Field required', 'webinar-ignition'); ?>
						</span>
					</div>

					<?php
					break;

				case 'ar_custom_4':
					?>
					<div class="wiFormGroup wiFormGroup-lg">
						<label 
							class="wi-label" 
							for="optCustom_4"
							<?php 
								if ( ! empty( $wi_shortcode_contrast_color ) ) {
									echo 'style="' . esc_attr( $wi_shortcode_contrast_color ) . '"';
								}
							?>
						>
							<?php echo esc_html( $webinar_data->lp_optin_custom_4 ); ?>
							<?php if ( isset( $webinar_data->ar_required_fields ) && is_array( $webinar_data->ar_required_fields ) && in_array( 'ar_custom_4', $webinar_data->ar_required_fields, true ) ) : ?>
								<span aria-hidden="true">*</span>
							<?php endif; ?>
						</label>


						<input 
							type="text" 
							class="radius fieldRadius wiRegForm wi_optCustom_4 wiFormControl <?php echo ( isset($webinar_data->ar_required_fields) && is_array($webinar_data->ar_required_fields) && in_array('ar_custom_4', $webinar_data->ar_required_fields, true) ) ? 'required' : ''; ?>" 
							id="optCustom_4"
							name="optCustom_4"
							aria-label="<?php echo esc_attr( $webinar_data->lp_optin_custom_4 ); ?>"
							placeholder="<?php webinarignition_display($webinar_data->lp_optin_custom_4, ''); ?>"
							<?php if ( isset($webinar_data->ar_required_fields) && is_array($webinar_data->ar_required_fields) && in_array('ar_custom_4', $webinar_data->ar_required_fields, true) ) : ?>
								required aria-required="true"
							<?php endif; ?>
							
						>

						<span id="custom4Error" class="wi-error-message" role="alert">
							<?php esc_html_e('Field required', 'webinar-ignition'); ?>
						</span>
					</div>

					<?php
					break;

				case 'ar_custom_5':
				case 'ar_custom_6':
					$index               = str_replace('ar_custom_', '', $_field);
					$options_setting_str = 'lp_optin_custom_' . $index;
					$is_required         = isset($webinar_data->ar_required_fields) && is_array($webinar_data->ar_required_fields) && in_array($_field, $webinar_data->ar_required_fields, true);
					?>
					<div class="customFieldDiv wiFormCheckbox wiFormCheckbox-md">
						<input 
							type="checkbox" 
							id="optCustom_<?php echo absint($index); ?>" 
							name="optCustom_<?php echo absint($index); ?>" 
							class="wiRegForm wi_optCustom_<?php echo absint($index); ?><?php echo $is_required ? ' required' : ''; ?>" 
							<?php echo $is_required ? 'required aria-required="true"' : ''; ?> 
							
						>

						<label 
							for="optCustom_<?php echo absint($index); ?>"
							<?php 
								if ( ! empty( $wi_shortcode_contrast_color ) ) {
									echo 'style="' . esc_attr( $wi_shortcode_contrast_color ) . '"';
								}
							?>
						>
							<?php echo esc_html($webinar_data->{$options_setting_str}); ?>
							<?php if ($is_required) : ?>
								<span aria-hidden="true">*</span>
							<?php endif; ?>
						</label>
						<span id="custom<?php echo absint($index); ?>Error" class="wi-error-message" role="alert">
							<?php esc_html_e('Please check this box to proceed', 'webinar-ignition'); ?>
						</span>
					</div>
					<?php
					break;


				case 'ar_custom_7':
					?>
					<?php 
						// echo "<pre>";
						// print_r($webinar_data);
						// echo "</pre>";
					?>
					<div class="customFieldDiv wiFormGroup wiFormGroup-lg">
						<label 
	for="optCustom_7"
	<?php 
		if ( ! empty( $wi_shortcode_contrast_color ) ) {
			echo 'style="' . esc_attr( $wi_shortcode_contrast_color ) . '"';
		}
	?>
>
	<?php echo wp_kses_post($webinar_data->lp_optin_custom_7); ?>
	<?php if (isset($webinar_data->ar_required_fields) && is_array($webinar_data->ar_required_fields) && in_array('ar_custom_7', $webinar_data->ar_required_fields, true)) : ?>
		<span aria-hidden="true">*</span>
	<?php endif; ?>
</label>


						<textarea 
							id="optCustom_7" 
							name="optCustom_7"
							aria-label="<?php echo esc_attr( wp_strip_all_tags( (string) $webinar_data->lp_optin_custom_7 ) ); ?>"
							class="wiRegForm wi_optCustom_7 wiFormControl <?php echo (isset($webinar_data->ar_required_fields) && is_array($webinar_data->ar_required_fields) && in_array('ar_custom_7', $webinar_data->ar_required_fields, true)) ? 'required' : ''; ?>" 
							placeholder="<?php echo esc_attr(wp_strip_all_tags($webinar_data->lp_optin_custom_7)); ?>" 
							rows="4" 
							cols="50"
							<?php echo (isset($webinar_data->ar_required_fields) && is_array($webinar_data->ar_required_fields) && in_array('ar_custom_7', $webinar_data->ar_required_fields, true)) ? 'required aria-required="true"' : ''; ?>
							
							
						></textarea>

						<span id="custom7Error" class="wi-error-message" role="alert">
							<?php esc_html_e('Field required', 'webinar-ignition'); ?>
						</span>
					</div>

					<?php
					break;

				case 'ar_custom_15':
				case 'ar_custom_16':
				case 'ar_custom_17':
				case 'ar_custom_18':
					$index               = str_replace( 'ar_custom_', '', $_field );
					$label_setting       = 'lp_optin_custom_' . $index;
					$options_setting_str = 'lp_optin_custom_select_' . $index;
					$options_setting     = $webinar_data->{$options_setting_str};
					$options_setting2    = $webinar_data->{$options_setting_str};
					$is_required         = isset( $webinar_data->ar_required_fields ) && is_array( $webinar_data->ar_required_fields ) && in_array( $_field, $webinar_data->ar_required_fields, true );

					if ( ! empty( trim( $options_setting ) ) ) {
						$options_array = explode( "\n", $options_setting );
						?>
						<div class="customFieldDiv customFieldSelectDiv wiFormGroup wiFormGroup-lg">
							
							<label 
								for="optCustom_<?php echo absint($index); ?>"
								<?php 
									if ( ! empty( $wi_shortcode_contrast_color ) ) {
										echo 'style="' . esc_attr( $wi_shortcode_contrast_color ) . '"';
									}
								?>
							>
								<span><?php echo wp_kses_post( $webinar_data->{$label_setting} ); ?></span>
								<?php if ( $is_required ) : ?>
									<span aria-hidden="true">*</span>
								<?php endif; ?>
							</label>




							<select
								id="optCustom_<?php echo absint($index); ?>"
								name="optCustom_<?php echo absint($index); ?>"
								aria-label="<?php echo esc_attr( wp_strip_all_tags( (string) $webinar_data->{$label_setting} ) ); ?>"
								class="wiRegForm wi_optCustom_<?php echo absint($index); ?> wiFormControl<?php echo $is_required ? ' required' : ''; ?>"
								<?php echo $is_required ? 'required aria-required="true"' : ''; ?>
								
							>
								<option value="">
									<?php echo esc_html__('Please select an option', 'webinar-ignition'); ?>
								</option>
								<?php
								foreach ($options_array as $option) {
									$option_array = explode('::', $option);

									if (count($option_array) === 1) {
										$value = trim($option_array[0]);
										$label = trim($option_array[0]);
									} else {
										$value = trim($option_array[0]);
										$label = trim($option_array[1]);
									}
									?>
									<option value="<?php echo esc_attr($value); ?>">
										<?php echo wp_kses_post($label); ?>
									</option>
									<?php
								}
								?>
							</select>

							<span id="custom<?php echo absint($index); ?>Error" class="wi-error-message" role="alert">
								<?php esc_html_e('Field required', 'webinar-ignition'); ?>
							</span>
						</div>

						<?php
					}
					break;

				case 'ar_privacy_policy':
					$wi_gdpr_vis = isset( $webinar_data->gdpr_field_visibility ) ? sanitize_key( (string) $webinar_data->gdpr_field_visibility ) : 'eu_only';
					if ( ! in_array( $wi_gdpr_vis, array( 'always', 'eu_only', 'never' ), true ) ) {
						$wi_gdpr_vis = 'eu_only';
					}
					if ( 'never' === $wi_gdpr_vis ) {
						break;
					}
					// When the checkbox is shown, consent is required (visibility controls display; "Never" exits above).
					$is_required          = ( 'always' === $wi_gdpr_vis );
					$wi_pp_needs_required = $is_required; // star only where the field really is required (eu_only adds it via JS)
					$wi_pp_wrap_style = ( 'eu_only' === $wi_gdpr_vis ) ? 'display:none;' : '';
					?>
					<?php if ( 'eu_only' === $wi_gdpr_vis ) : ?>
					<?php // Without JS the timezone is unknown: show the checkbox rather than hide it forever. It stays optional (no required), the host picks "Always" to force consent. ?>
					<noscript><style>.wi-pp-visibility-wrap.wi-pp-eu-only{display:block !important;}</style></noscript>
					<?php endif; ?>
					<div class="wi-pp-visibility-wrap<?php echo 'eu_only' === $wi_gdpr_vis ? ' wi-pp-eu-only' : ''; ?>" <?php echo 'eu_only' === $wi_gdpr_vis ? 'data-wi-pp-eu-only="1"' : ''; ?> style="<?php echo esc_attr( $wi_pp_wrap_style ); ?>">
					<?php webinarignition_showGDPRHeading( $webinar_data, $wi_shortcode_contrast_color ); ?>
						<div class="gdprConsentField gdpr-pp wiFormCheckbox wiFormCheckbox-sm">
						<input 
							type="checkbox" 
							name="optGDPR_PP" 
							id="gdpr-pp"
							class="<?php echo $is_required ? 'required' : ''; ?>" 
							<?php echo $is_required ? 'required aria-required="true"' : ''; ?>
							<?php echo ( 'eu_only' === $wi_gdpr_vis ) ? 'data-wi-pp-required="1"' : ''; ?>
						>
						<label 
							for="gdpr-pp"
							<?php 
								if ( ! empty( $wi_shortcode_contrast_color ) ) {
									echo 'class="wi-shortcode-color" style="' . esc_attr( $wi_shortcode_contrast_color ) . '"';
								}
							?>
						>

							<?php
									$privacy_html = function_exists( 'wi_get_lp_optin_privacy_policy_label_html' )
										? wi_get_lp_optin_privacy_policy_label_html( $webinar_data )
										: ( ! empty( $webinar_data->lp_optin_privacy_policy )
											? wp_kses_post( $webinar_data->lp_optin_privacy_policy )
											: esc_html__( 'I have read and understood the Privacy Policy', 'webinar-ignition' ) );

									// Privacy HTML
									if ( function_exists( 'wi_add_color_style_to_a_tag' ) ) {
										echo wp_kses_post(wi_add_color_style_to_a_tag( $privacy_html, $wi_shortcode_contrast_color_code_only ));
									} else {
										echo wp_kses_post($privacy_html);
									}								?>

							<?php if ( $wi_pp_needs_required ) : ?>
								<span class="wi-pp-star" aria-hidden="true">*</span>
							<?php endif; ?>
						</label>

						<span id="gdprPPError" class="wi-error-message" role="alert">
							<?php esc_html_e( 'You must agree to the Privacy Policy to proceed', 'webinar-ignition' ); ?>
						</span>
					</div>
					</div>

					<?php
					break;
				case 'ar_terms_and_conditions':
					$is_required = isset( $webinar_data->ar_required_fields ) && is_array( $webinar_data->ar_required_fields ) && in_array( $_field, $webinar_data->ar_required_fields, true );
					webinarignition_showGDPRHeading( $webinar_data , $wi_shortcode_contrast_color );
					?>
					
					<div class="gdprConsentField gdpr-tc wiFormCheckbox wiFormCheckbox-sm a <?php if ( ! empty( $wi_shortcode_contrast_color ) ) { echo 'wi-shortcode-color'; }?>">


					<?php // echo esc_attr( $checkbox_style ); ?>
						<?php
							// $checkbox_style = 'margin:4px 0 -5px;';
							
							?>

							<input 
								type="checkbox" 
								name="optGDPR_TC" 
								id="gdpr-tc"
								class="<?php echo $is_required ? 'required' : ''; ?>" 
								<?php echo $is_required ? 'required aria-required="true"' : ''; ?>
								style="accent-color: blue !important; appearance: auto !important;"
							>

						
							<label 
								for="gdpr-tc"
								<?php 
									if ( ! empty( $wi_shortcode_contrast_color ) ) {
										echo 'style="' . esc_attr( $wi_shortcode_contrast_color ) . '"';
									}
								?>
							>


							<?php 
									$terms_html = ! empty( $webinar_data->lp_optin_terms_and_conditions ) 
										? wp_kses_post( $webinar_data->lp_optin_terms_and_conditions ) 
										: esc_html__( 'I accept the Terms & Conditions', 'webinar-ignition' ); 

									if ( function_exists( 'wi_add_color_style_to_a_tag' ) ) {
										echo wp_kses_post(wi_add_color_style_to_a_tag( $terms_html, $wi_shortcode_contrast_color_code_only ));
									} else {
										echo wp_kses_post($terms_html);
									}

								?>

							<?php if ( $is_required ) : ?>
								<span aria-hidden="true">*</span>
							<?php endif; ?>
						</label>

						<span id="gdprTCError" class="wi-error-message" role="alert">
							<?php esc_html_e( 'You must accept the Terms & Conditions to proceed', 'webinar-ignition' ); ?>
						</span>
					</div>

					<?php
					break;
				case 'ar_mailing_list':
					$is_required = isset( $webinar_data->ar_required_fields ) && is_array( $webinar_data->ar_required_fields ) && in_array( $_field, $webinar_data->ar_required_fields, true );
					webinarignition_showGDPRHeading( $webinar_data, $wi_shortcode_contrast_color);
					?>
					

					<div class="gdprConsentField gdpr-ml wiFormCheckbox wiFormCheckbox-sm">
						<input 
							type="checkbox" 
							name="optGDPR_ML" 
							id="gdpr-ml"
							class="<?php echo $is_required ? 'required' : ''; ?>" 
							<?php echo $is_required ? 'required aria-required="true"' : ''; ?>
							
							style="margin:4px 0 -5px;"
						>
						<label 
						for="gdpr-ml"
						<?php 
								if ( ! empty( $wi_shortcode_contrast_color ) ) {
									echo 'style="' . esc_attr( $wi_shortcode_contrast_color ) . '"';
								}
							?>
						>
							<?php 
							echo ! empty( $webinar_data->lp_optin_mailing_list ) 
								? wp_kses_post( $webinar_data->lp_optin_mailing_list ) 
								: esc_html__( 'I want to be added to your mailing list', 'webinar-ignition' ); 
							?>
							<?php if ( $is_required ) : ?>
								<span aria-hidden="true">*</span>
							<?php endif; ?>
						</label>
						<span id="gdprMLError" class="wi-error-message" role="alert">
							<?php esc_html_e( 'You must accept to join the mailing list to proceed', 'webinar-ignition' ); ?>
						</span>
					</div>



					<?php
					break;

            default:
                // #wi_set_registration_fields (Tobias 2026-10-08): the hidden assignment slots
                // (ar_custom_8..ar_custom_14) used to fall through to "break" — the editor called
                // them "Custom Hidden Field", but nothing was drawn, so a slot in ar_fields_order
                // changed NOTHING on the page (Michael's exact case: "Eingeladen von" never
                // appeared). They now render a real hidden <input> carrying the visible title as
                // its label/name. A value can be prefilled later (link parameter / server), so
                // the field is a genuine receiver instead of a dead entry.
                if ( preg_match( '/^ar_custom_(\d{1,2})$/', (string) $_field, $wi_hidden_m ) ) {
                    $wi_hidden_n = (int) $wi_hidden_m[1];
                    if ( $wi_hidden_n >= 8 && $wi_hidden_n <= 14 ) {
                        $wi_hidden_title_key = 'lp_optin_custom_' . $wi_hidden_n;
                        $wi_hidden_title     = isset( $webinar_data->{$wi_hidden_title_key} ) ? (string) $webinar_data->{$wi_hidden_title_key} : '';
                        if ( '' !== trim( $wi_hidden_title ) ) {
                            // The value is filled from a link parameter ("wi_8", "wi_9", … or the
                            // field's own optCustom_N) on the SAME prefill gate every other
                            // prefill uses ($wi_registration_query_prefill_allowed) — a naked
                            // parameter on a normal link changes nothing, exactly like `e`/`first`.
                            $wi_hidden_name  = 'optCustom_' . $wi_hidden_n;
                            $wi_hidden_value = '';
                            $wi_hidden_param = 'wi_' . $wi_hidden_n;
                            if ( $wi_registration_query_prefill_allowed ) {
                                foreach ( array( $wi_hidden_param, $wi_hidden_name ) as $wi_hidden_key ) {
                                    if ( isset( $_GET[ $wi_hidden_key ] ) && is_scalar( $_GET[ $wi_hidden_key ] ) ) {
                                        $wi_hidden_candidate = trim( sanitize_text_field( wp_unslash( (string) $_GET[ $wi_hidden_key ] ) ) );
                                        if ( '' !== $wi_hidden_candidate
                                            && ( ! function_exists( 'wi_is_cta_placeholder_literal' ) || ! wi_is_cta_placeholder_literal( $wi_hidden_candidate ) ) ) {
                                            $wi_hidden_value = $wi_hidden_candidate;
                                        }
                                        break;
                                    }
                                }
                            }
                            ?>
                <input
                    type="hidden"
                    id="<?php echo esc_attr( $wi_hidden_name ); ?>"
                    name="<?php echo esc_attr( $wi_hidden_name ); ?>"
                    value="<?php echo esc_attr( $wi_hidden_value ); ?>"
                    data-wi-hidden-label="<?php echo esc_attr( wp_strip_all_tags( $wi_hidden_title ) ); ?>"
                />
                            <?php
                        }
                    }
                }
                break;
        }
    }

    webinarignition_closeGDPRSection();
}
// close the final row if still open
// if ($rowOpen) {
//     echo '</div>';
// }

// Paid Stripe checkout lives INSIDE this one registration form (Tobias 2026-09-20): name and
// e-mail are the same fields the participant already filled in (#optEmail carries the receipt),
// the price and the card field sit under the fields, directly above the submit button. The old
// separate #stripepayment form in optin-form.php / optin-section.php was removed — one form,
// one validation, exactly like a free registration, only with a payment step (Stripe Elements).
if (
	isset( $webinar_data->paid_status ) && 'paid' === $webinar_data->paid_status
	&& function_exists( 'webinarignition_usingStripePaymentOption' ) && webinarignition_usingStripePaymentOption( $webinar_data )
	&& ( ! isset( $paid_check ) || 'no' === $paid_check )
) :
	$wi_stripe_currency = ! empty( $webinar_data->stripe_currency ) ? (string) $webinar_data->stripe_currency : 'usd';
	$wi_stripe_price    = function_exists( 'wi_format_price' )
		? wi_format_price( isset( $webinar_data->stripe_charge ) ? $webinar_data->stripe_charge : 0, $wi_stripe_currency )
		: '';
	/*
	 * 2026-10-17 (Tobias): Die Karte im Bezahl-Block war Stripe-Standard (14px, Text #cfd7df)
	 * und die Zeile darunter ein heller Fixbalken (#F9F9F9 auf #878787). Auf der dunklen Palette
	 * (base #131313 / contrast #FFFFFF) war beides unlesbar bzw. ein Fremdkörper im Formular.
	 * Deshalb: EIN Karten-Wrapper (.wi-pay-card) mit Betrag, Kartenfeld und der kleinen
	 * "Powered by Stripe"-Zeile. Keine Farben mehr im Markup — Fläche, Rahmen und Schrift
	 * kommen aus dem Rollensystem (FSE-Farbguard, inc/block-editor-theme-override.php).
	 * Die Fehler-/Erfolgsmeldungen tragen ebenfalls keine Inline-Farbe mehr: ihre Farbe steht
	 * in wi-sc-form.css und wird vom Farbguard an die Palette gebunden.
	 * Pflicht: `.wi-stripe-card-element` bleibt als eigener Knoten im DOM — registration-page.js
	 * hängt den Stripe-iframe genau dort ein.
	 *
	 * 2026-10-17 (Prüfer-Fund 1, Nacharbeit): Die beiden Meldungs-Absätze tragen ihr
	 * `display:none` wieder IM Markup. Grund: versteckt wurden sie nur von `wi-sc-form.css`, und
	 * die läuft ausschließlich im SC-Custom-Modus — auf den klassischen Templates
	 * (registration-tpl-01..03) und auf GB-Landings ohne SC-Custom standen hier zwei LEERE <p>
	 * mit Theme-Abstand vor dem Button. Farbe bleibt bewusst draußen: eine Inline-Farbe würde
	 * den Farbguard (inc/block-editor-theme-override.php, !important) schlagen, deshalb steht sie
	 * weiter in der CSS (plus Guard) — hier nur `display`. jQuery `.show()`/.hide()` kann das
	 * unverändert steuern: `.show()` setzt den Inline-Wert zurück und lässt die CSS-Vorgabe
	 * greifen (mit echtem jQuery + dieser Seite gemessen, siehe Bericht).
	 *
	 * 2026-10-17 (Prüfer-Fund 2, Nacharbeit — Kommentar korrigiert): Das Inline-`display:none`
	 * ist ein SICHERHEITSNETZ, nicht die Last. Wahrheit an wp-includes/kses.php geprüft:
	 *   – Auf KSES-Strecken (z. B. webinarignition_generate_optin_form( $display = true ) →
	 *     wp_kses mit `style` auf allen Tags) filtert `safecss_filter_attr` das Attribut
	 *     `style` heraus, solange `display` nicht in `safe_style_css` steht — das ist in
	 *     WordPress bis einschließlich 6.9 der Fall (seit 7.0 ist `display` dort erlaubt).
	 *     Übrig bleibt ein leerer style-Wert, den wp_kses verwirft. Auf diesen Strecken trägt
	 *     ALLEIN inc/lp/css/wi-paid-checkout.css das Verstecken.
	 *   – Auf Strecken OHNE KSES bleibt der Inline-Wert stehen und verhindert den Theme-Abstand
	 *     eines leeren <p>, bevor die CSS geparst ist. Deshalb steht er weiter hier.
	 * `aria-live` ist bewusst NICHT mehr gesetzt: `role="alert"` / `role="status"` tragen die
	 * Live-Region in jeder WordPress-Version, ein zusätzliches aria-live wäre doppelt — und es
	 * fällt bis WordPress 6.3 durch KSES (erst ab 6.4 in den globalen Attributen).
	 */
	?>
	<div class="wi-paid-checkout" data-wi-paid-checkout="stripe">
		<div class="wi-pay-card">
			<div class="wi-pay-card__amount">
				<span class="wi-pay-card__amount-label"><?php esc_html_e( 'Amount', 'webinar-ignition' ); ?></span>
				<strong class="wi-pay-card__amount-value wi-paid-amount"><?php echo esc_html( $wi_stripe_price ); ?></strong>
			</div>

			<div class="wi-pay-card__field">
				<label class="wi-label" for="wi-stripe-card"><?php esc_html_e( 'Card details', 'webinar-ignition' ); ?><span aria-hidden="true">*</span></label>
				<div class="wi-stripe-card-element"></div>
			</div>

			<p class="wi-pay-card__powered">
				<?php
				// 2026-10-17 (gemessen auf QA): Der Helfer liefert das Schloss, aber das SVG hing ohne
				// `fill` in Schwarz am schwarzen Grund (gemessen: fill rgb(0,0,0)). `fill=currentColor`
				// kommt hier über attrs, nicht aus der Glyph-Map. Fällt der Helfer leer aus, zeichnet das Plugin sein
				// eigenes Schloss (dieselbe 1792er-Box wie die FA3-Icons, currentColor) — das
				// Schloss ist das Vertrauenszeichen der Karte und darf nie fehlen.
				$wi_pay_lock = function_exists( 'wi_fa3_icon' ) ? wi_fa3_icon( 'lock', array( 'class' => 'wi-pay-card__lock', 'attrs' => array( 'fill' => 'currentColor' ) ) ) : '';
				if ( '' === trim( (string) $wi_pay_lock ) ) {
					$wi_pay_lock = '<svg class="wi-pay-card__lock" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1792 1792" width="1em" height="1em" fill="currentColor" aria-hidden="true" focusable="false"><path d="M1280 704v-192q0-132-94-226t-226-94-226 94-94 226v192h-96q-27 0-45.5 18.5t-18.5 45.5v480q0 27 18.5 45.5t45.5 18.5h832q27 0 45.5-18.5t18.5-45.5v-480q0-27-18.5-45.5t-45.5-18.5h-96zm-640 0v-192q0-53 37.5-90.5t90.5-37.5 90.5 37.5 37.5 90.5v192h-256z"/></svg>';
				}
				echo $wi_pay_lock; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- plugin-rendered SVG / <i> markup.
				?>
				<span><?php esc_html_e( 'Powered by Stripe', 'webinar-ignition' ); ?></span>
			</p>
		</div>

		<p class="payment-errors" role="alert" style="display:none;"></p>
		<p class="payment-success" role="status" style="display:none;"></p>
	</div>
	<?php
endif;

$wi_btn_switched = false;
if ( empty( $webinar_data->lp_optin_button ) || 'color' === trim( $webinar_data->lp_optin_button ) ) {
	$wi_btn_locale = class_exists( 'WebinarignitionManager' ) ? WebinarignitionManager::webinarignition_resolve_participant_locale( $webinar_data->webinar_lang ) : (string) $webinar_data->webinar_lang;
	// Guarded switch: never pop a native level this form did not switch itself (C-1/C-2 lesson —
	// an unconditional restore_previous_locale() at the end of the form popped the page's switch
	// and left the request on the wrong raw locale).
	if ( '' !== $wi_btn_locale && function_exists( 'switch_to_locale' ) && function_exists( 'determine_locale' ) && determine_locale() !== $wi_btn_locale ) {
		$wi_btn_switched = (bool) switch_to_locale( $wi_btn_locale );
	}
	$wi_btn_mo = class_exists( 'WebinarignitionManager' ) ? WebinarignitionManager::webinarignition_get_mofile_for_locale( $webinar_data->webinar_lang ) : '';
	if ( '' !== $wi_btn_mo ) {
		// Unreloadable on purpose — see WebinarignitionManager::webinarignition_set_locale().
		unload_textdomain( 'webinar-ignition' );
		load_textdomain( 'webinar-ignition', $wi_btn_mo );
	}
	// Opt-in fill: explicit dashboard color wins; else FSE uses theme primary + #6bba40 CSS fallback; legacy uses ss/lp_css fallback.
	$btn_color_raw          = isset( $webinar_data->lp_optin_btn_color ) ? $webinar_data->lp_optin_btn_color : '';
	$has_custom_optin_color = function_exists( 'webinarignition_lp_optin_btn_color_is_effective' )
		? webinarignition_lp_optin_btn_color_is_effective( $btn_color_raw )
		: ( '' !== trim( (string) $btn_color_raw ) );
	$btn_color              = $has_custom_optin_color ? trim( (string) $btn_color_raw ) : '';
	$button_style           = '';
	$button_onmouseover     = '';
	$button_onmouseout      = '';
	$wi_fse_native_cta      = function_exists( 'webinarignition_use_fse_native_cta_for_registration_optin' )
		&& webinarignition_use_fse_native_cta_for_registration_optin( isset( $webinar_data->id ) ? (int) $webinar_data->id : 0 );
	$wi_optin_fse_classes   = '';

	if ( $wi_fse_native_cta ) {
		// Native block/FSE registrations use one CTA system across the whole page.
		// Ignore stored dashboard colours here so the opt-in matches sibling buttons + hover states.
		$wi_optin_fse_classes = ' wi-fse-primary-cta wi-optin-fse-native';
	} elseif ( $has_custom_optin_color ) {
		$color_array        = webinarignition_btn_color( $btn_color );
		$hover_color        = $color_array['hover_color'];
		$text_color         = $color_array['text_color'];
		$button_style       = 'style="background-color: ' . esc_attr( $btn_color ) . ' !important; color: ' . esc_attr( $text_color ) . ';"';
		$button_onmouseover = 'onmouseover="this.style.backgroundColor=\'' . esc_attr( $hover_color ) . '\'"';
		$button_onmouseout  = 'onmouseout="this.style.backgroundColor=\'' . esc_attr( $btn_color ) . '\' !important;"';
	}

	// Paid Stripe: the submit becomes the checkout button — "pay first, then register", one
	// single form. The host's Stripe button copy wins; when it is empty the button still says
	// what it does (checkout), never the free-registration label.
	$wi_paid_stripe_btn = (
		isset( $webinar_data->paid_status ) && 'paid' === $webinar_data->paid_status
		&& function_exists( 'webinarignition_usingStripePaymentOption' ) && webinarignition_usingStripePaymentOption( $webinar_data )
		&& ( ! isset( $paid_check ) || 'no' === $paid_check )
	);

	// Mobile short label (Tobias 2026-09-14): the long desktop label ran under the chevron strip on
	// phones. A second, one-word label is shown on narrow widths (CSS toggles the two spans); an
	// empty field falls back to the per-language short imperative in wi_registration_short_button_default().
	$wi_optin_short = isset( $webinar_data->lp_optin_btn_short ) ? trim( (string) $webinar_data->lp_optin_btn_short ) : '';
	if ( '' === $wi_optin_short && ! $wi_paid_stripe_btn && function_exists( 'wi_registration_short_button_default' ) ) {
		$wi_optin_short = wi_registration_short_button_default( isset( $webinar_data->webinar_lang ) ? (string) $webinar_data->webinar_lang : '' );
	}
    ?>
	<button href="#" id="optinBTN" class="large button wiButton wiButton-block wiButton-lg addedArrow wi-optin-submit<?php echo esc_attr( $wi_optin_fse_classes ); ?>"
	<?php echo wp_kses_post($button_style); ?>
    <?php echo wp_kses_post($button_onmouseover); ?>
    <?php echo wp_kses_post($button_onmouseout); ?> ><span id="optinBTNText"><span class="wi-optin-label-long"><?php
	if ( $wi_paid_stripe_btn ) {
		webinarignition_display( $webinar_data->stripe_paid_btn_copy, esc_html_x( 'Complete checkout to join', 'user_journey', 'webinar-ignition' ) );
	} elseif ( isset( $webinar_data->lp_optin_btn ) ) {
		webinarignition_display( $webinar_data->lp_optin_btn, esc_html( _x( 'Reserve my spot', 'user_journey', 'webinar-ignition' ) ) );
	} else {
		echo esc_html_x( 'Reserve my spot', 'user_journey', 'webinar-ignition' );
	}
	?></span><span class="wi-optin-label-short"><?php
	if ( $wi_paid_stripe_btn ) {
		echo esc_html_x( 'Checkout', 'user_journey', 'webinar-ignition' );
	} else {
		echo esc_html( $wi_optin_short );
	}
	?></span></span><span id="optinBTNLoading" style="display: none;"><img src="<?php echo esc_url( WEBINARIGNITION_URL . 'inc/lp/images/loading_dots_cropped_small.gif' ); ?>" style="width: auto; height: 20px;"/></span></button>

    <?php
} else {
    ?>
    <a href="#" id="optinBTN" class="optinBTN optinBTNimg wi-optin-submit">
        <img src="<?php echo esc_url( $webinar_data->lp_optin_btn_image ); ?>" width="327" border="0"/>
    </a>
    <?php
}
?>
<?php
// The privacy line now ships as an editable paragraph inside the registration templates
// (class `wi-reg-privacy-note`). When the page the visitor is on already carries it, the
// form must not print a second copy. Pages without that marker — every page that exists
// today — keep the built-in line exactly as before.
// The paragraph sits under ONE opt-in section. A host who drops a second
// [wi_webinar_block block="reg_optin_section"] on the same page gets no paragraph for it,
// so only the first form on the page may stay silent; every further form prints its own
// line and no opt-in is left without a trust signal.
global $wi_optin_form_render_index;
$wi_optin_form_render_index      = isset( $wi_optin_form_render_index ) ? (int) $wi_optin_form_render_index + 1 : 1;
$wi_privacy_note_in_page_content = false;
$wi_privacy_note_post_id         = ( 1 === $wi_optin_form_render_index ) ? get_the_ID() : 0;
if ( $wi_privacy_note_post_id ) {
	$wi_privacy_note_post = get_post( $wi_privacy_note_post_id );
	if ( $wi_privacy_note_post instanceof WP_Post ) {
		$wi_privacy_note_in_page_content = ( false !== strpos( (string) $wi_privacy_note_post->post_content, 'wi-reg-privacy-note' ) );
	}
}
if ( ! $wi_privacy_note_in_page_content ) :
?>
<div
	class="spam wiSpamMessage"
	<?php
		// Apply inline contrast color if available
		if ( ! empty( $wi_shortcode_contrast_color ) ) {
			echo 'style="' . esc_attr( $wi_shortcode_contrast_color ) . '"';
		}
	?>
>
	<?php
	if ( isset( $webinar_data->lp_optin_spam ) ) {
		webinarignition_display(
			$webinar_data->lp_optin_spam,
			esc_html_x( 'Your details stay private. We only use them for your link and reminders.', 'user_journey', 'webinar-ignition' )
		);
	} else {
		// #P6 (Tobias 2026-10-14, Michael Blömeke): the standard privacy line is changeable per
		// campaign. The host's own wording in lp_optin_spam still wins (above); when that field is
		// empty this line now honours the campaign's standard-label override — the SAME one source
		// every other participant label uses (wi_set_participant_label key "privacy_note", stored on
		// the campaign, beating the translation on every render, surviving a language switch). On a
		// page that carries the sentence as finished words, the the_content arm replaces it with the
		// same override. No catalogue entry is touched.
		$wi_privacy_note_text = function_exists( 'wi_get_participant_default_label' )
			? (string) wi_get_participant_default_label( 'privacy_note', isset( $webinar_data->id ) ? (int) $webinar_data->id : 0 )
			: '';
		if ( '' === trim( $wi_privacy_note_text ) ) {
			$wi_privacy_note_text = esc_html_x( 'Your details stay private. We only use them for your link and reminders.', 'user_journey', 'webinar-ignition' );
		}
		echo esc_html( $wi_privacy_note_text );
	}
	?>
</div>
<?php endif; ?>

<?php if ( get_option( 'webinarignition_show_footer_branding' ) ) { ?>
    <div 
	<?php 
		// Apply inline contrast color if available
		if ( ! empty( $wi_shortcode_contrast_color ) ) {
			echo 'style="' . esc_attr( $wi_shortcode_contrast_color ) . '"';
		}
	?>
	class="powered_by_text_wrap">
	<a href="<?php echo esc_url( get_option( 'webinarignition_affiliate_link' ) ); ?>"  target="_blank"><b><?php echo esc_html( Webinar_Ignition_Helper::webinarignition_translated_branding_copy( get_option( 'webinarignition_branding_copy' ) ) ); ?></b></a>
</div>
<?php } 
		if ( $wi_btn_switched && function_exists( 'restore_previous_locale' ) ) {
			restore_previous_locale();
		}

?>
</form>
</div>
