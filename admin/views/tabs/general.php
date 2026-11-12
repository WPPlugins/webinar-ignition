<?php 
if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly

/**
 * Renders the contents of the settings submenu page
 *
 * @since    2.2.7     *
 */

?>
<div class="wrap">
		<h1><?php echo esc_attr__( 'WebinarIgnition Settings', 'webinar-ignition' ); ?></h1>
		<?php require_once WEBINARIGNITION_PATH . 'admin/views/setting_tabs.php'; ?>

		<div id="webinarignition-settings-tab" class="container wrap"
		style="float: left;border: 1px solid #ccd0d4;box-shadow: 0 1px 1px rgba(0,0,0,.04); background: #fff">
		<div class="row">
		<div class="col-xs-12">
		<form id="general_settings" action="" class="form-horizontal" method="post">
		<h4 style="margin-top:45px; margin-bottom:25px; font-weight:bold;"><?php esc_attr_e( 'General Settings', 'webinar-ignition' ); ?></h4>

		<p><?php esc_attr_e( 'Like the plugin? Become our ambassador and earn cash! Refer new customers to WebinarIgnition by showing the branding on your footer and earn 40% commission on each successful sale you refer! You can sign up for an affiliate link', 'webinar-ignition' ); ?>
		<a href="<?php echo esc_attr( admin_url( 'admin.php' ) ); ?>?page=webinarignition-dashboard-affiliation"><b><?php esc_attr_e( 'here', 'webinar-ignition' ); ?></b></a>.
		</p>

		<br>

		<?php if ( ! empty( $statusCheck->account_url ) ) : ?>

		<div class="form-group">
		<label class="col-sm-3 control-label"><?php esc_attr_e( 'Footer text', 'webinar-ignition' ); ?></label>
		<div class="col-sm-9">
	
		<?php
		$translated_string = sprintf(
			// translators: %1$s is the privacy policy, %2$s is the imprint, %3$s is the year, %4$s is the site title.
			esc_html__( '%1$s | %2$s | © Copyright %3$s %4$s', 'webinar-ignition' ),
			esc_html__( 'Privacy Policy', 'webinar-ignition' ),
			esc_html__( 'Imprint', 'webinar-ignition' ),
			gmdate( 'Y' ),
			get_bloginfo( 'name' )
		);
		?>
		<?php
		$editor_settings = array(
			'wpautop' => false,
			'teeny' => true,
			'media_buttons' => false,
			'textarea_rows' => 4,
			'tinymce' => array(
				'height' => '150px',
				'toolbar1' => 'bold,italic,underline,link,unlink',
				'toolbar2' => '',
			),
		);
		
		$footer_text_content = ! empty( $webinarignition_footer_text ) ? stripcslashes( $webinarignition_footer_text ) : stripcslashes( sprintf( '%s | %s | %s %s', '{privacy_policy}', '{imprint}', '{year}', '{site_title}' ) );
		?>
		<?php wp_editor( $footer_text_content, 'webinarignition_footer_text', $editor_settings ); ?>
		<span
		class="help-block"><?php esc_attr_e( 'The text to appear in the footer of all WebinarIgnition pages and emails. Available placeholders: ', 'webinar-ignition' ); ?>{site_title}, {year}, {imprint}, {privacy_policy}, {site_description}</span>
		<span
		class="help-block"><?php esc_attr_e( 'To display the footer please copy this shortcode', 'webinar-ignition' ); ?><code>[webinarignition_footer]</code></span>
		</div>
		</div>

		<?php else : ?>

		<div class="form-group">
		<label class="col-sm-3 control-label"><?php esc_attr_e( 'Footer text', 'webinar-ignition' ); ?></label>
		<div class="col-sm-9">
		<textarea name="webinarignition_footer_text" id="webinarignition_footer_text"
		style="width:100%; height: 75px;" class=""
		placeholder="{site_title} | © Copyright {year} All rights reserved. {imprint} - {privacy_policy} {site_description}"><?php echo ! empty( $webinarignition_footer_text ) ? esc_html( $webinarignition_footer_text ) : '{site_title} | © Copyright {year} All rights reserved. {imprint} - {privacy_policy} {site_description}'; ?></textarea>
		<span
		class="help-block"><?php esc_attr_e( 'The text to appear in the footer of all WebinarIgnition pages and emails. Available placeholders:', 'webinar-ignition' ); ?> {site_title}, {year}, {imprint}, {privacy_policy}, {site_description}</span>
		<span
		class="help-block"><?php esc_attr_e( 'To display the footer please copy this shortcode', 'webinar-ignition' ); ?><code>[webinarignition_footer]</code></span>
		</div>
		</div>

		<?php endif; ?>

		<div class="form-group" style="display:none" aria-hidden="true">
			<label
			class="col-sm-3 control-label"><?php esc_attr_e( 'Footer Text color', 'webinar-ignition' ); ?></label>
			<div class="col-sm-9">
			<input type="hidden"
			name="webinarignition_footer_text_color"
			value="<?php echo ! empty( $webinarignition_footer_text_color ) ? esc_attr( $webinarignition_footer_text_color ) : '#3f3f3f'; ?>">
			<span class="help-block"><?php esc_attr_e( 'Deprecated: footer text color follows global/scene colors and stays readable automatically.', 'webinar-ignition' ); ?></span>
			</div>
		</div>


		<?php
		$wi_is_block_theme   = wp_is_block_theme();
		$wi_styles_url       = function_exists( 'wi_get_site_editor_global_styles_url' ) ? wi_get_site_editor_global_styles_url() : admin_url( 'site-editor.php?p=' . rawurlencode( '/styles' ) );
		$wi_latest_reg_url   = function_exists( 'wi_get_site_editor_latest_registration_url' ) ? wi_get_site_editor_latest_registration_url() : '';
		?>
		<div class="form-group">
			<label for="webinarignition_use_grid_custom_color" class="col-sm-3 control-label">
				<?php
				if ( $wi_is_block_theme ) {
					esc_html_e( 'Change Global Colors', 'webinar-ignition' );
				} else {
					esc_html_e( 'Change the color of all webinar pages and grid view', 'webinar-ignition' );
				}
				?>
			</label>
			<div class="col-sm-9">
				<a href="<?php echo esc_url( $wi_styles_url ); ?>" class="btn btn-primary" target="_blank" rel="noopener noreferrer" style="text-decoration: none;">
					<?php esc_html_e( 'Global colors (Site Editor → Styles)', 'webinar-ignition' ); ?>
				</a>
				<?php if ( $wi_is_block_theme && $wi_latest_reg_url !== '' ) : ?>
				<a href="<?php echo esc_url( $wi_latest_reg_url ); ?>" class="btn btn-default" target="_blank" rel="noopener noreferrer" style="text-decoration: none; margin-left: 8px;">
					<?php esc_html_e( 'Latest registration page in Site Editor', 'webinar-ignition' ); ?>
				</a>
				<?php endif; ?>
				<p class="help-block" style="margin-top: 10px;">
					<?php
					if ( $wi_is_block_theme ) {
						esc_html_e( 'Use “Global colors” for palette changes that apply to webinar pages and the grid. Open the latest registration page to preview the layout, then adjust colors in the Styles sidebar. Footer legal text uses these colors and keeps itself readable.', 'webinar-ignition' );
					} else {
						esc_html_e( 'Use “Global colors” for palette changes that apply to webinar pages and the grid. Footer legal text uses these colors and keeps itself readable.', 'webinar-ignition' );
					}
					?>
				</p>
			</div>
		</div>
		



				<?php 
			/*
			<?php if ( ! empty( $latest_webinar_permalink ) ) : ?>
				<div class="form-group">
					<div class="col-sm-offset-3 col-sm-9">
						<p>
							<a target="_blank"
							href="<?php echo esc_attr( $latest_webinar_permalink ); ?>">
								<?php esc_attr_e( 'Click here to preview your webinar page template', 'webinar-ignition' ); ?>
							</a>.
						</p>
					</div>
				</div>
			<?php endif; ?>
			*/
			?>

		<div id="branding_settings">
			<div class="form-group">
				<label
					class="col-sm-3 control-label"><?php esc_attr_e( 'Show WebinarIgnition branding?', 'webinar-ignition' ); ?></label>
				<div class="col-sm-9">
					<input
						type="checkbox"
						class="form-control"
						id="webinarignition_show_footer_branding"
						name="webinarignition_show_footer_branding"
						<?php echo ! empty( $webinarignition_show_footer_branding ) ? 'checked' : ''; ?>
					>
					<span class="help-block"><?php esc_attr_e( 'You can optionally show this text on your WebinarIgnition pages and emails. Useful for affiliate marketing.', 'webinar-ignition' ); ?></span>
				</div>
			</div>
			<div id="show_hide_branding_settings"
				style="display:<?php echo empty( $webinarignition_show_footer_branding ) ? 'none' : 'block'; ?>">
			<div class="form-group">
			<label
				class="col-sm-3 control-label"><?php esc_attr_e( 'Branding Copy', 'webinar-ignition' ); ?></label>
			<div class="col-sm-9">
				<?php echo ! empty( $webinarignition_branding_copy ) ? esc_html( $webinarignition_branding_copy ) : esc_attr__( 'Webinar Powered By WebinarIgnition', 'webinar-ignition' ); ?>
				<input type="hidden" name="webinarignition_branding_copy" value="<?php echo ! empty( $webinarignition_branding_copy ) ? esc_html( $webinarignition_branding_copy ) : esc_attr__( 'Webinar Powered By WebinarIgnition', 'webinar-ignition' ); ?>">
				<br>
				<span
					class="help-block"><?php esc_attr_e( 'This is what the link says for WebinarIgnition to your affiliate link... "Webinar Powered By WebinarIgnition" text is necessary to available free registrations upto 100.', 'webinar-ignition' ); ?></span>
			</div>
		</div>

		<div class="form-group" style="display:none" aria-hidden="true">
			<label
				class="col-sm-3 control-label"><?php esc_attr_e( 'Branding Background color', 'webinar-ignition' ); ?></label>
			<div class="col-sm-9">
				<input type="hidden"
					name="webinarignition_branding_background_color"
					value="<?php echo ! empty( $webinarignition_branding_background_color ) ? esc_attr( $webinarignition_branding_background_color ) : '#000000'; ?>">
				<span
					class="help-block"><?php esc_attr_e( 'Deprecated: legal and branding footer text now share scene contrast on the page background. This value is kept only for email/legacy.', 'webinar-ignition' ); ?></span>
			</div>
		</div>

		<div class="form-group">
			<label
				class="col-sm-3 control-label"><?php esc_attr_e( 'Show WebinarIgnition logo in footer?', 'webinar-ignition' ); ?></label>
			<div class="col-sm-9">
				<div class="row">
					<div class="col-sm-9">
						<input type="checkbox" class="form-control"
							id="show_webinarignition_footer_logo"
							name="show_webinarignition_footer_logo"
							value="1" <?php echo ! empty( $show_webinarignition_footer_logo ) ? 'checked' : ''; ?>>
						<span
							class="help-block"><?php esc_attr_e( "You can optionally show WebinarIgnition's logo in your email footer as part of the branding", 'webinar-ignition' ); ?></span>
					</div>
				</div>
			</div>
		</div>

		<?php if ( ! empty( $statusCheck->account_url ) ) : ?>

		<div class="form-group">
			<label
				class="col-sm-3 control-label"><?php esc_attr_e( 'Your Affiliate Link', 'webinar-ignition' ); ?></label>
			<div class="col-sm-9">
				<input type="text" class="form-control" name="webinarignition_affiliate_link"
					id="webinarignition_affiliate_link"
					value="<?php echo ! empty( $webinarignition_affiliate_link ) ? esc_html( $webinarignition_affiliate_link ) : 'https://webinarignition.com/'; ?>">
				<span
					class="help-block"><?php esc_attr_e( 'Your freemius affiliate link if you want to earn money from this branding. This can be used in your webinar reminder emails and in email answers to attendee questions.', 'webinar-ignition' ); ?></span>
			</div>
		</div>
	<?php else : ?>
	<div class="form-group">
		<label
			class="col-sm-3 control-label"><?php esc_attr_e( 'Your Affiliate Link', 'webinar-ignition' ); ?></label>
		<div class="col-sm-9">
			<a href="/wp-admin/admin.php?page=webinarignition-dashboard-affiliation">
				<button type="button"
					class="btn btn-primary"><?php esc_attr_e( 'Yes, show more!', 'webinar-ignition' ); ?></button>
			</a>
			<span
				class="help-block"><?php esc_attr_e( 'Please activate freemius to join the affiliate program and to avoid page with "Sorry, you are not allowed to access this page."', 'webinar-ignition' ); ?></span>
		</div>
	</div>
