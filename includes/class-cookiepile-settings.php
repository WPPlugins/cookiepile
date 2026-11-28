<?php
/**
 * Settings: defaults, schema, sanitizing, access.
 *
 * All settings live in ONE option, `cookiepile_settings`. The schema below drives both the admin
 * form and the sanitizer, so a field cannot be rendered without being sanitized. Extensions add
 * fields through the `cookiepile_settings_schema` filter and defaults through
 * `cookiepile_default_settings`.
 *
 * @package CookiePile
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Settings store.
 */
class CookiePile_Settings {

	const OPTION = 'cookiepile_settings';

	/**
	 * Request cache.
	 *
	 * @var array|null
	 */
	private static $cache = null;

	/**
	 * Default values.
	 *
	 * @return array
	 */
	public static function defaults() {
		$defaults = array(
			'banner'         => array(
				'layout'        => 'bar',
				'position'      => 'bottom',
				'title'         => __( 'We value your privacy', 'cookiepile' ),
				'message'       => __( 'We use cookies to run this site, measure traffic and improve our marketing. Choose which ones you allow. You can change your mind at any time.', 'cookiepile' ),
				'accept_label'  => __( 'Accept all', 'cookiepile' ),
				'reject_label'  => __( 'Reject all', 'cookiepile' ),
				'prefs_label'   => __( 'Preferences', 'cookiepile' ),
				'save_label'    => __( 'Save choices', 'cookiepile' ),
				'policy_page'   => 0,
				'policy_label'  => __( 'Cookie policy', 'cookiepile' ),
				'reopen_icon'   => 1,
				'reopen_side'   => 'left',
				'reopen_x'      => 16,
				'reopen_y'      => 16,
				'reopen_z'      => 300,
				'reject_equal'  => 1,
				'logo'          => 'cookiepile',
				'logo_url'      => '',
				'color_mode'    => 'auto',
				'bg_color'      => '#ffffff',
				'text_color'    => '#1f2933',
				'accent_mode'   => 'auto',
				'accent_color'  => '#2f6f4f',
				'accent_text'   => '#ffffff',
				'branding'      => 0,
				'radius'        => 8,
				'font_size'     => '15',
			),
			'categories'     => array(
				'preferences_label' => __( 'Preferences', 'cookiepile' ),
				'preferences_desc'  => __( 'Remember choices you make, such as language or region.', 'cookiepile' ),
				'statistics_label'  => __( 'Statistics', 'cookiepile' ),
				'statistics_desc'   => __( 'Help us understand how visitors use the site, so we can improve it.', 'cookiepile' ),
				'marketing_label'   => __( 'Marketing', 'cookiepile' ),
				'marketing_desc'    => __( 'Used to show relevant ads and measure how well they work.', 'cookiepile' ),
				'necessary_label'   => __( 'Necessary', 'cookiepile' ),
				'necessary_desc'    => __( 'Required for the site to work. These cannot be switched off.', 'cookiepile' ),
			),
			'consent_mode'   => array(
				'enabled'            => 1,
				'mode'               => 'advanced',
				'wait_for_update'    => 500,
				'ads_data_redaction' => 1,
				'url_passthrough'    => 0,
				'datalayer_events'   => 1,
				'microsoft_uet'      => 1,
				'microsoft_clarity'  => 1,
			),
			'blocking'       => array(
				'enabled'      => 1,
				'placeholders' => 1,
			),
			'exclusions'     => array(
				'page_ids'   => '',
				'hide_roles' => array(),
			),
			'log'            => array(
				'enabled'        => 1,
				'retention_days' => 365,
			),
			'policy_version' => 1,
			'uninstall_wipe' => 0,
		);
		/**
		 * Filter the default settings. Extensions register their own keys here.
		 *
		 * @param array $defaults Defaults.
		 */
		return apply_filters( 'cookiepile_default_settings', $defaults );
	}

