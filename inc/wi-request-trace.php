<?php
/**
 * WI Request Trace — staging-only request profiler (WI_TRACE in wp-config).
 *
 * Logs one JSON line per HTTP request under uploads/wi-trace/{session}.jsonl
 *
 * @package WebinarIgnition
 * @since   4.12.150
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'WI_TRACE' ) || ! WI_TRACE ) {
	return;
}

/**
 * Request trace logger (gated by WI_TRACE).
 */
final class WI_Request_Trace {

	const COOKIE_NAME = 'wi_trace_session';

	/**
	 * @var float
	 */
	private static $started_at = 0.0;

	/**
	 * @var string
	 */
	private static $session_id = '';

	/**
	 * @var string
	 */
	private static $template_path = '';

	/**
	 * @var array<int, array<string, mixed>>
	 */
	private static $markers = array();

	/**
	 * @var array<string, int>
	 */
	private static $nopriv_hits = array();

	/**
	 * Bootstrap hooks.
	 */
	public static function init() {
		if ( self::$started_at > 0 ) {
			return;
		}
		self::$started_at = microtime( true );
		self::$session_id = self::resolve_session_id();
		self::maybe_set_session_cookie();
		self::ensure_log_dir();

		add_filter( 'template_include', array( __CLASS__, 'capture_template_include' ), 99999 );
		add_action( 'init', array( __CLASS__, 'maybe_log_nopriv_ajax_action' ), 0 );
		add_action( 'wp_ajax_webinarignition_create', array( __CLASS__, 'marker_create' ), 0 );
		add_action( 'wp_ajax_webinarignition_edit', array( __CLASS__, 'marker_edit' ), 0 );
		add_action( 'wp_ajax_webinarignition_add_lead', array( __CLASS__, 'marker_add_lead' ), 0 );
		add_action( 'wp_ajax_nopriv_webinarignition_add_lead', array( __CLASS__, 'marker_add_lead' ), 0 );
		add_action( 'shutdown', array( __CLASS__, 'log_request' ), 9999 );
		if ( is_admin() ) {
			add_action( 'admin_notices', array( __CLASS__, 'admin_notice_session' ) );
		}
	}

	/**
	 * @param string $template Template path.
	 * @return string
	 */
	public static function capture_template_include( $template ) {
		self::$template_path = is_string( $template ) ? $template : '';
		return $template;
	}

	/**
	 * @return void
	 */
	public static function marker_create() {
		self::add_marker( 'webinarignition_create' );
	}

	/**
	 * @return void
	 */
	public static function marker_edit() {
		self::add_marker( 'webinarignition_edit' );
	}

	/**
	 * @return void
	 */
	public static function marker_add_lead() {
		self::add_marker( 'webinarignition_add_lead' );
	}

	/**
	 * Generic counter for every wp_ajax_nopriv_* action, so high-traffic webinar-room
	 * endpoints (heartbeat/poll/track_*) show up without hardcoding each action name.
	 * Hooked on 'init' priority 0 — runs before admin-ajax.php dispatches the nopriv
	 * action, and only ever calls error_log(), never echo/print, so it cannot corrupt
	 * a JSON ajax response body.
	 *
	 * @return void
	 */
	public static function maybe_log_nopriv_ajax_action() {
		if ( ! defined( 'DOING_AJAX' ) || ! DOING_AJAX || is_user_logged_in() ) {
			return;
		}
		if ( empty( $_REQUEST['action'] ) ) {
			return;
		}
		$action = sanitize_key( (string) wp_unslash( $_REQUEST['action'] ) );
		if ( '' === $action ) {
			return;
		}
		self::$nopriv_hits[ $action ] = isset( self::$nopriv_hits[ $action ] ) ? self::$nopriv_hits[ $action ] + 1 : 1;
		self::add_marker( 'nopriv:' . $action );
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
		error_log( sprintf( '[WI_TRACE] nopriv_ajax session=%s action=%s hits=%d', self::$session_id, $action, self::$nopriv_hits[ $action ] ) );
	}

	/**
	 * @param string $name Marker name.
	 * @return void
	 */
	private static function add_marker( $name ) {
		self::$markers[] = array(
			'name' => $name,
			'at_ms' => (int) round( ( microtime( true ) - self::$started_at ) * 1000 ),
		);
	}

