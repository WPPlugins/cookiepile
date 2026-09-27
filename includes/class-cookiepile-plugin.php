<?php
/**
 * Boot, activation and deactivation.
 *
 * The core never checks a license. It fires actions and filters that extensions hook into:
 * `cookiepile_loaded`, `cookiepile_default_settings`, `cookiepile_settings_schema`,
 * `cookiepile_admin_tabs`, `cookiepile_js_config`, `cookiepile_head_js`, `cookiepile_signal_handled`.
 *
 * @package CookiePile
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Plugin bootstrap.
 */
class CookiePile_Plugin {

	/**
	 * Boot every module (plugins_loaded).
	 */
	public static function boot() {
		CookiePile_Consent_Mode::init();
		CookiePile_Banner::init();
		CookiePile_Blocker::init();
		CookiePile_WP_Consent_API::init();
		CookiePile_Log::init();
		CookiePile_Diagnostics::init();
		CookiePile_Shortcodes::init();
		if ( is_admin() ) {
			CookiePile_Admin::init();
		}
		if ( ! wp_next_scheduled( 'cookiepile_daily' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'cookiepile_daily' );
		}
		/**
		 * Fires after the core modules are running. Extensions hook here.
		 */
		do_action( 'cookiepile_loaded' );
	}

	/**
	 * Activation: create the log table and store defaults (never overwrites saved settings).
	 */
	public static function activate() {
		CookiePile_Log::install();
		if ( false === get_option( CookiePile_Settings::OPTION, false ) ) {
			add_option( CookiePile_Settings::OPTION, CookiePile_Settings::defaults(), '', true );
		}
		add_option( 'cookiepile_activated', time(), '', false );
		/**
		 * Fires on activation.
		 */
		do_action( 'cookiepile_activated' );
	}

	/**
	 * Deactivation: stop scheduled jobs. Data stays.
	 */
	public static function deactivate() {
		wp_clear_scheduled_hook( 'cookiepile_daily' );
		/**
		 * Fires on deactivation.
		 */
		do_action( 'cookiepile_deactivated' );
	}
}
