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
$before = serialize( wpel_data_tables() );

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
wpel_check( serialize( wpel_data_tables() ) === $before, 'data layer: nothing changed by the refused calls' );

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

/* ------------------ Every restricted read refuses on its own, whoever calls it. */
foreach ( array( 'audit' => 'WPEL_Audit', 'health' => 'WPEL_Health', 'guide' => 'WPEL_Guide', 'pages' => 'WPEL_Pages', 'privacy' => 'WPEL_Privacy' ) as $file => $cls ) {
	class_exists( $cls, false ) || require WPEL_DIR . 'includes/class-wpel-' . $file . '.php';
}
wpel_reset();
$db = $GLOBALS['wpdb'];
$db->add_event( array( 'title' => 'Mine', 'owner_id' => 1 ) );
wpel_as_caps( array( 'read' ), 9 );
wpel_check( array() === WPEL_Data::events() && 0 === WPEL_Data::archived_count(), 'campaign list (with closed and archived) empty for a Subscriber' );
wpel_check( null === WPEL_Data::own_event( 1 ) && ! WPEL_Access::can_event( $db->t['events'][1] ), 'a Subscriber may not open a campaign, with Own campaigns only off' );
wpel_check( array() === WPEL_Access::owners(), 'user names for the owner list: none without wpel_manage_all' );
wpel_as_caps( array( 'wpel_manage', 'wpel_reports', 'wpel_manage_all' ), 9 );
wpel_audit_clear();
wpel_check( array() === WPEL_Audit::recent(), 'event log empty without manage_options' );
$e = wpel_audit_entries();
wpel_check( 1 === count( $e ) && 'access_denied' === $e[0][0], 'a refusal inside the plugin is logged' );
wpel_check( array() === WPEL_Health::local_checks() && array() === WPEL_Health::web_checks(), 'health checks tell nothing without manage_options' );
wpel_check( is_wp_error( WPEL_Pages::apply_template( 7, 'default' ) ), 'page layout cannot be chosen without manage_options' );
wpel_check( is_wp_error( WPEL_Privacy::export( 'p@example.com' ) ) && is_wp_error( WPEL_Privacy::erase( 'p@example.com' ) ), 'privacy tools return an error, not an empty result, without WordPress\'s own privacy capabilities' );
wpel_as_caps( array( 'read' ), 9 );
wpel_check( '' === WPEL_Guide::html(), 'User Guide empty without wpel_manage' );

// "Require login" holds where the sign-up is saved, not only on the form.
wpel_reset( array( 'require_login' => 1 ) );
$db = $GLOBALS['wpdb'];
$db->add_event( array( 'rsvp_enabled' => 1 ) );
$item   = $db->add_item( 1, 5 );
$person = array( 'name' => 'Pat', 'email' => 'p@example.com', 'phone' => '555-123-4567' );
wpel_as_caps( array() );
$a = WPEL_Reservations::reserve( $item, 1, $person );
$b = WPEL_Attendees::sign_up( 1, 1, $person );
wpel_check( is_wp_error( $a ) && 'wpel_login' === $a->get_error_code() && is_wp_error( $b ) && 'wpel_login' === $b->get_error_code() && ! $db->t['reservations'] && ! $db->t['attendees'], 'require login: a visitor\'s sign-up is refused by the function that saves it' );
wpel_as_caps( array( 'read' ), 9 );
wpel_check( is_array( WPEL_Reservations::reserve( $item, 1, $person ) ) && is_array( WPEL_Attendees::sign_up( 1, 1, $person ) ), 'require login: a logged-in Subscriber may sign up' );
$got = (array) WPEL_Reservations::get( 1 ) + (array) WPEL_Attendees::get( 1 );
wpel_check( ! array_intersect( array( 'name', 'email', 'phone', 'user_id' ), array_keys( $got ) ), 'the confirmation page\'s rows carry no personal data' );

/* ---- Every handler and screen file checks the capability in its own code. */
$src = (string) file_get_contents( WPEL_DIR . 'admin/class-wpel-admin.php' );
foreach ( WPEL_Admin::ACTIONS as $action => $def ) {
	$m = new ReflectionMethod( 'WPEL_Admin', 'handle_' . $def[0] );
	wpel_check( $m->isPrivate(), "$action: handler cannot be called from outside" );
	wpel_check( 1 === preg_match( '/function handle_' . $def[0] . '\([^)]*\) \{\s*self::authorize\( \'' . $action . '\' \);/', $src ), "$action: handler checks its capability before anything else" );
	$m->setAccessible( true );
	wpel_as_caps( array_values( array_diff( WPEL_ALL_CAPS, array( $def[2] ) ) ) );
	try {
		$m->invokeArgs( null, $m->getNumberOfParameters() ? array( 1 ) : array() );
		$out = 'ran';
	} catch ( RuntimeException $e ) {
		$out = $e->getMessage();
	}
	wpel_check( wpel_denied( $out ), "$action: handler refuses without {$def[2]} when reached directly" );
}
$screens = array( 'partials/health.php' => 'manage_options' );
foreach ( WPEL_Admin::pages() as $p ) {
	$screens[ $p[2] ] = $p[1];
}
foreach ( $screens as $file => $cap ) {
	wpel_as_caps( array_values( array_diff( WPEL_ALL_CAPS, array( $cap ) ) ) );
	ob_start();
	include WPEL_DIR . 'admin/views/' . $file;
	wpel_check( '' === trim( (string) ob_get_clean() ), "screen file $file prints nothing without $cap, whatever includes it" );
}
$names = array();
foreach ( array( '', 'partials/' ) as $d ) {
	foreach ( glob( WPEL_DIR . 'admin/views/' . $d . '*.php' ) as $f ) {
		$names[] = $d . basename( $f );
	}
}
wpel_check( ! array_diff( $names, array_keys( $screens ), array( 'index.php', 'partials/index.php' ) ), 'every screen file is covered above' );

