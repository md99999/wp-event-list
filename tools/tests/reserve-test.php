<?php
/**
 * Reserving end to end against the in-memory database: the counts can never go
 * over what is needed or below zero, whatever the request says, including two
 * people racing for the last item and tampered form submissions (negative
 * quantities, more than is left, missing nonce, bots).
 *
 * Run from the plugin folder:  php tools/tests/reserve-test.php
 *
 * @package WPNeedsList
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

require __DIR__ . '/bootstrap.php';

/* --------------------------------------------- Stand-ins for the handler. */
class WPNL_Test_Redirect extends Exception {}
function wp_verify_nonce( $nonce, $action ) {
	return 'good-nonce:' . $action === $nonce ? 1 : false;
}
function wp_generate_password( $len ) {
	return str_repeat( 'A', $len );
}
function wp_safe_redirect( $url ) {
	throw new WPNL_Test_Redirect( $url );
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
require WPNL_DIR . 'public/class-wpnl-public.php';

$person = array(
	'name'  => 'Pat Doe',
	'email' => 'pat@example.com',
	'phone' => '555-123-4567',
);
$db     = function () {
	return $GLOBALS['wpdb'];
};

/* ======================================================= Direct reserve(). */
wpnl_reset();
$ev   = $db()->add_event();
$item = $db()->add_item( $ev, 5 );

$r = WPNL_Reservations::reserve( $item, 3, $person );
wpnl_check( is_array( $r ) && 3 === $db()->reserved( $item ), 'reserve 3 of 5' );
wpnl_check( is_array( $r ) && 1 === preg_match( '/\A[A-HJ-NP-Z2-9]{10}\z/', $r['confirmation'] ), 'confirmation code is 10 unambiguous characters' );

$r = WPNL_Reservations::reserve( $item, 3, $person );
wpnl_check( is_wp_error( $r ) && 3 === $db()->reserved( $item ), 'reserving 3 when only 2 are left is refused, count unchanged' );
wpnl_check( 1 === $db()->reservation_count(), 'refused reservation stored no row' );

$r = WPNL_Reservations::reserve( $item, 2, $person );
wpnl_check( is_array( $r ) && 5 === $db()->reserved( $item ), 'reserve the last 2: item full' );

$r = WPNL_Reservations::reserve( $item, 1, $person );
wpnl_check( is_wp_error( $r ) && 'wpnl_taken' === $r->get_error_code() && 5 === $db()->reserved( $item ), 'a full item refuses even 1' );

foreach ( array( -1, -5, -1000000, 0, PHP_INT_MIN ) as $bad ) {
	wpnl_reset();
	$ev   = $db()->add_event();
	$item = $db()->add_item( $ev, 5, 2 );
	$r    = WPNL_Reservations::reserve( $item, $bad, $person );
	wpnl_check( is_wp_error( $r ) && 2 === $db()->reserved( $item ) && 0 === $db()->reservation_count(), "reserve() itself refuses quantity $bad (cannot lower the count)" );
}

wpnl_reset();
$ev   = $db()->add_event();
$item = $db()->add_item( $ev, 1000000 );
$r    = WPNL_Reservations::reserve( $item, 1000001, $person );
wpnl_check( is_wp_error( $r ) && 0 === $db()->reserved( $item ), 'reserve() refuses more than 1,000,000' );
$r = WPNL_Reservations::reserve( $item, PHP_INT_MAX, $person );
wpnl_check( is_wp_error( $r ) && 0 === $db()->reserved( $item ), 'reserve() refuses PHP_INT_MAX (no overflow)' );

wpnl_reset( array( 'max_per_reservation' => 4 ) );
$ev   = $db()->add_event();
$item = $db()->add_item( $ev, 100 );
$r    = WPNL_Reservations::reserve( $item, 5, $person );
wpnl_check( is_wp_error( $r ) && 0 === $db()->reserved( $item ), 'reserve() enforces the site maximum per reservation' );
$ev2   = $db()->add_event( array( 'max_per_reservation' => 50 ) );
$item2 = $db()->add_item( $ev2, 100 );
$r     = WPNL_Reservations::reserve( $item2, 50, $person );
wpnl_check( is_array( $r ) && 50 === $db()->reserved( $item2 ), 'an event maximum overrides the site maximum' );

wpnl_reset();
$ev   = $db()->add_event( array( 'status' => 'closed' ) );
$item = $db()->add_item( $ev, 5 );
wpnl_check( is_wp_error( WPNL_Reservations::reserve( $item, 1, $person ) ) && 0 === $db()->reserved( $item ), 'closed event refuses reservations' );
$ev   = $db()->add_event( array( 'signup_close' => '2026-12-01 00:00:00' ) );
$item = $db()->add_item( $ev, 5 );
wpnl_check( is_wp_error( WPNL_Reservations::reserve( $item, 1, $person ) ) && 0 === $db()->reserved( $item ), 'sign-up deadline passed refuses reservations' );
wpnl_check( is_wp_error( WPNL_Reservations::reserve( 999, 1, $person ) ), 'unknown item refused' );

/* ------------------------------------- Failed insert rolls the count back. */
wpnl_reset();
$ev                   = $db()->add_event();
$item                 = $db()->add_item( $ev, 5 );
$db()->fail_insert[] = 'reservations';
$r                    = WPNL_Reservations::reserve( $item, 2, $person );
wpnl_check( is_wp_error( $r ) && 0 === $db()->reserved( $item ), 'failed insert rolls the reserved count back' );

/* -------------------------------------------------- Race for the last one. */
// Two visitors load the form when 1 is left; both pass the form check against
// that stale count; both submit. The database must let exactly one through.
wpnl_reset();
$ev   = $db()->add_event();
$item = $db()->add_item( $ev, 3, 2 );
$a    = WPNL_Qty::check_reserve( '1', WPNL_Data::remaining( WPNL_Data::item( $item ) ), 10 );
$b    = WPNL_Qty::check_reserve( '1', WPNL_Data::remaining( WPNL_Data::item( $item ) ), 10 );
wpnl_check( WPNL_Qty::OK === $a['error'] && WPNL_Qty::OK === $b['error'], 'race: both stale form checks pass' );
$ra = WPNL_Reservations::reserve( $item, $a['qty'], $person );
$rb = WPNL_Reservations::reserve( $item, $b['qty'], $person );
wpnl_check( is_array( $ra ) && is_wp_error( $rb ), 'race: only the first reservation succeeds' );
wpnl_check( 3 === $db()->reserved( $item ) && 1 === $db()->reservation_count(), 'race: never over-reserved' );

// Many small reservations against a shared count never pass the total.
wpnl_reset();
$ev   = $db()->add_event();
$item = $db()->add_item( $ev, 100 );
$ok   = 0;
for ( $n = 0; $n < 60; $n++ ) {
	$ok += is_array( WPNL_Reservations::reserve( $item, 3, $person ) ) ? 1 : 0;
}
wpnl_check( 33 === $ok && 99 === $db()->reserved( $item ), 'flood of 60 x 3 against 100: 33 accepted, 99 reserved, never over' );

/* ------------------------------------------------------------- Cancel. */
wpnl_reset();
$ev   = $db()->add_event();
$item = $db()->add_item( $ev, 5 );
$r    = WPNL_Reservations::reserve( $item, 4, $person );
wpnl_check( true === WPNL_Reservations::cancel( $r['id'] ) && 0 === $db()->reserved( $item ), 'cancel gives the quantity back' );
wpnl_check( is_wp_error( WPNL_Reservations::cancel( $r['id'] ) ) && 0 === $db()->reserved( $item ), 'second cancel is refused; count cannot go negative' );

/* ------------------------------------- Admin: quantity needed vs reserved. */
wpnl_reset();
$ev   = $db()->add_event();
$item = $db()->add_item( $ev, 10, 6 );
$res  = WPNL_Data::save_item( $item, array( 'event_id' => (string) $ev, 'name' => 'Rolls', 'qty_needed' => '5', 'image_url' => '' ) );
wpnl_check( is_wp_error( $res ) && 10 === (int) $db()->t['items'][ $item ]->qty_needed, 'admin cannot set needed below what is reserved' );
$res = WPNL_Data::save_item( $item, array( 'event_id' => (string) $ev, 'name' => 'Rolls', 'qty_needed' => '1000001', 'image_url' => '' ) );
wpnl_check( is_wp_error( $res ), 'admin cannot set needed above 1,000,000' );
$res = WPNL_Data::save_item( $item, array( 'event_id' => (string) $ev, 'name' => 'Rolls', 'qty_needed' => '-3', 'image_url' => '' ) );
wpnl_check( is_wp_error( $res ), 'admin cannot set a negative quantity needed' );
$res = WPNL_Data::save_item( $item, array( 'event_id' => (string) $ev, 'name' => 'Rolls', 'qty_needed' => '6', 'image_url' => '' ) );
wpnl_check( $item === $res && 6 === (int) $db()->t['items'][ $item ]->qty_needed, 'admin can set needed equal to what is reserved' );

/* =================================================== The public handler. */

/**
 * Submit the reservation form the way a browser (or an attacker) would.
 *
 * @return array [ 'redirect' => url|null, 'errors' => string[] ]
 */
function wpnl_submit( $item, array $fields ) {
	$_SERVER['REQUEST_METHOD'] = 'POST';
	$_SERVER['REMOTE_ADDR']    = '203.0.113.9';
	$_POST                     = array_merge(
		array(
			'wpnl_action'  => 'reserve',
			'wpnl_item'    => (string) $item,
			'_wpnl_nonce'  => 'good-nonce:wpnl_reserve_' . $item,
			'wpnl_ts'      => WPNL_Input::time_token( time() - 10, $item ),
			'wpnl_website' => '',
			'wpnl_qty'     => '1',
			'wpnl_name'    => 'Pat Doe',
			'wpnl_email'   => 'pat@example.com',
			'wpnl_phone'   => '(555) 123-4567',
			'wpnl_consent' => '1',
		),
		$fields
	);
	foreach ( $fields as $k => $v ) {
		if ( null === $v ) {
			unset( $_POST[ $k ] );
		}
	}
	$prop = new ReflectionProperty( 'WPNL_Public', 'state' );
	$prop->setAccessible( true );
	$prop->setValue( null, null );
	$out = array(
		'redirect' => null,
		'errors'   => array(),
	);
	try {
		WPNL_Public::handle();
	} catch ( WPNL_Test_Redirect $e ) {
		$out['redirect'] = $e->getMessage();
	}
	$state = $prop->getValue();
	if ( $state ) {
		$out['errors'] = $state[1];
	}
	return $out;
}

wpnl_reset();
$ev   = $db()->add_event();
$item = $db()->add_item( $ev, 5, 2 ); // 3 left.

$o = wpnl_submit( $item, array( 'wpnl_qty' => '2' ) );
wpnl_check( null !== $o['redirect'] && 4 === $db()->reserved( $item ), 'form: valid submission reserves and redirects to the confirmation' );
wpnl_check( false === strpos( (string) $o['redirect'], 'pat' ) && false === strpos( (string) $o['redirect'], '555' ), 'form: confirmation URL carries no personal data' );

wpnl_reset();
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
	$o = wpnl_submit( $item, array( 'wpnl_qty' => (string) $qty ) );
	wpnl_check( null === $o['redirect'] && $o['errors'] && 2 === $db()->reserved( $item ) && 0 === $db()->reservation_count(), "form: refuses $why ('$qty'); nothing stored" );
}
$o = wpnl_submit( $item, array( 'wpnl_qty' => array( '2' ) ) );
wpnl_check( null === $o['redirect'] && 2 === $db()->reserved( $item ), 'form: refuses quantity sent as an array' );
$o = wpnl_submit( $item, array( 'wpnl_qty' => null ) );
wpnl_check( null === $o['redirect'] && 2 === $db()->reserved( $item ), 'form: refuses a missing quantity' );