	/**
	 * Field schema. Each field: tab, section, path, type, label, and optional help/options/min/max.
	 *
	 * @return array
	 */
	public static function schema() {
		$positions = array(
			'bottom' => __( 'Bottom', 'cookiepile' ),
			'top'    => __( 'Top', 'cookiepile' ),
		);
		$fields = array(
			// Banner.
			array( 'tab' => 'banner', 'path' => 'banner.layout', 'type' => 'select', 'label' => __( 'Layout', 'cookiepile' ), 'options' => array( 'bar' => __( 'Full-width bar', 'cookiepile' ), 'box' => __( 'Corner box', 'cookiepile' ), 'modal' => __( 'Center dialog', 'cookiepile' ) ) ),
			array( 'tab' => 'banner', 'path' => 'banner.position', 'type' => 'select', 'label' => __( 'Position', 'cookiepile' ), 'options' => $positions, 'help' => __( 'For the corner box, bottom is used.', 'cookiepile' ) ),
			array( 'tab' => 'banner', 'path' => 'banner.title', 'type' => 'text', 'label' => __( 'Title', 'cookiepile' ) ),
			array( 'tab' => 'banner', 'path' => 'banner.message', 'type' => 'textarea', 'label' => __( 'Message', 'cookiepile' ) ),
			array( 'tab' => 'banner', 'path' => 'banner.accept_label', 'type' => 'text', 'label' => __( 'Accept button', 'cookiepile' ) ),
			array( 'tab' => 'banner', 'path' => 'banner.reject_label', 'type' => 'text', 'label' => __( 'Reject button', 'cookiepile' ) ),
			array( 'tab' => 'banner', 'path' => 'banner.prefs_label', 'type' => 'text', 'label' => __( 'Preferences button', 'cookiepile' ) ),
			array( 'tab' => 'banner', 'path' => 'banner.save_label', 'type' => 'text', 'label' => __( 'Save button', 'cookiepile' ) ),
			array( 'tab' => 'banner', 'path' => 'banner.policy_page', 'type' => 'page', 'label' => __( 'Cookie policy page', 'cookiepile' ), 'help' => __( 'Linked from the banner. The banner is not shown on this page, so visitors can read it first.', 'cookiepile' ) ),
			array( 'tab' => 'banner', 'path' => 'banner.policy_label', 'type' => 'text', 'label' => __( 'Policy link text', 'cookiepile' ) ),
			array( 'tab' => 'banner', 'path' => 'banner.reject_equal', 'type' => 'checkbox', 'label' => __( 'Give "Reject all" the same prominence as "Accept all"', 'cookiepile' ), 'help' => __( 'Recommended. EU regulators and the Israeli Privacy Protection Authority treat a hidden or weaker reject option as a dark pattern.', 'cookiepile' ) ),
			array( 'tab' => 'banner', 'path' => 'banner.reopen_icon', 'type' => 'checkbox', 'label' => __( 'Show a small floating button so visitors can change their choice', 'cookiepile' ), 'help' => __( 'Withdrawing consent must be as easy as giving it. If you turn this off, add the [cookiepile_preferences] shortcode to your footer.', 'cookiepile' ) ),
			array( 'tab' => 'banner', 'path' => 'banner.reopen_side', 'type' => 'select', 'label' => __( 'Floating button side', 'cookiepile' ), 'options' => array( 'left' => __( 'Left', 'cookiepile' ), 'right' => __( 'Right', 'cookiepile' ) ) ),
			array( 'tab' => 'banner', 'path' => 'banner.reopen_x', 'type' => 'number', 'label' => __( 'Floating button distance from that side (px)', 'cookiepile' ), 'min' => 0, 'max' => 400, 'help' => __( 'Measured from whichever side you chose above, so it follows the setting rather than the text direction.', 'cookiepile' ) ),
			array( 'tab' => 'banner', 'path' => 'banner.reopen_y', 'type' => 'number', 'label' => __( 'Floating button distance from the bottom (px)', 'cookiepile' ), 'min' => 0, 'max' => 400, 'help' => __( 'Raise it to clear a chat bubble, a back to top button or anything else already sitting in that corner.', 'cookiepile' ) ),
			array( 'tab' => 'banner', 'path' => 'banner.reopen_z', 'type' => 'number', 'label' => __( 'Floating button stacking order', 'cookiepile' ), 'min' => 0, 'max' => 2147482999, 'help' => __( 'The CSS z-index of the floating button. The default of 300 keeps it above your page content and below anything your theme opens over the page, such as a cart drawer or a popup. Raise it only if your theme hides the button.', 'cookiepile' ) ),
			/*
			 * The cookie icon is the default. The options below are always present, so a site can
			 * always take the icon off its own front end in one click. A custom image address is
			 * added to this select through the cookiepile_settings_schema filter where available.
			 */
			array( 'tab' => 'banner', 'path' => 'banner.logo', 'type' => 'select', 'label' => __( 'Logo', 'cookiepile' ), 'options' => array( 'cookiepile' => __( 'The cookie icon', 'cookiepile' ), 'auto' => __( 'Automatic: the site icon, or the theme logo', 'cookiepile' ), 'site_icon' => __( 'Site icon', 'cookiepile' ), 'theme_logo' => __( 'Theme logo', 'cookiepile' ), 'none' => __( 'No logo', 'cookiepile' ) ), 'help' => __( 'Shown on the banner and in the preferences dialog. The small floating button always shows the cookie icon.', 'cookiepile' ) ),
			array( 'tab' => 'banner', 'path' => 'banner.color_mode', 'type' => 'select', 'label' => __( 'Colors', 'cookiepile' ), 'options' => array( 'auto' => __( 'Automatic: light or dark, to match the site', 'cookiepile' ), 'light' => __( 'Light', 'cookiepile' ), 'dark' => __( 'Dark', 'cookiepile' ), 'custom' => __( 'Custom background and text colors', 'cookiepile' ) ), 'help' => __( 'Automatic reads the page background in the visitor browser and picks a light or dark banner. The button color below is used in every mode.', 'cookiepile' ) ),
			array( 'tab' => 'banner', 'path' => 'banner.bg_color', 'type' => 'color', 'label' => __( 'Background color', 'cookiepile' ) ),
			array( 'tab' => 'banner', 'path' => 'banner.text_color', 'type' => 'color', 'label' => __( 'Text color', 'cookiepile' ) ),
			array( 'tab' => 'banner', 'path' => 'banner.accent_mode', 'type' => 'select', 'label' => __( 'Button color source', 'cookiepile' ), 'options' => array( 'auto' => __( 'Automatic: match the site', 'cookiepile' ), 'custom' => __( 'Use the button color below', 'cookiepile' ) ), 'help' => __( 'Automatic looks for your theme\'s own accent color in the visitor browser (theme palette first, then a button, then a link) and uses it, picking readable button text to go with it. If it finds nothing, the button color below is used.', 'cookiepile' ) ),
			array( 'tab' => 'banner', 'path' => 'banner.accent_color', 'type' => 'color', 'label' => __( 'Button color', 'cookiepile' ), 'dim_when' => array( 'path' => 'banner.accent_mode', 'value' => 'auto', 'note' => __( 'Not in use: Button color source is set to Automatic, so the color is taken from your theme. Switch it to "Use the button color below" to choose your own.', 'cookiepile' ) ) ),
			array( 'tab' => 'banner', 'path' => 'banner.accent_text', 'type' => 'color', 'label' => __( 'Button text color', 'cookiepile' ) ),
			array( 'tab' => 'banner', 'path' => 'banner.radius', 'type' => 'number', 'label' => __( 'Corner radius (px)', 'cookiepile' ), 'min' => 0, 'max' => 24 ),
			array( 'tab' => 'banner', 'path' => 'banner.font_size', 'type' => 'select', 'label' => __( 'Font size', 'cookiepile' ), 'options' => array( '13' => '13px', '14' => '14px', '15' => '15px', '16' => '16px', '17' => '17px' ) ),
			array( 'tab' => 'banner', 'path' => 'banner.branding', 'type' => 'checkbox', 'label' => __( 'Show a small "Cookie consent by CookiePile" line in the preferences dialog', 'cookiepile' ), 'help' => __( 'Off by default. Nothing is shown to your visitors unless you switch this on. It appears only inside the preferences dialog, never on the banner itself.', 'cookiepile' ) ),

			// Categories.
			array( 'tab' => 'categories', 'path' => 'categories.necessary_label', 'type' => 'text', 'label' => __( 'Necessary: name', 'cookiepile' ) ),
			array( 'tab' => 'categories', 'path' => 'categories.necessary_desc', 'type' => 'textarea', 'label' => __( 'Necessary: description', 'cookiepile' ) ),
			array( 'tab' => 'categories', 'path' => 'categories.preferences_label', 'type' => 'text', 'label' => __( 'Preferences: name', 'cookiepile' ) ),
			array( 'tab' => 'categories', 'path' => 'categories.preferences_desc', 'type' => 'textarea', 'label' => __( 'Preferences: description', 'cookiepile' ) ),
			array( 'tab' => 'categories', 'path' => 'categories.statistics_label', 'type' => 'text', 'label' => __( 'Statistics: name', 'cookiepile' ) ),
			array( 'tab' => 'categories', 'path' => 'categories.statistics_desc', 'type' => 'textarea', 'label' => __( 'Statistics: description', 'cookiepile' ) ),
			array( 'tab' => 'categories', 'path' => 'categories.marketing_label', 'type' => 'text', 'label' => __( 'Marketing: name', 'cookiepile' ) ),
			array( 'tab' => 'categories', 'path' => 'categories.marketing_desc', 'type' => 'textarea', 'label' => __( 'Marketing: description', 'cookiepile' ) ),

			// Consent signals.
			array( 'tab' => 'signals', 'path' => 'consent_mode.enabled', 'type' => 'checkbox', 'label' => __( 'Send Google Consent Mode v2 signals', 'cookiepile' ), 'help' => __( 'Adds the consent default to the very top of <head>, before any Google tag, and sends an update when the visitor chooses. Works with gtag.js, Google Tag Manager and Site Kit.', 'cookiepile' ) ),
			array( 'tab' => 'signals', 'path' => 'consent_mode.mode', 'type' => 'select', 'label' => __( 'Consent Mode type', 'cookiepile' ), 'options' => array( 'advanced' => __( 'Advanced: Google tags load, send cookieless signals until consent', 'cookiepile' ), 'basic' => __( 'Basic: Google tags are blocked until consent', 'cookiepile' ) ), 'help' => __( 'Advanced keeps modeled conversions in Google Ads and GA4. Basic sends nothing at all before consent. Your legal advisor can tell you which fits your situation.', 'cookiepile' ) ),
			array( 'tab' => 'signals', 'path' => 'consent_mode.wait_for_update', 'type' => 'number', 'label' => __( 'wait_for_update (ms)', 'cookiepile' ), 'min' => 0, 'max' => 2000 ),
			array( 'tab' => 'signals', 'path' => 'consent_mode.ads_data_redaction', 'type' => 'checkbox', 'label' => __( 'Redact ads data while ad_storage is denied (ads_data_redaction)', 'cookiepile' ) ),
			array( 'tab' => 'signals', 'path' => 'consent_mode.url_passthrough', 'type' => 'checkbox', 'label' => __( 'Pass ad click info through URLs while cookies are denied (url_passthrough)', 'cookiepile' ) ),
			array( 'tab' => 'signals', 'path' => 'consent_mode.datalayer_events', 'type' => 'checkbox', 'label' => __( 'Push a cookiepile_consent_update event to the dataLayer', 'cookiepile' ), 'help' => __( 'Use it as a trigger in Google Tag Manager. The event carries cookiepile_statistics, cookiepile_marketing and cookiepile_preferences as true or false.', 'cookiepile' ) ),
			array( 'tab' => 'signals', 'path' => 'consent_mode.microsoft_uet', 'type' => 'checkbox', 'label' => __( 'Send Microsoft Advertising (UET) consent', 'cookiepile' ) ),
			array( 'tab' => 'signals', 'path' => 'consent_mode.microsoft_clarity', 'type' => 'checkbox', 'label' => __( 'Send Microsoft Clarity consent (ConsentV2)', 'cookiepile' ), 'help' => __( 'Clarity requires a consent signal for visitors from the EEA, UK and Switzerland.', 'cookiepile' ) ),

			// Blocking.
			array( 'tab' => 'blocking', 'path' => 'blocking.enabled', 'type' => 'checkbox', 'label' => __( 'Block known tracking scripts until the visitor consents', 'cookiepile' ), 'help' => __( 'Scripts from the services listed below are held back until their category is allowed. In Advanced Consent Mode, Google and Microsoft tags are not blocked, because they respect the consent signals themselves.', 'cookiepile' ) ),
			array( 'tab' => 'blocking', 'path' => 'blocking.placeholders', 'type' => 'checkbox', 'label' => __( 'Replace blocked video and map embeds with a click-to-load placeholder', 'cookiepile' ) ),

			// Settings.
			array( 'tab' => 'settings', 'path' => 'exclusions.page_ids', 'type' => 'text', 'label' => __( 'Do not show the banner on these page IDs', 'cookiepile' ), 'help' => __( 'Comma-separated, for example 12, 40. The cookie policy page is always excluded.', 'cookiepile' ) ),
			array( 'tab' => 'settings', 'path' => 'exclusions.hide_roles', 'type' => 'roles', 'label' => __( 'Do not show the banner to logged-in users with these roles', 'cookiepile' ) ),
			array( 'tab' => 'settings', 'path' => 'log.enabled', 'type' => 'checkbox', 'label' => __( 'Keep a consent log on this site', 'cookiepile' ), 'help' => __( 'Stores a random consent ID, the choice, the policy version, the date and a salted hash of a shortened IP address. Nothing is sent anywhere.', 'cookiepile' ) ),
			array( 'tab' => 'settings', 'path' => 'log.retention_days', 'type' => 'number', 'label' => __( 'Keep log entries for (days)', 'cookiepile' ), 'min' => 30, 'max' => 1825 ),
			array( 'tab' => 'settings', 'path' => 'policy_version', 'type' => 'number', 'label' => __( 'Consent version', 'cookiepile' ), 'min' => 1, 'max' => 9999, 'help' => __( 'Raise this number when your cookie use changes. Every visitor is asked again.', 'cookiepile' ) ),
			array( 'tab' => 'settings', 'path' => 'uninstall_wipe', 'type' => 'checkbox', 'label' => __( 'Delete all CookiePile data when the plugin is deleted', 'cookiepile' ), 'help' => __( 'Off by default, so deleting and reinstalling never loses your settings or your consent log.', 'cookiepile' ), 'danger' => true ),
		);
		/**
		 * Filter the settings schema. Extensions append their own fields.
		 *
		 * @param array $fields Fields.
		 */
		return apply_filters( 'cookiepile_settings_schema', $fields );
	}

