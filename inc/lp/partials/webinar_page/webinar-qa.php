<?php 

if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly

/**
 * @var $leadinfo
 * @var $webinar_data
 * @var $webinar_id
 */

$is_compact = ! empty( $is_compact );

ob_start();
switch_to_locale( $webinar_data->webinar_lang );
unload_textdomain( 'webinar-ignition' );
load_textdomain( 'webinar-ignition', WEBINARIGNITION_PATH . 'languages/webinar-ignition-' . $webinar_data->webinar_lang . '.mo' );
?>
<h4><?php echo esc_html__( 'Got A Question?', 'webinar-ignition' ); ?></h4>
<h5 class="subheader"><?php echo esc_html__( 'Submit your question, and we can answer it live on air...', 'webinar-ignition' ); ?></h5>
<?php
$default_webinar_qa_title = ob_get_clean();


ob_start();
?>
<h4><?php echo esc_html__( 'Thank You For Your Question!', 'webinar-ignition' ); ?></h4>
<h5 class="subheader"><?php echo esc_html__( 'The question block will refresh in 15 seconds...', 'webinar-ignition' ); ?></h5>
<?php
$default_webinar_qa_thankyou = ob_get_clean();
restore_previous_locale();

if ( function_exists( 'wi_resolve_participant_lead' ) ) {
	$wi_qa_lid_raw = isset( $_GET['lid'] ) ? sanitize_text_field( wp_unslash( $_GET['lid'] ) ) : '';
	if ( '' === $wi_qa_lid_raw && is_object( $leadinfo ) && ! empty( $leadinfo->hash_ID ) ) {
		$wi_qa_lid_raw = (string) $leadinfo->hash_ID;
	}
	$wi_qa_resolved_lead = wi_resolve_participant_lead( $wi_qa_lid_raw, $webinar_data );
	if ( is_object( $wi_qa_resolved_lead ) ) {
		$leadinfo = $wi_qa_resolved_lead;
	}
}
$wi_host_preview_lead = function_exists( 'wi_live_room_host_identity' ) ? wi_live_room_host_identity( $webinar_data ) : null;
if ( is_object( $wi_host_preview_lead ) ) {
	$leadinfo = $wi_host_preview_lead;
}

$wi_qa_lid_for_chat = function_exists( 'wi_qa_participant_lid_from_request' )
	? wi_qa_participant_lid_from_request( isset( $wi_qa_lid_raw ) ? $wi_qa_lid_raw : '' )
	: '';
$name = function_exists( 'wi_get_live_room_actor_display_name' )
	? wi_get_live_room_actor_display_name( $webinar_data, $leadinfo )
	: '';
if ( ( empty( $name ) || __( 'Guest', 'webinar-ignition' ) === $name ) && is_object( $leadinfo ) && function_exists( 'wi_lead_regform_display_name' ) && ! empty( $webinar_data ) ) {
	$name = wi_lead_regform_display_name( $leadinfo, $webinar_data );
} elseif ( empty( $name ) && is_object( $leadinfo ) && ! empty( $leadinfo->name ) ) {
	$name = (string) $leadinfo->name;
}
$email = '';
if ( is_object( $wi_host_preview_lead ) && ! empty( $wi_host_preview_lead->email ) ) {
	$email = sanitize_email( (string) $wi_host_preview_lead->email );
}
if ( '' === $email && '' !== $wi_qa_lid_for_chat && function_exists( 'wi_qa_chat_storage_email_for_lead' ) && ! is_object( $wi_host_preview_lead ) ) {
	$email = wi_qa_chat_storage_email_for_lead( $wi_qa_lid_for_chat, $leadinfo, $webinar_data );
} elseif ( '' === $email && is_object( $leadinfo ) && function_exists( 'wi_lead_resolve_email' ) && ! is_object( $wi_host_preview_lead ) ) {
	$email = wi_lead_resolve_email( $leadinfo, $webinar_data );
}
if ( '' === $email && is_object( $leadinfo ) && ! empty( $leadinfo->email ) ) {
	$email = sanitize_email( (string) $leadinfo->email );
}
if ( '' === $email && function_exists( 'wi_chat_qa_host_should_load_all_messages' ) && wi_chat_qa_host_should_load_all_messages() ) {
	$wi_host_user = wp_get_current_user();
	if ( $wi_host_user && ! empty( $wi_host_user->user_email ) ) {
		$email = sanitize_email( (string) $wi_host_user->user_email );
	}
}
if ( '' === $email && '' === $wi_qa_lid_for_chat && is_object( $leadinfo ) && function_exists( 'wi_get_display_participant' ) ) {
	$wi_qa_participant = wi_get_display_participant( $leadinfo, isset( $webinar_id ) ? (int) $webinar_id : 0 );
	if ( is_object( $wi_qa_participant ) && ! empty( $wi_qa_participant->user_email ) ) {
		$email = sanitize_email( (string) $wi_qa_participant->user_email );
	}
}
if ( ( empty( $name ) || __( 'Guest', 'webinar-ignition' ) === $name ) && is_object( $leadinfo ) && ! empty( $leadinfo->wi_qa_synthetic ) ) {
	$name = __( 'Participant', 'webinar-ignition' );
}
$wi_chat_host_view = function_exists( 'wi_chat_qa_host_should_load_all_messages' ) && wi_chat_qa_host_should_load_all_messages();
$allow_qa_edit_name_email = ! empty( $webinar_data->webinar_qa_edit_name_email ) && 'allow' === $webinar_data->webinar_qa_edit_name_email;
$has_qa_tab = false;

