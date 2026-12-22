<?php
/**
 * Two people, or the same person twice? Sign up to Attend, through the real
 * form handler, with duplicate blocking at its default (on).
 *
 *   Scenario 1  Two different people sign up for the same event: both are
 *               confirmed, each row holds that person's own details.
 *   Scenario 2  The same person signs up again: refused, nothing changes.
 *
 * How "the same person" is decided (WPEL_Duplicates::matches()): a new
 * sign-up matches an active sign-up for the same event when ANY of these is
 * the same. Each one alone is enough; they do not all have to match. The
 * logged-in account does not count (1.8.1): one login may sign up several
 * people, each with their own email and phone.
 *
 *   email   case, a "+tag" and Gmail dots ignored     PAT@Example.com = pat+x@example.com
 *   phone   digits only, country code and extension   (555) 123-4567 = +1 555.123.4567 x9
 *           ignored (last 10 digits)
 *   name    only when "Also treat the same name as the same person" is on (off by default)
 *
 * A blank email or phone never matches anything, and a cancelled sign-up
 * never blocks. More detail, failure and boundary cases: duplicates-test.php.
 *
 * Run from the plugin folder:  php tools/tests/same-person-test.php
 *
 * @package WPEventList
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

require __DIR__ . '/bootstrap.php';
require __DIR__ . '/form-helpers.php';

$already = WPEL_Duplicates::attend_error()->get_error_messages()[0];

$pat = array( 'wpel_name' => 'Pat Doe', 'wpel_email' => 'pat@example.com', 'wpel_phone' => '(555) 123-4567', 'wpel_party' => '2' );
$sam = array( 'wpel_name' => 'Sam Roe', 'wpel_email' => 'sam@example.com', 'wpel_phone' => '(555) 987-6543', 'wpel_party' => '3' );

/** A new event with Sign up to Attend on, and nobody signed up. */
function wpel_new_event() {
	wpel_fresh();
	return $GLOBALS['wpdb']->add_event( array( 'rsvp_enabled' => 1, 'rsvp_max' => 4 ) );
}

/** Active sign-ups for an event. */
function wpel_active( $event_id ) {
	return array_values(
		array_filter(
			$GLOBALS['wpdb']->t['attendees'],
			function ( $r ) use ( $event_id ) {
				return (int) $r->event_id === (int) $event_id && 'active' === $r->status;
			}
		)
	);
}

/** Did the visitor reach the confirmation page? */
function wpel_confirmed( array $o ) {
	return null !== $o['redirect'] && false !== strpos( $o['redirect'], 'wpel_attended=' ) && array() === $o['errors'];
}

/* =====================================================================
 * Scenario 1: two different people sign up for the same event.
 * ================================================================== */
$ev = wpel_new_event();
$o1 = wpel_submit( 'attend', $ev, $pat );
$o2 = wpel_submit( 'attend', $ev, $sam );
$rows = wpel_active( $ev );

wpel_check( wpel_confirmed( $o1 ), 'two people: Pat is confirmed' );
wpel_check( wpel_confirmed( $o2 ), 'two people: Sam is confirmed (Pat signing up first does not block Sam)' );
wpel_check( 2 === count( $rows ), 'two people: two sign-ups stored' );
wpel_check( 5 === WPEL_Attendees::headcount( $ev ), 'two people: headcount is 2 + 3 = 5' );
wpel_check(
	'Pat Doe' === $rows[0]->name && 'pat@example.com' === $rows[0]->email && '(555) 123-4567' === $rows[0]->phone && 2 === $rows[0]->party_size,
	'two people: first row holds exactly Pat\'s details'
);
wpel_check(
	'Sam Roe' === $rows[1]->name && 'sam@example.com' === $rows[1]->email && '(555) 987-6543' === $rows[1]->phone && 3 === $rows[1]->party_size,
	'two people: second row holds exactly Sam\'s details (nothing copied from Pat)'
);
wpel_check( $rows[0]->confirmation !== $rows[1]->confirmation, 'two people: each gets their own confirmation code' );

