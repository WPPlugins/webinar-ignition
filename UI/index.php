<?php
if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly

// func :: webinarIgnition_dbug
// --------------------------------------------------------------------------------------
function webinarIgnition_dbug() {
	$cvs = phpversion();                                  // current version string
	$rvs = '5.4.9';                                       // required version string

	if ( version_compare( $cvs, $rvs, '<' ) ) {
		echo '<br>
               <div class="error" style="display:inline-block; padding:12px; margin-left:2px; margin-top:20px"><b>' . esc_html__( 'WARNING !!', 'webinar-ignition' ) . '</b><br>' . esc_html__( 'This plugin requires at least PHP version', 'webinar-ignition' ) . ' ' . esc_html( $rvs ) . ' ' . esc_html__( "but this server's installed version is older:", 'webinar-ignition' ) . ' ' . esc_html( $cvs ) . '<br><br>'
			. esc_html__( 'It is <strong>strongly</strong> recommended that you contact your hosting provider to upgrade your PHP installation to the required version or better.<br> If you ignore this, your software will throw errors or cause unwanted problems.', 'webinar-ignition' )
			. '</div>';
	}
}

function wi_date_difference( $date_1, $date_2, $difference_in = 'days' ) {

	switch ( $difference_in ) {

		case 'seconds':
			$difference_format = '%R%s';
			break;
		case 'minutes':
			$difference_format = '%R%i';
			break;
		case 'hours':
			$difference_format = '%R%h';
			break;
		case 'days':
			$difference_format = '%R%d';
			break;
		default:
			$difference_format = '%R%a';
			break;
	}

	$datetime1 = date_create( $date_1 );
	$datetime2 = date_create( $date_2 );

	$interval = date_diff( $datetime1, $datetime2 );

	$seconds = intval( $interval->format( '%R%s' ) );
	$minutes = intval( $interval->format( '%R%i' ) );
	$hours   = intval( $interval->format( '%R%h' ) );
	$days    = intval( $interval->days );

	if ( 'days' == $difference_in ) {
		return $days;
	} elseif ( 'hours' == $difference_in ) {
		return ( $days * 24 ) + $hours;
	} elseif ( 'minutes' == $difference_in ) {
		return ( $days * 24 * 60 ) + ( $hours * 60 ) + $minutes;
	} elseif ( 'seconds' == $difference_in ) {
		return ( $days * 24 * 60 ) + ( $hours * 60 ) + ( $minutes * 60 ) + $seconds;
	}

	return $interval->format( $difference_format );
}
// --------------------------------------------------------------------------------------


/**
 * Dashboard redirects that must run BEFORE the admin <head> is rendered.
 *
 * The render callback `webinarignition_dashboard()` runs after headers are already sent,
 * so calling wp_safe_redirect() there produced "headers already sent" warnings and a blank
 * page. These two redirects therefore run on `load-toplevel_page_webinarignition-dashboard`,
 * like the siblings in inc/menu.php (wi_redirect_legacy_webinars_dashboard_param and
 * wi_redirect_missing_campaign_dashboard already cover the `webinars` legacy param and the
 * missing-campaign case here).
 *
 * Priority 5 preserves the original order: webinars-param (menu.php, 0) → this (5) →
 * missing-campaign (menu.php, 10).
 *
 * @return void
 */
