<?php
/**
 * Reserving end to end against the in-memory database: the counts can never go
 * over what is needed or below zero, whatever the request says, including two
 * people racing for the last item and tampered form submissions (negative
 * quantities, more than is left, missing nonce, bots), and the "I'm also
 * attending" box that saves an attendance in the same transaction (1.3.2).
 *
 * Run from the plugin folder:  php tools/tests/reserve-test.php
 *
 * @package WPEventList
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

require __DIR__ . '/bootstrap.php';

/* --------------------------------------------- Stand-ins for the handler. */
class WPEL_Test_Redirect extends Exception {}
function wp_verify_nonce( $nonce, $action ) {
	return 'good-nonce:' . $action === $nonce ? 1 : false;
}
function wp_generate_password( $len ) {
	return str_repeat( 'A', $len );
}
function wp_safe_redirect( $url ) {
	throw new WPEL_Test_Redirect( $url );
}
function add_query_arg( $k, $v, $url ) {
	return $url . '?' . $k . '=' . $v;
}
function get_queried_object_id() {
	return 7;
}
function get_permalink( $id ) {
	return 'https://example.test/needs/';
}
function home_url( $p = '/' ) {
	return 'https://example.test' . $p;
}
function nocache_headers() {}
function wp_create_nonce( $a ) {
	return 'good-nonce:' . $a;
}
require WPEL_DIR . 'public/class-wpel-public.php';

$person = array(
	'name'  => 'Pat Doe',
	'email' => 'pat@example.com',
	'phone' => '555-123-4567',
);
$db     = function () {
	return $GLOBALS['wpdb'];
};

/* ======================================================= Direct reserve(). */
wpel_reset();
$ev   = $db()->add_event();
$item = $db()->add_item( $ev, 5 );

$r = WPEL_Reservations::reserve( $item, 3, $person );
wpel_check( is_array( $r ) && 3 === $db()->reserved( $item ), 'reserve 3 of 5' );
wpel_check( is_array( $r ) && 1 === preg_match( '/\A[A-HJ-NP-Z2-9]{10}\z/', $r['confirmation'] ), 'confirmation code is 10 unambiguous characters' );

$r = WPEL_Reservations::reserve( $item, 3, $person );
wpel_check( is_wp_error( $r ) && 3 === $db()->reserved( $item ), 'reserving 3 when only 2 are left is refused, count unchanged' );
wpel_check( 1 === $db()->reservation_count(), 'refused reservation stored no row' );

$r = WPEL_Reservations::reserve( $item, 2, $person );
wpel_check( is_array( $r ) && 5 === $db()->reserved( $item ), 'reserve the last 2: item full' );

$r = WPEL_Reservations::reserve( $item, 1, $person );
wpel_check( is_wp_error( $r ) && 'wpel_taken' === $r->get_error_code() && 5 === $db()->reserved( $item ), 'a full item refuses even 1' );

foreach ( array( -1, -5, -1000000, 0, PHP_INT_MIN ) as $bad ) {
	wpel_reset();
	$ev   = $db()->add_event();
	$item = $db()->add_item( $ev, 5, 2 );
	$r    = WPEL_Reservations::reserve( $item, $bad, $person );
	wpel_check( is_wp_error( $r ) && 2 === $db()->reserved( $item ) && 0 === $db()->reservation_count(), "reserve() itself refuses quantity $bad (cannot lower the count)" );
}

wpel_reset();
$ev   = $db()->add_event();
$item = $db()->add_item( $ev, 1000000 );
$r    = WPEL_Reservations::reserve( $item, 1000001, $person );
wpel_check( is_wp_error( $r ) && 0 === $db()->reserved( $item ), 'reserve() refuses more than 1,000,000' );
$r = WPEL_Reservations::reserve( $item, PHP_INT_MAX, $person );
wpel_check( is_wp_error( $r ) && 0 === $db()->reserved( $item ), 'reserve() refuses PHP_INT_MAX (no overflow)' );

wpel_reset( array( 'max_per_reservation' => 4 ) );
$ev   = $db()->add_event();
$item = $db()->add_item( $ev, 100 );
$r    = WPEL_Reservations::reserve( $item, 5, $person );
wpel_check( is_wp_error( $r ) && 0 === $db()->reserved( $item ), 'reserve() enforces the site maximum per reservation' );
$ev2   = $db()->add_event( array( 'max_per_reservation' => 50 ) );
$item2 = $db()->add_item( $ev2, 100 );
$r     = WPEL_Reservations::reserve( $item2, 50, $person );
wpel_check( is_array( $r ) && 50 === $db()->reserved( $item2 ), 'an event maximum overrides the site maximum' );

wpel_reset();
$ev   = $db()->add_event( array( 'status' => 'closed' ) );
$item = $db()->add_item( $ev, 5 );
wpel_check( is_wp_error( WPEL_Reservations::reserve( $item, 1, $person ) ) && 0 === $db()->reserved( $item ), 'closed event refuses reservations' );
$ev   = $db()->add_event( array( 'signup_close' => '2026-12-01 00:00:00' ) );
$item = $db()->add_item( $ev, 5 );
wpel_check( is_wp_error( WPEL_Reservations::reserve( $item, 1, $person ) ) && 0 === $db()->reserved( $item ), 'sign-up deadline passed refuses reservations' );
wpel_check( is_wp_error( WPEL_Reservations::reserve( 999, 1, $person ) ), 'unknown item refused' );