	/**
	 * Current settings merged over defaults.
	 *
	 * @return array
	 */
	public static function all() {
		if ( null === self::$cache ) {
			$saved       = get_option( self::OPTION, array() );
			self::$cache = self::localize( self::merge( self::defaults(), is_array( $saved ) ? $saved : array() ) );
		}
		return self::$cache;
	}

	/**
	 * The visitor-facing default texts in English, exactly as written in defaults(). A stored text
	 * that is empty or still equal to one of these was never customized, so it is replaced by the
	 * default in the current language. That way the banner follows the site language (and the page
	 * language on WPML and Polylang sites) until the owner writes their own text.
	 *
	 * @return array
	 */
	public static function english_texts() {
		return array(
			'banner'     => array(
				'title'        => 'We value your privacy',
				'message'      => 'We use cookies to run this site, measure traffic and improve our marketing. Choose which ones you allow. You can change your mind at any time.',
				'accept_label' => 'Accept all',
				'reject_label' => 'Reject all',
				'prefs_label'  => 'Preferences',
				'save_label'   => 'Save choices',
				'policy_label' => 'Cookie policy',
			),
			'categories' => array(
				'preferences_label' => 'Preferences',
				'preferences_desc'  => 'Remember choices you make, such as language or region.',
				'statistics_label'  => 'Statistics',
				'statistics_desc'   => 'Help us understand how visitors use the site, so we can improve it.',
				'marketing_label'   => 'Marketing',
				'marketing_desc'    => 'Used to show relevant ads and measure how well they work.',
				'necessary_label'   => 'Necessary',
				'necessary_desc'    => 'Required for the site to work. These cannot be switched off.',
			),
		);
	}

