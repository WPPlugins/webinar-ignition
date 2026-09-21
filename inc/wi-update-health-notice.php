<?php
/**
 * WI Update-Health Admin Notice — detects when WordPress cannot overwrite the
 * WebinarIgnition plugin folder (blocked updates) and offers a repair button.
 *
 * Background (santegra-international.com, 2026-09-16): the plugin folder belonged to
 * a foreign system user (Mac account 503:20, set by a root extractor from an old ZIP);
 * every update failed with "inconsistent file permissions"; only a host-level reset
 * helped. Runde 3 (Cloudways-Echtbefund): posix_geteuid() ist auf mehreren Hosts per
 * disable_functions gesperrt — ein Besitzer-Vergleich (UID == euid) ist dort also
 * unbrauchbar und fiel immer auf "foreign". Deshalb entscheidet jetzt der ECHTE
 * Reparatur-Versuch: Wurzel-Ordner chmod 0755, danach is_writable() — nur wenn selbst
 * das nicht greift, wird "Repair not possible" gemeldet (ohne Walk über ~1700 Dateien).
 *
 * Eine Notice (kein getrennter Fremd-Zweig): Titel + Ursache + Knopf "Repair
 * permissions now" + kompakte Hoster-Anleitung + §62 KI-Link + 7-Tage-Dismiss.
 *
 * The state is cached in a short-lived transient (15 min) so admin pages do not stat
 * the filesystem on every render; the repair run clears the cache and re-detects.
 * The dismiss redirect runs on admin_init (before headers are sent) — the
 * admin_notices callback below is render-only.
 *
 * Source strings are English (repo standard); the German UI comes through the normal
 * translation round (textdomain webinar-ignition).
 *
 * @package WebinarIgnition
 * @since   4.19.500
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'WI_UPDATE_HEALTH_CACHE_KEY' ) ) {
	define( 'WI_UPDATE_HEALTH_CACHE_KEY', 'wi_update_health_state' );
}
if ( ! defined( 'WI_UPDATE_HEALTH_CACHE_SECONDS' ) ) {
	define( 'WI_UPDATE_HEALTH_CACHE_SECONDS', 15 * MINUTE_IN_SECONDS );
}
if ( ! defined( 'WI_UPDATE_HEALTH_REPAIR_ACTION' ) ) {
	define( 'WI_UPDATE_HEALTH_REPAIR_ACTION', 'wi_repair_plugin_permissions' );
}
if ( ! defined( 'WI_UPDATE_HEALTH_RESULT_KEY' ) ) {
	define( 'WI_UPDATE_HEALTH_RESULT_KEY', 'wi_update_health_repair_result' );
}
if ( ! defined( 'WI_UPDATE_HEALTH_DISMISS_META' ) ) {
	define( 'WI_UPDATE_HEALTH_DISMISS_META', 'wi_update_health_dismissed_until' );
}
if ( ! defined( 'WI_UPDATE_HEALTH_DISMISS_SECONDS' ) ) {
	define( 'WI_UPDATE_HEALTH_DISMISS_SECONDS', 7 * DAY_IN_SECONDS );
}

if ( ! function_exists( 'wi_update_health_classify' ) ) {
	/**
	 * Pure state decision — no WordPress, no filesystem, fully testable.
	 *
	 * A plugin folder is "not updatable" (broken) when the folder OR the main plugin
	 * file is not writable for the web user. No ownership check here: who can repair
	 * is decided by the real chmod attempt in the handler (Runde 3, kein posix/euid).
	 *
	 * @param bool|int $writable_dir  True when the plugin folder is writable.
	 * @param bool|int $writable_file True when the main plugin file is writable.
	 * @return string 'ok' | 'broken'
	 */
	function wi_update_health_classify( $writable_dir, $writable_file ) {
		if ( $writable_dir && $writable_file ) {
			return 'ok';
		}
		return 'broken';
	}
}

if ( ! function_exists( 'wi_update_health_result_branch' ) ) {
	/**
	 * Pure outcome decision of a repair run — no WordPress, fully testable.
	 *
	 * If the plugin folder is still not writable even after the chmod attempt, the
	 * repair cannot help (foreign host ownership) and the walk is skipped entirely.
	 * Otherwise the result depends on the walk's honest counters.
	 *
	 * @param bool|int $root_writable_after_chmod True when the folder is writable after the chmod attempt.
	 * @param int      $fixed                     Number of entries successfully chmod'ed.
	 * @param int      $failed                    Number of entries that could not be chmod'ed.
	 * @return string 'foreign' | 'repaired' | 'partial'
	 */
	function wi_update_health_result_branch( $root_writable_after_chmod, $fixed, $failed ) {
		if ( ! $root_writable_after_chmod ) {
			return 'foreign';
		}
		return ( 0 === (int) $failed ) ? 'repaired' : 'partial';
	}
}

