<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Shared live streaming controls: scope (global vs current webinar) + hosts/moderators.
 *
 * @var array  $input_get
 * @var object $webinar_data
 */

$current_user = wp_get_current_user();
$users        = get_users(
	array(
		'role__in' => array(),
		'orderby'  => 'user_nicename',
		'order'    => 'ASC',
	)
);

$hosts = ! empty( $webinar_data->video_sdk_hosts ) ? esc_html( (string) $webinar_data->video_sdk_hosts ) : '';

$hosts_ids_array = '' === $hosts ? array() : explode( '|', $hosts );
$hosts_array     = array();

foreach ( $hosts_ids_array as $i => $host_id ) {
	$host_id = trim( (string) $host_id );
	if ( '' === $host_id ) {
		unset( $hosts_ids_array[ $i ] );
		continue;
	}
	$index     = array_search( $host_id, array_column( $users, 'ID' ), false );
	$host_user = ( false !== $index ) ? $users[ $index ] : false;

	if ( $host_user ) {
		$hosts_array[] = $host_user;
	} else {
		unset( $hosts_ids_array[ $i ] );
	}
}

if ( ! empty( $hosts_array ) ) {
	$hosts = implode( '|', $hosts_ids_array );
}

$use_global_streaming = ( function_exists( 'wi_streaming_use_global_100ms' ) && wi_streaming_use_global_100ms( $webinar_data ) ) ? 'yes' : 'no';
$wi_global_profile     = function_exists( 'wi_get_global_streaming_profile' ) ? wi_get_global_streaming_profile() : array();
$wi_global_type        = isset( $wi_global_profile['video_integration'] ) ? (string) $wi_global_profile['video_integration'] : '100_ms_integration';
$wi_global_video_type  = isset( $wi_global_profile['webinar_video_type_toggle'] ) ? (string) $wi_global_profile['webinar_video_type_toggle'] : '';
$wi_global_type_label  = function_exists( 'wi_streaming_type_label' ) ? wi_streaming_type_label( $wi_global_type, $wi_global_video_type ) : $wi_global_type;

?>
<div class="editSection infoSection">
	<ul style="margin:0 0 0 18px; list-style:disc;">
		<li><?php esc_html_e( 'Global uses this site\'s default YouTube, embedded video, 100ms or Daily.co setup.', 'webinar-ignition' ); ?></li>
		<li><?php esc_html_e( 'Current webinar keeps its own streaming details and will not be overwritten by Global.', 'webinar-ignition' ); ?></li>
		<li><?php esc_html_e( '100ms can use the global management token to load templates; each webinar can still keep its own template and room.', 'webinar-ignition' ); ?></li>
	</ul>
</div>
<?php
webinarignition_display_option(
	$input_get['id'],
	$use_global_streaming,
	esc_html__( 'Use streaming', 'webinar-ignition' ),
	'wi_streaming_use_global',
	esc_html__( 'Choose whether this webinar uses the site default stream or its own streaming details.', 'webinar-ignition' ),
	esc_html__( 'Global', 'webinar-ignition' ) . ' [yes], ' . esc_html__( 'Current webinar', 'webinar-ignition' ) . ' [no]'
);
?>
<div class="editSection infoSection" style="margin-top:-10px;">
	<p>
		<?php
		printf(
			/* translators: %s: global streaming type label */
			esc_html__( 'Applied Global stream type: %s. To change only this webinar, select Current webinar, edit the streaming details, and save.', 'webinar-ignition' ),
			esc_html( $wi_global_type_label )
		);
		?>
	</p>
</div>

<div class="editSection">
	<div class="inputTitle">
		<div class="inputTitleCopy"><?php esc_html_e( 'Moderators (hosts)', 'webinar-ignition' ); ?></div>
		<p class="wi-streaming-moderators-note" style="margin:6px 0 0;font-size:13px;font-weight:normal;"><?php esc_html_e( 'Site administrators and users who can edit pages always have live-room host access (CTA bar, preview, streaming tools). Add extra moderators below only when someone else should also host.', 'webinar-ignition' ); ?></p>
	</div>
	<div class="inputSection">
		<ul id="videoSdkHosts" class="wi_editable_list">
			<?php
			foreach ( $hosts_array as $host_user ) {
				?>
				<li>
					<?php echo esc_html( $host_user->display_name ); ?>,
					<?php echo esc_html( $host_user->user_email ); ?>
					(<?php esc_html_e( 'id:', 'webinar-ignition' ); ?> <?php echo esc_html( (string) $host_user->ID ); ?>)
					<span
						class="wi_editable_item_remove"
						data-id="<?php echo esc_attr( (string) $host_user->ID ); ?>"
					>×</span>
				</li>
				<?php
			}
			?>
		</ul>
		<input type="hidden" name="video_sdk_hosts" value="<?php echo esc_attr( $hosts ); ?>">
		<select id="videoSdkUsersList" class="inputField_select">
			<option value="">-- <?php esc_html_e( 'select host', 'webinar-ignition' ); ?> --</option>
			<?php
			foreach ( $users as $user ) {
				$user_id = (int) $user->ID;
				?>
				<option value="<?php echo esc_attr( (string) $user_id ); ?>"
					<?php echo in_array( (string) $user_id, array_map( 'strval', $hosts_ids_array ), true ) ? 'disabled="disabled"' : ''; ?>
				>
					<?php echo esc_html( $user->display_name ); ?>,
					<?php echo esc_html( $user->user_email ); ?>
					(<?php esc_html_e( 'id:', 'webinar-ignition' ); ?> <?php echo esc_html( (string) $user->ID ); ?>)
				</option>
				<?php
			}
			?>
		</select>
	</div>
</div>
