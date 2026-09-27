<?php
/**
 * Uninstall cleanup, called by this plugin's uninstall path in every edition.
 *
 * GUARDED: nothing is deleted unless the site owner switched on "Delete all CookiePile data when the
 * plugin is deleted". Deleting and reinstalling the plugin never loses settings or the consent log.
 *
 * @package CookiePile
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Uninstall.
 */
class CookiePile_Uninstall {

	/**
	 * Run the guarded cleanup.
	 */
	public static function run() {
		$settings = get_option( 'cookiepile_settings', array() );
		wp_clear_scheduled_hook( 'cookiepile_daily' );
		wp_clear_scheduled_hook( 'cookiepile_weekly' );
		if ( empty( $settings['uninstall_wipe'] ) ) {
			return;
		}
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'cookiepile_consent_log' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange -- owner opted in to full removal.
		foreach ( array( 'cookiepile_settings', 'cookiepile_custom_services', 'cookiepile_scan', 'cookiepile_diag_last', 'cookiepile_db_version', 'cookiepile_activated', 'cookiepile_pro' ) as $option ) {
			delete_option( $option );
		}
	}
}
