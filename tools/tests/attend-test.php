<?php
/**
 * Sign up to Attend (1.3): the per-campaign switch and party limit, the
 * signed time stamp's form kind, the conditional insert, cancelling, owner
 * rules, and how delete, permanent delete and duplicate treat attendees.
 * Runs against the in-memory database, including tampered input.
 *
 * Run from the plugin folder:  php tools/tests/attend-test.php
 *
 * @package WPEventList
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

require __DIR__ . '/bootstrap.php';

function get_userdata( $id ) {
	return false;
}
function user_can( $user, $cap ) {
	return false;
}
function wpel_as( $user, array $caps ) {
	$GLOBALS['wpel_t']['user'] = $user;
	$GLOBALS['wpel_t']['caps'] = $caps;
}
$admin  = array( 'wpel_manage', 'wpel_reports', 'wpel_manage_all', 'manage_options' );
$author = array( 'wpel_manage', 'wpel_reports' );
$person = array(
	'name'  => 'Pat Doe',
	'email' => 'pat@example.com',
	'phone' => '555 123 4567',
);

/** Campaign 1 (owner 5): attend on, party max 4, no items. Campaign 2 (owner 9): attend off. */
function wpel_world( $restrict = 0 ) {
	wpel_reset( array( 'restrict_own' => $restrict ) );
	$db = $GLOBALS['wpdb'];
	$db->add_event( array( 'title' => 'Christmas Supper', 'owner_id' => 5, 'rsvp_enabled' => 1, 'rsvp_max' => 4 ) );
	$db->add_event( array( 'title' => 'Bake Sale', 'owner_id' => 9 ) );
	return $db;
}

/* ------------------------------------------------ Switch and party limit. */
$db = wpel_world();
wpel_check( WPEL_Attendees::enabled( $db->t['events'][1] ), 'enabled: stored 1 is on' );
wpel_check( ! WPEL_Attendees::enabled( $db->t['events'][2] ), 'enabled: stored 0 is off' );
wpel_check( ! WPEL_Attendees::enabled( null ), 'enabled: no campaign is off' );
foreach ( array( 2, '2', -1, 'yes' ) as $bad ) {
	$ev               = clone $db->t['events'][1];
	$ev->rsvp_enabled = $bad;
	wpel_check( ! WPEL_Attendees::enabled( $ev ), 'enabled: only exactly 1 counts, not ' . var_export( $bad, true ) );
}
wpel_check( 4 === WPEL_Attendees::party_max( $db->t['events'][1] ), 'party_max: the campaign value' );
foreach ( array( 0, -3, 1001, 5000000 ) as $bad ) {
	$ev           = clone $db->t['events'][1];
	$ev->rsvp_max = $bad;
	wpel_check( WPEL_Attendees::PARTY_DEFAULT === WPEL_Attendees::party_max( $ev ), 'party_max: out-of-range stored value falls back to the default: ' . $bad );
}
wpel_check( 1000 === WPEL_Attendees::admin_party_max( '1000' ) && 1 === WPEL_Attendees::admin_party_max( '1' ), 'admin party max: 1 and 1000 accepted' );
foreach ( array( '0', '1001', '-1', '1e3', '2.5', '0x10', ' ', 'ten', array( 5 ), null, '99999999' ) as $bad ) {
	wpel_check( null === WPEL_Attendees::admin_party_max( $bad ), 'admin party max refused: ' . var_export( $bad, true ) );
}

/* --------------------------------------------- Time stamp form kinds. */
$t    = 1765000000;
$item = WPEL_Input::time_token( $t, 7 );
$att  = WPEL_Input::time_token( $t, 7, 'attend' );
wpel_check( $item === $t . '.' . hash_hmac( 'sha256', 'wpel_ts|v2|reserve|' . $t . '|7', wp_salt( 'nonce' ) ), 'item stamp is HMAC-SHA256 keyed with wp_salt( nonce ) (1.5.1)' );
wpel_check( $item !== $att, 'attend stamp differs from the item stamp for the same id' );
wpel_check( WPEL_Input::time_token_ok( $att, 7, $t + 10, 'attend' ), 'attend stamp accepted on the attend form' );
wpel_check( ! WPEL_Input::time_token_ok( $item, 7, $t + 10, 'attend' ), 'item stamp refused on the attend form' );
wpel_check( ! WPEL_Input::time_token_ok( $att, 7, $t + 10 ), 'attend stamp refused on the item form' );
wpel_check( ! WPEL_Input::time_token_ok( $att, 8, $t + 10, 'attend' ), 'attend stamp bound to its campaign' );
wpel_check( ! WPEL_Input::time_token_ok( $att, 7, $t + 1, 'attend' ), 'attend stamp: too fast refused' );
wpel_check( ! WPEL_Input::time_token_ok( WPEL_Input::time_token( $t, 7, 'evil' ), 7, $t + 10, 'evil' ), 'unknown form kind refused' );
wpel_check( ! WPEL_Input::time_token_ok( $att, 7, $t + 10, array( 'attend' ) ), 'array form kind refused' );