function wi_redirect_dashboard_pre_render() {
	if ( ! current_user_can( 'edit_posts' ) ) {
		return;
	}
	if ( empty( $_GET['page'] ) || 'webinarignition-dashboard' !== $_GET['page'] ) {
		return;
	}

	// (a) Explicit id=0 → point at the newest campaign, or the plain list when none exists
	// yet. The target always carries a real id (or none), so id=0 never re-triggers itself.
	if ( isset( $_GET['id'] ) && 0 === absint( $_GET['id'] ) ) {
		global $wpdb;
		$_wi_table = $wpdb->prefix . 'webinarignition';
		$_wi_first = absint( $wpdb->get_var( "SELECT ID FROM {$_wi_table} ORDER BY ID DESC LIMIT 1" ) );
		if ( $_wi_first > 0 ) {
			wp_safe_redirect( admin_url( 'admin.php?page=webinarignition-dashboard&id=' . $_wi_first ) );
			exit;
		}
		wp_safe_redirect( admin_url( 'admin.php?page=webinarignition-dashboard' ) );
		exit;
	}

	// (c) After a downgrade the host can have published webinars in several languages while
	// the free tier allows one. Asking politely in a banner does not work — the banner gets
	// ignored and everything stays published. So the settings stay shut until he has picked
	// the language he keeps. The list itself stays reachable, because that is where he picks.
	// Target has no id/create, so it never re-triggers (no redirect loop).
	$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
	if ( ( $id > 0 || isset( $_GET['create'] ) )
		&& function_exists( 'wi_free_language_decision_pending' )
		&& wi_free_language_decision_pending() ) {
		wp_safe_redirect( admin_url( 'admin.php?page=webinarignition-dashboard&wi_lang_choice=1' ) );
		exit;
	}
}

add_action( 'load-toplevel_page_webinarignition-dashboard', 'wi_redirect_dashboard_pre_render', 5 );