<?php endif; ?>
</div>
<div class="form-group">
	<label
		class="col-sm-3 control-label"><?php esc_attr_e( 'Auto Clean Log Database?', 'webinar-ignition' ); ?></label>
	<div class="col-sm-9">
		<input type="checkbox" class="form-control" id="webinarignition_auto_clean_log_db"
			name="webinarignition_auto_clean_log_db"
			value="1" <?php echo ! empty( $webinarignition_auto_clean_log_db ) ? 'checked' : ''; ?>>
		<span class="help-block">
			<?php esc_attr_e( 'WebinarIgnition can automatically delete notification logs older than 14 days', 'webinar-ignition' ); ?>
		</span>
	</div>
</div>
<div class="form-group">
	<label
		class="col-sm-3 control-label"><?php esc_html_e( 'Post-registration participant session', 'webinar-ignition' ); ?></label>
	<div class="col-sm-9">
		<input type="checkbox" class="form-control" id="webinarignition_registration_auto_login"
			name="webinarignition_registration_auto_login"
			value="1" <?php checked( 1 === absint($webinarignition_registration_auto_login), true ); ?>>
		<span class="help-block">
			<?php esc_html_e( 'Runs WebinarIgnition’s post-registration session (thank-you / room access hooks). Leave enabled for normal funnels.', 'webinar-ignition' ); ?>
			<br>
			<?php esc_html_e( 'Registrants are remembered with signed cookies (no WordPress subscriber accounts). Returning visitors are recognized site-wide for registration prefill and webinar grid status.', 'webinar-ignition' ); ?>
		</span>
	</div>