/*
 * ---- Every public function that touches the database, options, users or the
 * network either checks a capability itself or is listed here with the reason
 * it must not. A new one fails until it does one or the other.
 */
$open = array(
	// Public pages: what any visitor may see or do.
	'WPEL_Data::event'              => 'campaign shown publicly; admin screens use own_event()',
	'WPEL_Data::public_events'      => 'open campaigns only',
	'WPEL_Data::items'              => 'public list',
	'WPEL_Data::item'               => 'public list',
	'WPEL_Reservations::get'        => 'confirmation page: no personal data in the row',
	'WPEL_Attendees::get'           => 'confirmation page: no personal data in the row',
	'WPEL_Attendees::insert_row'    => 'second half of sign_up() and reserve(), which check may_sign_up()',
	'WPEL_Duplicates::lock_event'   => 'row lock inside a sign-up',
	'WPEL_Duplicates::attendee_exists'    => 'yes or no, inside a sign-up',
	'WPEL_Duplicates::reservation_exists' => 'yes or no, inside a sign-up',
	// Numbers only.
	'WPEL_Data::reservation_count'  => 'a count',
	'WPEL_Attendees::count_for'     => 'a count',
	'WPEL_Attendees::headcount'     => 'a count',
	// Run by WordPress with no user (WP-CLI, a visitor's request after an update); no input.
	'WPEL_DB::maybe_upgrade'        => 'only when the schema version differs',
	'WPEL_DB::install'              => 'schema',
	'WPEL_DB::install_caps'         => 'fixed grants, once',
	'WPEL_DB::install_caps_v2'      => 'fixed grants, once',
	'WPEL_DB::install_caps_v3'      => 'fixed removal, once',
	'WPEL_DB::ensure_caps'          => 'fixed grants to Administrators',
	'WPEL_Role::install'            => 'fixed role, once',
	'WPEL_Settings::ensure_defaults' => 'fills in missing settings',
	'WPEL_Pages::setup'             => 'creates the page only when missing',
	// Lookups with nothing private in them, and the log's own writer.
	'WPEL_Settings::all'            => 'settings the public form needs',
	'WPEL_Pages::page_id'           => 'id of a public page',
	'WPEL_Access::valid_owner'      => 'yes or no for one id, used by save_event()',
	'WPEL_Access::owner_name'       => 'one display name, for a campaign already opened',
	'WPEL_Audit::log'               => 'append only',
);
$gate  = '/WPEL_Access::check\(|self::check\(|current_user_can\(|WPEL_Access::is_staff\(|self::is_staff\(|may_sign_up\(|self::can_reassign\(|defined\( \'WP_UNINSTALL_PLUGIN\' \)/';
$touch = '/\$wpdb->(?!prefix)|update_option\(|add_option\(|delete_option\(|get_option\(|update_post_meta\(|wp_insert_post\(|get_users\(|get_userdata\(|add_role\(|remove_role\(|->add_cap\(|->remove_cap\(|self_request\(|scandir\(/';
$seen  = array();
foreach ( glob( WPEL_DIR . 'includes/class-*.php' ) as $f ) {
	$src = (string) file_get_contents( $f );
	$cls = preg_match( '/^class (\w+)/m', $src, $c ) ? $c[1] : '';
	if ( 'WPEL_Util' === $cls ) {
		continue; // Formatting and request helpers.
	}
	$parts = preg_split( '/^\t((?:public|private) static function \w+)\(/m', $src, -1, PREG_SPLIT_DELIM_CAPTURE );
	for ( $n = 1; $n < count( $parts ); $n += 2 ) {
		$name = $cls . '::' . substr( $parts[ $n ], strrpos( $parts[ $n ], ' ' ) + 1 );
		if ( 0 !== strpos( $parts[ $n ], 'public' ) || ! preg_match( $touch, $parts[ $n + 1 ] ) ) {
			continue;
		}
		$seen[]  = $name;
		$guarded = 1 === preg_match( $gate, $parts[ $n + 1 ] );
		wpel_check( $guarded xor isset( $open[ $name ] ), "$name checks a capability itself, or is listed as open with the reason (guarded: " . ( $guarded ? 'yes' : 'no' ) . ')' );
	}
}
wpel_check( ! array_diff( array_keys( $open ), $seen ), 'no stale entries in the open list: ' . implode( ', ', array_diff( array_keys( $open ), $seen ) ) );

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
