<?php

if ( !defined( 'ABSPATH' ) ) {
    exit;
}
// Exit if accessed directly
// func :: webinarIgnition_dbug
// --------------------------------------------------------------------------------------
function webinarIgnition_dbug() {
    $cvs = phpversion();
    // current version string
    $rvs = '5.4.9';
    // required version string
    if ( version_compare( $cvs, $rvs, '<' ) ) {
        echo '<br>
               <div class="error" style="display:inline-block; padding:12px; margin-left:2px; margin-top:20px"><b>' . esc_html__( 'WARNING !!', 'webinar-ignition' ) . '</b><br>' . esc_html__( 'This plugin requires at least PHP version', 'webinar-ignition' ) . ' ' . esc_html( $rvs ) . ' ' . esc_html__( "but this server's installed version is older:", 'webinar-ignition' ) . ' ' . esc_html( $cvs ) . '<br><br>' . esc_html__( 'It is <strong>strongly</strong> recommended that you contact your hosting provider to upgrade your PHP installation to the required version or better.<br> If you ignore this, your software will throw errors or cause unwanted problems.', 'webinar-ignition' ) . '</div>';
    }
}

function wi_date_difference(  $date_1, $date_2, $difference_in = 'days'  ) {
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
    $hours = intval( $interval->format( '%R%h' ) );
    $days = intval( $interval->days );
    if ( 'days' == $difference_in ) {
        return $days;
    } elseif ( 'hours' == $difference_in ) {
        return $days * 24 + $hours;
    } elseif ( 'minutes' == $difference_in ) {
        return $days * 24 * 60 + $hours * 60 + $minutes;
    } elseif ( 'seconds' == $difference_in ) {
        return $days * 24 * 60 + $hours * 60 + $minutes * 60 + $seconds;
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
    if ( !current_user_can( 'edit_posts' ) ) {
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
    $id = ( isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0 );
    if ( ($id > 0 || isset( $_GET['create'] )) && function_exists( 'wi_free_language_decision_pending' ) && wi_free_language_decision_pending() ) {
        wp_safe_redirect( admin_url( 'admin.php?page=webinarignition-dashboard&wi_lang_choice=1' ) );
        exit;
    }
}

add_action( 'load-toplevel_page_webinarignition-dashboard', 'wi_redirect_dashboard_pre_render', 5 );
function webinarignition_dashboard() {
    $id = ( isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0 );
    $create = ( isset( $_GET['create'] ) ? sanitize_text_field( wp_unslash( $_GET['create'] ) ) : null );
    // Sanitize as plain text
    // fix :: notice on outdated PHP version
    // --------------------------------------------------------------------------------------
    webinarIgnition_dbug();
    // --------------------------------------------------------------------------------------
    $wi_dashboard_locale_webinar = null;
    if ( $id > 0 && class_exists( 'WebinarignitionManager' ) ) {
        $wi_dashboard_locale_webinar = WebinarignitionManager::webinarignition_get_webinar_data( $id );
        if ( !empty( $wi_dashboard_locale_webinar ) ) {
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
    $statusCheck->reconnect_url = $site_url . '/wp-admin/admin.php?nonce=fc5eb326b0&fs_action=webinar-ignition_reconnect&page=webinarignition-dashboard';
    $statusCheck->account_url = $site_url . '/wp-admin/admin.php?page=webinarignition-dashboard-account';
    $statusCheck->name = '';
    $webinarignition_dashboard_link = admin_url( '?page=webinarignition-dashboard' );
    // "Freemius Account"-Knopf entfernt (Tobias 2026-10-06): Der Knopf sass
    // oben rechts im WI-Kopf und wirkte dort wie ein Fremdkoerper ("wie ein Abi").
    // Der Lizenz-/Konto-Weg bleibt ueber das WI-Menue "Account" erreichbar
    // (dashboard-account), es geht also keine Funktion verloren. Der Merker
    // bleibt definiert, damit spaeterer Code ihn gefahrlos lesen kann.
    $wi_show_freemius_account = false;
    $wi_show_manage_license = $statusCheck && !(empty( $statusCheck ) || '' === $statusCheck->switch || !empty( $statusCheck->is_fs ) || empty( $statusCheck->keyused ));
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
    $wi_head_is_free = ( function_exists( 'wi_plan_is_paid' ) ? !wi_plan_is_paid() : !empty( $statusCheck->is_free ) || !empty( $is_free ) );
    ?>
		<div id="mHeader" class="<?php 
    echo ( $wi_head_is_free ? 'wi-head--free' : 'wi-head--paid' );
    ?>" style="background-color: #f9f6ee;">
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
						<?php 
    if ( !empty( $wi_home_link ) ) {
        ?>
							<a class="wi-brand-mark" href="<?php 
        echo esc_url( $wi_home_link );
        ?>">
						<?php 
    } else {
        ?>
							<span class="wi-brand-mark">
						<?php 
    }
    ?>
							<img class="wi-brand-flame" src="<?php 
    echo $wi_flame_src;
    ?>" alt="" border="0">
							<span class="wi-brand-word">Webinar<em>Ignition</em></span>
						<?php 
    if ( !empty( $wi_home_link ) ) {
        ?>
							</a>
						<?php 
    } else {
        ?>
							</span>
						<?php 
    }
    ?>
					</div>

					<?php 
    ?>

				</div>
				<?php 
    if ( $wi_show_manage_license ) {
        $is_freemius_not_registered = !empty( $statusCheck->reconnect_url ) && !$statusCheck->is_registered;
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
				<?php 
        }
        ?>
					<div class="WIheaderRight">
						<button
								data-toggle="collapse"
								data-target="#unlockFormsContainer"
								aria-expanded="false"
								aria-controls="unlockFormsContainer"
								class="btn btn-primary mSupport"
								title="<?php 
        esc_html_e( 'License bought before 01/2021', 'webinar-ignition' );
        ?>"
						>
							<i class="icon-key" style="margin-right: 5px;"></i>
							<?php 
        esc_html_e( 'Manage license', 'webinar-ignition' );
        ?>
						</button>
				<?php 
    }
    ?>
				<div class="wi-head-btns-wrap">
				<?php 
    // "Freemius Account"-Knopf entfernt (Tobias 2026-10-06): Der Knopf
    // sass oben rechts im WI-Kopf und wirkte dort wie ein Fremdkoerper.
    // Der Lizenz-/Konto-Weg bleibt ueber das WI-Menue "Account"
    // (dashboard-account) erreichbar — es geht keine Funktion verloren.
    ?>
				</div>
				<?php 
    if ( $wi_show_manage_license ) {
        ?>
			</div>
				<?php 
    }
    ?>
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
    if ( !empty( $wi_dashboard_locale_webinar ) ) {
        WebinarignitionManager::webinarignition_restore_locale( $wi_dashboard_locale_webinar );
    }
    // END
}
