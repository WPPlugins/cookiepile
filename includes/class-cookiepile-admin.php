<?php
/**
 * Admin screen: one menu page with tabs.
 *
 * Form tabs are rendered from the settings schema. Extensions add tabs through the
 * `cookiepile_admin_tabs` filter; each tab is array( 'label' => ..., 'render' => callable ) or
 * array( 'label' => ..., 'form' => true ) for a schema-driven form.
 *
 * @package CookiePile
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Admin UI.
 */
class CookiePile_Admin {

	const SLUG = 'cookiepile';

	/**
	 * Hook in.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'menu_icon_style' ) );
		add_action( 'admin_post_cookiepile_save', array( __CLASS__, 'handle_save' ) );
		add_action( 'admin_post_cookiepile_service_add', array( __CLASS__, 'handle_service_add' ) );
		add_action( 'admin_post_cookiepile_service_delete', array( __CLASS__, 'handle_service_delete' ) );
		add_action( 'admin_post_cookiepile_export', array( __CLASS__, 'handle_export' ) );
		add_action( 'admin_post_cookiepile_import', array( __CLASS__, 'handle_import' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( COOKIEPILE_FILE ), array( __CLASS__, 'action_links' ) );
	}

	/**
	 * Settings link on the Plugins screen.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Settings', 'cookiepile' ) . '</a>' );
		return $links;
	}

	/**
	 * Admin URL of a tab.
	 *
	 * @param string $tab  Tab.
	 * @param array  $args Extra query args.
	 * @return string
	 */
	public static function url( $tab = '', $args = array() ) {
		$base = array( 'page' => self::SLUG );
		if ( $tab ) {
			$base['tab'] = $tab;
		}
		return add_query_arg( array_merge( $base, $args ), admin_url( 'admin.php' ) );
	}

	/**
	 * Register the menu.
	 */
	public static function menu() {
		$icon = COOKIEPILE_URL . 'assets/img/menu-icon.png';
		add_menu_page( __( 'CookiePile', 'cookiepile' ), __( 'CookiePile', 'cookiepile' ), 'manage_options', self::SLUG, array( __CLASS__, 'render' ), $icon, 81 );
	}

	/**
	 * Show the colored menu icon at full strength and the right size on every admin page.
	 * Registered with no source on purpose: a handful of rules for the admin menu only, added as
	 * inline CSS on a style handle rather than printed as a <style> tag.
	 */
	public static function menu_icon_style() {
		$handle = 'cookiepile-menu-icon';
		wp_register_style( $handle, false, array(), COOKIEPILE_VERSION );
		wp_enqueue_style( $handle );
		wp_add_inline_style( $handle, '#adminmenu .toplevel_page_' . self::SLUG . ' .wp-menu-image img{width:20px;height:20px;padding:7px 0 0;opacity:1}' );
	}

	/**
	 * Tabs.
	 *
	 * @return array
	 */
	public static function tabs() {
		$tabs = array(
			'banner'      => array( 'label' => __( 'Banner', 'cookiepile' ), 'form' => true ),
			'categories'  => array( 'label' => __( 'Categories', 'cookiepile' ), 'form' => true ),
			'signals'     => array( 'label' => __( 'Consent signals', 'cookiepile' ), 'form' => true ),
			'blocking'    => array( 'label' => __( 'Blocking', 'cookiepile' ), 'form' => true, 'after' => array( __CLASS__, 'render_services' ) ),
			'diagnostics' => array( 'label' => __( 'Tracking Diagnostics', 'cookiepile' ), 'render' => array( __CLASS__, 'render_diagnostics' ) ),
			'scanner'     => array( 'label' => __( 'Cookie scanner', 'cookiepile' ), 'render' => array( __CLASS__, 'render_scanner' ) ),
			'log'         => array( 'label' => __( 'Consent log', 'cookiepile' ), 'render' => array( __CLASS__, 'render_log' ) ),
			'settings'    => array( 'label' => __( 'Settings', 'cookiepile' ), 'form' => true, 'after' => array( __CLASS__, 'render_backup' ) ),
			'pro'         => array( 'label' => __( 'Free vs Pro', 'cookiepile' ), 'render' => array( __CLASS__, 'render_comparison' ) ),
		);
		/**
		 * Filter the admin tabs.
		 *
		 * @param array $tabs Tabs.
		 */
		return apply_filters( 'cookiepile_admin_tabs', $tabs );
	}

	/**
	 * Current tab (validated against the tab list).
	 *
	 * @return string
	 */
	private static function current_tab() {
		$tabs = self::tabs();
		$tab  = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'banner'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- tab navigation only.
		return isset( $tabs[ $tab ] ) ? $tab : 'banner';
	}

