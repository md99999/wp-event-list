<?php
/**
 * Permissions are enforced in the code that handles the request, never by
 * what the screens show, and never by a nonce alone:
 *
 * - Every admin-post action refuses GET, refuses a missing, wrong or
 *   other-record nonce, and refuses a valid nonce from a user without the
 *   action's capability (a nonce is CSRF protection, not authorization).
 * - The action table names the expected capability for each action.
 * - Admin screens refuse a user without the page's capability.
 * - The data layer checks the capability again (defence in depth), so a
 *   caller that forgets the check still cannot write or read personal data.
 * - The plugin registers no other entry points (no AJAX, no nopriv
 *   admin-post, no REST routes) that would need their own checks.
 *
 * Run from the plugin folder:  php tools/tests/permissions-test.php
 *
 * @package WPEventList
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

require __DIR__ . '/bootstrap.php';

/* ------------------------------------------------------------ WP stubs. */
function esc_attr__( $s ) {
	return esc_attr( $s );
}
function esc_html_e( $s ) {
	echo esc_html( $s );
}
function current_action() {
	return $GLOBALS['wpel_p']['action'];
}
/** Like core: dies unless _wpnonce matches the action (stub nonce = "n:" . action). */
function check_admin_referer( $action ) {
	$n = isset( $_POST['_wpnonce'] ) ? $_POST['_wpnonce'] : ''; // phpcs:ignore WordPress.Security
	if ( ! is_string( $n ) || 'n:' . $action !== $n ) {
		wp_die( 'The link you followed has expired.' );
	}
	return 1;
}
function wp_safe_redirect( $url ) {
	throw new RuntimeException( 'redirect: ' . $url );
}
function admin_url( $path = '' ) {
	return 'https://example.test/wp-admin/' . $path;
}
function add_query_arg( $args, $url ) {
	return $url . '?' . http_build_query( $args );
}
require WPEL_DIR . 'admin/class-wpel-admin.php';

const WPEL_ALL_CAPS = array( 'read', 'wpel_manage', 'wpel_reports', 'wpel_manage_all', 'manage_options', 'upload_files' );

/**
 * Run one admin-post request. Returns the wp_die / redirect message, or
 * 'handled' if the handler ran to the end without either.
 */
function wpel_request( $action, $method, array $post, array $caps ) {
	$GLOBALS['wpel_p']['action'] = 'admin_post_' . $action;
	$_SERVER['REQUEST_METHOD']   = $method;
	$_POST                       = $post;
	wpel_as_caps( $caps );
	try {
		WPEL_Admin::dispatch();
		return 'handled';
	} catch ( RuntimeException $e ) {
		return $e->getMessage();
	}
}

function wpel_denied( $out ) {
	return 0 === strpos( $out, 'wp_die: You do not have permission' );
}
function wpel_nonce_refused( $out ) {
	return 0 === strpos( $out, 'wp_die: The link you followed has expired' );
}

/* ------------------------------------------- The action => capability map. */
$expected = array(
	'wpel_save_event'       => 'wpel_manage',
	'wpel_delete_event'     => 'wpel_manage',
	'wpel_save_item'        => 'wpel_manage',
	'wpel_delete_item'      => 'wpel_manage',
	'wpel_reorder_items'    => 'wpel_manage',
	'wpel_archive_event'    => 'wpel_manage',
	'wpel_duplicate_event'  => 'wpel_manage',
	'wpel_restore_event'    => 'wpel_manage',
	'wpel_purge_event'      => 'manage_options',
	'wpel_cancel'           => 'wpel_reports',
	'wpel_export'           => 'wpel_reports',
	'wpel_cancel_attendee'  => 'wpel_reports',
	'wpel_export_attendees' => 'wpel_reports',
	'wpel_save_settings'    => 'manage_options',
	'wpel_setup_page'       => 'manage_options',
	'wpel_health_check'     => 'manage_options',
);
wpel_check( array_keys( $expected ) === array_keys( WPEL_Admin::ACTIONS ), 'action table lists exactly the reviewed actions (a new action must be added here with its capability)' );
foreach ( WPEL_Admin::ACTIONS as $action => $def ) {
	wpel_check( isset( $expected[ $action ] ) && $expected[ $action ] === $def[2], "$action needs " . ( isset( $expected[ $action ] ) ? $expected[ $action ] : '?' ) );
	wpel_check( method_exists( 'WPEL_Admin', 'handle_' . $def[0] ), "$action has a handler" );
}
wpel_check( WPEL_DB::CAP === 'wpel_manage' && WPEL_DB::CAP_REPORTS === 'wpel_reports', 'capability constants unchanged' );

