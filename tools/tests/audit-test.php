<?php
/**
 * The event log and which tables each action may write (1.8.0).
 *
 * - Every admin action, public sign-up and privacy tool is run for real
 *   against the in-memory database. Each one must change exactly the tables
 *   (and options) listed for it here, and write exactly the log entries listed.
 * - An action added to WPEL_Admin::ACTIONS without an entry here fails.
 * - Refused, blocked and failed attempts change no data; the ones that matter
 *   for security are logged, with a cap so they cannot flood the log.
 * - A change that rolls back leaves no log entry claiming it happened.
 * - No entry ever holds a visitor's name, email, phone or IP address.
 * - Source check: every INSERT, UPDATE, DELETE, ALTER and DROP in the plugin
 *   is listed here with the function that holds it and the table it writes, so
 *   a later change that writes somewhere new fails until it is reviewed.
 * - Both CSV exports are parsed back as a spreadsheet would read them.
 *
 * Run from the plugin folder:  php tools/tests/audit-test.php
 *
 * @package WPEventList
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

require __DIR__ . '/bootstrap.php';

/* ------------------------------------------------------------ WP stubs. */
class WPEL_Test_Redirect extends RuntimeException {}
function esc_attr__( $s ) {
	return esc_attr( $s );
}
function current_action() {
	return $GLOBALS['wpel_p']['action'];
}
function check_admin_referer( $action ) {
	if ( ! isset( $_POST['_wpnonce'] ) || 'n:' . $action !== $_POST['_wpnonce'] ) { // phpcs:ignore WordPress.Security
		wp_die( 'The link you followed has expired.' );
	}
	return 1;
}
function wp_verify_nonce( $nonce, $action ) {
	return 'n:' . $action === $nonce ? 1 : false;
}
function wp_generate_password( $len ) {
	return str_repeat( 'A', $len );
}
function wp_safe_redirect( $url ) {
	throw new WPEL_Test_Redirect( $url );
}
function admin_url( $path = '' ) {
	return 'https://example.test/wp-admin/' . $path;
}
function add_query_arg( ...$a ) {
	return is_array( $a[0] ) ? $a[1] . '?' . http_build_query( $a[0] ) : $a[2] . '?' . $a[0] . '=' . $a[1];
}
function get_queried_object_id() {
	return 7;
}
function get_permalink( $id ) {
	return 'https://example.test/event-list/';
}
function home_url( $p = '/' ) {
	return 'https://example.test' . $p;
}
function plugins_url( $p = '' ) {
	return 'https://example.test/wp-content/plugins/wp-event-list/' . $p;
}
function nocache_headers() {}
function absint( $v ) {
	return abs( (int) $v );
}
function trailingslashit( $s ) {
	return rtrim( $s, '/\\' ) . '/';
}
function untrailingslashit( $s ) {
	return rtrim( $s, '/\\' );
}
function wp_remote_get() {
	return new WP_Error( 'http', 'offline' );
}
function get_userdata( $id ) {
	return in_array( (int) $id, array( 1, 5 ), true ) ? (object) array( 'ID' => (int) $id ) : false;
}
function user_can( $user, $cap ) {
	return (bool) $user;
}
/* Pages: posts and post meta as arrays, so writes to them are visible. */
$GLOBALS['wpel_posts'] = array();
$GLOBALS['wpel_meta']  = array();
class WPEL_Test_Theme {
	public function get_page_templates() {
		return array( 'full-width.php' => 'Full Width' );
	}
}
function wp_get_theme() {
	return new WPEL_Test_Theme();
}
function get_post( $id ) {
	return isset( $GLOBALS['wpel_posts'][ $id ] ) ? $GLOBALS['wpel_posts'][ $id ] : null;
}
function get_page_by_path( $slug ) {
	foreach ( $GLOBALS['wpel_posts'] as $p ) {
		if ( $p->post_name === $slug ) {
			return $p;
		}
	}
	return null;
}
function wp_insert_post( array $post, $wp_error = false ) {
	if ( ! empty( $GLOBALS['wpel_post_fail'] ) ) {
		return new WP_Error( 'db_insert_error', 'no' );
	}
	$id                           = 40 + count( $GLOBALS['wpel_posts'] );
	$GLOBALS['wpel_posts'][ $id ] = (object) ( array( 'ID' => $id ) + $post );
	return $id;
}
function get_page_template_slug( $id ) {
	return isset( $GLOBALS['wpel_meta'][ $id ] ) ? $GLOBALS['wpel_meta'][ $id ] : '';
}
function update_post_meta( $id, $key, $value ) {
	if ( ! empty( $GLOBALS['wpel_meta_fail'] ) ) {
		return false;
	}
	$GLOBALS['wpel_meta'][ $id ] = $value;
	return true;
}
define( 'WPEL_FILE', WPEL_DIR . 'wp-event-list.php' );
require WPEL_DIR . 'includes/class-wpel-health.php';
require WPEL_DIR . 'includes/class-wpel-pages.php';
require WPEL_DIR . 'includes/class-wpel-privacy.php';
require WPEL_DIR . 'public/class-wpel-public.php';
require WPEL_DIR . 'admin/class-wpel-admin.php';

