<?php
/**
 * Tab6 — Extra Settings (Display / Format)
 *
 * Canonical display inputs (A046):
 *  - date_format      : resolved by WiEventSchedule::resolve_admin_format() on save
 *  - time_format      : same — single source of truth for all display helpers
 *  - display_tz       : deprecated hidden field (participant local TZ is automatic)
 *
 * All downstream formatters (TY page, Email {DATE}, Countdown, Tab1 caption) read
 * these values via WiEventSchedule::format_display_datetime() / format_for_lead_tz().
 * Do NOT store time_format as '12hour' or '24hour' — the resolver normalises these
 * to the real PHP time_format string from WP Settings.
 *
 * The Live-Bus JS (webinarignition-admin-dashboard.js, A046 section) syncs the
 * previews in this tab in real-time whenever Tab1 or Tab6 fields change.
 */

if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly
?>
<div class="tabber" id="tab6" style="display: none;">

    <div class="titleBar">
        <h2><?php esc_html_e( 'Extra Settings:', 'webinar-ignition' ); ?></h2>

        <p><?php esc_html_e( 'Here you can add extra code in the footer and custom JS/CSS...', 'webinar-ignition' ); ?></p>
    </div>
    <?php 
	$input_get = array(
		'id' => isset( $_GET['id'] ) ? sanitize_text_field( wp_unslash( $_GET['id'] ) ) : null
	); 
	?>
    <?php
    // GB: custom code / CSS / JS and META info are edited in WordPress, Gutenberg
    // or Loco Translate — hide the HC accordions by default (Live + Evergreen).
    // Gated via wi_settings_is_hidden() so the reveal control re-shows them.
    $wi_t6_id         = absint( $input_get['id'] );
    $wi_hide_eg_extra = function_exists( 'wi_settings_is_hidden' ) && wi_settings_is_hidden( $wi_t6_id );
    ?>
    <?php
    webinarignition_display_edit_toggle(
        'edit-sign',
        esc_html__( 'Protected access', 'webinar-ignition' ),
        'we_edit_protected_settings',
        esc_html__( 'Protected access settings', 'webinar-ignition' )
    );
    ?>

<div id="we_edit_protected_settings" class="we_edit_area">
	<?php
	if ( ! WebinarignitionPowerups::webinarignition_is_secure_access_enabled( $webinar_data ) ) {
		?>
		<div style="display: none">
		<?php
	}

	webinarignition_display_field(
		$input_get['id'],
		! empty( $webinar_data->secure_access_webinar_blacklisted ) ? $webinar_data->secure_access_webinar_blacklisted : '',
		esc_html__( 'Blacklist', 'webinar-ignition' ),
		'secure_access_webinar_blacklisted',
		esc_html__( 'Enter the Domains that you DO NOT want to have access to the event. Domains should be comma separated.', 'webinar-ignition' ),
		esc_html__( 'Ex. domain-black-listed-1.com, domain-black-listed-2.com, domain-black-listed-3.com', 'webinar-ignition' )
	);

	webinarignition_display_field(
		$input_get['id'],
		! empty( $webinar_data->secure_access_webinar_whitelisted ) ? $webinar_data->secure_access_webinar_whitelisted : '',
		esc_html__( 'Whitelist', 'webinar-ignition' ),
		'secure_access_webinar_whitelisted',
		esc_html__( 'Enter the Domains that you DO want to have access to the event. Domains should be comma separated.', 'webinar-ignition' ),
		esc_html__( 'Ex. domain-white-listed-1.com, domain-white-listed-2.com, domain-white-listed-3.com', 'webinar-ignition' )
	);

	webinarignition_display_info(
		esc_html__( 'Tip: Black / White Lists', 'webinar-ignition' ),
		esc_html__( 'Black and white lists allow you to control who can or who can not register and visit your event.', 'webinar-ignition' )
	);

	if ( ! WebinarignitionPowerups::webinarignition_is_secure_access_enabled( $webinar_data ) ) {
		?>
		</div>
		<?php
	}

	// Protected webinar ID / protected lead ID toggles removed — URLs always use encoded webinar id and hashed lead id (see wi_is_webinar_id_protected(), wi_is_lead_id_protected()).

	webinarignition_display_option(
		$input_get['id'],
		! empty( $webinar_data->email_verification ) ? trim($webinar_data->email_verification) : 'global',
		esc_html__( 'Email verification', 'webinar-ignition' ),
		'email_verification',
		esc_html__( 'Choose if you want to verify email on registration page for current webinar. You can use general settings, or enable / disable only for this specific webinar.', 'webinar-ignition' ),
		esc_html__( 'General Settings', 'webinar-ignition' ) . ' [global],' . esc_html__( 'disabled', 'webinar-ignition' ) . ' [no], ' . esc_html__( 'enabled', 'webinar-ignition' ) . ' [yes]'
	);

	webinarignition_display_field(
		$input_get['id'],
		! empty( $webinar_data->protected_webinar_redirection ) ? $webinar_data->protected_webinar_redirection : '',
		esc_html__( 'Redirection Page URL', 'webinar-ignition' ),
		'protected_webinar_redirection',
		esc_html__( 'Set up an URL where visitor should be redirected if they try to visit protected webinar or lead id with public ids. By defaulr they will be redirected to home page.', 'webinar-ignition' ),
		esc_html__( 'Ex. http://yoursite.com/register-for-webinar/', 'webinar-ignition' )
	);

	webinarignition_display_option(
		$input_get['id'],
		! empty( $webinar_data->limit_lead_visit ) ? $webinar_data->limit_lead_visit : 'disabled',
		esc_html__( 'Single Lead', 'webinar-ignition' ),
		'limit_lead_visit',
		esc_html__( 'Choose if webinar visit allowed only from one device, it will protect your webinar from sharing links. In this case tracking is enabled and it could affect your server performance with a lot of visitors.', 'webinar-ignition' ),
		esc_html__( 'enabled', 'webinar-ignition' ) . ' [enabled], ' . esc_html__( 'disabled', 'webinar-ignition' ) . ' [disabled]'
	);

	webinarignition_display_number_field(
		$input_get['id'],
		! empty( $webinar_data->limit_lead_timer ) ? $webinar_data->limit_lead_timer : '30',
		esc_html__( 'Timeout before redirect', 'webinar-ignition' ),
		'limit_lead_timer',
		esc_html__( 'Setup timer (seconds) before user will be redirected to registration page. Minimum value should be 10 seconds', 'webinar-ignition' ),
		esc_html__( 'Ex. 30', 'webinar-ignition' ),
		10,
		'',
		5
	);
	?>