if ( ! function_exists( 'wi_update_health_detect' ) ) {
	/**
	 * Detect the current update-health state, cached briefly (15 min) so admin pages do
	 * not stat the filesystem on every render. The repair handler and the notice read
	 * the same array, so both always decide on the same facts.
	 *
	 * @return array{state:string,writable_dir:bool,writable_file:bool,checked_at:int}
	 */
	function wi_update_health_detect() {
		$cached = get_transient( WI_UPDATE_HEALTH_CACHE_KEY );
		if ( is_array( $cached ) && isset( $cached['state'] ) ) {
			return $cached;
		}

		// @-Guard: unter open_basedir oder ohne stat-Recht darf kein PHP-Warning die
		// Admin-Seite verunreinigen; false ist hier das konservative Ergebnis.
		clearstatcache();
		$writable_dir  = (bool) @is_writable( WEBINARIGNITION_PATH );
		$writable_file = (bool) @is_writable( WEBINARIGNITION_PATH . 'webinarignition.php' );

		$state  = wi_update_health_classify( $writable_dir, $writable_file );
		$result = array(
			'state'         => $state,
			'writable_dir'  => $writable_dir,
			'writable_file' => $writable_file,
			'checked_at'    => time(),
		);
		set_transient( WI_UPDATE_HEALTH_CACHE_KEY, $result, WI_UPDATE_HEALTH_CACHE_SECONDS );
		return $result;
	}
}

if ( ! function_exists( 'wi_update_health_clear_cache' ) ) {
	/**
	 * Drop the cached state so the next page load re-detects. Called after a repair run
	 * (and in the repair handler before it decides), never on every render.
	 *
	 * @return void
	 */
	function wi_update_health_clear_cache() {
		delete_transient( WI_UPDATE_HEALTH_CACHE_KEY );
	}
}

if ( ! function_exists( 'wi_update_health_dismiss_handler' ) ) {
	/**
	 * Handle the dismiss on admin_init — before any header is sent — so wp_safe_redirect()
	 * + exit actually work. The admin_notices callback stays render-only (Pruefer-Runde 2,
	 * Muster wi_node_legacy_key_deadline_dismiss in wi-node-push.php).
	 *
	 * @return void
	 */
	function wi_update_health_dismiss_handler() {
		if ( ! current_user_can( 'update_plugins' ) ) {
			return;
		}
		if ( ! isset( $_GET['wi_update_health_dismiss'] ) ) {
			return;
		}
		check_admin_referer( 'wi_update_health_dismiss' );
		// Befristet statt dauerhaft: nur 7 Tage ausblenden, dann wieder zeigen,
		// solange der Zustand weiter kaputt ist.
		update_user_meta( get_current_user_id(), WI_UPDATE_HEALTH_DISMISS_META, time() + WI_UPDATE_HEALTH_DISMISS_SECONDS );
		wp_safe_redirect( remove_query_arg( array( 'wi_update_health_dismiss', '_wpnonce' ) ) );
		exit;
	}
	add_action( 'admin_init', 'wi_update_health_dismiss_handler' );
}