if ( ! empty( $webinar_data->webinar_tabs ) ) {
	foreach ( $webinar_data->webinar_tabs as $tab ) {
		if ( isset( $tab['type'] ) && $tab['type'] === 'qa_tab' ) {
			$has_qa_tab = true;
			break;
		}
	}
}

if ( 'hide' !== trim($webinar_data->webinar_qa) || $has_qa_tab ) {
	?>
	<?php
	if ( ! $is_compact ) {
		?>
		<div class="webinarExtraBlock">
		<?php
	}
	?>
	<?php
	if ( 'chat' === trim($webinar_data->webinar_qa) && ! WebinarignitionPowerups::webinarignition_is_two_way_qa_enabled( $webinar_data ) ) {
		$webinar_data->webinar_qa = 'we';
	}


	if ( 'chat' === trim($webinar_data->webinar_qa) ) {
		$webinar_modern_background_color = ! empty( $webinar_data->webinar_modern_background_color ) ? $webinar_data->webinar_modern_background_color : '#ced4da';

		$webinar_qa_chat_question_color      = ! empty( $webinar_data->webinar_qa_chat_question_color ) ? $webinar_data->webinar_qa_chat_question_color : $webinar_modern_background_color;
		$webinar_qa_chat_question_text_color = webinarignition_get_text_color_from_bg_color( $webinar_qa_chat_question_color );

		$webinar_qa_chat_answer_color      = ! empty( $webinar_data->webinar_qa_chat_answer_color ) ? $webinar_data->webinar_qa_chat_answer_color : '#eee';
		$webinar_qa_chat_answer_text_color = webinarignition_get_text_color_from_bg_color( $webinar_qa_chat_answer_color );

		$chat_type    = 'private';
		$chat_refresh = 2;

		if ( ! empty( (int) $webinar_data->webinar_qa_chat_refresh ) ) {
			$chat_refresh = (int) $webinar_data->webinar_qa_chat_refresh;
		}
		?>
		<div id="chatQArea" data-app_id="<?php echo absint( $webinar_id ); ?>" data-email="<?php echo esc_attr( $email ); ?>" data-host-view="<?php echo esc_attr( $wi_chat_host_view ? '1' : '0' ); ?>" data-lead="<?php echo esc_attr( $wi_qa_lid_for_chat ); ?>" data-lead-hash="<?php
		$wi_qa_lead_hash = '';
		if ( '' !== $wi_qa_lid_for_chat && function_exists( 'wi_qa_participant_lead_hash_for_node' ) ) {
			$wi_qa_lead_hash = wi_qa_participant_lead_hash_for_node( $wi_qa_lid_for_chat );
		}
		if ( '' === $wi_qa_lead_hash && function_exists( 'wi_node_get_lead_hash' ) && '' !== $email ) {
			$wi_qa_lead_hash = wi_node_get_lead_hash( $email );
		}
		echo esc_attr( $wi_qa_lead_hash );
		?>" data-refresh="<?php echo esc_attr( $chat_refresh ); ?>">
			<div id="chatQA">
				<div id="chatQAMessages" data-wimsg-bg="<?php echo esc_attr( $webinar_qa_chat_answer_color ); ?>" data-wimsg-color="<?php echo esc_attr( $webinar_qa_chat_answer_text_color ); ?>" >

				</div>
			</div>
			<?php include WEBINARIGNITION_PATH . 'inc/lp/partials/webinar_page/partials/qa-form.php'; ?>
		</div>
		<?php
	} elseif ( 'we' === $webinar_data->webinar_qa || $has_qa_tab ) {
		?>
		<div id="askQArea">
			<?php
			if ( ! $is_compact ) {
				webinarignition_display( $webinar_data->webinar_qa_title, $default_webinar_qa_title );}
			?>
			<?php include WEBINARIGNITION_PATH . 'inc/lp/partials/webinar_page/partials/qa-form.php'; ?>
		</div>
		<div id="askQThankyou" style="display:none;">
			<?php webinarignition_display( $webinar_data->webinar_qa_thankyou, $default_webinar_qa_thankyou ); ?>
		</div>
		<?php
	}//end if
	?>
	<?php
	if ( ! $is_compact ) {
	?>
		</div>
	<?php
	}
	?>
	<?php
}//end if
?>