// Still different people in the edge cases.
$ev = wpel_new_event();
wpel_submit( 'attend', $ev, $pat );
$o = wpel_submit( 'attend', $ev, array( 'wpel_name' => 'Pat Doe', 'wpel_email' => 'pat.doe@work.example', 'wpel_phone' => '(555) 222-3333' ) );
wpel_check( wpel_confirmed( $o ) && 2 === count( wpel_active( $ev ) ), 'two people: same name, different email and phone are two people (name matching off)' );

$ev = wpel_new_event();
$GLOBALS['wpel_t']['options']['wpel_settings']['require_phone'] = 0;
wpel_submit( 'attend', $ev, array( 'wpel_phone' => '' ) + $pat );
$o = wpel_submit( 'attend', $ev, array( 'wpel_phone' => '' ) + $sam );
wpel_check( wpel_confirmed( $o ) && 2 === count( wpel_active( $ev ) ), 'two people: both leave the optional phone blank; blank phones do not match each other' );

$ev = wpel_new_event();
$GLOBALS['wpel_t']['options']['wpel_settings']['require_email'] = 0;
wpel_submit( 'attend', $ev, array( 'wpel_email' => '' ) + $pat );
$o = wpel_submit( 'attend', $ev, array( 'wpel_email' => '' ) + $sam );
wpel_check( wpel_confirmed( $o ) && 2 === count( wpel_active( $ev ) ), 'two people: both leave the optional email blank; blank emails do not match each other' );

$ev = wpel_new_event();
$GLOBALS['wpel_t']['user'] = 31;
wpel_submit( 'attend', $ev, $pat );
$GLOBALS['wpel_t']['user'] = 32;
$o = wpel_submit( 'attend', $ev, $sam );
$GLOBALS['wpel_t']['user'] = 0;
wpel_check( wpel_confirmed( $o ) && 2 === count( wpel_active( $ev ) ), 'two people: two logged-in accounts with their own details' );

// Bill's report: logged in to WordPress (as an administrator testing the form),
// sign up once, then sign up again with completely new details.
$ev = wpel_new_event();
$GLOBALS['wpel_t']['user'] = 1;
wpel_submit( 'attend', $ev, $pat );
$o = wpel_submit( 'attend', $ev, array( 'wpel_name' => 'Brand New', 'wpel_email' => 'brand.new@example.org', 'wpel_phone' => '(555) 765-4321' ) );
$GLOBALS['wpel_t']['user'] = 0;
wpel_check( wpel_confirmed( $o ) && 2 === count( wpel_active( $ev ) ), 'two people, same login: new name, email and phone are confirmed (regression for "said I was already signed up")' );

$ev    = wpel_new_event();
$other = $GLOBALS['wpdb']->add_event( array( 'rsvp_enabled' => 1, 'rsvp_max' => 4, 'title' => 'Angel Tree' ) );
wpel_submit( 'attend', $ev, $pat );
$o = wpel_submit( 'attend', $other, $pat );
wpel_check( wpel_confirmed( $o ) && 1 === count( wpel_active( $ev ) ) && 1 === count( wpel_active( $other ) ), 'different events: the same person may attend two different events' );

/* =====================================================================
 * Scenario 2: the same person signs up for the same event again.
 * Each case: Pat signs up, then submits again with the details shown.
 * ================================================================== */
