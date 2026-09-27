<?php
/**
 * Tracking Diagnostics and cookie scanner (server side).
 *
 * Two halves:
 * 1. Static check (here): fetch a page of this site as an anonymous visitor and read its HTML. Finds
 *    tags that load before the consent default, tags that are not held back, duplicate GA4 / GTM /
 *    Meta ids, other consent tools, and optimizers that tend to break consent scripts.
 * 2. Runtime check (assets/js/cookiepile-admin.js): load the same page in a hidden frame three times
 *    (no choice, reject, accept) inside the administrator's browser and watch the network requests
 *    and cookies. Nothing is sent to any outside service.
 *
 * @package CookiePile
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Diagnostics.
 */
class CookiePile_Diagnostics {

	/**
	 * Hook in.
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	/**
	 * Admin-only REST routes.
	 */
	public static function routes() {
		$admin = function () {
			return current_user_can( 'manage_options' );
		};
		register_rest_route(
			'cookiepile/v1',
			'/diag/static',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'rest_static' ),
				'permission_callback' => $admin,
				'args'                => array( 'url' => array( 'type' => 'string', 'required' => true ) ),
			)
		);
		register_rest_route(
			'cookiepile/v1',
			'/diag/save',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'rest_save' ),
				'permission_callback' => $admin,
			)
		);
		register_rest_route(
			'cookiepile/v1',
			'/scan/save',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'rest_scan_save' ),
				'permission_callback' => $admin,
			)
		);
	}

	/**
	 * Only pages of this site may be checked.
	 *
	 * @param string $url URL.
	 * @return bool
	 */
	public static function is_own_url( $url ) {
		$host = wp_parse_url( $url, PHP_URL_HOST );
		$home = wp_parse_url( home_url(), PHP_URL_HOST );
		if ( ! $host || ! $home ) {
			return false;
		}
		$strip = function ( $h ) {
			return preg_replace( '/^www\./i', '', strtolower( $h ) );
		};
		return $strip( $host ) === $strip( $home );
	}

	/**
	 * REST: static check of one URL.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function rest_static( $request ) {
		$url = esc_url_raw( (string) $request->get_param( 'url' ) );
		if ( ! $url || ! self::is_own_url( $url ) ) {
			return new WP_Error( 'cookiepile_url', __( 'Only pages of this site can be checked.', 'cookiepile' ), array( 'status' => 400 ) );
		}
		return new WP_REST_Response( self::static_check( $url ), 200 );
	}

	/**
	 * Fetch a page as an anonymous visitor and analyze it.
	 *
	 * @param string $url URL.
	 * @return array
	 */
	public static function static_check( $url ) {
		$fetch = add_query_arg( 'cookiepile_nocache', (string) time(), $url );
		$res   = wp_remote_get(
			$fetch,
			array(
				'timeout'     => 20,
				'redirection' => 3,
				'headers'     => array( 'Cache-Control' => 'no-cache' ),
				/**
				 * Filter SSL verification for the loopback fetch (some local and staging sites use
				 * self-signed certificates).
				 *
				 * @param bool $verify Verify.
				 */
				'sslverify'   => (bool) apply_filters( 'cookiepile_diag_sslverify', true ),
			)
		);
		if ( is_wp_error( $res ) ) {
			return array(
				'url'      => $url,
				'ok'       => false,
				'findings' => array(
					array(
						'level' => 'warning',
						'code'  => 'fetch_failed',
						/* translators: %s: error message. */
						'text'  => sprintf( __( 'The page could not be fetched from the server: %s. The browser check below still runs.', 'cookiepile' ), $res->get_error_message() ),
					),
				),
				'ids'      => array(),
			);
		}
		$html = (string) wp_remote_retrieve_body( $res );
		$out  = self::analyze( $html );
		$out['url']    = $url;
		$out['ok']     = true;
		$out['status'] = (int) wp_remote_retrieve_response_code( $res );
		return $out;
	}

	/**
	 * Analyze page HTML.
	 *
	 * @param string $html HTML.
	 * @return array { findings: array, ids: array }
	 */
	public static function analyze( $html ) {
		$f   = array();
		$add = function ( $level, $code, $text ) use ( &$f ) {
			$f[] = array(
				'level' => $level,
				'code'  => $code,
				'text'  => $text,
			);
		};

		// 1. Our head snippet is present and first.
		$head_pos = strpos( $html, 'id="cookiepile-head"' );
		if ( false === $head_pos ) {
			$head_pos = strpos( $html, "id='cookiepile-head'" );
		}
		if ( false === $head_pos ) {
			$add( 'critical', 'head_missing', __( 'The CookiePile consent snippet is missing from the page. A page cache may be serving an old copy (clear it), or an optimizer removed the script.', 'cookiepile' ) );
		} else {
			$markers = array( 'googletagmanager.com', 'google-analytics.com', 'gtag(', 'fbq(', 'clarity.ms', 'bat.bing.com', 'analytics.tiktok.com' );
			$first   = false;
			foreach ( $markers as $m ) {
				$p = strpos( $html, $m );
				if ( false !== $p && ( false === $first || $p < $first ) ) {
					$first = $p;
				}
			}
			if ( false !== $first && $first < $head_pos ) {
				$add( 'critical', 'tag_before_default', __( 'A tracking tag appears in the page BEFORE the consent default. It may run before it knows the visitor has not agreed. Move that tag below CookiePile, or load it through Google Tag Manager.', 'cookiepile' ) );
			} elseif ( false !== $first ) {
				$add( 'ok', 'default_first', __( 'The consent default is printed before the first tracking tag.', 'cookiepile' ) );
			}
			$tag_start = strrpos( substr( $html, 0, $head_pos ), '<script' );
			$tag       = false !== $tag_start ? substr( $html, $tag_start, $head_pos - $tag_start + 80 ) : '';
			if ( preg_match( '/type=["\'](?!text\/javascript|module)[^"\']+["\']/i', $tag ) || preg_match( '/\s(defer|async)(\s|=|>)/i', $tag ) ) {
				$add( 'critical', 'head_delayed', __( 'An optimizer has delayed the CookiePile consent snippet. Exclude "cookiepile-head" from JavaScript delay, defer and combine settings in your cache or speed plugin.', 'cookiepile' ) );
			}
		}

		// 2. Ids, and duplicates.
		$ids = array(
			'ga4'  => self::ids( '/\bG-[A-Z0-9]{6,12}\b/', $html ),
			'gtm'  => self::ids( '/\bGTM-[A-Z0-9]{4,9}\b/', $html ),
			'ads'  => self::ids( '/\bAW-\d{6,12}\b/', $html ),
			'meta' => self::ids( '/fbq\(\s*[\'"]init[\'"]\s*,\s*[\'"](\d{8,20})[\'"]/', $html, 1 ),
		);
		if ( count( $ids['ga4'] ) > 1 ) {
			/* translators: %s: list of GA4 measurement ids. */
			$add( 'warning', 'dup_ga4', sprintf( __( 'More than one GA4 measurement id on the page: %s. If this is not intentional, two plugins may be adding Google Analytics.', 'cookiepile' ), implode( ', ', $ids['ga4'] ) ) );
		}
		if ( count( $ids['gtm'] ) > 1 ) {
			/* translators: %s: list of GTM container ids. */
			$add( 'warning', 'dup_gtm', sprintf( __( 'More than one Google Tag Manager container: %s. Make sure each one is supposed to be there.', 'cookiepile' ), implode( ', ', $ids['gtm'] ) ) );
		}
		if ( count( $ids['meta'] ) > 1 ) {
			/* translators: %s: list of Meta pixel ids. */
			$add( 'warning', 'dup_meta', sprintf( __( 'More than one Meta pixel: %s. Duplicate pixels double-count events.', 'cookiepile' ), implode( ', ', $ids['meta'] ) ) );
		}
		if ( $ids['ga4'] && $ids['gtm'] && preg_match( '/gtag\/js\?id=G-/', $html ) ) {
			$add( 'info', 'ga4_and_gtm', __( 'GA4 is loaded directly (gtag.js) and a GTM container is also present. If GTM also sends GA4, events are counted twice.', 'cookiepile' ) );
		}

		// 3. Known tracking scripts that are not held back.
		$leaks   = array();
		$present = array();
		if ( preg_match_all( '#<script\b([^>]*)>(.*?)</script>#is', $html, $all, PREG_SET_ORDER ) ) {
			foreach ( $all as $m ) {
				if ( preg_match( '#data-cookiepile-service=["\']([a-z0-9\-]+)#', $m[1], $held ) ) {
					$present[ $held[1] ] = true;
				}
				if ( false !== stripos( $m[1], 'data-cookiepile' ) || false !== stripos( $m[1], 'text/plain' ) ) {
					continue;
				}
				if ( preg_match( '#type\s*=\s*["\']application/(ld\+)?json#i', $m[1] ) ) {
					continue;
				}
				$src = '';
				if ( preg_match( '#\bsrc\s*=\s*(["\'])(.*?)\1#i', $m[1], $sm ) ) {
					$src = html_entity_decode( $sm[2] );
				}
				$service = CookiePile_Services::match_script( $src, '' === $src ? $m[2] : '' );
				if ( $service ) {
					$present[ $service['id'] ] = true;
				}
				if ( $service && CookiePile_Blocker::block_category( $service ) ) {
					$leaks[ $service['id'] ] = $service['name'];
				}
			}
		}
		if ( $leaks ) {
			/* translators: %s: list of service names. */
			$add( 'critical', 'not_blocked', sprintf( __( 'These scripts are in the page and are NOT waiting for consent: %s. Clear your page cache; if they persist, a plugin prints them in a way CookiePile cannot rewrite. Check that script blocking is on.', 'cookiepile' ), implode( ', ', $leaks ) ) );
		} elseif ( CookiePile_Settings::get( 'blocking.enabled', 1 ) ) {
			$add( 'ok', 'blocked', __( 'Every known tracking script in the page waits for consent (or is handled by its own consent signal).', 'cookiepile' ) );
		}

		// 4. Other consent tools on the page.
		$others = array(
			'cookieyes'           => 'CookieYes',
			'cmplz'               => 'Complianz',
			'consent.cookiebot'   => 'Cookiebot',
			'cookie-law-info'     => 'CookieYes / GDPR Cookie Consent',
			'wpconsent'           => 'WPConsent',
			'iubenda'             => 'iubenda',
			'borlabs'             => 'Borlabs Cookie',
			'moove_gdpr'          => 'GDPR Cookie Compliance',
			'real-cookie-banner'  => 'Real Cookie Banner',
			'cookie-notice'       => 'Cookie Notice',
		);
		$found_others = array();
		foreach ( $others as $needle => $name ) {
			if ( false !== stripos( $html, $needle ) ) {
				$found_others[ $name ] = $name;
			}
		}
		if ( $found_others ) {
			/* translators: %s: list of consent tools. */
			$add( 'warning', 'other_cmp', sprintf( __( 'Another consent tool is also active: %s. Two banners send conflicting signals. Keep one.', 'cookiepile' ), implode( ', ', $found_others ) ) );
		}

		// 5. Environment advice.
		$f = array_merge( $f, self::environment() );

		return array(
			'findings' => $f,
			'ids'      => $ids,
			'services' => array_keys( $present ),
		);
	}

	/**
	 * Unique ids matching a pattern.
	 *
	 * @param string $re    Regex.
	 * @param string $html  HTML.
	 * @param int    $group Capture group.
	 * @return array
	 */
	private static function ids( $re, $html, $group = 0 ) {
		if ( ! preg_match_all( $re, $html, $m ) ) {
			return array();
		}
		return array_values( array_unique( $m[ $group ] ) );
	}

	/**
	 * Plugin environment findings (no page needed).
	 *
	 * @return array
	 */
	public static function environment() {
		$f = array();
		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$optimizers = array(
			'wp-rocket/wp-rocket.php'                   => 'WP Rocket',
			'litespeed-cache/litespeed-cache.php'       => 'LiteSpeed Cache',
			'autoptimize/autoptimize.php'               => 'Autoptimize',
			'sg-cachepress/sg-cachepress.php'           => 'SiteGround Speed Optimizer',
			'w3-total-cache/w3-total-cache.php'         => 'W3 Total Cache',
			'perfmatters/perfmatters.php'               => 'Perfmatters',
			'nitropack/main.php'                        => 'NitroPack',
			'wp-optimize/wp-optimize.php'               => 'WP-Optimize',
		);
		$active = array();
		foreach ( $optimizers as $file => $name ) {
			if ( is_plugin_active( $file ) ) {
				$active[] = $name;
			}
		}
		if ( $active ) {
			$f[] = array(
				'level' => 'info',
				'code'  => 'optimizers',
				/* translators: %s: list of plugin names. */
				'text'  => sprintf( __( 'Speed plugins active: %s. If they delay or combine JavaScript, exclude "cookiepile-head" and "cookiepile.js" from those features, then clear their cache.', 'cookiepile' ), implode( ', ', $active ) ),
			);
		}
		$readers = array();
		if ( is_plugin_active( 'google-site-kit/google-site-kit.php' ) ) {
			$readers[] = 'Site Kit';
		}
		if ( is_plugin_active( 'woocommerce/woocommerce.php' ) ) {
			$readers[] = 'WooCommerce';
		}
		if ( is_plugin_active( 'woocommerce-google-analytics-integration/woocommerce-google-analytics-integration.php' ) ) {
			$readers[] = 'Google Analytics for WooCommerce';
		}
		if ( $readers && ! CookiePile_WP_Consent_API::available() ) {
			$f[] = array(
				'level' => 'info',
				'code'  => 'wp_consent_api',
				/* translators: %s: list of plugin names. */
				'text'  => sprintf( __( '%s can follow the visitor\'s choice automatically through the free WP Consent API plugin. Install and activate "WP Consent API"; CookiePile registers with it on its own.', 'cookiepile' ), implode( ', ', $readers ) ),
			);
		}
		return $f;
	}

	/**
	 * REST: store the last diagnostics result.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function rest_save( $request ) {
		$data = $request->get_json_params();
		$keep = array(
			'time'    => time(),
			'url'     => isset( $data['url'] ) ? esc_url_raw( $data['url'] ) : '',
			'summary' => array(
				'critical' => isset( $data['summary']['critical'] ) ? absint( $data['summary']['critical'] ) : 0,
				'warning'  => isset( $data['summary']['warning'] ) ? absint( $data['summary']['warning'] ) : 0,
			),
		);
		update_option( 'cookiepile_diag_last', $keep, false );
		return new WP_REST_Response( array( 'ok' => true ), 200 );
	}

	/**
	 * REST: store scanner results (service ids, cookie names, unknown hosts).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function rest_scan_save( $request ) {
		$data     = $request->get_json_params();
		$services = array();
		foreach ( (array) ( isset( $data['services'] ) ? $data['services'] : array() ) as $id ) {
			$id = sanitize_key( $id );
			if ( CookiePile_Services::get( $id ) ) {
				$services[] = $id;
			}
		}
		$cookies = array();
		foreach ( (array) ( isset( $data['cookies'] ) ? $data['cookies'] : array() ) as $row ) {
			if ( ! is_array( $row ) || empty( $row['name'] ) ) {
				continue;
			}
			$name = preg_replace( '/[^A-Za-z0-9_\-.]/', '', (string) $row['name'] );
			if ( '' === $name ) {
				continue;
			}
			$cookies[ $name ] = array(
				'name'    => $name,
				'service' => isset( $row['service'] ) ? sanitize_key( $row['service'] ) : '',
			);
		}
		$unknown = array();
		foreach ( (array) ( isset( $data['unknown'] ) ? $data['unknown'] : array() ) as $host ) {
			$host = preg_replace( '/[^A-Za-z0-9.\-]/', '', (string) $host );
			if ( '' !== $host ) {
				$unknown[] = $host;
			}
		}
		$scan = array(
			'time'     => time(),
			'pages'    => isset( $data['pages'] ) ? absint( $data['pages'] ) : 0,
			'services' => array_values( array_unique( $services ) ),
			'cookies'  => array_values( array_slice( $cookies, 0, 300 ) ),
			'unknown'  => array_values( array_slice( array_unique( $unknown ), 0, 100 ) ),
		);
		update_option( 'cookiepile_scan', $scan, false );
		return new WP_REST_Response( array( 'ok' => true ), 200 );
	}
}