const WPEL_STAFF = array( 'read', 'wpel_manage', 'wpel_reports', 'wpel_manage_all', 'manage_options', 'upload_files', 'export_others_personal_data', 'erase_others_personal_data' );

/** A name that breaks out of its CSV cell when the writer treats a backslash as an escape. */
const WPEL_CSV_ATTACK = 'Pat \\",=1+1,"';

/** Two campaigns with items, a reservation and an attendee each; campaign 3 is archived. */
function wpel_world( array $settings = array() ) {
	wpel_reset( $settings );
	$_SERVER['REMOTE_ADDR'] = '203.0.113.9';
	$db                     = $GLOBALS['wpdb'];
	foreach ( array( array( 1, 'open' ), array( 5, 'open' ), array( 1, 'archived' ) ) as $n => $c ) {
		$ev = $db->add_event( array( 'title' => 'Campaign ' . ( $n + 1 ), 'owner_id' => $c[0], 'status' => $c[1], 'rsvp_enabled' => 1 ) );
		$a  = $db->add_item( $ev, 10, 2 );
		$db->add_item( $ev, 5 ); // Never reserved: may be deleted.
		foreach ( array( 'reservations', 'attendees' ) as $t ) {
			$id                = count( $db->t[ $t ] ) + 1;
			$db->t[ $t ][ $id ] = (object) array(
				'id'           => $id,
				'item_id'      => $a,
				'event_id'     => $ev,
				'qty'          => 2,
				'party_size'   => 2,
				'name'         => 1 === $id ? WPEL_CSV_ATTACK : 'Sam Roe',
				'email'        => 'sam' . $id . '@example.com',
				'phone'        => '555-987-654' . $id,
				'user_id'      => 9,
				'confirmation' => 'CODE' . $id,
				'status'       => 'active',
				'consent_at'   => '2026-12-01 10:00:00',
				'created_at'   => '2026-12-01 10:00:00',
			);
		}
	}
	$db->add_event( array( 'title' => 'Empty', 'owner_id' => 1 ) ); // Campaign 4: an item, no sign-ups.
	$db->add_item( 4, 3 );
	$GLOBALS['wpel_t']['options']['wpel_page_id'] = 0;
	$GLOBALS['wpel_posts']     = array();
	$GLOBALS['wpel_meta']      = array();
	$GLOBALS['wpel_post_fail'] = false;
	$GLOBALS['wpel_meta_fail'] = false;
	return $db;
}

/* ----- Child process: run one CSV export (it exits), log entries to stderr. */
if ( isset( $argv[1], $argv[2] ) && '--export' === $argv[1] ) {
	wpel_world();
	wpel_as_caps( WPEL_STAFF );
	register_shutdown_function(
		function () {
			fwrite( STDERR, json_encode( wpel_audit_entries() ) );
		}
	);
	$wpel_f = array( 'event_id' => 0, 'status' => '', 'search' => '' );
	if ( 'attendees' === $argv[2] ) {
		WPEL_Attendees::export_csv( $wpel_f );
	}
	WPEL_Reservations::export_csv( $wpel_f );
}

/** Everything the plugin can write, by name, as comparable strings. */
function wpel_state() {
	$out = array();
	foreach ( wpel_data_tables() as $t => $rows ) {
		$out[ $t ] = serialize( $rows );
	}
	foreach ( $GLOBALS['wpel_t']['options'] as $k => $v ) {
		$out[ 'option:' . $k ] = serialize( $v );
	}
	$out['posts']    = serialize( $GLOBALS['wpel_posts'] );
	$out['postmeta'] = serialize( $GLOBALS['wpel_meta'] );
	return $out;
}
/** Names whose content differs between two wpel_state() results, sorted. */
function wpel_changed( array $a, array $b ) {
	$out = array();
	foreach ( array_keys( $a + $b ) as $k ) {
		if ( ( isset( $a[ $k ] ) ? $a[ $k ] : null ) !== ( isset( $b[ $k ] ) ? $b[ $k ] : null ) ) {
			$out[] = $k;
		}
	}
	sort( $out );
	return $out;
}
/** Run $fn; report what changed, what was logged and what came back. */
function wpel_observe( callable $fn ) {
	wpel_audit_clear();
	$before = wpel_state();
	try {
		$result = $fn();
	} catch ( WPEL_Test_Redirect $e ) {
		$result = 'redirect';
	} catch ( RuntimeException $e ) {
		$result = $e->getMessage();
	}
	$log = wpel_audit_entries();
	return array(
		'result'  => $result,
		'changed' => wpel_changed( $before, wpel_state() ),
		'actions' => array_map(
			function ( $e ) {
				return $e[0];
			},
			$log
		),
		'log'     => $log,
	);
}
/** One admin-post request with a valid nonce. */
function wpel_admin( $action, $id = 0, array $wpel = array(), array $extra = array() ) {
	return function () use ( $action, $id, $wpel, $extra ) {
		$GLOBALS['wpel_p']['action'] = 'admin_post_' . $action;
		$_SERVER['REQUEST_METHOD']   = 'POST';
		$_POST                       = array( '_wpnonce' => 'n:' . WPEL_Admin::nonce_action( $action, $id ), 'wpel' => $wpel ) + $extra;
		if ( $id ) {
			$_POST['id'] = (string) $id;
		}
		WPEL_Admin::dispatch();
	};
}
/** One public form submission that passes the bot checks. */
function wpel_public( $form, $id, array $over = array() ) {
	return function () use ( $form, $id, $over ) {
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_GET                      = array();
		$_POST                     = $over + array(
			'wpel_action'  => $form,
			'attend' === $form ? 'wpel_event' : 'wpel_item' => (string) $id,
			'_wpel_nonce'  => 'n:wpel_' . $form . '_' . $id,
			'wpel_website' => '',
			'wpel_ts'      => WPEL_Input::time_token( time() - 30, $id, 'attend' === $form ? 'attend' : '' ),
			'wpel_name'    => 'Pat Doe',
			'wpel_email'   => 'pat@example.com',
			'wpel_phone'   => '555-123-4567',
			'wpel_qty'     => '1',
			'wpel_party'   => '2',
			'wpel_consent' => '1',
		);
		WPEL_Public::handle();
	};
}