	/**
	 * Swap uncustomized texts for the default in the current language.
	 *
	 * @param array $settings Merged settings.
	 * @return array
	 */
	private static function localize( $settings ) {
		$defaults = self::defaults();
		foreach ( self::english_texts() as $group => $texts ) {
			foreach ( $texts as $key => $english ) {
				$value = isset( $settings[ $group ][ $key ] ) ? (string) $settings[ $group ][ $key ] : '';
				if ( '' === trim( $value ) || $value === $english ) {
					$settings[ $group ][ $key ] = $defaults[ $group ][ $key ];
				}
			}
		}
		return $settings;
	}

	/**
	 * Store uncustomized texts as empty, so they keep following the site language.
	 *
	 * @param array $settings Settings about to be saved.
	 * @return array
	 */
	private static function unlocalize( $settings ) {
		$defaults = self::defaults();
		foreach ( self::english_texts() as $group => $texts ) {
			foreach ( $texts as $key => $english ) {
				$value = isset( $settings[ $group ][ $key ] ) ? (string) $settings[ $group ][ $key ] : '';
				if ( $value === $english || $value === (string) $defaults[ $group ][ $key ] ) {
					$settings[ $group ][ $key ] = '';
				}
			}
		}
		return $settings;
	}

	/**
	 * Read one value by dotted path.
	 *
	 * @param string $path    For example banner.title.
	 * @param mixed  $default Fallback.
	 * @return mixed
	 */
	public static function get( $path, $default = null ) {
		$node = self::all();
		foreach ( explode( '.', $path ) as $key ) {
			if ( ! is_array( $node ) || ! array_key_exists( $key, $node ) ) {
				return $default;
			}
			$node = $node[ $key ];
		}
		return $node;
	}