/* ------------------------------------------------------------- Sign up. */
$db = wpel_world();
wpel_as( 0, array() );
$r = WPEL_Attendees::sign_up( 1, 3, $person );
wpel_check( is_array( $r ) && 1 === $r['id'] && 10 === strlen( $r['confirmation'] ), 'sign up: saved with a confirmation code' );
$row = $db->t['attendees'][1];
wpel_check( 3 === $row->party_size && 'Pat Doe' === $row->name && 'active' === $row->status && 0 === $row->user_id, 'sign up: row holds party, name, status, no user' );
wpel_check( 3 === WPEL_Attendees::headcount( 1 ) && 1 === WPEL_Attendees::count_for( 1 ), 'headcount and count after one sign-up' );
$got = WPEL_Attendees::get( 1 );
wpel_check( $got && 'Christmas Supper' === $got->event_title && 3 === (int) $got->party_size, 'get: joins the campaign title' );

$r = WPEL_Attendees::sign_up( 2, 1, $person );
wpel_check( is_wp_error( $r ) && 'wpel_closed' === $r->get_error_code(), 'sign up refused when Sign up to Attend is off' );
foreach ( array( 0, -1, 5, 1000001 ) as $bad ) {
	$r = WPEL_Attendees::sign_up( 1, $bad, $person );
	wpel_check( is_wp_error( $r ) && 'wpel_party' === $r->get_error_code(), 'sign up refuses party ' . $bad );
}
foreach ( array( 0, -1, 99 ) as $bad ) {
	$r = WPEL_Attendees::sign_up( $bad, 1, $person );
	wpel_check( is_wp_error( $r ), 'sign up refuses campaign id ' . $bad );
}
wpel_check( 1 === count( $db->t['attendees'] ), 'refused sign-ups wrote nothing' );

// Status and window.
$db->t['events'][1]->status = 'closed';
wpel_check( is_wp_error( WPEL_Attendees::sign_up( 1, 1, $person ) ), 'sign up refused when the campaign is Closed' );
$db->t['events'][1]->status = 'archived';
wpel_check( is_wp_error( WPEL_Attendees::sign_up( 1, 1, $person ) ), 'sign up refused when the campaign is Archived' );
$db->t['events'][1]->status      = 'open';
$db->t['events'][1]->signup_open = '2026-12-05 09:00:00';
wpel_check( is_wp_error( WPEL_Attendees::sign_up( 1, 1, $person ) ), 'sign up refused before sign-ups open' );
$db->t['events'][1]->signup_open  = null;
$db->t['events'][1]->signup_close = '2026-12-03 09:59:59';
wpel_check( is_wp_error( WPEL_Attendees::sign_up( 1, 1, $person ) ), 'sign up refused after sign-ups close' );
$db->t['events'][1]->signup_close = null;
$db->t['events'][1]->event_start  = '2026-12-03 10:00:00';
wpel_check( is_wp_error( WPEL_Attendees::sign_up( 1, 1, $person ) ), 'sign up refused once the event has started' );
$db->t['events'][1]->event_start = '2026-12-20 17:00:00';
wpel_check( 1 === count( $db->t['attendees'] ), 'window refusals wrote nothing' );