</div>
<?php

webinarignition_display_edit_toggle(
	'edit-sign',
	esc_html__( 'Time & Date', 'webinar-ignition' ),
	'we_edit_time_date',
	esc_html__( 'Time & Date settings', 'webinar-ignition' )
);
?>

<div id="we_edit_time_date" class="we_edit_area">
	<div class="editSection">
		<div class="inputTitle">
			<div class="inputTitleCopy"><?php echo esc_html__( 'Date Format', 'webinar-ignition' ); ?></div>
			<div class="inputTitleHelp"><?php echo esc_html__( 'Choose date format', 'webinar-ignition' ); ?></div>
		</div>
		<div class="inputSection dateTime" style="padding-top:20px; padding-bottom: 30px;">
			<?php
			$date_format_new = isset($webinar_data) && property_exists($webinar_data, 'date_format_custom_new') && $webinar_data->date_format_custom_new ? $webinar_data->date_format_custom_new : '';
			$date_format     = isset($webinar_data) && property_exists($webinar_data, 'date_format') && $webinar_data->date_format ? $webinar_data->date_format : get_option('date_format', 'F j, Y');
			$webinar_locale  = ( isset( $webinar_data->webinar_lang ) && ! empty( $webinar_data->webinar_lang ) ) ? $webinar_data->webinar_lang : determine_locale();
			$webinar_record  = WebinarignitionManager::webinarignition_get_webinar_record_by_id( $input_get['id'] );

			// Tobias 2026-09-07: the date/time FORMAT samples (the concrete "Einzelteile") are
			// participant-facing examples, so they render in the WEBINAR language like the preview
			// at the bottom — the surrounding labels (headings, Custom:, Kurz/Lang, Doku) stay in
			// the WP-standard user locale. Switch only around each date_i18n() and restore right
			// after; the WI textdomain is left untouched so no later label flips to the campaign
			// language. Month/weekday names come from the WP core pack (auto-installed since
			// Commit 969cb3c26/b09537520), so a missing pack no longer shows English months.
			$wi_demo_locale = '';
			if ( ! empty( $webinar_data->webinar_lang ) && class_exists( 'WebinarignitionManager' ) ) {
				$wi_demo_locale = WebinarignitionManager::webinarignition_resolve_participant_locale( (string) $webinar_data->webinar_lang );
			}
			$wi_fmt_demo = static function ( $fmt ) use ( $wi_demo_locale ) {
				if ( '' !== $wi_demo_locale && function_exists( 'switch_to_locale' ) && function_exists( 'restore_previous_locale' ) && get_locale() !== $wi_demo_locale ) {
					if ( switch_to_locale( $wi_demo_locale ) ) {
						$wi_out = date_i18n( $fmt );
						restore_previous_locale();
						return $wi_out;
					}
				}
				return date_i18n( $fmt );
			};

			if($webinar_locale === 'de_DE'){
				$date_formats = array( __('j. F Y', 'webinar-ignition'), 'Y-m-d', 'm/d/Y', 'd/m/Y' );
			}else{
				$date_formats = array( __('F j, Y', 'webinar-ignition'), 'Y-m-d', 'm/d/Y', 'd/m/Y' );
			}

			// Radio state for the stored date_format_custom_new (Tobias 2026-09-07):
			// - stored value is one of the presets                -> that preset radio is checked;
			// - any other NON-EMPTY stored value (the __WI_CUSTOM__ sentinel OR a concrete format
			//   such as the creation default "D, j. F Y")         -> the Custom radio is checked,
			//   with the full $date_format shown in the text field and the preview.
			// A stored concrete weekday format must NEVER be forced back onto a base preset: that
			// reset made a webinar created with the short-weekday default lose the weekday again
			// on the next save (the preview still showed "D, …", but the checked radio was the
			// base preset and the save wrote that base).
			// Legacy (A048): empty radio token but a stored $date_format -> keep the stored full
			// format as Custom too (a leading weekday survives); only fall back to the first
			// preset when nothing at all was stored.
			if ( '' === $date_format_new ) {
				$date_format_new = ( '' !== $date_format ) ? '__WI_CUSTOM__' : $date_formats[0];
			}
			$wi_custom_sentinel     = '__WI_CUSTOM__';
			$custom                 = ( $wi_custom_sentinel === $date_format_new ) || ! in_array( $date_format_new, $date_formats, true );
			$documentation_link_str = esc_html__( 'Documentation on date and time formatting', 'webinar-ignition' );
			$add_language_link_str  = esc_html__( 'Want to add a language?', 'webinar-ignition' );
			$default_date_format    = $date_formats[0];
			foreach ( $date_formats as $format ) {
				echo "\t<label><input type='radio' name='date_format_custom_new' value='" . esc_attr( $format ) . "'";
				if ( ! $custom && $date_format_new === $format ) {
					echo " checked='checked'";
				}
				echo ' /> <span class="date-time-text format-i18n">' . esc_html( $wi_fmt_demo( $format ) ) . '</span> <code>' . esc_html( $format ) . "</code></label><br/><br/>\n";
			}

			// Custom radio with sentinel value — checked when saved format is not a preset.
			echo "\t<label><input type='radio' name='date_format_custom_new' id='wi_date_format_custom_radio_new' value='" . esc_attr( $wi_custom_sentinel ) . "'";
			if ( $custom ) {
				echo " checked='checked'";
			}
			echo ' /> <span class="date-time-text date-time-custom-text">' . esc_html__( 'Custom:', 'webinar-ignition' ) . '</span>';
			echo '<input type="text" name="date_format_custom" id="date_format_custom" value="' . esc_attr( $date_format ) . '" class="float-right small-text" /></label>';
			echo '<br/><br/>';
			?>
			<?php
			$day_string = 'D';
				if ( isset( $webinar_data->day_string ) && ! empty( $webinar_data->day_string ) ) {
					$day_string = $webinar_data->day_string;
				}
				?>
			<input type="hidden" id="applang" value="<?php echo esc_attr( $webinar_locale ); ?>" />
			<input type="hidden" id="apptz" value="<?php echo esc_attr( wp_timezone_string() ); ?>" />
			<?php
			// A066: Tag-Button — replaces the old wi_show_day checkbox.
			// On click, once prepends D/l to Custom string, selects Custom radio, refreshes preview.
			$day_short_label = esc_html( $wi_fmt_demo( 'D' ) );
			$day_long_label  = esc_html( $wi_fmt_demo( 'l' ) );
			?>
			<div id="wi_show_day_wrap" style="margin-top:8px; display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
				<button type="button" id="wi_add_day_btn" class="button button-secondary" style="font-size:12px; padding:2px 10px; height:auto;">
					<?php
					printf(
						/* translators: %s = localized day abbreviation e.g. "Sa." */
						esc_html__( '+ Add day (%s)', 'webinar-ignition' ),
						'<span id="wi_day_string">' . esc_html( $day_short_label ) . '</span>'
					);
					?>
				</button>
				<div id="wi_day_string_input" style="display:inline-flex; gap:8px;">
					<label style="font-size:12px;">
						<input type="radio" name="day_string" value="D" data-string="<?php echo esc_attr( $wi_fmt_demo( 'D' ) ); ?>" <?php checked( 'D' === $day_string, true, true ); ?>>
						<?php esc_html_e( 'Short', 'webinar-ignition' ); ?>
					</label>
					<label style="font-size:12px;">
						<input type="radio" name="day_string" value="l" data-string="<?php echo esc_attr( $wi_fmt_demo( 'l' ) ); ?>" <?php checked( 'l' === $day_string, true, true ); ?>>
						<?php esc_html_e( 'Long', 'webinar-ignition' ); ?>
					</label>
				</div>
			</div>
			<br/>
			<?php
			// Hidden legacy radio kept for backward compat with JS that reads name="date_format".
			echo '<span style="display:none;"><input type="radio" checked name="date_format" id="date_format_custom_radio" value="' . esc_attr( $date_format ) . '" /></span>';
			echo '<p><strong>' . esc_html__( 'Preview:', 'webinar-ignition' ) . '</strong> <span id="date_format_preview" class="formatPreview">' . esc_html( $wi_fmt_demo( $date_format ) ) . '</span>' . "<span class='spinner'></span></p>\n";

			echo "\t<p class='date-time-doc'>" . '<a href="https://wordpress.org/support/article/formatting-date-and-time/" target="_blank" title="' . esc_attr( $documentation_link_str ) . '">' . esc_attr( $documentation_link_str ) . '</a>' . "</p>\n";
			echo "\t<p class='date-time-doc'>" . '<a href="https://webinarignition.tawk.help/article/add-language-to-webinarignition" title="' . esc_attr( $add_language_link_str ) . '" target="_blank">' . esc_attr( $add_language_link_str ) . '</a>' . "</p>\n";
			?>
		</div>
		<br clear="left">
	</div>
	<div class="editSection">
		<div class="inputTitle">
			<div class="inputTitleCopy"><?php echo esc_html__( 'Time Format', 'webinar-ignition' ); ?></div>
			<div class="inputTitleHelp"><?php echo esc_html__( 'Choose time format', 'webinar-ignition' ); ?></div>
		</div>
		<div class="inputSection dateTime" style="padding-top:20px; padding-bottom: 30px;">
		<?php
		if ( ! empty( $webinar_data->time_format ) && ( '12hour' === $webinar_data->time_format || '24hour' === $webinar_data->time_format ) ) { // old formats
			$webinar_data->time_format = get_option( 'time_format', 'H:i' );
		}

		$time_format  = ! empty( $webinar_data->time_format ) ? $webinar_data->time_format : get_option( 'time_format', 'H:i' );
		$time_formats = array( 'g:i a', 'g:i A', 'H:i' );
		$custom       = true;

		foreach ( $time_formats as $format ) {
			echo "\t<label><input type='radio' name='time_format' value='" . esc_attr( $format ) . "'";
			if ( $time_format === $format ) {
				echo " checked='checked'";
				$custom = false;
			}
			echo ' /> <span class="date-time-text format-i18n">' . esc_html( $wi_fmt_demo( $format ) ) . '</span> <code>' . esc_html( $format ) . "</code></label><br/><br/>\n";
		}

		echo '<label><input type="radio" name="time_format" id="time_format_custom_radio" value="' . esc_attr( $time_format ) . '"';
		checked( $custom );
		echo '/> <span class="date-time-text date-time-custom-text">' . esc_html__( 'Custom:', 'webinar-ignition' ) . '</span><input type="text" name="time_format_custom" id="time_format_custom" value="' . esc_attr( $time_format ) . '" class="float-right small-text" /></label>' .
				'<br/><br/>' .
				'<p class="inputTitleHelp" style="padding:0 0 10px;">' . esc_html__( 'Participants will see dates and times in this format on registration, thank-you, and emails.', 'webinar-ignition' ) . '</p>' .
				'<p><strong>' . esc_html__( 'Preview:', 'webinar-ignition' ) . '</strong> <span id="time_format_preview" class="formatPreview">' . esc_html( $wi_fmt_demo( $time_format ) ) . '</span>' .
				"<span class='spinner'></span>\n" . '</p>';
		?>
		</div>
		<br clear="left">
	</div>

