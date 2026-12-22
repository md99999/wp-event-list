<?php
/**
 * Admin menu, screens and form handlers.
 *
 * Every state-changing request goes through admin-post.php and is checked for
 * (1) POST, (2) a valid nonce bound to the action (and to the record id where
 * there is one) and (3) the matching capability, before any input is read.
 * Views are included from a fixed whitelist; no request value reaches a path.
 *
 * @package WPEventList
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPEL_Admin {

	/** Page slug => [ menu label, capability, view file ]. */
	public static function pages() {
		return array(
			'wpel-events'       => array( __( 'Campaigns & Items', 'wp-event-list' ), WPEL_DB::CAP, 'events.php' ),
			'wpel-reservations' => array( __( 'Reservations Report', 'wp-event-list' ), WPEL_DB::CAP_REPORTS, 'reservations.php' ),
			'wpel-attendees'    => array( __( 'Attendees Report', 'wp-event-list' ), WPEL_DB::CAP_REPORTS, 'attendees.php' ),
			'wpel-checkin'      => array( __( 'Check-in Sheet', 'wp-event-list' ), WPEL_DB::CAP_REPORTS, 'checkin.php' ),
			'wpel-settings'     => array( __( 'Settings', 'wp-event-list' ), 'manage_options', 'settings.php' ),
			'wpel-guide'        => array( __( 'User Guide', 'wp-event-list' ), WPEL_DB::CAP, 'guide.php' ),
		);
	}

	/** admin-post action => [ handler, nonce needs record id field ('' for none), capability ]. */
	const ACTIONS = array(
		'wpel_save_event'      => array( 'save_event', 'id', WPEL_DB::CAP ),
		'wpel_delete_event'    => array( 'delete_event', 'id', WPEL_DB::CAP ),
		'wpel_save_item'       => array( 'save_item', 'id', WPEL_DB::CAP ),
		'wpel_delete_item'     => array( 'delete_item', 'id', WPEL_DB::CAP ),
		'wpel_reorder_items'   => array( 'reorder_items', 'id', WPEL_DB::CAP ),
		'wpel_archive_event'   => array( 'archive_event', 'id', WPEL_DB::CAP ),
		'wpel_duplicate_event' => array( 'duplicate_event', 'id', WPEL_DB::CAP ),
		'wpel_restore_event'   => array( 'restore_event', 'id', WPEL_DB::CAP ),
		'wpel_purge_event'     => array( 'purge_event', 'id', 'manage_options' ),
		'wpel_cancel'          => array( 'cancel', 'id', WPEL_DB::CAP_REPORTS ),
		'wpel_export'          => array( 'export', '', WPEL_DB::CAP_REPORTS ),
		'wpel_cancel_attendee' => array( 'cancel_attendee', 'id', WPEL_DB::CAP_REPORTS ),
		'wpel_export_attendees' => array( 'export_attendees', '', WPEL_DB::CAP_REPORTS ),
		'wpel_save_settings'   => array( 'save_settings', '', 'manage_options' ),
		'wpel_setup_page'      => array( 'setup_page', '', 'manage_options' ),
		'wpel_health_check'    => array( 'health_check', '', 'manage_options' ),
	);

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_notices', array( 'WPEL_Health', 'notice' ) );
		add_action( 'admin_init', array( 'WPEL_DB', 'ensure_caps' ) );
		foreach ( array_keys( self::ACTIONS ) as $action ) {
			add_action( 'admin_post_' . $action, array( __CLASS__, 'dispatch' ) );
		}
	}

	public static function menu() {
		add_menu_page(
			__( 'Event List', 'wp-event-list' ),
			__( 'Event List', 'wp-event-list' ),
			WPEL_DB::CAP,
			'wpel-events',
			array( __CLASS__, 'render' ),
			'dashicons-list-view',
			27
		);
		foreach ( self::pages() as $slug => $p ) {
			add_submenu_page( 'wpel-events', 'Event List - ' . $p[0], $p[0], $p[1], $slug, array( __CLASS__, 'render' ) );
		}
	}

	public static function assets() {
		$page = sanitize_key( (string) ( is_string( WPEL_Util::get( 'page' ) ) ? WPEL_Util::get( 'page' ) : '' ) );
		if ( array_key_exists( $page, self::pages() ) ) {
			wp_enqueue_style( 'wpel-admin', WPEL_URL . 'assets/admin.css', array(), WPEL_VERSION );
			if ( 'wpel-events' === $page ) {
				// Item reordering (drag and drop, up/down buttons). No data is passed in; it reads the table.
				wp_enqueue_script( 'wpel-admin', WPEL_URL . 'assets/admin.js', array(), WPEL_VERSION, true );
				// "Browse Media Library" buttons: only for users who may use the Media Library.
				if ( self::can_browse_media() ) {
					wp_enqueue_media();
					wp_enqueue_script( 'wpel-media', WPEL_URL . 'assets/media.js', array( 'media-editor' ), WPEL_VERSION, true );
				}
			}
		}
	}

	/** May the current user pick files from the Media Library? (Contributors cannot, by default.) */
	public static function can_browse_media() {
		return current_user_can( 'upload_files' );
	}

	/** Field ids a "Browse Media Library" button may fill, and the kind of file each offers. */
	const MEDIA_TARGETS = array(
		'wpel-cimg'  => 'image',
		'wpel-cinfo' => 'any',
		'wpel-iimg'  => 'image',
	);

	/**
	 * Print a "Browse Media Library" button for a URL field, with a status line
	 * for messages. Nothing is printed for users who cannot upload files, or
	 * for a field id outside MEDIA_TARGETS.
	 *
	 * @param string $target Field id.
	 */
	public static function media_button( $target ) {
		if ( ! self::can_browse_media() || ! isset( self::MEDIA_TARGETS[ $target ] ) ) {
			return;
		}
		$kind  = self::MEDIA_TARGETS[ $target ];
		$title = 'image' === $kind ? __( 'Choose an image', 'wp-event-list' ) : __( 'Choose a file, such as a PDF', 'wp-event-list' );
		printf(
			'<button type="button" class="button wpel-media" data-target="%1$s" data-kind="%2$s" data-title="%3$s" data-choose="%4$s" data-not-https="%5$s" data-not-image="%6$s" aria-describedby="%1$s-media-note" aria-controls="%1$s">%7$s</button> <span class="wpel-media-note" id="%1$s-media-note" role="status" aria-live="polite"></span>',
			esc_attr( $target ),
			esc_attr( $kind ),
			esc_attr( $title ),
			esc_attr__( 'Use this file', 'wp-event-list' ),
			esc_attr__( 'That file\'s address does not start with https://, so it cannot be used. Turn on HTTPS for the site (Settings > General), or paste an https:// address.', 'wp-event-list' ),
			esc_attr__( 'Please choose an image file.', 'wp-event-list' ),
			esc_html__( 'Browse Media Library', 'wp-event-list' )
		);
	}

	/** Render the current page from the whitelist. */
	public static function render() {
		$page  = WPEL_Util::get( 'page' );
		$page  = is_string( $page ) ? sanitize_key( $page ) : '';
		$pages = self::pages();
		if ( ! isset( $pages[ $page ] ) || ! current_user_can( $pages[ $page ][1] ) ) {
			wp_die( esc_html__( 'You do not have permission to view this page.', 'wp-event-list' ), 403 );
		}
		echo '<div class="wrap wpel-wrap">';
		foreach ( WPEL_Util::take_notices() as $n ) {
			printf( '<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>', esc_attr( $n['type'] ), esc_html( $n['msg'] ) );
		}
		include WPEL_DIR . 'admin/views/' . $pages[ $page ][2]; // Fixed whitelist.
		echo '</div>';
	}

	/* ---------------------------------------------------------------------
	 * Helpers.
	 * ------------------------------------------------------------------ */

	public static function url( $page, array $args = array() ) {
		if ( ! array_key_exists( $page, self::pages() ) ) {
			$page = 'wpel-events';
		}
		$args = array_map( 'rawurlencode', array_map( 'strval', array_merge( array( 'page' => $page ), $args ) ) );
		return add_query_arg( $args, admin_url( 'admin.php' ) );
	}

	/** Fragments a redirect may carry: a fixed list, so no request value reaches the URL fragment. */
	const FRAGMENTS = array( 'wpel-item-form', 'wpel-items', 'wpel-purge' );

	private static function go( $page, array $args = array(), $fragment = '' ) {
		$url = self::url( $page, $args );
		if ( '' !== $fragment && in_array( $fragment, self::FRAGMENTS, true ) ) {
			$url .= '#' . $fragment;
		}
		wp_safe_redirect( $url );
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

	/** Show a refused or failed action's messages; a failed database write is logged too. */
	private static function notice_error( WP_Error $err ) {
		$action = (string) current_action();
		WPEL_Audit::log_failure( $err, 0 === strpos( $action, 'admin_post_' ) ? substr( $action, strlen( 'admin_post_' ) ) : $action, 'request', self::$request_id );
		foreach ( $err->get_error_messages() as $m ) {
			WPEL_Util::notice( $m, 'error' );
		}
	}

	/** Keep what was typed when a save is refused, so the form can be shown again (this user only, briefly). */
	private static function keep_input( $key, array $raw ) {
		set_transient( 'wpel_form_' . $key . '_' . get_current_user_id(), $raw, 5 * MINUTE_IN_SECONDS );
	}

	/** Take back input kept by keep_input(); the caller escapes every value it prints. */
	public static function kept_input( $key ) {
		$k   = 'wpel_form_' . $key . '_' . get_current_user_id();
		$raw = get_transient( $k );
		delete_transient( $k );
		return is_array( $raw ) ? $raw : array();
	}

	/** Record id of the request being handled, for the log. */
	private static $request_id = 0;

	/**
	 * One entry point for every admin-post action: method, nonce and capability
	 * are checked here, before the handler reads any input.
	 */
	public static function dispatch() {
		$action = current_action();
		$action = is_string( $action ) ? substr( $action, strlen( 'admin_post_' ) ) : '';
		if ( ! isset( self::ACTIONS[ $action ] ) ) {
			wp_die( esc_html__( 'Invalid request.', 'wp-event-list' ), 400 );
		}
		list( $method, $id_field, $cap ) = self::ACTIONS[ $action ];
		if ( ! WPEL_Util::is_post() ) {
			wp_die( esc_html__( 'Invalid request.', 'wp-event-list' ), 405 );
		}
		$id = $id_field ? WPEL_Util::id( WPEL_Util::post( $id_field ) ) : 0;
		$allowed = current_user_can( $cap );
		if ( ! $allowed ) {
			// Logged before the nonce check, so an attempt without a valid nonce is recorded as well.
			WPEL_Audit::log_capped( 'access_denied', 'request', $id, $action . ' needs ' . $cap );
		}
		check_admin_referer( self::nonce_action( $action, $id ) );
		if ( ! $allowed ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'wp-event-list' ), 403 );
		}
		self::$request_id = $id;
		call_user_func( array( __CLASS__, 'handle_' . $method ), $id );
	}

	/**
	 * Stop unless the current user holds the capability ACTIONS lists for this
	 * action. Every handler starts with this, so none relies on dispatch().
	 */
	private static function authorize( $action ) {
		if ( ! isset( self::ACTIONS[ $action ] ) || true !== WPEL_Access::check( self::ACTIONS[ $action ][2] ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'wp-event-list' ), 403 );
		}
	}

	/** The wpel[] array from POST, or an empty array. */
	private static function posted() {
		$raw = WPEL_Util::post( 'wpel', array() );
		return is_array( $raw ) ? $raw : array();
	}

	/* ---------------------------------------------------------------------
	 * Handlers (private: only dispatch() can call them; each checks its capability again).
	 * ------------------------------------------------------------------ */

	private static function handle_save_event( $id ) {
		self::authorize( 'wpel_save_event' );
		$raw    = self::posted();
		$result = WPEL_Data::save_event( $id, $raw );
		if ( is_wp_error( $result ) ) {
			self::notice_error( $result );
			self::keep_input( 'event', $raw );
			self::go( 'wpel-events', array( 'edit' => $id ? $id : 'new' ) );
		}
		WPEL_Util::notice( __( 'Campaign saved.', 'wp-event-list' ) );
		self::go( 'wpel-events', array( 'edit' => $result ) );
	}

	private static function handle_delete_event( $id ) {
		self::authorize( 'wpel_delete_event' );
		$result = WPEL_Data::delete_event( $id );
		if ( is_wp_error( $result ) ) {
			self::notice_error( $result );
			self::go( 'wpel-events', array( 'edit' => $id ) );
		}
		WPEL_Util::notice( __( 'Campaign deleted.', 'wp-event-list' ) );
		self::go( 'wpel-events' );
	}

	private static function handle_save_item( $id ) {
		self::authorize( 'wpel_save_item' );
		$raw      = self::posted();
		$event_id = WPEL_Util::id( isset( $raw['event_id'] ) ? $raw['event_id'] : '' );
		$result   = WPEL_Data::save_item( $id, $raw );
		if ( is_wp_error( $result ) ) {
			self::notice_error( $result );
			self::keep_input( 'item', $raw );
			$args = $id ? array( 'edit' => $event_id, 'item' => $id ) : array( 'edit' => $event_id );
			self::go( 'wpel-events', $args + array( 'jump' => 'item' ), 'wpel-item-form' );
		}
		WPEL_Util::notice( __( 'Item saved.', 'wp-event-list' ) );
		// Back to a blank "Add an item" form, ready for the next one.
		self::go( 'wpel-events', array( 'edit' => $event_id, 'jump' => 'item' ), 'wpel-item-form' );
	}

	private static function handle_delete_item( $id ) {
		self::authorize( 'wpel_delete_item' );
		$item = WPEL_Data::item( $id );
		// Only redirect back to a campaign this user may see: another owner's campaign id is never revealed.
		$back   = ( $item && WPEL_Data::own_event( (int) $item->event_id ) ) ? array( 'edit' => (int) $item->event_id ) : array();
		$result = WPEL_Data::delete_item( $id );
		if ( is_wp_error( $result ) ) {
			self::notice_error( $result );
		} else {
			WPEL_Util::notice( __( 'Item deleted.', 'wp-event-list' ) );
		}
		self::go( 'wpel-events', $back );
	}

	/** Save the item order of campaign $id (the nonce is bound to it) in one request. */
	private static function handle_reorder_items( $id ) {
		self::authorize( 'wpel_reorder_items' );
		$order  = WPEL_Util::post( 'wpel_order', array() );
		$result = WPEL_Data::reorder_items( $id, is_array( $order ) ? $order : array() );
		if ( is_wp_error( $result ) ) {
			self::notice_error( $result );
		} else {
			WPEL_Util::notice( __( 'Item order saved.', 'wp-event-list' ) );
		}
		self::go( 'wpel-events', array( 'edit' => $id ), 'wpel-items' );
	}

	private static function handle_duplicate_event( $id ) {
		self::authorize( 'wpel_duplicate_event' );
		$result = WPEL_Data::duplicate_event( $id );
		if ( is_wp_error( $result ) ) {
			self::notice_error( $result );
			self::go( 'wpel-events' );
		}
		WPEL_Util::notice( __( 'Copy created with status Closed and every reserved count at 0. Set the new date and time (and sign-up times if you use them), check the details, then set the status to Open.', 'wp-event-list' ) );
		self::go( 'wpel-events', array( 'edit' => $result ) );
	}

	private static function handle_archive_event( $id ) {
		self::authorize( 'wpel_archive_event' );
		$result = WPEL_Data::set_archived( $id, true );
		if ( is_wp_error( $result ) ) {
			self::notice_error( $result );
			self::go( 'wpel-events' );
		}
		WPEL_Util::notice( __( 'Campaign archived. It is hidden from the Event List page and its reservations stay in the report. Find it under Archived.', 'wp-event-list' ) );
		self::go( 'wpel-events', array( 'view' => 'archived' ) );
	}

	private static function handle_restore_event( $id ) {
		self::authorize( 'wpel_restore_event' );
		$result = WPEL_Data::set_archived( $id, false );
		if ( is_wp_error( $result ) ) {
			self::notice_error( $result );
			self::go( 'wpel-events', array( 'view' => 'archived' ) );
		}
		WPEL_Util::notice( __( 'Campaign restored with status Closed. Set it to Open to show it again.', 'wp-event-list' ) );
		self::go( 'wpel-events', array( 'edit' => $id ) );
	}

	private static function handle_purge_event( $id ) {
		self::authorize( 'wpel_purge_event' );
		$raw    = self::posted();
		$result = WPEL_Data::purge_event( $id, ! empty( $raw['purge_ack'] ), isset( $raw['purge_phrase'] ) ? $raw['purge_phrase'] : '' );
		if ( is_wp_error( $result ) ) {
			self::notice_error( $result );
			self::go( 'wpel-events', array( 'edit' => $id ), 'wpel-purge' );
		}
		WPEL_Util::notice(
			sprintf(
				/* translators: 1: number of items, 2: number of reservations, 3: number of attendance sign-ups */
				__( 'Campaign deleted permanently, with %1$s items, %2$s reservations and %3$s attendance sign-ups.', 'wp-event-list' ),
				number_format_i18n( $result['items'] ),
				number_format_i18n( $result['reservations'] ),
				number_format_i18n( $result['attendees'] )
			)
		);
		self::go( 'wpel-events', array( 'view' => 'archived' ) );
	}

	private static function handle_cancel( $id ) {
		self::authorize( 'wpel_cancel' );
		$result = WPEL_Reservations::cancel( $id );
		if ( is_wp_error( $result ) ) {
			self::notice_error( $result );
		} else {
			WPEL_Util::notice( __( 'Reservation cancelled; its quantity is available again.', 'wp-event-list' ) );
		}
		$back = WPEL_Reservations::filters_from( self::posted() );
		$args = array_filter(
			array(
				'event_id' => $back['event_id'],
				'status'   => $back['status'],
				's'        => $back['search'],
			)
		);
		self::go( 'wpel-reservations', $args );
	}

	private static function handle_export() {
		self::authorize( 'wpel_export' );
		WPEL_Reservations::export_csv( WPEL_Reservations::filters_from( self::posted() ) );
	}

	private static function handle_cancel_attendee( $id ) {
		self::authorize( 'wpel_cancel_attendee' );
		$result = WPEL_Attendees::cancel( $id );
		if ( is_wp_error( $result ) ) {
			self::notice_error( $result );
		} else {
			WPEL_Util::notice( __( 'Attendance sign-up cancelled.', 'wp-event-list' ) );
		}
		$back = WPEL_Attendees::filters_from( self::posted() );
		$args = array_filter(
			array(
				'event_id' => $back['event_id'],
				'status'   => $back['status'],
				's'        => $back['search'],
			)
		);
		self::go( 'wpel-attendees', $args );
	}

	private static function handle_export_attendees() {
		self::authorize( 'wpel_export_attendees' );
		WPEL_Attendees::export_csv( WPEL_Attendees::filters_from( self::posted() ) );
	}

	private static function handle_save_settings() {
		self::authorize( 'wpel_save_settings' );
		$before   = WPEL_Settings::all();
		$was_on   = (int) WPEL_Settings::get( 'uninstall_delete' );
		$was_own  = (int) WPEL_Settings::get( 'restrict_own' );
		$was_dup  = (int) WPEL_Settings::get( 'block_duplicates' ) . '/' . (int) WPEL_Settings::get( 'duplicate_match_name' );
		$settings = WPEL_Settings::sanitize( self::posted() );
		$now_dup  = (int) $settings['block_duplicates'] . '/' . (int) $settings['duplicate_match_name'];
		// Saved first, logged after, so the log never reports a change that failed.
		$saved = WPEL_Settings::save( $settings );
		if ( is_wp_error( $saved ) ) {
			self::notice_error( $saved );
			self::go( 'wpel-settings' );
		}
		if ( $now_dup !== $was_dup ) {
			WPEL_Audit::log( 'duplicates_setting', 'settings', 0, 'Block duplicate sign-ups: ' . ( $settings['block_duplicates'] ? 'on' : 'off' ) . '; match on name: ' . ( $settings['duplicate_match_name'] ? 'on' : 'off' ) );
		}
		if ( (int) $settings['restrict_own'] !== $was_own ) {
			WPEL_Audit::log( $settings['restrict_own'] ? 'restrict_own_on' : 'restrict_own_off', 'settings', 0, 'Authors, Contributors and Event List Managers limited to their own campaigns: ' . ( $settings['restrict_own'] ? 'on' : 'off' ) );
		}
		if ( WPEL_Settings::$rejected ) {
			WPEL_Audit::log( 'settings_rejected', 'settings', 0, implode( '; ', WPEL_Settings::$rejected ) );
			/* translators: %s: list of setting names */
			WPEL_Util::notice( sprintf( __( 'Not saved (the previous value was kept): %s.', 'wp-event-list' ), implode( ', ', WPEL_Settings::$rejected ) ), 'error' );
		}
		if ( $settings['uninstall_delete'] && ! $was_on ) {
			WPEL_Audit::log( 'uninstall_delete_on', 'settings', 0, 'Delete all data on uninstall enabled' );
			WPEL_Util::notice( __( 'Delete-on-uninstall is ON. Deleting the plugin will now permanently erase all event list data.', 'wp-event-list' ), 'warning' );
		} elseif ( ! $settings['uninstall_delete'] && $was_on ) {
			WPEL_Audit::log( 'uninstall_delete_off', 'settings', 0, 'Delete all data on uninstall disabled' );
		}
		WPEL_Audit::log( 'settings_save', 'settings', 0, WPEL_Audit::changes( $before, $settings ) );
		WPEL_Util::notice( __( 'Settings saved.', 'wp-event-list' ) );
		self::go( 'wpel-settings' );
	}

	private static function handle_setup_page() {
		self::authorize( 'wpel_setup_page' );
		$result = WPEL_Pages::setup();
		if ( is_wp_error( $result ) ) {
			self::notice_error( $result );
		} else {
			$raw    = self::posted();
			$choice = isset( $raw['page_template'] ) && is_string( $raw['page_template'] ) ? wp_unslash( $raw['page_template'] ) : null;
			$tpl    = null === $choice ? true : WPEL_Pages::apply_template( (int) $result, $choice );
			if ( is_wp_error( $tpl ) ) {
				self::notice_error( $tpl );
			} else {
				WPEL_Audit::log( 'page_setup', 'page', (int) $result, 'Page checked, layout: ' . WPEL_Pages::current_template( (int) $result ) );
				WPEL_Util::notice( __( 'The Event List page is in place and its layout is set. Its content was not changed if it already existed.', 'wp-event-list' ) );
			}
		}
		wp_safe_redirect( self::url( 'wpel-settings' ) . '#wpel-page' );
		exit;
	}

	private static function handle_health_check() {
		self::authorize( 'wpel_health_check' );
		WPEL_Health::scan( true );
		set_transient(
			WPEL_Health::NET_PREFIX . get_current_user_id(),
			array(
				'time' => time(),
				'rows' => WPEL_Health::web_checks(),
			),
			10 * MINUTE_IN_SECONDS
		);
		WPEL_Audit::log( 'health_check', 'plugin', 0, 'Installation health and web checks run' );
		WPEL_Util::notice( __( 'Installation health check finished. See "Installation health" below.', 'wp-event-list' ), 'info' );
		wp_safe_redirect( self::url( 'wpel-settings' ) . '#wpel-health' );
		exit;
	}
}