/* ------------------------------------------------ Every action, every gate. */
wpel_reset();
foreach ( WPEL_Admin::ACTIONS as $action => $def ) {
	$cap   = $def[2];
	$id    = $def[1] ? 7 : 0;
	$nonce = 'n:' . WPEL_Admin::nonce_action( $action, $id );
	$post  = array( '_wpnonce' => $nonce );
	if ( $def[1] ) {
		$post['id'] = (string) $id;
	}
	$without = array_values( array_diff( WPEL_ALL_CAPS, array( $cap ) ) );

	// GET is refused before anything else, even for an Administrator.
	$out = wpel_request( $action, 'GET', $post, WPEL_ALL_CAPS );
	wpel_check( 0 === strpos( $out, 'wp_die: Invalid request' ), "$action: GET refused" );

	// No nonce, wrong nonce, array nonce: refused even with every capability.
	wpel_check( wpel_nonce_refused( wpel_request( $action, 'POST', array_diff_key( $post, array( '_wpnonce' => 1 ) ), WPEL_ALL_CAPS ) ), "$action: missing nonce refused" );
	wpel_check( wpel_nonce_refused( wpel_request( $action, 'POST', array( '_wpnonce' => 'n:wpel_other|0' ) + $post, WPEL_ALL_CAPS ) ), "$action: another action's nonce refused" );
	wpel_check( wpel_nonce_refused( wpel_request( $action, 'POST', array( '_wpnonce' => array( $nonce ) ) + $post, WPEL_ALL_CAPS ) ), "$action: array nonce refused" );

	// A nonce for one record does not work for another.
	if ( $def[1] ) {
		wpel_check( wpel_nonce_refused( wpel_request( $action, 'POST', array( 'id' => '8' ) + $post, WPEL_ALL_CAPS ) ), "$action: nonce bound to the record id" );
	}

	// A valid nonce is not authorization: every other capability, but not this one.
	wpel_check( wpel_denied( wpel_request( $action, 'POST', $post, $without ) ), "$action: valid nonce without $cap is refused" );
	// Subscriber and anonymous visitor with a valid nonce.
	wpel_check( wpel_denied( wpel_request( $action, 'POST', $post, array( 'read' ) ) ), "$action: Subscriber refused" );
	wpel_check( wpel_denied( wpel_request( $action, 'POST', $post, array() ) ), "$action: logged-out visitor refused" );
}

// With the capability and a valid nonce the handler does run (it redirects).
$db = $GLOBALS['wpdb'];
$db->add_event( array( 'title' => 'Mine', 'owner_id' => 1 ) );
$out = wpel_request( 'wpel_archive_event', 'POST', array( '_wpnonce' => 'n:' . WPEL_Admin::nonce_action( 'wpel_archive_event', 1 ), 'id' => '1' ), array( 'read', 'wpel_manage' ) );
wpel_check( 0 === strpos( $out, 'redirect: ' ) && 'archived' === $db->t['events'][1]->status, 'allowed request reaches the handler' );

// An unknown admin_post_ hook is refused.
wpel_check( 0 === strpos( wpel_request( 'wpel_nope', 'POST', array(), WPEL_ALL_CAPS ), 'wp_die: Invalid request' ), 'unknown action refused' );

/* ----------------------------------------------------- Admin screens. */
foreach ( WPEL_Admin::pages() as $slug => $p ) {
	$_GET = array( 'page' => $slug );
	wpel_as_caps( array_values( array_diff( WPEL_ALL_CAPS, array( $p[1] ) ) ) );
	try {
		ob_start();
		WPEL_Admin::render();
		$out = 'rendered';
	} catch ( RuntimeException $e ) {
		$out = $e->getMessage();
	}
	ob_end_clean();
	wpel_check( wpel_denied( str_replace( 'view this page', 'do that', $out ) ), "screen $slug refused without {$p[1]}" );
}
$_GET = array( 'page' => '../../wp-config' );
wpel_as_caps( WPEL_ALL_CAPS );
try {
	WPEL_Admin::render();
	$out = 'rendered';
} catch ( RuntimeException $e ) {
	$out = $e->getMessage();
}
wpel_check( 'rendered' !== $out, 'screen outside the whitelist refused' );
$_GET = array();