<?php
	?>
	<p class="inputTitleHelp" style="padding:10px 0 20px;"><?php echo esc_html__( 'Participant times use each visitor\'s local timezone on registration and thank-you pages. The legacy Display Time Zone setting was removed.', 'webinar-ignition' ); ?></p>
	<input type="hidden" name="display_tz" value="no" />

		
</div>

<?php
if ( ! $wi_hide_eg_extra && ! webinarignition_is_auto( $webinar_data ) ) {
	webinarignition_display_edit_toggle(
		'edit-sign',
		esc_html__( 'Raw Optin Form Code -- 3rd Party Integration', 'webinar-ignition' ),
		'we_edit_raw_optin',
		esc_html__( 'This is a raw optin form that you can use to integrate this webinar with other landing pages / plugins... adv. users', 'webinar-ignition' )
	);
}
?>

<?php if ( ! $wi_hide_eg_extra ) : ?>
<div id="we_edit_raw_optin" class="we_edit_area">

	<div class="editSection">

		<div class="inputTitle">
			<div class="inputTitleCopy"><?php esc_html_e( 'Raw Optin Code', 'webinar-ignition' ); ?></div>
			<div class="inputTitleHelp"><?php esc_html_e( 'Integrate this page into a 3rd party page...', 'webinar-ignition' ); ?></div>
		</div>

		<div class="inputSection">

			<?php

				$raw_forms  = esc_html__( 'Full Name: ', 'webinar-ignition' ) . ' <input type="text" name="name"><br>'
								. esc_html__( 'Best Email: ', 'webinar-ignition' ) . ' <input type="text" name="email"><br>
                                                     <input type="hidden" name="campaignID" value="' . $input_get['id'] . '" >
                                                     <input type="submit" value="' . esc_html__( 'Register For Webinar', 'webinar-ignition' ) . '">';
				$raw_ar_code = '<form action="' . WEBINARIGNITION_URL . 'inc/lp/posted.php" method="post">' . $raw_forms . '</form>';

			?>

			<textarea name="raw_optin_code" id="raw_optin_code" class="inputTextarea elem">
				<?php echo wp_kses_post( $raw_ar_code ); ?>
			</textarea>

		</div>
		<br clear="left">

	</div>

	<?php
	webinarignition_display_info(
		esc_html__( 'Note: Raw Optin Code', 'webinar-ignition' ),
		__( 'This code can be used to integrate with other landing pages like OptimizePress, ListEruption, etc. <br><br>	When someone enters the form they get added to the webinar here, if you have sendgrid connected, they get an email and added to your sendgrid list. If you have an AR connected, they will also be added to the AR you setup.<br><br><b>** Note: Only <u>NAME & EMAIL</u> Are sent Over ** Your optin code must not require other fields to work properly or this may not work...</b>', 'webinar-ignition' )
	);
	?>