/* ------------------------------------- Failed insert rolls the count back. */
wpel_reset();
$ev                   = $db()->add_event();
$item                 = $db()->add_item( $ev, 5 );
$db()->fail_insert[] = 'reservations';
$r                    = WPEL_Reservations::reserve( $item, 2, $person );
wpel_check( is_wp_error( $r ) && 0 === $db()->reserved( $item ), 'failed insert rolls the reserved count back' );

/* -------------------------------------------------- Race for the last one. */
// Two visitors load the form when 1 is left; both pass the form check against
// that stale count; both submit. The database must let exactly one through.
wpel_reset();
$ev   = $db()->add_event();
$item = $db()->add_item( $ev, 3, 2 );
$a    = WPEL_Qty::check_reserve( '1', WPEL_Data::remaining( WPEL_Data::item( $item ) ), 10 );
$b    = WPEL_Qty::check_reserve( '1', WPEL_Data::remaining( WPEL_Data::item( $item ) ), 10 );
wpel_check( WPEL_Qty::OK === $a['error'] && WPEL_Qty::OK === $b['error'], 'race: both stale form checks pass' );
$ra = WPEL_Reservations::reserve( $item, $a['qty'], $person );
$rb = WPEL_Reservations::reserve( $item, $b['qty'], $person );
wpel_check( is_array( $ra ) && is_wp_error( $rb ), 'race: only the first reservation succeeds' );
wpel_check( 3 === $db()->reserved( $item ) && 1 === $db()->reservation_count(), 'race: never over-reserved' );

// Many small reservations against a shared count never pass the total.
wpel_reset();
$ev   = $db()->add_event();
$item = $db()->add_item( $ev, 100 );
$ok   = 0;
for ( $n = 0; $n < 60; $n++ ) {
	$ok += is_array( WPEL_Reservations::reserve( $item, 3, $person ) ) ? 1 : 0;
}
wpel_check( 33 === $ok && 99 === $db()->reserved( $item ), 'flood of 60 x 3 against 100: 33 accepted, 99 reserved, never over' );

/* ------------------------------------------------------------- Cancel. */
wpel_reset();
$ev   = $db()->add_event();
$item = $db()->add_item( $ev, 5 );
$r    = WPEL_Reservations::reserve( $item, 4, $person );
wpel_check( is_wp_error( WPEL_Reservations::cancel( $r['id'] ) ) && 4 === $db()->reserved( $item ), 'cancel refused without wpel_reports (data layer re-checks the capability)' );
wpel_as_caps( array( 'wpel_manage', 'wpel_reports' ) );
wpel_check( true === WPEL_Reservations::cancel( $r['id'] ) && 0 === $db()->reserved( $item ), 'cancel gives the quantity back' );
wpel_check( is_wp_error( WPEL_Reservations::cancel( $r['id'] ) ) && 0 === $db()->reserved( $item ), 'second cancel is refused; count cannot go negative' );

/* ------------------------------------- Admin: quantity needed vs reserved. */
wpel_reset();
wpel_as_caps( array() );
wpel_check( is_wp_error( WPEL_Data::save_item( 0, array( 'event_id' => '1', 'name' => 'X', 'qty_needed' => '1', 'image_url' => '' ) ) ), 'save_item refused without wpel_manage (data layer re-checks the capability)' );
wpel_as_caps( array( 'wpel_manage' ) );
$ev   = $db()->add_event();
$item = $db()->add_item( $ev, 10, 6 );
$res  = WPEL_Data::save_item( $item, array( 'event_id' => (string) $ev, 'name' => 'Rolls', 'qty_needed' => '5', 'image_url' => '' ) );
wpel_check( is_wp_error( $res ) && 10 === (int) $db()->t['items'][ $item ]->qty_needed, 'admin cannot set needed below what is reserved' );
$res = WPEL_Data::save_item( $item, array( 'event_id' => (string) $ev, 'name' => 'Rolls', 'qty_needed' => '1000001', 'image_url' => '' ) );
wpel_check( is_wp_error( $res ), 'admin cannot set needed above 1,000,000' );
$res = WPEL_Data::save_item( $item, array( 'event_id' => (string) $ev, 'name' => 'Rolls', 'qty_needed' => '-3', 'image_url' => '' ) );
wpel_check( is_wp_error( $res ), 'admin cannot set a negative quantity needed' );
$res = WPEL_Data::save_item( $item, array( 'event_id' => (string) $ev, 'name' => 'Rolls', 'qty_needed' => '6', 'image_url' => '' ) );
wpel_check( $item === $res && 6 === (int) $db()->t['items'][ $item ]->qty_needed, 'admin can set needed equal to what is reserved' );

