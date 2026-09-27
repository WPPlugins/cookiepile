<?php
/**
 * Consent log: one row per choice, stored on this site only.
 *
 * Stored: a random consent ID (also kept in the visitor's cookie, so a visitor can quote it), the
 * choice, the categories, the consent version, the time, a two-letter region when known, the
 * browser family and a salted hash of a shortened IP address. Never the raw IP. Nothing leaves the
 * site.
 *
 * @package CookiePile
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Consent log.
 */
class CookiePile_Log {

	const DB_VERSION = '1';

	/**
	 * Table name.
	 *
	 * @return string
	 */
	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'cookiepile_consent_log';
	}

	/**
	 * Hook in.
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_action( 'cookiepile_daily', array( __CLASS__, 'prune' ) );
		if ( get_option( 'cookiepile_db_version' ) !== self::DB_VERSION ) {
			self::install();
		}
	}

	/**
	 * Create or update the table.
	 */
	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$table   = self::table();
		$charset = $wpdb->get_charset_collate();
		$sql     = "CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			consent_id varchar(64) NOT NULL DEFAULT '',
			created_at datetime NOT NULL,
			choice varchar(20) NOT NULL DEFAULT '',
			categories varchar(255) NOT NULL DEFAULT '',
			policy_version int(11) NOT NULL DEFAULT 1,
			region varchar(8) NOT NULL DEFAULT '',
			ip_hash char(64) NOT NULL DEFAULT '',
			ua_family varchar(32) NOT NULL DEFAULT '',
			PRIMARY KEY  (id),
			KEY consent_id (consent_id),
			KEY created_at (created_at)
		) {$charset};";
		dbDelta( $sql );
		update_option( 'cookiepile_db_version', self::DB_VERSION, false );
	}

	/**
	 * REST routes.
	 */
	public static function routes() {
		register_rest_route(
			'cookiepile/v1',
			'/consent',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'record' ),
				// Public by design: visitors are anonymous. Input is validated and rate limited below.
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * Salted hash of a shortened IP address (last IPv4 octet or last 80 IPv6 bits dropped).
	 *
	 * @return string
	 */
	public static function ip_hash() {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		if ( filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) ) {
			$ip = preg_replace( '/\.\d+$/', '.0', $ip );
		} elseif ( filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 ) ) {
			$packed = inet_pton( $ip );
			$ip     = inet_ntop( substr( $packed, 0, 6 ) . str_repeat( "\0", 10 ) );
		} else {
			$ip = '';
		}
		return '' === $ip ? '' : hash_hmac( 'sha256', $ip, wp_salt( 'auth' ) );
	}

	/**
	 * Browser family only, never the full user agent.
	 *
	 * @return string
	 */
	private static function ua_family() {
		$ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
		foreach ( array( 'Edg' => 'Edge', 'OPR' => 'Opera', 'SamsungBrowser' => 'Samsung', 'Firefox' => 'Firefox', 'Chrome' => 'Chrome', 'Safari' => 'Safari' ) as $needle => $name ) {
			if ( false !== strpos( $ua, $needle ) ) {
				return $name;
			}
		}
		return 'Other';
	}

	/**
	 * REST callback: record one choice.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function record( $request ) {
		if ( ! CookiePile_Settings::get( 'log.enabled', 1 ) ) {
			return new WP_REST_Response( array( 'ok' => true ), 200 );
		}
		$body = $request->get_json_params();
		if ( ! is_array( $body ) || strlen( (string) $request->get_body() ) > 1024 ) {
			return new WP_Error( 'cookiepile_bad', 'Bad request', array( 'status' => 400 ) );
		}
		$id     = isset( $body['id'] ) ? (string) $body['id'] : '';
		$choice = isset( $body['choice'] ) ? (string) $body['choice'] : '';
		if ( ! preg_match( '/^[a-f0-9-]{16,64}$/i', $id ) || ! in_array( $choice, array( 'accept_all', 'reject_all', 'custom' ), true ) ) {
			return new WP_Error( 'cookiepile_bad', 'Bad request', array( 'status' => 400 ) );
		}
		$cats = array();
		foreach ( array( 'preferences', 'statistics', 'marketing' ) as $cat ) {
			$cats[ $cat ] = ! empty( $body['c'][ $cat ] ) ? 1 : 0;
		}
		$hash = self::ip_hash();
		// Rate limit: 20 writes per minute per shortened IP.
		$key   = 'cookiepile_rl_' . substr( $hash ? $hash : 'none', 0, 20 );
		$count = (int) get_transient( $key );
		if ( $count >= 20 ) {
			return new WP_Error( 'cookiepile_rate', 'Too many requests', array( 'status' => 429 ) );
		}
		set_transient( $key, $count + 1, MINUTE_IN_SECONDS );

		global $wpdb;
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- custom table, write-only.
			self::table(),
			array(
				'consent_id'     => $id,
				'created_at'     => current_time( 'mysql', true ),
				'choice'         => $choice,
				'categories'     => wp_json_encode( $cats ),
				'policy_version' => isset( $body['v'] ) ? absint( $body['v'] ) : 1,
				/**
				 * Filter the two-letter region stored with a consent (empty when unknown).
				 *
				 * @param string $region Region.
				 */
				'region'         => substr( sanitize_key( apply_filters( 'cookiepile_log_region', '' ) ), 0, 8 ),
				'ip_hash'        => $hash,
				'ua_family'      => self::ua_family(),
			),
			array( '%s', '%s', '%s', '%s', '%d', '%s', '%s', '%s' )
		);
		return new WP_REST_Response( array( 'ok' => true ), 201 );
	}

	/**
	 * Delete entries older than the retention period.
	 */
	public static function prune() {
		global $wpdb;
		$days   = max( 30, (int) CookiePile_Settings::get( 'log.retention_days', 365 ) );
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE created_at < %s', self::table(), $cutoff ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table maintenance.
	}

	/**
	 * Recent rows for the admin list.
	 *
	 * @param int    $limit     Limit.
	 * @param int    $offset    Offset.
	 * @param string $search_id Optional exact consent ID.
	 * @return array
	 */
	public static function rows( $limit = 50, $offset = 0, $search_id = '' ) {
		global $wpdb;
		if ( '' !== $search_id ) {
			return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE consent_id = %s ORDER BY id DESC LIMIT %d', self::table(), $search_id, $limit ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- admin read of custom table.
		}
		return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY id DESC LIMIT %d OFFSET %d', self::table(), $limit, $offset ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- admin read of custom table.
	}

	/**
	 * Total rows.
	 *
	 * @return int
	 */
	public static function count() {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', self::table() ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- admin read of custom table.
	}
}