</div>
<?php endif; ?>


<?php
if ( ! $wi_hide_eg_extra ) :
webinarignition_display_edit_toggle(
	'cog',
	esc_html__( 'Registration Page Settings (JS / CSS) ', 'webinar-ignition' ),
	'we_edit_custom_lp',
	esc_html__( 'You can add custom Javascript OR CSS For Your Landing Page...', 'webinar-ignition' )
);
?>

<div id="we_edit_custom_lp" class="we_edit_area">
	<?php
if ( webinarignition_fs()->is__premium_only()  ){ 
	
		webinarignition_display_textarea(
			$input_get['id'],
			isset($webinar_data->custom_lp_js) ? $webinar_data->custom_lp_js : '',
			esc_html__( 'Custom JS', 'webinar-ignition' ),
			'custom_lp_js',
			esc_html__( 'This is an area for custom JS code you can add to the page, displayed in the HEAD tag...', 'webinar-ignition' ),
			' '
		);
		webinarignition_display_textarea(
			$input_get['id'],
			isset($webinar_data->custom_lp_css) ? $webinar_data->custom_lp_css : '',
			esc_html__( 'Custom CSS', 'webinar-ignition' ),
			'custom_lp_css',
			esc_html__( 'This is an area for custom CSS code you can add to the page...', 'webinar-ignition' ),
			''
		);
		?>
<?php
}else{
	include WEBINARIGNITION_PATH . 'templates/notices/pro-notice.php'; 
}
echo '</div>';
endif;
if ( ! $wi_hide_eg_extra ) :
webinarignition_display_edit_toggle(
	'info-sign',
	esc_html__( 'META Info - THANK YOU PAGE', 'webinar-ignition' ),
	'we_edit_lp_meta_info2',
	esc_html__( 'Custom Meta Information for your thank you page (will fall back to landing page meta info)...', 'webinar-ignition' )
);
?>