// The insert itself re-checks the live row: switch off or lower the limit after the PHP check.
$db       = wpel_world();
$real_get = $db->t['events'][1];
$GLOBALS['wpel_t']['filters'] = array();
$db->t['events'][1]->rsvp_max = 4;
$copy                         = clone $db->t['events'][1];
// Simulate the race: the INSERT sees a lowered limit even though sign_up() read 4.
$db->t['events'][1]->rsvp_max = 2;
$fake                         = new class( $db, $copy ) {
	private $db;
	private $copy;
	public function __construct( $db, $copy ) {
		$this->db   = $db;
		$this->copy = $copy;
	}
	public function __call( $m, $args ) {
		return $this->db->$m( ...$args );
	}
	public function __get( $k ) {
		return $this->db->$k;
	}
	public function get_row( $q ) {
		// The first campaign read (in sign_up) still sees the old limit.
		if ( false !== strpos( $q[0], 'FROM wp_wpel_events WHERE id' ) && $this->copy ) {
			$c          = $this->copy;
			$this->copy = null;
			return clone $c;
		}
		return $this->db->get_row( $q );
	}
};
$GLOBALS['wpdb'] = $fake;
$r               = WPEL_Attendees::sign_up( 1, 3, $person );
$GLOBALS['wpdb'] = $db;
wpel_check( is_wp_error( $r ) && 0 === count( $db->t['attendees'] ), 'insert is conditional on the live party limit (race)' );

/* ------------------------------------------ Form validation of the party. */
foreach ( array( '1e3', '-1', '2.0', '0x2', '5', '1001', '', ' ', array( 1 ), null, '１' ) as $bad ) {
	$c = WPEL_Qty::check_reserve( $bad, 4, 4 );
	wpel_check( 0 === $c['qty'] && WPEL_Qty::OK !== $c['error'], 'party field refused: ' . var_export( $bad, true ) );
}
$c = WPEL_Qty::check_reserve( '4', 4, 4 );
wpel_check( 4 === $c['qty'] && WPEL_Qty::OK === $c['error'], 'party field: the limit itself is accepted' );

/* --------------------------------------------------------------- Cancel. */
$db = wpel_world( 1 );
wpel_as( 0, array() );
WPEL_Attendees::sign_up( 1, 2, $person );
wpel_as( 9, $author ); // Restricted author who does not own campaign 1.
$r = WPEL_Attendees::cancel( 1 );
wpel_check( is_wp_error( $r ) && 'active' === $db->t['attendees'][1]->status, 'restricted author cannot cancel another owner\'s sign-up' );
wpel_as( 5, $author );
foreach ( array( '1abc', '-1', '1.0', array( 1 ), null, 0 ) as $bad ) {
	wpel_check( is_wp_error( WPEL_Attendees::cancel( $bad ) ), 'cancel refuses tampered id ' . var_export( $bad, true ) );
}
wpel_check( true === WPEL_Attendees::cancel( 1 ) && 'cancelled' === $db->t['attendees'][1]->status && 5 === $db->t['attendees'][1]->cancelled_by, 'owner cancels the sign-up' );
wpel_check( is_wp_error( WPEL_Attendees::cancel( 1 ) ), 'second cancel refused' );
wpel_check( 0 === WPEL_Attendees::headcount( 1 ) && 1 === WPEL_Attendees::count_for( 1 ), 'cancelled sign-ups leave the headcount but stay on record' );

/* --------------------------------------------- Campaign save (settings). */
function wpel_raw( array $over = array() ) {
	return array_merge(
		array(
			'title'       => 'Supper',
			'event_start' => '2026-12-20T17:00',
			'status'      => 'open',
		),
		$over
	);
}
$db = wpel_world();
wpel_as( 5, $author );
$id = WPEL_Data::save_event( 0, wpel_raw( array( 'rsvp_enabled' => '1', 'rsvp_max' => '6' ) ) );
wpel_check( is_int( $id ) && 1 === $db->t['events'][ $id ]->rsvp_enabled && 6 === $db->t['events'][ $id ]->rsvp_max, 'save: switch on with a party limit' );
$id2 = WPEL_Data::save_event( 0, wpel_raw() );
wpel_check( 0 === $db->t['events'][ $id2 ]->rsvp_enabled && 10 === $db->t['events'][ $id2 ]->rsvp_max, 'save: off by default, limit 10 when blank' );
foreach ( array( 'on', 'true', '01', ' 1', 1, array( '1' ) ) as $bad ) {
	$x = WPEL_Data::save_event( 0, wpel_raw( array( 'rsvp_enabled' => $bad ) ) );
	wpel_check( is_int( $x ) && 0 === $db->t['events'][ $x ]->rsvp_enabled, 'save: switch is off unless exactly "1": ' . var_export( $bad, true ) );
}
foreach ( array( '0', '1001', '-4', '3.5', 'x', array( '4' ) ) as $bad ) {
	$x = WPEL_Data::save_event( $id, wpel_raw( array( 'rsvp_enabled' => '1', 'rsvp_max' => $bad ) ) );
	wpel_check( is_wp_error( $x ) && 'wpel_rsvp_max' === $x->get_error_code() && 6 === $db->t['events'][ $id ]->rsvp_max, 'save: bad party limit refused, nothing changed: ' . var_export( $bad, true ) );
}