</div>
<div class="form-group">
	<label
		class="col-sm-3 control-label"><?php esc_attr_e( 'Enable HoneyPot bot catcher field?', 'webinar-ignition' ); ?></label>
	<div class="col-sm-9">
		<input type="checkbox" class="form-control" id="webinarignition_enable_honeypot_field"
			name="webinarignition_enable_honeypot_field"
			value="1" <?php checked( 1 === absint($webinarignition_enable_honeypot_field), true ); ?>>
		<span class="help-block">
			<?php esc_attr_e( 'It checks for bot submissions and clics on registration and stop registration of suspected bot', 'webinar-ignition' ); ?><br>
		</span>
	</div>
</div>
<div class="form-group">
	<label
		class="col-sm-3 control-label"><?php esc_html_e( 'Cloudflare Turnstile (bot check)', 'webinar-ignition' ); ?></label>
	<div class="col-sm-9">
		<input type="text" class="form-control" id="webinarignition_turnstile_site_key"
			name="webinarignition_turnstile_site_key" placeholder="<?php esc_attr_e( 'Site Key', 'webinar-ignition' ); ?>"
			value="<?php echo esc_attr( get_option( 'webinarignition_turnstile_site_key', '' ) ); ?>" style="margin-bottom:8px;">
		<input type="password" class="form-control" id="webinarignition_turnstile_secret_key"
			name="webinarignition_turnstile_secret_key" placeholder="<?php esc_attr_e( 'Secret Key', 'webinar-ignition' ); ?>"
			value="<?php echo esc_attr( get_option( 'webinarignition_turnstile_secret_key', '' ) ); ?>" autocomplete="off">
		<span class="help-block">
			<?php
			printf(
				/* translators: %s: link to Cloudflare Turnstile signup */
				esc_html__( 'Checks each visitor once, invisibly, before they submit the registration form. Leave both fields empty to keep it off. %s', 'webinar-ignition' ),
				'<a href="https://dash.cloudflare.com/?to=/:account/turnstile" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Get free keys from Cloudflare', 'webinar-ignition' ) . '</a>'
			);
			?><br>
			<?php esc_html_e( 'If the check itself cannot be reached, registration still goes through. It only stops answering bots, it never locks out real visitors.', 'webinar-ignition' ); ?>
			<?php
			$wi_turnstile_outage_count = (int) get_option( 'webinarignition_turnstile_outage_count', 0 );
			if ( $wi_turnstile_outage_count > 0 ) :
				$wi_turnstile_outage_last = get_option( 'webinarignition_turnstile_outage_last', array() );
				?>
				<br>
				<?php
				printf(
					/* translators: 1: outage count, 2: human-readable date/time */
					esc_html__( 'The check was unreachable %1$d time(s); the last was %2$s. Registrations went through anyway.', 'webinar-ignition' ),
					$wi_turnstile_outage_count,
					esc_html( isset( $wi_turnstile_outage_last['time'] ) ? gmdate( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $wi_turnstile_outage_last['time'] ) : '-' )
				);
				?>
			<?php endif; ?>
		</span>
	</div>