<div id="we_edit_lp_meta_info2" class="we_edit_area">

	<?php
	webinarignition_display_field(
		$input_get['id'],
		$webinar_data->meta_site_title_ty,
		esc_html__( 'Site Title', 'webinar-ignition' ),
		'meta_site_title_ty',
		esc_html__( 'This is the META Site Title', 'webinar-ignition' ),
		esc_html__( 'Ex: Awesome Webinar Training', 'webinar-ignition' )
	);

	webinarignition_display_field(
		$input_get['id'],
		$webinar_data->meta_desc_ty,
		esc_html__( 'Site Description', 'webinar-ignition' ),
		'meta_desc_ty',
		esc_html__( 'This is the META Description', 'webinar-ignition' ),
		esc_html__( 'e.g. Key takeaways...', 'webinar-ignition' )
	);
	?>

</div>
<?php endif; ?>

<?php
if ( ! $wi_hide_eg_extra ) :
webinarignition_display_edit_toggle(
	'cog',
	esc_html__( 'Custom Thank You Page Settings (JS / CSS) ', 'webinar-ignition' ),
	'we_edit_custom_ty',
	esc_html__( 'Edit your custom Javascript OR CSS for your thank you page...', 'webinar-ignition' )
);
?>

<div id="we_edit_custom_ty" class="we_edit_area">
	<?php
if ( webinarignition_fs()->is__premium_only()  ){ 
	
		webinarignition_display_textarea(
			$input_get['id'],
			isset($webinar_data->custom_ty_js) ? $webinar_data->custom_ty_js : '',
			esc_html__( 'Custom JS', 'webinar-ignition' ),
			'custom_ty_js',
			esc_html__( 'This is an area for custom JS code you can add to the page, displayed in the HEAD tag...', 'webinar-ignition' ),
			''
		);
		webinarignition_display_textarea(
			$input_get['id'],
			isset($webinar_data->custom_ty_css) ? $webinar_data->custom_ty_css : '',
			esc_html__( 'Custom CSS', 'webinar-ignition' ),
			'custom_ty_css',
			esc_html__( 'This is an area for custom CSS code you can add to the page...', 'webinar-ignition' ),
			''
		);
		?>
	
	<?php
}else{
	include WEBINARIGNITION_PATH . 'templates/notices/pro-notice.php'; 
}
echo '</div>';
endif;
if ( ! $wi_hide_eg_extra ) :
webinarignition_display_edit_toggle(
	'info-sign',
	esc_html__( 'META Info - WEBINAR PAGE', 'webinar-ignition' ),
	'we_edit_lp_meta_info3',
	esc_html__( 'Custom Meta Information for your webinar page (will fall back to landing page meta info)...', 'webinar-ignition' )
);
?>

<div id="we_edit_lp_meta_info3" class="we_edit_area">

	<?php
	webinarignition_display_field(
		$input_get['id'],
		$webinar_data->meta_site_title_webinar,
		esc_html__( 'Site Title', 'webinar-ignition' ),
		'meta_site_title_webinar',
		esc_html__( 'This is the META Site Title', 'webinar-ignition' ),
		esc_html__( 'Ex: Awesome Webinar Training', 'webinar-ignition' )
	);

	webinarignition_display_field(
		$input_get['id'],
		$webinar_data->meta_desc_webinar,
		esc_html__( 'Site Description', 'webinar-ignition' ),
		'meta_desc_webinar',
		esc_html__( 'This is the META Description', 'webinar-ignition' ),
		esc_html__( 'e.g. Key takeaways...', 'webinar-ignition' )
	);
	?>
