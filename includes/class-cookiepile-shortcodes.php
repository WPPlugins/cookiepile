<?php
/**
 * Shortcodes: a "change cookie settings" link and an auto-generated cookie list.
 *
 * @package CookiePile
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Shortcodes.
 */
class CookiePile_Shortcodes {

	/**
	 * Hook in.
	 */
	public static function init() {
		add_shortcode( 'cookiepile_preferences', array( __CLASS__, 'preferences' ) );
		add_shortcode( 'cookiepile_cookie_list', array( __CLASS__, 'cookie_list' ) );
	}

	/**
	 * [cookiepile_preferences text="Cookie settings"]
	 *
	 * @param array $atts Attributes.
	 * @return string
	 */
	public static function preferences( $atts ) {
		$atts = shortcode_atts( array( 'text' => __( 'Cookie settings', 'cookiepile' ) ), $atts, 'cookiepile_preferences' );
		return '<a href="#" role="button" class="cookiepile-open">' . esc_html( $atts['text'] ) . '</a>';
	}

	/**
	 * [cookiepile_cookie_list] - services and cookies found by the last scan, grouped by category.
	 *
	 * @return string
	 */
	public static function cookie_list() {
		$scan = get_option( 'cookiepile_scan', array() );
		if ( empty( $scan['services'] ) && empty( $scan['cookies'] ) ) {
			return '<p class="cookiepile-list-empty">' . esc_html__( 'The cookie list has not been generated yet.', 'cookiepile' ) . '</p>';
		}
		$labels  = array(
			'necessary'   => CookiePile_Settings::get( 'categories.necessary_label' ),
			'preferences' => CookiePile_Settings::get( 'categories.preferences_label' ),
			'statistics'  => CookiePile_Settings::get( 'categories.statistics_label' ),
			'marketing'   => CookiePile_Settings::get( 'categories.marketing_label' ),
		);
		$grouped = array();
		foreach ( (array) $scan['services'] as $id ) {
			$service = CookiePile_Services::get( $id );
			if ( ! $service ) {
				continue;
			}
			$grouped[ $service['category'] ][ $id ] = array(
				'service' => $service,
				'cookies' => array(),
			);
		}
		foreach ( (array) $scan['cookies'] as $row ) {
			$service = $row['service'] ? CookiePile_Services::get( $row['service'] ) : null;
			$cat     = $service ? $service['category'] : 'necessary';
			$sid     = $service ? $service['id'] : '_unknown';
			if ( ! isset( $grouped[ $cat ][ $sid ] ) ) {
				$grouped[ $cat ][ $sid ] = array(
					'service' => $service,
					'cookies' => array(),
				);
			}
			$grouped[ $cat ][ $sid ]['cookies'][] = $row['name'];
		}
		$out = '<div class="cookiepile-cookie-list">';
		foreach ( $labels as $cat => $label ) {
			if ( empty( $grouped[ $cat ] ) ) {
				continue;
			}
			$out .= '<h3>' . esc_html( $label ) . '</h3><table><thead><tr><th>' . esc_html__( 'Service', 'cookiepile' ) . '</th><th>' . esc_html__( 'Provider', 'cookiepile' ) . '</th><th>' . esc_html__( 'Cookies', 'cookiepile' ) . '</th></tr></thead><tbody>';
			foreach ( $grouped[ $cat ] as $row ) {
				$service = $row['service'];
				$name    = $service ? $service['name'] : __( 'Other', 'cookiepile' );
				$vendor  = $service && ! empty( $service['vendor'] ) ? $service['vendor'] : '';
				if ( $service && ! empty( $service['privacy'] ) ) {
					$vendor = '<a href="' . esc_url( $service['privacy'] ) . '" rel="noopener nofollow" target="_blank">' . esc_html( $vendor ) . '</a>';
				} else {
					$vendor = esc_html( $vendor );
				}
				$out .= '<tr><td>' . esc_html( $name ) . '</td><td>' . $vendor . '</td><td>' . esc_html( implode( ', ', array_unique( $row['cookies'] ) ) ) . '</td></tr>';
			}
			$out .= '</tbody></table>';
		}
		/* translators: %s: date. */
		$out .= '<p class="cookiepile-list-date">' . esc_html( sprintf( __( 'Last scanned: %s', 'cookiepile' ), wp_date( get_option( 'date_format' ), (int) $scan['time'] ) ) ) . '</p></div>';
		return $out;
	}
}