/* ------------------------------------- Campaign save: URLs and dates. */
// A campaign is stored as an event row: name, date and time, place, image,
// Event Details link, optional sign-ups open / close.
$camp = function ( array $over = array() ) {
	return array_merge(
		array(
			'title'       => 'Angel Tree',
			'event_start' => '2026-12-20T17:00',
			'location'    => 'Fellowship Hall',
			'image_url'   => '',
			'info_url'    => '',
			'signup_open' => '',
			'signup_close' => '',
			'status'      => 'open',
		),
		$over
	);
};
wpel_reset();
$c = WPEL_Data::save_event( 0, $camp( array( 'image_url' => 'https://example.org/brochure.jpg', 'info_url' => 'https://example.org/angel-tree.pdf' ) ) );
$row = is_int( $c ) ? $db()->t['events'][ $c ] : null;
wpel_check( 1 === $c && 'https://example.org/brochure.jpg' === $row->image_url && 'https://example.org/angel-tree.pdf' === $row->info_url, 'campaign saves an https image and Event Details link' );
wpel_check( $row && 'Fellowship Hall' === $row->location && '2026-12-20 17:00:00' === $row->event_start, 'campaign saves its place and event date and time' );
wpel_check( $row && null === $row->signup_open && null === $row->signup_close, 'blank sign-up open / close are stored as NULL (no limit)' );
foreach ( array( 'javascript:alert(1)', 'http://example.org/b.pdf', 'https://example.org/b.pdf" onclick="x', 'data:text/html,<script>x</script>', 'https://u:p@example.org/b.pdf' ) as $bad ) {
	$r = WPEL_Data::save_event( 0, $camp( array( 'info_url' => $bad ) ) );
	wpel_check( is_wp_error( $r ) && 1 === count( $db()->t['events'] ), 'campaign refuses Event Details URL: ' . $bad );
	$r = WPEL_Data::save_event( 0, $camp( array( 'image_url' => $bad ) ) );
	wpel_check( is_wp_error( $r ) && 1 === count( $db()->t['events'] ), 'campaign refuses image URL: ' . $bad );
}
$r = WPEL_Data::save_event( 0, $camp( array( 'info_url' => array( 'https://example.org/a.pdf' ) ) ) );
wpel_check( is_wp_error( $r ), 'campaign refuses an Event Details URL sent as an array' );

$r = WPEL_Data::save_event( 0, $camp( array( 'signup_open' => '2026-12-05T09:00', 'signup_close' => '2026-12-15T21:00' ) ) );
wpel_check( 2 === $r && '2026-12-05 09:00:00' === $db()->t['events'][2]->signup_open && '2026-12-15 21:00:00' === $db()->t['events'][2]->signup_close, 'campaign saves sign-ups open and close' );
$r = WPEL_Data::save_event( 0, $camp( array( 'signup_open' => '2026-12-15T21:00', 'signup_close' => '2026-12-05T09:00' ) ) );
wpel_check( is_wp_error( $r ) && 2 === count( $db()->t['events'] ), 'campaign refuses sign-ups that open after they close' );
$r = WPEL_Data::save_event( 0, $camp( array( 'signup_open' => '2026-12-05T09:00', 'signup_close' => '2026-12-05T09:00' ) ) );
wpel_check( is_wp_error( $r ), 'campaign refuses sign-ups that open and close at the same moment' );
foreach ( array( '2026-02-30T10:00', '2026-12-05T25:00', 'tomorrow', '2026-12-05', '2026-12-05T09:00:00Z', '2026-12-05T09:00<script>', '1999-12-31T23:59', "2026-12-05T09:00\n" ) as $bad ) {
	$r1 = WPEL_Data::save_event( 0, $camp( array( 'signup_open' => $bad ) ) );
	$r2 = WPEL_Data::save_event( 0, $camp( array( 'signup_close' => $bad ) ) );
	wpel_check( is_wp_error( $r1 ) && is_wp_error( $r2 ) && 2 === count( $db()->t['events'] ), 'campaign refuses sign-up date ' . addcslashes( $bad, "\0..\37" ) );
}
$r = WPEL_Data::save_event( 0, $camp( array( 'signup_open' => array( '2026-12-05T09:00' ) ) ) );
wpel_check( is_wp_error( $r ), 'campaign refuses a sign-up date sent as an array' );