</div>
<div class="form-group">
	<label
		class="col-sm-3 control-label"><?php esc_attr_e( 'Auto Login Registration shortcode', 'webinar-ignition' ); ?></label>
	<div class="col-sm-9">
		<input type="text" class="form-control" id="webinarignition_registration_shortcode"
			name="webinarignition_registration_shortcode"
			value="<?php echo esc_html($webinarignition_registration_shortcode); ?>" >
		<span class="help-block">
			<?php 
			printf(
				/* translators: %s: Link to the documentation */
				esc_html__( 'Shortcode to show the login and signup option with social media. %s', 'webinar-ignition' ),
				'<a href="https://webinarignition.tawk.help/article/social-webinar-registration" target="_blank">' . esc_html__( 'See details here', 'webinar-ignition' ) . '</a>'
			);?><br>
		</span>
	</div>
</div>
<div class="form-group">
	<label class="col-sm-3 control-label"><?php esc_html_e( 'Troubleshooting', 'webinar-ignition' ); ?></label>
	<div class="col-sm-9">
		<p class="help-block">
			<?php esc_html_e( 'If the browser console shows JavaScript errors mentioning your_user_id or Hotjar identify(), that comes from your site’s Hotjar / Google Tag Manager snippet. Not from WebinarIgnition’s cookie options. Fix or remove the snippet in GTM or your theme, or define a real user id variable before Hotjar runs.', 'webinar-ignition' ); ?>
		</p>
	</div>