	/**
	 * @return string
	 */
	public static function admin_notice_session() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$sid = self::$session_id;
		if ( '' === $sid ) {
			return;
		}
		$new_url = add_query_arg( 'wi_trace_new', '1' );
		echo '<div class="notice notice-info"><p><strong>WI Trace:</strong> <code>' . esc_html( $sid ) . '</code> — TN Inkognito: <code>?wi_trace_session=' . esc_attr( $sid ) . '</code> — <a href="' . esc_url( $new_url ) . '">' . esc_html__( 'New trace session', 'webinar-ignition' ) . '</a></p></div>';
	}

	/**
	 * @return string
	 */
	public static function get_session_id() {
		return self::$session_id;
	}

	/**
	 * @return void
	 */
	public static function log_request() {
		if ( self::$started_at <= 0 ) {
			return;
		}

		global $wpdb;

		$duration_ms = (int) round( ( microtime( true ) - self::$started_at ) * 1000 );
		$uri         = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : '';
		$method      = isset( $_SERVER['REQUEST_METHOD'] ) ? (string) $_SERVER['REQUEST_METHOD'] : 'GET';
		$is_ajax     = ( defined( 'DOING_AJAX' ) && DOING_AJAX );
		$ajax_action = '';

		if ( $is_ajax && isset( $_REQUEST['action'] ) ) {
			$ajax_action = sanitize_key( (string) wp_unslash( $_REQUEST['action'] ) );
		}

		$event = array(
			'ts'             => gmdate( 'c' ),
			'session'        => self::$session_id,
			'uri'            => self::mask_sensitive_string( $uri ),
			'method'         => $method,
			'is_ajax'        => $is_ajax,
			'ajax_action'    => $ajax_action,
			'duration_ms'    => $duration_ms,
			'num_queries'    => isset( $wpdb->num_queries ) ? (int) $wpdb->num_queries : 0,
			'memory_peak_mb' => (int) round( memory_get_peak_usage( true ) / 1048576 ),
			'template'       => self::rel_plugin_path( self::$template_path ),
			'markers'        => self::$markers,
			'nopriv_hits'    => self::$nopriv_hits,
			'included_files' => self::plugin_included_files(),
			'slow_queries'   => self::slow_queries_top5(),
		);

		$path = self::log_file_path();
		if ( '' === $path ) {
			return;
		}

		$line = wp_json_encode( $event );
		if ( ! is_string( $line ) ) {
			return;
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		@file_put_contents( $path, $line . "\n", FILE_APPEND | LOCK_EX );
	}

	/**
	 * @return string
	 */
	private static function resolve_session_id() {
		if ( is_admin() && isset( $_GET['wi_trace_new'] ) && '1' === (string) wp_unslash( $_GET['wi_trace_new'] ) && current_user_can( 'manage_options' ) ) {
			return self::generate_session_id();
		}

		if ( isset( $_GET['wi_trace_session'] ) ) {
			$from_get = self::sanitize_session_id( (string) wp_unslash( $_GET['wi_trace_session'] ) );
			if ( self::is_valid_session_id( $from_get ) ) {
				return $from_get;
			}
		}

		if ( isset( $_COOKIE[ self::COOKIE_NAME ] ) ) {
			$from_cookie = self::sanitize_session_id( (string) wp_unslash( $_COOKIE[ self::COOKIE_NAME ] ) );
			if ( self::is_valid_session_id( $from_cookie ) ) {
				return $from_cookie;
			}
		}

		return self::generate_session_id();
	}

	/**
	 * @return string
	 */
	private static function generate_session_id() {
		return 'wi_trace_' . gmdate( 'Ymd_His' ) . '_' . strtolower( wp_generate_password( 6, false, false ) );
	}

	/**
	 * @param string $id Session id.
	 * @return string
	 */
	private static function sanitize_session_id( $id ) {
		$id = preg_replace( '/[^a-zA-Z0-9_]/', '', (string) $id );
		return is_string( $id ) ? $id : '';
	}

	/**
	 * @param string $id Session id.
	 * @return bool
	 */
	private static function is_valid_session_id( $id ) {
		return (bool) preg_match( '/^wi_trace_[0-9]{8}_[0-9]{6}_[a-z0-9]{6}$/', $id );
	}

	/**
	 * @return void
	 */
	private static function maybe_set_session_cookie() {
		if ( headers_sent() ) {
			return;
		}
		if ( isset( $_COOKIE[ self::COOKIE_NAME ] ) && self::sanitize_session_id( (string) wp_unslash( $_COOKIE[ self::COOKIE_NAME ] ) ) === self::$session_id ) {
			return;
		}
		setcookie(
			self::COOKIE_NAME,
			self::$session_id,
			time() + DAY_IN_SECONDS,
			COOKIEPATH ? COOKIEPATH : '/',
			COOKIE_DOMAIN,
			is_ssl(),
			true
		);
	}

	/**
	 * @return void
	 */
	private static function ensure_log_dir() {
		$dir = self::log_dir();
		if ( '' === $dir ) {
			return;
		}
		if ( ! is_dir( $dir ) ) {
			wp_mkdir_p( $dir );
		}
		self::maybe_write_htaccess( $dir );
	}

	/**
	 * @param string $dir Directory path.
	 * @return void
	 */
	private static function maybe_write_htaccess( $dir ) {
		if ( '' === $dir || ! is_dir( $dir ) ) {
			return;
		}
		$file = trailingslashit( $dir ) . '.htaccess';
		if ( file_exists( $file ) ) {
			return;
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		@file_put_contents( $file, "Deny from all\n" );
	}

	/**
	 * @return string
	 */
	private static function log_dir() {
		$upload = wp_upload_dir();
		if ( ! empty( $upload['error'] ) ) {
			return '';
		}
		return trailingslashit( $upload['basedir'] ) . 'wi-trace';
	}

	/**
	 * @return string
	 */
	private static function log_file_path() {
		$dir = self::log_dir();
		if ( '' === $dir ) {
			return '';
		}
		return trailingslashit( $dir ) . self::$session_id . '.jsonl';
	}

	/**
	 * @return array<int, string>
	 */
	private static function plugin_included_files() {
		$out    = array();
		$needle = 'webinarignition-premium';
		$files  = get_included_files();
		foreach ( $files as $file ) {
			$pos = strpos( $file, $needle );
			if ( false === $pos ) {
				continue;
			}
			$rel = substr( $file, $pos + strlen( $needle ) + 1 );
			$rel = str_replace( '\\', '/', $rel );
			$out[] = $rel;
		}
		sort( $out );
		return array_values( array_unique( $out ) );
	}

	/**
	 * @param string $path Absolute path.
	 * @return string
	 */
	private static function rel_plugin_path( $path ) {
		if ( '' === $path ) {
			return '';
		}
		$needle = 'webinarignition-premium';
		$pos    = strpos( $path, $needle );
		if ( false === $pos ) {
			return basename( $path );
		}
		return substr( $path, $pos + strlen( $needle ) + 1 );
	}

	/**
	 * @return array<int, array<string, mixed>>
	 */
	private static function slow_queries_top5() {
		global $wpdb;
		if ( ! defined( 'SAVEQUERIES' ) || ! SAVEQUERIES || empty( $wpdb->queries ) || ! is_array( $wpdb->queries ) ) {
			return array();
		}

		$rows = array();
		foreach ( $wpdb->queries as $row ) {
			if ( ! is_array( $row ) || count( $row ) < 2 ) {
				continue;
			}
			$sql = isset( $row[0] ) ? (string) $row[0] : '';
			$sec = isset( $row[1] ) ? (float) $row[1] : 0.0;
			$rows[] = array(
				'time_ms' => (int) round( $sec * 1000 ),
				'sql'     => self::mask_sensitive_string( self::truncate_sql( $sql ) ),
			);
		}

		usort(
			$rows,
			static function ( $a, $b ) {
				return (int) $b['time_ms'] <=> (int) $a['time_ms'];
			}
		);

		return array_slice( $rows, 0, 5 );
	}

	/**
	 * @param string $sql SQL string.
	 * @return string
	 */
	private static function truncate_sql( $sql ) {
		$sql = preg_replace( '/\s+/', ' ', trim( $sql ) );
		if ( ! is_string( $sql ) ) {
			return '';
		}
		if ( strlen( $sql ) <= 500 ) {
			return $sql;
		}
		return substr( $sql, 0, 500 ) . '…';
	}

	/**
	 * @param string $value Raw value.
	 * @return string
	 */
	private static function mask_sensitive_string( $value ) {
		if ( '' === $value ) {
			return '';
		}
		$value = preg_replace( '/\blid=[a-f0-9]{20,64}/i', 'lid=***', $value );
		$value = preg_replace( '/[a-zA-Z0-9._%+-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,}/', '***@***', $value );
		return is_string( $value ) ? $value : '';
	}
}

WI_Request_Trace::init();