// Sign-up times against the event date and time (2026-12-20 17:00).
$codes = function ( $r ) {
	return is_wp_error( $r ) ? $r->get_error_codes() : array();
};
$r = WPEL_Data::save_event( 0, $camp( array( 'signup_close' => '2026-12-20T17:01' ) ) );
wpel_check( in_array( 'wpel_close_after', $codes( $r ), true ) && 2 === count( $db()->t['events'] ), 'refuses sign-ups closing one minute after the event' );
$r = WPEL_Data::save_event( 0, $camp( array( 'signup_close' => '2027-01-15T09:00' ) ) );
wpel_check( in_array( 'wpel_close_after', $codes( $r ), true ) && 2 === count( $db()->t['events'] ), 'refuses sign-ups closing weeks after the event' );
$r = WPEL_Data::save_event( 0, $camp( array( 'signup_open' => '2026-12-20T17:00' ) ) );
wpel_check( in_array( 'wpel_open_after', $codes( $r ), true ) && 2 === count( $db()->t['events'] ), 'refuses sign-ups opening at the event time' );
$r = WPEL_Data::save_event( 0, $camp( array( 'signup_open' => '2026-12-21T09:00' ) ) );
wpel_check( in_array( 'wpel_open_after', $codes( $r ), true ) && 2 === count( $db()->t['events'] ), 'refuses sign-ups opening after the event' );
$r = WPEL_Data::save_event( 0, $camp( array( 'signup_open' => '2026-12-21T09:00', 'signup_close' => '2026-12-22T09:00' ) ) );
wpel_check( 2 === count( array_intersect( array( 'wpel_open_after', 'wpel_close_after' ), $codes( $r ) ) ), 'reports both open and close after the event' );
$before = count( $db()->t['events'] );
$r = WPEL_Data::save_event( 0, $camp( array( 'signup_open' => '2026-12-20T16:59', 'signup_close' => '2026-12-20T17:00' ) ) );
wpel_check( is_int( $r ) && count( $db()->t['events'] ) === $before + 1 && '2026-12-20 17:00:00' === $db()->t['events'][ $r ]->signup_close, 'accepts sign-ups closing exactly at the event time, opening one minute before' );
unset( $db()->t['events'][ $r ] );
// An existing campaign with a bad close time is not changed.
$ok  = WPEL_Data::save_event( 0, $camp( array( 'signup_close' => '2026-12-15T21:00' ) ) );
$r   = WPEL_Data::save_event( $ok, $camp( array( 'signup_close' => '2026-12-25T21:00' ) ) );
wpel_check( is_wp_error( $r ) && '2026-12-15 21:00:00' === $db()->t['events'][ $ok ]->signup_close, 'editing a campaign to close after its event is refused; the saved time stays' );
$r   = WPEL_Data::save_event( $ok, $camp( array( 'event_start' => '2026-12-10T17:00', 'signup_close' => '2026-12-15T21:00' ) ) );
wpel_check( is_wp_error( $r ) && '2026-12-20 17:00:00' === $db()->t['events'][ $ok ]->event_start, 'moving the event before its sign-ups close is refused too' );
unset( $db()->t['events'][ $ok ] );
$r = WPEL_Data::save_event( 0, $camp( array( 'location' => str_repeat( 'x', 151 ) ) ) );
wpel_check( 3 === $r && 150 === strlen( $db()->t['events'][3]->location ), 'admin place is capped at 150 characters' );
$r = WPEL_Data::save_event( 0, $camp( array( 'location' => 'Hall <script>alert(1)</script>' ) ) );
wpel_check( is_int( $r ) && false === strpos( $db()->t['events'][ $r ]->location, '<' ), 'admin place has markup stripped' );

/* ------------------------------------ Sign-up window (site time zone). */
// The test clock is 2026-12-03 10:00:00 (current_time('mysql') = site time).
$now = $GLOBALS['wpel_t']['now'];
$w   = function ( $open, $close, $status = 'open' ) {
	return WPEL_Data::window( (object) array( 'status' => $status, 'signup_open' => $open, 'signup_close' => $close, 'event_start' => '2026-12-20 17:00:00' ) );
};
wpel_check( 'open' === $w( null, null ), 'window: no limits is open' );
$ev_at = function ( $start, $close = null ) {
	return WPEL_Data::window( (object) array( 'status' => 'open', 'signup_open' => null, 'signup_close' => $close, 'event_start' => $start ) );
};
wpel_check( 'open' === $ev_at( '2026-12-03 10:00:01' ), 'window: with no close time, one second before the event starts is open' );
wpel_check( 'closed' === $ev_at( '2026-12-03 10:00:00' ), 'window: with no close time, sign-ups close when the event starts' );
wpel_check( 'open' === $ev_at( '2026-12-01 10:00:00', '2026-12-05 00:00:00' ), 'window: a close time after the event date wins (event passed, sign-ups still open)' );
wpel_check( 'not_yet' === $w( '2026-12-03 10:00:01', null ), 'window: one second before opening is not yet open' );
wpel_check( 'open' === $w( '2026-12-03 10:00:00', null ), 'window: the exact opening second is open' );
wpel_check( 'open' === $w( null, '2026-12-03 10:00:01' ), 'window: one second before closing is open' );
wpel_check( 'closed' === $w( null, '2026-12-03 10:00:00' ), 'window: the exact closing second is closed' );
wpel_check( 'closed' === $w( null, '2026-12-03 09:59:59' ), 'window: one second after closing is closed' );
wpel_check( 'closed' === $w( null, null, 'closed' ), 'window: status Closed is closed whatever the times' );
wpel_check( 'closed' === $w( '2026-12-04 00:00:00', '2026-12-01 00:00:00' ), 'window: a corrupt row (closes before it opens) is closed, not open' );
wpel_check( 0 === strpos( WPEL_Data::closed_reason( (object) array( 'status' => 'open', 'signup_open' => '2026-12-05 09:00:00', 'signup_close' => null, 'event_start' => '2026-12-20 17:00:00' ) ), 'Sign-ups open ' ), 'not-yet message says when sign-ups open' );

wpel_reset();
$soon   = $db()->add_event( array( 'signup_open' => '2026-12-03 10:00:01' ) );
$soon_i = $db()->add_item( $soon, 5 );
$r      = WPEL_Reservations::reserve( $soon_i, 1, $person );
wpel_check( is_wp_error( $r ) && 'wpel_closed' === $r->get_error_code() && 0 === $db()->reserved( $soon_i ) && 0 === $db()->reservation_count(), 'reserve one second before sign-ups open is refused and stores nothing' );
$db()->t['events'][ $soon ]->signup_open = $now;
$r = WPEL_Reservations::reserve( $soon_i, 1, $person );
wpel_check( is_array( $r ) && 1 === $db()->reserved( $soon_i ), 'reserve at the exact opening second is accepted' );