$same = array(
	'identical details'                          => $pat,
	'same email and phone, new party size'       => array( 'wpel_party' => '4' ) + $pat,
	'same email, different phone'                => array( 'wpel_phone' => '(555) 444-5555' ) + $pat,
	'same phone, different email'                => array( 'wpel_email' => 'pat.doe@work.example' ) + $pat,
	'same email in capitals with a +tag'         => array( 'wpel_email' => 'PAT+church@EXAMPLE.com', 'wpel_phone' => '(555) 444-5555' ) + $pat,
	'same phone written another way'             => array( 'wpel_email' => 'pat.doe@work.example', 'wpel_phone' => '+1 555.123.4567 x22' ) + $pat,
	'different name, same email and phone'       => array( 'wpel_name' => 'Patricia Doe' ) + $pat,
	'email of one, phone of the other (both on file)' => array( 'wpel_name' => 'Pat Doe', 'wpel_email' => 'pat@example.com', 'wpel_phone' => '(555) 987-6543' ),
);
foreach ( $same as $label => $again ) {
	$ev = wpel_new_event();
	wpel_submit( 'attend', $ev, $pat );
	if ( 'email of one, phone of the other (both on file)' === $label ) {
		wpel_submit( 'attend', $ev, $sam ); // Sam is also on the list.
	}
	$data   = function () {
		$t = $GLOBALS['wpdb']->t;
		unset( $t['audit'] ); // The refusal is logged; every data table must stay the same.
		return serialize( $t );
	};
	$before = $data();
	$head   = WPEL_Attendees::headcount( $ev );
	$o      = wpel_submit( 'attend', $ev, $again );

	wpel_check( null === $o['redirect'], "same person ($label): no confirmation page" );
	wpel_check( array( $already ) === $o['errors'], "same person ($label): told \"already signed up\"" );
	wpel_check( $data() === $before, "same person ($label): no sign-up added, the first one unchanged" );
	wpel_check( $head === WPEL_Attendees::headcount( $ev ), "same person ($label): headcount unchanged" );
}

// The message never says which detail matched, so it cannot be used to look people up.
foreach ( array( 'email', 'phone', 'name', 'Pat', 'pat@', '555' ) as $word ) {
	wpel_check( false === stripos( $already, $word ), "same person: the message does not mention \"$word\"" );
}

// Same logged-in account: email and phone still decide (1.8.1). Matching the
// account would refuse an organiser or family member who signs up several
// people from one login, and anyone testing while logged in to WordPress.
$ev = wpel_new_event();
$GLOBALS['wpel_t']['user'] = 31;
wpel_submit( 'attend', $ev, $pat );
$o_new  = wpel_submit( 'attend', $ev, $sam );
$o_same = wpel_submit( 'attend', $ev, array( 'wpel_party' => '1' ) + $pat );
$GLOBALS['wpel_t']['user'] = 0;
wpel_check( wpel_confirmed( $o_new ) && 2 === count( wpel_active( $ev ) ), 'one login, new details: a second person is signed up, not "already signed up" (bug fixed in 1.8.1)' );
wpel_check( 31 === (int) wpel_active( $ev )[1]->user_id, 'one login, new details: the row still records which account submitted it' );
wpel_check( array( $already ) === $o_same['errors'] && 2 === count( wpel_active( $ev ) ), 'one login, Pat\'s details again: refused by email and phone' );

// Once the organiser cancels Pat's sign-up, Pat may sign up again.
$ev = wpel_new_event();
wpel_submit( 'attend', $ev, $pat );
$GLOBALS['wpel_t']['caps'] = array( 'wpel_manage', 'wpel_reports', 'wpel_manage_all' );
$GLOBALS['wpel_t']['user'] = 1;
$cancelled                 = WPEL_Attendees::cancel( 1 );
$GLOBALS['wpel_t']['caps'] = array();
$GLOBALS['wpel_t']['user'] = 0;
$o = wpel_submit( 'attend', $ev, $pat );
wpel_check( true === $cancelled && wpel_confirmed( $o ) && 1 === count( wpel_active( $ev ) ), 'same person: after a cancellation, signing up again works (one active sign-up)' );

// The same rule applies to items: once per item, but different items are fine.
wpel_fresh();
$ev = $GLOBALS['wpdb']->add_event();
$i1 = $GLOBALS['wpdb']->add_item( $ev, 10, 0 );
$i2 = $GLOBALS['wpdb']->add_item( $ev, 10, 0 );
$item = array_diff_key( $pat, array( 'wpel_party' => 1 ) );
wpel_submit( 'reserve', $i1, $item );
$o_same  = wpel_submit( 'reserve', $i1, array( 'wpel_phone' => '(555) 444-5555' ) + $item );
$o_other = wpel_submit( 'reserve', $i2, $item );
$o_sam   = wpel_submit( 'reserve', $i1, array_diff_key( $sam, array( 'wpel_party' => 1 ) ) );
wpel_check( null === $o_same['redirect'] && 1 === $GLOBALS['wpdb']->reserved( $i1 ) - ( null !== $o_sam['redirect'] ? 1 : 0 ), 'items: the same person (same email) cannot sign up for the same item twice' );
wpel_check( null !== $o_other['redirect'] && 1 === $GLOBALS['wpdb']->reserved( $i2 ), 'items: the same person may sign up for a different item' );
wpel_check( null !== $o_sam['redirect'] && 2 === $GLOBALS['wpdb']->reserved( $i1 ), 'items: a different person may sign up for the same item' );

