<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WiPluginVersion — single source of truth for installed WI version, edition, and updates.
 *
 * Uses the same signals as wp-admin Updates and Freemius Account (get_plugins header,
 * update_plugins transient, Freemius get_update). Preflight may refresh remotely (~250ms).
 */
class WiPluginVersion {

	/**
	 * @return string
	 */
	public static function basename() {
		if ( defined( 'WEBINARIGNITION_PLUGIN_BASENAME' ) ) {
			return (string) WEBINARIGNITION_PLUGIN_BASENAME;
		}
		if ( class_exists( 'Webinarignition' ) && method_exists( 'Webinarignition', 'webinarignition_get_plugin_basename' ) ) {
			return (string) Webinarignition::webinarignition_get_plugin_basename();
		}
		if ( defined( 'WEBINARIGNITION_PLUGIN_FILE' ) ) {
			return plugin_basename( WEBINARIGNITION_PLUGIN_FILE );
		}
		return 'webinarignition-premium/webinarignition.php';
	}

	/**
	 * Installed version from the plugin file header (matches Updates screen).
	 *
	 * @return string
	 */
	public static function installed_version() {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$basename = self::basename();
		$all      = get_plugins();
		if ( isset( $all[ $basename ]['Version'] ) && '' !== (string) $all[ $basename ]['Version'] ) {
			return (string) $all[ $basename ]['Version'];
		}
		foreach ( array( 'webinarignition-premium/webinarignition.php', 'webinar-ignition/webinarignition.php', 'webinarignition/webinarignition.php' ) as $fallback ) {
			if ( isset( $all[ $fallback ]['Version'] ) && '' !== (string) $all[ $fallback ]['Version'] ) {
				return (string) $all[ $fallback ]['Version'];
			}
		}
		if ( defined( 'WEBINARIGNITION_VERSION' ) ) {
			return (string) WEBINARIGNITION_VERSION;
		}
		return '';
	}

	/**
	 * @return array{tier:string,plan:string,build:string,is_premium_build:bool}
	 */
	public static function edition() {
		$is_premium_build = function_exists( 'webinarignition_fs' ) && webinarignition_fs()->is__premium_only();

		if ( ! $is_premium_build ) {
			return array(
				'tier'              => __( 'Free', 'webinar-ignition' ),
				'plan'              => __( 'WordPress.org', 'webinar-ignition' ),
				'build'             => 'wporg',
				'is_premium_build'  => false,
			);
		}

		$plan_title = '';
		$is_paid    = false;
		$is_trial   = false;

		if ( function_exists( 'webinarignition_fs' ) ) {
			$is_paid  = webinarignition_fs()->is_paying();
			$is_trial = webinarignition_fs()->is_trial();
			$plan_title = (string) webinarignition_fs()->get_plan_title();
		}

		if ( class_exists( 'WebinarignitionLicense' ) ) {
			$level = WebinarignitionLicense::webinarignition_get_license_level();
			if ( is_object( $level ) ) {
				if ( ! empty( $level->title ) ) {
					$plan_title = (string) $level->title;
				}
				if ( isset( $level->switch ) && 'free' !== $level->switch ) {
					$is_paid = true;
				}
				if ( ! empty( $level->is_paying ) ) {
					$is_paid = true;
				}
				if ( ! empty( $level->is_trial ) ) {
					$is_trial = true;
				}
			}
		}

		if ( $is_paid || $is_trial ) {
			if ( $is_trial && '' !== $plan_title ) {
				$plan_title .= ' (' . __( 'trial', 'webinar-ignition' ) . ')';
			} elseif ( $is_trial ) {
				$plan_title = __( 'trial', 'webinar-ignition' );
			}
			return array(
				'tier'             => __( 'Paid', 'webinar-ignition' ),
				'plan'             => $plan_title,
				'build'            => 'premium',
				'is_premium_build' => true,
			);
		}

		return array(
			'tier'             => __( 'Free', 'webinar-ignition' ),
			'plan'             => __( 'Premium build', 'webinar-ignition' ),
			'build'            => 'premium',
			'is_premium_build' => true,
		);
	}

	/**
	 * @return array<int,string>
	 */
	private static function basename_candidates() {
		$basename         = self::basename();
		$edition          = self::edition();
		$is_premium_build = ! empty( $edition['is_premium_build'] );
		return array_values(
			array_unique(
				array_filter(
					array(
						$basename,
						$is_premium_build ? 'webinarignition-premium/webinarignition.php' : 'webinar-ignition/webinarignition.php',
						'webinarignition/webinarignition.php',
					)
				)
			)
		);
	}