$late   = $db()->add_event( array( 'signup_close' => $now ) );
$late_i = $db()->add_item( $late, 5 );
$r      = WPEL_Reservations::reserve( $late_i, 1, $person );
wpel_check( is_wp_error( $r ) && 0 === $db()->reserved( $late_i ), 'reserve at the exact closing second is refused' );
$db()->t['events'][ $late ]->signup_close = '2026-12-03 09:59:59';
$r = WPEL_Reservations::reserve( $late_i, 1, $person );
wpel_check( is_wp_error( $r ) && 0 === $db()->reserved( $late_i ), 'reserve one second after closing is refused' );
$db()->t['events'][ $late ]->signup_close = '2026-12-03 10:00:01';
$r = WPEL_Reservations::reserve( $late_i, 1, $person );
wpel_check( is_array( $r ) && 1 === $db()->reserved( $late_i ), 'reserve one second before closing is accepted' );

// The database guard on its own: even if the PHP check were bypassed, the
// conditional UPDATE does not touch an item outside the window.
$e3 = $db()->add_event( array( 'signup_open' => '2026-12-04 00:00:00' ) );
$i3 = $db()->add_item( $e3, 5 );
$rows = $GLOBALS['wpdb']->query( $GLOBALS['wpdb']->prepare( 'UPDATE wp_wpel_items i INNER JOIN wp_wpel_events e ON e.id = i.event_id SET i.qty_reserved = i.qty_reserved + %d, i.updated_at = %s WHERE ...', 1, $now, $i3, $now, $now, 1 ) );
wpel_check( 0 === $rows && 0 === $db()->reserved( $i3 ), 'atomic update refuses an item whose sign-ups have not opened' );
$db()->t['events'][ $e3 ]->signup_open  = null;
$db()->t['events'][ $e3 ]->signup_close = '2026-12-03 09:00:00';
$rows = $GLOBALS['wpdb']->query( $GLOBALS['wpdb']->prepare( 'UPDATE wp_wpel_items i INNER JOIN wp_wpel_events e ON e.id = i.event_id SET i.qty_reserved = i.qty_reserved + %d, i.updated_at = %s WHERE ...', 1, $now, $i3, $now, $now, 1 ) );
wpel_check( 0 === $rows && 0 === $db()->reserved( $i3 ), 'atomic update refuses an item whose sign-ups have closed' );

/* =================================================== The public handler. */

/**
 * Submit the reservation form the way a browser (or an attacker) would.
 *
 * @return array [ 'redirect' => url|null, 'errors' => string[] ]
 */
function wpel_submit( $item, array $fields ) {
	$_SERVER['REQUEST_METHOD'] = 'POST';
	$_SERVER['REMOTE_ADDR']    = '203.0.113.9';
	$_POST                     = array_merge(
		array(
			'wpel_action'  => 'reserve',
			'wpel_item'    => (string) $item,
			'_wpel_nonce'  => 'good-nonce:wpel_reserve_' . $item,
			'wpel_ts'      => WPEL_Input::time_token( time() - 10, $item ),
			'wpel_website' => '',
			'wpel_qty'     => '1',
			'wpel_name'    => 'Pat Doe',
			'wpel_email'   => 'pat@example.com',
			'wpel_phone'   => '(555) 123-4567',
			'wpel_consent' => '1',
		),
		$fields
	);
	foreach ( $fields as $k => $v ) {
		if ( null === $v ) {
			unset( $_POST[ $k ] );
		}
	}
	$prop = new ReflectionProperty( 'WPEL_Public', 'state' );
	$prop->setAccessible( true );
	$prop->setValue( null, null );
	$out = array(
		'redirect' => null,
		'errors'   => array(),
	);
	try {
		WPEL_Public::handle();
	} catch ( WPEL_Test_Redirect $e ) {
		$out['redirect'] = $e->getMessage();
	}
	$state = $prop->getValue();
	if ( $state ) {
		$out['errors'] = $state[1];
	}
	return $out;
}

wpel_reset();
$ev   = $db()->add_event();
$item = $db()->add_item( $ev, 5, 2 ); // 3 left.

$o = wpel_submit( $item, array( 'wpel_qty' => '2' ) );
wpel_check( null !== $o['redirect'] && 4 === $db()->reserved( $item ), 'form: valid submission reserves and redirects to the confirmation' );
wpel_check( false === strpos( (string) $o['redirect'], 'pat' ) && false === strpos( (string) $o['redirect'], '555' ), 'form: confirmation URL carries no personal data' );

wpel_reset();
$ev   = $db()->add_event();
$item = $db()->add_item( $ev, 5, 2 ); // 3 left.

$tampered = array(
	'-1'          => 'negative quantity',
	'-5'          => 'negative quantity',
	'-3'          => 'negative equal to what is reserved',
	'0'           => 'zero',
	'4'           => 'more than is left (3)',
	'1000000'     => 'the hard maximum when 3 are left',
	'1000001'     => 'over the hard maximum',
	'99999999999' => 'overflow-sized number',
	'1e1'         => 'exponent',
	'0x3'         => 'hex',
	'2.9'         => 'decimal',
	'2 OR 1=1'    => 'SQL appended',
	'<b>2</b>'    => 'markup',
);
foreach ( $tampered as $qty => $why ) {
	$o = wpel_submit( $item, array( 'wpel_qty' => (string) $qty ) );
	wpel_check( null === $o['redirect'] && $o['errors'] && 2 === $db()->reserved( $item ) && 0 === $db()->reservation_count(), "form: refuses $why ('$qty'); nothing stored" );
}
$o = wpel_submit( $item, array( 'wpel_qty' => array( '2' ) ) );
wpel_check( null === $o['redirect'] && 2 === $db()->reserved( $item ), 'form: refuses quantity sent as an array' );
$o = wpel_submit( $item, array( 'wpel_qty' => null ) );
wpel_check( null === $o['redirect'] && 2 === $db()->reserved( $item ), 'form: refuses a missing quantity' );