	/**
	 * Admin assets, only on our screen.
	 *
	 * @param string $hook Screen hook.
	 */
	public static function assets( $hook ) {
		if ( 'toplevel_page_' . self::SLUG !== $hook ) {
			return;
		}
		wp_enqueue_style( 'wp-color-picker' );
		wp_register_style( 'cookiepile-admin', COOKIEPILE_URL . 'assets/css/cookiepile-admin.css', array(), CookiePile_Banner::ver( 'assets/css/cookiepile-admin.css' ) );
		wp_enqueue_style( 'cookiepile-admin' );
		wp_register_script( 'cookiepile-admin', COOKIEPILE_URL . 'assets/js/cookiepile-admin.js', array( 'jquery', 'wp-color-picker' ), CookiePile_Banner::ver( 'assets/js/cookiepile-admin.js' ), true );
		wp_localize_script(
			'cookiepile-admin',
			'cookiepileAdmin',
			array(
				'rest'      => esc_url_raw( rest_url( 'cookiepile/v1/' ) ),
				'nonce'     => wp_create_nonce( 'wp_rest' ),
				'diagNonce' => wp_create_nonce( 'cookiepile_diag' ),
				'home'      => esc_url_raw( home_url( '/' ) ),
				'sitemap'   => esc_url_raw( home_url( '/wp-sitemap.xml' ) ),
				'services'  => CookiePile_Services::for_js(),
				'mode'      => CookiePile_Settings::get( 'consent_mode.mode', 'advanced' ),
				'i18n'      => self::js_strings(),
			)
		);
		wp_enqueue_script( 'cookiepile-admin' );
		/**
		 * Fires after the admin assets are enqueued on the CookiePile screen.
		 */
		do_action( 'cookiepile_admin_assets' );
	}

	/**
	 * Strings used by the admin script.
	 *
	 * @return array
	 */
	private static function js_strings() {
		return array(
			'running'        => __( 'Running...', 'cookiepile' ),
			'run'            => __( 'Run diagnostics', 'cookiepile' ),
			'static'         => __( 'Page source (as an anonymous visitor)', 'cookiepile' ),
			'runtime'        => __( 'In the browser (no choice, reject, accept)', 'cookiepile' ),
			'none'           => __( 'Before any choice', 'cookiepile' ),
			'reject'         => __( 'After "Reject all"', 'cookiepile' ),
			'accept'         => __( 'After "Accept all"', 'cookiepile' ),
			'critical'       => __( 'Critical', 'cookiepile' ),
			'warning'        => __( 'Warning', 'cookiepile' ),
			'ok'             => __( 'OK', 'cookiepile' ),
			'info'           => __( 'Info', 'cookiepile' ),
			/* translators: %s: service or host name. */
			'leakRequest'    => __( '%s sent a request before the visitor agreed.', 'cookiepile' ),
			/* translators: %s: service or host name. */
			'leakRequestRej' => __( '%s sent a request after the visitor rejected it.', 'cookiepile' ),
			/* translators: %s: cookie names. */
			'leakCookie'     => __( 'Tracking cookies were set without consent: %s', 'cookiepile' ),
			'googleDenied'   => __( 'Google tags sent cookieless pings with consent denied (gcs=G100). This is how Advanced Consent Mode should look.', 'cookiepile' ),
			'googleGranted'  => __( 'Google tags reported consent GRANTED before the visitor agreed (gcs=G111). The consent default is not reaching them.', 'cookiepile' ),
			'googleAccepted' => __( 'After "Accept all", Google tags report consent granted (gcs=G111).', 'cookiepile' ),
			'googleStuck'    => __( 'After "Accept all", Google tags still report consent denied. The consent update is not reaching them.', 'cookiepile' ),
			'nothingSeen'    => __( 'No tracking requests were seen in your browser. Some plugins hide tags from logged-in administrators; the page source check above covers those.', 'cookiepile' ),
			'cleanNone'      => __( 'No tracking requests or cookies before a choice.', 'cookiepile' ),
			'cleanReject'    => __( 'No tracking requests or cookies after "Reject all".', 'cookiepile' ),
			/* translators: %s: list of services. */
			'acceptLoaded'   => __( 'After "Accept all", these services loaded: %s', 'cookiepile' ),
			'frameFailed'    => __( 'The page could not be loaded in a frame (it may send X-Frame-Options or a Content-Security-Policy that blocks framing). The page source check still ran.', 'cookiepile' ),
			/* translators: 1: critical count, 2: warning count. */
			'summary'        => __( '%1$d critical, %2$d warnings', 'cookiepile' ),
			/* translators: 1: current page number, 2: total pages. */
			'scanRunning'    => __( 'Scanning page %1$d of %2$d...', 'cookiepile' ),
			'scanDone'       => __( 'Scan finished and saved. The [cookiepile_cookie_list] shortcode now shows these results.', 'cookiepile' ),
			'scanServices'   => __( 'Known services found', 'cookiepile' ),
			'scanCookies'    => __( 'Cookies found', 'cookiepile' ),
			'scanUnknown'    => __( 'Third-party addresses CookiePile does not know yet (add them under Blocking if they track visitors)', 'cookiepile' ),
			'sitemapFail'    => __( 'Could not read the sitemap. Paste the addresses instead.', 'cookiepile' ),
			'unknownCookie'  => __( 'unknown', 'cookiepile' ),
			'noUrls'         => __( 'Add at least one address of this site.', 'cookiepile' ),
		);
	}

