<?php
/**
 * Participant command center (console, tab "Registrants"): the list itself.
 *
 * The list used to be "load every lead of the campaign, sort it in PHP, let the
 * browser page and filter it". On a campaign with a few thousand leads that is one
 * huge query, one huge HTML page and a browser that has to sort all of it before
 * the host sees row one. Everything the host does with the list (search, the three
 * tiles as filters, the UTM chips, sorting, scrolling further) is now answered by
 * SQL: a whitelisted ORDER BY, a prepared WHERE and LIMIT/OFFSET.
 *
 * One source for the row markup: lead.php renders the first page with the same
 * function the AJAX handler uses (webinarignition_console_leads, inc/callback3.php),
 * so the two can never drift apart.
 *
 * The three tiles keep their meaning: they are the campaign totals, not the count of
 * whatever is filtered right now.
 *
 * @package WebinarIgnition
 */

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'wi_console_leads_table' ) ) {
	/**
	 * Leads table of this campaign. Live and evergreen keep separate tables.
	 *
	 * @param object $webinar_data Campaign.
	 * @return string Table name with prefix.
	 */
	function wi_console_leads_table( $webinar_data ) {
		global $wpdb;

		$is_auto = function_exists( 'webinarignition_is_auto' ) && webinarignition_is_auto( $webinar_data );

		return $is_auto
			? $wpdb->prefix . 'webinarignition_leads_evergreen'
			: $wpdb->prefix . 'webinarignition_leads';
	}
}

if ( ! function_exists( 'wi_console_leads_meta_table' ) ) {
	/**
	 * Meta table that belongs to the leads table of this campaign.
	 *
	 * @param object $webinar_data Campaign.
	 * @return string Table name with prefix.
	 */
	function wi_console_leads_meta_table( $webinar_data ) {
		global $wpdb;

		$is_auto = function_exists( 'webinarignition_is_auto' ) && webinarignition_is_auto( $webinar_data );

		return $is_auto
			? $wpdb->prefix . 'webinarignition_lead_evergreenmeta'
			: $wpdb->prefix . 'webinarignition_leadmeta';
	}
}

if ( ! function_exists( 'wi_console_leads_attended_sql' ) ) {
	/**
	 * SQL condition for "attended the live event".
	 *
	 * Same rule the tile and the row label use: real presence only. A replay
	 * watcher is not a live participant (2026-11-04).
	 *
	 * @return string SQL condition on the leads table.
	 */
	function wi_console_leads_attended_sql() {
		return "LOWER(TRIM(COALESCE(lead_status,''))) IN ('attending','attended','complete')";
	}
}

if ( ! function_exists( 'wi_console_leads_args' ) ) {
	/**
	 * Normalise a raw request into the arguments the query understands.
	 *
	 * Everything is whitelisted here, so no caller can push a column name or a
	 * direction into the SQL.
	 *
	 * @param array $raw Raw values (GET or POST).
	 * @return array
	 */
	function wi_console_leads_args( $raw = array() ) {
		$raw = is_array( $raw ) ? $raw : array();

		$sort = isset( $raw['sort'] ) ? strtolower( trim( (string) $raw['sort'] ) ) : '';
		if ( ! in_array( $sort, array( 'date', 'name', 'event', 'paid', 'email', 'abo' ), true ) ) {
			$sort = 'date';
		}

		$dir = isset( $raw['dir'] ) ? strtolower( trim( (string) $raw['dir'] ) ) : '';
		$dir = ( 'asc' === $dir ) ? 'asc' : 'desc';

		$filter = isset( $raw['filter'] ) ? strtolower( trim( (string) $raw['filter'] ) ) : '';
		if ( ! in_array( $filter, array( 'all', 'attended', 'purchased', 'bounced' ), true ) ) {
			$filter = 'all';
		}

		$q = isset( $raw['q'] ) ? trim( wp_unslash( (string) $raw['q'] ) ) : '';
		$q = function_exists( 'sanitize_text_field' ) ? sanitize_text_field( $q ) : $q;
		if ( function_exists( 'mb_substr' ) ) {
			$q = mb_substr( $q, 0, 120 );
		}

		$utm_raw = isset( $raw['utm'] ) ? $raw['utm'] : array();
		if ( is_string( $utm_raw ) ) {
			$utm_raw = explode( ',', $utm_raw );
		}
		$utm = array();
		if ( is_array( $utm_raw ) ) {
			foreach ( $utm_raw as $utm_value ) {
				if ( ! is_scalar( $utm_value ) ) {
					continue;
				}
				$utm_value = function_exists( 'wp_unslash' ) ? wp_unslash( (string) $utm_value ) : (string) $utm_value;
				$utm_value = trim( $utm_value );
				if ( '' === $utm_value ) {
					continue;
				}
				$utm_key = strtolower( $utm_value );
				if ( isset( $utm[ $utm_key ] ) ) {
					continue;
				}
				$utm[ $utm_key ] = $utm_value;
				if ( count( $utm ) >= 10 ) {
					break;
				}
			}
		}

		$per_page = isset( $raw['limit'] ) ? (int) $raw['limit'] : 10;
		if ( $per_page < 1 ) {
			$per_page = 10;
		}
		if ( $per_page > 500 ) {
			$per_page = 500;
		}

		$offset = isset( $raw['offset'] ) ? (int) $raw['offset'] : 0;
		if ( $offset < 0 ) {
			$offset = 0;
		}

		$all = ! empty( $raw['all'] );

		return array(
			'sort'   => $sort,
			'dir'    => $dir,
			'filter' => $filter,
			'q'      => $q,
			'utm'    => array_values( $utm ),
			'limit'  => $per_page,
			'offset' => $offset,
			'all'    => $all,
		);
	}
}

