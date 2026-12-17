<?php
/**
 * Duplicate sign-up protection and keeping personal details off public pages (1.6.0).
 *
 *  - A new person signs up (attend, item, item + "I'm also attending") and is confirmed.
 *  - The same person submitting again creates no second row, does not change
 *    the item's remaining quantity or the headcount, and is told plainly that
 *    they are already signed up, without being told which detail matched.
 *  - The existing sign-up and every unrelated record are left exactly as they were.
 *  - Matching: email (case, +tag, Gmail dots), phone (formatting, country code,
 *    extension), logged-in account; name only when the setting is on; blanks
 *    and cancelled rows never match; another campaign or item is not affected.
 *  - The campaign row is locked inside the transaction before the check.
 *  - The refusal is logged with ids only, and counts towards the rate limit.
 *  - Public pages: no name, email or phone of anyone on the list, the
 *    confirmation pages or the forms' markup.
 *  - Report access: only Administrators and Event List Managers hold wpel_reports.
 *
 * Run from the plugin folder:  php tools/tests/duplicates-test.php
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
	return 'https://example.test/events/';
}
function home_url( $p = '/' ) {
	return 'https://example.test' . $p;
}
function nocache_headers() {}
require WPEL_DIR . 'public/class-wpel-public.php';

$db = function () {
	return $GLOBALS['wpdb'];
};

/** Deep copy of every table, to prove what did not change. */
function wpel_snapshot() {
	return unserialize( serialize( $GLOBALS['wpdb']->t ) );
}

/** Audit entries other than the duplicate log, which is expected to grow. */
function wpel_rows_equal( $a, $b ) {
	return serialize( $a ) === serialize( $b );
}

/**
 * Post a public form the way a browser would.
 *
 * @return array [ 'redirect' => url|null, 'errors' => string[] ]
 */
