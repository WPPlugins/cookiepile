<?php
/**
 * Head snippet: the consent defaults every tag must see first, plus the browser-side config.
 *
 * Printed inline at the very top of <head> (wp_head priority -9999), before any Google, Microsoft or
 * pixel tag. It carries attributes that tell the common optimizers (Cloudflare Rocket Loader,
 * LiteSpeed, WP Rocket, SiteGround Optimizer) to leave it alone, because a deferred or combined
 * consent default is the most common reason Consent Mode "does not work".
 *
 * @package CookiePile
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Consent Mode and config.
 */
class CookiePile_Consent_Mode {

	/**
	 * Hook in.
	 */
	public static function init() {
		add_action( 'wp_head', array( __CLASS__, 'print_head' ), -9999 );
	}

	/**
	 * Google consent type to CookiePile category map.
	 *
	 * @return array
	 */
	public static function google_map() {
		$map = array(
			'ad_storage'              => 'marketing',
			'ad_user_data'            => 'marketing',
			'ad_personalization'      => 'marketing',
			'analytics_storage'       => 'statistics',
			'functionality_storage'   => 'preferences',
			'personalization_storage' => 'preferences',
			'security_storage'        => 'necessary',
		);
		/**
		 * Filter the Google consent type to category map.
		 *
		 * @param array $map Map.
		 */
		return apply_filters( 'cookiepile_google_map', $map );
	}

