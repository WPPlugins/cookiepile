<?php
/**
 * Blocker: rewrites known tracking scripts and embeds in the page HTML so they wait for consent.
 *
 * A script from a known service becomes <script type="text/plain" data-cookiepile-category="...">
 * and runs only after the visitor allows its category. Services that respect consent signals on
 * their own (Google and Microsoft tags in Advanced Consent Mode) are left alone, so they can send
 * cookieless signals.
 *
 * @package CookiePile
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * HTML rewriter.
 */
class CookiePile_Blocker {

	/**
	 * Output buffer nesting level of the buffer this class opened, or null when it opened none.
	 *
	 * @var int|null
	 */
	private static $buffer_level = null;

	/**
	 * Hook in.
	 */
	public static function init() {
		add_action( 'template_redirect', array( __CLASS__, 'start' ), 1 );
	}

	/**
	 * Is this request one we should rewrite?
	 *
	 * @return bool
	 */
	private static function should_run() {
		if ( ! CookiePile_Settings::get( 'blocking.enabled', 1 ) ) {
			return false;
		}
		if ( is_admin() || wp_doing_ajax() || wp_doing_cron() || is_feed() || is_robots() || is_embed() || is_customize_preview() ) {
			return false;
		}
		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			return false;
		}
		// Page builder editors render the page inside their own UI; rewriting would break them.
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only presence checks.
		foreach ( array( 'elementor-preview', 'fl_builder', 'et_fb', 'bricks', 'ct_builder', 'vc_editable', 'brizy-edit-iframe', 'tve' ) as $flag ) {
			if ( isset( $_GET[ $flag ] ) ) {
				return false;
			}
		}
		// phpcs:enable
		/**
		 * Filter whether the blocker rewrites this request.
		 *
		 * @param bool $run Run.
		 */
		return (bool) apply_filters( 'cookiepile_blocker_enabled', true );
	}

	/**
	 * Start output buffering, and register the matching close.
	 *
	 * The buffer we open is always closed by finish() below, which runs before core's own
	 * wp_ob_end_flush_all() (shutdown, priority 1), so the buffer stack is never left to unwind
	 * on its own and our close is the one that happens.
	 */
	public static function start() {
		if ( ! self::should_run() ) {
			return;
		}
		if ( ! ob_start( array( __CLASS__, 'rewrite' ) ) ) {
			return;
		}
		self::$buffer_level = ob_get_level();
		add_action( 'shutdown', array( __CLASS__, 'finish' ), 0 );
	}

	/**
	 * Close the buffer this class opened, flushing what it holds through rewrite().
	 *
	 * Buffers opened above ours by other code are flushed first, because ours cannot be closed
	 * while they sit on top of it; if one of them refuses to close we stop and leave the rest of
	 * the stack alone rather than fight over it.
	 */
	public static function finish() {
		if ( null === self::$buffer_level ) {
			return;
		}
		$level              = self::$buffer_level;
		self::$buffer_level = null;
		while ( ob_get_level() >= $level ) {
			if ( ! ob_end_flush() ) {
				break;
			}
		}
	}

	/**
	 * Does a consent signal already handle this service, so it must not be blocked?
	 *
	 * @param array $service Service.
	 * @return bool
	 */
	public static function signal_handled( $service ) {
		$signal  = isset( $service['signal'] ) ? $service['signal'] : null;
		$cm      = CookiePile_Settings::get( 'consent_mode', array() );
		$handled = false;
		if ( 'google' === $signal ) {
			$handled = ! empty( $cm['enabled'] ) && 'advanced' === $cm['mode'];
		} elseif ( 'microsoft' === $signal ) {
			$handled = 'advanced' === $cm['mode'] && ( ! empty( $cm['microsoft_uet'] ) || ! empty( $cm['microsoft_clarity'] ) );
		}
		/**
		 * Filter whether a vendor's own consent signal handles this service.
		 *
		 * @param bool        $handled Handled.
		 * @param string|null $signal  Signal family, for example google, microsoft, meta.
		 * @param array       $service Service.
		 */
		return (bool) apply_filters( 'cookiepile_signal_handled', $handled, $signal, $service );
	}

	/**
	 * Which category blocks this service, or null to leave it alone.
	 *
	 * @param array|null $service Service.
	 * @return string|null
	 */
	public static function block_category( $service ) {
		if ( ! $service || 'necessary' === $service['category'] || self::signal_handled( $service ) ) {
			return null;
		}
		return $service['category'];
	}

	/**
	 * Pattern rules for the in-browser guard (scripts created after the page loads).
	 *
	 * @return array
	 */
	public static function js_rules() {
		if ( ! CookiePile_Settings::get( 'blocking.enabled', 1 ) ) {
			return array();
		}
		// Rules are matched in service order, first match wins, exactly like the server side. A service
		// that is NOT blocked still gets a rule with c = null, so a later, broader pattern (for example
		// the Facebook SDK's "connect.facebook.net/") cannot catch a pixel whose own consent API is on.
		$rules   = array();
		$blocked = 0;
		foreach ( CookiePile_Services::all() as $service ) {
			if ( empty( $service['src'] ) ) {
				continue;
			}
			$cat = self::block_category( $service );
			if ( $cat ) {
				++$blocked;
			}
			foreach ( $service['src'] as $pattern ) {
				$rules[] = array(
					'p' => $pattern,
					'c' => $cat,
				);
			}
		}
		return $blocked ? $rules : array();
	}

	/**
	 * Output buffer callback.
	 *
	 * @param string $html Page HTML.
	 * @return string
	 */
	public static function rewrite( $html ) {
		if ( ! is_string( $html ) || false === stripos( $html, '<html' ) ) {
			return $html;
		}
		// A regex failure (for example the PCRE backtrack limit on a huge inline script) returns null.
		// Never let that blank the page: fall back to the untouched HTML.
		$out = preg_replace_callback( '#<script\b([^>]*)>(.*?)</script>#is', array( __CLASS__, 'rewrite_script' ), $html );
		if ( null === $out ) {
			return $html;
		}
		if ( CookiePile_Settings::get( 'blocking.placeholders', 1 ) ) {
			$iframes = preg_replace_callback( '#<iframe\b([^>]*)>#i', array( __CLASS__, 'rewrite_iframe' ), $out );
			if ( null !== $iframes ) {
				$out = $iframes;
			}
		}
		return $out;
	}

	/**
	 * Rewrite one script tag.
	 *
	 * @param array $m Match.
	 * @return string
	 */
	public static function rewrite_script( $m ) {
		$attrs = $m[1];
		$body  = $m[2];
		if ( false !== stripos( $attrs, 'data-cookiepile' ) ) {
			return $m[0];
		}
		$type = '';
		if ( preg_match( '#\btype\s*=\s*(["\']?)([^"\'\s>]+)\1#i', $attrs, $tm ) ) {
			$type = strtolower( $tm[2] );
		}
		$js_types = array( '', 'text/javascript', 'application/javascript', 'module', 'text/ecmascript' );
		if ( ! in_array( $type, $js_types, true ) ) {
			return $m[0]; // JSON-LD, templates, data blocks.
		}
		$src = '';
		if ( preg_match( '#\bsrc\s*=\s*(["\'])(.*?)\1#i', $attrs, $sm ) ) {
			$src = html_entity_decode( $sm[2] );
		}
		$service = CookiePile_Services::match_script( $src, '' === $src ? $body : '' );
		$cat     = self::block_category( $service );
		if ( ! $cat ) {
			return $m[0];
		}
		$new = preg_replace( '#\btype\s*=\s*(["\']?)[^"\'\s>]+\1#i', '', $attrs );
		// The name is carried so a placeholder for a script-drawn embed can say what is missing.
		$add = ' type="text/plain" data-cookiepile-category="' . esc_attr( $cat ) . '" data-cookiepile-service="' . esc_attr( $service['id'] ) . '" data-cookiepile-name="' . esc_attr( $service['name'] ) . '"';
		if ( '' !== $type ) {
			$add .= ' data-cookiepile-type="' . esc_attr( $type ) . '"';
		}
		if ( '' !== $src ) {
			$new  = preg_replace( '#\bsrc\s*=\s*(["\']).*?\1#i', '', $new );
			$add .= ' data-cookiepile-src="' . esc_attr( $src ) . '"';
		}
		return '<script' . $add . $new . '>' . $body . '</script>';
	}

	/**
	 * Rewrite one iframe tag into a click-to-load placeholder.
	 *
	 * @param array $m Match.
	 * @return string
	 */
	public static function rewrite_iframe( $m ) {
		$attrs = $m[1];
		if ( false !== stripos( $attrs, 'data-cookiepile' ) ) {
			return $m[0];
		}
		if ( ! preg_match( '#\bsrc\s*=\s*(["\'])(.*?)\1#i', $attrs, $sm ) ) {
			return $m[0];
		}
		$src     = html_entity_decode( $sm[2] );
		$service = CookiePile_Services::match_iframe( $src );
		$cat     = self::block_category( $service );
		if ( ! $cat ) {
			return $m[0];
		}
		$new = preg_replace( '#\bsrc\s*=\s*(["\']).*?\1#i', 'src="about:blank"', $attrs );
		return '<iframe data-cookiepile-category="' . esc_attr( $cat ) . '" data-cookiepile-service="' . esc_attr( $service['id'] ) . '" data-cookiepile-name="' . esc_attr( $service['name'] ) . '" data-cookiepile-src="' . esc_attr( $src ) . '"' . $new . '>';
	}
}