if ( ! function_exists( 'wi_console_leads_where' ) ) {
	/**
	 * WHERE clause plus its prepared values.
	 *
	 * @param object $webinar_data Campaign.
	 * @param array  $args         Normalised arguments (see wi_console_leads_args).
	 * @return array { sql: string, params: array }
	 */
	function wi_console_leads_where( $webinar_data, $args ) {
		global $wpdb;

		$where  = array( 'app_id = %d' );
		$params = array( (int) $webinar_data->id );

		if ( 'attended' === $args['filter'] ) {
			$where[] = wi_console_leads_attended_sql();
		} elseif ( 'purchased' === $args['filter'] ) {
			$where[] = "trk2 = 'Yes'";
		} elseif ( 'bounced' === $args['filter'] ) {
			// The counter above leaves bounced leads out (Tobias 2026-11-07), so they need their
			// own way into the list: one click shows exactly the rows behind that difference.
			$where[] = 'COALESCE( email_bounced, 0 ) = 1';
		}

		if ( '' !== $args['q'] ) {
			$like    = '%' . $wpdb->esc_like( $args['q'] ) . '%';
			$where[] = '( name LIKE %s OR email LIKE %s OR phone LIKE %s OR utm_source LIKE %s OR utm_medium LIKE %s OR utm_campaign LIKE %s OR utm_term LIKE %s OR utm_content LIKE %s )';
			for ( $wi_i = 0; $wi_i < 8; $wi_i++ ) {
				$params[] = $like;
			}
		}

		// A chip is a whole UTM value, not a word inside one: "mail" must not match
		// "gmail". Several chips mean all of them have to match (AND), as before.
		foreach ( $args['utm'] as $wi_chip ) {
			$where[] = "( LOWER(TRIM(COALESCE(utm_source,''))) = %s"
				. " OR LOWER(TRIM(COALESCE(utm_medium,''))) = %s"
				. " OR LOWER(TRIM(COALESCE(utm_campaign,''))) = %s"
				. " OR LOWER(TRIM(COALESCE(utm_term,''))) = %s"
				. " OR LOWER(TRIM(COALESCE(utm_content,''))) = %s )";
			$chip_lower = strtolower( $wi_chip );
			for ( $wi_i = 0; $wi_i < 5; $wi_i++ ) {
				$params[] = $chip_lower;
			}
		}

		return array(
			'sql'    => 'WHERE ' . implode( ' AND ', $where ),
			'params' => $params,
		);
	}
}

if ( ! function_exists( 'wi_console_leads_order' ) ) {
	/**
	 * ORDER BY clause plus its prepared values.
	 *
	 * @param object $webinar_data Campaign.
	 * @param array  $args         Normalised arguments.
	 * @return array { sql: string, params: array }
	 */
	function wi_console_leads_order( $webinar_data, $args ) {
		global $wpdb;

		$dir    = ( 'asc' === $args['dir'] ) ? 'ASC' : 'DESC';
		$params = array();

		switch ( $args['sort'] ) {
			case 'name':
				$expr = "LOWER(TRIM(COALESCE(name,'')))";
				break;

			case 'event':
				// 2 = attended live, 1 = awaiting first playback (instant), 0 = not there.
				$expr = "( CASE WHEN " . wi_console_leads_attended_sql() . " THEN 2"
					. " WHEN ( LOWER(TRIM(COALESCE(trk8,''))) = 'yes' AND LOWER(TRIM(COALESCE(lead_status,''))) IN ('','no') ) THEN 1"
					. ' ELSE 0 END )';
				break;

			case 'paid':
				$expr = "( CASE WHEN trk2 = 'Yes' THEN 1 ELSE 0 END )";
				break;

			case 'email':
				// 2 = bounced, 1 = retry pending, 0 = OK. Same order the column shows.
				$expr = "( CASE WHEN email_bounced = 1 THEN 2 WHEN email_status = 'retry' THEN 1 ELSE 0 END )";
				break;

			case 'abo':
				// The subscription state is not a column: it lives in two options (one per
				// lead, one serialized list per campaign). Both are read inside SQL so the
				// order matches what the column prints.
				$expr     = "( CASE"
					. " WHEN COALESCE(email,'') <> '' AND EXISTS ( SELECT 1 FROM `{$wpdb->options}` wi_o1"
					. " WHERE wi_o1.option_name = CONCAT('lead_data_restricted_mails', email) ) THEN 2"
					. " WHEN COALESCE(email,'') <> '' AND EXISTS ( SELECT 1 FROM `{$wpdb->options}` wi_o2"
					. " WHERE wi_o2.option_name = %s AND LOCATE(email, wi_o2.option_value) > 0 ) THEN 1"
					. ' ELSE 0 END )';
				$params[] = 'webinar_data_restricted_mails' . (int) $webinar_data->id;
				break;

			case 'date':
			default:
				$expr = 'ID';
				break;
		}

		return array(
			'sql'    => 'ORDER BY ' . $expr . ' ' . $dir . ', ID ' . $dir,
			'params' => $params,
		);
	}
}

