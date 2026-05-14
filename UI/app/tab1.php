<?php

if ( !defined( 'ABSPATH' ) ) {
    exit;
}
// Exit if accessed directly
// Safety check: Ensure webinar_data is a valid object
if ( !$webinar_data || !is_object( $webinar_data ) ) {
    $webinar_data = (object) array(
        'webinar_start_duration' => 60,
    );
}
$webinar_duration = ( $webinar_data && property_exists( $webinar_data, 'webinar_start_duration' ) && isset( $webinar_data->webinar_start_duration ) ? $webinar_data->webinar_start_duration : 60 );
?>

<div class="tabber wi-tab-one" id="tab1">

	<div class="titleBar">
		<div class="titleBarText">
			<h2><?php 
esc_html_e( 'Dashboard - Your Webinar Settings', 'webinar-ignition' );
?></h2>

			<p><?php 
esc_html_e( 'In the console, you will find your leads, questions, call-to-actions (live only) ...', 'webinar-ignition' );
?></p>
		</div>

		<div class="launchConsole">
			<a href="<?php 
$console_link = ( !empty( $webinar_data->webinar_permalink ) ? (string) $webinar_data->webinar_permalink : webinarignition_fixPerma( $data->postID ) );
if ( isset( $_SERVER['HTTPS'] ) && 'on' === $_SERVER['HTTPS'] ) {
    $console_link = str_replace( 'http://', 'https://', $console_link );
}
echo esc_url( trailingslashit( $console_link ) );
?>?console#/dashboard" target="_blank"><i
					class="icon-external-link-sign"></i> <?php 
esc_html_e( 'Show Live Console', 'webinar-ignition' );
?></a>
		</div>

		<br clear="all" />
	</div>

	<!-- NEW AREA TOP -->

	<div class="weDashLeft wi-webinar-detail-left">

		<?php 
// Evergreen Check
if ( webinarignition_is_auto( $webinar_data ) ) {
    // Evergreen
} else {
    $wi_replay_has_embed = isset( $webinar_data->replay_video ) && '' !== trim( (string) $webinar_data->replay_video );
    $wi_replay_needs_data = __( 'Needs a recording added in replay-tab', 'webinar-ignition' );
    ?>

			<div class="weDashWebinarTitle wi-dash-webinar-title">

				<div class="dashWebinarTitleIcon"><i class="icon-play-sign icon-3x"></i></div>

				<div class="dashWebinarTitleCopy">
					<h2 style="color:#FFF !important;"><?php 
    esc_html_e( 'Webinar Master Switch:', 'webinar-ignition' );
    ?></h2>

					<p><?php 
    esc_html_e( 'Toggle the event / webinar status (instantly without saving)', 'webinar-ignition' );
    ?></p>
				</div>

				<br clear="left" />

			</div>

			<div class="weDashWebinarInner">
				<div id="wi-master-switch-confirm" class="wi-master-switch-confirm" role="status" aria-live="polite"></div>
				<div class="webinarURLArea">
					<div class="webinarURLAreaStatus">
						<ul class="webinarStatusGroup">
							<li><a href="#" class="webinarStatus webinarStatusFirst 
							<?php 
    if ( $webinar_data->webinar_switch == 'countdown' || $webinar_data->webinar_switch == '' ) {
        echo 'webinarStatusSelected';
    }
    ?>" data-wi-webinar-switch="countdown"><i class="icon-time"></i> <?php 
    esc_html_e( 'Countdown', 'webinar-ignition' );
    ?></a></li>
							<li><a href="#" class="webinarStatus 
							<?php 
    if ( $webinar_data->webinar_switch == 'live' ) {
        echo 'webinarStatusSelected';
    }
    ?>" data-wi-webinar-switch="live"><i class="icon-microphone"></i> <?php 
    esc_html_e( 'Live', 'webinar-ignition' );
    ?></a></li>
							<li><a href="#" class="webinarStatus 
							<?php 
    if ( $webinar_data->webinar_switch === 'replay' ) {
        echo 'webinarStatusSelected';
    }
    if ( !$wi_replay_has_embed ) {
        echo ' wi-master-replay-disabled';
    }
    ?>"
							data-wi-webinar-switch="replay"
							<?php 
    if ( !$wi_replay_has_embed ) {
        echo ' aria-disabled="true" tabindex="-1" title="' . esc_attr( $wi_replay_needs_data ) . '"';
    }
    ?>
							><i class="icon-refresh"></i> <?php 
    esc_html_e( 'Replay', 'webinar-ignition' );
    ?></a></li>
							<li><a href="#" class="webinarStatus webinarStatusEnd 
							<?php 
    if ( $webinar_data->webinar_switch == 'closed' ) {
        echo 'webinarStatusSelected';
    }
    ?>" data-wi-webinar-switch="closed"><i class="icon-lock"></i> <?php 
    esc_html_e( 'Closed', 'webinar-ignition' );
    ?></a></li>
							<br clear="left" />
						</ul>
						<input type="hidden" name="webinar_switch" id="webinar_switch"
							value="<?php 
    echo esc_attr( (string) $webinar_data->webinar_switch );
    ?>">
					</div>
				</div>
			</div>
		<?php 
}
//end if
?>

	<?php 
