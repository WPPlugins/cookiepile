<?php
/**
 * Known-service database: loads data/services.json and matches scripts, iframes, hosts and cookies.
 *
 * The database ships with the plugin and is updated with plugin releases. Nothing is fetched from
 * a remote server.
 *
 * @package CookiePile
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Service matcher.
 */
class CookiePile_Services {

	/**
	 * Loaded services.
	 *
	 * @var array|null
	 */
	private static $services = null;

	/**
	 * All services, including ones the site owner added.
	 *
	 * @return array
	 */
	public static function all() {
		if ( null !== self::$services ) {
			return self::$services;
		}
		$list = array();
		$file = COOKIEPILE_DIR . 'data/services.json';
		if ( file_exists( $file ) ) {
			$data = json_decode( (string) file_get_contents( $file ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local bundled file.
			if ( is_array( $data ) && isset( $data['services'] ) && is_array( $data['services'] ) ) {
				$list = $data['services'];
			}
		}
		foreach ( self::custom() as $custom ) {
			$list[] = $custom;
		}
		/**
		 * Filter the service list.
		 *
		 * @param array $list Services.
		 */
		self::$services = apply_filters( 'cookiepile_services', $list );
		return self::$services;
	}

	/**
	 * Services added by the site owner through the structured form (never free-form code).
	 *
	 * @return array
	 */
	public static function custom() {
		$saved = get_option( 'cookiepile_custom_services', array() );
		return is_array( $saved ) ? $saved : array();
	}

	/**
	 * Add or replace a custom service from structured input.
	 *
	 * @param array $in Raw input (unslashed).
	 * @return true|WP_Error
	 */
	public static function save_custom( $in ) {
		$name     = sanitize_text_field( isset( $in['name'] ) ? $in['name'] : '' );
		$category = sanitize_key( isset( $in['category'] ) ? $in['category'] : '' );
		$pattern  = trim( sanitize_text_field( isset( $in['pattern'] ) ? $in['pattern'] : '' ) );
		$cookies  = sanitize_text_field( isset( $in['cookies'] ) ? $in['cookies'] : '' );
		if ( '' === $name || '' === $pattern ) {
			return new WP_Error( 'cookiepile_missing', __( 'A name and a script address pattern are required.', 'cookiepile' ) );
		}
		if ( ! in_array( $category, array( 'preferences', 'statistics', 'marketing' ), true ) ) {
			return new WP_Error( 'cookiepile_category', __( 'Choose a category.', 'cookiepile' ) );
		}
		// A pattern is a piece of a URL, for example "cdn.example.com/track.js". No spaces, no markup.
		if ( ! preg_match( '#^[A-Za-z0-9._~:/?&=%+\-]{4,200}$#', $pattern ) ) {
			return new WP_Error( 'cookiepile_pattern', __( 'The pattern must be part of a script address, for example cdn.example.com/track.js.', 'cookiepile' ) );
		}
		$cookie_list = array();
		foreach ( array_filter( array_map( 'trim', explode( ',', $cookies ) ) ) as $cookie ) {
			if ( preg_match( '/^[A-Za-z0-9_\-.]{1,80}$/', $cookie ) ) {
				$cookie_list[] = '^' . preg_quote( $cookie, '/' );
			}
		}
		$list   = self::custom();
		$id     = 'custom-' . substr( md5( strtolower( $name ) ), 0, 8 );
		$list   = array_values( array_filter( $list, function ( $s ) use ( $id ) { return $s['id'] !== $id; } ) );
		$list[] = array(
			'id'       => $id,
			'name'     => $name,
			'vendor'   => $name,
			'category' => $category,
			'signal'   => null,
			'src'      => array( $pattern ),
			'inline'   => array( $pattern ),
			'iframe'   => array(),
			'hosts'    => array( preg_replace( '#/.*$#', '', $pattern ) ),
			'cookies'  => $cookie_list,
			'privacy'  => '',
			'custom'   => true,
		);
		update_option( 'cookiepile_custom_services', array_slice( $list, 0, 100 ), false );
		self::$services = null;
		return true;
	}

	/**
	 * Remove a custom service.
	 *
	 * @param string $id Service id.
	 */
	public static function delete_custom( $id ) {
		$list = array_values(
			array_filter(
				self::custom(),
				function ( $s ) use ( $id ) {
					return $s['id'] !== $id;
				}
			)
		);
		update_option( 'cookiepile_custom_services', $list, false );
		self::$services = null;
	}

	/**
	 * Match a script by its src or inline body.
	 *
	 * @param string $src    Script src (may be empty).
	 * @param string $inline Inline body (may be empty).
	 * @return array|null Service.
	 */
	public static function match_script( $src, $inline ) {
		foreach ( self::all() as $service ) {
			if ( '' !== $src && ! empty( $service['src'] ) ) {
				foreach ( $service['src'] as $needle ) {
					if ( '' !== $needle && false !== stripos( $src, $needle ) ) {
						return $service;
					}
				}
			}
			if ( '' !== $inline && ! empty( $service['inline'] ) ) {
				foreach ( $service['inline'] as $needle ) {
					if ( '' !== $needle && false !== strpos( $inline, $needle ) ) {
						return $service;
					}
				}
			}
		}
		return null;
	}

	/**
	 * Match an iframe src.
	 *
	 * @param string $src Iframe src.
	 * @return array|null
	 */
	public static function match_iframe( $src ) {
		foreach ( self::all() as $service ) {
			if ( empty( $service['iframe'] ) ) {
				continue;
			}
			foreach ( $service['iframe'] as $needle ) {
				if ( '' !== $needle && false !== stripos( $src, $needle ) ) {
					return $service;
				}
			}
		}
		return null;
	}

	/**
	 * Compact list for the browser (diagnostics and scanner): id, name, category, hosts, cookie regexes.
	 *
	 * @return array
	 */
	public static function for_js() {
		$out = array();
		foreach ( self::all() as $s ) {
			$out[] = array(
				'id'       => $s['id'],
				'name'     => $s['name'],
				'vendor'   => isset( $s['vendor'] ) ? $s['vendor'] : '',
				'category' => $s['category'],
				'signal'   => isset( $s['signal'] ) ? $s['signal'] : null,
				'hosts'    => isset( $s['hosts'] ) ? array_values( $s['hosts'] ) : array(),
				'cookies'  => isset( $s['cookies'] ) ? array_values( $s['cookies'] ) : array(),
			);
		}
		return $out;
	}

	/**
	 * Look up a service by id.
	 *
	 * @param string $id Id.
	 * @return array|null
	 */
	public static function get( $id ) {
		foreach ( self::all() as $s ) {
			if ( $s['id'] === $id ) {
				return $s;
			}
		}
		return null;
	}
}