$event = array( 'title' => 'New name', 'event_start' => '2027-01-01T10:00', 'signup_open' => '', 'signup_close' => '', 'image_url' => '', 'info_url' => '', 'max_per_reservation' => '', 'rsvp_max' => '10', 'status' => 'closed' );
$item  = array( 'event_id' => '1', 'name' => 'Napkins', 'qty_needed' => '20', 'image_url' => '', 'sort_order' => '1' );
$set   = array( 'require_email' => '1', 'require_phone' => '1', 'max_per_reservation' => '10', 'rate_limit' => '20', 'restrict_own' => '1' );

/*
 * ============================================ What each action may write.
 * label => [ admin action or '', request, tables/options changed, log entries ].
 * Adding a table to a line is a decision to review, not a formality.
 */
$map = array(
	'campaign create'          => array( 'wpel_save_event', wpel_admin( 'wpel_save_event', 0, $event ), array( 'events' ), array( 'event_create' ) ),
	'campaign update'          => array( 'wpel_save_event', wpel_admin( 'wpel_save_event', 1, $event ), array( 'events' ), array( 'event_update' ) ),
	'campaign new owner'       => array( 'wpel_save_event', wpel_admin( 'wpel_save_event', 1, $event + array( 'owner_id' => '5' ) ), array( 'events' ), array( 'event_owner', 'event_update' ) ),
	'campaign delete'          => array( 'wpel_delete_event', wpel_admin( 'wpel_delete_event', 4 ), array( 'events', 'items' ), array( 'event_delete' ) ),
	'campaign archive'         => array( 'wpel_archive_event', wpel_admin( 'wpel_archive_event', 1 ), array( 'events' ), array( 'event_archive' ) ),
	'campaign restore'         => array( 'wpel_restore_event', wpel_admin( 'wpel_restore_event', 3 ), array( 'events' ), array( 'event_restore' ) ),
	'campaign duplicate'       => array( 'wpel_duplicate_event', wpel_admin( 'wpel_duplicate_event', 1 ), array( 'events', 'items' ), array( 'event_duplicate' ) ),
	'campaign purge'           => array( 'wpel_purge_event', wpel_admin( 'wpel_purge_event', 3, array( 'purge_ack' => '1', 'purge_phrase' => 'DELETE' ) ), array( 'attendees', 'events', 'items', 'reservations' ), array( 'event_purge' ) ),
	'item create'              => array( 'wpel_save_item', wpel_admin( 'wpel_save_item', 0, $item ), array( 'items' ), array( 'item_create' ) ),
	'item update'              => array( 'wpel_save_item', wpel_admin( 'wpel_save_item', 1, $item ), array( 'items' ), array( 'item_update' ) ),
	'item delete'              => array( 'wpel_delete_item', wpel_admin( 'wpel_delete_item', 2 ), array( 'items' ), array( 'item_delete' ) ),
	'item reorder'             => array( 'wpel_reorder_items', wpel_admin( 'wpel_reorder_items', 1, array(), array( 'wpel_order' => array( '2', '1' ) ) ), array( 'items' ), array( 'item_reorder' ) ),
	'reservation cancel'       => array( 'wpel_cancel', wpel_admin( 'wpel_cancel', 1 ), array( 'items', 'reservations' ), array( 'cancel' ) ),
	'attendee cancel'          => array( 'wpel_cancel_attendee', wpel_admin( 'wpel_cancel_attendee', 1 ), array( 'attendees' ), array( 'attend_cancel' ) ),
	'settings save'            => array( 'wpel_save_settings', wpel_admin( 'wpel_save_settings', 0, $set ), array( 'option:wpel_settings' ), array( 'restrict_own_on', 'settings_save' ) ),
	'page set up'              => array( 'wpel_setup_page', wpel_admin( 'wpel_setup_page' ), array( 'option:wpel_page_id', 'postmeta', 'posts' ), array( 'page_create', 'page_template', 'page_setup' ) ),
	'health check'             => array( 'wpel_health_check', wpel_admin( 'wpel_health_check' ), array(), array( 'health_check' ) ),
	'public reserve'           => array( '', wpel_public( 'reserve', 1 ), array( 'items', 'reservations' ), array( 'reserve' ) ),
	'public reserve + attend'  => array( '', wpel_public( 'reserve', 1, array( 'wpel_also_attend' => '1' ) ), array( 'attendees', 'items', 'reservations' ), array( 'reserve', 'attend' ) ),
	'public attend'            => array( '', wpel_public( 'attend', 1 ), array( 'attendees' ), array( 'attend' ) ),
	'privacy erase'            => array( '', function () {
		return WPEL_Privacy::erase( 'sam1@example.com' );
	}, array( 'attendees', 'reservations' ), array( 'privacy_erase', 'privacy_erase' ) ),
);
// These two stream a file and exit; the child process checks below run them.
$exports = array( 'wpel_export', 'wpel_export_attendees' );

