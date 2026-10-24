<?php
/**
 * WP-CLI: one-time repair for WI page roles (_wi_primary_surface) and a
 * default_registration_page that points at a thank-you page.
 *
 * The read-time guards in wi_get_default_registration_page_id_for_campaign() /
 * wi_admin_resolve_default_registration_page_id() (see inc/lp/wi-router.php,
 * inc/wi-admin-zero-tech.php) already skip a thank-you-role default at request
 * time, so the participant-facing bug is fixed without this command running.
 * This command cleans up the *stored* data itself, so a raw
 * $webinar_data->default_registration_page read (or a future page still
 * missing _wi_primary_surface) does not repeat the same confusion later.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	return;
}

/**
 * One-off cleanup: fill the missing _wi_primary_surface lock and repoint a
 * corrupted default_registration_page, using wi_page_role() as the single
 * source of truth (inc/wi-participant-urls.php).
 */
class WI_CLI_Role_Migration_Command {

	/**
	 * Classify every WI-linked page that has no explicit _wi_primary_surface yet,
	 * and repoint default_registration_page when it currently points at a
	 * thank-you page. Never guesses: a page wi_page_role() cannot classify is
	 * reported and left untouched.
	 *
	 * ## OPTIONS
	 *
	 * [--campaign=<id>]
	 * : Limit to one campaign. Default: every campaign with a webinarignition_campaign_<id> option.
	 *
	 * [--dry-run]
	 * : Report what would change without writing anything.
	 *
	 * [--backup-dir=<path>]
	 * : Where to store the pre-write campaign backups. Default: a wi-role-migration-backup
	 * directory next to the WordPress root, outside the document root. A campaign row carries
	 * csv_key, stripe_secret_key, twilio_token and more, so the backup must not be reachable
	 * over HTTP — and an .htaccess guard is no protection on nginx or IIS.
	 *
	 * ## EXAMPLES
	 *
	 *     wp wi role-migrate run --campaign=27 --dry-run
	 *     wp wi role-migrate run --campaign=27
	 *     wp wi role-migrate run --dry-run
	 *
	 * ## WAY BACK
	 *
	 * Every write run first stores each touched campaign option under
	 * <backup-dir>/<timestamp>/campaign-<id>.wi-backup (the path is printed when the run
	 * starts). If a backup cannot be written, that campaign is skipped and stays untouched.
	 * To undo one campaign:
	 *
	 *     wp wi role-migrate restore --campaign=22 \
	 *       --file=<backup-dir>/<timestamp>/campaign-22.wi-backup
	 *     wp cache flush
	 *
	 * The page roles this run writes (_wi_primary_surface) are not part of the campaign
	 * option, so they are stored next to it, one line per page, in
	 * campaign-<id>.wi-surface-backup. `restore` reads that sibling file and puts every lock
	 * back — including removing the ones on pages that had no lock before the run. Without
	 * it the way back would be half a way back: _wi_primary_surface is step 1 in
	 * wi_page_role(), so a wrong lock outranks both the campaign fields and the page content.
	 *
	 * What `restore` cannot give back: writing the campaign option makes WordPress run WI's
	 * own cleanup (wi_campaign_handle_option_updated_sanitize_dead_pages,
	 * inc/wi-page-mode-admin.php), which trims draft, trashed and duplicate page links again
	 * straight away. A draft page that stood in custom_registration_page before the run does
	 * not come back until it is published. `restore` therefore reads the option back after
	 * writing and names every field that cleanup changed, instead of reporting a clean
	 * success it cannot honour.
	 *
	 * Do not use `wp option update --format=json` for this: WP-CLI decodes JSON into an
	 * associative array, and a campaign option stored as an array makes every
	 * $webinar_data->field read return null.
	 *
	 * @param array $args       Positional args (unused).
	 * @param array $assoc_args Associative args.
	 */
	public function run( $args, $assoc_args ) {
		unset( $args );
		$dry           = ! empty( $assoc_args['dry-run'] );
		$only_campaign = isset( $assoc_args['campaign'] ) ? absint( $assoc_args['campaign'] ) : 0;

		if ( ! function_exists( 'wi_page_role' ) || ! function_exists( 'wi_get_default_registration_page_id_for_campaign' ) ) {
			\WP_CLI::error( 'wi_page_role() / wi_get_default_registration_page_id_for_campaign() not loaded — aborting, nothing was touched.' );
			return;
		}
		// Without the mixed check the custom_registration_page cleanup below would remove a reg+ty
		// page that the registration list still shows. Missing it must abort, not silently skip it.
		if ( ! function_exists( 'wi_page_content_is_mixed_reg_ty' ) ) {
			\WP_CLI::error( 'wi_page_content_is_mixed_reg_ty() not loaded — aborting, nothing was touched.' );
			return;
		}

		global $wpdb;
		if ( $only_campaign > 0 ) {
			$campaign_ids = array( $only_campaign );
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$names        = $wpdb->get_col( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE 'webinarignition\\_campaign\\_%'" );
			$campaign_ids = array();
			foreach ( (array) $names as $name ) {
				if ( preg_match( '/^webinarignition_campaign_(\d+)$/', (string) $name, $m ) ) {
					$campaign_ids[] = (int) $m[1];
				}
			}
		}

		if ( empty( $campaign_ids ) ) {
			\WP_CLI::success( 'No campaigns found.' );
			return;
		}

		$backup_dir = '';
		if ( ! $dry ) {
			// A campaign row carries csv_key, stripe_secret_key, twilio_token, fb_secret and the
			// 100ms management token. Anything under the document root is fetchable over HTTP, and
			// an .htaccess deny only works on Apache — so refuse instead of hoping. And without a
			// writable target there is no backup at all while the writes below still run: the exact
			// state in which there is no way back.
			$resolved = $this->resolve_backup_dir( $assoc_args );
			if ( '' !== $resolved['error'] || '' === $resolved['dir'] ) {
				\WP_CLI::error( sprintf( 'Cannot store backups: %s — aborting, nothing was touched. Pass --backup-dir=<writable path outside the web root>.', $resolved['error'] ) );
				return;
			}
			$backup_dir = $resolved['dir'];
			\WP_CLI::log( 'Backing up campaign state to: ' . $backup_dir );
			if ( '' !== $resolved['note'] ) {
				\WP_CLI::warning( $resolved['note'] );
			}
		}

		$unknown_report     = array();
		$backup_failed      = array();
		$surface_failed     = array();
		$empty_guard_report = array();
		$changed_surface    = 0;
		$changed_default    = 0;
		$changed_reg_list   = 0;
		$dropped_entries    = 0;

		foreach ( $campaign_ids as $cid ) {
			$option_key = 'webinarignition_campaign_' . $cid;
			$wd         = get_option( $option_key );
			if ( ! is_object( $wd ) ) {
				continue;
			}

			// Old state, saved before any write for this campaign. Serialized, not JSON: a campaign
			// holds associative arrays (ar_new_row_fields, live_ctas, custom_registration_page) and
			// nested objects, and a JSON round-trip silently turns those into the wrong type.
			$surface_file = '';
			if ( ! $dry ) {
				$backup_file = $backup_dir . 'campaign-' . $cid . '.wi-backup';
				$payload     = serialize( $wd ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
				$written = file_put_contents( $backup_file, $payload );
				if ( false === $written || strlen( $payload ) !== (int) $written ) {
					// No backup means no way back, so this campaign is left exactly as it is.
					$backup_message  = sprintf( 'campaign %d: backup to %s failed — campaign skipped, nothing written', $cid, $backup_file );
					$backup_failed[] = $backup_message;
					\WP_CLI::warning( $backup_message );
					continue;
				}
				// The campaign option is only half the state this run writes: the page locks below
				// live in post meta and would survive any option restore. Their old values go into a
				// sibling file, opened here so a campaign with no writable lock file is skipped for
				// the same reason a campaign with no writable backup is.
				$surface_file   = $this->surface_backup_path( $backup_file );
				$surface_header = sprintf(
					"# WebinarIgnition role migration — previous _wi_primary_surface per page, campaign %d.\n"
						. "# One line per page: <page id> TAB set|unset TAB <previous value, percent-encoded>.\n"
						. "# \"unset\" means the page carried no lock before the run, so restore removes it again.\n",
					$cid
				);
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
				$surface_written = file_put_contents( $surface_file, $surface_header );
				if ( false === $surface_written || strlen( $surface_header ) !== (int) $surface_written ) {
					$backup_message  = sprintf( 'campaign %d: page-lock backup to %s failed — campaign skipped, nothing written', $cid, $surface_file );
					$backup_failed[] = $backup_message;
					\WP_CLI::warning( $backup_message );
					continue;
				}
			}

			$pages = get_posts(
				array(
					'post_type'              => 'page',
					'post_status'            => array( 'publish', 'draft', 'pending', 'private', 'future' ),
					'posts_per_page'         => -1,
					'no_found_rows'          => true,
					'update_post_term_cache' => false,
					'meta_query'             => array(
						array(
							'key'   => 'webinarignitionx_webinar_id',
							'value' => $cid,
							'type'  => 'NUMERIC',
						),
					),
				)
			);

			foreach ( $pages as $page ) {
				if ( ! ( $page instanceof WP_Post ) ) {
					continue;
				}
				$pid           = (int) $page->ID;
				$existing_lock = sanitize_key( (string) get_post_meta( $pid, '_wi_primary_surface', true ) );
				if ( in_array( $existing_lock, array( 'reg', 'ty' ), true ) ) {
					continue; // Migration fills gaps — it never overrides an existing explicit lock.
				}
				$role = wi_page_role( $pid, true );
				if ( 'registration' === $role || 'thankyou' === $role ) {
					$surface = ( 'registration' === $role ) ? 'reg' : 'ty';
					\WP_CLI::log(
						sprintf(
							'[campaign %d] page %d (%s): -> %s%s',
							$cid,
							$pid,
							get_the_title( $pid ),
							$surface,
							$dry ? ' [dry-run]' : ''
						)
					);
					if ( ! $dry ) {
						// Same rule as the campaign backup: no way back means no write.
						if ( ! $this->backup_primary_surface( $surface_file, $pid ) ) {
							$surface_message  = sprintf( 'campaign %d, page %d: the previous lock could not be saved to %s — page skipped, nothing written', $cid, $pid, $surface_file );
							$surface_failed[] = $surface_message;
							\WP_CLI::warning( $surface_message );
							continue;
						}
						update_post_meta( $pid, '_wi_primary_surface', $surface );
					}
					++$changed_surface;
				} elseif ( 'unknown' === $role ) {
					$unknown_report[] = sprintf( 'campaign %d, page %d (%s): role=unknown — left unset, needs a human look', $cid, $pid, get_the_title( $pid ) );
				} else {
					// room / closed — confidently classified, just not a reg/ty lock to write.
					\WP_CLI::log( sprintf( '[campaign %d] page %d (%s): role=%s — no lock to write, left as-is', $cid, $pid, get_the_title( $pid ), $role ) );
				}
			}

			// Repoint default_registration_page when it currently is a thank-you page.
			$default_pid = isset( $wd->default_registration_page ) ? absint( $wd->default_registration_page ) : 0;
			if ( $default_pid > 0 && 'thankyou' === wi_page_role( $default_pid ) ) {
				$fixed = (int) wi_get_default_registration_page_id_for_campaign( $cid );
				\WP_CLI::warning(
					sprintf(
						'[campaign %d] default_registration_page %d is a thank-you page. %s',
						$cid,
						$default_pid,
						$fixed > 0 ? sprintf( 'Repointing to %d%s.', $fixed, $dry ? ' [dry-run]' : '' ) : 'No safe replacement found — left as-is, needs a human look.'
					)
				);
				if ( ! $dry && $fixed > 0 ) {
					$wd->default_registration_page = (string) $fixed;
					update_option( $option_key, $wd );
					if ( function_exists( 'wp_cache_delete' ) ) {
						wp_cache_delete( $option_key, 'options' );
					}
					++$changed_default;
				}
			}

			// Drop thank-you / closed pages that are still stored in custom_registration_page[].
			// The read-time guard already hides them from the registration list, but the stored
			// array is also the allowlist in wi_admin_resolve_default_registration_page_id(), so a
			// leftover entry keeps shifting which page may win as the default.
			$reg_list_raw = isset( $wd->custom_registration_page ) ? $wd->custom_registration_page : array();
			if ( is_object( $reg_list_raw ) ) {
				$reg_list_raw = (array) $reg_list_raw;
			}
			// No array_unique here: the kept entries are written back as they were stored, minus the
			// removals. Silently deduplicating would be a second change nobody asked for.
			$reg_list = array_values( array_filter( array_map( 'absint', (array) $reg_list_raw ) ) );
			if ( empty( $reg_list ) ) {
				continue;
			}

			$keep     = array();
			$drop_ids = array();
			$drop_log = array();
			foreach ( $reg_list as $reg_pid ) {
				$reg_post = get_post( $reg_pid );
				if ( ! ( $reg_post instanceof WP_Post ) || 'page' !== (string) $reg_post->post_type ) {
					// Gone or not a page: report, never remove — a missing page is not a role.
					$keep[] = $reg_pid;
					\WP_CLI::warning(
						sprintf(
							'[campaign %d] custom_registration_page: page %d is missing or not a page (%s) — kept, needs a human look',
							$cid,
							$reg_pid,
							( $reg_post instanceof WP_Post ) ? (string) $reg_post->post_type : 'no post'
						)
					);
					continue;
				}
				// "mixed" is checked first and beats the role — same order as the read-time filter in
				// wi_get_campaign_registration_page_posts(). wi_page_role() reports reg+ty on one page
				// as thankyou because step 4 tests ty before reg; that is a missing decision, not a
				// verdict, and such a page must stay so it can be repaired.
				if ( wi_page_content_is_mixed_reg_ty( $reg_pid ) ) {
					$keep[] = $reg_pid;
					\WP_CLI::log(
						sprintf(
							'[campaign %d] custom_registration_page: page %d (%s): mixed reg+ty — kept, needs repair not removal',
							$cid,
							$reg_pid,
							get_the_title( $reg_pid )
						)
					);
					continue;
				}
				$reg_role = wi_page_role( $reg_pid );
				if ( 'thankyou' !== $reg_role && 'closed' !== $reg_role ) {
					// registration / room / mixed / unknown all stay — only a positively proven
					// thank-you or closed role is removed, the same rule the read-time guard uses.
					$keep[] = $reg_pid;
					continue;
				}
				$drop_ids[] = $reg_pid;
				$drop_log[] = array(
					'id'       => $reg_pid,
					'title'    => get_the_title( $reg_pid ),
					'role'     => $reg_role,
					'evidence' => $this->role_evidence( $reg_pid ),
					'lock'     => sanitize_key( (string) get_post_meta( $reg_pid, '_wi_primary_surface', true ) ),
				);
			}

			if ( empty( $drop_ids ) ) {
				continue;
			}

			// Hard stop: an empty custom_registration_page moves the fallback resolution and with it
			// the participant's registration URL. Say so loudly instead of writing it.
			if ( empty( $keep ) ) {
				$empty_guard_report[] = sprintf(
					'campaign %d: cleaning custom_registration_page would empty it (%s would all go) — NOT written, needs a human look',
					$cid,
					implode( ', ', array_map( 'strval', $drop_ids ) )
				);
				continue;
			}

			$url_before = class_exists( 'WebinarignitionManager' )
				? (string) WebinarignitionManager::webinarignition_get_permalink( $wd, 'registration' )
				: '';
			// Which page currently answers as the registration page. Removals only take candidates
			// away — if the winner is not among them, the same page still wins afterwards.
			$winner_now      = (int) wi_get_default_registration_page_id_for_campaign( $cid );
			$winner_dropped  = ( $winner_now > 0 && in_array( $winner_now, $drop_ids, true ) );
			$default_now     = isset( $wd->default_registration_page ) ? absint( $wd->default_registration_page ) : 0;
			$default_after   = $default_now;
			$default_note    = 'unchanged';
			if ( $default_now > 0 && in_array( $default_now, $drop_ids, true ) ) {
				// Same resolver the default_registration_page repair above uses.
				$default_replacement = (int) wi_get_default_registration_page_id_for_campaign( $cid );
				if ( $default_replacement > 0 && ! in_array( $default_replacement, $drop_ids, true ) ) {
					$default_after = $default_replacement;
					$default_note  = sprintf( 'repointed from %d', $default_now );
				} else {
					$default_note = 'points at a removed page, no safe replacement found — left as-is, needs a human look';
				}
			}

			foreach ( $drop_log as $entry ) {
				\WP_CLI::log(
					sprintf(
						'[campaign %d] custom_registration_page: remove %d "%s"',
						$cid,
						$entry['id'],
						$entry['title']
					)
				);
				\WP_CLI::log(
					sprintf(
						'              role=%s  evidence=%s  lock=%s',
						$entry['role'],
						$entry['evidence'],
						'' !== $entry['lock'] ? $entry['lock'] : '(none)'
					)
				);
			}
			\WP_CLI::log( sprintf( '              stays: %s', implode( ', ', array_map( 'strval', $keep ) ) ) );
			\WP_CLI::log(
				sprintf(
					'              default_registration_page: %d (%s)',
					$default_after,
					$default_note
				)
			);
			\WP_CLI::log(
				sprintf(
					'              registration URL before: %s   after: %s%s',
					'' !== $url_before ? $url_before : '(none)',
					$winner_dropped ? '(changes — page ' . $winner_now . ' drops out)' : ( '' !== $url_before ? $url_before : '(none)' ),
					$winner_dropped ? '' : '  [unchanged]'
				)
			);
			if ( $dry ) {
				\WP_CLI::log( '              [dry-run] nothing written' );
			} else {
				$wd->custom_registration_page = array_values( $keep );
				if ( $default_after !== $default_now && $default_after > 0 ) {
					$wd->default_registration_page = (string) $default_after;
				}
				update_option( $option_key, $wd );
				if ( function_exists( 'wp_cache_delete' ) ) {
					wp_cache_delete( $option_key, 'options' );
				}
			}
			++$changed_reg_list;
			$dropped_entries += count( $drop_ids );
		}

		if ( ! empty( $unknown_report ) ) {
			\WP_CLI::log( '' );
			\WP_CLI::log( 'Ambiguous pages (role could not be determined — not guessed, left unset):' );
			foreach ( $unknown_report as $line ) {
				\WP_CLI::warning( $line );
			}
		}

		if ( ! empty( $backup_failed ) ) {
			\WP_CLI::log( '' );
			\WP_CLI::log( 'Stopped — no backup could be written, so these campaigns were left untouched:' );
			foreach ( $backup_failed as $line ) {
				\WP_CLI::warning( $line );
			}
		}

		if ( ! empty( $surface_failed ) ) {
			\WP_CLI::log( '' );
			\WP_CLI::log( 'Stopped — the previous page lock could not be saved, so these pages were left untouched:' );
			foreach ( $surface_failed as $line ) {
				\WP_CLI::warning( $line );
			}
		}

		if ( ! empty( $empty_guard_report ) ) {
			\WP_CLI::log( '' );
			\WP_CLI::log( 'Stopped — cleaning would leave custom_registration_page empty (nothing written):' );
			foreach ( $empty_guard_report as $line ) {
				\WP_CLI::warning( $line );
			}
		}

		\WP_CLI::success(
			sprintf(
				'%s%d page(s) classified, %d default_registration_page repair(s), %d campaign(s) with %d custom_registration_page entr(ies) removed, %d stopped by the empty guard, %d skipped by a failed backup, %d page(s) skipped by a failed page-lock backup, %d ambiguous.',
				$dry ? '[dry-run] ' : '',
				$changed_surface,
				$changed_default,
				$changed_reg_list,
				$dropped_entries,
				count( $empty_guard_report ),
				count( $backup_failed ),
				count( $surface_failed ),
				count( $unknown_report )
			)
		);
	}

	/**
	 * Write one campaign option back from a backup file that `run` wrote.
	 *
	 * ## OPTIONS
	 *
	 * --campaign=<id>
	 * : Campaign to restore.
	 *
	 * --file=<path>
	 * : The campaign-<id>.wi-backup file from the backup directory `run` printed. The campaign
	 * id stored inside the file must match --campaign, otherwise nothing is written: a backup
	 * directory holds one file per campaign, and writing campaign 27's row into campaign 22
	 * would give both the same title, pages, mail texts and schedule.
	 *
	 * [--allow-missing-id]
	 * : Write a backup that carries no campaign id of its own. Only for very old backup files —
	 * without an id there is nothing to check --campaign against.
	 *
	 * [--backup-dir=<path>]
	 * : Where the state this restore replaces is written before the write. Absolute path outside
	 * the web folder. Without it the command looks for a folder next to the WordPress root and
	 * then falls back to the system temp directory — on an install where neither is writable this
	 * is the only way through, because a restore that cannot save what it overwrites does not run.
	 *
	 * [--dry-run]
	 * : Report what the file holds without writing.
	 *
	 * ## EXAMPLES
	 *
	 *     wp wi role-migrate restore --campaign=22 --file=/path/20260811-101500/campaign-22.wi-backup --dry-run
	 *     wp wi role-migrate restore --campaign=22 --file=/path/20260811-101500/campaign-22.wi-backup
	 *
	 * ## WHAT COMES BACK, AND WHAT DOES NOT
	 *
	 * The campaign option and — from the sibling campaign-<id>.wi-surface-backup file — every
	 * _wi_primary_surface page lock the run wrote, including the pages that had no lock before.
	 *
	 * Writing the option makes WI's own cleanup run (updated_option ->
	 * wi_campaign_handle_option_updated_sanitize_dead_pages, inc/wi-page-mode-admin.php). It
	 * trims draft, trashed and duplicate page links again within the same request, so a draft
	 * page in custom_registration_page does not survive the restore — publish it first, then
	 * restore again. This command reads the option back afterwards and names every field the
	 * cleanup changed rather than reporting a success it cannot honour.
	 *
	 * The state the restore replaces is read and written out *before* the write, into the same
	 * kind of folder the run uses. Every field the host has changed since the backup is named
	 * first — a restore is a full overwrite, and one run by mistake needs a way back too.
	 *
	 * @param array $args       Positional args (unused).
	 * @param array $assoc_args Associative args.
	 */
	public function restore( $args, $assoc_args ) {
		unset( $args );
		$dry  = ! empty( $assoc_args['dry-run'] );
		$cid  = isset( $assoc_args['campaign'] ) ? absint( $assoc_args['campaign'] ) : 0;
		$file = isset( $assoc_args['file'] ) ? (string) $assoc_args['file'] : '';

		if ( $cid <= 0 ) {
			\WP_CLI::error( '--campaign=<id> is required — nothing was written.' );
			return;
		}
		if ( '' === $file || ! is_readable( $file ) ) {
			\WP_CLI::error( sprintf( 'Cannot read the backup file (%s) — nothing was written.', '' !== $file ? $file : '--file missing' ) );
			return;
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_get_contents
		$raw = file_get_contents( $file );
		// Checked before unserialize() so a wrong file is named, not swallowed as a PHP warning.
		if ( ! is_string( $raw ) || 0 !== strpos( $raw, 'O:8:"stdClass"' ) ) {
			\WP_CLI::error( 'That file does not hold a campaign object — nothing was written.' );
			return;
		}
		// The campaign option is a stdClass of scalars, arrays and stdClass members, nothing else.
		$value = unserialize( $raw, array( 'allowed_classes' => array( 'stdClass' ) ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize
		if ( ! is_object( $value ) ) {
			\WP_CLI::error( 'The backup file could not be read back as a campaign object — nothing was written.' );
			return;
		}

		// Both sides carry the campaign id — the file name and the object. Holding them against
		// each other is the only thing between a two-word typo in the example line above and
		// campaign 22 wearing campaign 27's title, pages, mail texts and schedule.
		$backup_cid = isset( $value->id ) ? absint( $value->id ) : 0;
		if ( $backup_cid > 0 && $backup_cid !== $cid ) {
			\WP_CLI::error(
				sprintf(
					'That backup belongs to campaign %d, but --campaign says %d — nothing was written. Restoring it would give campaign %d the whole row of campaign %d: title, pages, mail texts, schedule. File: %s',
					$backup_cid,
					$cid,
					$cid,
					$backup_cid,
					$file
				)
			);
			return;
		}
		if ( 0 === $backup_cid && empty( $assoc_args['allow-missing-id'] ) ) {
			\WP_CLI::error(
				sprintf(
					'The backup carries no campaign id, so it cannot be checked against --campaign=%d — nothing was written. If you are sure this file belongs to campaign %d, repeat the command with --allow-missing-id. File: %s',
					$cid,
					$cid,
					$file
				)
			);
			return;
		}

		$option_key   = 'webinarignition_campaign_' . $cid;
		$reg_list     = isset( $value->custom_registration_page ) ? (array) $value->custom_registration_page : array();
		$surface_file = $this->surface_backup_path( $file );
		$locks        = $this->read_surface_backup( $surface_file );
		\WP_CLI::log(
			sprintf(
				'[campaign %d] backup holds %d field(s), custom_registration_page: %s%s',
				$cid,
				count( get_object_vars( $value ) ),
				empty( $reg_list ) ? '(empty)' : implode( ', ', array_map( 'strval', $reg_list ) ),
				$dry ? ' [dry-run]' : ''
			)
		);
		if ( '' === $surface_file || ! is_readable( $surface_file ) ) {
			\WP_CLI::warning(
				sprintf(
					'No page-lock file next to this backup%s — _wi_primary_surface is not restored. A run of this command wrote one; a backup from before that did not.',
					'' !== $surface_file ? ' (' . $surface_file . ')' : ''
				)
			);
		} else {
			\WP_CLI::log( sprintf( '[campaign %d] page-lock file holds %d page(s): %s', $cid, count( $locks ), $surface_file ) );
		}

		// What the site holds right now, read before anything is written. Without this the closing
		// report compares the backup with the result of its own write, so every edit the host made
		// between the backup and today is overwritten and still reported as "unchanged".
		$current = get_option( $option_key );
		$drift   = is_object( $current ) ? $this->describe_drift_since_backup( $value, $current ) : array();
		// An array here is the very damage this command repairs, and its fields cannot be held
		// against the backup field by field. Saying "nothing has changed" there would be a lie at
		// the one moment the host can check it least.
		$unreadable = ( false !== $current && ! is_object( $current ) )
			? sprintf( '%s currently holds a value of type "%s", not a campaign object — what it carries cannot be compared field by field, and the restore replaces all of it.', $option_key, gettype( $current ) )
			: '';
		if ( '' !== $unreadable ) {
			\WP_CLI::warning( $unreadable );
		}
		if ( ! empty( $drift ) ) {
			\WP_CLI::log( '' );
			\WP_CLI::log( sprintf( 'The site has changed since this backup was written — restoring overwrites %d field(s):', count( $drift ) ) );
			foreach ( $drift as $line ) {
				\WP_CLI::warning( $line );
			}
			\WP_CLI::log( '' );
		}

		if ( $dry ) {
			\WP_CLI::success(
				sprintf(
					'[dry-run] %s would be written back from %s, plus %d page lock(s). %s',
					$option_key,
					$file,
					count( $locks ),
					'' !== $unreadable
						? 'What the site holds now cannot be compared field by field — see the warning above.'
						: ( empty( $drift )
							? 'Nothing has changed since the backup.'
							: sprintf( '%d field(s) would lose their current value.', count( $drift ) ) )
				)
			);
			return;
		}

		// A restore overwrites just as much as the run does, so it gets the same net: everything it
		// is about to replace goes on disk first, outside the web folder, in one folder. Without it
		// a restore run by mistake has no way back at all.
		$safety = array(
			'file' => '',
			'note' => '',
		);
		$lock_safety_file = '';
		if ( false !== $current || ! empty( $locks ) ) {
			$resolved = $this->resolve_backup_dir( $assoc_args );
			if ( '' !== $resolved['error'] || '' === $resolved['dir'] ) {
				\WP_CLI::error( sprintf( 'Cannot save the current state before overwriting it: %s — nothing was written. Pass --backup-dir=<writable absolute path outside the web folder>.', $resolved['error'] ) );
				return;
			}
			$safety['note'] = $resolved['note'];

			$stored = $this->store_pre_restore_backup( $cid, $current, $resolved['dir'] );
			if ( '' !== $stored['error'] ) {
				\WP_CLI::error( sprintf( 'Cannot save the current state before overwriting it: %s — nothing was written.', $stored['error'] ) );
				return;
			}
			$safety['file'] = $stored['file'];

			// The option is only half of what this command writes. The page locks below live in post
			// meta and would be gone without a trace — the same half-a-way-back the run refuses.
			$stored_locks = $this->store_pre_restore_locks( $cid, $locks, $resolved['dir'] );
			if ( '' !== $stored_locks['error'] ) {
				\WP_CLI::error( sprintf( 'Cannot save the page locks before overwriting them: %s — nothing was written.', $stored_locks['error'] ) );
				return;
			}
			$lock_safety_file = $stored_locks['file'];
		}
		if ( '' !== $safety['file'] ) {
			\WP_CLI::log( sprintf( '[campaign %d] current state saved first: %s', $cid, $safety['file'] ) );
		} else {
			\WP_CLI::log( sprintf( '[campaign %d] %s holds nothing yet — there was no state to save.', $cid, $option_key ) );
		}
		if ( '' !== $lock_safety_file ) {
			\WP_CLI::log( sprintf( '[campaign %d] page locks saved first: %s', $cid, $lock_safety_file ) );
		}
		if ( '' !== $safety['note'] ) {
			\WP_CLI::warning( $safety['note'] );
		}

		update_option( $option_key, $value );
		if ( function_exists( 'wp_cache_delete' ) ) {
			wp_cache_delete( $option_key, 'options' );
		}

		// Read back: a restore that leaves an array behind is the failure this command exists for.
		$after = get_option( $option_key );
		if ( ! is_object( $after ) ) {
			\WP_CLI::error( sprintf( '%s is not an object after the write (%s) — the campaign is not restored.', $option_key, gettype( $after ) ) );
			return;
		}

		$lock_report = $this->restore_primary_surface_locks( $cid, $locks );

		// is_object plus a field count stays true even when WI's own cleanup has just trimmed the
		// list again on updated_option. Compare the fields themselves, or the loss is invisible.
		if ( '' !== $unreadable ) {
			$drift_report = sprintf( ' What stood there before could not be compared field by field; all of it is in %s.', $safety['file'] );
		} elseif ( empty( $drift ) ) {
			$drift_report = '';
		} else {
			$drift_report = sprintf( ' %d field(s) the site had changed since the backup were overwritten — see the list above; the previous state is in %s.', count( $drift ), $safety['file'] );
		}

		$changed = $this->describe_write_back_changes( $value, $after );
		if ( empty( $changed ) ) {
			\WP_CLI::success( sprintf( '%s restored from %s — is_object: yes, %d field(s), unchanged after the write. %s%s', $option_key, $file, count( get_object_vars( $after ) ), $lock_report, $drift_report ) );
			return;
		}

		\WP_CLI::log( '' );
		\WP_CLI::log( 'Written — but WI\'s own cleanup changed it again in the same request:' );
		foreach ( $changed as $line ) {
			\WP_CLI::warning( $line );
		}
		\WP_CLI::warning(
			sprintf(
				'%s was written back from %s, but %d field(s) are not what the backup held. A draft page only stays once it is published — publish it, then restore again. %s%s',
				$option_key,
				$file,
				count( $changed ),
				$lock_report,
				$drift_report
			)
		);
	}

	/**
	 * Sibling file that holds the _wi_primary_surface values a run overwrote.
	 *
	 * @param string $backup_file Path of a campaign-<id>.wi-backup file.
	 * @return string Path, or '' when the name does not follow the run's convention.
	 */
	private function surface_backup_path( $backup_file ) {
		$backup_file = (string) $backup_file;
		$suffix      = '.wi-backup';
		if ( substr( $backup_file, -strlen( $suffix ) ) !== $suffix ) {
			return '';
		}
		return substr( $backup_file, 0, -strlen( $suffix ) ) . '.wi-surface-backup';
	}

	/**
	 * Append one page's current _wi_primary_surface to the run's page-lock file.
	 *
	 * "Not set at all" is a value too: without the set/unset column a restore would write an
	 * empty lock where there was none, and an empty lock is still a lock in the meta table.
	 *
	 * @param string $surface_file Target file.
	 * @param int    $page_id      Page ID.
	 * @return bool True when the line is safely on disk.
	 */
	private function backup_primary_surface( $surface_file, $page_id ) {
		$page_id = absint( $page_id );
		if ( '' === (string) $surface_file || $page_id <= 0 ) {
			return false;
		}
		$is_set = metadata_exists( 'post', $page_id, '_wi_primary_surface' );
		$value  = $is_set ? (string) get_post_meta( $page_id, '_wi_primary_surface', true ) : '';
		$line   = sprintf( "%d\t%s\t%s\n", $page_id, $is_set ? 'set' : 'unset', rawurlencode( $value ) );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		$written = file_put_contents( $surface_file, $line, FILE_APPEND );
		return ( false !== $written && strlen( $line ) === (int) $written );
	}

	/**
	 * Read the page-lock file a run wrote.
	 *
	 * @param string $surface_file Path.
	 * @return array List of arrays with keys id, is_set, value.
	 */
	private function read_surface_backup( $surface_file ) {
		if ( '' === (string) $surface_file || ! is_readable( $surface_file ) ) {
			return array();
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_get_contents
		$raw = file_get_contents( $surface_file );
		if ( ! is_string( $raw ) || '' === $raw ) {
			return array();
		}
		$out = array();
		foreach ( preg_split( '/\r\n|\n|\r/', $raw ) as $line ) {
			// Not trimmed before the split: a page whose lock was empty ends in a trailing tab, and
			// trimming it away would drop exactly the "had no lock" lines that matter most.
			if ( '' === trim( $line ) || 0 === strpos( $line, '#' ) ) {
				continue;
			}
			$parts = explode( "\t", $line );
			if ( count( $parts ) < 3 ) {
				continue;
			}
			$page_id = absint( $parts[0] );
			if ( $page_id <= 0 ) {
				continue;
			}
			$out[] = array(
				'id'     => $page_id,
				// The value column is percent-encoded, so it never holds whitespace of its own.
				'is_set' => ( 'set' === trim( $parts[1] ) ),
				'value'  => rawurldecode( trim( $parts[2] ) ),
			);
		}
		return $out;
	}

	/**
	 * Put every page lock back the way the run found it.
	 *
	 * @param int   $cid   Campaign ID (for the log lines).
	 * @param array $locks Entries from read_surface_backup().
	 * @return string One-line summary for the closing message.
	 */
	private function restore_primary_surface_locks( $cid, $locks ) {
		if ( empty( $locks ) ) {
			return 'No page locks restored (none stored with this backup).';
		}
		$written = 0;
		$removed = 0;
		$skipped = 0;
		foreach ( $locks as $entry ) {
			$pid = absint( $entry['id'] );
			if ( $pid <= 0 || 'page' !== get_post_type( $pid ) ) {
				++$skipped;
				\WP_CLI::warning( sprintf( '[campaign %d] page %d is gone or is not a page — its lock was not restored', $cid, $pid ) );
				continue;
			}
			if ( $entry['is_set'] ) {
				update_post_meta( $pid, '_wi_primary_surface', $entry['value'] );
				++$written;
				\WP_CLI::log( sprintf( '[campaign %d] page %d: lock back to "%s"', $cid, $pid, $entry['value'] ) );
				continue;
			}
			delete_post_meta( $pid, '_wi_primary_surface' );
			++$removed;
			\WP_CLI::log( sprintf( '[campaign %d] page %d: had no lock before the run — removed again', $cid, $pid ) );
		}
		return sprintf( 'Page locks: %d put back, %d removed again, %d skipped.', $written, $removed, $skipped );
	}

	/**
	 * Put the state a restore is about to replace on disk, in the same kind of place the run uses.
	 *
	 * @param int    $cid     Campaign ID.
	 * @param mixed  $current What the option holds right now, straight from get_option().
	 * @param string $dir     Resolved backup directory, trailing-slashed.
	 * @return array Keys: file (path, '' when there was nothing to save), error.
	 */
	private function store_pre_restore_backup( $cid, $current, $dir ) {
		// A missing option is the one case with nothing to lose. Anything else — including the
		// array this command exists to repair — is written out before it is replaced. That file
		// cannot be fed back through --file= (the read guard wants an object), but it is the only
		// copy of what stood there.
		if ( false === $current ) {
			return array(
				'file'  => '',
				'error' => '',
			);
		}

		$path = trailingslashit( $dir ) . 'campaign-' . absint( $cid ) . '.wi-backup';
		// Serialized like the run's own backups, so an object can be fed straight back into
		// --file= if the restore turns out to have been the mistake.
		$payload = serialize( $current ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		$written = file_put_contents( $path, $payload );
		if ( false === $written || strlen( $payload ) !== (int) $written ) {
			return array(
				'file'  => '',
				'error' => sprintf( 'could not write %s', $path ),
			);
		}
		// Same reason as the run: the row carries csv_key, stripe_secret_key and the 100ms token.
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod
		@chmod( $path, 0600 );

		return array(
			'file'  => $path,
			'error' => '',
		);
	}

	/**
	 * Write down every page lock this restore is about to overwrite, in the run's own format, so
	 * the file can be handed back to a later restore as the sibling of its campaign backup.
	 *
	 * @param int    $cid   Campaign ID.
	 * @param array  $locks Entries from read_surface_backup() — the pages the restore will touch.
	 * @param string $dir   Resolved backup directory, trailing-slashed.
	 * @return array Keys: file (path, '' when there was nothing to save), error.
	 */
	private function store_pre_restore_locks( $cid, $locks, $dir ) {
		if ( empty( $locks ) ) {
			return array(
				'file'  => '',
				'error' => '',
			);
		}

		$path   = $this->surface_backup_path( trailingslashit( $dir ) . 'campaign-' . absint( $cid ) . '.wi-backup' );
		$header = sprintf(
			"# WebinarIgnition role migration — _wi_primary_surface per page as it stood before a restore, campaign %d.\n"
				. "# One line per page: <page id> TAB set|unset TAB <previous value, percent-encoded>.\n"
				. "# \"unset\" means the page carried no lock before, so restoring this file removes it again.\n",
			absint( $cid )
		);
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		$written = file_put_contents( $path, $header );
		if ( false === $written || strlen( $header ) !== (int) $written ) {
			return array(
				'file'  => '',
				'error' => sprintf( 'could not write %s', $path ),
			);
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod
		@chmod( $path, 0600 );

		foreach ( $locks as $entry ) {
			$pid = absint( $entry['id'] );
			// The pages the restore skips need no line: restore_primary_surface_locks() leaves
			// them alone, so there is nothing to put back.
			if ( $pid <= 0 || 'page' !== get_post_type( $pid ) ) {
				continue;
			}
			if ( ! $this->backup_primary_surface( $path, $pid ) ) {
				return array(
					'file'  => '',
					'error' => sprintf( 'could not record page %d in %s', $pid, $path ),
				);
			}
		}

		return array(
			'file'  => $path,
			'error' => '',
		);
	}

	/**
	 * Name every field where the site has moved on since the backup was written — read before the
	 * write, so it says what the restore is about to cost rather than what its own write produced.
	 *
	 * @param object $backup  Campaign object from the backup file.
	 * @param object $current What the option holds right now.
	 * @return string[] Human-readable lines, empty when nothing has changed since the backup.
	 */
	private function describe_drift_since_backup( $backup, $current ) {
		$lines = array();
		foreach ( get_object_vars( $current ) as $key => $now ) {
			if ( ! property_exists( $backup, $key ) ) {
				$lines[] = sprintf( 'field "%s" exists only on the site (%s) and the restore drops it', $key, $this->short_value( $now ) );
				continue;
			}
			// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize
			if ( serialize( $backup->$key ) === serialize( $now ) ) {
				continue;
			}
			$lines[] = sprintf( 'field "%s": the site holds %s, the restore puts back %s', $key, $this->short_value( $now ), $this->short_value( $backup->$key ) );
		}
		foreach ( get_object_vars( $backup ) as $key => $old ) {
			if ( ! property_exists( $current, $key ) ) {
				$lines[] = sprintf( 'field "%s" is gone from the site and the restore brings it back (%s)', $key, $this->short_value( $old ) );
			}
		}
		return $lines;
	}

	/**
	 * Name every field that differs between the backup and what the option holds after the
	 * write. Compared by serialize() so two stdClass members with the same content count as
	 * equal — object identity would report a change that is not one.
	 *
	 * @param object $before Campaign object from the backup file.
	 * @param object $after  Campaign object read back after the write.
	 * @return string[] Human-readable lines, empty when the write survived unchanged.
	 */
	private function describe_write_back_changes( $before, $after ) {
		$lines = array();
		foreach ( get_object_vars( $before ) as $key => $old ) {
			if ( ! property_exists( $after, $key ) ) {
				$lines[] = sprintf( 'field "%s" is gone after the write (backup held %s)', $key, $this->short_value( $old ) );
				continue;
			}
			$new = $after->$key;
			// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize
			if ( serialize( $old ) === serialize( $new ) ) {
				continue;
			}
			if ( 'custom_registration_page' === $key ) {
				foreach ( $this->describe_registration_list_change( $old, $new ) as $line ) {
					$lines[] = $line;
				}
				continue;
			}
			$lines[] = sprintf( 'field "%s": backup held %s, the site now holds %s', $key, $this->short_value( $old ), $this->short_value( $new ) );
		}
		foreach ( get_object_vars( $after ) as $key => $new ) {
			if ( ! property_exists( $before, $key ) ) {
				$lines[] = sprintf( 'field "%s" was added after the write (%s)', $key, $this->short_value( $new ) );
			}
		}
		return $lines;
	}

	/**
	 * Spell out which registration entries did not survive the write, and why.
	 *
	 * @param mixed $before Stored list from the backup.
	 * @param mixed $after  List after the write.
	 * @return string[]
	 */
	private function describe_registration_list_change( $before, $after ) {
		$before_ids = array_values( array_filter( array_map( 'absint', (array) $before ) ) );
		$after_ids  = array_values( array_filter( array_map( 'absint', (array) $after ) ) );
		$lines      = array(
			sprintf(
				'custom_registration_page: backup held %s, the site now holds %s',
				empty( $before_ids ) ? '(empty)' : implode( ', ', array_map( 'strval', $before_ids ) ),
				empty( $after_ids ) ? '(empty)' : implode( ', ', array_map( 'strval', $after_ids ) )
			),
		);
		foreach ( array_unique( $before_ids ) as $pid ) {
			$was = count( array_keys( $before_ids, $pid, true ) );
			$now = count( array_keys( $after_ids, $pid, true ) );
			if ( $was === $now ) {
				continue;
			}
			if ( 0 === $now ) {
				$lines[] = sprintf( '    page %d was dropped again: %s', $pid, $this->page_drop_reason( $pid ) );
				continue;
			}
			$lines[] = sprintf( '    page %d stood in the list %d times and is kept once', $pid, $was );
		}
		return $lines;
	}

	/**
	 * Why WI's cleanup removed a registration page again — the same test it uses
	 * (wi_registration_page_is_selectable_in_admin: publish or future only).
	 *
	 * @param int $page_id Page ID.
	 * @return string
	 */
	private function page_drop_reason( $page_id ) {
		$status = get_post_status( $page_id );
		if ( false === $status ) {
			return 'the page does not exist any more';
		}
		if ( 'page' !== get_post_type( $page_id ) ) {
			return sprintf( 'it is not a page (%s)', (string) get_post_type( $page_id ) );
		}
		if ( ! in_array( (string) $status, array( 'publish', 'future' ), true ) ) {
			return sprintf( 'its status is "%s" — only published or scheduled pages stay here. Publish it, then restore again.', (string) $status );
		}
		return sprintf( 'status is "%s", so the usual reasons do not apply — needs a human look', (string) $status );
	}

	/**
	 * One short, readable line for any field value.
	 *
	 * @param mixed $value Field value.
	 * @return string
	 */
	private function short_value( $value ) {
		if ( is_array( $value ) ) {
			$flat = array();
			foreach ( $value as $item ) {
				$flat[] = is_scalar( $item ) ? (string) $item : '(' . gettype( $item ) . ')';
			}
			return empty( $flat ) ? '(empty list)' : implode( ', ', $flat );
		}
		if ( is_object( $value ) ) {
			return sprintf( '(object, %d field(s))', count( get_object_vars( $value ) ) );
		}
		if ( null === $value ) {
			return '(nothing)';
		}
		if ( is_bool( $value ) ) {
			return $value ? 'true' : 'false';
		}
		$text = trim( (string) preg_replace( '/\s+/', ' ', (string) $value ) );
		if ( '' === $text ) {
			return '(empty)';
		}
		if ( strlen( $text ) > 60 ) {
			$text = function_exists( 'mb_substr' ) ? mb_substr( $text, 0, 57 ) : substr( $text, 0, 57 );
			return $text . '...';
		}
		return $text;
	}

	/**
	 * Where the pre-write backups go: --backup-dir when given, otherwise the first writable
	 * candidate outside the document root. Never uploads/, and never get_temp_dir() either — on
	 * this very install get_temp_dir() resolves to wp-content/uploads/wi-tmp, which every server
	 * type happily serves over HTTP.
	 *
	 * @param array $assoc_args Associative args.
	 * @return array Keys: dir (trailing-slashed, '' on failure), error, note.
	 */
	private function resolve_backup_dir( $assoc_args ) {
		$stamp    = gmdate( 'Ymd-His' );
		$explicit = isset( $assoc_args['backup-dir'] ) ? trim( (string) $assoc_args['backup-dir'] ) : '';
		$temp     = untrailingslashit( sys_get_temp_dir() );

		if ( '' !== $explicit ) {
			// A relative path is resolved against the current working directory, which for wp-cli is
			// the WordPress root — so "wp-content/…" would quietly land inside the document root and
			// be downloadable again.
			if ( ! path_is_absolute( $explicit ) ) {
				return array(
					'dir'   => '',
					'error' => sprintf( '--backup-dir must be an absolute path (got: %s)', $explicit ),
					'note'  => '',
				);
			}
			$candidates = array( untrailingslashit( $explicit ) );
		} else {
			$candidates = array();
			// The folder above ABSPATH is only a candidate when the web folder is known *and* the
			// folder lies outside it. With WordPress in /wp/ and served from /wp/ that folder *is*
			// the document root, and a backup holding csv_key and stripe_secret_key would be one
			// URL away. Where the web folder cannot be worked out at all — a multisite subpath, an
			// Apache Alias, a case-different Windows path — the candidate is dropped as well: the
			// cost is a fall through to the system temp directory with a printed warning, and that
			// is the cheaper mistake of the two.
			$sibling = dirname( untrailingslashit( ABSPATH ) ) . '/wi-role-migration-backup';
			if ( '' !== $this->document_root() && ! $this->is_inside_public_root( trailingslashit( $sibling ) ) ) {
				$candidates[] = $sibling;
			}
			$candidates[] = $temp . '/wi-role-migration-backup';
		}

		$tried = array();
		foreach ( $candidates as $base ) {
			$dir     = trailingslashit( $base ) . $stamp . '/';
			$tried[] = $dir;
			if ( $this->is_inside_public_root( $dir ) ) {
				return array(
					'dir'   => '',
					'error' => sprintf( '%s is inside the document root and would be downloadable', $dir ),
					'note'  => '',
				);
			}
			if ( ! wp_mkdir_p( $dir ) || ! is_dir( $dir ) || ! is_writable( $dir ) ) {
				continue;
			}
			// Asked again on the resolved path: a symlink can point back into the document root.
			$real = realpath( $dir );
			if ( is_string( $real ) && $this->is_inside_public_root( trailingslashit( $real ) ) ) {
				return array(
					'dir'   => '',
					'error' => sprintf( '%s resolves to %s, inside the document root, and would be downloadable', $dir, $real ),
					'note'  => '',
				);
			}
			// The files carry csv_key, stripe_secret_key and the 100ms token — owner only.
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod
			@chmod( $dir, 0700 );
			$note = ( 0 === strpos( wp_normalize_path( $dir ), trailingslashit( wp_normalize_path( $temp ) ) ) )
				? 'This is the system temp directory — copy the backup somewhere durable before the system clears it.'
				: '';
			return array(
				'dir'   => $dir,
				'error' => '',
				'note'  => $note,
			);
		}

		return array(
			'dir'   => '',
			'error' => sprintf( 'no writable directory outside the document root (tried: %s)', implode( ', ', $tried ) ),
			'note'  => '',
		);
	}

	/**
	 * True when the given directory is reachable over HTTP — anywhere inside the web folder, not
	 * only inside ABSPATH. With WordPress in /wp/ the folder next to it is still downloadable, and
	 * a check against ABSPATH alone waves it through.
	 *
	 * @param string $dir Directory path.
	 * @return bool
	 */
	private function is_inside_public_root( $dir ) {
		$dir = trailingslashit( wp_normalize_path( $dir ) );

		$web = $this->document_root();
		if ( '' !== $web && 0 === strpos( $dir, trailingslashit( $web ) ) ) {
			return true;
		}

		// ABSPATH is served either way, so it stays a hard no even when the web folder above it
		// could not be worked out.
		$root = realpath( ABSPATH );
		$root = is_string( $root ) ? wp_normalize_path( $root ) : wp_normalize_path( ABSPATH );
		return 0 === strpos( $dir, trailingslashit( $root ) );
	}

	/**
	 * The folder the web server hands out — ABSPATH with the URL path of the install taken off its
	 * end. WordPress in /htdocs/wp/ served from https://host/wp gives /htdocs, which is exactly the
	 * folder a backup must stay out of.
	 *
	 * Only trusted when the tail really matches: an alias or a symlink can break the relation, and
	 * a guessed web root is worse than none.
	 *
	 * @return string Normalized path without trailing slash, or '' when it cannot be worked out.
	 */
	private function document_root() {
		$abspath = realpath( ABSPATH );
		$abspath = is_string( $abspath ) ? $abspath : ABSPATH;
		$abspath = untrailingslashit( wp_normalize_path( $abspath ) );

		$path = untrailingslashit( wp_normalize_path( (string) wp_parse_url( site_url(), PHP_URL_PATH ) ) );
		if ( '' === $path || '/' === $path ) {
			return $abspath;
		}

		$length = strlen( $path );
		if ( strlen( $abspath ) > $length && substr( $abspath, -$length ) === $path ) {
			return substr( $abspath, 0, -$length );
		}

		return '';
	}

	/**
	 * Name the source wi_page_role() stops at for a page — the same four reads in the same order,
	 * only reported, never decided again. A second decision here would be a second truth.
	 *
	 * @param int $page_id Page ID.
	 * @return string primary_surface | ty_meta | custom_thankyou_page | live_over_closed_meta |
	 *                custom_closed_page | custom_webinar_page | shortcode | none.
	 */
	private function role_evidence( $page_id ) {
		$page_id = absint( $page_id );
		if ( $page_id <= 0 || 'page' !== get_post_type( $page_id ) ) {
			return 'none';
		}

		$primary = sanitize_key( (string) get_post_meta( $page_id, '_wi_primary_surface', true ) );
		if ( in_array( $primary, array( 'reg', 'ty' ), true ) ) {
			return 'primary_surface';
		}

		$ty_meta = get_post_meta( $page_id, 'webinarignition_thank_you_page', true );
		if ( 'yes' === (string) $ty_meta || '1' === (string) $ty_meta || 1 === (int) $ty_meta ) {
			return 'ty_meta';
		}

		$campaign_id = (int) get_post_meta( $page_id, 'webinarignitionx_webinar_id', true );
		if ( $campaign_id <= 0 ) {
			$campaign_id = (int) get_post_meta( $page_id, 'webinarignitionx_meta_box_select', true );
		}
		if ( $campaign_id > 0 && class_exists( 'WebinarignitionManager' ) ) {
			$webinar_data = WebinarignitionManager::webinarignition_get_webinar_data( $campaign_id );
			if ( is_object( $webinar_data ) ) {
				if ( ! empty( $webinar_data->custom_thankyou_page ) && (int) $webinar_data->custom_thankyou_page === $page_id ) {
					return 'custom_thankyou_page';
				}
				if ( 'yes' === (string) get_post_meta( $page_id, 'webinarignition_live_over_closed_page', true ) ) {
					return 'live_over_closed_meta';
				}
				if ( ! empty( $webinar_data->custom_closed_page ) && (int) $webinar_data->custom_closed_page === $page_id ) {
					return 'custom_closed_page';
				}
				if ( ! empty( $webinar_data->custom_webinar_page ) && (int) $webinar_data->custom_webinar_page === $page_id ) {
					return 'custom_webinar_page';
				}
			}
		}

		if ( function_exists( 'wi_builder_panel_content_has_surface_shortcodes' ) ) {
			if ( wi_builder_panel_content_has_surface_shortcodes( $page_id, 'ty' )
				|| wi_builder_panel_content_has_surface_shortcodes( $page_id, 'reg' ) ) {
				return 'shortcode';
			}
		} else {
			$content = (string) get_post_field( 'post_content', $page_id, 'raw' );
			if ( function_exists( 'wi_normalize_shortcode_quotes' ) ) {
				$content = wi_normalize_shortcode_quotes( $content ); // #Builder-Escape.
			}
			if ( '' !== $content
				&& ( preg_match( '/\[\s*webinarignition_ty_[a-z0-9_]+\b/i', $content )
					|| preg_match( '/\[\s*wi_webinar_block\b[^\]]*\bblock=\\\\?["\'](?:ty|reg)_/is', $content ) ) ) {
				return 'shortcode';
			}
		}

		return 'none';
	}
}

\WP_CLI::add_command( 'wi role-migrate', 'WI_CLI_Role_Migration_Command' );