if ( ! function_exists( 'wi_update_health_render_result_notice' ) ) {
	/**
	 * Result notice shown once after the repair redirect (URL flag + transient). Reports
	 * the honest outcome of the repair attempt: repaired / partial with numbers, foreign
	 * ("Repair not possible", no walk was run) or skipped (nothing to do).
	 *
	 * @return void
	 */
	function wi_update_health_render_result_notice() {
		if ( empty( $_GET['wi_update_health_repaired'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		if ( ! current_user_can( 'update_plugins' ) ) {
			return;
		}
		$result = get_transient( WI_UPDATE_HEALTH_RESULT_KEY );
		if ( ! is_array( $result ) ) {
			return;
		}
		delete_transient( WI_UPDATE_HEALTH_RESULT_KEY );

		$branch = isset( $result['branch'] ) ? (string) $result['branch'] : '';

		if ( 'foreign' === $branch ) {
			$owner_uid = isset( $result['owner_uid'] ) ? $result['owner_uid'] : '?';
			echo '<div class="notice notice-error is-dismissible"><p><strong>';
			esc_html_e( 'Repair not possible', 'webinar-ignition' );
			echo '</strong> ';
			printf(
				/* translators: %1$s: file owner UID (informative; may be "?" when unknown) */
				esc_html__( 'The plugin folder is still not writable for WordPress after the repair attempt (file owner UID %1$s). WordPress and WebinarIgnition cannot reset these permissions themselves — your host has to do it once (see the guide above).', 'webinar-ignition' ),
				esc_html( (string) $owner_uid )
			);
			echo '</p></div>';
			return;
		}

		if ( 'skipped' === $branch ) {
			echo '<div class="notice notice-success is-dismissible"><p><strong>';
			esc_html_e( 'Permissions are fine', 'webinar-ignition' );
			echo '</strong> ';
			esc_html_e( 'The plugin files are already writable for WordPress — an update is possible.', 'webinar-ignition' );
			echo '</p></div>';
			return;
		}

		$fixed  = (int) ( isset( $result['fixed'] ) ? $result['fixed'] : 0 );
		$failed = (int) ( isset( $result['failed'] ) ? $result['failed'] : 0 );

		if ( 'partial' === $branch ) {
			echo '<div class="notice notice-warning is-dismissible"><p><strong>';
			esc_html_e( 'File permissions only partially repaired', 'webinar-ignition' );
			echo '</strong> ';
			printf(
				/* translators: 1: repaired count, 2: failed count */
				esc_html__( '%1$d repaired, %2$d not.', 'webinar-ignition' ),
				$fixed,
				$failed
			);
			if ( ! empty( $result['failed_paths'] ) && is_array( $result['failed_paths'] ) ) {
				echo '<br />' . esc_html__( 'Not repaired (first hits):', 'webinar-ignition' );
				echo '<code style="display:block;margin-top:4px;">' . esc_html( implode( "\n", array_map( 'strval', $result['failed_paths'] ) ) ) . '</code>';
			}
			echo '</p></div>';
			return;
		}

		// 'repaired'
		echo '<div class="notice notice-success is-dismissible"><p><strong>';
		esc_html_e( 'File permissions repaired', 'webinar-ignition' );
		echo '</strong> ';
		printf(
			/* translators: %d: number of repaired files/folders */
			esc_html__( '%d files/folders were set to the correct permissions. Updating WebinarIgnition should work now.', 'webinar-ignition' ),
			$fixed
		);
		echo '</p></div>';
	}
	add_action( 'admin_notices', 'wi_update_health_render_result_notice', 21 );
}

if ( ! function_exists( 'wi_update_health_render_notice' ) ) {
	/**
	 * admin_notices handler — render-only (dismiss runs on admin_init, no redirect/exit
	 * here). One single notice for every broken state: cause + repair button + compact
	 * host instructions + §62 assistant link. Gate: only in wp-admin, only for users
	 * with the plugin update right (update_plugins — the update right is the point,
	 * not manage_options alone).
	 *
	 * @return void
	 */
	function wi_update_health_render_notice() {
		if ( ! is_admin() || ! current_user_can( 'update_plugins' ) ) {
			return;
		}

		$dismissed_until = (int) get_user_meta( get_current_user_id(), WI_UPDATE_HEALTH_DISMISS_META, true );
		if ( $dismissed_until > time() ) {
			return;
		}

		$health = wi_update_health_detect();
		if ( 'ok' === $health['state'] ) {
			return;
		}

		$dismiss_url = wp_nonce_url( add_query_arg( 'wi_update_health_dismiss', '1' ), 'wi_update_health_dismiss' );

		// Ordner aus plugin_basename() ableiten (nicht fest kodiert), damit die Anleitung
		// auch bei einem umbenannten Ordner oder dem Free-Slug (webinar-ignition) stimmt.
		$wi_folder = '';
		if ( function_exists( 'plugin_basename' ) ) {
			$candidate = untrailingslashit( str_replace( '\\', '/', plugin_basename( WEBINARIGNITION_PATH ) ) );
			if ( '' !== $candidate && '.' !== $candidate && '/' !== $candidate ) {
				$wi_folder = $candidate;
			}
		}
		if ( '' === $wi_folder ) {
			$wi_folder = basename( untrailingslashit( (string) WEBINARIGNITION_PATH ) );
		}
		$chown_path = $wi_folder;
		if ( defined( 'WP_PLUGIN_DIR' ) && WP_PLUGIN_DIR ) {
			$chown_path = untrailingslashit( str_replace( '\\', '/', (string) WP_PLUGIN_DIR ) ) . '/' . $wi_folder;
		}
		?>
		<div class="notice notice-error is-dismissible" style="padding-bottom:8px">
			<p><strong><?php esc_html_e( 'WebinarIgnition cannot be updated', 'webinar-ignition' ); ?></strong></p>
			<p><?php esc_html_e( 'WordPress is not allowed to overwrite the plugin files — usually a file ownership/permission issue on the server, not a plugin error.', 'webinar-ignition' ); ?></p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin:8px 0 8px 0">
				<input type="hidden" name="action" value="<?php echo esc_attr( WI_UPDATE_HEALTH_REPAIR_ACTION ); ?>" />
				<?php wp_nonce_field( 'wi_update_health_repair', 'wi_update_health_repair' ); ?>
				<?php submit_button( __( 'Repair permissions now', 'webinar-ignition' ), 'primary', 'wi_update_health_repair_submit', false ); ?>
			</form>
			<p><?php esc_html_e( 'If the button does not help, any of these will get the update working again:', 'webinar-ignition' ); ?></p>
			<ul style="list-style:disc;padding-left:1.5em;margin:0 0 6px 0">
				<li><?php esc_html_e( 'Reset the file permissions once from your hosting panel (e.g. "Reset File/Folders Permissions" on Cloudways; similar wording on other hosts).', 'webinar-ignition' ); ?></li>
				<li>
					<?php
					// Bewusster Raw-Durchlauf: das <code>-Markup fuer die Hoster-Anleitung soll
					// stehen bleiben; der Pfad hinein ist einzeln esc_html()'d.
					printf( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- bewusst: <code>-Markup, Inhalt einzeln esc_html()'d.
						/* translators: %1$s: `chown` command with the real plugin folder path, for the host. */
						esc_html__( 'Or ask your host to reset the folder owner: %1$s', 'webinar-ignition' ),
						'<code>chown -R &lt;benutzer&gt; ' . esc_html( $chown_path ) . '</code>'
					);
					?>
				</li>
				<li><?php esc_html_e( 'Or delete the plugin folder and reinstall WebinarIgnition (your settings stay in the database).', 'webinar-ignition' ); ?></li>
			</ul>
			<p style="margin-top:6px;">
				<?php
				if ( function_exists( 'wi_agent_ask_link' ) ) {
					echo wi_agent_ask_link( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- helper escapes its own output.
						__( 'My WebinarIgnition update fails because of file permissions on my server. How do I get my host to reset the file permissions once?', 'webinar-ignition' ),
						0,
						__( 'Ask the AI assistant', 'webinar-ignition' )
					);
				} else {
					esc_html_e( 'Ask the AI assistant if you need help.', 'webinar-ignition' );
				}
				?>
			</p>
			<p><a href="<?php echo esc_url( $dismiss_url ); ?>"><?php esc_html_e( 'Hide this notice for 7 days', 'webinar-ignition' ); ?></a></p>
		</div>
		<?php

		// §62: der KI-Link braucht einmalig das Bootstrap-Skript auf dieser Seite.
		if ( function_exists( 'wi_agent_ask_bootstrap' ) ) {
			wi_agent_ask_bootstrap();
		}
	}
	add_action( 'admin_notices', 'wi_update_health_render_notice', 20 );
}

if ( ! function_exists( 'wi_update_health_chmod_tree' ) ) {
	/**
	 * Recursively chmod one directory tree to 0755 (dirs) / 0644 (files). Strictly
	 * confined to the plugin folder (realpath containment against $root), symlinks are
	 * skipped entirely. Per-directory error handling: a directory that cannot be opened
	 * is reported individually and the walk continues with its siblings instead of
	 * aborting (Pruefer-Runde 2).
	 *
	 * @param string $dir          Directory to walk.
	 * @param string $root         realpath() of the plugin folder (containment anchor).
	 * @param int    $fixed        Counter of successfully chmod'ed entries (by reference).
	 * @param int    $failed       Counter of failures (by reference).
	 * @param array  $failed_paths Failed paths (by reference).
	 * @return void
	 */
	function wi_update_health_chmod_tree( $dir, $root, &$fixed, &$failed, &$failed_paths ) {
		try {
			$children = new FilesystemIterator( $dir, FilesystemIterator::SKIP_DOTS );
		} catch ( Exception $e ) {
			// Unlesbarer Ordner: einzeln melden, Geschwister weiterreparieren.
			++$failed;
			$failed_paths[] = $dir;
			return;
		}
		foreach ( $children as $child ) {
			$path = $child->getPathname();
			if ( $child->isLink() ) {
				continue;
			}
			$real = realpath( $path );
			if ( false === $real || ( $real !== $root && 0 !== strpos( $real, $root . DIRECTORY_SEPARATOR ) ) ) {
				++$failed;
				$failed_paths[] = $path;
				continue;
			}
			$mode = $child->isDir() ? 0755 : 0644;
			if ( @chmod( $path, $mode ) ) {
				++$fixed;
			} else {
				++$failed;
				$failed_paths[] = $path;
			}
			if ( $child->isDir() ) {
				wi_update_health_chmod_tree( $path, $root, $fixed, $failed, $failed_paths );
			}
		}
	}
}

if ( ! function_exists( 'wi_update_health_repair_files' ) ) {
	/**
	 * chmod the whole plugin folder to 0755 (dirs) / 0644 (files): the folder itself
	 * first (the walk below only yields children, not the root), then the tree. No
	 * chown (PHP cannot), no deletion, no path input from the request. Failures of
	 * single files/dirs are collected and reported honestly.
	 *
	 * @return array{0:int,1:int,2:array} [fixed, failed, failed_paths]
	 */
	function wi_update_health_repair_files() {
		$fixed        = 0;
		$failed       = 0;
		$failed_paths = array();

		$root = realpath( WEBINARIGNITION_PATH );
		if ( false === $root || ! is_dir( $root ) ) {
			return array( 0, 1, array( (string) WEBINARIGNITION_PATH ) );
		}

		// Der Plugin-Ordner selbst taucht im Walk NICHT auf (nur seine Kinder) —
		// also zuerst explizit den Ordner reparieren, dann alles darunter.
		if ( @chmod( $root, 0755 ) ) {
			++$fixed;
		} else {
			++$failed;
			$failed_paths[] = $root;
		}

		wi_update_health_chmod_tree( $root, $root, $fixed, $failed, $failed_paths );

		$failed_paths = array_slice( $failed_paths, 0, 10 );
		return array( $fixed, $failed, $failed_paths );
	}
}

if ( ! function_exists( 'wi_update_health_run_repair' ) ) {
	/**
	 * admin-post handler for the repair button. Nonce + update_plugins gate first, then
	 * re-detect fresh and decide BY THE REAL ATTEMPT, not by an ownership check (posix
	 * is unavailable on several hosts, Runde 3):
	 *   - state 'ok'            -> skipped (nothing to do).
	 *   - root chmod + still not writable -> foreign: NO walk over ~1700 files, honest
	 *     message with the informative owner UID.
	 *   - root writable         -> full walk, outcome repaired / partial.
	 *
	 * @return void
	 */
	function wi_update_health_run_repair() {
		check_admin_referer( 'wi_update_health_repair', 'wi_update_health_repair' );
		if ( ! current_user_can( 'update_plugins' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do this.', 'webinar-ignition' ), '', array( 'response' => 403 ) );
		}

		// Frisch messen (Transient raus), damit der Handler nicht mit altem Stand
		// entscheidet — §23: erst messen, dann handeln.
		wi_update_health_clear_cache();
		$health = wi_update_health_detect();

		$result = array(
			'branch'       => 'skipped',
			'fixed'        => 0,
			'failed'       => 0,
			'failed_paths' => array(),
			'owner_uid'    => null,
		);

		if ( 'ok' !== $health['state'] ) {
			// Echter Versuch: Wurzel-Ordner chmod 0755, dann prüfen ob er schreibbar ist.
			$root = realpath( WEBINARIGNITION_PATH );
			if ( false === $root || ! is_dir( $root ) ) {
				$result['branch']    = wi_update_health_result_branch( false, 0, 0 );
				$result['owner_uid'] = '?';
			} else {
				@chmod( $root, 0755 );
				if ( @is_writable( $root ) ) {
					list( $fixed, $failed, $failed_paths ) = wi_update_health_repair_files();
					$result['fixed']        = $fixed;
					$result['failed']       = $failed;
					$result['failed_paths'] = $failed_paths;
					$result['branch']       = wi_update_health_result_branch( true, $fixed, $failed );
				} else {
					$owner = @fileowner( $root );
					$result['branch']    = wi_update_health_result_branch( false, 0, 0 );
					$result['owner_uid'] = ( is_int( $owner ) ) ? (int) $owner : '?';
				}
			}
		}

		// Cache erst JETZT wieder freigeben: die Weiterleitungs-Seite soll frisch
		// messen, damit nach erfolgreicher Reparatur keine alte „kaputt"-Notice steht.
		wi_update_health_clear_cache();

		set_transient( WI_UPDATE_HEALTH_RESULT_KEY, $result, 60 * MINUTE_IN_SECONDS );

		$url = wp_get_referer();
		if ( ! $url ) {
			$url = admin_url( 'plugins.php' );
		}
		wp_safe_redirect( add_query_arg( 'wi_update_health_repaired', '1', $url ) );
		exit;
	}
	add_action( 'admin_post_' . WI_UPDATE_HEALTH_REPAIR_ACTION, 'wi_update_health_run_repair' );
}
