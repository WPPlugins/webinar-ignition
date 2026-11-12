<?php
/**
 * One-click downgrade: one step back, one click, same channel.
 *
 * The Plugins screen gets a "Downgrade to x.y.z" link in the WebinarIgnition row.
 * The click installs the release directly below the running one, never just a
 * download: the free build from wordpress.org, the premium build from Freemius
 * with a valid license. Beta stays beta, released stays released, and a trial
 * counts as no license.
 *
 * After a successful downgrade the state is stored and updates for the plugin are
 * paused until the host clicks "Resume updates". The handler also drops a copy of
 * this file into WPMU_PLUGIN_DIR (wi-downgrade-shim.php), because the older
 * release does not contain this module: without the copy the second click would
 * have no button. The copy is removed on resume.
 *
 * @package WebinarIgnition
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WI_Downgrade' ) ) {

	/**
	 * Row link, install handler, update brake and admin notice for a one-step
	 * downgrade of the active WebinarIgnition build.
	 */
	class WI_Downgrade {

		/**
		 * The two physical builds and their plugin basenames.
		 */
		const PREMIUM_FILE = 'webinarignition-premium/webinarignition.php';
		const FREE_FILE    = 'webinar-ignition/webinarignition.php';

		/**
		 * Hook everything once. The plugin loads this file and the must-use copy may
		 * load it too, so a static flag keeps the hooks single.
		 *
		 * A state without an active copy is dropped here: with no copy there is
		 * nothing to slow down, and an old state would hide updates for good.
		 *
		 * @return void
		 */
		public static function boot() {
			static $booted = false;
			if ( $booted ) {
				return;
			}
			$booted = true;

			add_filter( 'plugin_row_meta', array( __CLASS__, 'row_meta' ), 100, 2 );
			add_action( 'admin_post_wi_downgrade', array( __CLASS__, 'handle_downgrade' ) );
			add_action( 'admin_post_wi_downgrade_resume', array( __CLASS__, 'handle_resume' ) );
			add_filter( 'pre_set_site_transient_update_plugins', array( __CLASS__, 'pre_hide_update' ), 9999 );
			add_filter( 'site_transient_update_plugins', array( __CLASS__, 'hide_update' ), 9999 );
			add_filter( 'auto_update_plugin', array( __CLASS__, 'block_auto_update' ), 9999, 2 );
			add_filter( 'plugin_auto_update_setting_html', array( __CLASS__, 'auto_update_html' ), 100, 2 );
			add_action( 'admin_notices', array( __CLASS__, 'notice' ) );
			add_action( 'network_admin_notices', array( __CLASS__, 'notice' ) );

			// No active copy: nothing to brake, and a stale state would hide updates.
			if ( '' === self::plugin_file() ) {
				$state = self::state();
				if ( '' !== $state['version'] ) {
					delete_site_option( 'wi_downgrade_state' );
					self::remove_shim();
				}
			}
		}

		/**
		 * Basename of the WebinarIgnition copy that is active right now.
		 *
		 * @return string Plugin basename, or an empty string when neither copy is active.
		 */
		public static function plugin_file() {
			if ( ! function_exists( 'is_plugin_active' ) ) {
				require_once ABSPATH . 'wp-admin/includes/plugin.php';
			}

			$candidates = array( self::PREMIUM_FILE, self::FREE_FILE );
			foreach ( $candidates as $file ) {
				if ( is_plugin_active( $file ) ) {
					return $file;
				}
				if ( is_multisite() && is_plugin_active_for_network( $file ) ) {
					return $file;
				}
			}

			return '';
		}

		/**
		 * Whether the current user may install a package here: the update right, the
		 * upload right (the click writes a ZIP, same gate as wp-admin/update.php) and
		 * file modifications not disabled by DISALLOW_FILE_MODS.
		 *
		 * @return bool
		 */
		private static function can_downgrade() {
			if ( ! current_user_can( 'update_plugins' ) ) {
				return false;
			}
			if ( ! current_user_can( 'upload_plugins' ) ) {
				return false;
			}
			if ( function_exists( 'wp_is_file_mod_allowed' ) && ! wp_is_file_mod_allowed( 'plugin' ) ) {
				return false;
			}

			return true;
		}

		/**
		 * Channel of the active copy: free, premium, or nothing when premium is not
		 * licensed (no Freemius SDK, no license, no trial).
		 *
		 * @return string 'free' | 'premium' | ''
		 */
		public static function channel() {
			$file = self::plugin_file();

			if ( self::FREE_FILE === $file ) {
				return 'free';
			}

			if ( self::PREMIUM_FILE !== $file ) {
				return '';
			}

			if ( ! function_exists( 'webinarignition_fs' ) ) {
				return '';
			}

			// The lightweight stub answers every can_* question with true; a download
			// needs the real SDK, so require it explicitly.
			if ( ! class_exists( 'Freemius' ) || ! class_exists( 'FS_Api' ) ) {
				return '';
			}

			$fs = webinarignition_fs();
			if ( ! is_object( $fs ) ) {
				return '';
			}
			if ( method_exists( $fs, 'is__premium_only' ) && ! $fs->is__premium_only() ) {
				return '';
			}
			if ( ! method_exists( $fs, 'can_use_premium_code' ) || ! $fs->can_use_premium_code() ) {
				return '';
			}
			if ( method_exists( $fs, 'is_trial' ) && $fs->is_trial() ) {
				return '';
			}

			return 'premium';
		}

		/**
		 * Version of the active copy, read from its plugin header.
		 *
		 * @return string
		 */
		private static function installed_version() {
			$file = self::plugin_file();

			if ( '' !== $file ) {
				if ( ! function_exists( 'get_plugin_data' ) ) {
					require_once ABSPATH . 'wp-admin/includes/plugin.php';
				}
				$data = get_plugin_data( WP_PLUGIN_DIR . '/' . $file, false, false );
				if ( ! empty( $data['Version'] ) ) {
					return (string) $data['Version'];
				}
			}

			if ( defined( 'WEBINARIGNITION_VERSION' ) && WEBINARIGNITION_VERSION ) {
				return (string) WEBINARIGNITION_VERSION;
			}

			return '';
		}

		/**
		 * Target version for one channel: the highest release that is strictly below
		 * the running one, or an empty string when there is none. A target below the
		 * dual activation floor is dropped while the other copy is active.
		 *
		 * @param string $channel 'free' | 'premium'.
		 * @return string
		 */
		public static function target( $channel ) {
			$target = self::pick_target( $channel );

			if ( '' === $target || self::floor_blocked( $channel, $target ) ) {
				return '';
			}

			return $target;
		}

		/**
		 * Target version without the dual activation floor, used by the handler so it
		 * can tell "no earlier version" from "blocked by the floor".
		 *
		 * @param string $channel 'free' | 'premium'.
		 * @return string
		 */
		private static function pick_target( $channel ) {
			$installed = self::installed_version();
			if ( '' === $installed ) {
				return '';
			}

			if ( 'free' === $channel ) {
				return self::pick_previous( self::free_versions(), $installed );
			}

			if ( 'premium' === $channel ) {
				$mode     = self::premium_release_mode( $installed );
				$versions = array();
				foreach ( self::premium_tags() as $tag ) {
					// A version Freemius does not list (a dev build or a hotfix) has no
					// channel of its own, so the next lower version counts regardless of
					// its mode. Only a known tag keeps the beta or release line.
					if ( '' === $mode || $tag['release_mode'] === $mode ) {
						$versions[] = $tag['version'];
					}
				}
				return self::pick_previous( $versions, $installed );
			}

			return '';
		}

		/**
		 * Below WI_DUAL_ACTIVE_MIN_VERSION the free copy wins when both builds are
		 * active, so a downgrade across that line would silently strip premium
		 * functions. Blocked only while the other copy is active.
		 *
		 * @param string $channel Channel of the running copy.
		 * @param string $target  Version the click would install.
		 * @return bool
		 */
		private static function floor_blocked( $channel, $target ) {
			$floor = defined( 'WI_DUAL_ACTIVE_MIN_VERSION' ) ? (string) WI_DUAL_ACTIVE_MIN_VERSION : '4.18';

			if ( '' === $target || ! version_compare( $target, $floor, '<' ) ) {
				return false;
			}

			$other = ( 'premium' === $channel ) ? self::FREE_FILE : self::PREMIUM_FILE;

			if ( ! function_exists( 'is_plugin_active' ) ) {
				require_once ABSPATH . 'wp-admin/includes/plugin.php';
			}

			if ( is_plugin_active( $other ) ) {
				return true;
			}

			return ( is_multisite() && is_plugin_active_for_network( $other ) );
		}

		/**
		 * Highest version in the list that is strictly lower than the installed one.
		 *
		 * @param array  $versions  Candidate versions.
		 * @param string $installed Installed version.
		 * @return string
		 */
		private static function pick_previous( $versions, $installed ) {
			$best = '';
			foreach ( $versions as $version ) {
				$version = (string) $version;
				if ( '' === $version || ! version_compare( $version, $installed, '<' ) ) {
					continue;
				}
				if ( '' === $best || version_compare( $version, $best, '>' ) ) {
					$best = $version;
				}
			}
			return $best;
		}

		/**
		 * Free versions listed on wordpress.org, cached for 12 hours.
		 *
		 * @return array
		 */
		private static function free_versions() {
			static $memo = null;
			if ( is_array( $memo ) ) {
				return $memo;
			}

			$cached = get_transient( 'wi_downgrade_free_versions' );
			if ( is_array( $cached ) ) {
				$memo = $cached;
				return $memo;
			}

			// A host that cannot reach the API must not be asked again on every
			// Plugins screen load: remember the miss for ten minutes.
			if ( get_transient( 'wi_downgrade_free_versions_failed' ) ) {
				$memo = array();
				return $memo;
			}

			$versions = array();
			$response = wp_remote_get(
				'https://api.wordpress.org/plugins/info/1.2/?action=plugin_information&request%5Bslug%5D=webinar-ignition',
				array( 'timeout' => 5 )
			);

			if ( ! is_wp_error( $response ) && 200 === (int) wp_remote_retrieve_response_code( $response ) ) {
				$data = json_decode( wp_remote_retrieve_body( $response ), true );
				if ( is_array( $data ) && isset( $data['versions'] ) && is_array( $data['versions'] ) ) {
					foreach ( array_keys( $data['versions'] ) as $version ) {
						$version = (string) $version;
						if ( preg_match( '/^\d+(\.\d+)+$/', $version ) ) {
							$versions[] = $version;
						}
					}
				}
			}

			// A failed lookup is not cached as a list: the next page load may reach the
			// API again, but only after a short break.
			if ( ! empty( $versions ) ) {
				set_transient( 'wi_downgrade_free_versions', $versions, 12 * HOUR_IN_SECONDS );
			} else {
				set_transient( 'wi_downgrade_free_versions_failed', 1, 10 * MINUTE_IN_SECONDS );
			}

			$memo = $versions;
			return $memo;
		}

		/**
		 * Freemius tags for this plugin, cached for 12 hours. Reading is tolerant:
		 * tags may sit in "tags" or in a bare list, each entry may be an object or an
		 * array, and a "tags" map keyed by version is accepted as well.
		 *
		 * @return array List of array( 'version' => string, 'release_mode' => string ).
		 */
		private static function premium_tags() {
			static $memo = null;
			if ( is_array( $memo ) ) {
				return $memo;
			}

			$cached = get_transient( 'wi_downgrade_premium_tags' );
			if ( is_array( $cached ) ) {
				$memo = $cached;
				return $memo;
			}

			if ( get_transient( 'wi_downgrade_premium_tags_failed' ) ) {
				$memo = array();
				return $memo;
			}

			$tags = array();
			$fs   = function_exists( 'webinarignition_fs' ) ? webinarignition_fs() : null;
			$api  = self::premium_api();

			if ( is_object( $fs ) && $api ) {
				$url      = $api->get_signed_url( '/plugins/' . absint( $fs->get_id() ) . '/tags.json?count=50' );
				$response = wp_remote_get( $url, array( 'timeout' => 5 ) );

				if ( ! is_wp_error( $response ) && 200 === (int) wp_remote_retrieve_response_code( $response ) ) {
					$data = json_decode( wp_remote_retrieve_body( $response ) );
					$rows = array();

					if ( is_object( $data ) && isset( $data->tags ) ) {
						if ( is_array( $data->tags ) ) {
							$rows = $data->tags;
						} elseif ( is_object( $data->tags ) ) {
							$rows = array_values( (array) $data->tags );
						}
					} elseif ( is_array( $data ) ) {
						$rows = $data;
					}

					foreach ( $rows as $row ) {
						$version = '';
						$mode    = '';

						if ( is_object( $row ) ) {
							$version = isset( $row->version ) ? $row->version : '';
							$mode    = isset( $row->release_mode ) ? $row->release_mode : '';
						} elseif ( is_array( $row ) ) {
							$version = isset( $row['version'] ) ? $row['version'] : '';
							$mode    = isset( $row['release_mode'] ) ? $row['release_mode'] : '';
						}

						$version = (string) $version;
						$mode    = (string) $mode;

						if ( ! preg_match( '/^\d+(\.\d+)+$/', $version ) ) {
							continue;
						}
						// Without a known mode the tag cannot be matched to the running
						// channel, and pending or unreleased builds are never a target.
						if ( '' === $mode || 'pending' === $mode || 'unreleased' === $mode ) {
							continue;
						}

						$tags[] = array(
							'version'      => $version,
							'release_mode' => $mode,
						);
					}
				}
			}

			if ( ! empty( $tags ) ) {
				set_transient( 'wi_downgrade_premium_tags', $tags, 12 * HOUR_IN_SECONDS );
			} else {
				set_transient( 'wi_downgrade_premium_tags_failed', 1, 10 * MINUTE_IN_SECONDS );
			}

			$memo = $tags;
			return $memo;
		}

		/**
		 * Release mode of the running build: the mode of its tag, or an empty string
		 * when Freemius does not list that version.
		 *
		 * The site entity carries a beta flag, but it is the site's opt-in to beta
		 * releases, not the mode of the installed build (measured 09.11.2026 on
		 * staging and live: both flag beta while running a released build), so it is
		 * not used here.
		 *
		 * @param string $installed Installed version.
		 * @return string 'beta' | 'released' | ''
		 */
		private static function premium_release_mode( $installed ) {
			foreach ( self::premium_tags() as $tag ) {
				if ( 0 === version_compare( $tag['version'], $installed ) ) {
					return $tag['release_mode'];
				}
			}

			return '';
		}

		/**
		 * User-scope Freemius API handle for signed download URLs, or null when no
		 * user is stored.
		 *
		 * @return FS_Api|null
		 */
		private static function premium_api() {
			if ( ! function_exists( 'webinarignition_fs' ) ) {
				return null;
			}
			if ( ! class_exists( 'Freemius' ) || ! class_exists( 'FS_Api' ) ) {
				return null;
			}

			$fs = webinarignition_fs();
			if ( ! is_object( $fs ) || ! method_exists( $fs, 'get_id' ) ) {
				return null;
			}

			$user = $fs->get_user();
			if ( ! is_object( $user ) || empty( $user->id ) || empty( $user->secret_key ) ) {
				$users = Freemius::get_all_users();
				$user  = ( is_array( $users ) && ! empty( $users ) ) ? reset( $users ) : null;
			}

			if ( ! is_object( $user ) || empty( $user->id ) || empty( $user->public_key ) ) {
				return null;
			}

			return FS_Api::instance(
				$fs->get_id(),
				'user',
				$user->id,
				$user->public_key,
				! $fs->is_live(),
				$user->secret_key,
				$fs->get_sdk_version()
			);
		}

		/**
		 * Add the downgrade link to the plugin row of the active copy.
		 *
		 * @param array  $links       Row meta links.
		 * @param string $plugin_file Plugin basename of the row.
		 * @return array
		 */
		public static function row_meta( $links, $plugin_file ) {
			if ( self::plugin_file() !== $plugin_file ) {
				return $links;
			}

			if ( ! self::can_downgrade() ) {
				return $links;
			}

			$channel = self::channel();
			if ( '' === $channel ) {
				return $links;
			}

			$target = self::target( $channel );
			if ( '' === $target ) {
				return $links;
			}

			$links['wi_downgrade'] = sprintf(
				'<a href="%s">%s</a>',
				esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=wi_downgrade' ), 'wi_downgrade' ) ),
				esc_html(
					sprintf(
						/* translators: %s: WebinarIgnition version the click installs. */
						__( 'Downgrade to %s', 'webinar-ignition' ),
						$target
					)
				)
			);

			return $links;
		}

		/**
		 * Handle the downgrade click: permission, nonce, fresh channel and target
		 * (never taken from the request), install, state, redirect.
		 *
		 * @return void
		 */
		public static function handle_downgrade() {
			if ( ! self::can_downgrade() ) {
				wp_die( esc_html__( 'Sorry, you are not allowed to update plugins for this site.', 'webinar-ignition' ) );
			}

			check_admin_referer( 'wi_downgrade' );

			$channel = self::channel();
			$target  = ( '' === $channel ) ? '' : self::pick_target( $channel );

			if ( '' === $channel || '' === $target ) {
				self::redirect( false, 'target' );
			}

			if ( self::floor_blocked( $channel, $target ) ) {
				$floor = new WP_Error( 'wi_downgrade_floor', self::error_message( 'floor' ) );
				self::redirect( false, self::error_detail( $floor ) );
			}

			// The upgrader replaces the whole plugin folder, so this file is gone once
			// the older package sits there. Copy it first, drop it again on failure.
			$state     = self::state();
			$had_state = ( '' !== $state['version'] );
			$shim      = self::drop_shim();
			$result    = self::install( $channel, $target );

			if ( is_wp_error( $result ) ) {
				// Keep a copy that was already there: it carries the paused notice and
				// the resume link for the step before this one.
				if ( $shim && ! $had_state ) {
					self::remove_shim();
				}
				self::redirect( false, self::error_detail( $result ) );
			}

			// Without the must-use copy nothing can show the paused notice or the resume
			// link once the older release is on disk, so the pause is only set when the
			// copy really is in place. Updates then keep running as before.
			if ( $shim ) {
				self::set_state( $target, $channel );
			} else {
				// The older release is on disk, but the pause is missing. The host has
				// to see that as a warning, not as a plain success.
				self::redirect( false, 'shim' );
			}

			if ( function_exists( 'wp_clean_plugins_cache' ) ) {
				wp_clean_plugins_cache( true );
			}
			delete_site_transient( 'update_plugins' );

			self::redirect( true, '' );
		}

		/**
		 * Download and install one older package of the given channel.
		 *
		 * Order matters: the ZIP is fetched first, so a download error leaves the
		 * plugin active. Only then the copy is deactivated, replaced and switched on
		 * again. On any failure the old copy is switched back on, so the request never
		 * ends with WebinarIgnition off.
		 *
		 * @param string $channel 'free' | 'premium'.
		 * @param string $target  Version to install.
		 * @return true|WP_Error
		 */
		private static function install( $channel, $target ) {
			@set_time_limit( 300 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged

			require_once ABSPATH . 'wp-admin/includes/file.php';
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
			require_once ABSPATH . 'wp-admin/includes/misc.php';
			require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
			require_once ABSPATH . 'wp-admin/includes/class-automatic-upgrader-skin.php';

			$plugin_file = self::plugin_file();
			if ( '' === $plugin_file ) {
				return new WP_Error( 'wi_downgrade_install', 'The plugin is not active.' );
			}

			if ( ! WP_Filesystem() ) {
				return new WP_Error( 'wi_downgrade_fs', 'WordPress could not access the file system.' );
			}

			if ( 'free' === $channel ) {
				$url = 'https://downloads.wordpress.org/plugin/webinar-ignition.' . rawurlencode( $target ) . '.zip';
			} else {
				$fs  = function_exists( 'webinarignition_fs' ) ? webinarignition_fs() : null;
				$api = self::premium_api();
				if ( ! is_object( $fs ) || ! $api ) {
					return new WP_Error( 'wi_downgrade_download', 'No Freemius user scope for the premium download.' );
				}
				$url = $api->get_signed_url(
					'/plugins/' . absint( $fs->get_id() ) . '/updates/download.zip?version=' . rawurlencode( $target ) . '&is_premium=true'
				);
			}

			// Download before any state change.
			$tmp = download_url( $url, 300 );
			if ( is_wp_error( $tmp ) ) {
				return new WP_Error( 'wi_downgrade_download', $tmp->get_error_message() );
			}

			$network_wide = is_plugin_active_for_network( $plugin_file );
			deactivate_plugins( $plugin_file, true );

			// Freemius hooks upgrader_source_selection and renames the unpacked folder
			// to the slug it finds in the skin options. Without the hint it leaves the
			// ZIP folder name in place and the install lands in a wrong directory.
			$slug     = ( 'premium' === $channel ) ? 'webinarignition-premium' : 'webinar-ignition';
			$skin     = new Automatic_Upgrader_Skin( array( 'extra' => array( 'slug' => $slug ) ) );
			$upgrader = new Plugin_Upgrader( $skin );
			$result   = $upgrader->install( $tmp, array( 'overwrite_package' => true ) );

			@unlink( $tmp ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged

			if ( is_wp_error( $result ) || true !== $result ) {
				// Put the old copy back: a failed downgrade must not leave the site
				// without the plugin. When the folder is gone this fails, which is
				// expected, and the error text still tells what happened.
				$back = activate_plugin( $plugin_file, '', (bool) $network_wide, true );

				if ( is_wp_error( $back ) ) {
					return new WP_Error( 'wi_downgrade_install', 'The package failed and WebinarIgnition is now deactivated. Install the plugin again from the Plugins screen.' );
				}

				if ( is_wp_error( $result ) ) {
					return new WP_Error( 'wi_downgrade_install', $result->get_error_message() );
				}
				return new WP_Error( 'wi_downgrade_install', 'The package was not installed.' );
			}

			// The installed folder and main file, as the upgrader saw them.
			$installed = $upgrader->plugin_info();
			$installed = is_string( $installed ) ? str_replace( '\\', '/', $installed ) : '';

			if ( '' === $installed || $installed !== $plugin_file ) {
				// Do not activate a package that is not the expected plugin, but do not
				// leave the expected copy off either.
				activate_plugin( $plugin_file, '', (bool) $network_wide, true );
				return new WP_Error( 'wi_downgrade_version', 'The installed package is not the expected plugin.' );
			}

			$activated = activate_plugin( $installed, '', (bool) $network_wide, true );
			if ( is_wp_error( $activated ) ) {
				return new WP_Error( 'wi_downgrade_install', $activated->get_error_message() );
			}

			$data    = get_plugin_data( WP_PLUGIN_DIR . '/' . $installed, false, false );
			$version = isset( $data['Version'] ) ? (string) $data['Version'] : '';

			if ( '' === $version || version_compare( $version, $target, '!=' ) ) {
				return new WP_Error( 'wi_downgrade_version', 'The installed version does not match the target version.' );
			}

			return true;
		}

		/**
		 * Map an install error to the detail code shown in the notice.
		 *
		 * @param mixed $error Error from install().
		 * @return string
		 */
		private static function error_detail( $error ) {
			if ( ! is_wp_error( $error ) ) {
				return 'install';
			}

			$code = (string) $error->get_error_code();
			if ( 'wi_downgrade_fs' === $code ) {
				return 'filesystem';
			}
			if ( 'wi_downgrade_version' === $code ) {
				return 'version';
			}
			if ( 'wi_downgrade_download' === $code ) {
				return 'download';
			}
			if ( 'wi_downgrade_floor' === $code ) {
				return 'floor';
			}

			return 'install';
		}

		/**
		 * Readable line for one detail code.
		 *
		 * @param string $detail Detail code.
		 * @return string
		 */
		private static function error_message( $detail ) {
			switch ( $detail ) {
				case 'target':
					return __( 'The downgrade target could not be determined. No earlier version is available for this channel.', 'webinar-ignition' );
				case 'floor':
					return __( 'This downgrade needs WebinarIgnition 4.18 or newer while the other WebinarIgnition copy is active. Deactivate the other copy first, then try again.', 'webinar-ignition' );
				case 'download':
					return __( 'The older package could not be downloaded.', 'webinar-ignition' );
				case 'filesystem':
					return __( 'WordPress could not access the file system, so nothing was installed.', 'webinar-ignition' );
				case 'version':
					return __( 'The installed version does not match the requested version.', 'webinar-ignition' );
				case 'install':
				default:
					return __( 'The older package could not be installed.', 'webinar-ignition' );
			}
		}

		/**
		 * Current downgrade state.
		 *
		 * @return array{version:string,channel:string,time:int}
		 */
		private static function state() {
			// A network-wide option on purpose: the downgraded folder belongs to the
			// whole network when the plugin is network active, and the update_plugins
			// transient is network-wide too. On a single site this is the normal option.
			$state = get_site_option( 'wi_downgrade_state' );
			$out   = array(
				'version' => '',
				'channel' => '',
				'time'    => 0,
			);

			if ( is_array( $state ) ) {
				$out['version'] = isset( $state['version'] ) ? (string) $state['version'] : '';
				$out['channel'] = isset( $state['channel'] ) ? (string) $state['channel'] : '';
				$out['time']    = isset( $state['time'] ) ? (int) $state['time'] : 0;
			}

			return $out;
		}

		/**
		 * Store the downgrade state so updates stay paused.
		 *
		 * @param string $version Installed version.
		 * @param string $channel Channel of the installed copy.
		 * @return void
		 */
		private static function set_state( $version, $channel ) {
			update_site_option(
				'wi_downgrade_state',
				array(
					'version' => (string) $version,
					'channel' => (string) $channel,
					'time'    => time(),
				)
			);
		}

		/**
		 * Remove the update offer before WordPress or Freemius stores it. Freemius
		 * writes the transient itself, so the write side is the one that has to see
		 * it; the read filter below stays as the second lock.
		 *
		 * @param mixed $value update_plugins transient value.
		 * @return mixed
		 */
		public static function pre_hide_update( $value ) {
			return self::strip_update_offer( $value );
		}

		/**
		 * Remove the update offer for the plugin while a downgrade is active.
		 *
		 * @param mixed $transient update_plugins site transient.
		 * @return mixed
		 */
		public static function hide_update( $transient ) {
			return self::strip_update_offer( $transient );
		}

		/**
		 * Drop the WebinarIgnition entry from a update_plugins transient value.
		 *
		 * @param mixed $value Transient value.
		 * @return mixed
		 */
		private static function strip_update_offer( $value ) {
			if ( ! is_object( $value ) || ! isset( $value->response ) || ! is_array( $value->response ) ) {
				return $value;
			}

			$state = self::state();
			if ( '' === $state['version'] ) {
				return $value;
			}

			$file = self::plugin_file();
			if ( '' !== $file && isset( $value->response[ $file ] ) ) {
				unset( $value->response[ $file ] );
			}

			return $value;
		}

		/**
		 * Keep WordPress from auto-updating the plugin while a downgrade is active.
		 *
		 * @param bool|null $update Whether to update the plugin.
		 * @param object    $item   Plugin update offer.
		 * @return bool|null
		 */
		public static function block_auto_update( $update, $item ) {
			if ( ! is_object( $item ) || ! isset( $item->slug ) ) {
				return $update;
			}

			$state = self::state();
			if ( '' === $state['version'] ) {
				return $update;
			}

			if ( in_array( (string) $item->slug, array( 'webinar-ignition', 'webinarignition-premium' ), true ) ) {
				return false;
			}

			return $update;
		}

		/**
		 * Label for the auto-update column of the plugin row while a downgrade is
		 * active. This is display only: the stored auto_update_plugins option is not
		 * touched, so the host keeps the setting and it applies again after resume.
		 *
		 * @param string $html        Auto-update setting markup of the row.
		 * @param string $plugin_file Plugin basename of the row.
		 * @return string
		 */
		public static function auto_update_html( $html, $plugin_file ) {
			if ( self::plugin_file() !== $plugin_file ) {
				return $html;
			}

			$state = self::state();
			if ( '' === $state['version'] ) {
				return $html;
			}

			return '<span class="wi-downgrade-auto-update">' . esc_html__( 'Updates paused, this site runs an older version', 'webinar-ignition' ) . '</span>';
		}

		/**
		 * Success line after the redirect, the permanent paused notice, and one
		 * readable error line per detail code.
		 *
		 * @return void
		 */
		public static function notice() {
			if ( ! current_user_can( 'update_plugins' ) ) {
				return;
			}

			global $pagenow;
			if ( ! in_array( (string) $pagenow, array( 'plugins.php', 'update-core.php' ), true ) ) {
				return;
			}

			$flag   = ( isset( $_GET['wi_downgrade'] ) && is_string( $_GET['wi_downgrade'] ) ) ? sanitize_key( wp_unslash( $_GET['wi_downgrade'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$detail = ( isset( $_GET['wi_downgrade_detail'] ) && is_string( $_GET['wi_downgrade_detail'] ) ) ? sanitize_key( wp_unslash( $_GET['wi_downgrade_detail'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$state  = self::state();
			// Show the version that is really on disk, not only the one this module
			// installed: a manual package install moves the version on its own.
			$shown = self::installed_version();
			if ( '' === $shown ) {
				$shown = $state['version'];
			}

			if ( 'error' === $flag && 'shim' === $detail ) {
				echo '<div class="notice notice-warning"><p>';
				echo esc_html(
					sprintf(
						/* translators: %s: installed WebinarIgnition version. */
						__( 'WebinarIgnition %s is installed, but the update pause could not be set up on this site, so updates keep running.', 'webinar-ignition' ),
						$shown
					)
				);
				echo '</p></div>';
				return;
			}

			if ( 'error' === $flag ) {
				echo '<div class="notice notice-error"><p>';
				echo esc_html( self::error_message( $detail ) );
				echo '</p></div>';
				return;
			}

			if ( 'ok' === $flag && '' !== $state['version'] ) {
				echo '<div class="notice notice-success is-dismissible"><p>';
				echo esc_html(
					sprintf(
						/* translators: %s: installed WebinarIgnition version. */
						__( 'WebinarIgnition %s is installed.', 'webinar-ignition' ),
						$shown
					)
				);
				echo '</p></div>';
			}

			if ( '' === $state['version'] ) {
				return;
			}

			// admin-post.php exists only in the site admin, also on a network screen,
			// so the form target stays there; the redirect picks the right dashboard.
			$resume_url = wp_nonce_url( admin_url( 'admin-post.php?action=wi_downgrade_resume' ), 'wi_downgrade' );

			echo '<div class="notice notice-warning">';
			echo '<p><strong>';
			echo esc_html(
				sprintf(
					/* translators: %s: installed WebinarIgnition version. */
					__( 'Downgrade active: WebinarIgnition %s. Updates are paused.', 'webinar-ignition' ),
					$shown
				)
			);
			echo '</strong></p>';
			echo '<p><a href="' . esc_url( $resume_url ) . '">' . esc_html__( 'Resume updates', 'webinar-ignition' ) . '</a></p>';

			if ( ! self::shim_exists() ) {
				echo '<p>' . esc_html__( 'The must-use plugins folder is not writable, so only this one step back is possible. Make wp-content/mu-plugins writable to keep the link for the next step.', 'webinar-ignition' ) . '</p>';
			}

			echo '</div>';
		}

		/**
		 * End the downgrade: forget the state, drop the must-use copy, clear the
		 * update cache so WordPress checks again right away.
		 *
		 * @return void
		 */
		public static function handle_resume() {
			if ( ! current_user_can( 'update_plugins' ) ) {
				wp_die( esc_html__( 'Sorry, you are not allowed to update plugins for this site.', 'webinar-ignition' ) );
			}

			check_admin_referer( 'wi_downgrade' );

			delete_site_option( 'wi_downgrade_state' );
			self::remove_shim();
			delete_site_transient( 'update_plugins' );

			wp_safe_redirect( admin_url( 'plugins.php' ) );
			exit;
		}

		/**
		 * Path of the must-use copy, or an empty string when there is no mu-plugins
		 * folder.
		 *
		 * @return string
		 */
		private static function shim_path() {
			if ( ! defined( 'WPMU_PLUGIN_DIR' ) || '' === (string) WPMU_PLUGIN_DIR ) {
				return '';
			}

			return untrailingslashit( (string) WPMU_PLUGIN_DIR ) . '/wi-downgrade-shim.php';
		}

		/**
		 * Whether the must-use copy is in place.
		 *
		 * @return bool
		 */
		private static function shim_exists() {
			$path = self::shim_path();
			return ( '' !== $path && file_exists( $path ) );
		}

		/**
		 * Copy this file into the must-use plugins folder so the button survives a
		 * downgrade below the first release that carries it.
		 *
		 * @return bool True when the copy is in place.
		 */
		public static function drop_shim() {
			$target = self::shim_path();
			if ( '' === $target ) {
				return false;
			}

			if ( wp_normalize_path( __FILE__ ) === wp_normalize_path( $target ) ) {
				return true;
			}

			$folder = dirname( $target );
			if ( ! is_dir( $folder ) && function_exists( 'wp_mkdir_p' ) ) {
				wp_mkdir_p( $folder );
			}
			if ( ! is_dir( $folder ) || ! is_writable( $folder ) ) {
				return false;
			}

			return (bool) @copy( __FILE__, $target ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		}

		/**
		 * Delete the must-use copy.
		 *
		 * @return void
		 */
		public static function remove_shim() {
			$target = self::shim_path();
			if ( '' === $target ) {
				return;
			}

			if ( file_exists( $target ) ) {
				@unlink( $target ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			}
		}

		/**
		 * Admin URL for the current admin context: the network admin on a network
		 * screen, the site admin everywhere else, so a notice and its resume link
		 * stay in the same dashboard.
		 *
		 * @param string $path Path below wp-admin, query string included.
		 * @return string
		 */
		private static function admin_url_for_context( $path ) {
			if ( is_network_admin() ) {
				return network_admin_url( $path );
			}

			// The plugin row of a network active copy lives in the network admin, so
			// the redirect belongs there even when the request itself ran in the
			// site admin (admin-post.php has no network counterpart).
			if ( is_multisite() ) {
				$file = self::plugin_file();
				if ( '' !== $file && is_plugin_active_for_network( $file ) ) {
					return network_admin_url( $path );
				}
			}

			return admin_url( $path );
		}

		/**
		 * Redirect back to Plugins with the result, then stop.
		 *
		 * @param bool   $ok     Whether the downgrade worked.
		 * @param string $detail Detail code for the error notice.
		 * @return void
		 */
		private static function redirect( $ok, $detail ) {
			$args = array( 'wi_downgrade' => $ok ? 'ok' : 'error' );
			if ( ! $ok && '' !== $detail ) {
				$args['wi_downgrade_detail'] = $detail;
			}

			wp_safe_redirect( add_query_arg( $args, self::admin_url_for_context( 'plugins.php' ) ) );
			exit;
		}
	}
}

WI_Downgrade::boot();
