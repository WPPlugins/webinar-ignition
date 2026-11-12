<?php
/**
 * One-time backfill: rebuild the per-day "live" funnel rows from the leads themselves.
 *
 * Measured 2026-11-04 on a real campaign ({prefix}wi_funnel_daily): joined 103, watch_ok 47,
 * registered 18, live 0, while the console listed 54 attendees. Cause: before 4.26.21 the
 * "live" step was written only by the host preview (inc/wi-funnel-events.php); real attendance
 * reached the daily table only from the later entry path (inc/callback.php, via
 * wi_funnel_bump_live_for_lead()). Everything before that day is missing, not wrong.
 *
 * The backfill reads the leads of each campaign and sets each day's "live" row to the number of
 * distinct leads that attended that day. It only ever raises a count: never adds, never deletes,
 * never shrinks an existing row. A day without a row gets one.
 *
 * The day comes from the lead meta `wi_attended_last` (written by wi_record_attended_fp_meta()
 * in inc/callback.php as a site-local 'Y-m-d H:i:s'). A lead without that value is NOT guessed
 * and NOT dated by `created`; it is counted and reported as "without date".
 *
 * Run it once through admin_init (manage_options) or by hand:
 *   wp eval 'print_r( wi_funnel_backfill_live_days( 0, true ) );'   // dry run, writes nothing
 *   wp eval 'print_r( wi_funnel_backfill_live_days( 0, false ) );'  // real run
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'wi_funnel_backfill_campaign_ids' ) ) {
	/**
	 * Campaign IDs to process: one campaign, or all of them in ID order.
	 *
	 * @param int $webinar_id 0 = all campaigns.
	 * @return int[]
	 */
	function wi_funnel_backfill_campaign_ids( $webinar_id = 0 ) {
		global $wpdb;

		$webinar_id = absint( $webinar_id );
		if ( $webinar_id > 0 ) {
			return array( $webinar_id );
		}

		$table = $wpdb->prefix . 'webinarignition';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$ids = $wpdb->get_col( "SELECT ID FROM `{$table}` ORDER BY ID ASC" );

		return array_values( array_unique( array_map( 'absint', (array) $ids ) ) );
	}
}

if ( ! function_exists( 'wi_funnel_backfill_campaign_tables' ) ) {
	/**
	 * Lead + meta table and lead kind of one campaign.
	 *
	 * The campaign itself decides live vs evergreen (webinarignition_is_auto()), exactly like the
	 * console list does through wi_console_leads_table().
	 *
	 * @param int $webinar_id Campaign ID.
	 * @return array{type:string,leads:string,meta:string}|array{}
	 */
	function wi_funnel_backfill_campaign_tables( $webinar_id ) {
		global $wpdb;

		$webinar_id   = absint( $webinar_id );
		$webinar_data = false;

		if ( $webinar_id > 0 && class_exists( 'WebinarignitionManager' ) ) {
			$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $webinar_id );
		}
		if ( ! is_object( $webinar_data ) ) {
			return array();
		}

		if ( function_exists( 'wi_console_leads_table' ) && function_exists( 'wi_console_leads_meta_table' ) ) {
			$leads = (string) wi_console_leads_table( $webinar_data );
			$meta  = (string) wi_console_leads_meta_table( $webinar_data );
		} else {
			$is_auto = function_exists( 'webinarignition_is_auto' ) && webinarignition_is_auto( $webinar_data );
			$leads   = $wpdb->prefix . ( $is_auto ? 'webinarignition_leads_evergreen' : 'webinarignition_leads' );
			$meta    = $wpdb->prefix . ( $is_auto ? 'webinarignition_lead_evergreenmeta' : 'webinarignition_leadmeta' );
		}

		$is_auto = function_exists( 'webinarignition_is_auto' ) && webinarignition_is_auto( $webinar_data );

		return array(
			'type'  => $is_auto ? 'evergreen' : 'live',
			'leads' => $leads,
			'meta'  => $meta,
		);
	}
}