$o = wpel_submit( $item, array( '_wpel_nonce' => 'forged' ) );
wpel_check( null === $o['redirect'] && 2 === $db()->reserved( $item ), 'form: forged nonce refused' );
$o = wpel_submit( $item, array( '_wpel_nonce' => 'good-nonce:wpel_reserve_999' ) );
wpel_check( null === $o['redirect'] && 2 === $db()->reserved( $item ), 'form: nonce for another item refused' );
$o = wpel_submit( $item, array( 'wpel_website' => 'http://spam.example' ) );
wpel_check( null === $o['redirect'] && 2 === $db()->reserved( $item ), 'form: filled honeypot refused' );
$o = wpel_submit( $item, array( 'wpel_website' => null ) );
wpel_check( null === $o['redirect'] && 2 === $db()->reserved( $item ), 'form: missing honeypot field refused' );
$o = wpel_submit( $item, array( 'wpel_ts' => WPEL_Input::time_token( time(), $item ) ) );
wpel_check( null === $o['redirect'] && 2 === $db()->reserved( $item ), 'form: submitted faster than a person could refused' );
$o = wpel_submit( $item, array( 'wpel_ts' => ( time() - 60 ) . '.00000000000000000000' ) );
wpel_check( null === $o['redirect'] && 2 === $db()->reserved( $item ), 'form: forged time stamp refused' );
$o = wpel_submit( $item, array( 'wpel_consent' => null ) );
wpel_check( null === $o['redirect'] && 2 === $db()->reserved( $item ), 'form: consent box not ticked refused' );
$o = wpel_submit( $item, array( 'wpel_name' => '<script>alert(1)</script>' ) );
wpel_check( null === $o['redirect'] && 2 === $db()->reserved( $item ), 'form: script in name refused' );
$o = wpel_submit( $item, array( 'wpel_name' => str_repeat( 'A', 101 ) ) );
wpel_check( null === $o['redirect'] && 2 === $db()->reserved( $item ), 'form: 101-character name refused' );
$o = wpel_submit( $item, array( 'wpel_email' => 'not-an-email' ) );
wpel_check( null === $o['redirect'] && 2 === $db()->reserved( $item ), 'form: bad email refused' );
$o = wpel_submit( $item, array( 'wpel_phone' => '12' ) );
wpel_check( null === $o['redirect'] && 2 === $db()->reserved( $item ), 'form: too-short phone refused' );

$GLOBALS['wpel_t']['filters']['wpel_reserve_verify'] = function () {
	return new WP_Error( 'captcha', 'Please complete the CAPTCHA.' );
};
$o = wpel_submit( $item, array() );
wpel_check( null === $o['redirect'] && in_array( 'Please complete the CAPTCHA.', $o['errors'], true ), 'form: a CAPTCHA plugin can veto through wpel_reserve_verify' );
$GLOBALS['wpel_t']['filters'] = array();

// Optional fields when the admin does not require them.
wpel_reset( array( 'require_email' => 0, 'require_phone' => 0 ) );
$ev   = $db()->add_event();
$item = $db()->add_item( $ev, 5 );
$o    = wpel_submit( $item, array( 'wpel_email' => '', 'wpel_phone' => '' ) );
wpel_check( null !== $o['redirect'] && 1 === $db()->reserved( $item ), 'form: name only is enough when email and phone are optional' );

// Login required.
wpel_reset( array( 'require_login' => 1 ) );
$ev   = $db()->add_event();
$item = $db()->add_item( $ev, 5 );
$o    = wpel_submit( $item, array() );
wpel_check( null === $o['redirect'] && 0 === $db()->reserved( $item ), 'form: guests refused when login is required' );
$GLOBALS['wpel_t']['user'] = 3;
$GLOBALS['wpel_t']['caps'] = array( 'read' );
$o                         = wpel_submit( $item, array() );
wpel_check( null !== $o['redirect'] && 1 === $db()->reserved( $item ), 'form: a logged-in subscriber may reserve when login is required' );
$GLOBALS['wpel_t']['user'] = 0;
$GLOBALS['wpel_t']['caps'] = array();

// Rate limit.
wpel_reset( array( 'rate_limit' => 2 ) );
$ev   = $db()->add_event();
$item = $db()->add_item( $ev, 50 );
wpel_submit( $item, array() );
wpel_submit( $item, array() );
$o = wpel_submit( $item, array() );
wpel_check( null === $o['redirect'] && 2 === $db()->reserved( $item ), 'form: third reservation in an hour refused by the rate limit' );