if ( ! function_exists( 'wi_console_leads_counts' ) ) {
	/**
	 * The numbers behind the three tiles, in one query.
	 *
	 * Q1 (Tobias 2026-11-07): bounced leads stay in the list but are NOT counted in the tiles,
	 * and the difference is named next to "total leads" as "(N bounced)". That needs both
	 * numbers from the same table in the same pass, otherwise the bracket can disagree with the
	 * number it explains (measured 2026-11-08: the tiles rendered EMPTY, because the variable
	 * that used to carry these numbers was dropped when the list moved to server-side rows).
	 *
	 * @param object $webinar_data Campaign.
	 * @return array{all:int,bounced:int,attended:int,purchased:int}
	 */
	function wi_console_leads_counts( $webinar_data ) {
		global $wpdb;

		$out = array(
			'all'       => 0,
			'bounced'   => 0,
			'attended'  => 0,
			'purchased' => 0,
		);
		if ( ! is_object( $webinar_data ) || empty( $webinar_data->id ) ) {
			return $out;
		}
		$table = wi_console_leads_table( $webinar_data );
		// The table name comes from $wpdb->prefix and the status fragment is the fixed list in
		// wi_console_leads_attended_sql(). Everything a visitor can influence is a %d placeholder.
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery
		$row   = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT
					SUM( CASE WHEN COALESCE( email_bounced, 0 ) = 0 THEN 1 ELSE 0 END ) AS all_count,
					SUM( CASE WHEN COALESCE( email_bounced, 0 ) = 1 THEN 1 ELSE 0 END ) AS bounced_count,
					SUM( CASE WHEN COALESCE( email_bounced, 0 ) = 0 AND " . wi_console_leads_attended_sql() . " THEN 1 ELSE 0 END ) AS attended_count,
					SUM( CASE WHEN COALESCE( email_bounced, 0 ) = 0 AND trk2 = 'Yes' THEN 1 ELSE 0 END ) AS purchased_count
				FROM `{$table}` WHERE app_id = %d",
				(int) $webinar_data->id
			),
			ARRAY_A
		);
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery
		if ( ! is_array( $row ) ) {
			return $out;
		}
		$out['all']       = (int) ( $row['all_count'] ?? 0 );
		$out['bounced']   = (int) ( $row['bounced_count'] ?? 0 );
		$out['attended']  = (int) ( $row['attended_count'] ?? 0 );
		$out['purchased'] = (int) ( $row['purchased_count'] ?? 0 );
		return $out;
	}
}

if ( ! function_exists( 'wi_console_leads_page' ) ) {
	/**
	 * One page of the list plus the number of rows the current filter has.
	 *
	 * @param object $webinar_data Campaign.
	 * @param array  $args         Normalised arguments.
	 * @return array { rows: array, total: int, offset: int, limit: int }
	 */
	function wi_console_leads_page( $webinar_data, $args ) {
		global $wpdb;

		$table = wi_console_leads_table( $webinar_data );
		$where = wi_console_leads_where( $webinar_data, $args );
		$order = wi_console_leads_order( $webinar_data, $args );

		$limit  = (int) $args['limit'];
		$offset = (int) $args['offset'];

		if ( ! empty( $args['all'] ) ) {
			// "Show all" is one click, not a browser job: it has to stay a bounded query.
			$limit  = (int) apply_filters( 'wi_console_leads_show_all_cap', 5000 );
			$offset = 0;
		}

		$sql = "SELECT * FROM `{$table}` {$where['sql']} {$order['sql']} LIMIT %d OFFSET %d";
		$params = array_merge( $where['params'], $order['params'], array( $limit, $offset ) );

		// Table name from $wpdb->prefix. The WHERE and ORDER fragments are built in
		// wi_console_leads_where() and wi_console_leads_order() from fixed column names and
		// directions; every visitor value travels as a placeholder in $params.
		// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, $params ), ARRAY_A );

		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `{$table}` {$where['sql']}", $where['params'] ) );
		// phpcs:enable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery

		return array(
			'rows'   => is_array( $rows ) ? $rows : array(),
			'total'  => $total,
			'offset' => $offset,
			'limit'  => $limit,
		);
	}
}