function webinarignition_dashboard() {
	$id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
	$create = isset( $_GET['create'] ) ? sanitize_text_field( wp_unslash( $_GET['create'] ) ) : null; // Sanitize as plain text

	// fix :: notice on outdated PHP version
	// --------------------------------------------------------------------------------------
	webinarIgnition_dbug();
	// --------------------------------------------------------------------------------------
	$wi_dashboard_locale_webinar = null;
	if ( $id > 0 && class_exists( 'WebinarignitionManager' ) ) {
		$wi_dashboard_locale_webinar = WebinarignitionManager::webinarignition_get_webinar_data( $id );
		if ( ! empty( $wi_dashboard_locale_webinar ) ) {
			WebinarignitionManager::webinarignition_arm_admin_dashboard_locale( $wi_dashboard_locale_webinar );
			// #0ß 2026-07-28 — Admin pages are never page-cached, so resolve the host
			// Gravatar verdict here, on the same $webinar_data object the registration
			// page reads, before a participant's first (cacheable) page render can lock
			// in the "no photo yet" state. webinarignition_get_host_image_url() with
			// verified_only=true reuses an already-stored verdict / only schedules the
			// existing one-off cron check — no synchronous network call happens here.
			if ( function_exists( 'webinarignition_get_host_image_url' ) ) {
				webinarignition_get_host_image_url( $wi_dashboard_locale_webinar, true );
			}
		}
	}
	// Universal Variables

	$sitePath = WEBINARIGNITION_URL;

	// UI FRAMEWORK
	include 'ui-core.php';
	include wi_premium_path( 'UI/ui-com2.php' );
	// The whole code of js-core.php is transferred to webinarignition-admin-dashboard.php File
	//include 'js-core.php';
	update_option( 'webinarignition_activated', 0 );

	// Acitvation Look Up ::
	global $wpdb;
	if(webinarignition_fs()->is__premium_only()){
		$statusCheck = WebinarignitionLicense::webinarignition_get_license_level(); // Added premium check
		$site_url = get_site_url(); 
		$statusCheck_title = ! empty( $statusCheck->title ) ? $statusCheck->title : __( 'Free', 'webinar-ignition' );

		// Sprachunabhängig: „hat der Nutzer mehr als Free?" früher über den übersetzten Titel
		// ($statusCheck->title !== 'Free') geprüft. Auf Deutsch heisst der Titel „Kostenlos",
		// der Vergleich war in jeder Nicht-Englisch-Sprache falsch — ein kostenloser Nutzer
		// bekam das farbige Logo, als wäre er Kunde. Jetzt entscheidet die vorhandene Wahrheit:
		// wi_plan_is_paid() (inc/wi-plan-matrix.php) — Trial zählt, abgelaufene Lizenz nicht.
		// WICHTIG: vor dem Überschreiben von $statusCheck lesen, denn $wi_has_paid_plan wird
		// unten gesetzt, wenn aus dem echten Level längst eine Free-Attrappe geworden ist.
		$wi_has_paid_plan = function_exists( 'wi_plan_is_paid' ) && wi_plan_is_paid();

		$statusCheck = new stdClass();
		$statusCheck->switch = 'free';
		$statusCheck->slug = 'free';
		$statusCheck->licensor = '';
		$statusCheck->is_free = 1;
		$statusCheck->is_dev = '';
		$statusCheck->title = $statusCheck_title;
		$statusCheck->is_registered = '';
		$statusCheck->member_area = '';
		$statusCheck->is_pending_activation = 1;
		$statusCheck->upgrade_url = WEBINARIGNITION_UPGRADE_LINK;
		$statusCheck->trial_url = WEBINARIGNITION_UPGRADE_LINK;
		$statusCheck->reconnect_url = $site_url.'/wp-admin/admin.php?nonce=fc5eb326b0&fs_action=webinar-ignition_reconnect&page=webinarignition-dashboard';
		$statusCheck->account_url = $site_url.'/wp-admin/admin.php?page=webinarignition-dashboard-account';
		$statusCheck->name = '';
	}
	else{
		// Create a new stdClass object
		$site_url = get_site_url(); 
		$statusCheck = new stdClass();

		$statusCheck->switch = 'free';
		$statusCheck->slug = 'free';
		$statusCheck->licensor = '';
		$statusCheck->is_free = 1;
		$statusCheck->is_dev = '';
		$statusCheck->is_registered = '';
		$statusCheck->title = 'Free';
		$statusCheck->member_area = '';
		$statusCheck->is_pending_activation = 1;
		$statusCheck->upgrade_url = WEBINARIGNITION_UPGRADE_LINK;
		$statusCheck->trial_url = WEBINARIGNITION_UPGRADE_LINK;
		$statusCheck->reconnect_url = $site_url.'/wp-admin/admin.php?nonce=fc5eb326b0&fs_action=webinar-ignition_reconnect&page=webinarignition-dashboard';
		$statusCheck->account_url = $site_url.'/wp-admin/admin.php?page=webinarignition-dashboard-account';
		$statusCheck->name = '';
	}

	

	
	$webinarignition_dashboard_link = admin_url( '?page=webinarignition-dashboard' );

	if( webinarignition_fs()->is__premium_only() ){
		$license_title = ! empty( $statusCheck->title ) ? $statusCheck->title : __( 'Free', 'webinar-ignition' );
		$license_name = ! empty( $statusCheck->name ) ? $statusCheck->name : __( 'Free', 'webinar-ignition' );
		$promo_expired = ( time() > 1672549199 );
		$is_basic_pro = ( in_array( $statusCheck->switch, array( 'pro', 'basic' ) ) && ! in_array( $statusCheck->name, array( 'ultimate_powerup_tier2a', 'ultimate_powerup_tier3a', 'ultimate_powerup_tier4a' ) ) );

		$optin_button_text = __( 'Opt-in for More Free Registrations, License Options', 'webinar-ignition' );
		$limit_settings_decoded = WebinarignitionLicense::webinarignition_get_limitation_settings();
		$limit_users            = isset( $limit_settings_decoded['limit_users'] ) ? $limit_settings_decoded['limit_users'] : '5';
		$user_count             = WebinarignitionLicense::webinarignition_get_limit_counter();

		$user_left              = absint( $limit_users ) - absint( $user_count );
		$user_left              = absint( $user_left );

		$progress = ( 0 !== absint( $limit_users ) ) ? ( absint( $user_count ) / absint( $limit_users ) ) * 100 : 0;

		$bg_color = 0;

		$total_number_of_days = 30;

		$act_now_text = __( 'Act Now!', 'webinar-ignition' );
		if ( $progress >= 93 ) {
			$act_now_text = __( 'Act Now to open!', 'webinar-ignition' );
			$bg_color = 'rgb(255 71 45)';
		} elseif ( $progress >= 80 ) {
			$bg_color = 'rgb(194 163 43)';
		}

		$limit_count_timeout = (int) get_option( 'webinarignition_limit_timeout' );

		if ( empty( $limit_count_timeout ) ) {
			$limit_count_timeout = strtotime( '+30 days' );
		}

		$starting_time = strtotime( '-29 days', $limit_count_timeout );
		$ending_time   = $limit_count_timeout;
		$current_time  = time();

		$starting_date = gmdate( 'y-m-d', $starting_time );
		$current_date  = gmdate( 'y-m-d', $current_time );

		$current_number_of_days = absint( wi_date_difference( $starting_date, $current_date, 'days' ) );

		$total_count_ratio   = ( $limit_users > 0 && $total_number_of_days > 0 ) ? $limit_users / $total_number_of_days : 0;
		$current_count_ratio = ( $user_count > 0 && $current_number_of_days > 0 ) ? $user_count / $current_number_of_days : 0;

		$reset_date = gmdate( get_option( 'date_format' ), $limit_count_timeout );

		$wi_db_url = add_query_arg( 'page', 'webinarignition-dashboard', admin_url( 'admin.php' ) );
		if( webinarignition_fs()->is__premium_only() ){
			if ( wi_plan_is_essential() ) {
				$wi_db_url = $statusCheck->trial_url;
			}
		}

		$act_now_link = sprintf( '<a class="wi-dashboard-link" href="%s" target="_blank"><strong>%s</strong></a>', $wi_db_url, $act_now_text );

		/* translators: %s: Date when the reset will occur */
		$reset_date_message = sprintf( esc_html__( 'Reset on %s', 'webinar-ignition' ), $reset_date );
	}

	// "Freemius Account"-Knopf entfernt (Tobias 2026-10-06): Der Knopf sass
	// oben rechts im WI-Kopf und wirkte dort wie ein Fremdkoerper ("wie ein Abi").
	// Der Lizenz-/Konto-Weg bleibt ueber das WI-Menue "Account" erreichbar
	// (dashboard-account), es geht also keine Funktion verloren. Der Merker
	// bleibt definiert, damit spaeterer Code ihn gefahrlos lesen kann.
	$wi_show_freemius_account = false;
	$wi_show_manage_license = (
		$statusCheck
		&& ! (
			empty( $statusCheck )
			|| '' === $statusCheck->switch
			|| ! empty( $statusCheck->is_fs )
			|| empty( $statusCheck->keyused )
		)
	);
	?>
	<div id="mWrapper">
		<?php
		// Graue Marke NUR ohne Lizenz (Tobias 2026-10-06).
		//
		// Frueher stand hier !empty($statusCheck->is_free) — das war FALSCH: der
		// Premium-Zweig setzt is_free ebenfalls auf 1 (Zeile ~172 in dieser Datei),
		// dadurch wurde auch die bezahlte Version grau.
		//
		// Wahrheit ist wi_plan_is_paid() (inc/wi-plan-matrix.php): Trial zaehlt als
		// bezahlt, eine abgelaufene Lizenz nicht. Freigeschaltet in beiden Zweigen:
		//  - Premium:   $wi_has_paid_plan (oben gesetzt, VOR dem Ueberschreiben)
		//  - Free-Build: gibt es kein wi_plan_is_paid(), dann greift $statusCheck->is_free
		$wi_head_is_free = function_exists( 'wi_plan_is_paid' )
			? ! wi_plan_is_paid()
			: ( ! empty( $statusCheck->is_free ) || ! empty( $is_free ) );
		?>
		<div id="mHeader" class="<?php echo $wi_head_is_free ? 'wi-head--free' : 'wi-head--paid'; ?>" style="background-color: #f9f6ee;">
			<div id="mLogo">
				<div class="webinar_logo_license_cont">
					<div class="mLogoIMG">
					<?php
					// Cremefarbener Kopf (Tobias 2026-10-05): die weisse Bild-Wortmarke waere auf
					// Creme unsichtbar ("Webinar" ist weiss im PNG). Darum Flamme als Bild +
					// dunkler Schriftzug als Text — lesbar auf hellem Grund, gleiche Marke.
					$wi_flame_src = esc_url( WEBINARIGNITION_URL . 'images/wi-flame-icon.png' );
					$wi_home_link = $webinarignition_dashboard_link ?? '';
					?>
						<?php if ( ! empty( $wi_home_link ) ) : ?>
							<a class="wi-brand-mark" href="<?php echo esc_url( $wi_home_link ); ?>">
						<?php else : ?>
							<span class="wi-brand-mark">
						<?php endif; ?>
							<img class="wi-brand-flame" src="<?php echo $wi_flame_src; ?>" alt="" border="0">
							<span class="wi-brand-word">Webinar<em>Ignition</em></span>
						<?php if ( ! empty( $wi_home_link ) ) : ?>
							</a>
						<?php else : ?>
							</span>
						<?php endif; ?>
					</div>

					<?php
			if ( webinarignition_fs()->is__premium_only() ){

					if(webinarignition_fs()->is__premium_only()){
						?>
							<h3 id="licenseTitle"><?php echo esc_html( $license_title ); ?></h3>
						<?php
					}else{
						if (function_exists('webinarignition_fs')) {
							$is_license_activated = webinarignition_fs()->can_use_premium_code();
						} else {
							$is_license_activated = false; // Freemius is not available
						}
						if( $is_license_activated ){
							if ( $statusCheck && ! empty( $statusCheck->account_url ) ) {
								?>
								<a href="<?php echo esc_url( $statusCheck->account_url ); ?>" class="btn btn-primary mSupport" title="<?php esc_html_e( 'License bought after 01/2021', 'webinar-ignition' ); ?>">
									<i class="icon-star" style="margin-right: 5px;"></i>
									<?php esc_html_e( 'Download Paid Version', 'webinar-ignition' ); ?>
								</a>
								<?php
							}
						}
						else{
							?>
							<h3 id="licenseTitle"><?php echo esc_html( $license_title ); ?></h3>
							<?php
						}
					}
				}
					?>

				</div>
				<?php if ( $wi_show_manage_license ) :
					$is_freemius_not_registered = ( ! empty( $statusCheck->reconnect_url ) && ! $statusCheck->is_registered );
					if ( $is_freemius_not_registered ) {
						?>
				<style>
					.WIheaderRight {
						width: 80%;
						float: right;
						position: relative;
						display: table;
						padding: 0 14px;
						line-height: 47px;
					}
					.mSupport {
						margin-top: 0px;
						margin-right: 0px;
					}
					.mSupport:last-child {
						margin-right: 0px;
					}
				</style>
				<?php } ?>
					<div class="WIheaderRight">
						<button
								data-toggle="collapse"
								data-target="#unlockFormsContainer"
								aria-expanded="false"
								aria-controls="unlockFormsContainer"
								class="btn btn-primary mSupport"
								title="<?php esc_html_e( 'License bought before 01/2021', 'webinar-ignition' ); ?>"
						>
							<i class="icon-key" style="margin-right: 5px;"></i>
							<?php esc_html_e( 'Manage license', 'webinar-ignition' ); ?>
						</button>
				<?php endif; ?>
				<div class="wi-head-btns-wrap">
				<?php
				// "Freemius Account"-Knopf entfernt (Tobias 2026-10-06): Der Knopf
				// sass oben rechts im WI-Kopf und wirkte dort wie ein Fremdkoerper.
				// Der Lizenz-/Konto-Weg bleibt ueber das WI-Menue "Account"
				// (dashboard-account) erreichbar — es geht keine Funktion verloren.
				?>
				</div>
				<?php if ( $wi_show_manage_license ) : ?>
			</div>
				<?php endif; ?>
			</div>
		</div>

		<div id="container">
			<?php 
			// Edit App
			if ( $id > 0 ) {
				include wi_premium_path( 'UI/editapp.php' );
			} elseif ( isset( $create ) ) {
				include 'create.php';
			} else {
				include wi_premium_path( 'UI/webinars-list.php' );
			}
			?>

		</div>
	</div>
	<?php
	if ( ! empty( $wi_dashboard_locale_webinar ) ) {
		WebinarignitionManager::webinarignition_restore_locale( $wi_dashboard_locale_webinar );
	}
	// END
}