	/**
	 * Is the current request a diagnostics run from a logged-in administrator?
	 *
	 * @return string '' or one of none|reject|accept.
	 */
	public static function diag_state() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- the nonce is verified right here.
		if ( ! isset( $_GET['cookiepile_diag'], $_GET['cookiepile_diag_nonce'] ) ) {
			return '';
		}
		$state = sanitize_key( wp_unslash( $_GET['cookiepile_diag'] ) );
		$nonce = sanitize_text_field( wp_unslash( $_GET['cookiepile_diag_nonce'] ) );
		// phpcs:enable
		if ( ! in_array( $state, array( 'none', 'reject', 'accept' ), true ) ) {
			return '';
		}
		if ( ! current_user_can( 'manage_options' ) || ! wp_verify_nonce( $nonce, 'cookiepile_diag' ) ) {
			return '';
		}
		return $state;
	}

	/**
	 * Should the banner show on this request?
	 *
	 * @return bool
	 */
	public static function banner_allowed() {
		if ( is_admin() || is_feed() || is_robots() || is_trackback() ) {
			return false;
		}
		$policy = (int) CookiePile_Settings::get( 'banner.policy_page', 0 );
		$ids    = array_filter( array_map( 'absint', explode( ',', (string) CookiePile_Settings::get( 'exclusions.page_ids', '' ) ) ) );
		if ( $policy ) {
			$ids[] = $policy;
		}
		if ( $ids && is_singular() && in_array( (int) get_queried_object_id(), $ids, true ) ) {
			return false;
		}
		$roles = (array) CookiePile_Settings::get( 'exclusions.hide_roles', array() );
		if ( $roles && is_user_logged_in() ) {
			$user = wp_get_current_user();
			if ( array_intersect( $roles, (array) $user->roles ) ) {
				return false;
			}
		}
		/**
		 * Filter whether the banner shows on this request.
		 *
		 * @param bool $show Show.
		 */
		return (bool) apply_filters( 'cookiepile_banner_allowed', true );
	}

	/**
	 * Browser config. No per-visitor data except for administrator diagnostics runs, so the page
	 * stays cacheable.
	 *
	 * @return array
	 */
	public static function config() {
		$s      = CookiePile_Settings::all();
		$policy = (int) $s['banner']['policy_page'];
		$cm     = $s['consent_mode'];
		$diag   = self::diag_state();

		$config = array(
			'v'      => (int) $s['policy_version'],
			'cookie' => 'cookiepile_consent',
			'days'   => 365,
			'show'   => self::banner_allowed() && '' === $diag,
			'rtl'    => is_rtl(),
			'log'    => ! empty( $s['log']['enabled'] ) ? esc_url_raw( rest_url( 'cookiepile/v1/consent' ) ) : '',
			'diag'   => $diag,
			'cm'     => array(
				'on'     => ! empty( $cm['enabled'] ),
				'mode'   => $cm['mode'],
				'wait'   => (int) $cm['wait_for_update'],
				'redact' => ! empty( $cm['ads_data_redaction'] ),
				'pass'   => ! empty( $cm['url_passthrough'] ),
				'dl'     => ! empty( $cm['datalayer_events'] ),
				'uet'    => ! empty( $cm['microsoft_uet'] ),
				'clar'   => ! empty( $cm['microsoft_clarity'] ),
				'map'    => self::google_map(),
			),
			'bl'     => CookiePile_Blocker::js_rules(),
			// The PHP side of this setting only gated iframe rewriting. The browser needs it too,
			// for the containers of script-drawn embeds, which no rewrite can reach.
			'ph'     => CookiePile_Settings::get( 'blocking.placeholders', 1 ) ? 1 : 0,
			'ui'     => array(
				'layout'   => $s['banner']['layout'],
				'position' => $s['banner']['position'],
				'title'    => $s['banner']['title'],
				'message'  => $s['banner']['message'],
				'accept'   => $s['banner']['accept_label'],
				'reject'   => $s['banner']['reject_label'],
				'prefs'    => $s['banner']['prefs_label'],
				'save'     => $s['banner']['save_label'],
				'policy'   => $policy ? esc_url_raw( get_permalink( $policy ) ) : '',
				'policyT'  => $s['banner']['policy_label'],
				'equal'    => ! empty( $s['banner']['reject_equal'] ),
				'reopen'   => ! empty( $s['banner']['reopen_icon'] ),
				'side'     => $s['banner']['reopen_side'],
				'logo'     => self::logo_url( $s['banner'] ),
				'logoMark' => 'cookiepile' === ( isset( $s['banner']['logo'] ) ? $s['banner']['logo'] : 'cookiepile' ),
				'theme'    => $s['banner']['color_mode'],
				'accentM'  => isset( $s['banner']['accent_mode'] ) ? $s['banner']['accent_mode'] : 'auto',
				'brand'    => ! empty( $s['banner']['branding'] ),
				'brandT'   => __( 'Cookie consent by CookiePile', 'cookiepile' ),
				'brandU'   => 'https://cookiepile.com',
				'logoAlt'  => get_bloginfo( 'name' ),
				'close'    => __( 'Close', 'cookiepile' ),
				'reopenT'  => __( 'Cookie settings', 'cookiepile' ),
				'always'   => __( 'Always on', 'cookiepile' ),
				'load'     => __( 'Load content', 'cookiepile' ),
				/* translators: %s: category name, for example Marketing. */
				'blocked'  => __( 'This content is blocked until you allow %s cookies.', 'cookiepile' ),
				'cats'     => array(
					array( 'id' => 'necessary', 'label' => $s['categories']['necessary_label'], 'desc' => $s['categories']['necessary_desc'], 'locked' => true ),
					array( 'id' => 'preferences', 'label' => $s['categories']['preferences_label'], 'desc' => $s['categories']['preferences_desc'] ),
					array( 'id' => 'statistics', 'label' => $s['categories']['statistics_label'], 'desc' => $s['categories']['statistics_desc'] ),
					array( 'id' => 'marketing', 'label' => $s['categories']['marketing_label'], 'desc' => $s['categories']['marketing_desc'] ),
				),
			),
		);
		/**
		 * Filter the browser config. Extensions add their own keys (for example `vendors`, `geo`).
		 *
		 * @param array $config Config.
		 */
		return apply_filters( 'cookiepile_js_config', $config );
	}

	/**
	 * The logo shown on the banner and the floating button.
	 *
	 * @param array $banner Banner settings.
	 * @return string URL or empty.
	 */
	public static function logo_url( $banner ) {
		$mode = isset( $banner['logo'] ) ? $banner['logo'] : 'cookiepile';
		$url  = '';
		if ( 'cookiepile' === $mode ) {
			$url = ''; // Drawn inline by the script, so there is nothing to load.
		} elseif ( 'custom' === $mode ) {
			$url = isset( $banner['logo_url'] ) ? (string) $banner['logo_url'] : '';
		} elseif ( 'none' !== $mode ) {
			if ( 'theme_logo' !== $mode ) {
				$url = (string) get_site_icon_url( 128 );
			}
			if ( '' === $url && 'site_icon' !== $mode ) {
				$logo_id = (int) get_theme_mod( 'custom_logo' );
				if ( $logo_id ) {
					$url = (string) wp_get_attachment_image_url( $logo_id, 'medium' );
				}
			}
		}
		/**
		 * Filter the banner logo address.
		 *
		 * @param string $url    Logo URL, empty for none.
		 * @param array  $banner Banner settings.
		 */
		return esc_url_raw( (string) apply_filters( 'cookiepile_logo_url', $url, $banner ) );
	}

	/**
	 * Print the config and the consent defaults at the very top of <head>.
	 */
	public static function print_head() {
		if ( is_admin() ) {
			return;
		}
		$file = COOKIEPILE_DIR . 'assets/js/cookiepile-head.js';
		if ( ! file_exists( $file ) ) {
			return;
		}
		$head   = (string) file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local bundled file, inlined on purpose.
		$config = wp_json_encode( self::config(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP );
		/**
		 * Extra head JavaScript that must run right after the consent defaults (for example a pixel's
		 * own consent API). Each entry is a JavaScript string produced by plugin code, never user input.
		 *
		 * @param string[] $extra Extra snippets.
		 */
		$extra = (array) apply_filters( 'cookiepile_head_js', array() );
		$js    = 'window.cookiepileConfig=' . $config . ";\n" . $head . "\n" . implode( "\n", $extra );
		wp_print_inline_script_tag(
			$js,
			array(
				'id'                => 'cookiepile-head',
				'data-cfasync'      => 'false',
				'data-no-optimize'  => '1',
				'data-no-defer'     => '1',
				'data-no-minify'    => '1',
				'data-cookiepile-ignore' => '1',
				'nowprocket'        => true,
			)
		);
	}
}