if ( ! function_exists( 'wi_funnel_backfill_live_days' ) ) {
	/**
	 * Raise every day's "live" row to the number of distinct leads that attended that day.
	 *
	 * @param int  $webinar_id 0 = all campaigns, otherwise exactly that campaign.
	 * @param bool $dry_run    true = report only, write nothing.
	 * @return array{dry_run:bool,rows:array<int,array<string,mixed>>,undated:array<int,array<string,mixed>>,skipped:int[],errors:string[],summary:array<string,int>}
	 */
	function wi_funnel_backfill_live_days( $webinar_id = 0, $dry_run = false ) {
		global $wpdb;

		$webinar_id = absint( $webinar_id );
		$dry_run    = (bool) $dry_run;

		$out = array(
			'dry_run' => $dry_run,
			'rows'    => array(),
			'undated' => array(),
			'skipped' => array(),
			'errors'  => array(),
			'summary' => array(
				'campaigns'     => 0,
				'skipped'       => 0,
				'leads'         => 0,
				'undated_leads' => 0,
				'inserted'      => 0,
				'raised'        => 0,
				'unchanged'     => 0,
			),
		);

		if ( ! function_exists( 'wi_funnel_daily_table' ) ) {
			$out['errors'][] = 'wi_funnel_daily_table() is not available.';
			return $out;
		}

		$daily    = (string) wi_funnel_daily_table();
		$has_admin = function_exists( 'wi_funnel_daily_has_admin_test_col' ) && wi_funnel_daily_has_admin_test_col();
		$has_utm   = function_exists( 'wi_funnel_daily_has_utm_col' ) && wi_funnel_daily_has_utm_col();

		// The real bucket only: page_id 0, is_admin_test 0, no UTM split. That is the row the
		// dashboard's day series sums up.
		$where = "webinar_id = %d AND step = 'live' AND day = %s AND page_id = 0";
		if ( $has_admin ) {
			$where .= ' AND is_admin_test = 0';
		}
		if ( $has_utm ) {
			$where .= " AND utm_key = ''";
		}

		foreach ( wi_funnel_backfill_campaign_ids( $webinar_id ) as $cid ) {
			$tables = wi_funnel_backfill_campaign_tables( $cid );
			if ( empty( $tables ) ) {
				// A campaign row without its option has no leads to read and nothing to repair.
				// That is a normal skip, not a failure: it must not keep the one-time lock open.
				$out['summary']['skipped']++;
				$out['skipped'][] = $cid;
				continue;
			}
			$out['summary']['campaigns']++;

			// Candidates: attended leads of this campaign that are not bounced.
			$wpdb->last_error = '';
			// The table name comes from the campaign option ($wpdb->prefix), the campaign id is %s.
			// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$lead_ids = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT l.ID FROM `{$tables['leads']}` l
					 WHERE l.app_id = %s
					   AND COALESCE( l.email_bounced, 0 ) = 0
					   AND ( LOWER( TRIM( COALESCE( l.event, '' ) ) ) = 'yes'
					         OR LOWER( TRIM( COALESCE( l.lead_status, '' ) ) ) IN ( 'attending', 'attended', 'complete' ) )",
					(string) $cid
				)
			);
			// phpcs:enable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			if ( '' !== (string) $wpdb->last_error ) {
				$out['errors'][] = 'Campaign ' . $cid . ' (leads): ' . $wpdb->last_error;
			}
			$lead_ids = array_values( array_unique( array_map( 'absint', (array) $lead_ids ) ) );
			$lead_ids = array_values( array_filter( $lead_ids ) );
			if ( empty( $lead_ids ) ) {
				continue;
			}
			$out['summary']['leads'] += count( $lead_ids );

			// The latest `wi_attended_last` per lead, read in chunks (meta table has a lead_id key).
			$attended_at = array();
			foreach ( array_chunk( $lead_ids, 500 ) as $chunk ) {
				$in = implode( ',', array_map( 'absint', $chunk ) );
				$wpdb->last_error = '';
				// The meta table comes from the campaign option, and $in is a list of absint() lead
				// ids, so this runs without a prepare on purpose.
				// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$rows = $wpdb->get_results(
					"SELECT lead_id, meta_value FROM `{$tables['meta']}`
					 WHERE meta_key = 'wi_attended_last' AND lead_id IN ( {$in} )
					 ORDER BY meta_id DESC",
					ARRAY_A
				);
				// phpcs:enable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				if ( '' !== (string) $wpdb->last_error ) {
					$out['errors'][] = 'Campaign ' . $cid . ' (meta): ' . $wpdb->last_error;
				}
				foreach ( (array) $rows as $row ) {
					$lid = absint( isset( $row['lead_id'] ) ? $row['lead_id'] : 0 );
					// ORDER BY meta_id DESC: the first hit is the newest one.
					if ( $lid > 0 && ! isset( $attended_at[ $lid ] ) ) {
						$attended_at[ $lid ] = (string) ( isset( $row['meta_value'] ) ? $row['meta_value'] : '' );
					}
				}
			}

			$per_day = array();
			$undated = 0;
			foreach ( $lead_ids as $lid ) {
				$value = isset( $attended_at[ $lid ] ) ? trim( $attended_at[ $lid ] ) : '';
				if ( '' === $value || ! preg_match( '/^(\d{4}-\d{2}-\d{2})/', $value, $m ) ) {
					// No date is no guess: this lead is reported, never dated by `created`.
					$undated++;
					continue;
				}
				$day = $m[1];
				if ( ! isset( $per_day[ $day ] ) ) {
					$per_day[ $day ] = array();
				}
				$per_day[ $day ][ $lid ] = true;
			}

			if ( $undated > 0 ) {
				$out['summary']['undated_leads'] += $undated;
				$out['undated'][] = array(
					'webinar_id' => $cid,
					'leads'      => $undated,
				);
			}

			if ( empty( $per_day ) ) {
				continue;
			}
			ksort( $per_day );

			foreach ( $per_day as $day => $leads_of_day ) {
				$new = count( $leads_of_day );

				$wpdb->last_error = '';
				// $daily is the daily funnel table from $wpdb->prefix. $where is built just above from
				// fixed column names plus %d and %s placeholders, nothing from a request.
				// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$existing = $wpdb->get_var(
					$wpdb->prepare( "SELECT count FROM `{$daily}` WHERE {$where}", $cid, $day )
				);
				// phpcs:enable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				if ( '' !== (string) $wpdb->last_error ) {
					$out['errors'][] = 'Campaign ' . $cid . ', day ' . $day . ' (read): ' . $wpdb->last_error;
					continue;
				}

				if ( null === $existing ) {
					$old      = 0;
					$written  = false;
					if ( ! $dry_run ) {
						$cols   = 'webinar_id, page_id, step, day, count';
						$values = '%d, 0, %s, %s, %d';
						$args   = array( $cid, 'live', $day, $new );
						if ( $has_admin ) {
							$cols    .= ', is_admin_test';
							$values  .= ', 0';
						}
						if ( $has_utm ) {
							$cols   .= ', utm_key';
							$values .= ", ''";
						}
						// Atomic and raise-only: a concurrent bump can never be overwritten downwards.
						$wpdb->last_error = '';
						// $daily, $cols and $values are all fixed here: table from $wpdb->prefix, column
						// names and the placeholder list written out above. Only numbers are passed in.
						// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
						$written = false !== $wpdb->query(
							$wpdb->prepare(
								"INSERT INTO `{$daily}` ( {$cols} ) VALUES ( {$values} )
								 ON DUPLICATE KEY UPDATE count = GREATEST( count, %d )",
								array_merge( $args, array( $new ) )
							)
						);
						// phpcs:enable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
						if ( '' !== (string) $wpdb->last_error ) {
							$out['errors'][] = 'Campaign ' . $cid . ', day ' . $day . ' (insert): ' . $wpdb->last_error;
						}
					}
					$out['summary']['inserted']++;
					$out['rows'][] = array(
						'webinar_id' => $cid,
						'day'        => $day,
						'old'        => null,
						'new'        => $new,
						'action'     => 'insert',
						'written'    => $written,
					);
					continue;
				}

				$old = (int) $existing;
				if ( $new <= $old ) {
					$out['summary']['unchanged']++;
					$out['rows'][] = array(
						'webinar_id' => $cid,
						'day'        => $day,
						'old'        => $old,
						'new'        => $old,
						'action'     => 'keep',
						'written'    => false,
					);
					continue;
				}

				$written = false;
				if ( ! $dry_run ) {
					// GREATEST: only raises, never shrinks, even if a bump landed in between.
					$wpdb->last_error = '';
					// Same table and $where as the read above, both fixed; the new count is %d.
					// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					$written = false !== $wpdb->query(
						$wpdb->prepare(
							"UPDATE `{$daily}` SET count = GREATEST( count, %d ) WHERE {$where}",
							array_merge( array( $new ), array( $cid, $day ) )
						)
					);
					// phpcs:enable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					if ( '' !== (string) $wpdb->last_error ) {
						$out['errors'][] = 'Campaign ' . $cid . ', day ' . $day . ' (update): ' . $wpdb->last_error;
					}
				}
				$out['summary']['raised']++;
				$out['rows'][] = array(
					'webinar_id' => $cid,
					'day'        => $day,
					'old'        => $old,
					'new'        => $new,
					'action'     => 'raise',
					'written'    => $written,
				);
			}
		}

		// The dashboard caches its rows for five minutes.
		if ( ! $dry_run ) {
			delete_transient( 'wi_funnel_dash_v5' );
			delete_transient( 'wi_funnel_dash_v3' );
		}

		return $out;
	}
}

if ( ! function_exists( 'wi_funnel_backfill_live_days_auto_run' ) ) {
	/**
	 * One-time run on admin_init, for admins only, locked by an option once it finished clean.
	 *
	 * @return void
	 */
	function wi_funnel_backfill_live_days_auto_run() {
		if ( ! is_admin() || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		if ( get_option( 'wi_funnel_live_backfill_v1' ) ) {
			return;
		}
		// At most one attempt per hour: a failing run must not repeat on every admin page load.
		if ( get_transient( 'wi_funnel_live_backfill_try' ) ) {
			return;
		}
		set_transient( 'wi_funnel_live_backfill_try', 1, HOUR_IN_SECONDS );

		$result = wi_funnel_backfill_live_days( 0, false );
		if ( empty( $result['errors'] ) ) {
			update_option( 'wi_funnel_live_backfill_v1', time(), false );
			delete_transient( 'wi_funnel_live_backfill_try' );
		}
	}
}
add_action( 'admin_init', 'wi_funnel_backfill_live_days_auto_run', 27 );
