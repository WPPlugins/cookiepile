<?php
/**
 * Plugin Name:       CookiePile - Cookie Consent & Consent Mode v2
 * Plugin URI:        https://cookiepile.com
 * Description:       Cookie consent banner with Google Consent Mode v2, GTM, WP Consent API and Microsoft UET/Clarity signals, automatic script blocking, and a Tracking Diagnostics screen that checks your tags really respect the visitor's choice.
 * Version:           0.1.12
 * Requires at least: 6.3
 * Requires PHP:      7.4
 * Author:            CookiePile
 * Author URI:        https://profiles.wordpress.org/miotix/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       cookiepile
 * Domain Path:       /languages
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

/*
 * Two editions of this plugin active at once? Register THIS copy's basename with the Freemius SDK
 * so it can deactivate the other copy, then stop before anything is declared twice.
 * The build sets the first argument per edition. See WP Plugins/FREEMIUS-SET-BASENAME-FIX.md.
 */
if ( function_exists( 'cookiepile_fs' ) ) {
	cookiepile_fs()->set_basename( false, __FILE__ );
	return;
}

define( 'COOKIEPILE_VERSION', '0.1.12' ); // synced from the Version: header by build-cookiepile.sh
define( 'COOKIEPILE_FILE', __FILE__ );
define( 'COOKIEPILE_DIR', plugin_dir_path( __FILE__ ) );
define( 'COOKIEPILE_URL', plugin_dir_url( __FILE__ ) );

/*
 * Freemius product identity, from the Freemius dashboard (Settings > Keys). While the id is '0' the
 * plugin runs on CookiePile_FS_Stub and deploy-check refuses to pass the release.
 */
define( 'COOKIEPILE_FS_ID', '39707' );
define( 'COOKIEPILE_FS_PUBLIC_KEY', 'pk_bf18260dcd755f7ef8e4ac58596a5' );

/*
 * EVERY top-level declaration in this file is wrapped in an existence check. That is load-bearing:
 * PHP binds unconditional functions and classes at COMPILE time, before the guard above runs, so an
 * unwrapped declaration collides when both copies are installed (Flipa RELEASE-RULES rule 63).
 */
/*
 * The stub is declared BEFORE cookiepile_fs() runs: a conditionally declared class only exists once
 * its line has executed (found by the first real activation test, 2026-09-18).
 */
if ( ! class_exists( 'CookiePile_FS_Stub' ) ) {
	/**
	 * Stand-in for the Freemius object while the product ids are not set, and in the marketplace
	 * edition, which ships without the SDK.
	 */
	class CookiePile_FS_Stub {
		/**
		 * Freemius-style add_action passthrough.
		 *
		 * @param string   $tag      Hook.
		 * @param callable $callback Callback.
		 */
		public function add_action( $tag, $callback ) {
			if ( 'after_uninstall' !== $tag ) {
				add_action( $tag, $callback );
			}
		}
		/**
		 * Anything else is allowed.
		 *
		 * @param string $name Method.
		 * @param array  $args Arguments.
		 * @return bool
		 */
		public function __call( $name, $args ) { return true; }
	}
}

if ( ! function_exists( 'cookiepile_fs' ) ) {
	/**
	 * Freemius accessor. Named with the full slug on purpose (WP.org prefix scan).
	 *
	 * @return Freemius|CookiePile_FS_Stub
	 */
	function cookiepile_fs() {
		global $cookiepile_fs;
		if ( isset( $cookiepile_fs ) ) {
			return $cookiepile_fs;
		}
		$sdk = COOKIEPILE_DIR . 'freemius/start.php';
		if ( file_exists( $sdk ) && '0' !== COOKIEPILE_FS_ID ) {
			require_once $sdk;
			$cookiepile_fs = fs_dynamic_init(
				array(
					'id'                  => COOKIEPILE_FS_ID,
					'slug'                => 'cookiepile',
					'premium_slug'        => 'cookiepile-premium',
					'type'                => 'plugin',
					'public_key'          => COOKIEPILE_FS_PUBLIC_KEY,
					'is_premium'          => false,
					'premium_suffix'      => 'Pro',
					'has_premium_version' => true,
					'has_addons'          => false,
					'has_paid_plans'      => true,
					'is_org_compliant'    => true,
					'trial'               => array(
						'days'               => 14,
						'is_require_payment' => false,
					),
					'menu'                => array(
						'slug'       => 'cookiepile',
						'first-path' => 'admin.php?page=cookiepile',
						'account'    => true,
						'contact'    => true,
						'support'    => false,
					),
				)
			);
		} else {
			$cookiepile_fs = new CookiePile_FS_Stub();
		}
		return $cookiepile_fs;
	}

	cookiepile_fs();
	do_action( 'cookiepile_fs_loaded' );
	cookiepile_fs()->add_action( 'after_uninstall', 'cookiepile_uninstall_cleanup' );
	add_filter( 'fs_plugin_icon_cookiepile', 'cookiepile_fs_icon_path' );
	add_filter( 'fs_plugin_icon_cookiepile-premium', 'cookiepile_fs_icon_path' );
}

if ( ! function_exists( 'cookiepile_fs_icon_path' ) ) {
	/**
	 * Absolute path to the square icon Freemius shows on its opt-in and account screens.
	 *
	 * @return string|false
	 */
	function cookiepile_fs_icon_path() {
		$icon = COOKIEPILE_DIR . 'assets/img/plugin-icon.png';
		return file_exists( $icon ) ? $icon : false;
	}
}

if ( ! function_exists( 'cookiepile_uninstall_cleanup' ) ) {
	/**
	 * Uninstall cleanup. Keeps every setting and the consent log unless the site owner opted in
	 * (Settings > Data & backup > "Delete all CookiePile data when the plugin is deleted").
	 */
	function cookiepile_uninstall_cleanup() {
		require_once COOKIEPILE_DIR . 'includes/class-cookiepile-uninstall.php';
		CookiePile_Uninstall::run();
	}
}

require_once COOKIEPILE_DIR . 'includes/class-cookiepile-settings.php';
require_once COOKIEPILE_DIR . 'includes/class-cookiepile-services.php';
require_once COOKIEPILE_DIR . 'includes/class-cookiepile-consent-mode.php';
require_once COOKIEPILE_DIR . 'includes/class-cookiepile-banner.php';
require_once COOKIEPILE_DIR . 'includes/class-cookiepile-blocker.php';
require_once COOKIEPILE_DIR . 'includes/class-cookiepile-wp-consent-api.php';
require_once COOKIEPILE_DIR . 'includes/class-cookiepile-log.php';
require_once COOKIEPILE_DIR . 'includes/class-cookiepile-diagnostics.php';
require_once COOKIEPILE_DIR . 'includes/class-cookiepile-shortcodes.php';
require_once COOKIEPILE_DIR . 'includes/class-cookiepile-admin.php';
require_once COOKIEPILE_DIR . 'includes/class-cookiepile-plugin.php';


add_action( 'plugins_loaded', array( 'CookiePile_Plugin', 'boot' ) );


register_activation_hook( __FILE__, array( 'CookiePile_Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'CookiePile_Plugin', 'deactivate' ) );