	/**
	 * Render the screen.
	 */
	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$tabs    = self::tabs();
		$current = self::current_tab();
		echo '<div class="wrap cookiepile-admin">';
		echo '<h1 class="cookiepile-admin-title">' . esc_html__( 'CookiePile', 'cookiepile' ) . '</h1>';
		self::status_bar();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display-only notice flag.
		if ( isset( $_GET['cookiepile_notice'] ) ) {
			$notice = sanitize_key( wp_unslash( $_GET['cookiepile_notice'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display-only notice flag.
			$texts  = array(
				'saved'    => array( 'success', __( 'Settings saved.', 'cookiepile' ) ),
				'imported' => array( 'success', __( 'Settings imported.', 'cookiepile' ) ),
				'service'  => array( 'success', __( 'Service saved.', 'cookiepile' ) ),
				'deleted'  => array( 'success', __( 'Service removed.', 'cookiepile' ) ),
				'error'    => array( 'error', __( 'That did not work. Check the form and try again.', 'cookiepile' ) ),
			);
			if ( isset( $texts[ $notice ] ) ) {
				printf( '<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>', esc_attr( $texts[ $notice ][0] ), esc_html( $texts[ $notice ][1] ) );
			}
		}
		echo '<nav class="nav-tab-wrapper">';
		foreach ( $tabs as $key => $tab ) {
			printf( '<a href="%1$s" class="nav-tab%2$s">%3$s</a>', esc_url( self::url( $key ) ), $key === $current ? ' nav-tab-active' : '', esc_html( $tab['label'] ) );
		}
		echo '</nav><div class="cookiepile-tab">';
		$tab = $tabs[ $current ];
		if ( ! empty( $tab['form'] ) ) {
			self::render_form( $current );
		}
		if ( ! empty( $tab['render'] ) && is_callable( $tab['render'] ) ) {
			call_user_func( $tab['render'] );
		}
		if ( ! empty( $tab['after'] ) && is_callable( $tab['after'] ) ) {
			call_user_func( $tab['after'] );
		}
		echo '</div></div>';
	}

	/**
	 * Plan comparison table, shown on this plugin's own screen only.
	 */
	public static function render_comparison() {
		$yes  = '<span class="cookiepile-yes" aria-label="' . esc_attr__( 'Included', 'cookiepile' ) . '">&#10003;</span>';
		$no   = '<span class="cookiepile-no" aria-label="' . esc_attr__( 'Not included', 'cookiepile' ) . '">&#10005;</span>';
		$rows = array(
			array( __( 'Cookie banner and preferences dialog, the site icon or theme logo, automatic light or dark colors', 'cookiepile' ), true ),
			array( __( 'Banner texts in the site language', 'cookiepile' ), true ),
			array( __( 'Google Consent Mode v2 (Basic and Advanced)', 'cookiepile' ), true ),
			array( __( 'GTM dataLayer event and WP Consent API', 'cookiepile' ), true ),
			array( __( 'Microsoft UET and Clarity consent', 'cookiepile' ), true ),
			array( __( 'Script and embed blocking', 'cookiepile' ), true ),
			array( __( 'Tracking Diagnostics', 'cookiepile' ), true ),
			array( __( 'Cookie scanner and cookie list shortcode', 'cookiepile' ), true ),
			array( __( 'Consent log on your site', 'cookiepile' ), true ),
			array( __( 'Settings export and import', 'cookiepile' ), true ),
			array( __( 'Your own image as the banner logo', 'cookiepile' ), false ),
			array( __( 'Meta and TikTok pixel consent APIs', 'cookiepile' ), false ),
			array( __( 'Region rules and Global Privacy Control', 'cookiepile' ), false ),
			array( __( 'Weekly monitoring with email alerts', 'cookiepile' ), false ),
			array( __( 'Client-ready report', 'cookiepile' ), false ),
			array( __( 'Consent log export and statistics', 'cookiepile' ), false ),
			array( __( 'Priority email support', 'cookiepile' ), false ),
		);
		echo '<p class="cookiepile-lead">' . esc_html__( 'Everything in the free version stays free. Pro adds pixel consent, region rules and monitoring for sites that run paid ads or manage clients.', 'cookiepile' ) . '</p>';
		echo '<table class="widefat striped cookiepile-compare"><thead><tr><th scope="col">' . esc_html__( 'Feature', 'cookiepile' ) . '</th><th scope="col">' . esc_html__( 'Free', 'cookiepile' ) . '</th><th scope="col">' . esc_html__( 'Pro', 'cookiepile' ) . '</th></tr></thead><tbody>';
		foreach ( $rows as $row ) {
			echo '<tr><td>' . esc_html( $row[0] ) . '</td><td>' . ( $row[1] ? $yes : $no ) . '</td><td>' . $yes . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $yes and $no are fixed markup built above with escaped attributes.
		}
		echo '</tbody></table>';
		$upgrade = 'https://cookiepile.com/#pricing';
		$trial   = '';
		if ( function_exists( 'cookiepile_fs' ) ) {
			$fs = cookiepile_fs();
			if ( method_exists( $fs, 'get_upgrade_url' ) && is_string( $fs->get_upgrade_url() ) ) {
				$upgrade = $fs->get_upgrade_url();
			}
			if ( method_exists( $fs, 'get_trial_url' ) && is_string( $fs->get_trial_url() ) ) {
				$trial = $fs->get_trial_url();
			}
		}
		echo '<p class="cookiepile-compare-actions"><a class="button button-primary" href="' . esc_url( $upgrade ) . '">' . esc_html__( 'See Pro plans', 'cookiepile' ) . '</a>';
		if ( $trial ) {
			echo ' <a class="button" href="' . esc_url( $trial ) . '">' . esc_html__( 'Start a 14-day free trial', 'cookiepile' ) . '</a>';
		}
		echo '</p><p class="description">' . esc_html__( 'The trial needs no card. Plans for 1, 5 or 20 sites, monthly or yearly.', 'cookiepile' ) . '</p>';
	}

	/**
	 * Small status bar above the tabs.
	 */
	private static function status_bar() {
		$last  = get_option( 'cookiepile_diag_last', array() );
		$items = array();
		if ( $last ) {
			$bad     = (int) $last['summary']['critical'];
			$items[] = sprintf(
				'<span class="cookiepile-pill %1$s">%2$s</span>',
				$bad ? 'is-bad' : 'is-good',
				esc_html(
					sprintf(
						/* translators: 1: critical count, 2: date. */
						__( 'Last diagnostics: %1$d critical (%2$s)', 'cookiepile' ),
						$bad,
						wp_date( get_option( 'date_format' ), (int) $last['time'] )
					)
				)
			);
		} else {
			$items[] = '<span class="cookiepile-pill is-warn">' . esc_html__( 'Diagnostics not run yet', 'cookiepile' ) . '</span>';
		}
		$items[] = CookiePile_WP_Consent_API::available()
			? '<span class="cookiepile-pill is-good">' . esc_html__( 'WP Consent API connected', 'cookiepile' ) . '</span>'
			: '<span class="cookiepile-pill">' . esc_html__( 'WP Consent API not installed', 'cookiepile' ) . '</span>';
		/**
		 * Filter the status bar items (HTML, already escaped).
		 *
		 * @param string[] $items Items.
		 */
		$items = apply_filters( 'cookiepile_status_items', $items );
		echo '<p class="cookiepile-status">' . wp_kses_post( implode( ' ', $items ) ) . '</p>';
	}

	/**
	 * Schema-driven form for a tab.
	 *
	 * @param string $tab Tab.
	 */
	private static function render_form( $tab ) {
		$fields = array_filter(
			CookiePile_Settings::schema(),
			function ( $f ) use ( $tab ) {
				return $f['tab'] === $tab;
			}
		);
		if ( ! $fields ) {
			return;
		}
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'cookiepile_save' );
		echo '<input type="hidden" name="action" value="cookiepile_save"><input type="hidden" name="tab" value="' . esc_attr( $tab ) . '">';
		echo '<table class="form-table" role="presentation"><tbody>';
		foreach ( $fields as $field ) {
			self::render_field( $field );
		}
		echo '</tbody></table>';
		submit_button( __( 'Save changes', 'cookiepile' ) );
		echo '</form>';
	}

	/**
	 * One field row.
	 *
	 * @param array $field Field.
	 */
	private static function render_field( $field ) {
		$value = CookiePile_Settings::get( $field['path'] );
		$name  = 'cookiepile[' . str_replace( '.', '][', $field['path'] ) . ']';
		$id    = 'cookiepile-' . str_replace( '.', '-', $field['path'] );
		echo '<tr class="' . ( ! empty( $field['danger'] ) ? 'cookiepile-danger' : '' ) . '"';
		/*
		 * A field that only applies while another one holds a certain value. The row carries the
		 * controlling field's id and value, and cookiepile-admin.js dims and disables it live.
		 * Nothing here depends on JavaScript for correctness: the value still posts either way,
		 * see the hidden twin in the 'color' case below.
		 *
		 * Printed here rather than built into a variable first. Plugin Check cannot see that a
		 * pre-escaped string was escaped, and flags it as unescaped output; passing each value
		 * through esc_attr() inside the printf is the same result with nothing to argue about.
		 */
		if ( ! empty( $field['dim_when'] ) ) {
			printf(
				' data-cookiepile-dim-field="%1$s" data-cookiepile-dim-value="%2$s"',
				esc_attr( 'cookiepile-' . str_replace( '.', '-', $field['dim_when']['path'] ) ),
				esc_attr( $field['dim_when']['value'] )
			);
		}
		echo '><th scope="row"><label for="' . esc_attr( $id ) . '">' . esc_html( $field['label'] ) . '</label></th><td>';
		switch ( $field['type'] ) {
			case 'checkbox':
				printf( '<input type="hidden" name="%1$s" value="0"><label><input type="checkbox" id="%2$s" name="%1$s" value="1" %3$s> %4$s</label>', esc_attr( $name ), esc_attr( $id ), checked( 1, (int) $value, false ), esc_html__( 'On', 'cookiepile' ) );
				break;
			case 'textarea':
				printf( '<textarea id="%1$s" name="%2$s" rows="3" class="large-text">%3$s</textarea>', esc_attr( $id ), esc_attr( $name ), esc_textarea( (string) $value ) );
				break;
			case 'lines':
				printf( '<textarea id="%1$s" name="%2$s" rows="5" class="large-text code">%3$s</textarea>', esc_attr( $id ), esc_attr( $name ), esc_textarea( (string) $value ) );
				break;
			case 'number':
				printf( '<input type="number" id="%1$s" name="%2$s" value="%3$d" min="%4$d" max="%5$d" class="small-text">', esc_attr( $id ), esc_attr( $name ), (int) $value, isset( $field['min'] ) ? (int) $field['min'] : 0, isset( $field['max'] ) ? (int) $field['max'] : 99999 );
				break;
			case 'select':
				printf( '<select id="%1$s" name="%2$s">', esc_attr( $id ), esc_attr( $name ) );
				foreach ( $field['options'] as $k => $label ) {
					printf( '<option value="%1$s" %2$s>%3$s</option>', esc_attr( $k ), selected( (string) $value, (string) $k, false ), esc_html( $label ) );
				}
				echo '</select>';
				break;
			case 'color':
				/*
				 * The hidden twin comes FIRST and carries the same name, so when the visible input
				 * is disabled (and therefore not submitted) PHP still receives the saved color from
				 * the hidden one, and when it is enabled the later value wins. Same trick the
				 * checkbox above uses. Without it, dimming the field would wipe the color on save.
				 */
				if ( ! empty( $field['dim_when'] ) ) {
					printf( '<input type="hidden" name="%1$s" value="%2$s">', esc_attr( $name ), esc_attr( (string) $value ) );
				}
				printf( '<input type="text" id="%1$s" name="%2$s" value="%3$s" class="cookiepile-color" data-default-color="%3$s">', esc_attr( $id ), esc_attr( $name ), esc_attr( (string) $value ) );
				if ( ! empty( $field['dim_when']['note'] ) ) {
					printf( '<p class="description cookiepile-dim-note">%s</p>', esc_html( $field['dim_when']['note'] ) );
				}
				break;
			case 'page':
				wp_dropdown_pages(
					array(
						'name'              => esc_attr( $name ),
						'id'                => esc_attr( $id ),
						'selected'          => (int) $value,
						'show_option_none'  => esc_html__( '(none)', 'cookiepile' ),
						'option_none_value' => '0',
					)
				);
				break;
			case 'roles':
				foreach ( wp_roles()->get_names() as $role => $label ) {
					printf( '<label class="cookiepile-inline"><input type="checkbox" name="%1$s[]" value="%2$s" %3$s> %4$s</label> ', esc_attr( $name ), esc_attr( $role ), checked( in_array( $role, (array) $value, true ), true, false ), esc_html( translate_user_role( $label ) ) );
				}
				printf( '<input type="hidden" name="%1$s[]" value="">', esc_attr( $name ) );
				break;
			case 'url':
				printf( '<input type="url" id="%1$s" name="%2$s" value="%3$s" class="regular-text code" placeholder="https://">', esc_attr( $id ), esc_attr( $name ), esc_attr( (string) $value ) );
				break;
			case 'email':
				printf( '<input type="email" id="%1$s" name="%2$s" value="%3$s" class="regular-text">', esc_attr( $id ), esc_attr( $name ), esc_attr( (string) $value ) );
				break;
			default:
				printf( '<input type="text" id="%1$s" name="%2$s" value="%3$s" class="regular-text">', esc_attr( $id ), esc_attr( $name ), esc_attr( (string) $value ) );
		}
		if ( ! empty( $field['help'] ) ) {
			echo '<p class="description">' . esc_html( $field['help'] ) . '</p>';
		}
		echo '</td></tr>';
	}

	/**
	 * Redirect back with a notice.
	 *
	 * @param string $tab    Tab.
	 * @param string $notice Notice key.
	 */
	private static function back( $tab, $notice ) {
		wp_safe_redirect( self::url( $tab, array( 'cookiepile_notice' => $notice ) ) );
		exit;
	}

	/**
	 * Verify capability for admin-post handlers (each handler checks its own nonce right after).
	 */
	private static function guard() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'cookiepile' ) );
		}
	}

	/**
	 * Save a form tab.
	 */
	public static function handle_save() {
		self::guard();
		check_admin_referer( 'cookiepile_save' );
		$tab   = isset( $_POST['tab'] ) ? sanitize_key( wp_unslash( $_POST['tab'] ) ) : '';
		$input = isset( $_POST['cookiepile'] ) && is_array( $_POST['cookiepile'] ) ? wp_unslash( $_POST['cookiepile'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized field by field against the schema in CookiePile_Settings::save().
		if ( ! isset( self::tabs()[ $tab ] ) ) {
			self::back( 'banner', 'error' );
		}
		CookiePile_Settings::save( $input, array( $tab ) );
		self::back( $tab, 'saved' );
	}

	/**
	 * Services table + structured "add a service" form (Blocking tab).
	 */
	public static function render_services() {
		$labels = array(
			'necessary'   => __( 'Necessary', 'cookiepile' ),
			'preferences' => __( 'Preferences', 'cookiepile' ),
			'statistics'  => __( 'Statistics', 'cookiepile' ),
			'marketing'   => __( 'Marketing', 'cookiepile' ),
		);
		echo '<h2>' . esc_html__( 'Known services', 'cookiepile' ) . '</h2>';
		echo '<p>' . esc_html__( 'CookiePile recognizes these services by their script and embed addresses. The list ships with the plugin and grows with updates.', 'cookiepile' ) . '</p>';
		echo '<table class="widefat striped cookiepile-services"><thead><tr><th>' . esc_html__( 'Service', 'cookiepile' ) . '</th><th>' . esc_html__( 'Category', 'cookiepile' ) . '</th><th>' . esc_html__( 'Handling', 'cookiepile' ) . '</th><th></th></tr></thead><tbody>';
		foreach ( CookiePile_Services::all() as $service ) {
			if ( empty( $service['src'] ) && empty( $service['iframe'] ) ) {
				continue;
			}
			if ( 'necessary' === $service['category'] ) {
				$handling = __( 'Never blocked', 'cookiepile' );
			} elseif ( CookiePile_Blocker::signal_handled( $service ) ) {
				$handling = __( 'Loads, follows consent signals', 'cookiepile' );
			} else {
				$handling = __( 'Waits for consent', 'cookiepile' );
			}
			echo '<tr><td>' . esc_html( $service['name'] ) . '</td><td>' . esc_html( isset( $labels[ $service['category'] ] ) ? $labels[ $service['category'] ] : $service['category'] ) . '</td><td>' . esc_html( $handling ) . '</td><td>';
			if ( ! empty( $service['custom'] ) ) {
				echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
				wp_nonce_field( 'cookiepile_service_delete' );
				echo '<input type="hidden" name="action" value="cookiepile_service_delete"><input type="hidden" name="id" value="' . esc_attr( $service['id'] ) . '">';
				echo '<button type="submit" class="button-link-delete">' . esc_html__( 'Remove', 'cookiepile' ) . '</button></form>';
			}
			echo '</td></tr>';
		}
		echo '</tbody></table>';

		echo '<h2>' . esc_html__( 'Add a service', 'cookiepile' ) . '</h2>';
		echo '<p>' . esc_html__( 'For a tracking script CookiePile does not know yet. Enter part of its address; CookiePile then holds it back until the category is allowed.', 'cookiepile' ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'cookiepile_service_add' );
		echo '<input type="hidden" name="action" value="cookiepile_service_add"><table class="form-table" role="presentation"><tbody>';
		echo '<tr><th scope="row"><label for="cookiepile-sname">' . esc_html__( 'Name', 'cookiepile' ) . '</label></th><td><input type="text" id="cookiepile-sname" name="service[name]" class="regular-text" required></td></tr>';
		echo '<tr><th scope="row"><label for="cookiepile-scat">' . esc_html__( 'Category', 'cookiepile' ) . '</label></th><td><select id="cookiepile-scat" name="service[category]"><option value="statistics">' . esc_html( $labels['statistics'] ) . '</option><option value="marketing">' . esc_html( $labels['marketing'] ) . '</option><option value="preferences">' . esc_html( $labels['preferences'] ) . '</option></select></td></tr>';
		echo '<tr><th scope="row"><label for="cookiepile-spat">' . esc_html__( 'Script address contains', 'cookiepile' ) . '</label></th><td><input type="text" id="cookiepile-spat" name="service[pattern]" class="regular-text code" placeholder="cdn.example.com/track.js" required><p class="description">' . esc_html__( 'Part of a script address, not code.', 'cookiepile' ) . '</p></td></tr>';
		echo '<tr><th scope="row"><label for="cookiepile-scook">' . esc_html__( 'Cookie names (optional)', 'cookiepile' ) . '</label></th><td><input type="text" id="cookiepile-scook" name="service[cookies]" class="regular-text code" placeholder="_example_id, _example_session"></td></tr>';
		echo '</tbody></table>';
		submit_button( __( 'Add service', 'cookiepile' ), 'secondary' );
		echo '</form>';
	}

	/**
	 * Add a custom service.
	 */
	public static function handle_service_add() {
		self::guard();
		check_admin_referer( 'cookiepile_service_add' );
		$in  = isset( $_POST['service'] ) && is_array( $_POST['service'] ) ? wp_unslash( $_POST['service'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized and validated in CookiePile_Services::save_custom().
		$res = CookiePile_Services::save_custom( $in );
		self::back( 'blocking', is_wp_error( $res ) ? 'error' : 'service' );
	}

	/**
	 * Remove a custom service.
	 */
	public static function handle_service_delete() {
		self::guard();
		check_admin_referer( 'cookiepile_service_delete' );
		$id = isset( $_POST['id'] ) ? sanitize_key( wp_unslash( $_POST['id'] ) ) : '';
		CookiePile_Services::delete_custom( $id );
		self::back( 'blocking', 'deleted' );
	}

	/**
	 * Diagnostics tab.
	 */
	public static function render_diagnostics() {
		echo '<div class="cookiepile-diag">';
		echo '<p class="cookiepile-lead">' . esc_html__( 'Checks whether your tags really respect the visitor\'s choice. It reads the page source as an anonymous visitor, then loads the page in your own browser three times (no choice, reject, accept) and watches which tracking requests and cookies appear. Nothing is sent to CookiePile or anyone else.', 'cookiepile' ) . '</p>';
		echo '<p><label for="cookiepile-diag-url"><strong>' . esc_html__( 'Page to check', 'cookiepile' ) . '</strong></label><br>';
		echo '<input type="url" id="cookiepile-diag-url" class="large-text code" value="' . esc_attr( home_url( '/' ) ) . '"></p>';
		echo '<p><label><input type="checkbox" id="cookiepile-diag-clear" checked> ' . esc_html__( 'Clear this site\'s tracking cookies in my browser before each run (recommended, otherwise old cookies hide new leaks)', 'cookiepile' ) . '</label></p>';
		echo '<p><button type="button" class="button button-primary" id="cookiepile-diag-run">' . esc_html__( 'Run diagnostics', 'cookiepile' ) . '</button></p>';
		echo '<div id="cookiepile-diag-results" aria-live="polite"></div>';
		/**
		 * Fires after the diagnostics controls (extensions add batch runs and schedules here).
		 */
		do_action( 'cookiepile_diagnostics_after' );
		echo '<div id="cookiepile-diag-frames" class="cookiepile-frames" aria-hidden="true"></div>';
		echo '</div>';
	}

	/**
	 * Scanner tab.
	 */
	public static function render_scanner() {
		$scan = get_option( 'cookiepile_scan', array() );
		echo '<p class="cookiepile-lead">' . esc_html__( 'Loads pages of your site in your browser with every category allowed and lists the services and cookies it finds. The result feeds the [cookiepile_cookie_list] shortcode for your cookie policy page.', 'cookiepile' ) . '</p>';
		echo '<p><label for="cookiepile-scan-urls"><strong>' . esc_html__( 'Pages to scan (one address per line)', 'cookiepile' ) . '</strong></label><br>';
		echo '<textarea id="cookiepile-scan-urls" rows="6" class="large-text code">' . esc_textarea( home_url( '/' ) ) . '</textarea></p>';
		echo '<p><button type="button" class="button" id="cookiepile-scan-sitemap">' . esc_html__( 'Load addresses from the sitemap', 'cookiepile' ) . '</button> ';
		echo '<button type="button" class="button button-primary" id="cookiepile-scan-run">' . esc_html__( 'Scan', 'cookiepile' ) . '</button></p>';
		echo '<div id="cookiepile-scan-results" aria-live="polite">';
		if ( ! empty( $scan['time'] ) ) {
			echo '<p>' . esc_html(
				sprintf(
					/* translators: 1: number of pages, 2: date. */
					__( 'Last scan: %1$d pages on %2$s.', 'cookiepile' ),
					(int) $scan['pages'],
					wp_date( get_option( 'date_format' ), (int) $scan['time'] )
				)
			) . '</p>';
		}
		echo '</div><div id="cookiepile-scan-frames" class="cookiepile-frames" aria-hidden="true"></div>';
	}

	/**
	 * Consent log tab.
	 */
	public static function render_log() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only list filters.
		$search = isset( $_GET['consent_id'] ) ? sanitize_text_field( wp_unslash( $_GET['consent_id'] ) ) : '';
		$paged  = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
		// phpcs:enable
		$per   = 50;
		$total = CookiePile_Log::count();
		$rows  = CookiePile_Log::rows( $per, ( $paged - 1 ) * $per, $search );
		echo '<p class="cookiepile-lead">' . esc_html(
			sprintf(
				/* translators: %d: number of entries. */
				_n( '%d consent recorded on this site.', '%d consents recorded on this site.', $total, 'cookiepile' ),
				$total
			)
		) . ' ' . esc_html__( 'A visitor can find their consent ID in the cookiepile_consent cookie; search for it here to show what they chose and when.', 'cookiepile' ) . '</p>';
		echo '<form method="get"><input type="hidden" name="page" value="' . esc_attr( self::SLUG ) . '"><input type="hidden" name="tab" value="log">';
		echo '<label for="cookiepile-log-search" class="screen-reader-text">' . esc_html__( 'Consent ID', 'cookiepile' ) . '</label><input type="search" id="cookiepile-log-search" name="consent_id" value="' . esc_attr( $search ) . '" class="regular-text code" placeholder="' . esc_attr__( 'Consent ID', 'cookiepile' ) . '"> ';
		submit_button( __( 'Search', 'cookiepile' ), 'secondary', '', false );
		echo '</form>';
		/**
		 * Fires above the consent log table (extensions add exports and statistics).
		 */
		do_action( 'cookiepile_log_before_table' );
		echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Date (UTC)', 'cookiepile' ) . '</th><th>' . esc_html__( 'Consent ID', 'cookiepile' ) . '</th><th>' . esc_html__( 'Choice', 'cookiepile' ) . '</th><th>' . esc_html__( 'Allowed', 'cookiepile' ) . '</th><th>' . esc_html__( 'Version', 'cookiepile' ) . '</th><th>' . esc_html__( 'Region', 'cookiepile' ) . '</th><th>' . esc_html__( 'Browser', 'cookiepile' ) . '</th></tr></thead><tbody>';
		$choices = array(
			'accept_all' => __( 'Accept all', 'cookiepile' ),
			'reject_all' => __( 'Reject all', 'cookiepile' ),
			'custom'     => __( 'Custom', 'cookiepile' ),
		);
		if ( ! $rows ) {
			echo '<tr><td colspan="7">' . esc_html__( 'No entries yet.', 'cookiepile' ) . '</td></tr>';
		}
		foreach ( $rows as $row ) {
			$cats    = json_decode( $row['categories'], true );
			$allowed = array();
			foreach ( (array) $cats as $k => $v ) {
				if ( $v ) {
					$allowed[] = $k;
				}
			}
			echo '<tr><td>' . esc_html( $row['created_at'] ) . '</td><td><code>' . esc_html( $row['consent_id'] ) . '</code></td><td>' . esc_html( isset( $choices[ $row['choice'] ] ) ? $choices[ $row['choice'] ] : $row['choice'] ) . '</td><td>' . esc_html( $allowed ? implode( ', ', $allowed ) : __( 'necessary only', 'cookiepile' ) ) . '</td><td>' . (int) $row['policy_version'] . '</td><td>' . esc_html( strtoupper( $row['region'] ) ) . '</td><td>' . esc_html( $row['ua_family'] ) . '</td></tr>';
		}
		echo '</tbody></table>';
		if ( ! $search && $total > $per ) {
			echo '<div class="tablenav"><div class="tablenav-pages">';
			echo wp_kses_post(
				paginate_links(
					array(
						'base'    => add_query_arg( 'paged', '%#%', self::url( 'log' ) ),
						'format'  => '',
						'current' => $paged,
						'total'   => (int) ceil( $total / $per ),
					)
				)
			);
			echo '</div></div>';
		}
	}

	/**
	 * Data & backup section (Settings tab).
	 */
	public static function render_backup() {
		echo '<h2>' . esc_html__( 'Data & backup', 'cookiepile' ) . '</h2>';
		echo '<p>' . esc_html__( 'Export your settings and added services to a file, or import them on another site. The consent log is never included.', 'cookiepile' ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="cookiepile-inline-form">';
		wp_nonce_field( 'cookiepile_export' );
		echo '<input type="hidden" name="action" value="cookiepile_export">';
		submit_button( __( 'Export settings', 'cookiepile' ), 'secondary', 'submit', false );
		echo '</form>';
		echo '<form method="post" enctype="multipart/form-data" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="cookiepile-inline-form">';
		wp_nonce_field( 'cookiepile_import' );
		echo '<input type="hidden" name="action" value="cookiepile_import"><label for="cookiepile-import" class="screen-reader-text">' . esc_html__( 'Settings file', 'cookiepile' ) . '</label><input type="file" id="cookiepile-import" name="cookiepile_file" accept=".json,application/json" required> ';
		submit_button( __( 'Import settings', 'cookiepile' ), 'secondary', 'submit', false );
		echo '</form>';
	}

	/**
	 * Download settings as JSON.
	 */
	public static function handle_export() {
		self::guard();
		check_admin_referer( 'cookiepile_export' );
		$settings = CookiePile_Settings::all();
		// Never export secrets, whatever an extension stores (house rule: match by suffix).
		array_walk_recursive(
			$settings,
			function ( &$v, $k ) {
				if ( is_string( $k ) && ( '_api_key' === substr( $k, -8 ) || '_secret' === substr( $k, -7 ) || '_token' === substr( $k, -6 ) ) ) {
					$v = '';
				}
			}
		);
		$data = array(
			'plugin'   => 'cookiepile',
			'version'  => COOKIEPILE_VERSION,
			'exported' => gmdate( 'c' ),
			'settings' => $settings,
			'services' => CookiePile_Services::custom(),
		);
		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename=cookiepile-settings-' . gmdate( 'Y-m-d' ) . '.json' );
		echo wp_json_encode( $data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		exit;
	}

	/**
	 * Import settings from JSON (sanitized field by field).
	 */
	public static function handle_import() {
		self::guard();
		check_admin_referer( 'cookiepile_import' );
		if ( empty( $_FILES['cookiepile_file']['tmp_name'] ) || ! is_uploaded_file( $_FILES['cookiepile_file']['tmp_name'] ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- path from PHP's own upload handling, checked with is_uploaded_file().
			self::back( 'settings', 'error' );
		}
		$raw  = file_get_contents( $_FILES['cookiepile_file']['tmp_name'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents,WordPress.Security.ValidatedSanitizedInput -- uploaded temp file, validated above.
		$data = json_decode( (string) $raw, true );
		if ( ! is_array( $data ) || empty( $data['plugin'] ) || 'cookiepile' !== $data['plugin'] || empty( $data['settings'] ) || ! is_array( $data['settings'] ) ) {
			self::back( 'settings', 'error' );
		}
		$current = CookiePile_Settings::all();
		CookiePile_Settings::import( $data['settings'] );
		// An import without a key must not wipe a key this site already has.
		/**
		 * Fires after settings are imported, with the settings before the import.
		 *
		 * @param array $previous Settings before the import.
		 */
		do_action( 'cookiepile_after_import', $current );
		if ( ! empty( $data['services'] ) && is_array( $data['services'] ) ) {
			foreach ( $data['services'] as $service ) {
				if ( is_array( $service ) && ! empty( $service['src'][0] ) ) {
					CookiePile_Services::save_custom(
						array(
							'name'     => isset( $service['name'] ) ? $service['name'] : '',
							'category' => isset( $service['category'] ) ? $service['category'] : '',
							'pattern'  => $service['src'][0],
							'cookies'  => '',
						)
					);
				}
			}
		}
		self::back( 'settings', 'imported' );
	}
}