/* ------------------------------------- Delete, permanent delete, duplicate. */
$db = wpel_world();
wpel_as( 1, $admin );
WPEL_Attendees::sign_up( 1, 2, $person );
$r = WPEL_Data::delete_event( 1 );
wpel_check( is_wp_error( $r ) && 'wpel_in_use' === $r->get_error_code() && isset( $db->t['events'][1] ), 'delete refused once someone signed up to attend' );

$new = WPEL_Data::duplicate_event( 1 );
wpel_check( is_int( $new ) && 1 === $db->t['events'][ $new ]->rsvp_enabled && 4 === $db->t['events'][ $new ]->rsvp_max, 'duplicate copies the Sign up to Attend settings' );
wpel_check( 0 === WPEL_Attendees::count_for( $new ) && 1 === WPEL_Attendees::count_for( 1 ), 'duplicate copies no attendees' );

$db->t['events'][1]->status = 'archived';
$r = WPEL_Data::purge_event( 1, true, 'DELETE' );
wpel_check( is_array( $r ) && 1 === $r['attendees'] && ! isset( $db->t['attendees'][1] ) && ! isset( $db->t['events'][1] ), 'permanent delete removes the attendees too' );

/* ------------------------------------------- Report sort order (1.10.0). */
$db = wpel_world();
wpel_as( 5, $admin );
foreach ( array( 'mia Lopez', 'Adam Roe', 'Zed Poe', 'adam roe' ) as $n ) {
	wpel_check( is_array( WPEL_Attendees::sign_up( 1, 1, array_merge( $person, array( 'name' => $n ) ) ) ), 'sort fixture saved: ' . $n );
}
/** Ids of the report in the order given by a raw request, and the SQL sent for it. */
$sorted = function ( array $src ) use ( $db ) {
	$ids = array_map( 'intval', array_column( WPEL_Attendees::report( WPEL_Attendees::filters_from( $src ) ), 'id' ) );
	return array( $ids, preg_replace( '/^.* ORDER BY /s', '', end( $db->log ) ) );
};
$newest = 'a.created_at DESC, a.id DESC LIMIT %d';
wpel_check( array( array( 2, 4, 1, 3 ), 'a.name ASC, a.id ASC LIMIT %d' ) === $sorted( array( 'sort' => 'name_asc' ) ), 'sort: name A to Z, ignoring case, ties by id' );
wpel_check( array( array( 3, 1, 4, 2 ), 'a.name DESC, a.id DESC LIMIT %d' ) === $sorted( array( 'sort' => 'name_desc' ) ), 'sort: name Z to A is the exact reverse' );
wpel_check( $newest === $sorted( array() )[1], 'sort: newest first by default' );
foreach ( array( 'name', 'email_asc', 'name_asc, SLEEP(5)', "name_asc'--", 'a.name ASC', '1', '0', 0, null, array( 'name_asc' ), array( 'x' => 'name_desc' ) ) as $bad ) {
	wpel_check( '' === WPEL_Attendees::filters_from( array( 'sort' => $bad ) )['sort'] && $newest === $sorted( array( 'sort' => $bad ) )[1], 'sort: refused, newest first: ' . var_export( $bad, true ) );
	WPEL_Attendees::report( array( 'sort' => $bad ) ); // Straight to the report, past filters_from().
	wpel_check( false !== strpos( end( $db->log ), 'ORDER BY ' . $newest ), 'sort: report() checks it again: ' . var_export( $bad, true ) );
}
$f = WPEL_Attendees::filters_from( array( 'event_id' => '1', 'status' => 'active', 's' => '0', 'sort' => 'name_desc' ) );
wpel_check( array( 'event_id' => '1', 'status' => 'active', 's' => '0', 'sort' => 'name_desc' ) === WPEL_Attendees::query_args( $f ), 'query_args: filters and sort survive a round trip, a search for 0 included' );
wpel_check( array() === WPEL_Attendees::query_args( WPEL_Attendees::filters_from( array( 'sort' => 'evil' ) ) ), 'query_args: unset and refused values are left out' );

wpel_done();