/* =====================================================================
 * The rule itself, one detail at a time (WPEL_Duplicates::matches()).
 * ================================================================== */
$on_file = array( (object) array( 'name' => 'Pat Doe', 'email' => 'pat@example.com', 'phone' => '(555) 123-4567', 'user_id' => 0 ) );
$rule    = array(
	// email same?, phone same?, expected "same person"
	array( 'pat@example.com', '(555) 123-4567', true, 'email same, phone same' ),
	array( 'pat@example.com', '(555) 444-5555', true, 'email same, phone different' ),
	array( 'other@example.com', '(555) 123-4567', true, 'email different, phone same' ),
	array( 'other@example.com', '(555) 444-5555', false, 'email different, phone different' ),
	array( '', '', false, 'email and phone both blank' ),
	array( 'pat@example.com', '', true, 'email same, phone blank' ),
	array( '', '555-123-4567', true, 'email blank, phone same' ),
);
foreach ( $rule as $r ) {
	$got = WPEL_Duplicates::matches( $on_file, array( 'name' => 'Pat Doe', 'email' => $r[0], 'phone' => $r[1] ), false );
	wpel_check( $r[2] === $got, 'rule: ' . $r[3] . ' => ' . ( $r[2] ? 'same person' : 'different person' ) );
}

/* =====================================================================
 * Scenario 3 (1.8.2): the same visitor signs up again with NEW details.
 * Not refused (it may be a family or office sharing a connection), but a
 * "possible_repeat" entry goes to the event log for staff to check.
 * ================================================================== */
$repeats = function () {
	return array_values(
		array_filter(
			wpel_audit_entries(),
			function ( $e ) {
				return 'possible_repeat' === $e[0];
			}
		)
	);
};

// Same connection (not logged in), new email and phone.
$ev = wpel_new_event();
$_SERVER['REMOTE_ADDR'] = '203.0.113.9';
wpel_submit( 'attend', $ev, $pat );
wpel_check( array() === $repeats(), 'repeat flag: a first sign-up is not flagged' );
$o = wpel_submit( 'attend', $ev, $sam ); // wpel_submit() always posts from 203.0.113.9.
$flags = $repeats();
wpel_check( wpel_confirmed( $o ) && 2 === count( wpel_active( $ev ) ), 'repeat flag: same connection, new details is still signed up (never blocked)' );
wpel_check( 1 === count( $flags ), 'repeat flag: one "possible_repeat" entry logged' );
wpel_check( isset( $flags[0] ) && 'attendee' === $flags[0][1] && 2 === (int) $flags[0][2], 'repeat flag: the entry points at the new sign-up (#2)' );
wpel_check( isset( $flags[0] ) && false !== strpos( $flags[0][3], "event $ev" ) && false !== strpos( $flags[0][3], 'attendee 1' ), 'repeat flag: the entry names the event and the earlier sign-up (#1)' );
$blob = serialize( wpel_audit_entries() ) . serialize( $GLOBALS['wpel_t']['transients'] );
foreach ( array( 'Pat', 'Sam', 'pat@example.com', 'sam@example.com', '555', '203.0.113.9' ) as $secret ) {
	wpel_check( false === strpos( $blob, $secret ), "repeat flag: neither the log nor the stored keys hold \"$secret\"" );
}

// A third sign-up from the same connection is flagged against the second.
wpel_submit( 'attend', $ev, array( 'wpel_name' => 'Lee Poe', 'wpel_email' => 'lee@example.com', 'wpel_phone' => '(555) 111-2222' ) );
$flags = $repeats();
wpel_check( 2 === count( $flags ) && false !== strpos( $flags[1][3], 'attendee 2' ), 'repeat flag: a third sign-up is flagged against the second' );