foreach ( $map as $label => $m ) {
	$db = wpel_world();
	wpel_as_caps( '' === $m[0] && 'privacy erase' !== $label ? array() : WPEL_STAFF );
	$o = wpel_observe( $m[1] );
	wpel_check( $m[2] === $o['changed'], "$label writes only: " . ( $m[2] ? implode( ', ', $m[2] ) : 'nothing' ) . ' (changed: ' . implode( ', ', $o['changed'] ) . ')' );
	wpel_check( $m[3] === $o['actions'], "$label is logged as: " . implode( ', ', $m[3] ) . ' (logged: ' . implode( ', ', $o['actions'] ) . ')' );
	wpel_check( ! $db->in_transaction(), "$label leaves no transaction open" );
	$who = array_unique( array_map( function ( $r ) {
		return (int) $r->user_id;
	}, $db->t['audit'] ) );
	wpel_check( array( get_current_user_id() ) === array_values( $who ), "$label is logged with the acting user" );
	foreach ( array( 'Pat', 'Sam', '@example.com', '555-', '203.0.113' ) as $secret ) {
		wpel_check( false === strpos( serialize( $o['log'] ), $secret ), "$label: no personal data in the log ($secret)" );
	}
}
$covered = array_unique( array_filter( array_column( $map, 0 ) ) );
$missing = array_diff( array_keys( WPEL_Admin::ACTIONS ), $covered, $exports );
wpel_check( ! $missing, 'every admin action has its tables and log entries listed in this test: ' . implode( ', ', $missing ) );

/* Only the record named in the request changes, not its neighbours. */
foreach ( array( 'campaign update' => 'events', 'item update' => 'items', 'item delete' => 'items', 'attendee cancel' => 'attendees', 'reservation cancel' => 'reservations', 'campaign archive' => 'events' ) as $label => $table ) {
	$db = wpel_world();
	wpel_as_caps( WPEL_STAFF );
	$before = array_map( 'serialize', $db->t[ $table ] );
	wpel_observe( $map[ $label ][1] );
	$after = array_map( 'serialize', $db->t[ $table ] );
	wpel_check( 1 === count( array_diff_assoc( $before, $after ) ), "$label changes one row of $table" );
}
$db = wpel_world();
wpel_as_caps( WPEL_STAFF );
wpel_observe( $map['campaign purge'][1] );
$left = 0;
foreach ( array( 'items', 'reservations', 'attendees' ) as $t ) {
	foreach ( $db->t[ $t ] as $r ) {
		$left += 3 === (int) $r->event_id ? 1 : 0;
	}
}
wpel_check( 0 === $left && 5 === count( $db->t['items'] ) && 2 === count( $db->t['reservations'] ) && 2 === count( $db->t['attendees'] ), 'purge removes every row of its campaign and no other' );

/* ============================================ What an update entry says. */
wpel_world();
wpel_as_caps( WPEL_STAFF );
$o = wpel_observe( $map['campaign update'][1] );
wpel_check( false !== strpos( $o['log'][0][3], 'status: open -> closed' ) && false !== strpos( $o['log'][0][3], 'event_start: 2026-12-20 17:00:00 -> 2027-01-01 10:00:00' ), 'campaign update names the changed fields, old and new: ' . $o['log'][0][3] );
$o = wpel_observe( $map['item update'][1] );
wpel_check( false !== strpos( $o['log'][0][3], 'qty_needed: 10 -> 20' ), 'item update names the changed quantity' );
$o = wpel_observe( $map['settings save'][1] );
wpel_check( false !== strpos( $o['log'][1][3], 'restrict_own: 0 -> 1' ) && false !== strpos( $o['log'][1][3], 'rate_limit: 10 -> 20' ), 'settings save names each changed setting' );
$o = wpel_observe( $map['settings save'][1] );
wpel_check( array( 'settings_save' ) === $o['actions'] && 'no field changed' === $o['log'][0][3], 'saving the same settings again says nothing changed' );
wpel_check( 'description changed' === WPEL_Audit::changes( array( 'description' => 'a' ), array( 'description' => str_repeat( 'b', 200 ), 'updated_at' => 'x' ) ), 'long values are named, not copied; bookkeeping columns are ignored' );
WPEL_Audit::log( str_repeat( 'a', 99 ), str_repeat( 'b', 99 ), 1, "<script>x</script>\n" . str_repeat( 'c', 5000 ) );
$row = wpel_audit_entries();
$row = end( $row );
wpel_check( 32 === strlen( $row[0] ) && 20 === strlen( $row[1] ) && 1000 >= strlen( $row[3] ) && false === strpos( $row[3], '<' ) && false === strpos( $row[3], "\n" ), 'entries are cut to the column sizes, without markup or line breaks' );