/* ------------------------------------------- Data layer re-checks (defence in depth). */
wpel_reset();
$db = $GLOBALS['wpdb'];
$db->add_event( array( 'title' => 'Mine', 'owner_id' => 1 ) );
$item = $db->add_item( 1, 10, 2 );
$db->t['reservations'][1] = (object) array( 'id' => 1, 'item_id' => $item, 'event_id' => 1, 'qty' => 2, 'status' => 'active', 'confirmation' => 'C1', 'name' => 'Pat', 'email' => 'p@example.com', 'phone' => '', 'created_at' => '2026-12-01 10:00:00' );
$before = serialize( $db->t );

// Logged-in user with every capability except the one each call needs.
$no_manage  = array_values( array_diff( WPEL_ALL_CAPS, array( 'wpel_manage' ) ) );
$no_reports = array_values( array_diff( WPEL_ALL_CAPS, array( 'wpel_reports' ) ) );
$calls = array(
	'save_event (new)'   => array( $no_manage, function () {
		return WPEL_Data::save_event( 0, array( 'title' => 'X', 'event_start' => '2027-01-01T10:00', 'status' => 'open' ) );
	} ),
	'save_event (edit)'  => array( $no_manage, function () {
		return WPEL_Data::save_event( 1, array( 'title' => 'X', 'event_start' => '2027-01-01T10:00', 'status' => 'open' ) );
	} ),
	'delete_event'       => array( $no_manage, function () {
		return WPEL_Data::delete_event( 1 );
	} ),
	'set_archived'       => array( $no_manage, function () {
		return WPEL_Data::set_archived( 1, true );
	} ),
	'duplicate_event'    => array( $no_manage, function () {
		return WPEL_Data::duplicate_event( 1 );
	} ),
	'reorder_items'      => array( $no_manage, function () use ( $item ) {
		return WPEL_Data::reorder_items( 1, array( (string) $item ) );
	} ),
	'save_item'          => array( $no_manage, function () use ( $item ) {
		return WPEL_Data::save_item( $item, array( 'event_id' => '1', 'name' => 'X', 'qty_needed' => '3', 'image_url' => '' ) );
	} ),
	'delete_item'        => array( $no_manage, function () use ( $item ) {
		return WPEL_Data::delete_item( $item );
	} ),
	'reservation cancel' => array( $no_reports, function () {
		return WPEL_Reservations::cancel( 1 );
	} ),
	'attendee cancel'    => array( $no_reports, function () {
		return WPEL_Attendees::cancel( 1 );
	} ),
);
foreach ( $calls as $name => $c ) {
	wpel_as_caps( $c[0] );
	$r = call_user_func( $c[1] );
	wpel_check( is_wp_error( $r ) && in_array( 'wpel_cap', $r->get_error_codes(), true ), "data layer: $name refused without its capability" );
}
wpel_check( serialize( $db->t ) === $before, 'data layer: nothing changed by the refused calls' );

wpel_as_caps( $no_reports );
wpel_check( array() === WPEL_Reservations::report( array() ), 'data layer: reservations report empty without wpel_reports' );
wpel_check( array() === WPEL_Attendees::report( array() ), 'data layer: attendees report empty without wpel_reports' );
foreach ( array( 'WPEL_Reservations', 'WPEL_Attendees' ) as $cls ) {
	try {
		$cls::export_csv( array() );
		$out = 'exported';
	} catch ( RuntimeException $e ) {
		$out = $e->getMessage();
	}
	wpel_check( wpel_denied( $out ), "data layer: $cls CSV export refused without wpel_reports" );
}

wpel_check( is_wp_error( WPEL_Access::check( '' ) ) && is_wp_error( WPEL_Access::check( array( 'read' ) ) ), 'WPEL_Access::check refuses an empty or non-string capability' );

/* --------------------------------------------- No other entry points. */
$root = rtrim( WPEL_DIR, '/' );
$it   = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS ) );
foreach ( $it as $f ) {
	$rel = substr( $f->getPathname(), strlen( $root ) + 1 );
	if ( '.php' !== substr( $rel, -4 ) || preg_match( '#^(\.git|tools|vendor)/#', $rel ) ) {
		continue;
	}
	$src = (string) file_get_contents( $f->getPathname() );
	wpel_check( ! preg_match( '/[\'"]wp_ajax_|[\'"]admin_post_nopriv_|register_rest_route\s*\(|xmlrpc_methods/', $src ), "$rel registers no AJAX, nopriv admin-post, REST or XML-RPC endpoint" );
	if ( 'admin/class-wpel-admin.php' !== $rel ) {
		wpel_check( ! preg_match( '/[\'"]admin_post_/', $src ), "$rel registers no admin-post action outside the dispatcher" );
	}
}

wpel_done();
