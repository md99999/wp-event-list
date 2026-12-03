<?php
/**
 * Admin menu, screens and form handlers.
 *
 * Every state-changing request goes through admin-post.php and is checked for
 * (1) POST, (2) a valid nonce bound to the action (and to the record id where
 * there is one) and (3) the matching capability, before any input is read.
 * Views are included from a fixed whitelist; no request value reaches a path.
 *
 * @package WPNeedsList
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPNL_Admin {

	/** Page slug => [ menu label, capability, view file ]. */
	public static function pages() {
		return array(
			'wpnl-events'       => array( __( 'Events & Items', 'wp-needs-list' ), WPNL_DB::CAP, 'events.php' ),
			'wpnl-campaigns'    => array( __( 'Campaigns', 'wp-needs-list' ), WPNL_DB::CAP, 'campaigns.php' ),
			'wpnl-reservations' => array( __( 'Reservations Report', 'wp-needs-list' ), WPNL_DB::CAP_REPORTS, 'reservations.php' ),
			'wpnl-settings'     => array( __( 'Settings', 'wp-needs-list' ), 'manage_options', 'settings.php' ),
		);
	}

	/** admin-post action => [ handler, nonce needs record id field ('' for none), capability ]. */
	const ACTIONS = array(
		'wpnl_save_event'      => array( 'save_event', 'id', 'wpnl_manage' ),
		'wpnl_delete_event'    => array( 'delete_event', 'id', 'wpnl_manage' ),
		'wpnl_save_item'       => array( 'save_item', 'id', 'wpnl_manage' ),
		'wpnl_delete_item'     => array( 'delete_item', 'id', 'wpnl_manage' ),
		'wpnl_save_campaign'   => array( 'save_campaign', 'id', 'wpnl_manage' ),
		'wpnl_delete_campaign' => array( 'delete_campaign', 'id', 'wpnl_manage' ),
		'wpnl_cancel'          => array( 'cancel', 'id', 'wpnl_reports' ),
		'wpnl_export'          => array( 'export', '', 'wpnl_reports' ),
		'wpnl_save_settings'   => array( 'save_settings', '', 'manage_options' ),
		'wpnl_health_check'    => array( 'health_check', '', 'manage_options' ),
	);

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_notices', array( 'WPNL_Health', 'notice' ) );
		add_action( 'admin_init', array( 'WPNL_DB', 'ensure_caps' ) );
		foreach ( array_keys( self::ACTIONS ) as $action ) {
			add_action( 'admin_post_' . $action, array( __CLASS__, 'dispatch' ) );
		}
	}

	public static function menu() {
		add_menu_page(
			__( 'Needs List', 'wp-needs-list' ),
			__( 'Needs List', 'wp-needs-list' ),
			WPNL_DB::CAP,
			'wpnl-events',
			array( __CLASS__, 'render' ),
			'dashicons-list-view',
			27
		);
		foreach ( self::pages() as $slug => $p ) {
			add_submenu_page( 'wpnl-events', 'Needs List - ' . $p[0], $p[0], $p[1], $slug, array( __CLASS__, 'render' ) );
		}
	}

	public static function assets() {
		$page = sanitize_key( (string) ( is_string( WPNL_Util::get( 'page' ) ) ? WPNL_Util::get( 'page' ) : '' ) );
		if ( array_key_exists( $page, self::pages() ) ) {
			wp_enqueue_style( 'wpnl-admin', WPNL_URL . 'assets/admin.css', array(), WPNL_VERSION );
		}
	}

	/** Render the current page from the whitelist. */
	public static function render() {
		$page  = WPNL_Util::get( 'page' );
		$page  = is_string( $page ) ? sanitize_key( $page ) : '';
		$pages = self::pages();
		if ( ! isset( $pages[ $page ] ) || ! current_user_can( $pages[ $page ][1] ) ) {
			wp_die( esc_html__( 'You do not have permission to view this page.', 'wp-needs-list' ), 403 );
		}
		echo '<div class="wrap wpnl-wrap">';
		foreach ( WPNL_Util::take_notices() as $n ) {
			printf( '<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>', esc_attr( $n['type'] ), esc_html( $n['msg'] ) );
		}
		include WPNL_DIR . 'admin/views/' . $pages[ $page ][2]; // Fixed whitelist.
		echo '</div>';
	}

	/* ---------------------------------------------------------------------
	 * Helpers.
	 * ------------------------------------------------------------------ */

	public static function url( $page, array $args = array() ) {
		if ( ! array_key_exists( $page, self::pages() ) ) {
			$page = 'wpnl-events';
		}
		$args = array_map( 'rawurlencode', array_map( 'strval', array_merge( array( 'page' => $page ), $args ) ) );
		return add_query_arg( $args, admin_url( 'admin.php' ) );
	}

	private static function go( $page, array $args = array() ) {
		wp_safe_redirect( self::url( $page, $args ) );
		exit;
	}

	/** Nonce action for a form: bound to the action and, where there is one, the record id. */
	public static function nonce_action( $action, $id = 0 ) {
		return $action . '|' . (int) $id;
	}

	/** Print the hidden fields every admin form needs. */
	public static function form_fields( $action, $id = 0 ) {
		wp_nonce_field( self::nonce_action( $action, $id ) );
		echo '<input type="hidden" name="action" value="' . esc_attr( $action ) . '">';
		if ( $id ) {
			echo '<input type="hidden" name="id" value="' . esc_attr( (int) $id ) . '">';
		}
	}

	private static function notice_error( WP_Error $err ) {
		foreach ( $err->get_error_messages() as $m ) {
			WPNL_Util::notice( $m, 'error' );
		}
	}

	/** Keep what was typed when a save is refused, so the form can be shown again (this user only, briefly). */
	private static function keep_input( $key, array $raw ) {
		set_transient( 'wpnl_form_' . $key . '_' . get_current_user_id(), $raw, 5 * MINUTE_IN_SECONDS );
	}

	/** Take back input kept by keep_input(); the caller escapes every value it prints. */
	public static function kept_input( $key ) {
		$k   = 'wpnl_form_' . $key . '_' . get_current_user_id();
		$raw = get_transient( $k );
		delete_transient( $k );
		return is_array( $raw ) ? $raw : array();
	}

	/**
	 * One entry point for every admin-post action: method, nonce and capability
	 * are checked here, before the handler reads any input.
	 */
	public static function dispatch() {
		$action = current_action();
		$action = is_string( $action ) ? substr( $action, strlen( 'admin_post_' ) ) : '';
		if ( ! isset( self::ACTIONS[ $action ] ) ) {
			wp_die( esc_html__( 'Invalid request.', 'wp-needs-list' ), 400 );
		}
		list( $method, $id_field, $cap ) = self::ACTIONS[ $action ];
		if ( ! WPNL_Util::is_post() ) {
			wp_die( esc_html__( 'Invalid request.', 'wp-needs-list' ), 405 );
		}
		$id = $id_field ? WPNL_Util::id( WPNL_Util::post( $id_field ) ) : 0;
		check_admin_referer( self::nonce_action( $action, $id ) );
		if ( ! current_user_can( $cap ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'wp-needs-list' ), 403 );
		}
		call_user_func( array( __CLASS__, 'handle_' . $method ), $id );
	}

	/** The wpnl[] array from POST, or an empty array. */
	private static function posted() {
		$raw = WPNL_Util::post( 'wpnl', array() );
		return is_array( $raw ) ? $raw : array();
	}

	/* ---------------------------------------------------------------------
	 * Handlers (called only through dispatch()).
	 * ------------------------------------------------------------------ */

	public static function handle_save_event( $id ) {
		$raw    = self::posted();
		$result = WPNL_Data::save_event( $id, $raw );
		if ( is_wp_error( $result ) ) {
			self::notice_error( $result );
			self::keep_input( 'event', $raw );
			self::go( 'wpnl-events', array( 'edit' => $id ? $id : 'new' ) );
		}
		WPNL_Util::notice( __( 'Event saved.', 'wp-needs-list' ) );
		self::go( 'wpnl-events', array( 'edit' => $result ) );
	}

	public static function handle_delete_event( $id ) {
		$result = WPNL_Data::delete_event( $id );
		if ( is_wp_error( $result ) ) {
			self::notice_error( $result );
			self::go( 'wpnl-events', array( 'edit' => $id ) );
		}
		WPNL_Util::notice( __( 'Event deleted.', 'wp-needs-list' ) );
		self::go( 'wpnl-events' );
	}

	public static function handle_save_item( $id ) {
		$raw      = self::posted();
		$event_id = WPNL_Util::id( isset( $raw['event_id'] ) ? $raw['event_id'] : '' );
		$result   = WPNL_Data::save_item( $id, $raw );
		if ( is_wp_error( $result ) ) {
			self::notice_error( $result );
			self::keep_input( 'item', $raw );
			self::go( 'wpnl-events', $id ? array( 'edit' => $event_id, 'item' => $id ) : array( 'edit' => $event_id ) );
		}
		WPNL_Util::notice( __( 'Item saved.', 'wp-needs-list' ) );
		self::go( 'wpnl-events', array( 'edit' => $event_id ) );
	}

	public static function handle_delete_item( $id ) {
		$item   = WPNL_Data::item( $id );
		$result = WPNL_Data::delete_item( $id );
		if ( is_wp_error( $result ) ) {
			self::notice_error( $result );
		} else {
			WPNL_Util::notice( __( 'Item deleted.', 'wp-needs-list' ) );
		}
		self::go( 'wpnl-events', $item ? array( 'edit' => (int) $item->event_id ) : array() );
	}

	public static function handle_save_campaign( $id ) {
		$result = WPNL_Data::save_campaign( $id, self::posted() );
		if ( is_wp_error( $result ) ) {
			self::notice_error( $result );
		} else {
			WPNL_Util::notice( __( 'Campaign saved.', 'wp-needs-list' ) );
		}
		self::go( 'wpnl-campaigns' );
	}

	public static function handle_delete_campaign( $id ) {
		$result = WPNL_Data::delete_campaign( $id );
		if ( is_wp_error( $result ) ) {
			self::notice_error( $result );
		} else {
			WPNL_Util::notice( __( 'Campaign deleted.', 'wp-needs-list' ) );
		}
		self::go( 'wpnl-campaigns' );
	}

	public static function handle_cancel( $id ) {
		$result = WPNL_Reservations::cancel( $id );
		if ( is_wp_error( $result ) ) {
			self::notice_error( $result );
		} else {
			WPNL_Util::notice( __( 'Reservation cancelled; its quantity is available again.', 'wp-needs-list' ) );
		}
		$back = WPNL_Reservations::filters_from( self::posted() );
		$args = array_filter(
			array(
				'campaign_id' => $back['campaign_id'],
				'event_id'    => $back['event_id'],
				'status'      => $back['status'],
				's'           => $back['search'],
			)
		);
		self::go( 'wpnl-reservations', $args );
	}

	public static function handle_export() {
		WPNL_Reservations::export_csv( WPNL_Reservations::filters_from( self::posted() ) );
	}

	public static function handle_save_settings() {
		$was_on   = (int) WPNL_Settings::get( 'uninstall_delete' );
		$settings = WPNL_Settings::sanitize( self::posted() );
		WPNL_Settings::save( $settings );
		if ( WPNL_Settings::$rejected ) {
			WPNL_Audit::log( 'settings_rejected', 'settings', 0, implode( '; ', WPNL_Settings::$rejected ) );
			/* translators: %s: list of setting names */
			WPNL_Util::notice( sprintf( __( 'Not saved (the previous value was kept): %s.', 'wp-needs-list' ), implode( ', ', WPNL_Settings::$rejected ) ), 'error' );
		}
		if ( $settings['uninstall_delete'] && ! $was_on ) {
			WPNL_Audit::log( 'uninstall_delete_on', 'settings', 0, 'Delete all data on uninstall enabled' );
			WPNL_Util::notice( __( 'Delete-on-uninstall is ON. Deleting the plugin will now permanently erase all needs list data.', 'wp-needs-list' ), 'warning' );
		} elseif ( ! $settings['uninstall_delete'] && $was_on ) {
			WPNL_Audit::log( 'uninstall_delete_off', 'settings', 0, 'Delete all data on uninstall disabled' );
		}
		WPNL_Audit::log( 'settings_save', 'settings', 0, '' );
		WPNL_Util::notice( __( 'Settings saved.', 'wp-needs-list' ) );
		self::go( 'wpnl-settings' );
	}

	public static function handle_health_check() {
		WPNL_Health::scan( true );
		set_transient(
			WPNL_Health::NET_PREFIX . get_current_user_id(),
			array(
				'time' => time(),
				'rows' => WPNL_Health::web_checks(),
			),
			10 * MINUTE_IN_SECONDS
		);
		WPNL_Util::notice( __( 'Installation health check finished. See "Installation health" below.', 'wp-needs-list' ), 'info' );
		wp_safe_redirect( self::url( 'wpnl-settings' ) . '#wpnl-health' );
		exit;
	}
}