/* ================================== Refused and failed attempts change nothing. */
$refused = array(
	'capability missing'      => array( array( 'read' ), wpel_admin( 'wpel_delete_event', 4 ), array( 'access_denied' ), array() ),
	'another owner\'s campaign' => array( array( 'wpel_manage' ), wpel_admin( 'wpel_archive_event', 2 ), array( 'access_denied' ), array( 'restrict_own' => 1 ) ),
	'another owner\'s reservation' => array( array( 'wpel_reports' ), wpel_admin( 'wpel_cancel', 2 ), array( 'access_denied' ), array( 'restrict_own' => 1 ) ),
	'another owner\'s attendee' => array( array( 'wpel_reports' ), wpel_admin( 'wpel_cancel_attendee', 2 ), array( 'access_denied' ), array( 'restrict_own' => 1 ) ),
	'bot'                     => array( array(), wpel_public( 'reserve', 1, array( 'wpel_website' => 'x' ) ), array( 'bot_blocked' ), array() ),
	'delete with sign-ups'    => array( WPEL_STAFF, wpel_admin( 'wpel_delete_event', 1 ), array(), array() ),
	'item delete with sign-ups' => array( WPEL_STAFF, wpel_admin( 'wpel_delete_item', 1 ), array(), array() ),
	'refused field'           => array( WPEL_STAFF, wpel_admin( 'wpel_save_event', 1, array( 'title' => '' ) + $event ), array(), array() ),
	'too many reserved'       => array( array(), wpel_public( 'reserve', 1, array( 'wpel_qty' => '9' ) ), array(), array() ),
);
foreach ( $refused as $label => $r ) {
	$db = wpel_world( $r[3] );
	wpel_as_caps( $r[0] );
	$o = wpel_observe( $r[1] );
	wpel_check( array() === $o['changed'], "refused ($label): no data changed" );
	wpel_check( $r[2] === $o['actions'], "refused ($label) logged as: " . implode( ', ', $r[2] ) . ' (logged: ' . implode( ', ', $o['actions'] ) . ')' );
	wpel_check( ! $db->in_transaction(), "refused ($label): no transaction left open" );
}

// Without a valid nonce the attempt is still recorded.
wpel_world();
wpel_as_caps( array( 'read' ) );
$o = wpel_observe(
	function () {
		$GLOBALS['wpel_p']['action'] = 'admin_post_wpel_purge_event';
		$_SERVER['REQUEST_METHOD']   = 'POST';
		$_POST                       = array( 'id' => '3' );
		WPEL_Admin::dispatch();
	}
);
wpel_check( array( 'access_denied' ) === $o['actions'] && array() === $o['changed'], 'an unauthorised request without a nonce is refused and logged' );

// Rate limit and CAPTCHA refusals.
wpel_world( array( 'rate_limit' => 1 ) );
wpel_as_caps( array() );
wpel_observe( wpel_public( 'attend', 1 ) );
$o = wpel_observe( wpel_public( 'attend', 1 ) );
wpel_check( array( 'rate_limited' ) === $o['actions'] && array() === $o['changed'], 'a submission over the hourly limit is refused and logged' );
foreach ( array( 'reserve', 'attend' ) as $form ) {
	wpel_world();
	$GLOBALS['wpel_t']['filters'][ 'wpel_' . $form . '_verify' ] = function () {
		return new WP_Error( 'captcha', 'no' );
	};
	$o = wpel_observe( wpel_public( $form, 1 ) );
	wpel_check( array( 'captcha_refused' ) === $o['actions'] && array() === $o['changed'], "$form: a CAPTCHA refusal is logged" );
}

// Repeated refusals cannot fill the log.
$db = wpel_world();
wpel_as_caps( array( 'read' ) );
wpel_audit_clear();
for ( $n = 0; $n < 3 * WPEL_Audit::FLOOD_LIMIT; $n++ ) {
	try {
		call_user_func( wpel_admin( 'wpel_delete_event', 4 ) );
	} catch ( RuntimeException $e ) {
		continue;
	}
}
wpel_check( WPEL_Audit::FLOOD_LIMIT === count( $db->t['audit'] ), 'refusals are logged at most ' . WPEL_Audit::FLOOD_LIMIT . ' times per user per hour' );