$o = wpnl_submit( $item, array( '_wpnl_nonce' => 'forged' ) );
wpnl_check( null === $o['redirect'] && 2 === $db()->reserved( $item ), 'form: forged nonce refused' );
$o = wpnl_submit( $item, array( '_wpnl_nonce' => 'good-nonce:wpnl_reserve_999' ) );
wpnl_check( null === $o['redirect'] && 2 === $db()->reserved( $item ), 'form: nonce for another item refused' );
$o = wpnl_submit( $item, array( 'wpnl_website' => 'http://spam.example' ) );
wpnl_check( null === $o['redirect'] && 2 === $db()->reserved( $item ), 'form: filled honeypot refused' );
$o = wpnl_submit( $item, array( 'wpnl_website' => null ) );
wpnl_check( null === $o['redirect'] && 2 === $db()->reserved( $item ), 'form: missing honeypot field refused' );
$o = wpnl_submit( $item, array( 'wpnl_ts' => WPNL_Input::time_token( time(), $item ) ) );
wpnl_check( null === $o['redirect'] && 2 === $db()->reserved( $item ), 'form: submitted faster than a person could refused' );
$o = wpnl_submit( $item, array( 'wpnl_ts' => ( time() - 60 ) . '.00000000000000000000' ) );
wpnl_check( null === $o['redirect'] && 2 === $db()->reserved( $item ), 'form: forged time stamp refused' );
$o = wpnl_submit( $item, array( 'wpnl_consent' => null ) );
wpnl_check( null === $o['redirect'] && 2 === $db()->reserved( $item ), 'form: consent box not ticked refused' );
$o = wpnl_submit( $item, array( 'wpnl_name' => '<script>alert(1)</script>' ) );
wpnl_check( null === $o['redirect'] && 2 === $db()->reserved( $item ), 'form: script in name refused' );
$o = wpnl_submit( $item, array( 'wpnl_name' => str_repeat( 'A', 101 ) ) );
wpnl_check( null === $o['redirect'] && 2 === $db()->reserved( $item ), 'form: 101-character name refused' );
$o = wpnl_submit( $item, array( 'wpnl_email' => 'not-an-email' ) );
wpnl_check( null === $o['redirect'] && 2 === $db()->reserved( $item ), 'form: bad email refused' );
$o = wpnl_submit( $item, array( 'wpnl_phone' => '12' ) );
wpnl_check( null === $o['redirect'] && 2 === $db()->reserved( $item ), 'form: too-short phone refused' );