	/**
	 * Save a raw array after sanitizing it against the schema. Unknown keys are dropped.
	 *
	 * @param array $input Raw input (already unslashed).
	 * @param array $tabs  Only fields on these tabs are taken from $input; others keep their value.
	 */
	public static function save( $input, $tabs = array() ) {
		$current = self::all();
		foreach ( self::schema() as $field ) {
			if ( $tabs && ! in_array( $field['tab'], $tabs, true ) ) {
				continue;
			}
			$raw   = self::dig( $input, $field['path'] );
			$value = self::sanitize_field( $field, $raw );
			self::put( $current, $field['path'], $value );
		}
		update_option( self::OPTION, self::unlocalize( $current ), true );
		self::$cache = null;
	}

	/**
	 * Replace the whole store from an import, sanitized field by field.
	 *
	 * @param array $input Decoded JSON.
	 */
	public static function import( $input ) {
		self::$cache = self::defaults();
		update_option( self::OPTION, self::$cache, true );
		self::save( $input );
	}

	/**
	 * Sanitize one value by field type.
	 *
	 * @param array $field Field.
	 * @param mixed $raw   Raw value (null when absent).
	 * @return mixed
	 */
	public static function sanitize_field( $field, $raw ) {
		switch ( $field['type'] ) {
			case 'checkbox':
				return empty( $raw ) ? 0 : 1;
			case 'number':
				$n = is_numeric( $raw ) ? (int) $raw : (int) self::dig( self::defaults(), $field['path'] );
				if ( isset( $field['min'] ) ) {
					$n = max( (int) $field['min'], $n );
				}
				if ( isset( $field['max'] ) ) {
					$n = min( (int) $field['max'], $n );
				}
				return $n;
			case 'select':
				$raw = is_scalar( $raw ) ? (string) $raw : '';
				return array_key_exists( $raw, $field['options'] ) ? $raw : (string) self::dig( self::defaults(), $field['path'] );
			case 'color':
				$c = sanitize_hex_color( is_scalar( $raw ) ? (string) $raw : '' );
				return $c ? $c : (string) self::dig( self::defaults(), $field['path'] );
			case 'page':
				return absint( $raw );
			case 'textarea':
				return sanitize_textarea_field( is_scalar( $raw ) ? (string) $raw : '' );
			case 'roles':
				$roles = is_array( $raw ) ? array_map( 'sanitize_key', $raw ) : array();
				$valid = array_keys( wp_roles()->get_names() );
				return array_values( array_intersect( $roles, $valid ) );
			case 'lines':
				$lines = preg_split( '/\r\n|\r|\n/', is_scalar( $raw ) ? (string) $raw : '' );
				$out   = array();
				foreach ( $lines as $line ) {
					$line = esc_url_raw( trim( $line ) );
					if ( $line ) {
						$out[] = $line;
					}
				}
				return implode( "\n", array_slice( array_unique( $out ), 0, 200 ) );
			case 'email':
				return sanitize_email( is_scalar( $raw ) ? (string) $raw : '' );
			case 'url':
				return esc_url_raw( is_scalar( $raw ) ? trim( (string) $raw ) : '', array( 'http', 'https' ) );
			case 'text':
			default:
				return sanitize_text_field( is_scalar( $raw ) ? (string) $raw : '' );
		}
	}