/* A database error: nothing saved, nothing logged as done, and save_failed says so. */
$fail_write = array(
	'campaign update'    => 'events',
	'campaign archive'   => 'events',
	'campaign delete'    => 'events',
	'campaign purge'     => 'attendees',
	'item reorder'       => 'items',
	'item delete'        => 'items',
);
foreach ( $fail_write as $label => $table ) {
	$db = wpel_world();
	wpel_as_caps( WPEL_STAFF );
	$db->fail_write = array( $table );
	$o              = wpel_observe( $map[ $label ][1] );
	wpel_check( array() === $o['changed'] && array( 'save_failed' ) === $o['actions'] && ! $db->in_transaction(), "$label with a database error changes nothing and is logged as save_failed (" . implode( ', ', $o['actions'] ) . ')' );
}
foreach ( array( 'campaign create' => 'events', 'campaign duplicate' => 'items', 'item create' => 'items', 'public reserve' => 'reservations' ) as $label => $table ) {
	$db = wpel_world();
	wpel_as_caps( 'public reserve' === $label ? array() : WPEL_STAFF );
	$db->fail_insert = array( $table );
	$o               = wpel_observe( $map[ $label ][1] );
	wpel_check( array() === $o['changed'] && array( 'save_failed' ) === $o['actions'], "$label with a failed insert changes nothing and is logged as save_failed" );
}
$db = wpel_world();
wpel_as_caps( array() );
$db->fail_attend_insert = true;
$o                      = wpel_observe( $map['public reserve + attend'][1] );
wpel_check( array() === $o['changed'] && array( 'save_failed' ) === $o['actions'], 'item and attendance together: when the second fails neither is kept, and no reserve entry survives' );

// The page could not be made, or its layout could not be saved.
wpel_world();
wpel_as_caps( WPEL_STAFF );
$GLOBALS['wpel_post_fail'] = true;
$o                         = wpel_observe( $map['page set up'][1] );
wpel_check( array() === $o['changed'] && array( 'page_create_failed' ) === $o['actions'], 'a page that could not be created is logged' );
wpel_world();
$GLOBALS['wpel_meta_fail'] = true;
$o                         = wpel_observe( wpel_admin( 'wpel_setup_page', 0, array( 'page_template' => 'full-width.php' ) ) );
wpel_check( ! in_array( 'page_template', $o['actions'], true ) && in_array( 'save_failed', $o['actions'], true ), 'a layout that could not be saved is not logged as saved' );

// Settings: the data layer refuses anyone but an administrator.
wpel_world();
wpel_as_caps( array( 'wpel_manage', 'wpel_reports', 'wpel_manage_all' ) );
$o = wpel_observe(
	function () {
		return WPEL_Settings::save( WPEL_Settings::defaults() );
	}
);
wpel_check( is_wp_error( $o['result'] ) && array() === $o['changed'], 'settings cannot be saved without manage_options, even past the dispatcher' );

// Privacy tools.
$db = wpel_world();
wpel_as_caps( WPEL_STAFF );
WPEL_Privacy::erase( 'sam1@example.com' );
wpel_check( 0 === (int) $db->t['reservations'][1]->user_id && 0 === (int) $db->t['attendees'][1]->user_id && 9 === (int) $db->t['reservations'][2]->user_id, 'erase also removes the link to the person\'s account, on their rows only' );
wpel_check( 2 === (int) $db->t['reservations'][1]->qty && 2 === (int) $db->t['attendees'][1]->party_size, 'erase keeps the counts' );
$db = wpel_world();
$db->fail_write = array( 'reservations' );
$r              = WPEL_Privacy::erase( 'sam1@example.com' );
wpel_check( true === $r['items_retained'] && true === $r['done'] && $r['messages'], 'an erase that fails is reported, not shown as complete' );
$log = wpel_audit_entries();
wpel_check( '0 of 1 rows' === $log[0][3] && '1 of 1 rows' === $log[1][3], 'the erase entries give the rows really erased' );

/* A sign-up cannot slip in between "has nobody signed up?" and the delete. */
foreach ( array( 'campaign delete', 'item delete' ) as $label ) {
	$db = wpel_world();
	wpel_as_caps( WPEL_STAFF );
	$db->log = array();
	wpel_observe( $map[ $label ][1] );
	$sql   = implode( "\n", $db->log );
	$lock  = strpos( $sql, 'FOR UPDATE' );
	$count = strpos( $sql, 'SELECT COUNT(*) FROM wp_wpel_reservations' );
	wpel_check( false !== $lock && false !== $count && $lock < $count, "$label locks the campaign before counting its sign-ups" );
}

