<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<!-- ON AIR AREA -->
<div id="leadTab" style="display:none;" class="consoleTabs">
	<?php 
					$mapped_fields = get_post_meta( $webinar_data->id, 'webinar_import_mapped_fields', true );

					// Registrant CSV download: paid licence only, trial excluded. Server gate in webinarignition_export_leads().
					// Deny by default: see inc/wi-export-gate.php (Tobias 2026-11-02).
					$wi_can_export_leads   = wi_export_is_allowed();
					$wi_export_upgrade_url = function_exists( 'wi_license_export_upgrade_url' ) ? wi_license_export_upgrade_url() : '';

					// Zeitzone nachtragen: dieselbe Berechtigung, die auch den CSV-Import öffnet
					// (Administrator oder zugelassener Live-Host). Ohne sie bleibt die Zeitzone
					// reine Anzeige und es wird kein Bearbeiten-Element gerendert.
					$wi_lead_tz_can_edit = function_exists( 'webinarignition_reh_wi_current_user_can_import_csv' )
						&& webinarignition_reh_wi_current_user_can_import_csv( $webinar_data );

					// Ereignis-Zeitzone der Kampagne als IANA-Name. Sie ist die Vorbelegung für
					// manuell angelegte Registranten und für den CSV-Import; leer nur, wenn die
					// Zeitzonen-Klasse in diesem Build fehlt.
					$wi_lead_event_tz_iana = '';
					if ( class_exists( 'WiEventSchedule' ) ) {
						$wi_lead_event_tz_iana = WiEventSchedule::normalize_tz( WiEventSchedule::webinar_display_tz( $webinar_data )->getName() );
					} elseif ( isset( $webinar_data->webinar_timezone ) ) {
						$wi_lead_event_tz_iana = trim( (string) $webinar_data->webinar_timezone );
					}

					// Ereignis-Zeitzone als lesbares Etikett. Sie steht einmal im Kopf des Blocks,
					// weil sie fuer alle Teilnehmer gleich ist; in den Zeilen steht die Zone des
					// Teilnehmers (Tobias 2026-10-30).
					$wi_console_event_tz_label = '';
					if ( ! webinarignition_is_auto( $webinar_data ) && '' !== $wi_lead_event_tz_iana && function_exists( 'wi_participant_timezone_display_label' ) ) {
						$wi_console_event_tz_label = wi_participant_timezone_display_label( $wi_lead_event_tz_iana );
					}

	if ( webinarignition_fs()->is__premium_only() ){
		if ( wi_plan_above_essential() ) { ?>
			<form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post"
				id="webinarignition_export_example_leads_form" target="_blank">
				<div id="ezrestrict-verify-inputs">
					<input type="hidden" name="action" value="webinarignition_export_leads_example">
					<input type="hidden" name="webinarignition_webinar_id" value="<?php echo absint( $webinar_data->id ); ?>">
					<input type="hidden" name="webinarignition_export_nonce" value="<?php echo esc_attr( wp_create_nonce( 'webinarignition_export_leads_example' ) ); ?>">
					<input type="hidden" name="webinarignition_leads_type" id="webinarignition_leads_type"
						value="<?php echo webinarignition_is_auto( $webinar_data ) ? 'evergreen' : 'live'; ?>">
				</div>
			</form>

			<div class="innerOuterContainer">
				<div class="innerContainer">
					<div class="questionMainTa2b" style="margin-top: 20px;">
						<div class="airSwitch" style="padding-top: 0px;">
							<div class="airSwitchLeft">
								<span class="airSwitchTitle"><?php esc_html_e( 'Your Registrants Command Center', 'webinar-ignition' ); ?></span>
								<span class="airSwitchInfo"><?php esc_html_e( 'All the stats you will need for your registrants...', 'webinar-ignition' ); ?></span>
								<?php if ( '' !== $wi_console_event_tz_label ) : ?>
									<span class="wi-console-event-tz">
										<?php echo wi_fa3_icon( 'time', array( 'attrs' => array( 'style' => 'margin-right: 5px;' ) ) ); ?>
										<?php esc_html_e( 'Event timezone:', 'webinar-ignition' ); ?>
										<b><?php echo esc_html( $wi_console_event_tz_label ); ?></b>
									</span>
								<?php endif; ?>
							</div>

							<form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post"
								id="webinarignition_export_leads_form" target="_blank">
								<div id="ezrestrict-verify-inputs">
									<input type="hidden" name="action" value="webinarignition_export_leads">
									<input type="hidden" name="webinarignition_webinar_id" value="<?php echo absint( $webinar_data->id ); ?>">
									<input type="hidden" name="webinarignition_export_nonce" value="<?php echo esc_html( wp_create_nonce( 'webinarignition_export_leads') ); ?>">
									<input type="hidden" name="webinarignition_leads_type" id="webinarignition_leads_type"
										value="<?php echo webinarignition_is_auto( $webinar_data ) ? 'evergreen' : 'live'; ?>">
								</div>
							</form>

													<!-- wi-js-105 Code Copied to webinarignition-frontend.js File -->
													<div class="airSwitchRight">
														<?php if ( webinarignition_is_auto( $webinar_data ) ) { ?>
															<?php if ( Webinar_Ignition_Notices_Manager::webinarignition_only_pro_users_can_use() || webinarignition_fs()->is_trial() ) { ?>
																<button type="button" href="#" id="live_delete"
																		class="small button secondary" style="margin-right: 0px;">
																	<?php esc_html_e( 'Delete all', 'webinar-ignition' ); ?>
																</button>
																<?php if ( $wi_can_export_leads ) { ?>
																<button type="button" href="#" onclick="webinarignitionExportLeads('evergreen_normal')"
																		class="small button secondary" style="margin-right: 0px;">
																	<?php esc_html_e( 'Export CSV', 'webinar-ignition' ); ?>
																</button>
																<?php } elseif ( ! empty( $wi_export_upgrade_url ) ) { ?>
																<a href="<?php echo esc_url( $wi_export_upgrade_url ); ?>" target="_blank"
																		class="small button secondary" style="margin-right: 0px;"
																		title="<?php echo esc_attr_x( 'Your registrants are saved and they stay saved. Buy the licence now and your trial ends — the export works straight away.', 'admin_marketing', 'webinar-ignition' ); ?>"><?php echo wi_fa3_icon( 'lock' ); ?>
																	<?php echo esc_html_x( 'Export CSV — buy licence', 'admin_marketing', 'webinar-ignition' ); ?>
																</a>
																<?php } ?>
																<!-- <button type="button" href="#" onclick="webinarignitionExportLeads('evergreen_hot')"
																		class="small button secondary" style="margin-right: 0px;">
																	<?php // esc_html_e( 'HOT LEADS', 'webinar-ignition' ); ?>
																</button> -->
															<?php } ?>
															<a href="#" id="showtrackingcode" class="small button secondary" style="margin-right: 0px;"> <?php esc_html_e( 'Get Order Code', 'webinar-ignition' ); ?></a>
														<?php } else { ?>
															<?php if ( Webinar_Ignition_Notices_Manager::webinarignition_only_pro_users_can_use() || webinarignition_fs()->is_trial() ) { ?>
																<button type="button" href="#" id="live_delete"
																		class="small button secondary" style="margin-right: 0px;">
																	<?php esc_html_e( 'Delete all', 'webinar-ignition' ); ?>
																</button>
																<?php if ( $wi_can_export_leads ) { ?>
																<button type="button" href="#" onclick="webinarignitionExportLeads('live_normal')"
																		class="small button secondary" style="margin-right: 0px;">
																	<?php esc_html_e( 'Export CSV', 'webinar-ignition' ); ?>
																</button>
																<?php } elseif ( ! empty( $wi_export_upgrade_url ) ) { ?>
																<a href="<?php echo esc_url( $wi_export_upgrade_url ); ?>" target="_blank"
																		class="small button secondary" style="margin-right: 0px;"
																		title="<?php echo esc_attr_x( 'Your registrants are saved and they stay saved. Buy the licence now and your trial ends — the export works straight away.', 'admin_marketing', 'webinar-ignition' ); ?>"><?php echo wi_fa3_icon( 'lock' ); ?>
																	<?php echo esc_html_x( 'Export CSV — buy licence', 'admin_marketing', 'webinar-ignition' ); ?>
																</a>
																<?php } ?>
																<!-- <button type="button" href="#" onclick="webinarignitionExportLeads('live_hot')"
																		class="small button secondary" style="margin-right: 0px;">
																	<?php // esc_html_e( 'HOT LEADS', 'webinar-ignition' ); ?>
																</button> -->
																<a href="#" id="importLeads" class="small button secondary" style="margin-right: 0px;"><?php echo wi_fa3_icon( 'group' ); ?> <?php esc_html_e( 'Add registrants', 'webinar-ignition' ); ?>
																</a>
															<?php } ?>
															<a href="#" id="showtrackingcode" class="small button secondary" style="margin-right: 0px;"> <?php esc_html_e( 'Get Order Code', 'webinar-ignition' ); ?></a>
														<?php } ?>
													</div>
							<br clear="all"/>

							<!-- Registrants hinzufuegen: drei Reiter (von Hand, CSV-Text, CSV-Datei) -->
							<div class="importCSVArea" style="display: none;">
								<div class="wi-add-tabs" role="tablist">
									<?php if ( $wi_lead_tz_can_edit ) : ?>
										<button type="button" class="wi-add-tab" role="tab" aria-pressed="false" data-tab="manual"><?php esc_html_e( 'By hand', 'webinar-ignition' ); ?></button>
									<?php endif; ?>
									<button type="button" class="wi-add-tab" role="tab" aria-pressed="false" data-tab="csv"><?php esc_html_e( 'CSV', 'webinar-ignition' ); ?></button>
									<button type="button" class="wi-add-tab" role="tab" aria-pressed="false" data-tab="file"><?php esc_html_e( 'CSV file', 'webinar-ignition' ); ?></button>
								</div>
								<?php
								/*
								 * Zusatzfelder der Kampagne: EINE Quelle (ar_fields_order), zweimal gerendert.
								 * Einmal in den ersten Kontakt-Kasten, einmal in das Template
								 * #wi-lead-add-extra-fields, aus dem das JS jede nachwachsende Zeile klont.
								 * Damit koennen PHP und JS nicht auseinanderlaufen.
								 */
								$wi_lead_add_extra_defs = function_exists( 'wi_console_lead_extra_field_definitions' )
									? wi_console_lead_extra_field_definitions( $webinar_data )
									: array();
								$wi_lead_add_extra_php  = array();
								foreach ( $wi_lead_add_extra_defs as $wi_lead_add_extra_slug => $wi_lead_add_extra_def ) {
									// Ein Auswahlfeld ohne Optionen zeigt die Anmeldung gar nicht erst
									// (optin-form-generate.php:1110); hier genauso.
									if ( 'select' === $wi_lead_add_extra_def['type'] && empty( $wi_lead_add_extra_def['options'] ) ) {
										continue;
									}
									$wi_lead_add_extra_php[ $wi_lead_add_extra_slug ] = $wi_lead_add_extra_def;
								}
								$wi_lead_add_extra_count = count( $wi_lead_add_extra_php );
								$wi_render_lead_add_extra_fields = function () use ( $wi_lead_add_extra_php ) {
									foreach ( $wi_lead_add_extra_php as $wi_extra ) {
										?>
										<label class="wi-lead-add-extra-field">
											<span class="wi-lead-add-extra-label"><?php echo esc_html( $wi_extra['label'] ); ?></span>
											<?php if ( 'textarea' === $wi_extra['type'] ) : ?>
												<textarea class="wi-lead-add-extra-input" rows="2" data-extra-slug="<?php echo esc_attr( $wi_extra['slug'] ); ?>" aria-label="<?php echo esc_attr( $wi_extra['label'] ); ?>"></textarea>
											<?php elseif ( 'select' === $wi_extra['type'] ) : ?>
												<select class="wi-lead-add-extra-input" data-extra-slug="<?php echo esc_attr( $wi_extra['slug'] ); ?>" aria-label="<?php echo esc_attr( $wi_extra['label'] ); ?>">
													<option value=""><?php esc_html_e( 'Please select an option', 'webinar-ignition' ); ?></option>
													<?php foreach ( $wi_extra['options'] as $wi_extra_option ) : ?>
														<option value="<?php echo esc_attr( $wi_extra_option['value'] ); ?>"><?php echo esc_html( $wi_extra_option['label'] ); ?></option>
													<?php endforeach; ?>
												</select>
											<?php else : ?>
												<input type="text" class="wi-lead-add-extra-input" data-extra-slug="<?php echo esc_attr( $wi_extra['slug'] ); ?>" aria-label="<?php echo esc_attr( $wi_extra['label'] ); ?>">
											<?php endif; ?>
										</label>
										<?php
									}
								};
								?>

								<?php if ( $wi_lead_tz_can_edit ) : ?>
									<!-- Reiter 1: von Hand, ein Kasten je Kontakt -->
									<div class="wi-lead-add-area" data-wi-tab-panel="manual" data-event-tz="<?php echo esc_attr( $wi_lead_event_tz_iana ); ?>">
										<div class="wi-lead-add-head">
											<?php if ( $wi_lead_add_extra_count > 0 ) : ?>
												<a href="#" class="wi-lead-add-extra-toggle" aria-expanded="false">
													<span class="wi-lead-add-extra-sign" aria-hidden="true">+</span>
													<span class="wi-lead-add-extra-text"><?php esc_html_e( 'Show the other fields of this campaign', 'webinar-ignition' ); ?></span>
													<span class="wi-lead-add-extra-count">(<?php echo esc_html( (string) $wi_lead_add_extra_count ); ?>)</span>
												</a>
											<?php endif; ?>
										</div>
										<div class="wi-lead-add-list" id="wi-lead-add-list">
											<div class="wi-lead-add-line">
												<div class="wi-lead-add-main">
													<input type="text" class="wi-lead-add-name" placeholder="<?php esc_attr_e( 'Name', 'webinar-ignition' ); ?>" aria-label="<?php esc_attr_e( 'Name', 'webinar-ignition' ); ?>">
													<input type="email" class="wi-lead-add-email" placeholder="<?php esc_attr_e( 'Email', 'webinar-ignition' ); ?>" aria-label="<?php esc_attr_e( 'Email', 'webinar-ignition' ); ?>">
													<input type="tel" class="wi-lead-add-phone" placeholder="<?php esc_attr_e( 'Phone', 'webinar-ignition' ); ?>" aria-label="<?php esc_attr_e( 'Phone', 'webinar-ignition' ); ?>">
													<select class="wi-lead-add-tz" aria-label="<?php esc_attr_e( 'Timezone', 'webinar-ignition' ); ?>"></select>
													<a href="#" class="wi-lead-add-remove"><?php esc_html_e( 'Remove', 'webinar-ignition' ); ?></a>
												</div>
												<div class="wi-lead-add-extra-row">
													<?php $wi_render_lead_add_extra_fields(); ?>
												</div>
											</div>
										</div>
										<div class="wi-lead-add-foot">
											<label class="wi-lead-add-sendmail-wrap">
												<input type="checkbox" class="wi-lead-add-sendmail" value="1">
												<?php esc_html_e( 'Send confirmation email', 'webinar-ignition' ); ?>
											</label>
											<a href="#" class="button secondary wi-lead-add-submit"><?php esc_html_e( 'Add registrants', 'webinar-ignition' ); ?></a>
											<span class="wi-lead-add-limit" style="display: none;"></span>
											<span class="wi-lead-add-status"></span>
										</div>
									</div>
								<?php endif; ?>

								<!-- Reiter 2: CSV-Text einfuegen -->
								<div data-wi-tab-panel="csv">
									<textarea id="importCSV" placeholder="<?php esc_attr_e( 'Name, Email, Phone, Timezone', 'webinar-ignition' ); ?>" aria-label="<?php esc_attr_e( 'CSV rows', 'webinar-ignition' ); ?>"></textarea>
									<?php
									// Zeitzone und Bestätigungsmail für den CSV-Text. Die Optionsliste kommt
									// aus dem Template #wi-lead-tz-options und wird per JS geklont; ohne
									// die Berechtigung dazu bleibt die Auswahl weg.
									if ( $wi_lead_tz_can_edit ) :
										?>
										<p class="wi-import-tz-wrap">
											<label for="wi-import-tz"><?php esc_html_e( 'Timezone for rows without one', 'webinar-ignition' ); ?></label>
											<select id="wi-import-tz" data-event-tz="<?php echo esc_attr( $wi_lead_event_tz_iana ); ?>"></select>
										</p>
										<?php
									endif;
									?>
									<div class="wi-add-foot">
										<label class="wi-import-sendmail-wrap">
											<input type="checkbox" id="wi-import-sendmail" class="wi-import-sendmail" value="1">
											<?php esc_html_e( 'Send confirmation email', 'webinar-ignition' ); ?>
										</label>
										<a href="#" class="button secondary" id="addCSV"><?php esc_html_e( 'Import rows', 'webinar-ignition' ); ?></a>
									</div>
								</div>

								<!-- Reiter 3: CSV-Datei in drei Schritten -->
								<div data-wi-tab-panel="file">
									<div class="wi-add-step">
										<span class="wi-add-step-num" aria-hidden="true">1</span>
										<span class="wi-add-step-label"><?php esc_html_e( 'Choose the file', 'webinar-ignition' ); ?></span>
									</div>
									<form id="csv-upload-form" method="POST" enctype="multipart/form-data">
										<?php
										// Der Browser beschriftet ein Dateifeld in SEINER Sprache ("Datei
										// auswaehlen"), egal was im HTML steht. Deshalb liegt das Feld
										// unsichtbar unter einem eigenen Knopf, und der Dateiname steht
										// daneben (Tobias 2026-10-30: die Seite ist englisch).
										?>
										<label class="wi-file-pick">
											<input type="file" class="wi-file-native" name="csv_file" accept="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet, application/vnd.ms-excel, .txt, .csv" aria-label="<?php esc_attr_e( 'CSV file', 'webinar-ignition' ); ?>" />
											<span class="wi-file-btn"><?php esc_html_e( 'Choose file', 'webinar-ignition' ); ?></span>
											<span class="wi-file-name" data-empty="<?php esc_attr_e( 'No file chosen', 'webinar-ignition' ); ?>"><?php esc_html_e( 'No file chosen', 'webinar-ignition' ); ?></span>
										</label>
										<?php
										// Der Knopf des Formulars bleibt stehen (Enter und ein Klick ohne JS
										// senden weiter), sichtbar ist aber der Schritt unten. Ohne JS ginge
										// der Import sonst gar nicht mehr.
										?>
										<input type="submit" class="wi-add-native-submit" value="<?php esc_attr_e( 'Read and map', 'webinar-ignition' ); ?>" tabindex="-1" aria-hidden="true">
									</form>
									<div class="wi-add-step wi-add-step-readmap">
										<span class="wi-add-step-num" aria-hidden="true">2</span>
										<span class="wi-add-step-label wi-add-step-hint"><?php esc_html_e( 'Read and map', 'webinar-ignition' ); ?></span>
										<a href="#" class="button secondary" id="wi-csv-readmap" style="display: none;" aria-disabled="true"><?php esc_html_e( 'Read and map', 'webinar-ignition' ); ?></a>
									</div>
									<div class="wi-add-step wi-add-step-mapping">
										<span class="wi-add-step-num" aria-hidden="true">3</span>
										<span class="wi-add-step-label"><?php esc_html_e( 'Map the columns, then import', 'webinar-ignition' ); ?></span>
									</div>
									<!-- mapping import form data (wird vom bestehenden JS gefuellt) -->
									<div id="mapping-container"></div>
									<div class="wi-add-foot wi-add-foot-file">
										<label class="wi-import-sendmail-wrap">
											<input type="checkbox" id="wi-csv-sendmail-check" class="wi-import-sendmail" value="1">
											<?php esc_html_e( 'Send confirmation email', 'webinar-ignition' ); ?>
										</label>
										<a href="#" class="button secondary wi-btn-locked wi-csv-import-btn" id="wi-csv-import-btn" aria-disabled="true"><?php esc_html_e( 'Import registrants', 'webinar-ignition' ); ?></a>
										<?php
										// Die Datei-Funktion liest das Haekchen aus diesem versteckten Feld
										// (assets/webinarignition-admin-dashboard.js, uploadCsvWithMapping).
										// Standard aus, wie in den beiden anderen Reitern.
										?>
										<input type="hidden" id="wi-csv-sendmail" value="0">
										<button type="button" class="wi-add-example-btn"
												onclick="webinarignitionExportLeadsExample('<?php echo webinarignition_is_auto( $webinar_data ) ? 'evergreen_normal' : 'live_normal'; ?>')">
											<?php esc_html_e( 'Export example CSV', 'webinar-ignition' ); ?>
										</button>
									</div>
								</div>
							</div>

							<?php if ( $wi_lead_tz_can_edit && ! empty( $wi_lead_add_extra_php ) ) : ?>
								<template id="wi-lead-add-extra-fields">
									<?php $wi_render_lead_add_extra_fields(); ?>
								</template>
							<?php endif; ?>

							<!-- Order tracking pixel (inline, same page) -->
							<div class="importCSVArea orderCodeArea" style="display: none;">
								<h2><?php esc_html_e( 'Order Tracking Code', 'webinar-ignition' ); ?></h2>
								<h4><?php esc_html_e( 'Paste this code on your download or thank-you page to track purchases:', 'webinar-ignition' ); ?></h4>
								<textarea id="orderTrackingCode" readonly="readonly" rows="4"></textarea>
								<button type="button" id="copyOrderTrackingCode" class="small button secondary">
									<?php esc_html_e( 'Copy code', 'webinar-ignition' ); ?>
								</button>
								<p class="orderCodeShortcodeHint"><?php esc_html_e( 'On a WordPress thank-you page you can use this shortcode instead:', 'webinar-ignition' ); ?> <code>[wi_purchase_pixel]</code></p>
							</div>

							<?php
							// Teilnehmer-Zentrale: die Liste wird serverseitig gefiltert, sortiert und seitenweise
							// geholt (inc/wi-console-leads.php). Der Zustand steht in der Adresse, damit Filter und
							// Sortierung auch ohne JavaScript greifen; die Kacheln sind die Filter.
							$wi_leads_get = function ( $key ) {
								if ( ! isset( $_GET[ $key ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
									return '';
								}
								$wi_value = $_GET[ $key ]; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
								return is_scalar( $wi_value ) ? (string) $wi_value : '';
							};
							$wi_leads_state = wi_console_leads_args(
								array(
									'sort'   => $wi_leads_get( 'wi_leads_sort' ),
									'dir'    => $wi_leads_get( 'wi_leads_dir' ),
									'filter' => $wi_leads_get( 'wi_leads_filter' ),
									'q'      => $wi_leads_get( 'wi_leads_q' ),
									'utm'    => isset( $_GET['wi_leads_utm'] ) ? (array) $_GET['wi_leads_utm'] : array(), // phpcs:ignore WordPress.Security.NonceVerification.Recommended
									'all'    => ! empty( $_GET['wi_leads_all'] ), // phpcs:ignore WordPress.Security.NonceVerification.Recommended
									'limit'  => 10,
									'offset' => 0,
								)
							);
							$wi_leads_page = wi_console_leads_page( $webinar_data, $wi_leads_state );
							$wi_leads_loaded = count( $wi_leads_page['rows'] );
							$wi_leads_total  = (int) $wi_leads_page['total'];
							// Die drei Kacheln zaehlen ohne gebouncte Zeilen (Q1, Tobias 2026-11-07);
							// die Klammer nennt den Unterschied. Beide Zahlen kommen aus einer Abfrage.
							$wi_leads_counts = wi_console_leads_counts( $webinar_data );
							$totalLeads               = (int) $wi_leads_counts['all'];
							$wi_leads_bounced_count   = (int) $wi_leads_counts['bounced'];
							$attendedCount            = (int) $wi_leads_counts['attended'];
							$purchasedCount           = (int) $wi_leads_counts['purchased'];
							$wi_leads_base   = remove_query_arg(
								array( 'wi_leads_sort', 'wi_leads_dir', 'wi_leads_filter', 'wi_leads_q', 'wi_leads_utm', 'wi_leads_all' ),
								add_query_arg( array() )
							);
							// Link auf denselben Zustand, mit einzelnen Feldern ueberschrieben (false entfernt sie).
							$wi_leads_url = function ( $overrides = array() ) use ( $wi_leads_base, $wi_leads_state ) {
								$wi_params = array();
								if ( '' !== $wi_leads_state['q'] ) {
									$wi_params['wi_leads_q'] = $wi_leads_state['q'];
								}
								if ( 'all' !== $wi_leads_state['filter'] ) {
									$wi_params['wi_leads_filter'] = $wi_leads_state['filter'];
								}
								if ( 'date' !== $wi_leads_state['sort'] || 'desc' !== $wi_leads_state['dir'] ) {
									$wi_params['wi_leads_sort'] = $wi_leads_state['sort'];
									$wi_params['wi_leads_dir']  = $wi_leads_state['dir'];
								}
								if ( ! empty( $wi_leads_state['utm'] ) ) {
									$wi_params['wi_leads_utm'] = $wi_leads_state['utm'];
								}
								return add_query_arg( array_merge( $wi_params, $overrides ), $wi_leads_base );
							};
							$wi_leads_is_filter = function ( $filter ) use ( $wi_leads_state ) {
								return $wi_leads_state['filter'] === $filter;
							};
							?>
							<!-- New Stats Funnel Design Leads: die drei Kacheln sind Filter (Tobias 2026-11-07). -->
							<div class="leadStatBlock">

								<?php
								// Q1, Fassung 3 (Tobias 2026-11-08): die Klammer gehoert IN die Kachel,
								// rechts neben die Zahl. Die Kachel ist deshalb kein einzelner Link mehr,
								// sondern eine Flaeche mit drei Zielen: Zahl und Beschriftung filtern auf
								// "alle", die Klammer auf die gebouncten Zeilen. Ohne JavaScript sind alle
								// drei normale Links, mit JavaScript uebernimmt derselbe Klick-Handler.
								$wi_bounced_active = $wi_leads_is_filter( 'bounced' );
								?>
								<div class="leadStat leadStat1<?php echo $wi_leads_is_filter( 'all' ) ? ' is-active' : ''; ?><?php echo $wi_bounced_active ? ' is-bounced-active' : ''; ?>">
									<div class="leadStatTop">
										<a class="wi-leadstat-num" id="leadTotal"
											href="<?php echo esc_url( $wi_leads_url( array( 'wi_leads_filter' => false, 'wi_leads_q' => false, 'wi_leads_utm' => false ) ) ); ?>"
											data-wi-lead-filter="all"
											aria-current="<?php echo $wi_leads_is_filter( 'all' ) ? 'true' : 'false'; ?>"
											title="<?php esc_attr_e( 'Show all registrants', 'webinar-ignition' ); ?>"><?php echo esc_html( $totalLeads ); ?></a>
									</div>
									<div class="leadStatLabel" style="border-bottom-left-radius: 5px;">
										<a class="wi-leadstat-label"
											href="<?php echo esc_url( $wi_leads_url( array( 'wi_leads_filter' => false, 'wi_leads_q' => false, 'wi_leads_utm' => false ) ) ); ?>"
											data-wi-lead-filter="all"><?php esc_html_e( 'total leads', 'webinar-ignition' ); ?></a>
										<?php if ( $wi_leads_bounced_count > 0 ) : ?>
										<a class="wi-leads-bounced-link<?php echo $wi_bounced_active ? ' is-active' : ''; ?>"
											href="<?php echo esc_url( $wi_leads_url( array( 'wi_leads_filter' => 'bounced' ) ) ); ?>"
											data-wi-lead-filter="bounced"
											aria-current="<?php echo $wi_bounced_active ? 'true' : 'false'; ?>"
											aria-label="<?php echo esc_attr( sprintf( _n( 'Show the %s bounced lead. It is not counted in total leads.', 'Show the %s bounced leads. They are not counted in total leads.', $wi_leads_bounced_count, 'webinar-ignition' ), number_format_i18n( $wi_leads_bounced_count ) ) ); ?>"
											title="<?php esc_attr_e( 'Only bounced leads', 'webinar-ignition' ); ?>"><?php
											/* translators: %s: number of bounced leads. */
											echo esc_html( sprintf( __( '(%s bounced)', 'webinar-ignition' ), number_format_i18n( $wi_leads_bounced_count ) ) );
										?></a>
										<?php endif; ?>
									</div>
								</div>

								<a class="leadStat leadStat2<?php echo $wi_leads_is_filter( 'attended' ) ? ' is-active' : ''; ?>"
									href="<?php echo esc_url( $wi_leads_url( array( 'wi_leads_filter' => 'attended' ) ) ); ?>"
									data-wi-lead-filter="attended"
									aria-current="<?php echo $wi_leads_is_filter( 'attended' ) ? 'true' : 'false'; ?>"
									title="<?php esc_attr_e( 'Only registrants who attended the live event', 'webinar-ignition' ); ?>">
										<div class="leadStatTop"><span id="eventTotal"><?php echo esc_html( $attendedCount ); ?></span></div>
										<div class="leadStatLabel"><?php esc_html_e( 'attended live event', 'webinar-ignition' ); ?></div>
								</a>

								<?php if ( function_exists( 'webinarignition_is_auto' ) && webinarignition_is_auto( $webinar_data ) ) { ?>
								<div class="leadStat leadStat3">
									<div class="leadStatTop"><span id="wiInstantAwaitingPlayTotal"><?php echo esc_html( isset( $wi_evergreen_pending_first_play_count ) ? (int) $wi_evergreen_pending_first_play_count : 0 ); ?></span></div>
									<div class="leadStatLabel"><?php esc_html_e( 'Instant: awaiting playback', 'webinar-ignition' ); ?></div>
								</div>
								<?php } ?>

								<a class="leadStat leadStat4<?php echo $wi_leads_is_filter( 'purchased' ) ? ' is-active' : ''; ?>"
									href="<?php echo esc_url( $wi_leads_url( array( 'wi_leads_filter' => 'purchased' ) ) ); ?>"
									data-wi-lead-filter="purchased"
									aria-current="<?php echo $wi_leads_is_filter( 'purchased' ) ? 'true' : 'false'; ?>"
									title="<?php esc_attr_e( 'Only registrants who purchased', 'webinar-ignition' ); ?>">
										<div class="leadStatTop"><span id="orderTotal"><?php echo esc_html( $purchasedCount ); ?></span></div>
										<div class="leadStatLabel"
											style="border-bottom-right-radius: 5px;"><?php esc_html_e( 'purchased', 'webinar-ignition' ); ?></div>
								</a>

								<br clear="left"/>

							</div>
						</div>

							<?php
							// #A1UTMC: UTM-Chips mit der Anzahl der Leads dahinter, in SQL gezaehlt
							// (inc/wi-console-leads.php). Ein Chip ist ein ganzer UTM-Wert; mehrere Chips
							// muessen alle zutreffen. Ohne JavaScript sind die Chips normale Links.
							$wi_console_utm_chips = wi_console_leads_utm_counts( $webinar_data );
							$wi_leads_active_utm  = array();
							foreach ( $wi_leads_state['utm'] as $wi_leads_utm_value ) {
								$wi_leads_active_utm[ strtolower( $wi_leads_utm_value ) ] = true;
							}
							?>
							<div class="wi-console-leads-controls">
								<label class="wi-console-leads-search-wrap">
									<span class="screen-reader-text"><?php esc_html_e( 'Search your registrants', 'webinar-ignition' ); ?></span>
									<input type="search" class="wi-console-leads-search" id="wi-leads-search" autocomplete="off"
										value="<?php echo esc_attr( $wi_leads_state['q'] ); ?>"
										placeholder="<?php esc_attr_e( 'Search Through Your Leads Here...', 'webinar-ignition' ); ?>">
								</label>
							</div>
							<?php if ( ! empty( $wi_console_utm_chips ) ) : ?>
							<div class="wi-console-leads-utm-chips-bar">
								<span class="wi-console-leads-utm-chips-label"
									title="<?php esc_attr_e( 'Click one value, or several (all must match).', 'webinar-ignition' ); ?>"><?php esc_html_e( 'Filter by UTM:', 'webinar-ignition' ); ?></span>
								<div class="wi-console-leads-chips">
									<?php
									foreach ( $wi_console_utm_chips as $wi_chip ) :
										$wi_chip_lower  = strtolower( $wi_chip['value'] );
										$wi_chip_active = isset( $wi_leads_active_utm[ $wi_chip_lower ] );
										$wi_chip_next   = array();
										foreach ( $wi_leads_state['utm'] as $wi_leads_utm_value ) {
											if ( strtolower( $wi_leads_utm_value ) !== $wi_chip_lower ) {
												$wi_chip_next[] = $wi_leads_utm_value;
											}
										}
										if ( ! $wi_chip_active ) {
											$wi_chip_next[] = $wi_chip['value'];
										}
										?>
										<a class="wi-console-leads-chip<?php echo $wi_chip_active ? ' is-active' : ''; ?>"
											href="<?php echo esc_url( $wi_leads_url( array( 'wi_leads_utm' => empty( $wi_chip_next ) ? false : $wi_chip_next ) ) ); ?>"
											data-wi-utm="<?php echo esc_attr( $wi_chip['value'] ); ?>"
											aria-current="<?php echo $wi_chip_active ? 'true' : 'false'; ?>"
											title="<?php esc_attr_e( 'Filter the registrant list by UTM values. Several chips = all must match.', 'webinar-ignition' ); ?>">
											<span class="wi-console-leads-chip-value"><?php echo esc_html( $wi_chip['value'] ); ?></span>
											<span class="wi-console-leads-chip-count"><?php echo esc_html( number_format_i18n( $wi_chip['count'] ) ); ?></span>
										</a>
									<?php endforeach; ?>
								</div>
								<a class="wi-console-leads-utm-reset" href="<?php echo esc_url( $wi_leads_url( array( 'wi_leads_utm' => false ) ) ); ?>"
									<?php echo empty( $wi_leads_active_utm ) ? 'hidden' : ''; ?>
									title="<?php esc_attr_e( 'Clear all UTM filters', 'webinar-ignition' ); ?>"><?php esc_html_e( 'Reset', 'webinar-ignition' ); ?></a>
							</div>
							<?php endif; ?>
						<?php
						// Manuell Registranten anlegen läuft jetzt im Reiter "By hand" des Panels
						// oben (#importLeads). Der frühere eigene Block .wi-lead-add-area an dieser
						// Stelle ist dort aufgegangen; die Zeitzonenliste (#wi-lead-tz-options)
						// steht weiterhin unten auf der Seite.
						?>
						<table id="leads" class="table table-striped table-bordered"
							data-wi-server-leads="1"
							data-wi-leads-total="<?php echo esc_attr( $wi_leads_total ); ?>"
							data-wi-leads-loaded="<?php echo esc_attr( $wi_leads_loaded ); ?>"
							data-wi-leads-limit="10"
							data-wi-leads-sort="<?php echo esc_attr( $wi_leads_state['sort'] ); ?>"
							data-wi-leads-dir="<?php echo esc_attr( $wi_leads_state['dir'] ); ?>"
							data-wi-leads-filter="<?php echo esc_attr( $wi_leads_state['filter'] ); ?>">
						<thead>
						<tr>
							<?php
							// Sortierkoepfe: Klick sortiert aufsteigend, nochmal absteigend, nochmal aus.
							// Der Pfeil zeigt den Zustand; ohne JavaScript ist jeder Kopf ein Link.
							$wi_leads_th = function ( $key, $label_html, $extra_class = '', $width = 0 ) use ( $wi_leads_state, $wi_leads_url ) {
								$wi_active = ( $wi_leads_state['sort'] === $key );
								$wi_dir    = $wi_active ? ( 'asc' === $wi_leads_state['dir'] ? 'asc' : 'desc' ) : '';
								$wi_next   = ! $wi_active ? 'asc' : ( 'asc' === $wi_dir ? 'desc' : '' );
								if ( '' === $wi_next ) {
									$wi_href  = $wi_leads_url( array( 'wi_leads_sort' => false, 'wi_leads_dir' => false ) );
									$wi_title = __( 'Remove sorting', 'webinar-ignition' );
								} else {
									$wi_href  = $wi_leads_url( array( 'wi_leads_sort' => $key, 'wi_leads_dir' => $wi_next ) );
									$wi_title = ( 'asc' === $wi_next ) ? __( 'Sort ascending', 'webinar-ignition' ) : __( 'Sort descending', 'webinar-ignition' );
								}
								$wi_arrow = ! $wi_active ? '&#8597;' : ( 'asc' === $wi_dir ? '&#8593;' : '&#8595;' );
								$wi_aria  = ! $wi_active ? 'none' : ( 'asc' === $wi_dir ? 'ascending' : 'descending' );
								echo '<th class="wi-leads-th ' . esc_attr( $extra_class ) . ( $wi_active ? ' is-sorted' : '' ) . '"' . ( $width > 0 ? ' width="' . (int) $width . '"' : '' ) . ' aria-sort="' . esc_attr( $wi_aria ) . '" data-wi-sort="' . esc_attr( $key ) . '">';
								echo '<a class="wi-leads-sort" href="' . esc_url( $wi_href ) . '" title="' . esc_attr( $wi_title ) . '">';
								echo $label_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- aufgebaut vom Aufrufer mit esc_html und Icons.
								echo '<span class="wi-leads-sort-arrow" aria-hidden="true">' . $wi_arrow . '</span>';
								echo '</a></th>';
							};
							$wi_leads_th(
								'name',
								wi_fa3_icon( 'user', array( 'attrs' => array( 'style' => 'margin-right: 5px;' ) ) ) . esc_html__( 'Registrants Information', 'webinar-ignition' ) . ':',
								'leadHead'
							);
							$wi_leads_th(
								'event',
								wi_fa3_icon( 'eye-open', array( 'attrs' => array( 'style' => 'margin-right: 5px;' ) ) ) . esc_html__( 'Attended Event', 'webinar-ignition' ) . ':'
							);
							$wi_leads_th( 'paid', esc_html__( 'Ordered', 'webinar-ignition' ) . ':' );
							$wi_leads_th(
								'email',
								wi_fa3_icon( 'envelope-alt', array( 'attrs' => array( 'style' => 'margin-right: 5px;' ) ) ) . ' ' . esc_html__( 'Email status', 'webinar-ignition' ) . ':',
								'',
								90
							);
							// Loeschen: keine Spalte zum Sortieren.
							echo '<th width="90">' . wi_fa3_icon( 'trash', array( 'attrs' => array( 'style' => 'margin-right: 5px;' ) ) ) . ' ' . esc_html__( 'delete', 'webinar-ignition' ) . '</th>';
							$wi_leads_th(
								'abo',
								wi_fa3_icon( 'trash', array( 'attrs' => array( 'style' => 'margin-right: 5px;' ) ) ) . ' ' . esc_html__( 'Subscription status:', 'webinar-ignition' ),
								'',
								90
							);
							?>
						</tr>
						</thead>
						<tbody>
							<?php
							// Erste Seite (oder bei "alle anzeigen" alle Zeilen). Dieselbe Funktion rendert
							// jede nachgeladene Seite im AJAX-Handler (inc/callback3.php).
							echo wi_console_leads_rows_html( $wi_leads_page['rows'], $webinar_data ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- jede Zeile escapt ihre Felder selbst.
							?>
						</tbody>
						</table>

						<!-- Nachladen statt Blaettern: Stand unten, "alle anzeigen" laedt den Rest (Strg+F). -->
						<div class="wi-console-leads-foot" id="wi-leads-foot"
							data-wi-loaded="<?php echo esc_attr( $wi_leads_loaded ); ?>"
							data-wi-total="<?php echo esc_attr( $wi_leads_total ); ?>">
							<span class="wi-console-leads-loaded" aria-live="polite"><?php
								if ( $wi_leads_total > 0 ) {
									printf(
										/* translators: 1: number of registrants loaded, 2: total number of registrants in the current filter. */
										esc_html__( '%1$s of %2$s loaded', 'webinar-ignition' ),
										esc_html( number_format_i18n( $wi_leads_loaded ) ),
										esc_html( number_format_i18n( $wi_leads_total ) )
									);
								} else {
									esc_html_e( 'No registrants match.', 'webinar-ignition' );
								}
							?></span>
							<a class="wi-console-leads-showall"
								href="<?php echo esc_url( $wi_leads_url( array( 'wi_leads_all' => 1 ) ) ); ?>"
								<?php echo ( $wi_leads_loaded >= $wi_leads_total ) ? 'hidden' : ''; ?>>
								<?php esc_html_e( 'Show all', 'webinar-ignition' ); ?></a>
							<span class="wi-console-leads-sentinel" aria-hidden="true"></span>
						</div>

						<?php
						// Auswahlliste für "Zeitzone ändern": einmal pro Seite aus PHP, die Selects
						// der Zeilen klonen daraus per JS. Nur Live, weil dort lead_timezone frei
						// wählbar ist (bei Evergreen bestimmt sie den Slot und alle Reminder-Zeiten).
						if ( $wi_lead_tz_can_edit && ! webinarignition_is_auto( $webinar_data ) ) :
							$wi_lead_tz_option_ids = function_exists( 'timezone_identifiers_list' ) ? timezone_identifiers_list() : array();
							?>
							<template id="wi-lead-tz-options">
								<?php
								foreach ( $wi_lead_tz_option_ids as $wi_lead_tz_option_id ) :
									// Beschriftung wie im Frontend ("Cairo, Africa (UTC+3)"): danach sucht
									// der Host, nicht nach dem nackten IANA-Namen. Der Wert bleibt die ID.
									$wi_lead_tz_option_label = function_exists( 'wi_participant_timezone_display_label' )
										? wi_participant_timezone_display_label( $wi_lead_tz_option_id )
										: $wi_lead_tz_option_id;
									if ( '' === $wi_lead_tz_option_label ) {
										$wi_lead_tz_option_label = $wi_lead_tz_option_id;
									}
									?>
									<option value="<?php echo esc_attr( $wi_lead_tz_option_id ); ?>"><?php echo esc_html( $wi_lead_tz_option_label ); ?></option>
								<?php endforeach; ?>
							</template>
							<?php
						endif;
						?>

						<br clear="all"/>
					</div>
				</div>
			</div>
		<?php } else{
			?>
			<div class="container">
				<?php include WEBINARIGNITION_PATH . 'templates/notices/pro-notice.php'; ?>
			</div>
			<?php
		}
	} else{
		?>
		<div class="container">
			<?php include WEBINARIGNITION_PATH . 'templates/notices/pro-notice.php'; ?>
		</div>
		<?php
	}?>
</div>