/* -------------------------- The form, just outside the sign-up window. */
wpel_reset();
$ev   = $db()->add_event( array( 'signup_close' => '2026-12-03 09:59:59' ) );
$item = $db()->add_item( $ev, 5 );
$o    = wpel_submit( $item, array() );
wpel_check( null === $o['redirect'] && $o['errors'] && 0 === $db()->reserved( $item ) && 0 === $db()->reservation_count(), 'form: a submission one second after sign-ups close is refused and nothing is stored' );
wpel_check( $o['errors'] && false !== strpos( implode( ' ', $o['errors'] ), 'closed' ), 'form: the refusal says sign-ups are closed' );

$ev   = $db()->add_event( array( 'signup_open' => '2026-12-03 10:00:01' ) );
$item = $db()->add_item( $ev, 5 );
$o    = wpel_submit( $item, array() );
wpel_check( null === $o['redirect'] && $o['errors'] && 0 === $db()->reserved( $item ) && 0 === $db()->reservation_count(), 'form: a submission one second before sign-ups open is refused and nothing is stored' );
wpel_check( $o['errors'] && false !== strpos( implode( ' ', $o['errors'] ), 'Sign-ups open' ), 'form: the refusal says when sign-ups open' );

$db()->t['events'][ $ev ]->signup_open = '2026-12-03 10:00:00';
$o = wpel_submit( $item, array( 'wpel_qty' => '2' ) );
wpel_check( null !== $o['redirect'] && 2 === $db()->reserved( $item ), 'form: a submission at the opening second is accepted' );

/* ------------------------- No close time: sign-ups end at the event. */
wpel_reset();
$ev   = $db()->add_event( array( 'event_start' => '2026-12-03 09:59:59' ) );
$item = $db()->add_item( $ev, 5 );
$r    = WPEL_Reservations::reserve( $item, 1, $person );
wpel_check( is_wp_error( $r ) && 0 === $db()->reserved( $item ), 'reserve after the event has started (no close time) is refused' );
$db()->t['events'][ $ev ]->event_start = '2026-12-03 10:00:01';
$r = WPEL_Reservations::reserve( $item, 1, $person );
wpel_check( is_array( $r ) && 1 === $db()->reserved( $item ), 'reserve one second before the event (no close time) is accepted' );

/* ============================== "I'm also attending" on the item form (1.3.2). */
/** Proxy database: switches Sign up to Attend off just before the attendee insert, to prove the rollback. */
class WPEL_Test_WPDB_Flip extends WPEL_Test_WPDB {
	public $flip = false;
	public function query( $q ) {
		if ( $this->flip && is_array( $q ) && 0 === strpos( preg_replace( '/\s+/', ' ', $q[0] ), 'INSERT INTO wp_wpel_attendees' ) ) {
			foreach ( $this->t['events'] as $e ) {
				$e->rsvp_enabled = 0;
			}
		}
		return parent::query( $q );
	}
}
$atts = function () {
	return count( $GLOBALS['wpdb']->t['attendees'] );
};

wpel_reset();
$ev   = $db()->add_event( array( 'rsvp_enabled' => 1, 'rsvp_max' => 4 ) );
$item = $db()->add_item( $ev, 5 );
$r    = WPEL_Reservations::reserve( $item, 2, $person, 3 );
wpel_check( is_array( $r ) && 2 === $db()->reserved( $item ) && 1 === $db()->reservation_count() && 1 === $atts(), 'also attending: item and attendance both saved' );
$a = $db()->t['attendees'][1];
wpel_check( 3 === $a->party_size && (int) $ev === $a->event_id && 'Pat Doe' === $a->name && 'pat@example.com' === $a->email, 'also attending: attendee row holds the party and the same person' );
wpel_check( 1 === $r['attendee_id'] && $r['attendee_confirmation'] === $a->confirmation && $r['attendee_confirmation'] !== $r['confirmation'], 'also attending: its own confirmation code is returned' );
$r = WPEL_Reservations::reserve( $item, 1, $person );
wpel_check( is_array( $r ) && 0 === $r['attendee_id'] && '' === $r['attendee_confirmation'] && 1 === $atts(), 'no party: reservation only, as before' );

foreach ( array( 5, -1, -1000, 1001, PHP_INT_MAX, PHP_INT_MIN ) as $bad ) {
	wpel_reset();
	$ev   = $db()->add_event( array( 'rsvp_enabled' => 1, 'rsvp_max' => 4 ) );
	$item = $db()->add_item( $ev, 5 );
	$r    = WPEL_Reservations::reserve( $item, 1, $person, $bad );
	wpel_check( is_wp_error( $r ) && 'wpel_party' === $r->get_error_code() && 0 === $db()->reserved( $item ) && 0 === $db()->reservation_count() && 0 === $atts(), "also attending: party $bad refused, nothing saved" );
}

wpel_reset();
$ev   = $db()->add_event(); // Sign up to Attend off.
$item = $db()->add_item( $ev, 5 );
$r    = WPEL_Reservations::reserve( $item, 1, $person, 2 );
wpel_check( is_wp_error( $r ) && 'wpel_closed' === $r->get_error_code() && 0 === $db()->reserved( $item ) && 0 === $atts(), 'also attending refused when the campaign does not offer it; item not reserved either' );