if ( ! function_exists( 'wi_console_leads_utm_counts' ) ) {
	/**
	 * Distinct UTM values of this campaign with the number of leads behind each.
	 *
	 * The chips are the same list as before (one value, no duplicates over the five
	 * UTM columns), now counted in SQL instead of by walking every lead in PHP.
	 *
	 * @param object $webinar_data Campaign.
	 * @param int    $cap          Upper bound on the number of chips.
	 * @return array List of array( 'value' => string, 'count' => int ), most used first.
	 */
	function wi_console_leads_utm_counts( $webinar_data, $cap = 300 ) {
		global $wpdb;

		$table  = wi_console_leads_table( $webinar_data );
		$app_id = (int) $webinar_data->id;
		$values = array();

		foreach ( array( 'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content' ) as $wi_col ) {
			// $wi_col is one of the five names in this loop, $table is the prefix table: both are
			// identifiers, and the campaign id is the only value, passed as %d.
			// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT TRIM(`{$wi_col}`) AS v, COUNT(*) AS c FROM `{$table}` WHERE app_id = %d AND TRIM(COALESCE(`{$wi_col}`,'')) <> '' GROUP BY TRIM(`{$wi_col}`)",
					$app_id
				),
				ARRAY_A
			);
			// phpcs:enable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
			if ( ! is_array( $rows ) ) {
				continue;
			}
			foreach ( $rows as $wi_row ) {
				$wi_value = isset( $wi_row['v'] ) ? (string) $wi_row['v'] : '';
				if ( '' === $wi_value ) {
					continue;
				}
				$wi_key = strtolower( $wi_value );
				if ( isset( $values[ $wi_key ] ) ) {
					continue; // Same value in two UTM columns: one chip, as before.
				}
				$values[ $wi_key ] = array(
					'value' => $wi_value,
					'count' => (int) $wi_row['c'],
				);
			}
		}

		$values = array_values( $values );
		usort(
			$values,
			function ( $a, $b ) {
				if ( $a['count'] === $b['count'] ) {
					return strcasecmp( $a['value'], $b['value'] );
				}
				return ( $b['count'] <=> $a['count'] );
			}
		);

		if ( $cap > 0 && count( $values ) > $cap ) {
			$values = array_slice( $values, 0, $cap );
		}

		return $values;
	}
}

if ( ! function_exists( 'wi_console_leads_meta_map' ) ) {
	/**
	 * The 'wiRegForm' meta of a whole page in ONE query.
	 *
	 * The row used to ask the database once per lead. Ten rows are ten queries; the
	 * "show all" click would be thousands.
	 *
	 * @param array  $lead_ids     Lead IDs on this page.
	 * @param object $webinar_data Campaign.
	 * @return array lead_id => meta_value (newest row per lead).
	 */
	function wi_console_leads_meta_map( $lead_ids, $webinar_data ) {
		global $wpdb;

		$lead_ids = array_values( array_filter( array_map( 'intval', (array) $lead_ids ) ) );
		if ( empty( $lead_ids ) ) {
			return array();
		}

		$meta_table = wi_console_leads_meta_table( $webinar_data );
		$placeholders = implode( ',', array_fill( 0, count( $lead_ids ), '%d' ) );
		$params       = array_merge( array( 'wiRegForm' ), $lead_ids );

		// Meta table from the campaign plus a %d list of the same length as $lead_ids.
		// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT lead_id, meta_value FROM `{$meta_table}` WHERE meta_key = %s AND lead_id IN ({$placeholders}) ORDER BY meta_id DESC",
				$params
			),
			ARRAY_A
		);
		// phpcs:enable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery

		$map = array();
		if ( is_array( $rows ) ) {
			foreach ( $rows as $wi_row ) {
				$wi_id = (int) $wi_row['lead_id'];
				if ( ! isset( $map[ $wi_id ] ) ) {
					$map[ $wi_id ] = $wi_row;
				}
			}
		}

		return $map;
	}
}

if ( ! function_exists( 'wi_console_leads_status_context' ) ) {
	/**
	 * Subscription state of a whole page, read once.
	 *
	 * @param object $webinar_data Campaign.
	 * @param array  $rows         Leads on this page.
	 * @return array { all: array(email=>true), next: array(email=>true) }
	 */
	function wi_console_leads_status_context( $webinar_data, $rows ) {
		global $wpdb;

		$emails = array();
		if ( is_array( $rows ) ) {
			foreach ( $rows as $wi_row ) {
				$wi_email = isset( $wi_row['email'] ) ? trim( (string) $wi_row['email'] ) : '';
				if ( '' !== $wi_email ) {
					$emails[ $wi_email ] = true;
				}
			}
		}

		$context = array(
			'all'  => array(),
			'next' => array(),
		);

		if ( empty( $emails ) ) {
			return $context;
		}

		$option_names = array();
		foreach ( array_keys( $emails ) as $wi_email ) {
			$option_names[] = 'lead_data_restricted_mails' . $wi_email;
		}

		$placeholders = implode( ',', array_fill( 0, count( $option_names ), '%s' ) );
		// $wpdb->options is WordPress core's own table, and the IN list is a %s list of the same
		// length as $option_names.
		// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		$found = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT option_name FROM `{$wpdb->options}` WHERE option_name IN ({$placeholders})",
				$option_names
			)
		);
		// phpcs:enable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		if ( is_array( $found ) ) {
			foreach ( $found as $wi_option_name ) {
				$wi_email = substr( (string) $wi_option_name, strlen( 'lead_data_restricted_mails' ) );
				if ( '' !== $wi_email ) {
					$context['all'][ $wi_email ] = true;
				}
			}
		}

		// The campaign-level list is ONE option holding every email that unsubscribed
		// from the next mails. Reading it once is what the row already did per lead.
		$restricted_next = get_option( 'webinar_data_restricted_mails' . (int) $webinar_data->id, array() );
		if ( is_array( $restricted_next ) ) {
			foreach ( $restricted_next as $wi_email ) {
				$wi_email = trim( (string) $wi_email );
				if ( '' !== $wi_email ) {
					$context['next'][ $wi_email ] = true;
				}
			}
		}

		return $context;
	}
}