function wpel_submit( $kind, $id, array $fields = array() ) {
	$_SERVER['REQUEST_METHOD'] = 'POST';
	$_SERVER['REMOTE_ADDR']    = '203.0.113.9';
	$base                      = array(
		'wpel_website' => '',
		'wpel_name'    => 'Pat Doe',
		'wpel_email'   => 'pat@example.com',
		'wpel_phone'   => '(555) 123-4567',
		'wpel_consent' => '1',
	);
	if ( 'attend' === $kind ) {
		$base += array(
			'wpel_action' => 'attend',
			'wpel_event'  => (string) $id,
			'_wpel_nonce' => 'good-nonce:wpel_attend_' . $id,
			'wpel_ts'     => WPEL_Input::time_token( time() - 10, $id, 'attend' ),
			'wpel_party'  => '2',
		);
	} else {
		$base += array(
			'wpel_action' => 'reserve',
			'wpel_item'   => (string) $id,
			'_wpel_nonce' => 'good-nonce:wpel_reserve_' . $id,
			'wpel_ts'     => WPEL_Input::time_token( time() - 10, $id ),
			'wpel_qty'    => '1',
		);
	}
	$_POST = array_merge( $base, $fields );
	foreach ( $fields as $k => $v ) {
		if ( null === $v ) {
			unset( $_POST[ $k ] );
		}
	}
	$prop = new ReflectionProperty( 'WPEL_Public', 'attend' === $kind ? 'attend_state' : 'state' );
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

/** Fresh site with duplicate blocking at its real default (on). */
function wpel_fresh( array $settings = array() ) {
	wpel_reset( array_merge( array( 'rate_limit' => 100, 'block_duplicates' => 1 ), $settings ) );
	$GLOBALS['wpel_t']['user'] = 0;
	WPEL_Audit::$entries       = array();
}

$msg_attend = WPEL_Duplicates::attend_error()->get_error_messages()[0];
$msg_item   = WPEL_Duplicates::reserve_error()->get_error_messages()[0];
$msg_also   = WPEL_Duplicates::also_attend_error()->get_error_messages()[0];

/* ================================================================ Settings. */
$d = WPEL_Settings::defaults();
wpel_check( 1 === $d['block_duplicates'], 'default: duplicate blocking is on' );
wpel_check( 0 === $d['duplicate_match_name'], 'default: matching on name alone is off' );
$s = WPEL_Settings::sanitize( array( 'max_per_reservation' => '1', 'rate_limit' => '10' ) );
wpel_check( 0 === $s['block_duplicates'] && 0 === $s['duplicate_match_name'], 'sanitize: unticked boxes save as 0' );
$s = WPEL_Settings::sanitize( array( 'max_per_reservation' => '1', 'rate_limit' => '10', 'block_duplicates' => '1', 'duplicate_match_name' => array( 'x' ) ) );
wpel_check( 1 === $s['block_duplicates'] && 1 === $s['duplicate_match_name'], 'sanitize: any ticked value saves as exactly 1' );

/* ========================================================== Normalisers. */
wpel_check( 'pat@example.com' === WPEL_Duplicates::norm_email( '  Pat@Example.COM ' ), 'email: case and spaces ignored' );
wpel_check( 'pat@example.com' === WPEL_Duplicates::norm_email( 'pat+church@example.com' ), 'email: +tag ignored' );
wpel_check( 'patdoe@gmail.com' === WPEL_Duplicates::norm_email( 'Pat.Doe+x@googlemail.com' ), 'email: Gmail dots, +tag and googlemail.com folded' );
wpel_check( 'pat.doe@example.com' === WPEL_Duplicates::norm_email( 'pat.doe@example.com' ), 'email: dots kept for other providers' );
foreach ( array( '', 'nobody', '@example.com', 'pat@', null, array( 'a@b.c' ), 42 ) as $bad ) {
	wpel_check( '' === WPEL_Duplicates::norm_email( $bad ), 'email: unusable value never matches: ' . substr( var_export( $bad, true ), 0, 25 ) );
}
wpel_check( '5551234567' === WPEL_Duplicates::norm_phone( '(555) 123-4567' ), 'phone: formatting ignored' );
wpel_check( '5551234567' === WPEL_Duplicates::norm_phone( '+1 555.123.4567' ), 'phone: country code ignored (last 10 digits)' );
wpel_check( '5551234567' === WPEL_Duplicates::norm_phone( '555-123-4567 ext. 12' ), 'phone: extension ignored' );
wpel_check( '1234567' === WPEL_Duplicates::norm_phone( '123-4567' ), 'phone: 7-digit local number kept' );
foreach ( array( '', '12345', null, array( '5551234567' ) ) as $bad ) {
	wpel_check( '' === WPEL_Duplicates::norm_phone( $bad ), 'phone: unusable value never matches: ' . substr( var_export( $bad, true ), 0, 25 ) );
}
wpel_check( 'pat doe' === WPEL_Duplicates::norm_name( "  PAT \t  Doe " ), 'name: case and spacing ignored' );
wpel_check( 'zoë' === WPEL_Duplicates::norm_name( 'ZOË' ), 'name: non-ASCII letters lower-cased' );
wpel_check( '' === WPEL_Duplicates::norm_name( "\xC3\x28" ), 'name: invalid UTF-8 never matches' );

$row = (object) array( 'name' => 'Pat Doe', 'email' => 'pat@example.com', 'phone' => '(555) 123-4567', 'user_id' => 0 );
wpel_check( ! WPEL_Duplicates::matches( array( $row ), array( 'name' => 'Pat Doe', 'email' => '', 'phone' => '' ), 0, false ), 'matches: same name alone does not count with the setting off' );
wpel_check( WPEL_Duplicates::matches( array( $row ), array( 'name' => 'pat  doe', 'email' => '', 'phone' => '' ), 0, true ), 'matches: same name counts with the setting on' );
wpel_check( ! WPEL_Duplicates::matches( array( (object) array( 'name' => 'X', 'email' => '', 'phone' => '', 'user_id' => 0 ) ), array( 'name' => 'Y', 'email' => '', 'phone' => '' ), 0, true ), 'matches: blank email and phone on both sides never match' );
wpel_check( WPEL_Duplicates::matches( array( $row ), array( 'name' => 'Someone', 'email' => 'pat@example.com', 'phone' => '' ), 0, false ), 'matches: same email counts' );
wpel_check( WPEL_Duplicates::matches( array( (object) array( 'name' => 'A', 'email' => '', 'phone' => '', 'user_id' => 12 ) ), array( 'name' => 'B', 'email' => 'b@example.com', 'phone' => '' ), 12, false ), 'matches: same logged-in account counts' );
wpel_check( ! WPEL_Duplicates::matches( array( (object) array( 'name' => 'A', 'email' => '', 'phone' => '', 'user_id' => 0 ) ), array( 'name' => 'B', 'email' => '', 'phone' => '' ), 0, false ), 'matches: two visitors (user 0) are not the same account' );
wpel_check( ! WPEL_Duplicates::matches( array( 'junk', null, 5 ), array( 'name' => 'B', 'email' => 'b@example.com', 'phone' => '' ), 0, true ), 'matches: non-row values ignored' );

/* ===================================== Sign up to Attend, through the form. */
wpel_fresh();
$ev    = $db()->add_event( array( 'rsvp_enabled' => 1, 'rsvp_max' => 4 ) );
$other = $db()->add_event( array( 'rsvp_enabled' => 1, 'rsvp_max' => 4, 'title' => 'Angel Tree' ) );
// An unrelated person already signed up for the same campaign, and the same person for another campaign.
wpel_submit( 'attend', $ev, array( 'wpel_name' => 'Sam Roe', 'wpel_email' => 'sam@example.com', 'wpel_phone' => '555-987-6543', 'wpel_party' => '3' ) );
wpel_submit( 'attend', $other, array( 'wpel_party' => '1' ) );
wpel_check( 2 === count( $db()->t['attendees'] ), 'attend setup: two unrelated sign-ups saved' );

$o = wpel_submit( 'attend', $ev );
wpel_check( null !== $o['redirect'] && false !== strpos( $o['redirect'], 'wpel_attended=' ) && array() === $o['errors'], 'attend: a new person is signed up and sent to the confirmation' );
wpel_check( 3 === count( $db()->t['attendees'] ), 'attend: exactly one row added' );
$mine = $db()->t['attendees'][3];
wpel_check( 'active' === $mine->status && 2 === $mine->party_size && (int) $ev === $mine->event_id, 'attend: the new row is active, for this campaign, with the party size given' );
wpel_check( 5 === WPEL_Attendees::headcount( $ev ), 'attend: headcount 3 + 2 = 5' );
wpel_check( in_array( $ev, $db()->locks, true ), 'attend: campaign row locked FOR UPDATE' );

$before   = wpel_snapshot();
$repeats  = array(
	'identical details'                => array(),
	'email in capitals'                => array( 'wpel_email' => 'PAT@EXAMPLE.COM', 'wpel_phone' => '555-000-2222' ),
	'email with a +tag'                => array( 'wpel_email' => 'pat+again@example.com', 'wpel_phone' => '555-000-2222' ),
	'same phone, other format'         => array( 'wpel_email' => 'new@example.com', 'wpel_phone' => '+1 555.123.4567' ),
	'different name, same email'       => array( 'wpel_name' => 'P. Doe', 'wpel_phone' => '555-000-2222' ),
	'different party size'             => array( 'wpel_party' => '4' ),
);
foreach ( $repeats as $label => $fields ) {
	$o = wpel_submit( 'attend', $ev, $fields );
	wpel_check( null === $o['redirect'], "attend repeat ($label): no confirmation" );
	wpel_check( array( $msg_attend ) === $o['errors'], "attend repeat ($label): told they are already signed up" );
	wpel_check( wpel_rows_equal( $before['attendees'], $db()->t['attendees'] ), "attend repeat ($label): no row added or changed" );
	wpel_check( 5 === WPEL_Attendees::headcount( $ev ), "attend repeat ($label): headcount unchanged" );
}
wpel_check( wpel_rows_equal( $before['events'], $db()->t['events'] ) && wpel_rows_equal( $before['items'], $db()->t['items'] ) && wpel_rows_equal( $before['reservations'], $db()->t['reservations'] ), 'attend repeats: campaigns, items and reservations untouched' );
wpel_check( ! $db()->in_transaction(), 'attend repeats: no transaction left open' );

// The message reveals nothing personal and does not say which detail matched.
foreach ( array( 'Pat', 'pat@', '555', 'email', 'phone', 'name' ) as $leak ) {
	wpel_check( false === stripos( $msg_attend, $leak ), "attend message does not mention \"$leak\"" );
}

// Logged with ids only.
$dups = array_values( array_filter( WPEL_Audit::$entries, function ( $e ) { return 'duplicate_blocked' === $e[0]; } ) );
wpel_check( count( $repeats ) === count( $dups ), 'attend: each refused repeat is logged once' );
wpel_check( array( 'duplicate_blocked', 'event', $ev, 'Blocked a duplicate attend submission.' ) === $dups[0], 'attend: log entry holds the campaign id and fixed text only' );
$blob = serialize( WPEL_Audit::$entries );
foreach ( array( 'Pat', 'pat@example.com', 'PAT@EXAMPLE.COM', '555', '203.0.113.9' ) as $secret ) {
	wpel_check( false === strpos( $blob, $secret ), "attend: audit log never holds \"$secret\"" );
}

// Not the same person: a different email and phone signs up fine.
$o = wpel_submit( 'attend', $ev, array( 'wpel_name' => 'Pat Doe', 'wpel_email' => 'other@example.com', 'wpel_phone' => '555-000-1111' ) );
wpel_check( null !== $o['redirect'] && 4 === count( $db()->t['attendees'] ), 'attend: same name but different contact details is a different person (name matching off)' );

// After a cancellation the person may sign up again.
$GLOBALS['wpel_t']['caps'] = array( 'wpel_manage', 'wpel_reports', 'wpel_manage_all' );
$GLOBALS['wpel_t']['user'] = 1;
wpel_check( true === WPEL_Attendees::cancel( 3 ), 'attend: organiser cancels the sign-up' );
$GLOBALS['wpel_t']['user'] = 0;
$GLOBALS['wpel_t']['caps'] = array();
$o = wpel_submit( 'attend', $ev );
wpel_check( null !== $o['redirect'] && 5 === count( $db()->t['attendees'] ), 'attend: a cancelled sign-up does not block a new one' );
wpel_check( 'cancelled' === $db()->t['attendees'][3]->status, 'attend: the cancelled row stays cancelled' );

// Name matching on.
wpel_fresh( array( 'duplicate_match_name' => 1 ) );
$ev = $db()->add_event( array( 'rsvp_enabled' => 1, 'rsvp_max' => 4 ) );
wpel_submit( 'attend', $ev );
$o = wpel_submit( 'attend', $ev, array( 'wpel_name' => '  pat   DOE ', 'wpel_email' => 'x@example.com', 'wpel_phone' => '555-000-1111' ) );
wpel_check( array( $msg_attend ) === $o['errors'] && 1 === count( $db()->t['attendees'] ), 'attend: with name matching on, the same name with new contact details is refused' );

// Logged-in account.
wpel_fresh();
$ev = $db()->add_event( array( 'rsvp_enabled' => 1, 'rsvp_max' => 4 ) );
$GLOBALS['wpel_t']['user'] = 12;
wpel_submit( 'attend', $ev );
$o = wpel_submit( 'attend', $ev, array( 'wpel_name' => 'Someone', 'wpel_email' => 'x@example.com', 'wpel_phone' => '555-000-1111' ) );
wpel_check( array( $msg_attend ) === $o['errors'] && 1 === count( $db()->t['attendees'] ), 'attend: the same logged-in account is refused whatever details it types' );
$GLOBALS['wpel_t']['user'] = 13;
$o = wpel_submit( 'attend', $ev, array( 'wpel_name' => 'Someone', 'wpel_email' => 'x@example.com', 'wpel_phone' => '555-000-1111' ) );
wpel_check( null !== $o['redirect'] && 2 === count( $db()->t['attendees'] ), 'attend: another account with other details signs up' );
$GLOBALS['wpel_t']['user'] = 0;

// Blocking switched off: behaves as before 1.6.0.
wpel_fresh( array( 'block_duplicates' => 0 ) );
$ev = $db()->add_event( array( 'rsvp_enabled' => 1, 'rsvp_max' => 4 ) );
wpel_submit( 'attend', $ev );
$o = wpel_submit( 'attend', $ev );
wpel_check( null !== $o['redirect'] && 2 === count( $db()->t['attendees'] ), 'attend: with blocking off, a repeat is accepted (old behaviour)' );

/* ============================================ Item sign-up, through the form. */
wpel_fresh();
$ev    = $db()->add_event( array( 'rsvp_enabled' => 1, 'rsvp_max' => 4, 'max_per_reservation' => 5 ) );
$item  = $db()->add_item( $ev, 10, 0 );
$item2 = $db()->add_item( $ev, 10, 0 );
wpel_submit( 'reserve', $item, array( 'wpel_name' => 'Sam Roe', 'wpel_email' => 'sam@example.com', 'wpel_phone' => '555-987-6543', 'wpel_qty' => '2' ) );
wpel_check( 2 === $db()->reserved( $item ) && 1 === $db()->reservation_count(), 'reserve setup: an unrelated person holds 2' );

$o = wpel_submit( 'reserve', $item, array( 'wpel_qty' => '3' ) );
wpel_check( null !== $o['redirect'] && false !== strpos( $o['redirect'], 'wpel_done=' ) && array() === $o['errors'], 'reserve: a new person reserves and is sent to the confirmation' );
wpel_check( 5 === $db()->reserved( $item ) && 5 === WPEL_Data::remaining( WPEL_Data::item( $item ) ), 'reserve: 2 + 3 reserved, 5 left' );

$before = wpel_snapshot();
foreach ( array(
	'identical details'           => array( 'wpel_qty' => '3' ),
	'smaller quantity'            => array( 'wpel_qty' => '1' ),
	'same email, other phone'     => array( 'wpel_phone' => '555-000-1111' ),
	'same phone, other email'     => array( 'wpel_email' => 'new@example.com' ),
) as $label => $fields ) {
	$o = wpel_submit( 'reserve', $item, $fields );
	wpel_check( null === $o['redirect'] && array( $msg_item ) === $o['errors'], "reserve repeat ($label): refused with the already-signed-up message" );
	wpel_check( 5 === WPEL_Data::remaining( WPEL_Data::item( $item ) ), "reserve repeat ($label): quantity left not reduced again" );
	wpel_check( wpel_rows_equal( $before['items'], $db()->t['items'] ) && wpel_rows_equal( $before['reservations'], $db()->t['reservations'] ) && wpel_rows_equal( $before['attendees'], $db()->t['attendees'] ), "reserve repeat ($label): no item, reservation or attendee changed" );
}
wpel_check( ! $db()->in_transaction(), 'reserve repeats: no transaction left open' );
$o = wpel_submit( 'reserve', $item2, array( 'wpel_qty' => '1' ) );
wpel_check( null !== $o['redirect'] && 1 === $db()->reserved( $item2 ), 'reserve: the same person may still sign up for a different item' );
wpel_check( 5 === $db()->reserved( $item ), 'reserve: the first item is unchanged by that' );
foreach ( array( 'Pat', 'pat@', '555', 'email', 'phone', 'name' ) as $leak ) {
	wpel_check( false === stripos( $msg_item, $leak ), "item message does not mention \"$leak\"" );
}

// Statement order: lock the campaign, check, then take stock.
wpel_fresh();
$ev   = $db()->add_event();
$item = $db()->add_item( $ev, 10, 0 );
wpel_submit( 'reserve', $item );
$log   = array_map( function ( $q ) { return preg_replace( '/\s+/', ' ', $q ); }, $db()->log );
$find  = function ( $needle ) use ( $log ) {
	foreach ( $log as $i => $q ) {
		if ( false !== strpos( $q, $needle ) ) {
			return $i;
		}
	}
	return -1;
};
$t_start = $find( 'START TRANSACTION' );
$t_lock  = $find( 'FOR UPDATE' );
$t_scan  = $find( "FROM wp_wpel_reservations WHERE item_id = %d AND status = 'active'" );
$t_take  = $find( 'SET i.qty_reserved = i.qty_reserved + %d' );
wpel_check( $t_start >= 0 && $t_start < $t_lock && $t_lock < $t_scan && $t_scan < $t_take, 'reserve: transaction, then campaign lock, then duplicate check, then stock taken' );

/* ===================================== Item + "I'm also attending" (1.3.2). */
wpel_fresh();
$ev   = $db()->add_event( array( 'rsvp_enabled' => 1, 'rsvp_max' => 4 ) );
$item = $db()->add_item( $ev, 10, 0 );
$it2  = $db()->add_item( $ev, 10, 0 );
$o    = wpel_submit( 'reserve', $item, array( 'wpel_also_attend' => '1', 'wpel_party' => '2' ) );
wpel_check( null !== $o['redirect'] && 1 === $db()->reservation_count() && 1 === count( $db()->t['attendees'] ), 'also attending: item and attendance saved together' );
$before = wpel_snapshot();
$o      = wpel_submit( 'reserve', $it2, array( 'wpel_also_attend' => '1', 'wpel_party' => '2' ) );
wpel_check( array( $msg_also ) === $o['errors'], 'also attending again on another item: told to untick "I\'m also attending"' );
wpel_check( wpel_rows_equal( $before['items'], $db()->t['items'] ) && wpel_rows_equal( $before['reservations'], $db()->t['reservations'] ) && wpel_rows_equal( $before['attendees'], $db()->t['attendees'] ), 'also attending again: nothing saved, the second item\'s quantity untouched' );
$o = wpel_submit( 'reserve', $it2 );
wpel_check( null !== $o['redirect'] && 1 === $db()->reserved( $it2 ) && 1 === count( $db()->t['attendees'] ), 'also attending: with the box unticked the second item is saved, still one attendance' );
$o = wpel_submit( 'attend', $ev );
wpel_check( array( $msg_attend ) === $o['errors'] && 1 === count( $db()->t['attendees'] ), 'also attending: the attend-only form then refuses a second attendance' );

/* ========================== Unavailable services: failures, timeouts, retries. */
$save_attend = 'Your sign-up could not be saved. Please try again.';
$save_item   = 'Your reservation could not be saved. Please try again.';
$is_confirm  = function ( $o ) {
	return null !== $o['redirect'];
};

// Database drops while taking the campaign lock (lost connection / lock wait timeout).
wpel_fresh();
$ev   = $db()->add_event( array( 'rsvp_enabled' => 1, 'rsvp_max' => 4 ) );
$item = $db()->add_item( $ev, 10, 0 );
$before = wpel_snapshot();
$db()->fail_lock = true;
$o = wpel_submit( 'attend', $ev );
wpel_check( ! $is_confirm( $o ) && array( $save_attend ) === $o['errors'], 'db down (attend lock): no confirmation, "could not be saved, try again"' );
wpel_check( wpel_rows_equal( $before['attendees'], $db()->t['attendees'] ) && ! $db()->in_transaction(), 'db down (attend lock): nothing stored, transaction rolled back' );
$db()->fail_lock = true;
$o = wpel_submit( 'reserve', $item );
wpel_check( ! $is_confirm( $o ) && array( $save_item ) === $o['errors'], 'db down (reserve lock): no confirmation, "could not be saved, try again"' );
wpel_check( 0 === $db()->reserved( $item ) && 0 === $db()->reservation_count() && ! $db()->in_transaction(), 'db down (reserve lock): quantity left unchanged, nothing stored, rolled back' );
wpel_check( 10 === WPEL_Data::remaining( WPEL_Data::item( $item ) ), 'db down (reserve lock): still 10 left' );

// The retry after the failure goes through exactly once.
$o = wpel_submit( 'reserve', $item );
wpel_check( $is_confirm( $o ) && 1 === $db()->reservation_count() && 1 === $db()->reserved( $item ), 'retry after a failure: saved once, 1 taken' );
$o = wpel_submit( 'attend', $ev );
wpel_check( $is_confirm( $o ) && 1 === count( $db()->t['attendees'] ), 'retry after a failure (attend): saved once' );

// Saved, but the reply never reached the browser (timeout): the visitor retries.
$o = wpel_submit( 'reserve', $item );
wpel_check( ! $is_confirm( $o ) && array( $msg_item ) === $o['errors'], 'timeout retry (reserve): told they are already signed up, not a false new confirmation' );
wpel_check( 1 === $db()->reservation_count() && 1 === $db()->reserved( $item ), 'timeout retry (reserve): still one reservation, stock taken once' );
$o = wpel_submit( 'attend', $ev );
wpel_check( ! $is_confirm( $o ) && array( $msg_attend ) === $o['errors'] && 1 === count( $db()->t['attendees'] ), 'timeout retry (attend): already signed up, still one row' );

// The reservation row fails to save after stock was taken: stock is given back.
wpel_fresh();
$ev   = $db()->add_event( array( 'rsvp_enabled' => 1, 'rsvp_max' => 4 ) );
$item = $db()->add_item( $ev, 10, 0 );
$db()->fail_insert = array( 'reservations' );
$o = wpel_submit( 'reserve', $item, array( 'wpel_qty' => '3' ) );
wpel_check( ! $is_confirm( $o ) && array( $save_item ) === $o['errors'], 'insert fails (reserve): no confirmation, clear message' );
wpel_check( 0 === $db()->reserved( $item ) && 0 === $db()->reservation_count() && ! $db()->in_transaction(), 'insert fails (reserve): the 3 taken are rolled back, nothing stored' );
$o = wpel_submit( 'reserve', $item, array( 'wpel_qty' => '3' ) );
wpel_check( $is_confirm( $o ) && 3 === $db()->reserved( $item ) && 1 === $db()->reservation_count(), 'insert fails (reserve): the retry saves once' );

// Item + "I'm also attending": the attendance half fails, so neither half is kept.
wpel_fresh();
$ev   = $db()->add_event( array( 'rsvp_enabled' => 1, 'rsvp_max' => 4 ) );
$item = $db()->add_item( $ev, 10, 0 );
$db()->fail_attend_insert = true;
$o = wpel_submit( 'reserve', $item, array( 'wpel_also_attend' => '1', 'wpel_party' => '2' ) );
wpel_check( ! $is_confirm( $o ) && array( $save_item ) === $o['errors'], 'attend half fails: no confirmation, clear message' );
wpel_check( 0 === $db()->reserved( $item ) && 0 === $db()->reservation_count() && 0 === count( $db()->t['attendees'] ) && ! $db()->in_transaction(), 'attend half fails: item stock and both rows rolled back together' );
$o = wpel_submit( 'reserve', $item, array( 'wpel_also_attend' => '1', 'wpel_party' => '2' ) );
wpel_check( $is_confirm( $o ) && 1 === $db()->reservation_count() && 1 === count( $db()->t['attendees'] ) && 1 === $db()->reserved( $item ), 'attend half fails: the retry saves both once' );

// Attend-only insert fails.
wpel_fresh();
$ev = $db()->add_event( array( 'rsvp_enabled' => 1, 'rsvp_max' => 4 ) );
$db()->fail_attend_insert = true;
$o = wpel_submit( 'attend', $ev );
wpel_check( ! $is_confirm( $o ) && array( $save_attend ) === $o['errors'] && 0 === count( $db()->t['attendees'] ) && ! $db()->in_transaction(), 'insert fails (attend): no confirmation, nothing stored, rolled back' );

// A CAPTCHA service that is down or times out (the wpel_*_verify filters).
wpel_fresh();
$ev   = $db()->add_event( array( 'rsvp_enabled' => 1, 'rsvp_max' => 4 ) );
$item = $db()->add_item( $ev, 10, 0 );
$GLOBALS['wpel_t']['filters']['wpel_reserve_verify'] = function () {
	return new WP_Error( 'captcha_down', 'The verification service is not responding. Please try again in a minute.' );
};
$GLOBALS['wpel_t']['filters']['wpel_attend_verify']  = function () {
	return false; // A broken plugin returning neither true nor WP_Error: fail closed.
};
$o = wpel_submit( 'reserve', $item );
wpel_check( ! $is_confirm( $o ) && array( 'The verification service is not responding. Please try again in a minute.' ) === $o['errors'], 'captcha down (reserve): its message shown, no confirmation' );
$o = wpel_submit( 'attend', $ev );
wpel_check( ! $is_confirm( $o ) && array( 'Your sign-up could not be submitted.' ) === $o['errors'], 'captcha broken (attend): fails closed with a generic message' );
wpel_check( 0 === $db()->reservation_count() && 0 === count( $db()->t['attendees'] ) && 0 === $db()->reserved( $item ) && array() === $db()->locks, 'captcha down: nothing stored, no lock taken' );
$GLOBALS['wpel_t']['filters'] = array();
$o = wpel_submit( 'reserve', $item );
wpel_check( $is_confirm( $o ) && 1 === $db()->reservation_count(), 'captcha back up: the retry saves once' );

/* ======================= Field and entry limits, at the boundaries, through the forms. */
// Each refused value: no confirmation, a field error, nothing stored, no stock taken.
$bound = function ( $kind, array $fields, $ok, $label ) use ( $db ) {
	wpel_fresh();
	$ev   = $db()->add_event( array( 'rsvp_enabled' => 1, 'rsvp_max' => 4, 'max_per_reservation' => 5 ) );
	$item = $db()->add_item( $ev, 8, 0 );
	$o    = wpel_submit( $kind, 'attend' === $kind ? $ev : $item, $fields );
	$rows = count( $db()->t['attendees'] ) + $db()->reservation_count();
	if ( $ok ) {
		wpel_check( null !== $o['redirect'] && 1 === $rows, "limit ok ($kind): $label" );
	} else {
		wpel_check( null === $o['redirect'] && count( $o['errors'] ) > 0 && 0 === $rows && 0 === $db()->reserved( $item ) && ! $db()->in_transaction(), "limit refused ($kind): $label" );
	}
	return $o;
};
foreach ( array( 'reserve', 'attend' ) as $k ) {
	// Name: required, 1 to 100 characters (characters, not bytes), no markup.
	$bound( $k, array( 'wpel_name' => str_repeat( 'a', 99 ) ), true, 'name of 99 characters (just below)' );
	$bound( $k, array( 'wpel_name' => str_repeat( 'a', 100 ) ), true, 'name of exactly 100 characters' );
	$bound( $k, array( 'wpel_name' => 'P' ), true, 'name of 1 character' );
	$bound( $k, array( 'wpel_name' => str_repeat( 'a', 101 ) ), false, 'name of 101 characters (not truncated)' );
	$bound( $k, array( 'wpel_name' => str_repeat( 'é', 100 ) ), true, 'name of 100 two-byte characters' );
	$bound( $k, array( 'wpel_name' => '' ), false, 'empty name' );
	$bound( $k, array( 'wpel_name' => '   ' ), false, 'name of spaces only' );
	$bound( $k, array( 'wpel_name' => '<b>Pat</b>' ), false, 'name with markup' );
	$bound( $k, array( 'wpel_name' => array( 'Pat' ) ), false, 'name sent as an array' );
	$bound( $k, array( 'wpel_name' => null ), false, 'name missing' );
	// Email: required by default, at most 100 characters.
	// 64 is the most a mailbox name may hold, so the domain makes up the rest.
	$bound( $k, array( 'wpel_email' => str_repeat( 'a', 64 ) . '@' . str_repeat( 'b', 30 ) . '.com' ), true, 'email of 99 characters (just below)' );
	$bound( $k, array( 'wpel_email' => str_repeat( 'a', 64 ) . '@' . str_repeat( 'b', 31 ) . '.com' ), true, 'email of exactly 100 characters' );
	$bound( $k, array( 'wpel_email' => str_repeat( 'a', 64 ) . '@' . str_repeat( 'b', 32 ) . '.com' ), false, 'email of 101 characters (just above)' );
	$bound( $k, array( 'wpel_email' => 'not-an-address' ), false, 'malformed email' );
	$bound( $k, array( 'wpel_email' => '' ), false, 'empty email while required' );
	$bound( $k, array( 'wpel_email' => array( 'a@b.com' ) ), false, 'email sent as an array' );
	// Phone: required by default, 7 to 15 digits, at most 30 characters.
	$bound( $k, array( 'wpel_phone' => '555-1234' ), true, 'phone of 7 digits (the minimum)' );
	$bound( $k, array( 'wpel_phone' => '555-12345' ), true, 'phone of 8 digits (just above the minimum)' );
	$bound( $k, array( 'wpel_phone' => '+123 456 789 012 34' ), true, 'phone of 14 digits (just below the maximum)' );
	$bound( $k, array( 'wpel_phone' => '555-123' ), false, 'phone of 6 digits' );
	$bound( $k, array( 'wpel_phone' => '+123 456 789 012 345' ), true, 'phone of 15 digits' );
	$bound( $k, array( 'wpel_phone' => '+123 456 789 012 3456' ), false, 'phone of 16 digits' );
	$bound( $k, array( 'wpel_phone' => '555 123 4567 x123456' ), true, 'phone with a 6-digit extension' );
	$bound( $k, array( 'wpel_phone' => '555 123 4567 x1234567' ), false, 'phone with a 7-digit extension' );
	$bound( $k, array( 'wpel_phone' => str_repeat( '5', 31 ) ), false, 'phone of 31 characters' );
	$bound( $k, array( 'wpel_phone' => '555-1234; DROP TABLE' ), false, 'phone with letters' );
	// Consent: exactly "1".
	$bound( $k, array( 'wpel_consent' => '0' ), false, 'consent not ticked' );
	$bound( $k, array( 'wpel_consent' => array( '1' ) ), false, 'consent sent as an array' );
}
// Quantity: 1 to min( per-reservation maximum 5, quantity left 8 ).
$bound( 'reserve', array( 'wpel_qty' => '1' ), true, 'quantity 1' );
$bound( 'reserve', array( 'wpel_qty' => '4' ), true, 'quantity 4 (just below the maximum)' );
$bound( 'reserve', array( 'wpel_qty' => '5' ), true, 'quantity at the per-reservation maximum (5)' );
$bound( 'reserve', array( 'wpel_qty' => ' 2 ' ), true, 'quantity with surrounding spaces (trimmed by design)' );
foreach ( array( '0', '6', '-1', '1.5', '1e3', '0x2', '', '99999999', "2\n" ) as $q ) {
	$bound( 'reserve', array( 'wpel_qty' => $q ), false, 'quantity ' . var_export( $q, true ) );
}
$bound( 'reserve', array( 'wpel_qty' => array( '1' ) ), false, 'quantity sent as an array' );
// Quantity left is the ceiling when it is lower than the per-reservation maximum.
wpel_fresh();
$ev   = $db()->add_event( array( 'max_per_reservation' => 5 ) );
$item = $db()->add_item( $ev, 8, 6 );
$o    = wpel_submit( 'reserve', $item, array( 'wpel_qty' => '3' ) );
wpel_check( null === $o['redirect'] && 6 === $db()->reserved( $item ) && 0 === $db()->reservation_count(), 'limit refused: 3 when only 2 are left' );
$o = wpel_submit( 'reserve', $item, array( 'wpel_qty' => '2' ) );
wpel_check( null !== $o['redirect'] && 8 === $db()->reserved( $item ), 'limit ok: exactly the 2 left' );
$o = wpel_submit( 'reserve', $item, array( 'wpel_qty' => '1', 'wpel_email' => 'late@example.com', 'wpel_phone' => '555-000-3333' ) );
wpel_check( null === $o['redirect'] && 8 === $db()->reserved( $item ), 'limit refused: a full item, never over-reserved' );
// Party size: 1 to the campaign's limit (4).
$bound( 'attend', array( 'wpel_party' => '1' ), true, 'party of 1' );
$bound( 'attend', array( 'wpel_party' => '3' ), true, 'party of 3 (just below the limit)' );
$bound( 'attend', array( 'wpel_party' => '4' ), true, 'party at the limit (4)' );
foreach ( array( '0', '5', '-1', '2.0', '', 'two' ) as $q ) {
	$bound( 'attend', array( 'wpel_party' => $q ), false, 'party ' . var_export( $q, true ) );
}
$bound( 'attend', array( 'wpel_party' => array( '2' ) ), false, 'party sent as an array' );

// Empty selections.
$bound( 'reserve', array( 'wpel_qty' => null ), false, 'no quantity sent at all' );
$bound( 'attend', array( 'wpel_party' => null ), false, 'no party size sent at all' );
$bound( 'reserve', array( 'wpel_also_attend' => '1', 'wpel_party' => '' ), false, '"I\'m also attending" ticked with no number of people' );
$bound( 'reserve', array( 'wpel_also_attend' => '1', 'wpel_party' => null ), false, '"I\'m also attending" ticked, party field missing' );
$bound( 'reserve', array( 'wpel_also_attend' => '1', 'wpel_party' => '5' ), false, '"I\'m also attending" with a party just above the limit' );
$o = $bound( 'reserve', array( 'wpel_also_attend' => '', 'wpel_party' => '99' ), true, 'box unticked: a stray party value is ignored' );
wpel_check( 0 === count( $db()->t['attendees'] ), 'box unticked: no attendance saved' );
$bound( 'reserve', array( 'wpel_also_attend' => 'on' ), true, 'box value other than "1" counts as unticked' );
wpel_check( 0 === count( $db()->t['attendees'] ), 'box value other than "1": no attendance saved' );
foreach ( array( 'wpel_item' => 'reserve', 'wpel_event' => 'attend' ) as $field => $k ) {
	foreach ( array( '', '0', '-1', 'abc', '1 OR 1=1' ) as $bad ) {
		wpel_fresh();
		$ev   = $db()->add_event( array( 'rsvp_enabled' => 1 ) );
		$item = $db()->add_item( $ev, 8, 0 );
		$o    = wpel_submit( $k, 'attend' === $k ? $ev : $item, array( $field => $bad ) );
		wpel_check( null === $o['redirect'] && 0 === count( $db()->t['attendees'] ) + $db()->reservation_count(), "no or bad selection ($field = " . var_export( $bad, true ) . '): refused, nothing stored' );
	}
}

// One place left, then none.
wpel_fresh();
$ev   = $db()->add_event( array( 'max_per_reservation' => 5 ) );
$item = $db()->add_item( $ev, 3, 2 );
wpel_check( 1 === WPEL_Data::remaining( WPEL_Data::item( $item ) ), 'one place left: setup' );
$o = wpel_submit( 'reserve', $item, array( 'wpel_qty' => '2' ) );
wpel_check( null === $o['redirect'] && 2 === $db()->reserved( $item ), 'one place left: 2 refused (just above), nothing taken' );
$o = wpel_submit( 'reserve', $item, array( 'wpel_qty' => '1' ) );
wpel_check( null !== $o['redirect'] && 3 === $db()->reserved( $item ) && 0 === WPEL_Data::remaining( WPEL_Data::item( $item ) ), 'one place left: 1 accepted, now none left' );
$o = wpel_submit( 'reserve', $item, array( 'wpel_qty' => '1' ) );
wpel_check( null === $o['redirect'] && 1 === count( $o['errors'] ) && 3 === $db()->reserved( $item ) && 1 === $db()->reservation_count(), 'no places left: the same person is refused, nothing changes' );
$o = wpel_submit( 'reserve', $item, array( 'wpel_qty' => '1', 'wpel_name' => 'New Person', 'wpel_email' => 'new@example.com', 'wpel_phone' => '555-000-4444' ) );
wpel_check( null === $o['redirect'] && false !== stripos( implode( ' ', $o['errors'] ), 'fully reserved' ) && 3 === $db()->reserved( $item ) && 1 === $db()->reservation_count(), 'no places left: a new person is told it is fully reserved, never over-reserved' );

// One place left and the person who already holds a place retries: the last place stays free for someone else.
wpel_fresh();
$ev   = $db()->add_event( array( 'max_per_reservation' => 5 ) );
$item = $db()->add_item( $ev, 3, 1 );
wpel_submit( 'reserve', $item, array( 'wpel_qty' => '1' ) );
wpel_check( 1 === WPEL_Data::remaining( WPEL_Data::item( $item ) ), 'last place: setup, Pat holds 1, 1 left' );
$o = wpel_submit( 'reserve', $item, array( 'wpel_qty' => '1' ) );
wpel_check( array( $msg_item ) === $o['errors'] && 1 === WPEL_Data::remaining( WPEL_Data::item( $item ) ), 'last place: Pat\'s repeat is refused as a duplicate and the place stays free' );
$o = wpel_submit( 'reserve', $item, array( 'wpel_qty' => '1', 'wpel_name' => 'Sam Roe', 'wpel_email' => 'sam@example.com', 'wpel_phone' => '555-987-6543' ) );
wpel_check( null !== $o['redirect'] && 0 === WPEL_Data::remaining( WPEL_Data::item( $item ) ) && 2 === $db()->reservation_count(), 'last place: someone else takes it' );

// A campaign with no availability at all: closed, or Sign up to Attend switched off.
wpel_fresh();
$closed = $db()->add_event( array( 'status' => 'closed', 'rsvp_enabled' => 1 ) );
$c_item = $db()->add_item( $closed, 5, 0 );
$off    = $db()->add_event( array( 'rsvp_enabled' => 0 ) );
$o1 = wpel_submit( 'reserve', $c_item );
$o2 = wpel_submit( 'attend', $closed );
$o3 = wpel_submit( 'attend', $off );
wpel_check( null === $o1['redirect'] && null === $o2['redirect'] && null === $o3['redirect'], 'no availability: closed campaign and attend switched off refuse every form' );
wpel_check( 0 === count( $db()->t['attendees'] ) && 0 === $db()->reservation_count() && 0 === $db()->reserved( $c_item ), 'no availability: nothing stored, nothing taken' );

// Entries per visitor per hour: exactly the limit goes through, one more is refused.
wpel_fresh( array( 'rate_limit' => 2 ) );
$ev = $db()->add_event( array( 'rsvp_enabled' => 1, 'rsvp_max' => 4 ) );
$o1 = wpel_submit( 'attend', $ev, array( 'wpel_email' => 'a1@example.com', 'wpel_phone' => '555-000-0001' ) );
$o2 = wpel_submit( 'attend', $ev, array( 'wpel_email' => 'a2@example.com', 'wpel_phone' => '555-000-0002' ) );
$o3 = wpel_submit( 'attend', $ev, array( 'wpel_email' => 'a3@example.com', 'wpel_phone' => '555-000-0003' ) );
wpel_check( null !== $o1['redirect'] && null !== $o2['redirect'] && null === $o3['redirect'] && 2 === count( $db()->t['attendees'] ), 'entry limit: 2 per hour accepted, the 3rd refused and not stored' );

/* ================= Round trip: what the visitor typed is exactly what is stored. */
// WordPress adds slashes to $_POST, so the form values are slashed here as a live site would send them.
$slash = function ( array $f ) {
	return array_map(
		function ( $v ) {
			return is_string( $v ) ? addslashes( $v ) : $v;
		},
		$f
	);
};
$res_keys = array( 'id', 'item_id', 'event_id', 'qty', 'name', 'email', 'phone', 'user_id', 'confirmation', 'status', 'consent_at', 'created_at' );
$att_keys = array( 'id', 'event_id', 'party_size', 'name', 'email', 'phone', 'user_id', 'confirmation', 'status', 'consent_at', 'created_at' );
$now      = $GLOBALS['wpel_t']['now'];
$cases    = array(
	'plain'                     => array( array( 'Pat Doe', 'pat@example.com', '(555) 123-4567' ), array( 'Pat Doe', 'pat@example.com', '(555) 123-4567' ) ),
	'apostrophe and accents'    => array( array( "Zoë O'Brien-Ñúñez", 'zoe@example.com', '+44 20 7946 0958' ), array( "Zoë O'Brien-Ñúñez", 'zoe@example.com', '+44 20 7946 0958' ) ),
	'spaces trimmed'            => array( array( "  Pat Doe \t", '  pat@example.com ', ' 555-123-4567 ' ), array( 'Pat Doe', 'pat@example.com', '555-123-4567' ) ),
	'email lower-cased'         => array( array( 'Pat Doe', 'Pat.Doe@Example.COM', '555-123-4567 x12' ), array( 'Pat Doe', 'pat.doe@example.com', '555-123-4567 x12' ) ),
	'longest values kept whole' => array( array( str_repeat( 'é', 100 ), str_repeat( 'a', 64 ) . '@' . str_repeat( 'b', 31 ) . '.com', '+1 (555) 123-4567 ext. 123456' ), array( str_repeat( 'é', 100 ), str_repeat( 'a', 64 ) . '@' . str_repeat( 'b', 31 ) . '.com', '+1 (555) 123-4567 ext. 123456' ) ),
	'control characters removed' => array( array( "Pat\x00 Doe\x07", 'pat@example.com', '555-123-4567' ), array( 'Pat Doe', 'pat@example.com', '555-123-4567' ) ),
);
foreach ( $cases as $label => $case ) {
	list( $in, $want ) = $case;
	$typed             = array( 'wpel_name' => $in[0], 'wpel_email' => $in[1], 'wpel_phone' => $in[2] );

	// Item reservation.
	wpel_fresh();
	$ev   = $db()->add_event( array( 'max_per_reservation' => 5 ) );
	$item = $db()->add_item( $ev, 10, 0 );
	$o    = wpel_submit( 'reserve', $item, $slash( $typed + array( 'wpel_qty' => '3' ) ) );
	$row  = $db()->t['reservations'][1] ?? null;
	wpel_check( null !== $o['redirect'] && 1 === $db()->reservation_count() && null !== $row, "round trip ($label): reservation saved" );
	if ( $row ) {
		wpel_check( $want[0] === $row->name, "round trip ($label): stored name is exactly " . substr( var_export( $want[0], true ), 0, 30 ) );
		wpel_check( $want[1] === $row->email, "round trip ($label): stored email is exactly what was typed (normalised)" );
		wpel_check( $want[2] === $row->phone, "round trip ($label): stored phone is exactly what was typed (trimmed)" );
		wpel_check( WPEL_Util::len( $want[0] ) === WPEL_Util::len( $row->name ) && strlen( $want[1] ) === strlen( $row->email ) && strlen( $want[2] ) === strlen( $row->phone ), "round trip ($label): nothing truncated" );
		wpel_check( $item === $row->item_id && $ev === $row->event_id && 3 === $row->qty && 0 === $row->user_id, "round trip ($label): item, campaign, quantity 3 and visitor (user 0) stored" );
		wpel_check( 'active' === $row->status && $now === $row->consent_at && $now === $row->created_at, "round trip ($label): active, consent and created time recorded" );
		wpel_check( 1 === preg_match( '/\A[A-HJ-NP-Z2-9]{10}\z/', $row->confirmation ), "round trip ($label): 10-character confirmation code" );
		wpel_check( $res_keys === array_keys( get_object_vars( $row ) ), "round trip ($label): no extra column stored" );
		wpel_check( 3 === $db()->reserved( $item ) && 7 === WPEL_Data::remaining( WPEL_Data::item( $item ) ), "round trip ($label): item count matches the stored quantity" );
		$tok = substr( $o['redirect'], strpos( $o['redirect'], 'wpel_done=' ) + 10, 32 );
		$got = WPEL_Reservations::get( (int) get_transient( 'wpel_conf_' . $tok ) );
		wpel_check( $got && $got->confirmation === $row->confirmation && $got->qty === $row->qty, "round trip ($label): the confirmation page reads back the same reservation" );
	}

	// Sign up to Attend.
	wpel_fresh();
	$ev  = $db()->add_event( array( 'rsvp_enabled' => 1, 'rsvp_max' => 4 ) );
	$o   = wpel_submit( 'attend', $ev, $slash( $typed + array( 'wpel_party' => '4' ) ) );
	$row = $db()->t['attendees'][1] ?? null;
	wpel_check( null !== $o['redirect'] && null !== $row, "round trip ($label): attendance saved" );
	if ( $row ) {
		wpel_check( $want[0] === $row->name && $want[1] === $row->email && $want[2] === $row->phone, "round trip ($label): attendee name, email and phone stored exactly" );
		wpel_check( $ev === $row->event_id && 4 === $row->party_size && 0 === $row->user_id && 'active' === $row->status, "round trip ($label): campaign, party of 4, visitor, active" );
		wpel_check( $att_keys === array_keys( get_object_vars( $row ) ), "round trip ($label): no extra attendee column stored" );
		wpel_check( 4 === WPEL_Attendees::headcount( $ev ), "round trip ($label): headcount matches the stored party" );
		$tok = substr( $o['redirect'], strpos( $o['redirect'], 'wpel_attended=' ) + 14, 32 );
		$got = WPEL_Attendees::get( (int) get_transient( 'wpel_aconf_' . $tok ) );
		wpel_check( $got && $got->confirmation === $row->confirmation && 4 === (int) $got->party_size, "round trip ($label): the confirmation page reads back the same sign-up" );
	}
}

// Item + "I'm also attending": both rows carry the same person, each their own code.
wpel_fresh();
$ev   = $db()->add_event( array( 'rsvp_enabled' => 1, 'rsvp_max' => 4 ) );
$item = $db()->add_item( $ev, 10, 0 );
$GLOBALS['wpel_t']['user'] = 21;
$o   = wpel_submit( 'reserve', $item, $slash( array( 'wpel_name' => "Pat O'Doe", 'wpel_also_attend' => '1', 'wpel_party' => '3' ) ) );
$GLOBALS['wpel_t']['user'] = 0;
$r   = $db()->t['reservations'][1] ?? null;
$a   = $db()->t['attendees'][1] ?? null;
wpel_check( null !== $o['redirect'] && $r && $a, 'round trip (also attending): both rows saved' );
if ( $r && $a ) {
	wpel_check( "Pat O'Doe" === $r->name && $r->name === $a->name && $r->email === $a->email && $r->phone === $a->phone, 'round trip (also attending): same name, email and phone in both rows' );
	wpel_check( 21 === (int) $r->user_id && 21 === (int) $a->user_id, 'round trip (also attending): logged-in account stored in both rows' );
	wpel_check( 3 === $a->party_size && 1 === $r->qty && $r->confirmation !== $a->confirmation, 'round trip (also attending): party 3, quantity 1, two different codes' );
}

// Optional fields left blank are stored blank, not guessed.
wpel_fresh( array( 'require_email' => 0, 'require_phone' => 0 ) );
$ev = $db()->add_event( array( 'rsvp_enabled' => 1, 'rsvp_max' => 4 ) );
$o  = wpel_submit( 'attend', $ev, array( 'wpel_email' => '', 'wpel_phone' => '   ' ) );
$a  = $db()->t['attendees'][1] ?? null;
wpel_check( null !== $o['redirect'] && $a && '' === $a->email && '' === $a->phone, 'round trip: optional email and phone left blank are stored as empty' );

// The form's limits match the database columns, so nothing can be cut off on save.
$schema = (string) file_get_contents( WPEL_DIR . 'includes/class-wpel-db.php' );
foreach ( array( 'name' => WPEL_Input::NAME_MAX, 'email' => WPEL_Input::EMAIL_MAX, 'phone' => WPEL_Input::PHONE_MAX ) as $col => $max ) {
	$ok = preg_match_all( '/^\s*' . $col . ' varchar\((\d+)\)/m', $schema, $m ) >= 2 && min( array_map( 'intval', $m[1] ) ) >= $max;
	wpel_check( $ok, "schema: every $col column (varchar " . implode( ', ', $m[1] ) . ") holds the full $max-character form limit" );
}

/* ======================================== Repeats count towards the rate limit. */
wpel_fresh( array( 'rate_limit' => 3 ) );
$ev = $db()->add_event( array( 'rsvp_enabled' => 1, 'rsvp_max' => 4 ) );
wpel_submit( 'attend', $ev );
wpel_submit( 'attend', $ev );
wpel_submit( 'attend', $ev );
$o = wpel_submit( 'attend', $ev );
wpel_check( 1 === count( $o['errors'] ) && false !== strpos( $o['errors'][0], 'Too many sign-ups' ), 'probing: repeated attempts hit the per-visitor rate limit' );

/* ================================================ Public pages hold no PII. */
$read = function ( $rel ) {
	return (string) file_get_contents( WPEL_DIR . $rel );
};
foreach ( array( 'public/views/confirm.php' => '$wpel_res', 'public/views/attend-confirm.php' => '$wpel_att' ) as $view => $var ) {
	$src = $read( $view );
	foreach ( array( '->name', '->email', '->phone', '->user_id' ) as $field ) {
		wpel_check( false === strpos( $src, $var . $field ), "$view never prints $var$field" );
	}
	wpel_check( false === strpos( $src, "'Name'" ), "$view has no Name row" );
}
$list = $read( 'public/views/list.php' ) . $read( 'public/views/summary.php' );
foreach ( array( 'WPEL_Reservations::', 'WPEL_Attendees::report', '->email', '->phone', 'qty_needed' ) as $needle ) {
	wpel_check( false === strpos( $list, $needle ), "public list never uses $needle" );
}
wpel_check( false !== strpos( $read( 'public/views/list.php' ), "'Qty left'" ), 'public list column is "Qty left"' );
wpel_check( false === strpos( $read( 'public/views/reserve.php' ), 'qty_needed' ), 'item form shows only the quantity left' );
foreach ( array( 'public/views/reserve.php', 'public/views/attend.php' ) as $view ) {
	$src = $read( $view );
	wpel_check( false === strpos( $src, 'WPEL_Reservations::' ) && false === strpos( $src, 'WPEL_Attendees::report' ), "$view reads no one else's sign-up" );
}

/* =============================================== Double-click protection. */
$js = $read( 'assets/public.js' );
wpel_check( false !== strpos( $js, "'wpel-form'" ) && false !== strpos( $js, 'preventDefault' ) && false !== strpos( $js, '.disabled = true' ), 'public.js disables Submit and cancels a second submit' );
wpel_check( false === strpos( $js, 'innerHTML' ) && false === strpos( $js, 'location.' ) && false === strpos( $js, 'eval' ), 'public.js builds no HTML and reads nothing from the URL' );
wpel_check( false !== strpos( $read( 'public/class-wpel-public.php' ), "'assets/public.js'" ), 'public.js is enqueued with the list' );
wpel_check( in_array( 'assets/public.js', WPEL_Health_Manifest_Stub::list(), true ), 'public.js is in the health manifest' );

/* ================================================== Who sees personal data. */
wpel_check( array( 'wpel_manage', 'wpel_reports', 'wpel_manage_all' ) === WPEL_DB::ROLE_CAPS['administrator'], 'Administrators hold wpel_reports' );
foreach ( array( 'editor', 'author', 'contributor' ) as $role ) {
	wpel_check( ! in_array( 'wpel_reports', WPEL_DB::ROLE_CAPS[ $role ], true ), "new installs: $role does not get wpel_reports" );
	wpel_check( in_array( 'wpel_manage', WPEL_DB::ROLE_CAPS[ $role ], true ), "new installs: $role still maintains lists" );
}

wpel_done();

/** Reads WPEL_Health::MANIFEST from source, so this test needs no Health class. */
class WPEL_Health_Manifest_Stub {
	public static function list() {
		$src = (string) file_get_contents( WPEL_DIR . 'includes/class-wpel-health.php' );
		preg_match_all( "/'([a-z0-9_\\-\\/.]+)'/i", $src, $m );
		return $m[1];
	}
}
