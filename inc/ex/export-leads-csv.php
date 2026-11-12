<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Build a campaign's registrant list as a CSV string (with UTF-8 BOM).
 *
 * Shared by the wp-admin "Export Leads" download (this file, below) and the capability kernel tool
 * wi_export_leads. The logic is byte-for-byte the old inline block — only the echoing is captured
 * into a returned string so the agent path can reuse it without a browser download.
 *
 * @param int    $ID   Campaign id.
 * @param string $type Lead type ('evergreen_normal'|'evergreen_hot'|'evergreen'|'live', ...).
 * @return string The CSV content, or '' when the id/type are missing or the campaign is invalid.
 */
function webinarignition_export_leads_csv( $ID, $type ) {
	$ID   = absint( $ID );
	$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $ID );
	if ( ! is_object( $webinar_data ) ) {
		return '';
	}
	// Feldnamen in der Webinarsprache, EINE Quelle (inc/Functions/extra_functions.php).
	// Vorher stand hier eine eigene Kopie, die dieselben Felder anders benannte.
	$field_labels = function_exists( 'wi_campaign_field_labels' ) ? wi_campaign_field_labels( $webinar_data ) : array();

	if ( empty( $ID ) || empty( $type ) ) {
		return '';
	}

	global $wpdb;

	if ( 'evergreen_normal' === $type || 'evergreen_hot' === $type || 'evergreen' === $type ) {
		$table_db_name      = $wpdb->prefix . 'webinarignition_leads_evergreen';
		$table_meta_db_name = $wpdb->prefix . 'webinarignition_lead_evergreenmeta';
	} else {
		$table_db_name      = $wpdb->prefix . 'webinarignition_leads';
		$table_meta_db_name = $wpdb->prefix . 'webinarignition_leadmeta';
	}
	// Sanitize input values
	$ID = intval($ID); // Ensure $ID is an integer

	// Prepare and execute the query
	$leads_meta = $wpdb->get_results(
		$wpdb->prepare(
			"SELECT LM.lead_id, LM.meta_value
			 FROM `{$table_meta_db_name}` LM
			 WHERE LM.meta_key = %s",
			"wiRegForm_{$ID}"
		),
		ARRAY_A
	);
	$meta_fields = array();
	$meta_leads = array();
	if ( ! empty( $leads_meta ) ) {
		foreach ( $leads_meta as $lead_meta ) {
			$lead_meta_id = $lead_meta['lead_id'];
			$lead_meta_data = $lead_meta['meta_value'];

			if ( ! empty( $lead_meta_data ) ) {
				$lead_meta_data = maybe_unserialize( $lead_meta_data );
				$lead_meta_data = WebinarignitionLeadsManager::webinarignition_fix_opt_name( $lead_meta_data );
				if ( is_array( $lead_meta_data ) ) {
					$meta_leads[ $lead_meta_id ] = $lead_meta_data;
					if ( isset( $lead_meta_data['optName'] ) || isset( $lead_meta_data['optEmail'] ) ) {
						foreach ( $lead_meta_data as $field_name => $field ) {
							if (  is_array( $field )  ) {
								$field_label = $field['label'];
								$field_value = $field['value'];
								// optFName ist der Vorname aus neueren Anmeldungen: gleiche Spalte wie optName,
								// sonst steht "First Name" zweimal im Kopf (gemessen 2026-10-30).
								if ( 'optFName' === $field_name ) {
									$field_name = 'optName';
								}
								if ( ! isset( $meta_fields[ $field_name ] ) ) {
									$meta_fields[ $field_name ] = function_exists( 'wi_lead_field_label' ) ? wi_lead_field_label( $field_name, $webinar_data, $field_label ) : $field_label;
								}
							}
						}

					} else { // compatibility with old lead data
						foreach ( $lead_meta_data as $field_label => $field_value ) {
							// Alte Zeilen tragen das LABEL als Schluessel. Ueber den Katalog auf den
							// stabilen Schluessel zurueckfuehren, sonst entstehen doppelte Spalten
							// ("Enter first name" neben "First Name", gemessen 2026-10-30).
							$wi_slug = is_array( $field_labels ) ? array_search( $field_label, $field_labels, true ) : false;
							$meta_fields[ false !== $wi_slug ? $wi_slug : $field_label ] = $field_label;
						}
					}
				}
			}
		}//end foreach
	}//end if

	// Technische Felder und Identitaets-Dubletten fliegen aus dem Export (Tobias 2026-10-30):
	// sie haben eigene Spalten oder gehoeren niemandem. Dieselbe Liste wie in der Konsole.
	if ( function_exists( 'wi_lead_meta_hidden_keys' ) ) {
		foreach ( wi_lead_meta_hidden_keys() as $wi_hidden_key ) {
			unset( $meta_fields[ $wi_hidden_key ] );
		}
	}

	if (!isset($meta_fields['webinar_timezone'])) {
		$meta_fields['webinar_timezone'] = function_exists( 'wi_lead_field_label' ) ? wi_lead_field_label( 'webinar_timezone', $webinar_data ) : 'webinar_timezone';
	}
	// #A2135: name and email are written for every row further down, so they must exist as header
	// columns too — otherwise the header is one or two columns shorter than the data underneath it.
	if ( ! isset( $meta_fields['full_name'] ) ) {
		$meta_fields['full_name'] = function_exists( 'wi_lead_field_label' ) ? wi_lead_field_label( 'full_name', $webinar_data ) : 'full_name';
	}
	if ( ! isset( $meta_fields['optEmail'] ) ) {
		$meta_fields['optEmail'] = 'optEmail';
	}

	// Desired field order
	$order = ['full_name', 'optEmail', 'optName', 'optLName', 'optPhone', 'webinar_timezone','optSalutation','optReason'];

	// Reorder array
	$reordered_fields = [];

	// First add the desired fields in the defined order
	foreach ($order as $key) {
		if (isset($meta_fields[$key])) {
			$reordered_fields[$key] = $meta_fields[$key];
			unset($meta_fields[$key]); // Remove from original to avoid duplication
		}
	}

	// Append any remaining fields
	$meta_fields = array_merge($reordered_fields, $meta_fields);
	// #A1UTME: UTM columns ride along on every exported row (same DB columns as the chips/filters).
	foreach ( array( 'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content' ) as $wi_utm_col ) {
		$meta_fields[ $wi_utm_col ] = $wi_utm_col;
	}
	// Kopfzeilen in der Webinarsprache: der Katalog gewinnt, das gespeicherte Label ist Rueckfall.
	if ( function_exists( 'wi_lead_field_label' ) ) {
		foreach ( $meta_fields as $wi_col_key => $wi_col_label ) {
			if ( in_array( $wi_col_key, array( 'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content' ), true ) ) {
				continue;
			}
			$meta_fields[ $wi_col_key ] = wi_lead_field_label( $wi_col_key, $webinar_data, $wi_col_label );
		}
	}

	// #A2135: the single source of truth for column order — header and every data row iterate this.
	$wi_export_columns = array_keys( $meta_fields );
	$query_params = array( $ID );

	$results = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $table_db_name WHERE app_id = %d", $query_params ) );

	// Jede Zelle gegen Formel-Anfaenge entschaerfen (Excel fuehrt = + - @ sonst aus).
	// Label UND Wert kommen vom Teilnehmer, also gilt es fuer beide.
	$wi_cell = function ( $value ) {
		// Erst escapen, dann entschaerfen: sonst wird aus dem Schutz-Apostroph ein &#039; und
		// Excel zeigt ihn als Text mit, statt die Zelle ruhig zu halten (gemessen 2026-10-30).
		$value = esc_html( (string) $value );
		return function_exists( 'wi_csv_safe_cell' ) ? wi_csv_safe_cell( $value ) : $value;
	};

	$out = "\xEF\xBB\xBF"; // UTF-8 BOM for Excel

	$headers = array(
		wi_campaign_translate( 'Registration date', $webinar_data ),
		wi_campaign_translate( 'Attended', $webinar_data ),
		wi_campaign_translate( 'Attendance dates', $webinar_data ),
	);
	$out .= esc_html( implode( ',', array_map( 'esc_html', $headers ) ) );

	if(empty($results)) {
		if (!isset($field_labels['webinar_timezone'])) {
			$field_labels['webinar_timezone'] = 'webinar_timezone';
		}
		if (!isset($field_labels['full_name'])) {
			$field_labels['full_name'] = 'full_name';
		}
		$reordered_fields = [];
		// First add the desired fields in the defined order
		foreach ($order as $key) {
			if (isset($field_labels[$key])) {
				$reordered_fields[$key] = $field_labels[$key];
				unset($field_labels[$key]); // Remove from original to avoid duplication
			}
		}
		// Append any remaining fields
		$field_labels = array_merge($reordered_fields, $field_labels);
		$show_label = array('optEmail', 'optName', 'optLName', 'optPhone');
		foreach($field_labels as $field_name => $label) {
			if(in_array($field_name, $show_label)) {
				$out .= ',';
				$out .= $wi_cell( $label );
			}else{
				$out .= ',';
				$out .= $wi_cell( $field_name );
			}
		}
	}else{

		if ( ! empty( $meta_fields ) ) {
			// #A2135: no space after the separator — a header cell called " E-Mail" only survived
			// because the importer trims; other tools take the leading space literally.
			$out .= ',';
			$out .= implode( ',', array_map( $wi_cell, array_map( 'sanitize_text_field', $meta_fields ) ) );
		}
	}

	$out .= "\n";

	usort($results, function($a, $b) {
		return $b->ID <=> $a->ID;
	});
	foreach ( $results as $r ) {
		$lead_meta = WebinarignitionLeadsManager::webinarignition_get_lead_meta( $r->ID, 'wiRegForm', webinarignition_is_auto( $webinar_data ) ? 'evergreen' : 'live' );

		if ( ! empty( $lead_meta['meta_value'] ) ) {
			$lead_meta_data = maybe_unserialize( $lead_meta['meta_value'] );
			$lead_meta_data = WebinarignitionLeadsManager::webinarignition_fix_opt_name( $lead_meta_data );
		}else{
			$lead_meta_data = array();
		}
		// #A2135: the header columns are built from the campaign-scoped meta row (wiRegForm_<id>),
		// while this loop reads the unscoped one (wiRegForm) — two different rows per lead. Merge the
		// campaign-scoped values in (they win) so a column the header promises is actually filled.
		if ( isset( $meta_leads[ $r->ID ] ) && is_array( $meta_leads[ $r->ID ] ) ) {
			$lead_meta_data = array_merge( is_array( $lead_meta_data ) ? $lead_meta_data : array(), $meta_leads[ $r->ID ] );
		}

		$out .= esc_html( str_replace( ',', ' -', $r->created ) );
		$out .= ',';
		$wi_export_type = webinarignition_is_auto( $webinar_data ) ? 'evergreen' : 'live';
		$wi_attended_yes = ( isset( $r->event ) && 'yes' === strtolower( (string) $r->event ) )
			|| ( ! empty( $r->lead_status ) && 'no' !== strtolower( (string) $r->lead_status ) );
		$wi_att_last = '';
		$wi_att_dates = array();
		if ( class_exists( 'WebinarignitionLeadsManager' ) ) {
			$wi_last_row = WebinarignitionLeadsManager::webinarignition_get_lead_meta( (int) $r->ID, 'wi_attended_last', $wi_export_type );
			if ( ! empty( $wi_last_row['meta_value'] ) ) {
				$wi_att_last = substr( (string) $wi_last_row['meta_value'], 0, 10 );
			}
			$wi_hist_row = WebinarignitionLeadsManager::webinarignition_get_lead_meta( (int) $r->ID, 'wi_attended_history', $wi_export_type );
			if ( ! empty( $wi_hist_row['meta_value'] ) ) {
				$wi_hist = json_decode( (string) $wi_hist_row['meta_value'], true );
				if ( is_array( $wi_hist ) ) {
					foreach ( $wi_hist as $wi_h ) {
						if ( ! empty( $wi_h['at'] ) ) {
							$wi_att_dates[] = substr( (string) $wi_h['at'], 0, 10 );
						}
					}
					$wi_att_dates = array_values( array_unique( $wi_att_dates ) );
				}
			}
		}
		if ( ! $wi_attended_yes ) {
			$out .= 'No';
		} elseif ( '' !== $wi_att_last ) {
			$out .= esc_html( 'Yes / ' . $wi_att_last );
		} else {
			$out .= 'Yes';
		}
		$out .= ',';
		$out .= esc_html( implode( '; ', $wi_att_dates ) );
		// #A2135: one cell per header column, in header order. Before this each row emitted the
		// fields THAT LEAD happened to carry, in that lead's own order, against a header built once
		// from the union of all leads — so a lead with fewer meta fields shifted every following
		// column and the exported file could not be imported again.
		foreach ( $wi_export_columns as $wi_col ) {
			$out .= ',';
			switch ( $wi_col ) {
				case 'full_name':
					$out .= $wi_cell( isset( $lead_meta_data['full_name']['value'] ) && '' !== $lead_meta_data['full_name']['value'] ? $lead_meta_data['full_name']['value'] : $r->name );
					break;
				case 'optEmail':
					$out .= $wi_cell( $r->email );
					break;
				case 'optName':
					$out .= $wi_cell( isset( $lead_meta_data['optName']['value'] ) && '' !== $lead_meta_data['optName']['value'] ? $lead_meta_data['optName']['value'] : $r->name );
					break;
				case 'optPhone':
					$out .= $wi_cell( isset( $lead_meta_data['optPhone']['value'] ) && '' !== $lead_meta_data['optPhone']['value'] ? $lead_meta_data['optPhone']['value'] : $r->phone );
					break;
				case 'webinar_timezone':
					$out .= $wi_cell( ! empty( $r->lead_timezone ) ? $r->lead_timezone : $r->lead_browser_and_os );
					break;
				default:
					// #A1UTME: UTM columns are plain lead-table fields, not meta fields.
					if ( in_array( $wi_col, array( 'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content' ), true ) ) {
						$out .= $wi_cell( isset( $r->{$wi_col} ) && is_string( $r->{$wi_col} ) ? $r->{$wi_col} : '' );
						break;
					}
					$out .= $wi_cell( isset( $lead_meta_data[ $wi_col ]['value'] ) ? $lead_meta_data[ $wi_col ]['value'] : '' );
					break;
			}
		}
		$out .= "\n";
		$lead_meta_data = array();
	}

	return $out;
}