if ( ! function_exists( 'wi_console_lead_status_label' ) ) {
	/**
	 * Subscription state of one lead as the column prints it.
	 *
	 * @param array  $lead    Lead row.
	 * @param object $webinar_data Campaign.
	 * @param array  $context Optional pre-read state (wi_console_leads_status_context).
	 * @return string Already translated.
	 */
	function wi_console_lead_status_label( $lead, $webinar_data, $context = null ) {
		$email = isset( $lead['email'] ) ? trim( (string) $lead['email'] ) : '';

		if ( is_array( $context ) ) {
			if ( '' !== $email && isset( $context['all'][ $email ] ) ) {
				return esc_html__( 'Unsubscribed to all', 'webinar-ignition' );
			}
			if ( '' !== $email && isset( $context['next'][ $email ] ) ) {
				return esc_html__( 'Unsubscribed to next', 'webinar-ignition' );
			}
			return esc_html__( 'subscribed', 'webinar-ignition' );
		}

		// No pre-read state: the single-lead path (same two reads as before).
		if ( '' !== $email && get_option( 'lead_data_restricted_mails' . $email, false ) ) {
			return esc_html__( 'Unsubscribed to all', 'webinar-ignition' );
		}
		$restricted = get_option( 'webinar_data_restricted_mails' . (int) $webinar_data->id, array() );
		if ( is_array( $restricted ) && in_array( $email, $restricted ) ) {
			return esc_html__( 'Unsubscribed to next', 'webinar-ignition' );
		}

		return esc_html__( 'subscribed', 'webinar-ignition' );
	}
}

