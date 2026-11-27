<?php
/**
 * Front-end assets for the banner, the preferences dialog and consent handling.
 *
 * The banner markup is built in the browser from the config printed in <head>, so full-page caches
 * serve one page to everyone and each visitor's own cookie decides what they see.
 *
 * @package CookiePile
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Banner assets.
 */
class CookiePile_Banner {

	/**
	 * Hook in.
	 */
	public static function init() {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
	}

	/**
	 * Version an asset by its modification time, so updates are never served stale.
	 *
	 * @param string $rel Relative path.
	 * @return string
	 */
	public static function ver( $rel ) {
		$file = COOKIEPILE_DIR . $rel;
		$time = file_exists( $file ) ? filemtime( $file ) : false;
		return $time ? (string) $time : COOKIEPILE_VERSION;
	}

	/**
	 * Enqueue the front-end script and stylesheet.
	 */
	public static function enqueue() {
		wp_register_style( 'cookiepile', COOKIEPILE_URL . 'assets/css/cookiepile.css', array(), self::ver( 'assets/css/cookiepile.css' ) );
		wp_enqueue_style( 'cookiepile' );
		wp_add_inline_style( 'cookiepile', self::css_vars() );

		wp_register_script(
			'cookiepile',
			COOKIEPILE_URL . 'assets/js/cookiepile.js',
			array(),
			self::ver( 'assets/js/cookiepile.js' ),
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
		wp_enqueue_script( 'cookiepile' );
		/**
		 * Fires after the front-end script is enqueued, so extensions can add their own.
		 */
		do_action( 'cookiepile_enqueue_front' );
	}

	/**
	 * CSS custom properties from the structured style settings (never free-form CSS).
	 *
	 * @return string
	 */
	public static function css_vars() {
		$b = CookiePile_Settings::get( 'banner', array() );
		return sprintf(
			':root{--cookiepile-bg:%1$s;--cookiepile-fg:%2$s;--cookiepile-accent:%3$s;--cookiepile-accent-fg:%4$s;--cookiepile-radius:%5$dpx;--cookiepile-font:%6$dpx;--cookiepile-reopen-x:%7$dpx;--cookiepile-reopen-y:%8$dpx;}',
			sanitize_hex_color( $b['bg_color'] ) ? $b['bg_color'] : '#ffffff',
			sanitize_hex_color( $b['text_color'] ) ? $b['text_color'] : '#1f2933',
			sanitize_hex_color( $b['accent_color'] ) ? $b['accent_color'] : '#2f6f4f',
			sanitize_hex_color( $b['accent_text'] ) ? $b['accent_text'] : '#ffffff',
			(int) $b['radius'],
			(int) $b['font_size'],
			// The offsets are clamped here as well as in the admin, because a settings import
			// writes straight into the option and never passes through the field's min and max.
			max( 0, min( 400, isset( $b['reopen_x'] ) ? (int) $b['reopen_x'] : 16 ) ),
			max( 0, min( 400, isset( $b['reopen_y'] ) ? (int) $b['reopen_y'] : 16 ) )
		);
	}
}