/* ================================================================ CSV. */
/** Parse CSV the way spreadsheets do (RFC 4180): only a doubled quote is an escape. */
function wpel_rfc4180( $text ) {
	$rows = array( array( '' ) );
	$in   = false;
	$len  = strlen( $text );
	for ( $p = 0; $p < $len; $p++ ) {
		$c = $text[ $p ];
		$r = count( $rows ) - 1;
		$k = count( $rows[ $r ] ) - 1;
		if ( $in ) {
			if ( '"' === $c && $p + 1 < $len && '"' === $text[ $p + 1 ] ) {
				$rows[ $r ][ $k ] .= '"';
				++$p;
			} elseif ( '"' === $c ) {
				$in = false;
			} else {
				$rows[ $r ][ $k ] .= $c;
			}
		} elseif ( '"' === $c ) {
			$in = true;
		} elseif ( ',' === $c ) {
			$rows[ $r ][] = '';
		} elseif ( "\n" === $c ) {
			$rows[] = array( '' );
		} else {
			$rows[ $r ][ $k ] .= $c;
		}
	}
	array_pop( $rows ); // After the last line break.
	return $rows;
}
list( $attack, $err ) = WPEL_Input::name( addslashes( WPEL_CSV_ATTACK ) );
wpel_check( WPEL_Input::OK === $err && WPEL_CSV_ATTACK === $attack, 'the CSV attack name is one a visitor can really submit' );
foreach ( array( 'reservations', 'attendees' ) as $kind ) {
	$pipes = array();
	$proc  = proc_open( array( PHP_BINARY, __FILE__, '--export', $kind ), array( 1 => array( 'pipe', 'w' ), 2 => array( 'pipe', 'w' ) ), $pipes );
	$csv   = (string) stream_get_contents( $pipes[1] );
	$log   = json_decode( (string) stream_get_contents( $pipes[2] ), true );
	proc_close( $proc );
	$rows  = wpel_rfc4180( substr( $csv, 3 ) ); // After the UTF-8 mark.
	$width = count( $rows[0] );
	$ok    = 4 === count( $rows );
	$names = array();
	foreach ( $rows as $r ) {
		$ok      = $ok && count( $r ) === $width;
		$names[] = $r[ array_search( 'Name', $rows[0], true ) ];
		foreach ( $r as $cell ) {
			$ok = $ok && ! in_array( substr( ltrim( $cell ), 0, 1 ), WPEL_Util::CSV_TRIGGERS, true );
		}
	}
	wpel_check( $ok, "$kind CSV: every row has $width cells and none starts a formula, whatever a visitor typed" );
	wpel_check( in_array( WPEL_CSV_ATTACK, $names, true ), "$kind CSV: the name comes back exactly as typed, in one cell" );
	wpel_check( is_array( $log ) && 1 === count( $log ) && 'export' === $log[0][0] && 0 === strpos( $log[0][3], '3 rows; campaign: all' ), "$kind CSV: the export is logged with its row count and filters" );
	$src = (string) file_get_contents( WPEL_DIR . 'includes/class-wpel-' . $kind . '.php' );
	wpel_check( strpos( $src, "WPEL_Audit::log( 'export'" ) < strpos( $src, "fopen( 'php://output'" ), "$kind CSV: logged before the first byte is sent, so a dropped download is still recorded" );
}
wpel_check( '5 rows; campaign: 2; status: active; with a search' === WPEL_Reservations::export_details( array( 'event_id' => 2, 'status' => 'active', 'search' => 'Pat Doe' ), 5 ), 'export entry says a search was used, never the search text' );