if ( ! function_exists( 'wi_console_lead_row_html' ) ) {
	/**
	 * One <tr> of the registrant list.
	 *
	 * @param array       $lead         Lead row (ARRAY_A).
	 * @param object      $webinar_data Campaign.
	 * @param array|null  $meta_row     Pre-read 'wiRegForm' meta row, null = read it.
	 * @param array|null  $status_ctx   Pre-read subscription state, null = read it.
	 * @return string
	 */
	function wi_console_lead_row_html( $lead, $webinar_data, $meta_row = null, $status_ctx = null ) {
		if ( ! is_array( $lead ) ) {
			return '';
		}

		$is_auto   = function_exists( 'webinarignition_is_auto' ) && webinarignition_is_auto( $webinar_data );
		$lead_type = $is_auto ? 'evergreen' : 'live';

		$lead_status = wi_console_lead_status_label( $lead, $webinar_data, $status_ctx );

		// UTM values of this registrant: the visible line under the name.
		$wi_utm_labels = array(
			'utm_source'   => __( 'source', 'webinar-ignition' ),
			'utm_medium'   => /* translators: UTM tracking label (utm_medium): the marketing medium of the link, e.g. email or social. Not a size. */ __( 'medium', 'webinar-ignition' ),
			'utm_campaign' => __( 'campaign', 'webinar-ignition' ),
			'utm_term'     => /* translators: UTM tracking label (utm_term): the keyword of the campaign. Not terminology. */ __( 'term', 'webinar-ignition' ),
			'utm_content'  => __( 'content', 'webinar-ignition' ),
		);
		$wi_utm_display = array();
		foreach ( $wi_utm_labels as $wi_utm_key => $wi_utm_label ) {
			$wi_utm_raw = isset( $lead[ $wi_utm_key ] ) ? (string) $lead[ $wi_utm_key ] : '';
			if ( '' === trim( $wi_utm_raw ) ) {
				continue;
			}
			$wi_utm_display[] = $wi_utm_label . ':' . trim( $wi_utm_raw );
		}

		// Status flags for the row (also what the old client-side filter read).
		$wi_cl_ls      = isset( $lead['lead_status'] ) ? trim( (string) $lead['lead_status'] ) : '';
		$wi_cl_inst    = isset( $lead['trk8'] ) ? strtolower( trim( (string) $lead['trk8'] ) ) : '';
		$wi_cl_pending = ( $is_auto && 'yes' === $wi_cl_inst && ( '' === $wi_cl_ls || 'no' === strtolower( $wi_cl_ls ) ) );
		$wi_cl_att_yes = in_array( strtolower( $wi_cl_ls ), array( 'attending', 'attended', 'complete' ), true );
		$wi_cl_att     = $wi_cl_pending ? 'await' : ( $wi_cl_att_yes ? 'yes' : 'no' );
		$wi_cl_paid    = ( isset( $lead['trk2'] ) && 'Yes' === trim( (string) $lead['trk2'] ) ) ? 'yes' : 'no';
		$wi_cl_bounced = ( ! empty( $lead['email_bounced'] ) && 1 === (int) $lead['email_bounced'] ) ? '1' : '0';

		$wi_lead_id = isset( $lead['ID'] ) ? (int) $lead['ID'] : 0;

		ob_start();
		?>
								<tr id="table_lead_<?php echo esc_attr( $wi_lead_id ); ?>" class="leadTableBlock"
									data-wi-event="<?php echo esc_attr( $wi_cl_att ); ?>"
									data-wi-paid="<?php echo esc_attr( $wi_cl_paid ); ?>"
									data-wi-bounced="<?php echo esc_attr( $wi_cl_bounced ); ?>">
									<td style="padding: 15px; width: 350px;">
										<span class="leadName">
											<span class="wi-lead-ico"><?php echo wi_fa3_icon( 'user' ); ?></span>
											<span class="wi-lead-name">
											<span class="fbLead"
												style="display: 
												<?php
												if ( isset( $lead['trk1'] ) && 'FB' === $lead['trk1'] ) {
													echo 'inline';
												} else {
													echo 'none';
												}
												?>
													;"><?php echo wi_fa3_icon( 'facebook-sign' ); ?></span> <?php echo esc_html( isset( $lead['name'] ) ? $lead['name'] : '' ); ?></span>
										</span>
										<span class="leadInfoSub wi-lead-line">
											<span class="wi-lead-ico"><?php echo wi_fa3_icon( 'calendar' ); ?></span>
											<span class="wi-lead-date"><?php
											// E4a (Tobias 2026-11-07): the registration date follows the campaign's
											// own date format, not a fixed "November 4, 2026". A stored value that
											// cannot be read stays exactly as it was saved.
											$wi_created_raw = isset( $lead['created'] ) ? trim( (string) $lead['created'] ) : '';
											$wi_created_out = $wi_created_raw;
											if ( '' !== $wi_created_raw ) {
												$wi_created_ts = strtotime( $wi_created_raw );
												if ( false !== $wi_created_ts ) {
													$wi_created_fmt = ! empty( $webinar_data->date_format )
														? (string) $webinar_data->date_format
														: (string) get_option( 'date_format' );
													if ( '' !== $wi_created_fmt ) {
														$wi_created_out = date_i18n( $wi_created_fmt, $wi_created_ts );
													}
												}
											}
											echo esc_html( $wi_created_out );
											?>
											</span>
										</span>
										<?php // E4a/E6 (Tobias 2026-11-07 und 08): die E-Mail steht in ihrer eigenen Zeile. ?>
										<span class="leadInfoSub wi-lead-line wi-lead-email-line">
											<span class="wi-lead-ico"><?php echo wi_fa3_icon( 'envelope-alt' ); ?></span>
											<b><?php echo esc_html( isset( $lead['email'] ) ? $lead['email'] : '' ); ?></b>
										</span>
										<?php
										// E4a (Tobias 2026-11-07): no empty line for a phone that was never
										// given. The icon and the words "No Phone" only cost height.
										$wi_phone = isset( $lead['phone'] ) ? trim( (string) $lead['phone'] ) : '';
										if ( 'undefined' !== $wi_phone && '' !== $wi_phone ) :
											?>
										<span class="leadInfoSub wi-lead-line" style="margin-top: 5px;">
											<span class="wi-lead-ico"><?php echo wi_fa3_icon( 'mobile-phone' ); ?></span>
											<?php echo esc_html( $wi_phone ); ?>
										</span>
										<?php endif; ?>
										<?php if ( ! empty( $wi_utm_display ) ) : ?>
										<span class="leadInfoSub wi-lead-line wi-lead-utm-line" style="margin-top: 5px;">
											<span class="wi-lead-ico"><?php echo wi_fa3_icon( 'tags' ); ?></span>
											<?php echo esc_html( implode( ' · ', $wi_utm_display ) ); ?>
										</span>
										<?php endif; ?>
										<?php if ( $is_auto ) { ?>
											<span class="leadInfoSub wi-lead-line" style="margin-top: 5px;">
												<span class="wi-lead-ico"><?php echo wi_fa3_icon( 'time' ); ?></span>
												<span><?php echo esc_html( isset( $lead['date_picked_and_live'] ) ? $lead['date_picked_and_live'] : '' ); ?>
												<b>
												<?php echo esc_html( isset( $lead['lead_timezone'] ) ? $lead['lead_timezone'] : '' ); ?>
												</b></span>
											</span>
										<?php } else { ?>
											<?php
											// Live: lead_timezone ist die GEWÄHLTE Teilnehmerzone (die Anmeldung
											// schreibt sie dorthin, inc/callback.php), lead_browser_and_os die
											// ERKANNTE Browserzone. Beide werden gezeigt, nichts wird ausgeblendet
											// und nichts gegen die Kampagnenzone verglichen: die Ereignis-Zeitzone
											// steht einmal über der Tabelle.
											$wi_lead_chosen_tz   = function_exists( 'wi_lead_participant_tz_iana_from_field' )
												? wi_lead_participant_tz_iana_from_field( isset( $lead['lead_timezone'] ) ? $lead['lead_timezone'] : '' )
												: '';
											$wi_lead_detected_tz = function_exists( 'wi_lead_participant_tz_iana_from_field' )
												? wi_lead_participant_tz_iana_from_field( isset( $lead['lead_browser_and_os'] ) ? $lead['lead_browser_and_os'] : '' )
												: '';
											// Die erkannte Zone zusätzlich nur, wenn der Host daraus etwas ablesen
											// kann: keine Wahl gespeichert, oder die Uhrzeit weicht ab. Verglichen
											// wird am Ereignis-Moment, nicht "jetzt", sonst erscheint eine Zone
											// über eine DST-Grenze hinweg als gleich (Prüfer-Fund 6).
											$wi_lead_tz_show_detected = ( '' !== $wi_lead_detected_tz );
											if ( $wi_lead_tz_show_detected && '' !== $wi_lead_chosen_tz ) {
												if ( class_exists( 'WiEventSchedule' ) ) {
													$wi_lead_tz_event_ts      = WiEventSchedule::participant_event_ts( $webinar_data );
													$wi_lead_tz_show_detected = WiEventSchedule::tz_offsets_differ( $wi_lead_detected_tz, $wi_lead_chosen_tz, $wi_lead_tz_event_ts );
												} else {
													$wi_lead_tz_show_detected = ( $wi_lead_detected_tz !== $wi_lead_chosen_tz );
												}
											}
											$wi_lead_tz_shown = ( '' !== $wi_lead_chosen_tz ) ? $wi_lead_chosen_tz : $wi_lead_detected_tz;
											// Label nur, wenn die Helferfunktion geladen ist (sie kann in
											// einem Teil-Build fehlen); sonst steht die IANA-Zone da.
											$wi_lead_tz_shown_label = function_exists( 'wi_participant_timezone_display_label' )
												? wi_participant_timezone_display_label( $wi_lead_tz_shown )
												: $wi_lead_tz_shown;
											$wi_lead_detected_tz_label = function_exists( 'wi_participant_timezone_display_label' )
												? wi_participant_timezone_display_label( $wi_lead_detected_tz )
												: $wi_lead_detected_tz;
											?>
											<span class="leadInfoSub wi-lead-line wi-lead-participant-tz"
												style="margin-top: 5px; display:<?php echo esc_attr( '' !== $wi_lead_tz_shown ? 'flex' : 'none' ); ?>;">
												<span class="wi-lead-ico"><?php echo wi_fa3_icon( 'time' ); ?></span>
												<span class="wi-lead-tz-text">
												<span class="wi-lead-tz-label"><b><?php echo esc_html( $wi_lead_tz_shown_label ); ?></b></span>
												<?php // Kein Leerzeichen vor der Klammer: das Label endet mit ")". ?>
												<span class="wi-lead-tz-detected" style="<?php echo esc_attr( $wi_lead_tz_show_detected ? '' : 'display:none;' ); ?>"><?php
													if ( $wi_lead_tz_show_detected ) {
														if ( '' === $wi_lead_chosen_tz ) {
															esc_html_e( '(detected)', 'webinar-ignition' );
														} else {
															/* translators: %s: timezone label detected from the participant's browser. */
															echo esc_html( sprintf( __( '(detected: %s)', 'webinar-ignition' ), $wi_lead_detected_tz_label ) );
														}
													}
												?></span>
												</span>
											</span>
										<?php } ?>
										<?php
										if ( null === $meta_row ) {
											$lead_meta = WebinarignitionLeadsManager::webinarignition_get_lead_meta( $wi_lead_id, 'wiRegForm', $lead_type );
										} else {
											$lead_meta = $meta_row;
										}

										if ( ! empty( $lead_meta['meta_value'] ) ) {
											$lead_meta_data = maybe_unserialize( $lead_meta['meta_value'] );
											$lead_meta_data = WebinarignitionLeadsManager::webinarignition_fix_opt_name( $lead_meta_data );

											if ( is_array( $lead_meta_data ) ) {
												// Fields to exclude
												$exclude_fields = array_fill_keys( function_exists( 'wi_lead_meta_hidden_keys' ) ? wi_lead_meta_hidden_keys() : array(
													'firstName', 'webinar_type', 'phone', 'id', 'source', 'gdpr_data', 'ip', 'hash_ID',
													'wi_lead_device_tz', 'wi_webinar_id', 'wi_webinar_type', 'wi_webinar_ty_url',
													'wi_webinar_join_url', 'wi_webinar_redirect_target', 'wi_webinar_slot_unix',
													'full_name', 'optEmail', 'optName', 'optGDPR_PP', 'action',
												), '' );
												// In der Karte sind Name, E-Mail und die Datenschutz-Zustimmung schon
												// oben zu sehen; im CSV behalten sie ihre eigene Spalte.
												foreach ( array( 'full_name', 'optEmail', 'optName', 'optGDPR_PP' ) as $wi_card_hidden ) {
													$exclude_fields[ $wi_card_hidden ] = '';
												}

												// Remove excluded fields from the lead meta data
												$filtered_lead_meta_data = array_diff_key( $lead_meta_data, $exclude_fields );

												if ( isset( $lead_meta_data['optName'] ) || isset( $lead_meta_data['optEmail'] ) ) {
													foreach ( $filtered_lead_meta_data as $field_name => $field ) {
														// Anzeigename in der Webinarsprache, nicht das gespeicherte Label:
														// das kann eine Browser-Uebersetzung dauerhaft verbogen haben
														// (Tobias 2026-10-30). Unbekannte Schluessel fallen auf das
														// gespeicherte Label zurueck.
														$wi_stored_label = isset( $field['label'] ) ? (string) $field['label'] : '';
														$field_label     = function_exists( 'wi_lead_field_label' )
															? wi_lead_field_label( $field_name, $webinar_data, $wi_stored_label )
															: ( '' !== $wi_stored_label ? $wi_stored_label : (string) $field_name );
														$field_value = isset( $field['value'] ) ? $field['value'] : '';
														if ( is_array( $field_value ) || is_object( $field_value ) ) {
															continue;
														}
														?>
														<span class="leadInfoSub">
															<?php echo esc_html( $field_label ); ?>:
															<b><?php echo esc_html( (string) $field_value ); ?></b>
														</span>

														<?php
													}
												} else { // compatibility with old lead data
													foreach ( $filtered_lead_meta_data as $field_label => $field_value ) {
														if ( is_array( $field_value ) && array_key_exists( 'value', $field_value ) ) {
															$wi_stored_label = ! empty( $field_value['label'] ) ? (string) $field_value['label'] : '';
															$field_label     = function_exists( 'wi_lead_field_label' )
																? wi_lead_field_label( $field_label, $webinar_data, $wi_stored_label )
																: ( '' !== $wi_stored_label ? $wi_stored_label : (string) $field_label );
															$field_value = $field_value['value'];
														}
														if ( is_array( $field_value ) || is_object( $field_value ) ) {
															continue;
														}
														?>
														<span class="leadInfoSub">
															<?php echo esc_html( (string) $field_label ); ?>:
															<b><?php echo esc_html( (string) $field_value ); ?></b>

														</span>
														<?php
													}
												}//end if
											}//end if
										}//end if
										?>
									</td>
									<td><span class="radius checkEvent 
									<?php
									if ( $wi_cl_pending ) {
										echo 'secondary';
									} elseif ( ! $wi_cl_att_yes ) {
										echo 'secondary';
									} else {
										echo 'success';
									}
									?>
										label">
										<?php
										if ( $wi_cl_pending ) {
											esc_html_e( 'Awaiting playback', 'webinar-ignition' );
										} elseif ( ! $wi_cl_att_yes ) {
											esc_html_e( 'No', 'webinar-ignition' );
										} else {
											esc_html_e( 'Yes', 'webinar-ignition' );
										}
										?>
											</span></td>
									<td><span class="radius checkOrder 
									<?php
									if ( empty( $lead['trk2'] ) ) {
										echo 'secondary';
									} else {
										echo 'success';
									}
									?>
										label">
										<?php
										$wi_paid_raw = isset( $lead['trk2'] ) ? trim( (string) $lead['trk2'] ) : '';
										if ( '' === $wi_paid_raw ) {
											esc_html_e( 'No', 'webinar-ignition' );
										} elseif ( 0 === strcasecmp( $wi_paid_raw, 'yes' ) ) {
											esc_html_e( 'Yes', 'webinar-ignition' );
										} elseif ( 0 === strcasecmp( $wi_paid_raw, 'no' ) ) {
											esc_html_e( 'No', 'webinar-ignition' );
										} else {
											echo esc_html( $wi_paid_raw );
										}
										?>
									</span></td>
							<td class="wi-lead-email-bounced" style="text-align:center;font-size:12px;">
								<?php
								if ( ! empty( $lead['email_bounced'] ) && (int) $lead['email_bounced'] === 1 ) {
									$wi_bk = isset( $lead['email_bounce_kind'] ) ? sanitize_key( (string) $lead['email_bounce_kind'] ) : '';
									echo '<span style="color:#b32d2e;font-weight:600;">' . esc_html__( 'Bounced', 'webinar-ignition' ) . '</span>';
									if ( $wi_bk ) {
										echo '<br><span style="color:#666;">' . esc_html( $wi_bk ) . '</span>';
									}
								} elseif ( ! empty( $lead['email_status'] ) && 'retry' === $lead['email_status'] ) {
									echo '<span style="color:#856404;">' . esc_html__( 'Retry pending', 'webinar-ignition' ) . '</span>';
								} else {
									echo '<span style="color:#2e7d32;">' . esc_html__( 'OK', 'webinar-ignition' ) . '</span>';
								}
								?>
							</td>

									<td>
										<center><?php echo wi_fa3_icon( 'remove', array( 'class' => 'delete_lead', 'attrs' => array( 'lead_id' => (string) $wi_lead_id ) ) ); ?>
										</center>
									</td>
									<td>
										<center><?php echo esc_html( $lead_status ); ?>
										</center>
									</td>
								</tr>
		<?php
		return (string) ob_get_clean();
	}
}

if ( ! function_exists( 'wi_console_leads_rows_html' ) ) {
	/**
	 * Rows of a page, with meta and subscription state read once for all of them.
	 *
	 * @param array  $rows         Lead rows.
	 * @param object $webinar_data Campaign.
	 * @return string
	 */
	function wi_console_leads_rows_html( $rows, $webinar_data ) {
		if ( ! is_array( $rows ) || empty( $rows ) ) {
			return '';
		}

		$ids      = array();
		foreach ( $rows as $wi_row ) {
			$ids[] = isset( $wi_row['ID'] ) ? (int) $wi_row['ID'] : 0;
		}
		$meta_map   = wi_console_leads_meta_map( $ids, $webinar_data );
		$status_ctx = wi_console_leads_status_context( $webinar_data, $rows );

		$html = '';
		foreach ( $rows as $wi_row ) {
			$wi_id   = isset( $wi_row['ID'] ) ? (int) $wi_row['ID'] : 0;
			$meta    = isset( $meta_map[ $wi_id ] ) ? $meta_map[ $wi_id ] : null;
			$html   .= wi_console_lead_row_html( $wi_row, $webinar_data, $meta, $status_ctx );
		}

		return $html;
	}
}
