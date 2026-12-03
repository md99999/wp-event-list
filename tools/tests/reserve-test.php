<?php
/**
 * Reserving end to end against the in-memory database: the counts can never go
 * over what is needed or below zero, whatever the request says, including two
 * people racing for the last item and tampered form submissions (negative
 * quantities, more than is left, missing nonce, bots).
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
wpel_check( true === WPEL_Reservations::cancel( $r['id'] ) && 0 === $db()->reserved( $item ), 'cancel gives the quantity back' );
wpel_check( is_wp_error( WPEL_Reservations::cancel( $r['id'] ) ) && 0 === $db()->reserved( $item ), 'second cancel is refused; count cannot go negative' );

/* ------------------------------------- Admin: quantity needed vs reserved. */
wpel_reset();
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

/* ------------------------------------------------- Campaign image URL. */
wpel_reset();
$c = WPEL_Data::save_campaign( 0, array( 'name' => 'Angel Tree', 'image_url' => 'https://example.org/brochure.jpg', 'is_active' => '1' ) );
wpel_check( 1 === $c && 'https://example.org/brochure.jpg' === $db()->t['campaigns'][1]->image_url, 'campaign saves an https brochure image' );
foreach ( array( 'javascript:alert(1)', 'http://example.org/b.jpg', 'https://example.org/b.jpg" onerror="x', 'data:image/png;base64,AAAA' ) as $bad ) {
	$r = WPEL_Data::save_campaign( 0, array( 'name' => 'Bad', 'image_url' => $bad ) );
	wpel_check( is_wp_error( $r ) && 1 === count( $db()->t['campaigns'] ), 'campaign refuses image URL: ' . $bad );
}
$r = WPEL_Data::save_campaign( 0, array( 'name' => 'No image', 'image_url' => '' ) );
wpel_check( 2 === $r && '' === $db()->t['campaigns'][2]->image_url, 'campaign image is optional' );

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

wpel_done();