</div>

<div class="form-group">
	<label class="col-sm-3 control-label"><?php esc_html_e( 'Email verification', 'webinar-ignition' ); ?></label>
	<div class="col-sm-9">
		<input type="checkbox" 
		       class="form-control" 
		       id="webinarignition_email_verification"
		       name="webinarignition_email_verification"
		       value="1" 
		       <?php checked( 1, absint( $webinarignition_email_verification ) ); ?>>
		<span class="help-block">
			<?php
			esc_html_e( 'Off: no code at registration, except when the address already has a WordPress account. On: a code for every registration. A single webinar can override this.', 'webinar-ignition' );
			?>
		</span>
	</div>
</div>
<div class="form-group">
	<label for="webinarignition_email_verification_template" class="col-sm-3 control-label">
		<?php esc_attr_e( 'Verification email template', 'webinar-ignition' ); ?>
	</label>
	<div class="col-sm-9">
	<?php
		wp_editor(
			stripcslashes( $webinarignition_email_verification_template ),
			'webinarignition_email_verification_template',
			array(
				'wpautop'       => true,
				'teeny'         => false,
				'textarea_name' => 'webinarignition_email_verification_template',
				'tinymce'       => array(
					'height' => '180', // the height of the editor
				),
			)
		);
		?>
	<span class="help-block">
		<?php
		printf(
			/* translators: %s: Placeholder for verification code */
			esc_html__( 'Include %s placeholder in template, otherwise template will be switched to the default one.', 'webinar-ignition' ),
			'{VERIFICATION_CODE}'
		);
		?>
	</span>