// Same login (an organiser signing up family): allowed, flagged.
$ev = wpel_new_event();
$GLOBALS['wpel_t']['user'] = 31;
wpel_submit( 'attend', $ev, $pat );
$_SERVER['REMOTE_ADDR'] = '198.51.100.7';
$o = wpel_submit( 'attend', $ev, $sam );
$GLOBALS['wpel_t']['user'] = 0;
wpel_check( wpel_confirmed( $o ) && 1 === count( $repeats() ), 'repeat flag: same login, new details: allowed and flagged' );

// Different visitors: not flagged.
$ev = wpel_new_event();
$o1 = wpel_submit( 'attend', $ev, $pat );
$GLOBALS['wpel_t']['user'] = 41; // A different visitor: logged in as someone else.
$o2 = wpel_submit( 'attend', $ev, $sam );
$GLOBALS['wpel_t']['user'] = 0;
wpel_check( wpel_confirmed( $o1 ) && wpel_confirmed( $o2 ) && array() === $repeats(), 'repeat flag: two different visitors are not flagged' );

// Same visitor, different event: not flagged.
$ev    = wpel_new_event();
$other = $GLOBALS['wpdb']->add_event( array( 'rsvp_enabled' => 1, 'rsvp_max' => 4 ) );
wpel_submit( 'attend', $ev, $pat );
wpel_submit( 'attend', $other, $sam );
wpel_check( array() === $repeats(), 'repeat flag: the same visitor at a different event is not flagged' );

// A refused duplicate is not also flagged (it was blocked, nothing new saved).
$ev = wpel_new_event();
wpel_submit( 'attend', $ev, $pat );
wpel_submit( 'attend', $ev, $pat );
wpel_check( array() === $repeats() && 1 === count( wpel_active( $ev ) ), 'repeat flag: a blocked duplicate is not flagged as well' );

// Items: same visitor, same item, new details: allowed and flagged; another item: not flagged.
wpel_fresh();
$ev = $GLOBALS['wpdb']->add_event();
$i1 = $GLOBALS['wpdb']->add_item( $ev, 10, 0 );
$i2 = $GLOBALS['wpdb']->add_item( $ev, 10, 0 );
$p  = array_diff_key( $pat, array( 'wpel_party' => 1 ) );
$s2 = array_diff_key( $sam, array( 'wpel_party' => 1 ) );
wpel_submit( 'reserve', $i1, $p );
wpel_submit( 'reserve', $i2, $s2 );
wpel_check( array() === $repeats(), 'repeat flag: one visitor signing up for two different items is not flagged' );
$o = wpel_submit( 'reserve', $i1, $s2 );
$flags = $repeats();
wpel_check( null !== $o['redirect'] && 2 === $GLOBALS['wpdb']->reserved( $i1 ) && 1 === count( $flags ) && 'reservation' === $flags[0][1], 'repeat flag: same item, new details: allowed and flagged against the reservation' );

// Blocking switched off in Settings: no flags either.
wpel_fresh( array( 'block_duplicates' => 0 ) );
$ev = $GLOBALS['wpdb']->add_event( array( 'rsvp_enabled' => 1, 'rsvp_max' => 4 ) );
wpel_submit( 'attend', $ev, $pat );
wpel_submit( 'attend', $ev, $sam );
wpel_check( array() === $repeats(), 'repeat flag: off when duplicate blocking is off' );

// Flood: at most WPEL_Audit::FLOOD_LIMIT flags per visitor per hour.
wpel_fresh();
$ev = $GLOBALS['wpdb']->add_event( array( 'rsvp_enabled' => 1, 'rsvp_max' => 4 ) );
for ( $n = 0; $n < 15; $n++ ) {
	wpel_submit( 'attend', $ev, array( 'wpel_name' => 'Guest ' . chr( 65 + $n ), 'wpel_email' => "g$n@example.com", 'wpel_phone' => sprintf( '(555) 300-%04d', $n ) ) );
}
wpel_check( WPEL_Audit::FLOOD_LIMIT === count( $repeats() ), 'repeat flag: capped at ' . WPEL_Audit::FLOOD_LIMIT . ' entries per visitor per hour' );

wpel_done();
