<?php
/**
 * Campaign owners and the "own campaigns only" setting, against the in-memory
 * database: an Author who tampers with an id cannot read, change, delete or
 * cancel anything in a campaign someone else owns, and cannot hand a campaign
 * to anyone. Administrators and Editors (wpel_manage_all) always can.
 *
 * Run from the plugin folder:  php tools/tests/access-test.php
 *
 * @package WPEventList
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

require __DIR__ . '/bootstrap.php';

/* Users: 5 Author (mine), 9 Author (theirs), 7 Editor, 3 Subscriber. */
$GLOBALS['wpel_users'] = array(
	5 => array( 'Alice Author', array( 'wpel_manage', 'wpel_reports' ) ),
	9 => array( 'Bob Author', array( 'wpel_manage', 'wpel_reports' ) ),
	7 => array( 'Erin Editor', array( 'wpel_manage', 'wpel_reports', 'wpel_manage_all' ) ),
	3 => array( 'Sam Subscriber', array( 'read' ) ),
);
function get_userdata( $id ) {
	$id = (int) $id;
	return isset( $GLOBALS['wpel_users'][ $id ] ) ? (object) array( 'ID' => $id, 'display_name' => $GLOBALS['wpel_users'][ $id ][0] ) : false;
}
function user_can( $user, $cap ) {
	$id = is_object( $user ) ? (int) $user->ID : (int) $user;
	return isset( $GLOBALS['wpel_users'][ $id ] ) && in_array( $cap, $GLOBALS['wpel_users'][ $id ][1], true );
}
function wpel_as( $id ) {
	$GLOBALS['wpel_t']['user'] = $id;
	$GLOBALS['wpel_t']['caps'] = $id && isset( $GLOBALS['wpel_users'][ $id ] ) ? $GLOBALS['wpel_users'][ $id ][1] : array();
}

/** Fresh data: campaign 1 owned by 5, campaign 2 owned by 9, one item and one active reservation each. */
function wpel_world( $restrict ) {
	wpel_reset( array( 'restrict_own' => $restrict ? 1 : 0 ) );
	$db = $GLOBALS['wpdb'];
	$db->add_event( array( 'title' => 'Mine', 'owner_id' => 5 ) );
	$db->add_event( array( 'title' => 'Theirs', 'owner_id' => 9 ) );
	$db->add_item( 1, 10, 2 );
	$db->add_item( 2, 10, 2 );
	foreach ( array( 1 => 1, 2 => 2 ) as $rid => $item ) {
		$db->t['reservations'][ $rid ] = (object) array(
			'id'           => $rid,
			'item_id'      => $item,
			'event_id'     => $item,
			'qty'          => 2,
			'status'       => 'active',
			'confirmation' => 'C' . $rid,
		);
	}
	return $db;
}

function wpel_event_raw( array $over = array() ) {
	return array_merge(
		array(
			'title'       => 'Edited',
			'event_start' => '2026-12-20T17:00',
			'status'      => 'open',
		),
		$over
	);
}

/* -------------------------------------------------- Restricted Author. */
$db = wpel_world( true );
wpel_as( 5 );
wpel_check( WPEL_Access::restricted() && 5 === WPEL_Access::scope(), 'restricted author is scoped to their own id' );
wpel_check( WPEL_Access::can_event( $db->t['events'][1] ), 'author may manage own campaign' );
wpel_check( ! WPEL_Access::can_event( $db->t['events'][2] ), 'author may not manage another owner\'s campaign' );
wpel_check( null === WPEL_Data::own_event( 2 ), 'own_event hides another owner\'s campaign' );
foreach ( array( '2abc', '-2', '2.0', ' 2', '0x2', '+2', '２', array( 2 ), null, true ) as $bad ) {
	wpel_check( null === WPEL_Data::own_event( $bad ), 'tampered id refused: ' . var_export( $bad, true ) );
}
wpel_check( null !== WPEL_Data::own_event( '1' ), 'own campaign found by a clean id' );

$r = WPEL_Data::save_event( 2, wpel_event_raw() );
wpel_check( is_wp_error( $r ) && 'wpel_missing' === $r->get_error_code() && 'Theirs' === $db->t['events'][2]->title, 'author cannot edit another owner\'s campaign' );
$r = WPEL_Data::delete_event( 2 );
wpel_check( is_wp_error( $r ) && isset( $db->t['events'][2] ), 'author cannot delete another owner\'s campaign' );