if ( function_exists( 'wi_preflight_enabled' ) && wi_preflight_enabled() && !empty( $webinar_data->id ) && !webinarignition_is_auto( $webinar_data ) ) {
    ?>
	<div class="wi-preflight-tacho" id="wi-preflight-widget" style="margin:12px 0 18px;padding:16px 20px;background:#f8f9fa;border:1px solid #e2e4e7;border-radius:8px;display:flex;align-items:center;gap:16px;">
		<div class="wi-preflight-gauge" id="wi-preflight-gauge" style="width:64px;height:64px;position:relative;flex-shrink:0;">
			<svg viewBox="0 0 36 36" style="width:100%;height:100%;transform:rotate(-90deg);">
				<circle cx="18" cy="18" r="15.5" fill="none" stroke="#e9ecef" stroke-width="3"></circle>
				<circle id="wi-preflight-arc" cx="18" cy="18" r="15.5" fill="none" stroke="#adb5bd" stroke-width="3" stroke-dasharray="0 97.4" stroke-linecap="round"></circle>
			</svg>
			<span id="wi-preflight-score" style="position:absolute;inset:0;display:flex;align-items:center;justify-content:center;font-size:14px;font-weight:700;color:#495057;">—</span>
		</div>
		<div class="wi-preflight-info" style="flex:1;min-width:0;">
			<div style="display:flex;align-items:center;gap:8px;margin-bottom:4px;">
				<strong style="font-size:14px;"><?php 
    esc_html_e( 'Readiness Check', 'webinar-ignition' );
    ?></strong>
				<span id="wi-preflight-badge" style="display:inline-block;padding:2px 8px;border-radius:10px;font-size:11px;font-weight:600;background:#e9ecef;color:#495057;"><?php 
    esc_html_e( 'Loading...', 'webinar-ignition' );
    ?></span>
			</div>
			<div id="wi-preflight-items" style="font-size:12px;color:#6c757d;line-height:1.6;"></div>
			<button type="button" id="wi-preflight-refresh" class="button button-small" style="margin-top:6px;font-size:11px;" disabled>
				<?php 
    esc_html_e( 'Refresh', 'webinar-ignition' );
    ?>
			</button>
			<div id="wi-preflight-last-checked" style="margin-top:8px;font-size:12px;color:#6c757d;line-height:1.45;"></div>
			<div style="margin-top:4px;font-size:11px;color:#868e96;line-height:1.45;"><?php 
    esc_html_e( 'Refresh re-runs all checks and sends one test email to measure mail speed again.', 'webinar-ignition' );
    ?></div>
		</div>
	</div>
	<script>
	(function(){
		var wid = <?php 
    echo (int) $webinar_data->id;
    ?>;
		var nonce = '<?php 
    echo esc_js( wp_create_nonce( "webinarignition_ajax_nonce" ) );
    ?>';
		var ajaxUrl = typeof webinarignition_ajax !== 'undefined' ? webinarignition_ajax.ajaxurl : (typeof ajaxurl !== 'undefined' ? ajaxurl : '/wp-admin/admin-ajax.php');
		var statusColors = { green: '#28a745', yellow: '#ffc107', red: '#dc3545' };
		var statusLabels = { green: '<?php 
    echo esc_js( __( 'Ready', 'webinar-ignition' ) );
    ?>', yellow: '<?php 
    echo esc_js( __( 'Check Recommended', 'webinar-ignition' ) );
    ?>', red: '<?php 
    echo esc_js( __( 'Action Required', 'webinar-ignition' ) );
    ?>' };
		var icons = { green: '✅', yellow: '⚠️', red: '🔴' };

		function runCheck(force) {
			var btn = document.getElementById('wi-preflight-refresh');
			if (btn) btn.disabled = true;

			var fd = new FormData();
			fd.append('action', 'wi_preflight_check');
			fd.append('security', nonce);
			fd.append('webinar_id', wid);
			if (force) fd.append('force', '1');

			fetch(ajaxUrl, { method: 'POST', body: fd, credentials: 'same-origin' })
				.then(function(r){ return r.json(); })
				.then(function(resp){
					if (!resp.success) return;
					var d = resp.data;
					// Update gauge
					var arc = document.getElementById('wi-preflight-arc');
					var scoreEl = document.getElementById('wi-preflight-score');
					var badge = document.getElementById('wi-preflight-badge');
					var dash = (d.score / 100) * 97.4;
					if (arc) { arc.style.strokeDasharray = dash + ' 97.4'; arc.style.stroke = statusColors[d.overall] || '#adb5bd'; }
					if (scoreEl) { scoreEl.textContent = d.score + '%'; scoreEl.style.color = statusColors[d.overall] || '#495057'; }
					if (badge) { badge.textContent = statusLabels[d.overall] || d.overall; badge.style.background = statusColors[d.overall] || '#e9ecef'; badge.style.color = d.overall === 'yellow' ? '#856404' : '#fff'; }
					// Items
					var container = document.getElementById('wi-preflight-items');
					if (container && d.items) {
						container.innerHTML = d.items.map(function(item){
							return '<div>' + (icons[item.status]||'') + ' ' + item.message + (item.action ? ' <strong>' + item.action + '</strong>' : '') + '</div>';
						}).join('');
					}
					var lastEl = document.getElementById('wi-preflight-last-checked');
					if (lastEl && d.mail_benchmark_last_checked_human) {
						lastEl.textContent = d.mail_benchmark_last_checked_human;
					}
					if (btn) btn.disabled = false;
				})
				.catch(function(){ if (btn) btn.disabled = false; });
		}

		document.addEventListener('DOMContentLoaded', function(){
			var btn = document.getElementById('wi-preflight-refresh');
			if (btn) btn.addEventListener('click', function(){ runCheck(true); });
			if (nonce) runCheck(false);
		});
	})();
	</script>
	<?php 
}
?>

		<div class="weDashWebinarTitle">
			<div class="dashWebinarTitleIcon"><i class="icon-share-sign icon-3x"></i></div>
			<div class="dashWebinarTitleCopy">
				<h2 style="color:#FFF !important;"><?php 
esc_html_e( 'Your Webinar URL', 'webinar-ignition' );
?></h2>

				<p>
					<?php 
if ( webinarignition_is_auto( $webinar_data ) ) {
    esc_html_e( 'This is the URL for your live webinar you can share with your audience.', 'webinar-ignition' );
} else {
    esc_html_e( 'This is the URL for your evergreen webinar you can share with your audience.', 'webinar-ignition' );
}
?>
				</p>
			</div>

			<br clear="left" />
		</div>

		<div class="weDashWebinarInner wi-dash-webinar-inner">
			<div class="wi-input-wrap">
				<p class="wi-title"><?php 
esc_html_e( 'Registration Page URL:', 'webinar-ignition' );
?></p>
				<?php 
// Compute initial URL server-side so it's visible immediately without JS.
$_reg_share_url = '';
if ( !empty( $webinar_data->default_registration_page ) && get_post_type( (int) $webinar_data->default_registration_page ) === 'page' ) {
    $_reg_share_url = get_permalink( (int) $webinar_data->default_registration_page );
} elseif ( !empty( $webinar_data->custom_registration_page ) ) {
    $_first_cp = ( is_array( $webinar_data->custom_registration_page ) ? reset( $webinar_data->custom_registration_page ) : $webinar_data->custom_registration_page );
    if ( $_first_cp ) {
        $_reg_share_url = get_permalink( (int) $_first_cp );
    }
}
if ( !$_reg_share_url ) {
    $_reg_share_url = get_permalink( $data->postID );
}
?>
				<input
					id="custom_registration_page-shareUrl-1"

					onclick="this.select()"
					type="text"
					class="inputField inputFieldDash wi-input"
					data-default-value="<?php 
echo esc_attr( urldecode( get_permalink( $data->postID ) ) );
?>"
					value="<?php 
echo esc_attr( urldecode( $_reg_share_url ) );
?>"
					readonly>
			</div>
			<?php 
if ( webinarignition_is_auto( $webinar_data ) ) {
    ?>
				<div class="wi-input-wrap">
					<p class="wi-title"><?php 
    esc_html_e( 'Autofill Registration URL:', 'webinar-ignition' );
    ?></p>
					<p class="wi-desc"><?php 
    esc_html_e( 'Use the link in emails. Replace NAME/EMAIL with placeholder e.g. %Subscriber:CustomFieldFirstName% %Subscriber:EmailAddress%', 'webinar-ignition' );
    ?></p>
					<input onclick="this.select()" type="text" id="auto_registration_page-shareUrl-1" class="inputField inputFieldDash wi-input"
						value="<?php 
    echo esc_url( webinarignition_fixPerma( $data->postID ) . 'register-now&n=NAME&e=EMAIL&readonly=true' );
    ?>">
				</div>
			<?php 
} else {
    ?>
				<div class="wi-input-wrap">
					<p class="wi-title"><?php 
    esc_html_e( 'One Click Registration URL:', 'webinar-ignition' );
    ?></p>
					<p class="wi-desc"><?php 
    esc_html_e( 'Use the link in emails. Replace NAME/EMAIL with placeholder e.g. %Subscriber:CustomFieldFirstName% %Subscriber:EmailAddress%', 'webinar-ignition' );
    ?></p>
					<input onclick="this.select()" type="text" id="auto_registration_page-shareUrl-2" class="inputField inputFieldDash wi-input"
						value="<?php 
    echo esc_url( webinarignition_fixPerma( $data->postID ) );
    ?>register-now&n=NAME&e=EMAIL&readonly=true&login=true">
				</div>
			<?php 
}
?>

			<?php 
$host_presenters_url = WebinarignitionManager::webinarignition_get_host_presenters_url( $ID );
?>
			<?php 
$support_stuff_url = WebinarignitionManager::webinarignition_get_support_stuff_url( $ID );
?>
			<input type="hidden" name="host_presenters_url" value="<?php 
echo esc_url( $host_presenters_url );
?>">
			<input type="hidden" name="support_stuff_url" value="<?php 
echo esc_url( $support_stuff_url );
?>">
		</div>

		<div class="statsLabelx" style="text-align:right; padding-top:15px;">
			<?php 
esc_html_e( 'Total Views', 'webinar-ignition' );
?> / <b><?php 
esc_html_e( 'Unique Views', 'webinar-ignition' );
?></b>
		</div>
		<?php 
// Get Total & Uniques
$getTotal_lp = $data->total_lp;
$getTotal_lp = explode( '%%', $getTotal_lp );
$registration_preview_url = add_query_arg( array(
    'preview' => 'true',
), get_the_permalink( $data->postID ) );
?>

		<a
			href="<?php 
echo esc_url( $registration_preview_url );
?>"
			target="_blank"
			data-default-href="<?php 
echo esc_url( $registration_preview_url );
?>"
			class="custom_registration_page-webinarPreviewLinkDefaultHolder-1 wi-color-dark">
				<div class="webinarPreviewItem webinarPreviewItemTop " style="<?php 
if ( webinarignition_is_auto( $webinar_data ) ) {
    echo 'margin-top:0px;';
}
?>">

				<div class="webinarPreviewIcon"><i class="icon-calendar icon-2x"></i></div>
				<div class="webinarPreviewTitle">

					<i class="icon-external-link"></i>
					<?php 
esc_html_e( 'View Registration Page', 'webinar-ignition' );
?>

				</div>
				<!-- <div class="webinarPreviewStat"><span class="dashViews" >Total: </span> <?php 
if ( $getTotal_lp[1] == '' ) {
    echo '0';
} else {
    echo esc_html( $getTotal_lp[1] );
}
?> <span class="dashViews" >Uniques:</span> <?php 
if ( $getTotal_lp[0] == '' ) {
    echo '0';
} else {
    echo esc_html( $getTotal_lp[0] );
}
?> </div> -->
				<div class="webinarPreviewStat"><span style="font-weight: normal;"><?php 
if ( $getTotal_lp[1] == '' ) {
    echo '0';
} else {
    echo esc_html( $getTotal_lp[1] );
}
?> / </span> <?php 
if ( $getTotal_lp[0] == '' ) {
    echo '0';
} else {
    echo esc_html( $getTotal_lp[0] );
}
?> </div>
				<br clear="both" />
			</div>
		</a>



		<?php 
// Get Total & Uniques
$getTotal_ty = $data->total_ty;
$getTotal_ty = explode( '%%', $getTotal_ty );
/**
 * Build the Thank You preview URL.
 *
 * - If a dedicated Thank You page was created for this webinar
 *   (`custom_thankyou_page` is set), use its real permalink.
 * - If not (legacy webinars), fall back to the old behavior:
 *   main webinar post URL with `?thankyou` so the legacy thankyou
 *   template continues to work.
 */
$thank_you_preview_url = '';
if ( class_exists( 'WebinarignitionManager' ) && !empty( $webinar_data ) ) {
    $has_custom_ty_page = !empty( $webinar_data->custom_thankyou_page ) && get_post( $webinar_data->custom_thankyou_page );
    if ( $has_custom_ty_page ) {
        // New behavior: real dedicated Thank You page URL.
        $thank_you_base_url = WebinarignitionManager::webinarignition_get_permalink( $webinar_data, 'thank_you' );
        $thank_you_preview_url = add_query_arg( array(
            'lid'     => '[lead_id]',
            'preview' => 'true',
        ), $thank_you_base_url );
    } else {
        // Legacy behavior for old webinars with no dedicated Thank You page.
        $thank_you_preview_url = add_query_arg( array(
            'thankyou' => '',
            'lid'      => '[lead_id]',
            'preview'  => 'true',
        ), get_the_permalink( $data->postID ) );
    }
} else {
    // Safety fallback: keep the original legacy behavior.
    $thank_you_preview_url = add_query_arg( array(
        'thankyou' => '',
        'lid'      => '[lead_id]',
        'preview'  => 'true',
    ), get_the_permalink( $data->postID ) );
}
?>

		<a href="<?php 
echo esc_url( $thank_you_preview_url );
?>" target="_blank" data-default-href="<?php 
echo esc_url( $thank_you_preview_url );
?>" class="custom_thankyou_page-webinarPreviewLinkDefaultHolder wi-color-dark">
			<div class="webinarPreviewItem">

				<div class="webinarPreviewIcon"><i class="icon-copy icon-2x"></i></div>
				<div class="webinarPreviewTitle">

					<i class="icon-external-link"></i>
					<?php 
esc_html_e( 'View Thank You Page', 'webinar-ignition' );
?>

				</div>
				<!-- <div class="webinarPreviewStat"><span class="dashViews" >Total: </span> <?php 
if ( $getTotal_ty[1] == '' ) {
    echo '0';
} else {
    echo esc_html( $getTotal_ty[1] );
}
?> <span class="dashViews" >Uniques:</span> <?php 
if ( $getTotal_ty[0] == '' ) {
    echo '0';
} else {
    echo esc_html( $getTotal_ty[0] );
}
?> </div> -->
				<div class="webinarPreviewStat"><span style="font-weight: normal;"><?php 
if ( $getTotal_ty[1] == '' ) {
    echo '0';
} else {
    echo esc_html( $getTotal_ty[1] );
}
?> / </span> <?php 
if ( $getTotal_ty[0] == '' ) {
    echo '0';
} else {
    echo esc_html( $getTotal_ty[0] );
}
?> </div>
				<br clear="both" />
			</div>
		</a>



		<?php 
if ( webinarignition_is_auto( $webinar_data ) ) {
    // Evergreen
} else {
    $countdown_preview_url = add_query_arg( array(
        'countdown' => '',
        'lid'       => '[lead_id]',
        'preview'   => 'true',
    ), get_the_permalink( $data->postID ) );
    ?>
			<a
				href="<?php 
    echo esc_url( $countdown_preview_url );
    ?>"
				target="_blank"
				data-default-href="<?php 
    echo esc_url( $countdown_preview_url );
    ?>"
				class="custom_countdown_page-webinarPreviewLinkDefaultHolder">

				<div class="webinarPreviewItem">
					<div class="webinarPreviewIcon"><i class="icon-time icon-2x"></i></div>
					<div class="webinarPreviewTitle">

						<i class="icon-external-link"></i>
						<?php 
    esc_html_e( 'Preview Countdown Page', 'webinar-ignition' );
    ?>

					</div>

					<br clear="both" />
				</div>
			</a>

		<?php 
}
//end if
?>





		<?php 
// Get Total & Uniques
$getTotal_live = $data->total_live;
$getTotal_live = explode( '%%', $getTotal_live );
// Use custom_webinar_page (HCR) when set, otherwise fall back to canonical post URL.
// $webinar_data is the full campaign object; $data may omit some fields.
$_wi_preview_base_url = '';
$_wi_preview_data_obj = ( !empty( $webinar_data ) && is_object( $webinar_data ) ? $webinar_data : $data );
if ( class_exists( 'WebinarignitionManager' ) ) {
    $_wi_preview_page_id = WebinarignitionManager::webinarignition_get_webinar_page_id( $_wi_preview_data_obj, 'webinar' );
    if ( !empty( $_wi_preview_page_id ) ) {
        $_wi_preview_base_url = get_permalink( (int) $_wi_preview_page_id );
    }
}
if ( empty( $_wi_preview_base_url ) ) {
    $_wi_preview_base_url = get_the_permalink( $data->postID );
}
$webinar_preview_url = add_query_arg( array(
    'live'    => '1',
    'webinar' => '1',
    'lid'     => '11111',
    'preview' => 'true',
), $_wi_preview_base_url );
?>

		<a
			href="<?php 
echo esc_url( $webinar_preview_url );
?>"
			target="_blank"
			data-default-href="<?php 
echo esc_url( $webinar_preview_url );
?>"
			class="custom_webinar_page-webinarPreviewLinkDefaultHolder">
			<div class="webinarPreviewItem wi-color-dark">

				<div class="webinarPreviewIcon"><i class="icon-microphone icon-2x"></i></div>
				<div class="webinarPreviewTitle">

					<i class="icon-external-link"></i>
					<?php 
esc_html_e( 'Preview Webinar Page', 'webinar-ignition' );
?>

				</div>
				<br clear="both" />
			</div>

		</a>



		<?php 
// Get Total & Uniques
$getTotal_replay = $data->total_replay;
$getTotal_replay = explode( '%%', $getTotal_replay );
$replay_preview_url = add_query_arg( array(
    'replay'  => '',
    'lid'     => '11111',
    'preview' => 'true',
), get_the_permalink( $data->postID ) );
?>
		<a
			href="<?php 
echo esc_url( $replay_preview_url );
?>"
			target="_blank"
			data-default-href="<?php 
echo esc_url( $replay_preview_url );
?>"
			class="custom_replay_page-webinarPreviewLinkDefaultHolder wi-color-dark">
			<div class="webinarPreviewItem webinarPreviewItemBottom">

				<div class="webinarPreviewIcon"><i class="icon-film icon-2x"></i></div>
				<div class="webinarPreviewTitle">

					<i class="icon-external-link"></i>
					<?php 
esc_html_e( 'Preview Replay Page', 'webinar-ignition' );
?>
				</div>
				<br clear="both" />
			</div>
		</a>


		<div class="timezoneRef" style="<?php 
if ( webinarignition_is_auto( $webinar_data ) ) {
    echo 'display:none;';
}
?>">
			<div class="timezoneRefTitle">
				<b><?php 
esc_html_e( 'Reference', 'webinar-ignition' );
?></b>
				<?php 
esc_html_e( 'Local time:', 'webinar-ignition' );
?>
				<?php 
$wi_ref_tz = ( isset( $webinar_data->webinar_timezone ) ? $webinar_data->webinar_timezone : '' );
$wi_ref_dfmt = ( !empty( $webinar_data->date_format ) ? $webinar_data->date_format : get_option( 'date_format', 'F j, Y' ) );
$wi_ref_tfmt = ( !empty( $webinar_data->time_format ) && !in_array( $webinar_data->time_format, array('12hour', '24hour'), true ) ? $webinar_data->time_format : get_option( 'time_format', 'H:i' ) );
?>
				<span class="timezoneRefZ"
					data-date-format="<?php 
echo esc_attr( $wi_ref_dfmt );
?>"
					data-time-format="<?php 
echo esc_attr( $wi_ref_tfmt );
?>"
				><?php 
echo esc_html( WiEventSchedule::format_current_time_in_tz( $wi_ref_tz, $wi_ref_dfmt, $wi_ref_tfmt ) );
?></span>
			</div>
		</div>

		<?php 
if ( webinarignition_is_auto( $webinar_data ) ) {
    ?>

			<div class="timezoneRef">
				<b><?php 
    esc_html_e( 'Notice:', 'webinar-ignition' );
    ?></b> <?php 
    esc_html_e( 'The previews above are for the Thank You Page, Webinar & Replay are just previews. They change depending  on the time & date chosen by the lead...', 'webinar-ignition' );
    ?>
			</div>

		<?php 
}
?>

	</div>

	<div class="weDashRight wi-dash-right">

		<div class="weDashDateTitle">
			<!-- <i class="icon-ticket"></i> Webinar Event Info: -->
			<div class="dashWebinarTitleIcon"><i class="icon-ticket icon-3x"></i></div>

			<div class="dashWebinarTitleCopy">
				<h2 style="margin:0px; margin-top: 3px;"><?php 
esc_html_e( 'Webinar Event Info', 'webinar-ignition' );
?></h2>

				<p style="margin:0px; margin-top: 3px;"><?php 
esc_html_e( 'The core settings for your webinar event...', 'webinar-ignition' );
?></p>
			</div>

			<br clear="left" />
		</div>

		<div class="weDashDateInner">

			<div class="weDashSection">
				<span class="weDashSectionTitle"><?php 
esc_html_e( 'Webinar Title', 'webinar-ignition' );
?>
					<span class="weDashSectionIcon"><i class="icon-desktop"></i></span>
				</span>

				<br clear="right" />
				<input type="text" class="inputField inputFieldDash elem webinar-title-input" name="webinarURLName2" id="webinarURLName2_dashboard" value="<?php 
echo esc_attr( $webinar_data->webinarURLName2 );
?>" />
			</div>

			<?php 
if ( !empty( $webinar_data->webinar_lang ) ) {
    // #A135 — Reuse editapp preloaded translation list (single wp_get_available_translations per request).
    $languages = ( isset( $GLOBALS['wi_editapp_available_translations'] ) && is_array( $GLOBALS['wi_editapp_available_translations'] ) ? $GLOBALS['wi_editapp_available_translations'] : array() );
    if ( empty( $languages ) && file_exists( ABSPATH . 'wp-admin/includes/translation-install.php' ) ) {
        require_once ABSPATH . 'wp-admin/includes/translation-install.php';
        $languages = ( function_exists( 'wp_get_available_translations' ) ? wp_get_available_translations() : array() );
    }
    $webinar_lang = ( 'en_US' === $webinar_data->webinar_lang ? 'English' : (( isset( $languages[$webinar_data->webinar_lang]['native_name'] ) ? $languages[$webinar_data->webinar_lang]['native_name'] : $webinar_data->webinar_lang )) );
    $webinar_lang_auto_set = false;
    if ( isset( $webinar_data->id ) && !empty( $webinar_data->id ) ) {
        $webinar_lang_auto_set = get_option( "webinarignition_lang_auto_set_{$webinar_data->id}", false );
    }
    ?>
				<div class="weDashSection">
					<span class="weDashSectionTitle"><?php 
    esc_html_e( 'Webinar Language', 'webinar-ignition' );
    ?>
						<span class="weDashSectionIcon"><i class="icon-desktop"></i></span>
					</span>

					<br clear="right" />
					<div class="inputField inputFieldDash" style="display: block;width: 100%;background-color: #f0f0f1;padding: 0 8px;min-height: 30px;border-radius: 4px;"><?php 
    echo esc_html( $webinar_lang );
    ?> <?php 
    echo ( $webinar_lang_auto_set ? '<span>(<a href="https://webinarignition.tawk.help/article/auto-set-webinar-language-for-webinars-created-before-version-290" target="_blank">' . esc_html__( 'auto set', 'webinar-ignition' ) . '</a>)</span>' : '' );
    ?></div>
					<input type="hidden" class="inputField inputFieldDash elem" readonly name="webinar_lang" id="webinar_lang" value="<?php 
    echo esc_attr( $webinar_data->webinar_lang );
    ?>" />
				</div>
			<?php 
}
//end if
?>

			<div class="weDashSection">
				<span class="weDashSectionTitle"><?php 
esc_html_e( 'Webinar Host(s)', 'webinar-ignition' );
?>
					<span class="weDashSectionIcon"><i class="icon-user"></i></span>
				</span>
				<br clear="right" />
				<input type="text" class="inputField inputFieldDash elem" name="webinar_host" id="webinar_host"
					value="<?php 
echo esc_html( $webinar_data->webinar_host );
?>" />
			</div>

			<?php 
// Evergreen Check
if ( webinarignition_is_auto( $webinar_data ) ) {
    // Evergreen
    ?>
				<input type="hidden" class="inputField inputFieldDash elem" name="webinar_date" id="webinar_date"
					value="<?php 
    echo esc_html( $webinar_data->webinar_date );
    ?>" />
			<?php 
} else {
    ?>

				<div class="weDashSection">
					<span class="weDashSectionTitle"><?php 
    esc_html_e( 'Event Date', 'webinar-ignition' );
    ?>
						<span class="weDashSectionIcon"><i class="icon-calendar"></i></span>
					</span>
					<br clear="right" />
					<?php 
    // Belt-and-suspenders: if ensure_legacy_fields already ran, webinar_date
    // should be filled. If not, compute from kernel as a final fallback.
    $wi_tab1_date_value = ( isset( $webinar_data->webinar_date ) ? (string) $webinar_data->webinar_date : '' );
    if ( '' === $wi_tab1_date_value && class_exists( 'WiEventSchedule' ) ) {
        $wi_dt = WiEventSchedule::from_campaign_live( $webinar_data );
        if ( $wi_dt instanceof DateTimeImmutable ) {
            $wi_iana = WiEventSchedule::normalize_tz( ( isset( $webinar_data->webinar_timezone ) ? $webinar_data->webinar_timezone : '' ) );
            $wi_tab1_date_value = $wi_dt->setTimezone( new DateTimeZone($wi_iana) )->format( 'm-d-Y' );
        }
    }
    // Convert m-d-Y to Y-m-d for HTML5 date input.
    $wi_tab1_html5_date = '';
    if ( '' !== $wi_tab1_date_value ) {
        $wi_tab1_dt = DateTime::createFromFormat( 'm-d-Y', $wi_tab1_date_value );
        if ( $wi_tab1_dt instanceof DateTime ) {
            $wi_tab1_html5_date = $wi_tab1_dt->format( 'Y-m-d' );
        } elseif ( preg_match( '/^\\d{4}-\\d{2}-\\d{2}$/', $wi_tab1_date_value ) ) {
            $wi_tab1_html5_date = $wi_tab1_date_value;
        }
    }
    ?>
					<input type="date" class="inputField inputFieldDash elem wi-html5-datepicker" name="webinar_date" id="webinar_date"
						value="<?php 
    echo esc_attr( $wi_tab1_html5_date );
    ?>" />
					<!-- Hidden input field -->
					<input type="hidden" name="notify_current_user" id="notify_current_user" value="<?php 
    echo esc_html( ( isset( $webinar_data->notify_current_user ) ? $webinar_data->notify_current_user : 'no' ) );
    ?>">
					<!-- Hidden input field for previous_date -->
					<input type="hidden" name="wi_live_previous_date" id="wi_live_previous_date" value="<?php 
    echo esc_html( ( isset( $webinar_data->wi_live_previous_date ) ? $webinar_data->wi_live_previous_date : "" ) );
    ?>">
					<!-- Hidden input field for id -->
					<input type="hidden" name="wi_webinar_id_resend_mail" id="wi_webinar_id_resend_mail" value="<?php 
    echo esc_html( ( isset( $webinar_data->id ) ? $webinar_data->id : "" ) );
    ?>">
					<!-- Hidden input field for timestamp -->
					<input type="hidden" name="wi_compare_timestamp" id="wi_compare_timestamp" value="">

				</div>
				<div class="weDashSection">
					<span class="weDashSectionTitle"><?php 
    esc_html_e( 'Event Time', 'webinar-ignition' );
    ?>
						<span class="weDashSectionIcon"><i class="icon-time"></i></span>
					</span>
					<br clear="right" />
					<?php 
    // A046: native HTML5 time input — always 24h "H:i" internally,
    // display-format is shown in the live caption below (via JS).
    $wi_time_24h = ( class_exists( 'WiEventSchedule' ) ? WiEventSchedule::format_admin_time_24h( $webinar_data ) : (( !empty( $webinar_data->webinar_start_time ) ? $webinar_data->webinar_start_time : '' )) );
    // Server-side caption (initial render, updated live by JS).
    $wi_caption_local = ( class_exists( 'WiEventSchedule' ) ? WiEventSchedule::format_display_datetime( $webinar_data ) : '' );
    $wi_caption_tz = ( isset( $webinar_data->webinar_timezone ) ? $webinar_data->webinar_timezone : '' );
    ?>
					<input type="time"
						class="wi-html5-timepicker inputField inputFieldDash elem"
						name="webinar_start_time"
						id="webinar_start_time"
						step="60"
						value="<?php 
    echo esc_attr( $wi_time_24h );
    ?>"
						data-wi-nopickatime="1" />
					<p class="wi-event-datetime-caption" id="wi_event_datetime_caption"
						data-tz="<?php 
    echo esc_attr( $wi_caption_tz );
    ?>">
						<?php 
    echo esc_html( $wi_caption_local );
    ?>
					</p>
				</div>
				<div class="weDashSection">
					<span class="weDashSectionTitle"><?php 
    esc_html_e( 'Event Duration', 'webinar-ignition' );
    ?>
						<span class="weDashSectionIcon"><i class="icon-time"></i></span>
					</span>
					<br clear="right" />
					<input type="number" class=" inputField inputFieldDash elem" 
					name="webinar_start_duration" 
					id="webinar_start_duration" 
					value="<?php 
    echo esc_html( $webinar_duration );
    ?>"
					data-time-format="<?php 
    echo ( $webinar_data->time_format === 'H:i' ? 'H' : 'false' );
    ?>" />
				</div>

				<div class="weDashSection">
					<span class="weDashSectionTitle"><?php 
    esc_html_e( 'Event Timezone', 'webinar-ignition' );
    ?>
						<span class="weDashSectionIcon"><i class="icon-globe"></i></span>
					</span>
					<br clear="right" />
					<?php 
    // Normalize stored timezone via kernel (handles IANA + legacy numeric offsets).
    $webinarTZ = ( isset( $webinar_data->webinar_timezone ) ? WiEventSchedule::normalize_tz( $webinar_data->webinar_timezone ) : wp_timezone_string() );
    ?>

					<select name="webinar_timezone" id="webinar_timezone" class="wi_webinar_timezone inputField inputFieldDash elem webinar_timezone_b">
						<?php 
    // Generate the timezone list
    $timezone_options = webinarignition_create_tz_select_list( $webinarTZ, get_user_locale() );
    // Sanitize the output
    echo wp_kses( $timezone_options, array(
        'optgroup' => array(
            'label' => array(),
        ),
        'option'   => array(
            'value'    => array(),
            'selected' => array(),
        ),
    ) );
    ?>
					</select>

				</div>


			<?php 
}
//end if
?>
			<?php 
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
$shortcode_string_old = "[wi_webinar id=\"{$ID}\"]";
$shortcode_string_link_old = sprintf( ' %s <a href="https://webinarignition.tawk.help/article/shortcode-sign-up-widget-wi_webinar-id105-outdated" target="_blank">%s</a>', esc_html__( 'Outdated', 'webinar-ignition' ), esc_html__( 'Read more', 'webinar-ignition' ) );
$shortcode_string = $shortcode_string_new = '[wi_webinar_block id="' . $ID . '" block="reg_optin_section" readonly="false" background_color="transparent" contrast_color="example: #fff"]';
$shortcode_string_link = '';
$is_eg_webinar = strtolower( $webinar_data->webinar_date ) === 'auto';
$shortcode_string_link = sprintf( ' <a href="https://webinarignition.tawk.help/article/create-your-own-designed-webinar-landing-pages_webinar-registration-pages" target="_blank">%s</a>', esc_html__( 'Read more', 'webinar-ignition' ) );
?>

			<!-- NEW SHORTCODE -->
			<div class="weDashSection">
				<span class="weDashSectionTitle"><?php 
echo esc_html_e( 'Registration Shortcode', 'webinar-ignition' );
?>

					<span class="weDashSectionIcon"><i class="icon-code"></i></span>
				</span>

				<br clear="right">
				<p class="code-example">
					<span class="code-example-value"><?php 
echo esc_attr( $shortcode_string );
?></span>
					<span class="code-example-copy"><?php 
echo esc_html__( 'copy', 'webinar-ignition' );
?></span>
					<span class="code-example-copied"><?php 
echo esc_html__( 'Copied. Input into your content!', 'webinar-ignition' );
?></span>
				</p>
				<span style="float:right;"><?php 
echo wp_kses_post( $shortcode_string_link );
?>&nbsp;</span>

				<div style="clear:both; margin-top: 15px">
					<?php 
$pages = get_posts( array(
    'numberposts' => -1,
    'orderby'     => 'post_title',
    'order'       => 'ASC',
    'post_type'   => 'page',
) );
$param_webinar_id = ( WebinarignitionManager::webinarignition_is_webinar_public( $webinar_data ) ? $webinar_data->id : $webinar_data->hash_id );
$default_registration_page_id = WebinarignitionManager::webinarignition_get_webinar_post_id( $webinar_data->id );
if ( !empty( $pages ) ) {
    // Only use saved selections, don't auto-select default page
    $selected_page_id = ( isset( $webinar_data->custom_registration_page ) && is_array( $webinar_data->custom_registration_page ) ? (array) $webinar_data->custom_registration_page : array() );
    $selected_page_id = ( is_array( $selected_page_id ) ? array_unique( array_filter( $selected_page_id ) ) : array() );
    $selected_page_links = array();
    // Determine saved registration page - use saved value or first selected, but don't default to default_registration_page_id
    $saved_registration_page = ( empty( $webinar_data->default_registration_page ) || get_post_type( $webinar_data->default_registration_page ) != 'page' ? ( !empty( $selected_page_id ) ? absint( reset( $selected_page_id ) ) : 0 ) : absint( $webinar_data->default_registration_page ) );
    $selected = '';
    $i_class = '';
    // Don't auto-add default page if no selections exist
    // if ( empty( $selected_page_id ) ) {
    // 	$selected_page_id[] = $default_registration_page_id;
    // }
    if ( !empty( $selected_page_id ) && !in_array( $saved_registration_page, $selected_page_id ) ) {
        $saved_registration_page = reset( $selected_page_id );
    }
    foreach ( (array) $selected_page_id as $index => $page_id ) {
        if ( $saved_registration_page == $page_id ) {
            $selected = 'checked';
            $i_class = 'icon-circle';
        } else {
            $selected = '';
            $i_class = 'icon-circle-blank';
        }
        $selected_page_links[] = array(
            'page_id'  => $page_id,
            'selected' => $selected,
            'i_class'  => $i_class,
        );
    }
    if ( !function_exists( 'wi_admin_registration_page_structure_icons' ) ) {
        function wi_admin_registration_page_structure_icons(  $page_id, $campaign_id  ) {
            $page_id = absint( $page_id );
            $campaign_id = absint( $campaign_id );
            $icons = array();
            if ( $page_id <= 0 || 'page' !== get_post_type( $page_id ) ) {
                return $icons;
            }
            $tpl_meta = (string) get_post_meta( $page_id, '_wp_page_template', true );
            $has_tpl = ( function_exists( 'webinarignition_is_wi_registration_page_template_meta_value' ) ? webinarignition_is_wi_registration_page_template_meta_value( $tpl_meta ) : false !== strpos( $tpl_meta, 'page-webinar-registration' ) );
            $mode = ( function_exists( 'wi_get_page_mode_for_post' ) ? wi_get_page_mode_for_post( $page_id, $campaign_id ) : (string) get_post_meta( $page_id, '_wi_page_mode', true ) );
            $created = '1' === (string) get_post_meta( $page_id, '_wi_created_by_wi', true ) || '' !== (string) get_post_meta( $page_id, 'webinarignition_registration_page_number', true );
            $has_sc = '1' === (string) get_post_meta( $page_id, 'webinarignition_has_sc_page', true ) || function_exists( 'wi_is_gb_sc_mode' ) && wi_is_gb_sc_mode( $mode );
            $builder = function_exists( 'webinarignition_post_built_with_layout_builder' ) && webinarignition_post_built_with_layout_builder( $page_id );
            if ( $created || 'gutenberg' === $mode ) {
                $icons[] = array(
                    'icon'  => 'icon-th-large',
                    'label' => __( 'GB generated page content', 'webinar-ignition' ),
                );
            }
            if ( $has_tpl ) {
                $icons[] = array(
                    'icon'  => 'icon-file-alt',
                    'label' => __( 'WI page template selected', 'webinar-ignition' ),
                );
            } else {
                $icons[] = array(
                    'icon'  => 'icon-desktop',
                    'label' => __( 'Theme/default page template selected', 'webinar-ignition' ),
                );
            }
            if ( $has_sc ) {
                $icons[] = array(
                    'icon'  => 'icon-code',
                    'label' => __( 'Custom shortcode/content mode', 'webinar-ignition' ),
                );
            }
            if ( $builder ) {
                $icons[] = array(
                    'icon'  => 'icon-puzzle-piece',
                    'label' => __( 'Builder-owned page runtime', 'webinar-ignition' ),
                );
            }
            return $icons;
        }

    }
    if ( !empty( $selected_page_links ) ) {
        ?>
				<div class="wi_selected_pages_links_container">
						<p>
							<?php 
        echo esc_html__( 'If you are using multiple registration pages, select the default registration page below.', 'webinar-ignition' );
        ?>
							<span style="display:inline-block;margin-left:6px;font-size:11px;color:#666;"><?php 
        echo esc_html__( '(HC, GB, Custom SC)', 'webinar-ignition' );
        ?></span>
						</p>
						<div class="wi_selected_pages_links">
							<?php 
        foreach ( $selected_page_links as $link_data ) {
            $_box_pid = (int) $link_data['page_id'];
            $_box_selected = $link_data['selected'];
            $_box_i_class = $link_data['i_class'];
            $_box_page_url = esc_url( get_permalink( $_box_pid ) );
            $_box_title = esc_html( get_the_title( $_box_pid ) );
            $_box_label = ( function_exists( 'wi_admin_registration_page_type_label' ) ? wi_admin_registration_page_type_label( $_box_pid, (int) $webinar_data->id ) : __( 'HC', 'webinar-ignition' ) );
            $_wi_needs_sc = function_exists( 'wi_registration_fallback_page_has_working_shortcode' ) && !wi_registration_fallback_page_has_working_shortcode( $_box_pid, (int) $webinar_data->id );
            $_wi_edit_url = get_edit_post_link( $_box_pid, 'raw' );
            $_wi_warn_msg = __( 'This page is selected for registration but has no WebinarIgnition shortcode (and is not a WI-created registration page). It cannot be used as the default fallback. Open the editor and insert the registration shortcode, then save.', 'webinar-ignition' );
            $_wi_structure_icons = ( function_exists( 'wi_admin_registration_page_structure_icons' ) ? wi_admin_registration_page_structure_icons( $_box_pid, (int) $webinar_data->id ) : array() );
            $_wi_structure_icon_color = ( 'checked' === $_box_selected ? '#ffffff' : '#50575e' );
            ?>
							<div class="wi_webinar_preview_box wi_webinar_preview_box_<?php 
            echo esc_attr( $_box_pid );
            ?> <?php 
            echo esc_attr( $_box_selected );
            ?>">
								<input
									data-page_url="<?php 
            echo $_box_page_url;
            ?>"
									name="default_registration_page"
									class="default_registration_page"
									value="<?php 
            echo esc_attr( $_box_pid );
            ?>"
									type="radio"
									<?php 
            checked( $_box_selected, 'checked' );
            ?>
								>
								<i class="icon <?php 
            echo esc_attr( $_box_i_class );
            ?>"></i>
								<span class="wi-reg-page-type-badge" style="display:inline-block;margin:0 7px 0 2px;padding:2px 7px;border-radius:999px;background:#f0f0f1;color:#1d2327;font-size:11px;font-weight:600;line-height:1.4;"><?php 
            echo esc_html( $_box_label );
            ?></span>
								<?php 
            if ( !empty( $_wi_structure_icons ) ) {
                ?>
									<span class="wi-reg-page-structure-icons" style="display:inline-flex;gap:5px;margin:0 7px 0 0;vertical-align:middle;color:<?php 
                echo esc_attr( $_wi_structure_icon_color );
                ?>;" aria-label="<?php 
                esc_attr_e( 'Registration page structure', 'webinar-ignition' );
                ?>">
										<?php 
                foreach ( $_wi_structure_icons as $_wi_structure_icon ) {
                    ?>
											<i class="<?php 
                    echo esc_attr( $_wi_structure_icon['icon'] );
                    ?>" title="<?php 
                    echo esc_attr( $_wi_structure_icon['label'] );
                    ?>" aria-label="<?php 
                    echo esc_attr( $_wi_structure_icon['label'] );
                    ?>"></i>
										<?php 
                }
                ?>
									</span>
								<?php 
            }
            ?>
								<?php 
            echo $_box_title;
            ?>
								<?php 
            if ( $_wi_needs_sc ) {
                ?>
									<button
										type="button"
										class="button-link wi-reg-default-sc-warn"
										style="margin-left:6px;color:#dba617;vertical-align:middle;"
										data-wi-msg="<?php 
                echo esc_attr( $_wi_warn_msg );
                ?>"
										data-edit-url="<?php 
                echo esc_url( ( $_wi_edit_url ? $_wi_edit_url : '' ) );
                ?>"
										data-view-url="<?php 
                echo esc_url( get_permalink( $_box_pid ) );
                ?>"
										title="<?php 
                esc_attr_e( 'Missing shortcode — click for details', 'webinar-ignition' );
                ?>"
									>
										<i class="icon-warning-sign"></i>
									</button>
								<?php 
            }
            ?>
								<a href="<?php 
            echo $_box_page_url;
            ?>" target="_blank" class="wi_page_link">
									<i class="icon-external-link"></i> <?php 
            echo esc_html__( 'Preview', 'webinar-ignition' );
            ?>
								</a>
							</div>
							<?php 
        }
        ?>
						</div>
					</div>
				<?php 
    }
    ?>
						<?php 
    usort( $pages, function ( $a, $b ) {
        return (int) $b->ID - (int) $a->ID;
    } );
    ?>
						<p><?php 
    esc_html_e( 'If you are using the shortcode, select the page where you are using it. The default registration page will be replaced!', 'webinar-ignition' );
    ?></p>
						<select id="custom_registration_page_1" name="custom_registration_page[]" class="inputField multiSelectField elem" multiple>
							<option value=""><?php 
    esc_html_e( '-- Select Registration Page(s) --', 'webinar-ignition' );
    ?></option>
							<?php 
    $paid_code = ( isset( $webinar_data->paid_code ) ? $webinar_data->paid_code : '' );
    foreach ( $pages as $page ) {
        $page_url = add_query_arg( 'webinar', $param_webinar_id, get_the_permalink( $page->ID ) );
        $page_thank_you_url = add_query_arg( $paid_code, '', get_the_permalink( $page->ID ) );
        $data_params = array();
        foreach ( array('url', 'public-url', 'protected-url') as $data_type ) {
            $data_params[] = 'data-' . $data_type . '="' . $page_url . '"';
        }
        $data_params[] = 'data-paid-thank-you-url="' . $page_thank_you_url . '"';
        ?>
								<?php 
        if ( in_array( $page->ID, $selected_page_id ) ) {
            ?>
									<option
										value="<?php 
            echo esc_attr( $page->ID );
            ?>"
										<?php 
            echo esc_attr( implode( ' ', $data_params ) );
            ?>
										<?php 
            selected( in_array( $page->ID, $selected_page_id ), true );
            ?>
									>
										<?php 
            echo esc_attr( $page->ID );
            ?> - <?php 
            echo esc_attr( $page->post_title );
            ?>
									</option>
								<?php 
        } else {
            ?>
									<option value="<?php 
            echo esc_attr( $page->ID );
            ?>" <?php 
            echo esc_attr( implode( ' ', $data_params ) );
            ?>><?php 
            echo esc_attr( $page->ID );
            ?> - <?php 
            echo esc_attr( $page->post_title );
            ?></option>
								<?php 
        }
        ?>
							<?php 
    }
    ?>
						</select>
					<?php 
}
//end if
?>

				</div>
			</div>

		</div>


	</div>

	<br clear="left" />

	<!-- NEW AREA END -->


	<div style="" class="wi-bottom-btns-wrap">
		<!--
								<div class="statsDashbord" style="display:none;" >

												<div class="statsDashBlock">
																<div class="statsDashBlockNumber"><?php 
if ( $data->total_lp == '' ) {
    echo '0';
} else {
    echo esc_html( $data->total_lp );
}
?></div>
																<div class="statsDashBlockTag">landing page</div>
												</div>

												<div class="statsDashBlock">
																<div class="statsDashBlockNumber"><?php 
if ( $data->total_ty == '' ) {
    echo '0';
} else {
    echo esc_html( $data->total_ty );
}
?></div>
																<div class="statsDashBlockTag">thank you page</div>
												</div>

												<div class="statsDashBlock">
																<div class="statsDashBlockNumber"><?php 
if ( $data->total_live == '' ) {
    echo '0';
} else {
    echo esc_html( $data->total_live );
}
?></div>
																<div class="statsDashBlockTag">live webinar</div>
												</div>

												<div class="statsDashBlock">
																<div class="statsDashBlockNumber"><?php 
if ( $data->total_replay == '' ) {
    echo '0';
} else {
    echo esc_html( $data->total_replay );
}
?></div>
																<div class="statsDashBlockTag">webinar replay</div>
												</div>

												<br clear="left" />

								</div>

								<br clear="left" /> -->

		<div class="editableSectionHeading2" style="display:none;">

			<?php 
// Display Leads For This App
$getVersion = 'webinarignition_leads';
$table_db_name = $wpdb->prefix . $getVersion;
$ID = ( isset( $_GET['id'] ) ? sanitize_text_field( wp_unslash( $_GET['id'] ) ) : null );
// Sanitize input values
$ID = intval( $ID );
// Ensure $ID is an integer
// Prepare and execute the queries
$leads = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM `{$table_db_name}` WHERE `app_id` = %d", $ID ), OBJECT );
$leads2 = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM `{$table_db_name}` WHERE `app_id` = %d", $ID ), ARRAY_A );
$totalLeads = count( $leads2 );
?>

			<div class="editableSectionTitle">
				<i class="icon-user"></i>
				<?php 
esc_html_e( 'Manage Your Leads', 'webinar-ignition' );
?> ( <?php 
esc_html_e( 'Total Leads:', 'webinar-ignition' );
?> <?php 
echo esc_html( $totalLeads );
?> )
			</div>

			<div class="editableSectionToggle">
				<!-- <i class="toggleIcon  icon-chevron-down "></i> -->
			</div>

			<br clear="all" />

		</div>

		<div class="leads" style="clear: both; display:none;">
			<table id="leads" class="table table-striped table-bordered">
				<thead>
					<tr>
						<th><i class="icon-user" style="margin-right: 5px;"></i><?php 
esc_html_e( 'Full Name', 'webinar-ignition' );
?></th>
						<th><i class="icon-envelope-alt" style="margin-right: 5px;"></i><?php 
esc_html_e( 'Email Address', 'webinar-ignition' );
?></th>
						<th><i class="icon-mobile-phone" style="margin-right: 5px;"></i><?php 
esc_html_e( 'Phone', 'webinar-ignition' );
?></th>
						<th><i class="icon-calendar" style="margin-right: 5px;"></i><?php 
esc_html_e( 'Sign Up Date', 'webinar-ignition' );
?></th>
						<th width="70"><i class="icon-trash" style="margin-right: 5px;"></i> <?php 
esc_html_e( 'delete', 'webinar-ignition' );
?></th>
					</tr>
				</thead>
				<tbody>

					<?php 
foreach ( $leads as $leads ) {
    ?>
						<tr id="table_lead_<?php 
    echo esc_attr( $leads->ID );
    ?>">
							<td><?php 
    echo esc_html( $leads->name );
    ?></td>
							<td><?php 
    echo esc_html( $leads->email );
    ?></td>
							<td><?php 
    echo esc_html( $leads->phone );
    ?></td>
							<td><?php 
    echo esc_html( $leads->created );
    ?></td>
							<td>
								<center><i class="icon-remove delete_lead" lead_id="<?php 
    echo esc_attr( $leads->ID );
    ?>"></i></center>
							</td>
						</tr>
					<?php 
}
?>

				</tbody>
			</table>
		</div>

	</div>

	<br clear="all" />

	<div class="wi-bottom-btns-wrap" style="border-top: 1px dotted #e2e2e2; padding-top: 15px; margin-top: 25px; ">
		<span style="float: right;" id="deleteCampaign"
			data-nonce="<?php 
echo esc_attr( wp_create_nonce( 'wi_delete_campaign_' . sanitize_text_field( wp_unslash( $_GET['id'] ) ) ) );
?>" class="grey-btn"><i
				class="icon-trash" style="margin-right: 5px;"></i> <?php 
esc_html_e( 'Delete This Campaign', 'webinar-ignition' );
?></span>
		
		
				<a
				href="#TB_inline?width=637&height=550&inlineId=export-campaign" class="thickbox wi-color-dark">

				<span style="float: left;" id="exportCampaign" class="grey-btn"><i class="icon-magic"
					style="margin-right: 5px;"></i>
				<?php 
esc_html_e( 'Export Campaign', 'webinar-ignition' );
?></span></a>



		<a
			href="#" id="resetStats" class="wi-color-dark">

			<span style="float: right; " id="resetStats2" class="grey-btn wi-mr-15"><i class="icon-bar-chart"
					style="margin-right: 5px;"></i> <?php 
esc_html_e( 'Reset View Stats', 'webinar-ignition' );
?></span></a>
		<br clear="right" />
	</div>

	<!-- Export Modal -->
	<?php 
add_thickbox();
?>
	<div id="export-campaign" style="display:none;">
		<p style="font-weight: bold; font-size: 18px;"><?php 
esc_html_e( 'Export Campaign Code:', 'webinar-ignition' );
?></p>
		<p><button type="button" id="download-campaign-code" class="button button-primary">
			Download Code
		</button></p>

		<p style="margin-top:-15px;"><?php 
esc_html_e( 'Copy & paste this code to the target website: Open the WebinarIgniton Dashboard, click the "Create a new webinar" button, select "Import campaign" from the drop-down menu, paste the code and click "Create new webinar".', 'webinar-ignition' );
?></p>
		<textarea onclick="this.select()"
			style="width:100%; height:250px;"><?php 
$wi_export_payload = $webinar_data;
if ( is_object( $wi_export_payload ) ) {
    $wi_export_payload = clone $wi_export_payload;
} else {
    $wi_export_payload = (object) (array) $wi_export_payload;
}
$wi_export_cid = ( isset( $data->ID ) ? (int) $data->ID : 0 );
if ( $wi_export_cid && function_exists( 'wi_get_page_mode' ) ) {
    $wi_export_payload->wi_page_mode = wi_get_page_mode( $wi_export_cid );
}
if ( $wi_export_cid && function_exists( 'wi_get_campaign_type' ) ) {
    $wi_export_payload->campaign_type = wi_get_campaign_type( $wi_export_cid );
    $wi_export_payload->wi_detection = array(
        'version'  => 1,
        'family'   => wi_get_campaign_type( $wi_export_cid ),
        'source'   => 'export',
        'baseline' => '4.07.68-compatible',
    );
}
echo esc_textarea( wp_json_encode( $wi_export_payload, JSON_PRETTY_PRINT ) );
?></textarea>
	</div>

</div>