$GLOBALS['wpnl_t']['filters']['wpnl_reserve_verify'] = function () {
	return new WP_Error( 'captcha', 'Please complete the CAPTCHA.' );
};
$o = wpnl_submit( $item, array() );
wpnl_check( null === $o['redirect'] && in_array( 'Please complete the CAPTCHA.', $o['errors'], true ), 'form: a CAPTCHA plugin can veto through wpnl_reserve_verify' );
$GLOBALS['wpnl_t']['filters'] = array();

// Optional fields when the admin does not require them.
wpnl_reset( array( 'require_email' => 0, 'require_phone' => 0 ) );
$ev   = $db()->add_event();
$item = $db()->add_item( $ev, 5 );
$o    = wpnl_submit( $item, array( 'wpnl_email' => '', 'wpnl_phone' => '' ) );
wpnl_check( null !== $o['redirect'] && 1 === $db()->reserved( $item ), 'form: name only is enough when email and phone are optional' );

// Login required.
wpnl_reset( array( 'require_login' => 1 ) );
$ev   = $db()->add_event();
$item = $db()->add_item( $ev, 5 );
$o    = wpnl_submit( $item, array() );
wpnl_check( null === $o['redirect'] && 0 === $db()->reserved( $item ), 'form: guests refused when login is required' );
$GLOBALS['wpnl_t']['user'] = 3;
$GLOBALS['wpnl_t']['caps'] = array( 'read' );
$o                         = wpnl_submit( $item, array() );
wpnl_check( null !== $o['redirect'] && 1 === $db()->reserved( $item ), 'form: a logged-in subscriber may reserve when login is required' );
$GLOBALS['wpnl_t']['user'] = 0;
$GLOBALS['wpnl_t']['caps'] = array();

// Rate limit.
wpnl_reset( array( 'rate_limit' => 2 ) );
$ev   = $db()->add_event();
$item = $db()->add_item( $ev, 50 );
wpnl_submit( $item, array() );
wpnl_submit( $item, array() );
$o = wpnl_submit( $item, array() );
wpnl_check( null === $o['redirect'] && 2 === $db()->reserved( $item ), 'form: third reservation in an hour refused by the rate limit' );

wpnl_done();
