<?php
/**
 * WP Consent API integration (https://wordpress.org/plugins/wp-consent-api/).
 *
 * When the WP Consent API plugin is active, CookiePile registers as the consent provider. Plugins
 * that read wp_has_consent() (Site Kit, WooCommerce, GA for WooCommerce and many others) then
 * follow the visitor's choice automatically. The browser side calls wp_set_consent() in
 * assets/js/cookiepile.js.
 *
 * @package CookiePile
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * WP Consent API bridge.
 */
class CookiePile_WP_Consent_API {

	/**
	 * Hook in.
	 */
	public static function init() {
		$basename = plugin_basename( COOKIEPILE_FILE );
		add_filter( "wp_consent_api_registered_{$basename}", '__return_true' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WP Consent API hook, not ours.
		add_filter( 'wp_get_consent_type', array( __CLASS__, 'consent_type' ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WP Consent API hook, not ours.
	}

	/**
	 * The site's consent model. Opt-in by default; extensions may change it per region.
	 *
	 * @param string|false $type Current type.
	 * @return string
	 */
	public static function consent_type( $type ) {
		/**
		 * Filter the consent type reported to the WP Consent API (optin or optout).
		 *
		 * @param string $type Type.
		 */
		return apply_filters( 'cookiepile_consent_type', 'optin' );
	}

	/**
	 * Is the WP Consent API plugin active?
	 *
	 * @return bool
	 */
	public static function available() {
		return function_exists( 'wp_has_consent' );
	}
}