wpel_reset();
$ev   = $db()->add_event( array( 'rsvp_enabled' => 1 ) );
$item = $db()->add_item( $ev, 2, 2 ); // Full.
$r    = WPEL_Reservations::reserve( $item, 1, $person, 2 );
wpel_check( is_wp_error( $r ) && 'wpel_taken' === $r->get_error_code() && 0 === $atts(), 'item gone: attendance not saved either' );

// Race: Sign up to Attend switched off after the PHP checks, before the attendee insert.
wpel_reset();
$GLOBALS['wpdb'] = new WPEL_Test_WPDB_Flip();
$ev              = $db()->add_event( array( 'rsvp_enabled' => 1 ) );
$item            = $db()->add_item( $ev, 5, 1 );
$db()->flip      = true;
$r               = WPEL_Reservations::reserve( $item, 2, $person, 2 );
wpel_check( is_wp_error( $r ) && 'wpel_closed' === $r->get_error_code(), 'race: attendance refused by the live row' );
wpel_check( 1 === $db()->reserved( $item ) && 0 === $db()->reservation_count() && 0 === $atts(), 'race: the item reservation is rolled back too (both or neither)' );

// The form.
wpel_reset();
$ev   = $db()->add_event( array( 'rsvp_enabled' => 1, 'rsvp_max' => 4 ) );
$item = $db()->add_item( $ev, 5 );
$o    = wpel_submit( $item, array( 'wpel_also_attend' => '1', 'wpel_party' => '2' ) );
wpel_check( null !== $o['redirect'] && 1 === $db()->reserved( $item ) && 1 === $atts() && 2 === $db()->t['attendees'][1]->party_size, 'form: ticked box saves the item and the attendance' );
$tok = str_repeat( 'A', 32 );
wpel_check( 1 === get_transient( 'wpel_conf_' . $tok ) && 1 === get_transient( 'wpel_conf_att_' . $tok ), 'form: confirmation token points at both rows' );
wpel_check( false === strpos( (string) $o['redirect'], 'att' ), 'form: no attendee id in the URL' );

wpel_reset();
$ev   = $db()->add_event( array( 'rsvp_enabled' => 1, 'rsvp_max' => 4 ) );
$item = $db()->add_item( $ev, 5 );
$o    = wpel_submit( $item, array( 'wpel_party' => '999' ) );
wpel_check( null !== $o['redirect'] && 1 === $db()->reserved( $item ) && 0 === $atts() && false === get_transient( 'wpel_conf_att_' . $tok ), 'form: box not ticked, people field ignored even when out of range' );
foreach ( array( 'on', 'true', '01', ' 1', array( '1' ) ) as $bad ) {
	wpel_reset();
	$ev   = $db()->add_event( array( 'rsvp_enabled' => 1, 'rsvp_max' => 4 ) );
	$item = $db()->add_item( $ev, 5 );
	$o    = wpel_submit( $item, array( 'wpel_also_attend' => $bad, 'wpel_party' => '2' ) );
	wpel_check( null !== $o['redirect'] && 0 === $atts(), 'form: only the exact value 1 ticks the box, not ' . var_export( $bad, true ) );
}

wpel_reset();
$ev   = $db()->add_event( array( 'rsvp_enabled' => 1, 'rsvp_max' => 4 ) );
$item = $db()->add_item( $ev, 5 );
foreach ( array( '0', '-1', '5', '1e1', '0x2', '2.5', '2 OR 1=1', '<b>2</b>', '', array( '2' ) ) as $bad ) {
	$o = wpel_submit( $item, array( 'wpel_also_attend' => '1', 'wpel_party' => $bad ) );
	wpel_check( null === $o['redirect'] && $o['errors'] && 0 === $db()->reserved( $item ) && 0 === $db()->reservation_count() && 0 === $atts(), 'form: ticked box refuses people ' . var_export( $bad, true ) . '; nothing saved' );
}
$o = wpel_submit( $item, array( 'wpel_also_attend' => '1', 'wpel_party' => null ) );
wpel_check( null === $o['redirect'] && 0 === $atts(), 'form: ticked box with the people field missing is refused' );

wpel_reset();
$ev   = $db()->add_event(); // Sign up to Attend off: a forged tick is refused, nothing saved.
$item = $db()->add_item( $ev, 5 );
$o    = wpel_submit( $item, array( 'wpel_also_attend' => '1', 'wpel_party' => '2' ) );
wpel_check( null === $o['redirect'] && $o['errors'] && 0 === $db()->reserved( $item ) && 0 === $atts(), 'form: tick forged on a campaign without Sign up to Attend is refused' );

/* ------------------------------------------------- Messages (settings). */
wpel_reset();
$s = WPEL_Settings::sanitize( array( 'max_per_reservation' => '10', 'rate_limit' => '10', 'none_message' => '' ) );
wpel_check( 'There are no active events at this time.' === $s['none_message'], 'blank "no active events" message falls back to the default' );
$s = WPEL_Settings::sanitize( array( 'max_per_reservation' => '10', 'rate_limit' => '10', 'none_message' => 'Nothing yet <script>alert(1)</script>' ) );
wpel_check( false === strpos( $s['none_message'], '<' ), '"no active events" message has markup stripped' );
$s = WPEL_Settings::sanitize( array( 'max_per_reservation' => '10', 'rate_limit' => '10', 'none_message' => array( 'x' ) ) );
wpel_check( 'There are no active events at this time.' === $s['none_message'], '"no active events" message sent as an array falls back to the default' );

wpel_done();