	/**
	 * Resolve installed vs latest version (Updates screen + Freemius Account parity).
	 *
	 * @param bool $refresh_remote When true, Freemius/wp.org may refresh (~250ms on premium).
	 * @return array<string,mixed>
	 */
	public static function resolve( $refresh_remote = true ) {
		$current          = self::installed_version();
		$edition          = self::edition();
		$is_premium_build = ! empty( $edition['is_premium_build'] );
		$latest           = '';
		$channel          = 'unknown';
		$update_available = false;
		$latest_unknown   = false;
		$update_url       = admin_url( 'plugins.php' );
		$basename         = self::basename();

		if ( ! function_exists( 'get_plugin_updates' ) ) {
			require_once ABSPATH . 'wp-admin/includes/update.php';
		}

		$update_plugins = get_site_transient( 'update_plugins' );
		$candidates     = self::basename_candidates();

		if ( is_object( $update_plugins ) && ! empty( $update_plugins->response ) && is_array( $update_plugins->response ) ) {
			foreach ( $candidates as $file ) {
				if ( ! isset( $update_plugins->response[ $file ] ) ) {
					continue;
				}
				$entry = $update_plugins->response[ $file ];
				if ( ! is_object( $entry ) || empty( $entry->new_version ) ) {
					continue;
				}
				$latest  = (string) $entry->new_version;
				$channel = $is_premium_build ? 'freemius' : 'wporg';
				if ( '' !== $current && version_compare( $current, $latest, '<' ) ) {
					$update_available = true;
					$update_url       = admin_url( 'update-core.php' );
				}
				break;
			}
		}

		if ( $is_premium_build && $refresh_remote && function_exists( 'webinarignition_fs' ) ) {
			$fs_update = webinarignition_fs()->get_update( false, true );
			if ( is_object( $fs_update ) && ! empty( $fs_update->version ) ) {
				$fs_latest = (string) $fs_update->version;
				if ( '' === $latest || version_compare( $fs_latest, $latest, '>' ) ) {
					$latest  = $fs_latest;
					$channel = 'freemius';
				}
				if ( '' !== $current && version_compare( $current, $fs_latest, '<' ) ) {
					$update_available = true;
					$update_url       = admin_url( 'update-core.php' );
				}
			}
		}

		if ( ! $is_premium_build && $refresh_remote && function_exists( 'get_latest_plugin_version_from_wporg' ) ) {
			$org_latest = get_latest_plugin_version_from_wporg( 'webinar-ignition' );
			if ( $org_latest ) {
				$org_latest = (string) $org_latest;
				if ( '' === $latest || version_compare( $org_latest, $latest, '>' ) ) {
					$latest  = $org_latest;
					$channel = 'wporg';
				}
				if ( '' !== $current && version_compare( $current, $org_latest, '<' ) ) {
					$update_available = true;
					$update_url       = admin_url( 'update-core.php' );
				}
			}
		}

		if ( ! $update_available && '' !== $latest && '' !== $current && version_compare( $current, $latest, '<' ) ) {
			$update_available = true;
			$update_url       = admin_url( 'update-core.php' );
		}

		if ( ! $update_available && '' === $latest ) {
			if ( $refresh_remote && '' !== $current ) {
				$latest = $current;
				if ( 'unknown' === $channel ) {
					$channel = $is_premium_build ? 'freemius' : 'wporg';
				}
			} elseif ( '' !== $current ) {
				$latest = $current;
				if ( 'unknown' === $channel ) {
					$channel = $is_premium_build ? 'freemius' : 'wporg';
				}
			} else {
				$latest_unknown = true;
			}
		}

		if ( ! $update_available && '' !== $current ) {
			if ( '' === $latest || version_compare( $current, $latest, '>=' ) ) {
				$latest = $current;
			}
		}

		return array(
			'current'          => $current,
			'latest'           => $latest,
			'latest_unknown'   => $latest_unknown,
			'update_available' => $update_available,
			'update_url'       => $update_url,
			'channel'          => $channel,
			'edition'          => $edition,
			'basename'         => $basename,
		);
	}

	/**
	 * @param bool $refresh_remote
	 * @return string
	 */
	public static function edition_display( $refresh_remote = false ) {
		unset( $refresh_remote );
		$edition = self::edition();
		$out     = $edition['tier'];
		if ( ! empty( $edition['plan'] ) ) {
			$out .= ' (' . $edition['plan'] . ')';
		}
		return $out;
	}
}