</div>
</div>
<div class="form-group">
	<label
		class="col-sm-3 control-label"><?php esc_attr_e( 'Hide top admin bar from webinar pages?', 'webinar-ignition' ); ?></label>
	<div class="col-sm-9">
		<input type="checkbox" class="form-control" id="webinarignition_hide_top_admin_bar"
			name="webinarignition_hide_top_admin_bar"
			value="1" <?php checked( 1 === absint($webinarignition_hide_top_admin_bar), true ); ?>>
		<span class="help-block">
			<?php esc_attr_e( 'Enable to hide admin bar for logged-in users from webinar pages. Users with administrator role can still see it.', 'webinar-ignition' ); ?>
		</span>
	</div>
</div>
<div class="form-group">
	<label
		class="col-sm-3 control-label"><?php esc_attr_e( 'Enable realtime relay (WebSocket) for the live webinar room?', 'webinar-ignition' ); ?></label>
	<div class="col-sm-9">
		<input type="checkbox" class="form-control" id="webinarignition_enable_third_party_server"
			name="webinarignition_enable_third_party_server"
			value="1" <?php checked( 1 === absint(get_option('webinarignition_enable_third_party_server', 1)), true ); ?>>
		<span class="help-block">
			<?php esc_html_e( 'Uses a lightweight relay for impulses your WordPress server should not carry alone. Live CTA updates, chat/Q&A refresh signals, and similar events. Browsers use a WebSocket so traffic and load spike only when an impulse happens, instead of constant heavy polling against your site.', 'webinar-ignition' ); ?>
		</span>
	</div>
</div>
<div class="form-group">
	<label
		class="col-sm-3 control-label"><?php esc_attr_e( 'Send live Q&A refresh ticks through the relay (when relay above is on)?', 'webinar-ignition' ); ?></label>
	<div class="col-sm-9">
		<input type="checkbox" class="form-control" id="webinarignition_node_push_questions"
			name="webinarignition_node_push_questions"
			value="1" <?php checked( 1 === absint( get_option( 'webinarignition_node_push_questions', 1 ) ), true ); ?>>
		<span class="help-block">
			<?php esc_html_e( 'When enabled, WordPress sends only a minimal webinar id tick to the relay so participant browsers refetch Q&A from your site. If disabled, the room keeps using ordinary polling only.', 'webinar-ignition' ); ?>
		</span>
	</div>
</div>
<?php
$wi_node_capacity = function_exists( 'wi_node_get_capacity_guidance' ) ? wi_node_get_capacity_guidance() : null;
if ( is_array( $wi_node_capacity ) ) :
	$wi_node_health = isset( $wi_node_capacity['node_health'] ) && is_array( $wi_node_capacity['node_health'] ) ? $wi_node_capacity['node_health'] : array();
	$wi_node_ok     = ! empty( $wi_node_health['available'] );
	?>