	/**
	 * Recursive merge where saved scalars win and missing keys fall back to defaults.
	 *
	 * @param array $defaults Defaults.
	 * @param array $saved    Saved.
	 * @return array
	 */
	private static function merge( $defaults, $saved ) {
		foreach ( $saved as $key => $value ) {
			if ( isset( $defaults[ $key ] ) && is_array( $defaults[ $key ] ) && is_array( $value ) && ! wp_is_numeric_array( $defaults[ $key ] ) ) {
				$defaults[ $key ] = self::merge( $defaults[ $key ], $value );
			} else {
				$defaults[ $key ] = $value;
			}
		}
		return $defaults;
	}

	/**
	 * Read a dotted path from an array.
	 *
	 * @param array  $arr  Array.
	 * @param string $path Path.
	 * @return mixed|null
	 */
	private static function dig( $arr, $path ) {
		foreach ( explode( '.', $path ) as $key ) {
			if ( ! is_array( $arr ) || ! array_key_exists( $key, $arr ) ) {
				return null;
			}
			$arr = $arr[ $key ];
		}
		return $arr;
	}

	/**
	 * Write a dotted path into an array.
	 *
	 * @param array  $arr   Array (by reference).
	 * @param string $path  Path.
	 * @param mixed  $value Value.
	 */
	private static function put( &$arr, $path, $value ) {
		$keys = explode( '.', $path );
		$last = array_pop( $keys );
		$node = &$arr;
		foreach ( $keys as $key ) {
			if ( ! isset( $node[ $key ] ) || ! is_array( $node[ $key ] ) ) {
				$node[ $key ] = array();
			}
			$node = &$node[ $key ];
		}
		$node[ $last ] = $value;
	}

	/**
	 * Forget the request cache (after an external write).
	 */
	public static function flush() {
		self::$cache = null;
	}
}