</div>
<?php endif; ?>

<?php
if ( ! $wi_hide_eg_extra ) :
webinarignition_display_edit_toggle(
	'cog',
	esc_html__( 'Custom Webinar Page Settings (JS / CSS) ', 'webinar-ignition' ),
	'we_edit_custom_webinar',
	esc_html__( 'Edit custom Javascript OR CSS for your webinar page...', 'webinar-ignition' )
);
?>

<div id="we_edit_custom_webinar" class="we_edit_area">
	<?php
if ( webinarignition_fs()->is__premium_only()  ){ 
	
		webinarignition_display_textarea(
			$input_get['id'],
			isset($webinar_data->custom_webinar_js) ? $webinar_data->custom_webinar_js : '',
			esc_html__( 'Custom JS', 'webinar-ignition' ),
			'custom_webinar_js',
			esc_html__( 'This is an area for custom JS code you can add to the page, displayed in the HEAD tag...', 'webinar-ignition' ),
			''
		);
		webinarignition_display_textarea(
			$input_get['id'],
			isset($webinar_data->custom_webinar_css) ? $webinar_data->custom_webinar_css : '',
			esc_html__( 'Custom CSS', 'webinar-ignition' ),
			'custom_webinar_css',
			esc_html__( 'This is an area for custom CSS code you can add to the page...', 'webinar-ignition' ),
			''
		);
		?>
	
	<?php
}else{
	include WEBINARIGNITION_PATH . 'templates/notices/pro-notice.php'; 
}
echo '</div>';
endif;
if ( ! $wi_hide_eg_extra ) :
webinarignition_display_edit_toggle(
	'info-sign',
	esc_html__( 'META Info - REPLAY PAGE', 'webinar-ignition' ),
	'we_edit_lp_meta_info32',
	esc_html__( 'Custom Meta Information for your replay page (will fall back to landing page meta info)...', 'webinar-ignition' )
);
?>

<div id="we_edit_lp_meta_info32" class="we_edit_area">

	<?php
	webinarignition_display_field(
		$input_get['id'],
		isset($webinar_data->meta_site_title_replay) ? $webinar_data->meta_site_title_replay : '',
		esc_html__( 'Site Title', 'webinar-ignition' ),
		'meta_site_title_replay',
		esc_html__( 'This is the META Site Title', 'webinar-ignition' ),
		esc_html__( 'Ex: Awesome Webinar Training', 'webinar-ignition' )
	);

	webinarignition_display_field(
		$input_get['id'],
		isset($webinar_data->meta_desc_replay) ? $webinar_data->meta_desc_replay : '',
		esc_html__( 'Site Description', 'webinar-ignition' ),
		'meta_desc_replay',
		esc_html__( 'This is the META Description', 'webinar-ignition' ),
		esc_html__( 'e.g. Key takeaways...', 'webinar-ignition' )
	);
	?>
</div>
<?php endif; ?>

<?php
if ( ! $wi_hide_eg_extra ) :
webinarignition_display_edit_toggle(
	'cog',
	esc_html__( 'Custom Replay Page Settings (JS / CSS) ', 'webinar-ignition' ),
	'we_edit_custom_replay',
	esc_html__( 'Edit your custom Javascript OR CSS for your replay page...', 'webinar-ignition' )
);
?>

<div id="we_edit_custom_replay" class="we_edit_area">
	<?php
if ( webinarignition_fs()->is__premium_only()  ){ 
	
		webinarignition_display_textarea(
			$input_get['id'],
			isset($webinar_data->custom_replay_js) ? $webinar_data->custom_replay_js : '',
			esc_html__( 'Custom JS', 'webinar-ignition' ),
			'custom_replay_js',
			esc_html__( 'This is an area for custom JS code you can add to the page, displayed in the HEAD tag...', 'webinar-ignition' ),
			''
		);
		webinarignition_display_textarea(
			$input_get['id'],
			isset($webinar_data->custom_replay_css) ? $webinar_data->custom_replay_css : '',
			esc_html__( 'Custom CSS', 'webinar-ignition' ),
			'custom_replay_css',
			esc_html__( 'This is an area for custom CSS code you can add to the page...', 'webinar-ignition' ),
			''
		);
		?>
	
	<?php
}else{
	include WEBINARIGNITION_PATH . 'templates/notices/pro-notice.php'; 
}
echo '</div>';
endif;
if ( ! $wi_hide_eg_extra ) :
webinarignition_display_edit_toggle(
	'cog',
	esc_html__( 'Webinar Settings', 'webinar-ignition' ),
	'we_footer_code',
	esc_html__( 'Global Webinar Settings', 'webinar-ignition' )
);
?>

