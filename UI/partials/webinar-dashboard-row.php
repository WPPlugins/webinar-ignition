<?php
/**
 * One webinar row on the main dashboard list (published or draft).
 *
 * Expects: $wi_list_row (object), $wi_list_data (object|false), $wi_campaign_id (int)
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$row         = $wi_list_row;
$results2    = $wi_list_data;
$campaign_id = (int) $wi_campaign_id;
$ID          = $campaign_id;

$wi_is_locked = ! empty( $wi_list_locked );
$wi_is_paused = function_exists( 'wi_free_language_is_paused' ) && is_object( $results2 ) && wi_free_language_is_paused( $results2 );

$webinar_icon = ( $results2 && is_object( $results2 ) && isset( $results2->webinar_date ) && webinarignition_is_auto( $results2 ) ) ? 'refresh' : 'microphone';
$wi_is_ai_created_webinar = false;
if ( is_object( $results2 ) ) {
	$wi_created_by = isset( $results2->webinar_created_by ) ? strtolower( (string) $results2->webinar_created_by ) : '';
	$wi_is_ai_created_webinar = ( 'ai' === $wi_created_by );
	if ( ! $wi_is_ai_created_webinar && ! empty( $results2->custom_registration_pages ) ) {
		$wi_ai_legacy_pages = wp_json_encode( $results2->custom_registration_pages );
		$wi_is_ai_created_webinar = ( is_string( $wi_ai_legacy_pages ) && false !== strpos( $wi_ai_legacy_pages, 'template_3' ) && false !== strpos( $wi_ai_legacy_pages, 'picsum.photos' ) && false !== strpos( $wi_ai_legacy_pages, 'wi_webinar_block' ) );
	}
}
$webinar_url  = add_query_arg(
	array(
		'page' => 'webinarignition-dashboard',
		'id'   => $ID,
	),
	admin_url( 'admin.php' )
);
?>
			<div class="wi-webinar editableSectionHeading editableSectionHeadingDASH<?php echo $wi_is_locked ? ' wi-webinar--locked' : ''; ?>" webinarID="<?php echo absint( $campaign_id ); ?>" editsection="we_edit_webinar_settings" style="margin-right: 0px; margin-left: 0px;<?php echo $wi_is_locked ? 'opacity:0.55;' : ''; ?>">

				<?php if ( $wi_is_locked ) : ?>
				<span class="wi-webinar-row-locked" style="cursor:not-allowed;">
				<?php else : ?>
				<a href="<?php echo esc_url( $webinar_url ); ?>">
				<?php endif; ?>
					<div class="webinar-icon-title-wrap">
						<span class="editableSectionIcon wi-editable-section-icon-wrap">
							<i class="icon-<?php echo esc_attr( $webinar_icon ); ?> icon-2x" aria-hidden="true"></i>
						</span>

						<span class="editableSectionTitle editableSectionTitleDash ">
							<span>
								<?php $wi_display_title = ( is_object( $results2 ) && ! empty( $results2->webinarURLName2 ) ) ? $results2->webinarURLName2 : $row->appname; ?>
								<span class="editableSectionWebinarTitle" title="<?php echo esc_attr( $wi_display_title ); ?>"><?php echo esc_html( $wi_display_title ); ?></span>
								<span class="editableSectionTitleSmall"><strong><?php echo esc_html( $wi_is_ai_created_webinar ? __( 'AI-Created', 'webinar-ignition' ) : __( 'Created', 'webinar-ignition' ) ); ?>:</strong> <?php echo esc_html( $row->created ); ?><?php echo esc_html( function_exists( 'wi_admin_template_structure_suffix' ) ? wi_admin_template_structure_suffix( $campaign_id ) : ' (' . __( 'HC Legacy', 'webinar-ignition' ) . ')' ); ?></span>
								<?php
								$translations = isset( $wi_dashboard_translations ) && is_array( $wi_dashboard_translations ) ? $wi_dashboard_translations : array();
								if ( empty( $translations ) && file_exists( ABSPATH . 'wp-admin/includes/translation-install.php' ) ) {
									require_once ABSPATH . 'wp-admin/includes/translation-install.php';
									$translations = function_exists( 'wp_get_available_translations' ) ? wp_get_available_translations() : array();
								}
								$language_code = 'en_US';
								if ( is_object( $results2 ) && isset( $results2->webinar_lang ) ) {
									$language_code = $results2->webinar_lang;
								}
								if ( 'en_US' === $language_code ) {
									$language_name = 'English';
								} else {
									$language_name = isset( $translations[ $language_code ] ) ? $translations[ $language_code ]['native_name'] : $language_code;
								}
								?>
							<span class="editableSectionTitleSmall"><strong><?php esc_html_e( 'Language', 'webinar-ignition' ); ?>:</strong> <?php echo esc_html( $language_name ); ?>
							<?php if ( $wi_is_paused ) : ?>
								<span style="display:inline-block;font-size:10px;background:#8c8f94;color:#fff;padding:1px 6px;border-radius:3px;margin-left:4px;vertical-align:middle;"><?php esc_html_e( 'Paused', 'webinar-ignition' ); ?></span>
							<?php endif; ?>
							<?php
							if ( function_exists( 'wi_free_language_is_free' ) && wi_free_language_is_free() && is_object( $results2 ) && isset( $results2->webinar_lang ) ) {
								$wi_active = wi_free_language_get_active();
								$wi_webinar_root = wi_free_language_primary( (string) $results2->webinar_lang );
								$wi_active_root  = wi_free_language_primary( (string) $wi_active );
								if ( '' !== $wi_webinar_root && '' !== $wi_active_root && $wi_webinar_root !== $wi_active_root ) {
									echo ' <span style="display:inline-block;font-size:10px;background:#f0ad4e;color:#fff;padding:1px 6px;border-radius:3px;margin-left:4px;vertical-align:middle;">' . esc_html__( 'Plus', 'webinar-ignition' ) . '</span>';
								}
							}
							?>
							</span>
							</span>

							<span class="appedit">
								<?php
								$ID = intval( $ID );
								if ( isset( $wi_dashboard_lead_counts ) && is_array( $wi_dashboard_lead_counts ) && array_key_exists( $ID, $wi_dashboard_lead_counts ) ) {
									$lead_count = (int) $wi_dashboard_lead_counts[ $ID ];
								} else {
									global $wpdb;
									if ( $results2 && is_object( $results2 ) && isset( $results2->webinar_date ) && webinarignition_is_auto( $results2 ) ) {
										$table_db_name = $wpdb->prefix . 'webinarignition_leads_evergreen';
									} else {
										$table_db_name = $wpdb->prefix . 'webinarignition_leads';
									}
								$lead_count = (int) $wpdb->get_var(
									$wpdb->prepare(
										"SELECT COUNT(*) FROM `{$table_db_name}` WHERE `app_id` = %d AND email_bounced = 0",
										$ID
									)
								);
								}
								$totalLeads = number_format( $lead_count );
								?>
								<?php
								if ( $results2 && is_object( $results2 ) ) {
									if ( isset( $results2->webinar_date ) && webinarignition_is_auto( $results2 ) ) {
										?>
										<span class="ctrl" style="margin-right: 6px;">EVERGREEN</span>
										<?php
									} else {
										?>
										<span class="ctrl" style="margin-right: 6px;"><span style="font-weight:normal;"><?php esc_html_e( 'Webinar Date', 'webinar-ignition' ); ?>:</span> <?php echo esc_html( webinarignition_get_localized_date( $results2 ) ); ?></span>
										<?php
									}
								} else {
									?>
									<span class="ctrl" style="margin-right: 6px;"><span style="font-weight:normal;"><?php esc_html_e( 'Webinar Date', 'webinar-ignition' ); ?>:</span> <?php esc_html_e( 'N/A', 'webinar-ignition' ); ?></span>
									<?php
								}
								?>
								<span class="ctrl" style="margin-right: 6px;"><span style="font-weight:normal;"><?php esc_html_e( 'Total Registrants', 'webinar-ignition' ); ?>:</span> <?php echo esc_html( $totalLeads ); ?></span>
								<?php
								// #A1135: checklist badge omitted on list (N× page scans). Progress stays on editor Overview.
								?>
							</span>
						</span>
					</div>

					<span class="editableSectionToggle">
						<?php if ( $wi_is_locked ) : ?>
							<i class="toggleIcon icon-lock icon-2x" title="<?php esc_attr_e( 'Locked until you choose a language', 'webinar-ignition' ); ?>"></i>
						<?php elseif ( $wi_is_paused ) : ?>
							<i class="toggleIcon icon-pause icon-2x" title="<?php esc_attr_e( 'Paused', 'webinar-ignition' ); ?>"></i>
						<?php elseif ( $results2 && is_object( $results2 ) && ! empty( $results2->webinar_status ) && ( 'draft' === $results2->webinar_status ) ) : ?>
							<i class="toggleIcon icon-edit-sign icon-2x" title="<?php esc_attr_e( 'Draft', 'webinar-ignition' ); ?>"></i>
						<?php else : ?>
							<i class="toggleIcon icon-edit-sign icon-2x published" title="<?php esc_attr_e( 'Published', 'webinar-ignition' ); ?>"></i>
						<?php endif; ?>
					</span>


				<?php if ( $wi_is_locked ) : ?></span><?php else : ?></a><?php endif; ?>
				<?php
				if ( function_exists( 'wi_funnel_counts' ) ) {
					$wi_funnel_campaign_id = $campaign_id;
					$wi_funnel_compact     = true;
					$data                  = $results2;
					$wi_funnel_partial     = WEBINARIGNITION_PATH . 'UI/partials/wi-funnel-chart.php';
					if ( file_exists( $wi_funnel_partial ) ) {
						include $wi_funnel_partial;
					}
				}
				?>
			</div>