$items = count( $db->t['items'] );
$r     = WPEL_Data::save_item( 0, array( 'event_id' => '2', 'name' => 'Sneaky', 'qty_needed' => '5' ) );
wpel_check( is_wp_error( $r ) && count( $db->t['items'] ) === $items, 'author cannot add an item to another owner\'s campaign' );
$r = WPEL_Data::save_item( 2, array( 'event_id' => '2', 'name' => 'Sneaky', 'qty_needed' => '5' ) );
wpel_check( is_wp_error( $r ) && 'Item 2' === $db->t['items'][2]->name, 'author cannot edit another owner\'s item' );
$r = WPEL_Data::save_item( 2, array( 'event_id' => '1', 'name' => 'Sneaky', 'qty_needed' => '5' ) );
wpel_check( is_wp_error( $r ) && 'Item 2' === $db->t['items'][2]->name, 'author cannot edit another owner\'s item by naming their own campaign' );
$r = WPEL_Data::delete_item( 2 );
wpel_check( is_wp_error( $r ) && isset( $db->t['items'][2] ), 'author cannot delete another owner\'s item' );

$r = WPEL_Reservations::cancel( 2 );
wpel_check( is_wp_error( $r ) && 'active' === $db->t['reservations'][2]->status && 2 === $db->reserved( 2 ), 'author cannot cancel a reservation in another owner\'s campaign' );
$r = WPEL_Reservations::cancel( 1 );
wpel_check( true === $r && 'cancelled' === $db->t['reservations'][1]->status && 0 === $db->reserved( 1 ), 'author can cancel a reservation in their own campaign' );

$r = WPEL_Data::save_event( 1, wpel_event_raw( array( 'owner_id' => '9' ) ) );
wpel_check( 1 === $r && 5 === (int) $db->t['events'][1]->owner_id, 'author cannot give a campaign away (owner_id ignored)' );
$r = WPEL_Data::save_item( 0, array( 'event_id' => '1', 'name' => 'Pie', 'qty_needed' => '3' ) );
wpel_check( is_int( $r ) && $r > 0, 'author can add an item to their own campaign' );

$r = WPEL_Data::save_event( 0, wpel_event_raw( array( 'title' => 'New one', 'owner_id' => '9' ) ) );
wpel_check( is_int( $r ) && 5 === (int) $db->t['events'][ $r ]->owner_id, 'a new campaign belongs to its creator, whatever owner_id says' );

wpel_as( 0 );
wpel_check( WPEL_Access::NOBODY === WPEL_Access::scope() && ! WPEL_Access::can_event( $db->t['events'][1] ), 'no user while restricted matches no campaign' );

/* ------------------------------------------------------- Setting off. */
$db = wpel_world( false );
wpel_as( 5 );
wpel_check( 0 === WPEL_Access::scope() && WPEL_Access::can_event( $db->t['events'][2] ), 'setting off: author sees every campaign (1.0 behaviour)' );
wpel_check( 2 === WPEL_Data::save_event( 2, wpel_event_raw() ), 'setting off: author may edit any campaign' );
wpel_check( 9 === (int) $db->t['events'][2]->owner_id, 'setting off: owner is still not changed by an author' );

/* ------------------------------------------------------------ Editor. */
$db = wpel_world( true );
wpel_as( 7 );
wpel_check( 0 === WPEL_Access::scope() && WPEL_Access::can_event( $db->t['events'][2] ), 'editor always sees every campaign' );
wpel_check( 2 === WPEL_Data::save_event( 2, wpel_event_raw( array( 'owner_id' => '5' ) ) ) && 5 === (int) $db->t['events'][2]->owner_id, 'editor can reassign a campaign' );
foreach ( array( '3' => 'a subscriber', '99' => 'a missing user', '5 ' => 'a padded id', '-5' => 'a negative id', 'x' => 'text' ) as $bad => $what ) {
	$r = WPEL_Data::save_event( 2, wpel_event_raw( array( 'owner_id' => (string) $bad ) ) );
	wpel_check( is_wp_error( $r ) && 'wpel_owner' === $r->get_error_code() && 5 === (int) $db->t['events'][2]->owner_id, 'editor cannot assign ' . $what );
}
$r = WPEL_Data::save_event( 2, wpel_event_raw( array( 'owner_id' => array( 9 ) ) ) );
wpel_check( is_wp_error( $r ) && 5 === (int) $db->t['events'][2]->owner_id, 'editor: owner_id as an array is refused' );
wpel_check( true === WPEL_Reservations::cancel( 2 ), 'editor can cancel in any campaign' );

wpel_done();