<div id="we_footer_code" class="we_edit_area">
	<?php
	webinarignition_display_textarea(
		$input_get['id'],
		isset($webinar_data->footer_code) ? $webinar_data->footer_code : '',
		esc_html__( 'Footer Code', 'webinar-ignition' ),
		'footer_code',
		esc_html__( 'Adds custom code at the end of the body tag.', 'webinar-ignition' ),
		''
	);
	webinarignition_display_textarea(
		$input_get['id'],
		isset($webinar_data->footer_code_ty) ? $webinar_data->footer_code_ty : '',
		esc_html__( 'Footer Code on Thank You page', 'webinar-ignition' ),
		'footer_code_ty',
		esc_html__( 'Adds custom code at the end of the body tag only to the thank you page.', 'webinar-ignition' ),
		''
	);
	?>
</div>
<?php endif; ?>

<?php
webinarignition_display_edit_toggle(
	'cog',
	esc_html__( 'Performance', 'webinar-ignition' ),
	'we_edit_performance',
	esc_html__( 'Increase performance at the cost of less features', 'webinar-ignition' )
);
?>

<div id="we_edit_performance" class="we_edit_area">
	<?php
	webinarignition_display_option(
		$input_get['id'],
		isset($webinar_data->live_stats) ? $webinar_data->live_stats : null,
		esc_html__( 'Live Stats', 'webinar-ignition' ),
		'live_stats',
		esc_html__( 'Disable live stats in case you are using other statistics system, and need to improve performance.', 'webinar-ignition' ),
		esc_html__( 'enabled', 'webinar-ignition' ) . ' [enabled], ' . esc_html__( 'disabled', 'webinar-ignition' ) . ' [hide]'
	);
	webinarignition_display_option(
		$input_get['id'],
		isset($webinar_data->wp_head_footer) ? $webinar_data->wp_head_footer : null,
		esc_html__( 'WP Head/Footer Integration', 'webinar-ignition' ),
		'wp_head_footer',
		esc_html__( 'Allows to other plugins to integrate custom scripts/style in WebinarIgnition pages', 'webinar-ignition' ),
		esc_html__( 'disabled', 'webinar-ignition' ) . '[disabled], ' . esc_html__( 'enabled', 'webinar-ignition' ) . ' [enabled]'
	);
	webinarignition_display_field(
		$input_get['id'],
		! empty( $webinar_data->asset_guard_allowed_plugins ) ? $webinar_data->asset_guard_allowed_plugins : '',
		esc_html__( 'Allowed Plugin Scripts in Webinar Room', 'webinar-ignition' ),
		'asset_guard_allowed_plugins',
		esc_html__( 'Third-party scripts are always blocked in the live webinar room and replay. Enter comma-separated plugin folder slugs or script handle prefixes to allow. The picker uses folder slugs; many plugins enqueue shorter handles (e.g. chaty for chaty-pro). WI core + WordPress core are always allowed.', 'webinar-ignition' ),
		esc_html__( 'Ex. chaty-pro, tawkto-live-chat, woocommerce, elementor', 'webinar-ignition' )
	);
	?>
	<div class="editSection wi-asset-guard-plugin-picker">
		<div class="inputTitle">
			<div class="inputTitleCopy"><?php esc_html_e( 'Active Plugins: click to allow', 'webinar-ignition' ); ?></div>
		</div>
		<div class="inputSection">
			<input type="text" id="wi-ag-plugin-search" class="inputField" placeholder="<?php esc_attr_e( 'Search plugins...', 'webinar-ignition' ); ?>" style="margin-bottom:8px;">
			<div id="wi-ag-plugin-list" style="max-height:220px;overflow-y:auto;border:1px solid #ddd;border-radius:4px;padding:4px;background:#fafafa;">
			<?php
			if ( ! function_exists( 'get_plugins' ) ) {
				require_once ABSPATH . 'wp-admin/includes/plugin.php';
			}
			$all_plugins    = get_plugins();
			$active_plugins = (array) get_option( 'active_plugins', array() );
			$current_val    = ! empty( $webinar_data->asset_guard_allowed_plugins ) ? $webinar_data->asset_guard_allowed_plugins : '';
			$current_list   = array_filter( array_map( 'trim', explode( ',', $current_val ) ) );

			foreach ( $active_plugins as $plugin_file ) {
				if ( ! isset( $all_plugins[ $plugin_file ] ) ) {
					continue;
				}
				$slug = dirname( $plugin_file );
				if ( '.' === $slug ) {
					$slug = basename( $plugin_file, '.php' );
				}
				if ( 0 === strpos( $slug, 'webinarignition' ) ) {
					continue;
				}
				$name       = esc_html( $all_plugins[ $plugin_file ]['Name'] );
				$prefix     = esc_attr( $slug );
				$is_allowed = in_array( $slug, $current_list, true );
				$btn_class  = $is_allowed ? 'button-primary' : 'button-secondary';
				$btn_label  = $is_allowed ? '✓' : '+';
				?>
				<div class="wi-ag-row" data-slug="<?php echo esc_attr( $prefix ); ?>" data-name="<?php echo esc_attr( strtolower( $name ) ); ?>" style="display:flex;align-items:center;justify-content:space-between;padding:4px 8px;border-bottom:1px solid #eee;">
					<span style="flex:1;font-size:13px;"><?php echo esc_html( $name ); ?> <code style="font-size:11px;color:#888;"><?php echo esc_html( $prefix ); ?></code></span>
					<button type="button" class="button <?php echo esc_attr( $btn_class ); ?> wi-ag-toggle" data-prefix="<?php echo esc_attr( $prefix ); ?>" style="min-width:32px;padding:0 8px;line-height:24px;height:26px;"><?php echo esc_html( $btn_label ); ?></button>
				</div>
				<?php
			}
			?>
			</div>
		</div>
		<br clear="left">
	</div>
	<script>
	(function(){
		var $input  = document.getElementById('asset_guard_allowed_plugins');
		var $search = document.getElementById('wi-ag-plugin-search');
		var $list   = document.getElementById('wi-ag-plugin-list');
		if (!$input || !$list) return;

		function getList() {
			return $input.value.split(',').map(function(s){return s.trim();}).filter(Boolean);
		}
		function setList(arr) {
			$input.value = arr.join(', ');
		}

		$list.addEventListener('click', function(e) {
			var btn = e.target.closest('.wi-ag-toggle');
			if (!btn) return;
			var prefix = btn.getAttribute('data-prefix');
			var list   = getList();
			var idx    = list.indexOf(prefix);
			if (idx > -1) {
				list.splice(idx, 1);
				btn.textContent = '+';
				btn.className = btn.className.replace('button-primary','button-secondary');
			} else {
				list.push(prefix);
				btn.textContent = '\u2713';
				btn.className = btn.className.replace('button-secondary','button-primary');
			}
			setList(list);
		});

		if ($search) {
			$search.addEventListener('input', function() {
				var q    = this.value.toLowerCase();
				var rows = $list.querySelectorAll('.wi-ag-row');
				for (var i = 0; i < rows.length; i++) {
					var name = rows[i].getAttribute('data-name') || '';
					var slug = rows[i].getAttribute('data-slug') || '';
					rows[i].style.display = (!q || name.indexOf(q) > -1 || slug.indexOf(q) > -1) ? '' : 'none';
				}
			});
		}
	})();
	</script>