<div class="form-group">
	<label class="col-sm-3 control-label"><?php esc_html_e( 'Live room capacity guidance', 'webinar-ignition' ); ?></label>
	<div class="col-sm-9">
		<div style="border:1px solid #ccd0d4;border-left:4px solid <?php echo $wi_node_ok ? '#2e7d32' : '#d63638'; ?>;padding:12px 14px;background:#fff;max-width:760px;">
			<strong><?php echo esc_html( $wi_node_capacity['tier'] ); ?></strong>
			<p style="margin:6px 0 0;"><?php echo esc_html( $wi_node_capacity['summary'] ); ?></p>
			<ul style="margin:8px 0 0 18px;list-style:disc;">
				<li><?php echo esc_html( $wi_node_capacity['measured_node'] ); ?></li>
				<li><?php echo esc_html( $wi_node_capacity['wordpress_warning'] ); ?></li>
				<li>
					<?php
					printf(
						/* translators: %s: relay health message */
						esc_html__( 'WordPress relay check: %s', 'webinar-ignition' ),
						esc_html( isset( $wi_node_health['message'] ) ? $wi_node_health['message'] : '' )
					);
					?>
				</li>
			</ul>
			<p class="description" style="margin:8px 0 0;">
				<?php esc_html_e( 'For large live webinars, keep the realtime relay enabled and use WordPress polling as fallback only.', 'webinar-ignition' ); ?>
			</p>
		</div>
	</div>
</div>
<?php endif; ?>
</div>


<div class="form-group">
	<label class="col-sm-3 control-label"><?php esc_attr_e( 'Usage insights', 'webinar-ignition' ); ?></label>
	<div class="col-sm-9">
		<label>
			<input type="checkbox" name="wi_usage_insights_enabled" value="1" <?php checked( ! (int) get_option( 'wi_usage_insights_opt_out', 0 ) ); ?>>
			<?php esc_html_e( 'Send WebinarIgnition usage insights (product activity only, no participant data)', 'webinar-ignition' ); ?>
		</label>
		<span class="help-block"><?php esc_html_e( 'Helps us offer setup help while you build. You can also turn this off under Plugins → WebinarIgnition → Opt Out → Optional → WebinarIgnition usage insights.', 'webinar-ignition' ); ?></span>
	</div>
</div>

<div class="form-group">
	<label class="col-sm-3 control-label"><?php esc_attr_e( 'Emoji images', 'webinar-ignition' ); ?></label>
	<div class="col-sm-9">
		<label>
			<input type="checkbox" name="wi_disable_emoji_images" value="1" <?php checked( 'on' === get_option( 'wi_disable_emoji_images', '' ) ); ?>
				<?php disabled( defined( 'WI_DISABLE_EMOJI_IMAGES' ) ); ?>>
			<?php esc_html_e( 'Stop WordPress from loading emoji images from an external server (whole site)', 'webinar-ignition' ); ?>
		</label>
		<span class="help-block">
			<?php esc_html_e( 'WordPress normally replaces emoji characters with small images fetched from a content delivery network. Switch this on and emoji are drawn by the device instead, with nothing loaded from outside. WebinarIgnition\'s own screens never use those images either way, so leave this off unless you want it to apply to your whole site.', 'webinar-ignition' ); ?>
			<?php if ( defined( 'WI_DISABLE_EMOJI_IMAGES' ) ) : ?>
				<br><em><?php esc_html_e( 'Currently set in wp-config.php (WI_DISABLE_EMOJI_IMAGES), so this checkbox is read-only.', 'webinar-ignition' ); ?></em>
			<?php endif; ?>
		</span>
	</div>
</div>