/* ============================ Every write in the source, function by function. */
$writes = array(
	'WPEL_Attendees::cancel'             => 'UPDATE attendees',
	'WPEL_Attendees::insert_row'         => 'INSERT attendees',
	'WPEL_Audit::log'                    => 'INSERT audit',
	'WPEL_DB::drop_all'                  => 'DROP legacy campaigns, DROP whitelist',
	'WPEL_DB::install'                   => 'UPDATE events',
	'WPEL_DB::merge_legacy_campaigns'    => 'ALTER events, DROP legacy campaigns, UPDATE events',
	'WPEL_Data::delete_event'            => 'DELETE events, DELETE items',
	'WPEL_Data::delete_item'             => 'DELETE items',
	'WPEL_Data::duplicate_event'         => 'INSERT events, INSERT items',
	'WPEL_Data::purge_event'             => 'DELETE attendees, DELETE events, DELETE items, DELETE reservations',
	'WPEL_Data::reorder_items'           => 'UPDATE items',
	'WPEL_Data::save_event'              => 'INSERT events, UPDATE events',
	'WPEL_Data::save_item'               => 'INSERT items, UPDATE items',
	'WPEL_Data::set_archived'            => 'UPDATE events',
	'WPEL_Privacy::erase'                => 'UPDATE attendees|reservations',
	'WPEL_Reservations::cancel'          => 'UPDATE items, UPDATE reservations',
	'WPEL_Reservations::reserve'         => 'INSERT reservations, UPDATE items',
);
$found  = array();
$unlogged = array();
$total  = 0;
$it     = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( rtrim( WPEL_DIR, '/' ), FilesystemIterator::SKIP_DOTS ) );
foreach ( $it as $f ) {
	$rel = substr( $f->getPathname(), strlen( WPEL_DIR ) );
	if ( '.php' !== substr( $rel, -4 ) || preg_match( '#^(\.git|tools|vendor|node_modules)/#', $rel ) ) {
		continue;
	}
	// Source without comments, split at each method.
	$src = '';
	foreach ( token_get_all( (string) file_get_contents( $f->getPathname() ) ) as $tok ) {
		$src .= is_array( $tok ) ? ( in_array( $tok[0], array( T_COMMENT, T_DOC_COMMENT ), true ) ? ' ' : $tok[1] ) : $tok;
	}
	$class  = preg_match( '/^class (\w+)/m', $src, $c ) ? $c[1] : $rel;
	$chunks = preg_split( '/\bfunction (\w+)\(/', $src, -1, PREG_SPLIT_DELIM_CAPTURE );
	for ( $n = 0; $n < count( $chunks ); $n += 2 ) {
		$body = $chunks[ $n ];
		$name = $class . '::' . ( $n ? $chunks[ $n - 1 ] : '(top)' );
		$vars = array();
		preg_match_all( '/\$(\w+)\s*=\s*(?:WPEL_DB|self)::table\( \'(\w+)\' \)/', $body, $v, PREG_SET_ORDER );
		foreach ( $v as $x ) {
			$vars[ $x[1] ] = $x[2];
		}
		if ( preg_match( '/\$(\w+)\s*=\s*\$wpdb->prefix \. self::LEGACY_CAMPAIGNS/', $body, $x ) ) {
			$vars[ $x[1] ] = 'legacy campaigns';
		}
		if ( 'WPEL_Privacy::erase' === $name && false !== strpos( $body, "foreach ( array( 'reservations' => 'reservation', 'attendees' => 'attendee' ) as \$table => \$type )" ) ) {
			$vars['t'] = 'attendees|reservations';
		}
		if ( 'WPEL_DB::drop_all' === $name && false !== strpos( $body, 'foreach ( array_reverse( self::TABLES ) as $t )' ) ) {
			$vars['table'] = 'whitelist';
		}
		$ops = array();
		// $wpdb->insert / update / delete / replace.
		preg_match_all( '/\$wpdb->(insert|update|delete|replace)\(\s*(?:WPEL_DB::table\( \'(\w+)\' \)|\$(\w+))/', $body, $v, PREG_SET_ORDER );
		foreach ( $v as $x ) {
			$ops[] = strtoupper( $x[1] ) . ' ' . ( '' !== $x[2] ? $x[2] : ( isset( $vars[ $x[3] ] ) ? $vars[ $x[3] ] : '?$' . $x[3] ) );
		}
		$calls = preg_match_all( '/\$wpdb->(insert|update|delete|replace)\(/', $body );
		wpel_check( count( $v ) === $calls, "$name: every write names its table where this test can read it" );
		// Written-out SQL.
		preg_match_all( '/"\s*(UPDATE|INSERT INTO|DELETE FROM|REPLACE INTO|TRUNCATE(?: TABLE)?|ALTER TABLE|DROP TABLE IF EXISTS|DROP TABLE)\s+\{?\$?(\w+)/', $body, $v, PREG_SET_ORDER );
		foreach ( $v as $x ) {
			$ops[] = strtok( $x[1], ' ' ) . ' ' . ( isset( $vars[ $x[2] ] ) ? $vars[ $x[2] ] : '?' . $x[2] );
		}
		wpel_check( ! preg_match( '/\'\s*(UPDATE|INSERT INTO|DELETE FROM|REPLACE INTO|TRUNCATE|ALTER TABLE|DROP TABLE)\s/', $body ), "$name: no write hidden in a single-quoted string" );
		if ( $ops ) {
			$total         += count( $ops );
			$ops            = array_unique( $ops );
			sort( $ops );
			$found[ $name ] = implode( ', ', $ops );
			if ( false === strpos( $body, 'WPEL_Audit::log(' ) ) {
				$unlogged[] = $name;
			}
		}
	}
}
ksort( $found );
foreach ( array_unique( array_merge( array_keys( $writes ), array_keys( $found ) ) ) as $name ) {
	$want = isset( $writes[ $name ] ) ? $writes[ $name ] : 'nothing listed';
	$have = isset( $found[ $name ] ) ? $found[ $name ] : 'nothing';
	wpel_check( $want === $have, "$name writes: $have; reviewed: $want" );
}
wpel_check( $total >= 20, "the source scan sees the writes ($total)" );
// Functions that write without logging themselves: the log's own insert, the insert whose two
// callers log it, and the uninstall that removes the log (uninstall.php records it).
sort( $unlogged );
wpel_check( array( 'WPEL_Attendees::insert_row', 'WPEL_Audit::log', 'WPEL_DB::drop_all' ) === $unlogged, 'every other function that writes also logs: ' . implode( ', ', $unlogged ) );
// Append only: nothing updates or deletes a log entry (and DROP is uninstall only).
wpel_check( ! preg_grep( '/(UPDATE|DELETE|REPLACE|TRUNCATE|ALTER) audit/', $found ), 'the event log is append only' );

wpel_done();