</div>

<?php
webinarignition_display_edit_toggle(
	'play-circle',
	esc_html__( 'Live Console', 'webinar-ignition' ),
	'we_live_console_settings',
	esc_html__( 'Settings for customising live console', 'webinar-ignition' )
);
?>

	<div id="we_live_console_settings" class="we_edit_area">
		<?php
		if ( isset( $webinar_data->webinar_date ) && webinarignition_is_auto( $webinar_data ) ) {

		} else {
			webinarignition_display_field(
				$input_get['id'],
				! empty( $webinar_data->live_dash_url ) ? $webinar_data->live_dash_url : '',
				esc_html__( 'Meeting room URL', 'webinar-ignition' ),
				'live_dash_url',
				esc_html__( 'Your own room if you bring one (Zoom, Teams, any link). Leave it empty and the button opens the built-in chat about meetings and streaming.', 'webinar-ignition' ),
				esc_html__( 'Ex. https://zoom.us/j/123456789', 'webinar-ignition' )
			);

			webinarignition_display_field(
				$input_get['id'],
				! empty( $webinar_data->live_dash_btn_text ) ? $webinar_data->live_dash_btn_text : esc_html( wi_meeting_help_button_label() ),
				esc_html__( 'Button text for the meeting room', 'webinar-ignition' ),
				'live_dash_btn_text',
				esc_html__( 'This is what the button says in the live console, and it opens the built-in chat about meetings and streaming.', 'webinar-ignition' ),
				esc_html__( 'Ex. Built in: meetings and streaming', 'webinar-ignition' )
			);
		}//end if
		webinarignition_display_field_image_upd(
			$input_get['id'],
			isset( $webinar_data->live_console_logo ) ? $webinar_data->live_console_logo : '',
			esc_html__( 'Live Console Logo URL', 'webinar-ignition' ),
			'live_console_logo',
			esc_html__( 'Update default Webinarignition logo here...', 'webinar-ignition' ),
			esc_html__( 'http://yoursite.com/background-image.png', 'webinar-ignition' )
		);

		webinarignition_display_wpeditor_media(
			$input_get['id'],
			isset( $webinar_data->live_console_footer_area_content ) ? $webinar_data->live_console_footer_area_content : '<p>' . esc_html__( 'Live Console For WebinarIgnition - All Rights Reserved', 'webinar-ignition' ) . ' @ {{currentYear}}</p>',
			esc_html__( 'Footer Area Content', 'webinar-ignition' ),
			'live_console_footer_area_content',
			/* translators: %s placeholder is used to display the current year in the footer. */
			sprintf( esc_html__( 'Add some HTML content on the bottom of your live console page. Use %s placeholder if you want to show current year in your footer.', 'webinar-ignition' ), '{{currentYear}}' ),
			'content'
		);

		webinarignition_display_textarea(
			$input_get['id'],
			isset( $webinar_data->live_console_footer_code ) ? $webinar_data->live_console_footer_code : '',
			esc_html__( 'Footer Code', 'webinar-ignition' ),
			'live_console_footer_code',
			esc_html__( 'Adds custom code at the end of the body tag in live console page.', 'webinar-ignition' ),
			''
		);
		?>
	</div>

</div>