<div class="form-group">
	<label class="col-sm-3 control-label"><?php esc_attr_e( 'Emojis in AI copy', 'webinar-ignition' ); ?></label>
	<div class="col-sm-9">
		<label>
			<input type="checkbox" name="wi_agent_emojis_enabled" value="1" <?php checked( function_exists( 'wi_agent_emojis_enabled' ) && wi_agent_emojis_enabled() ); ?>
				<?php disabled( defined( 'WI_AGENT_EMOJIS_ENABLED' ) ); ?>>
			<?php esc_html_e( 'Let the AI assistant add subtle emojis to webinar titles, emails and pages', 'webinar-ignition' ); ?>
		</label>
		<span class="help-block">
			<?php esc_html_e( 'Controls whether the AI assistant may write emoji into participant-facing copy (webinar titles, emails, landing pages, buttons). Switch off for plain text only. This is separate from the Emoji images option above, which controls how WordPress renders emoji as images across the whole site.', 'webinar-ignition' ); ?>
			<?php if ( defined( 'WI_AGENT_EMOJIS_ENABLED' ) ) : ?>
				<br><em><?php esc_html_e( 'Currently set in wp-config.php (WI_AGENT_EMOJIS_ENABLED), so this checkbox is read-only.', 'webinar-ignition' ); ?></em>
			<?php endif; ?>
		</span>
	</div>
</div>

<div class="form-group">
	<label class="col-sm-3 control-label"><?php esc_attr_e( 'Advanced technical options', 'webinar-ignition' ); ?></label>
	<div class="col-sm-9">
		<label>
			<input type="checkbox" name="wi_admin_advanced_mode" value="1" <?php checked( function_exists( 'wi_admin_advanced_mode_enabled' ) && wi_admin_advanced_mode_enabled() ); ?>>
			<?php esc_attr_e( 'Show advanced technical options in the webinar dashboard (webhooks, import, date formats, etc.)', 'webinar-ignition' ); ?>
		</label>
		<span class="help-block"><?php esc_attr_e( 'Leave off for a simpler setup experience. Power users can turn this on anytime.', 'webinar-ignition' ); ?></span>
	</div>
</div>

<div class="form-group">
	<label class="col-sm-3 control-label"><?php esc_attr_e( 'Focus mode', 'webinar-ignition' ); ?></label>
	<div class="col-sm-9">
		<label>
			<input type="checkbox" name="wi_admin_focus_mode" value="1" <?php checked( function_exists( 'wi_admin_focus_enabled' ) && wi_admin_focus_enabled() ); ?>>
			<?php esc_attr_e( 'Hide other plugins\' admin notices on WebinarIgnition screens (keeps WebinarIgnition, WP2LEADS and Freemius/Premium notices)', 'webinar-ignition' ); ?>
		</label>
		<span class="help-block"><?php esc_attr_e( 'WordPress safety notices (recovery mode, paused plugins, weak admin password) stay visible; only update/privacy nags and other plugins\' promos are hidden. Switch off to see all plugin notices again.', 'webinar-ignition' ); ?></span>
	</div>
</div>

	<?php
	// Video (AI): the engy key for the clip button. Rendered by the video file itself, so the
	// field, its mask and its two buttons stand in one place (inc/wi-explainer-video.php).
	if ( function_exists( 'wi_explainer_video_settings_section' ) ) {
		wi_explainer_video_settings_section();
	}
	?>

	<input type="hidden" name="submit-webinarignition-general-settings" value="1">
	<p>
		<?php submit_button( esc_attr__( 'Save', 'webinar-ignition' ), 'primary', 'submit-webinarignition-general-settings', false ); ?>
	</p>
	<?php wp_nonce_field( 'webinarignition-general-settings-save', 'webinarignition-general-settings-save-nonce' ); ?>
</form>

<?php
// #outbound (2026-09-13): the durable AI connector (MCP) state — status, Enable/Disable and
// Disconnect, reachable from the normal settings (Tobias: "gefühlt abspeichern in WP … eine
// verbindungssektion in den generellen einstellungen"). The full interactive page stays under
// WebinarIgnition → AI connection.
if ( function_exists( 'wi_mcp_outbound_render_connection_section' ) ) {
	wi_mcp_outbound_render_connection_section();
}
?>

</div>
</div>
</div>
</div>