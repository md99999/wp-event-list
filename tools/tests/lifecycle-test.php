<?php
/**
 * Archive, restore, permanent delete and item reordering, against the
 * in-memory database, including tampered ids and requests from users who
 * may not do them.
 *
 * Run from the plugin folder:  php tools/tests/lifecycle-test.php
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

/** Campaign 1 (owner 5): items 1-3, reservations on 1 and 2. Campaign 2 (owner 9): item 4, one reservation. */
function wpel_world( $restrict = 0 ) {
	wpel_reset( array( 'restrict_own' => $restrict ) );
	$db = $GLOBALS['wpdb'];
	$db->add_event( array( 'title' => 'Angel Tree', 'owner_id' => 5 ) );
	$db->add_event( array( 'title' => 'Bake Sale', 'owner_id' => 9 ) );
	foreach ( array( 1, 1, 1, 2 ) as $n => $ev ) {
		$id                              = $db->add_item( $ev, 10, 1 );
		$db->t['items'][ $id ]->sort_order = $n + 1;
	}
	foreach ( array( 1 => 1, 2 => 2, 3 => 4 ) as $rid => $item ) {
		$db->t['reservations'][ $rid ] = (object) array(
			'id'           => $rid,
			'item_id'      => $item,
			'event_id'     => $db->t['items'][ $item ]->event_id,
			'qty'          => 1,
			'status'       => 'active',
			'name'         => 'Person ' . $rid,
			'email'        => 'p' . $rid . '@example.com',
			'confirmation' => 'C' . $rid,
		);
	}
	return $db;
}
function wpel_sorts( $db, array $ids ) {
	return array_map(
		function ( $id ) use ( $db ) {
			return (int) $db->t['items'][ $id ]->sort_order;
		},
		$ids
	);
}

/* ------------------------------------------------------------ Archive. */
$db = wpel_world( 1 );
wpel_as( 5, $author );
wpel_check( true === WPEL_Data::set_archived( 1, true ) && 'archived' === $db->t['events'][1]->status, 'owner archives own campaign' );
wpel_check( 3 === count( array_filter( $db->t['items'], function ( $i ) { return 1 === $i->event_id; } ) ) && 2 === count( array_filter( $db->t['reservations'], function ( $r ) { return 1 === $r->event_id; } ) ), 'archiving keeps items and reservations' );
wpel_check( true === WPEL_Data::set_archived( 1, true ), 'archiving twice is harmless' );
$r = WPEL_Data::set_archived( 2, true );
wpel_check( is_wp_error( $r ) && 'open' === $db->t['events'][2]->status, 'restricted author cannot archive another owner\'s campaign' );
foreach ( array( '2abc', '-2', '2.0', array( 2 ), '' ) as $bad ) {
	$r = WPEL_Data::set_archived( $bad, true );
	wpel_check( is_wp_error( $r ) && 'open' === $db->t['events'][2]->status, 'archive refuses tampered id ' . var_export( $bad, true ) );
}
wpel_check( true === WPEL_Data::set_archived( 1, false ) && 'closed' === $db->t['events'][1]->status, 'restore brings it back as Closed, not Open' );
wpel_check( WPEL_Data::window( $db->t['events'][1] ) === 'closed', 'an archived or restored campaign takes no reservations until reopened' );

/* --------------------------------------------------- Permanent delete. */
$db = wpel_world();
wpel_as( 9, $author );
WPEL_Data::set_archived( 2, true );
$r = WPEL_Data::purge_event( 2, true, 'DELETE' );
wpel_check( is_wp_error( $r ) && 'wpel_cap' === $r->get_error_code() && isset( $db->t['events'][2] ), 'only Administrators can delete permanently (owner refused)' );
wpel_as( 1, $admin );
$r = WPEL_Data::purge_event( 1, true, 'DELETE' );
wpel_check( is_wp_error( $r ) && 'wpel_not_archived' === $r->get_error_code() && isset( $db->t['events'][1] ), 'a campaign must be archived first' );
foreach ( array( array( false, 'DELETE' ), array( true, '' ), array( true, 'delete' ), array( true, 'DELETE NOW' ), array( true, array( 'DELETE' ) ) ) as $try ) {
	$r = WPEL_Data::purge_event( 2, $try[0], $try[1] );
	wpel_check( is_wp_error( $r ) && 'wpel_confirm' === $r->get_error_code() && isset( $db->t['events'][2], $db->t['items'][4], $db->t['reservations'][3] ), 'delete refused without the tick and DELETE: ' . var_export( $try, true ) );
}
foreach ( array( '2abc', '-2', ' 2', array( 2 ) ) as $bad ) {
	$r = WPEL_Data::purge_event( $bad, true, 'DELETE' );
	wpel_check( is_wp_error( $r ) && isset( $db->t['events'][2] ), 'delete refuses tampered id ' . var_export( $bad, true ) );
}
$r = WPEL_Data::purge_event( '2', true, ' DELETE ' );
wpel_check( is_array( $r ) && 1 === $r['items'] && 1 === $r['reservations'], 'archived campaign deleted permanently, counts reported' );
wpel_check( ! isset( $db->t['events'][2] ) && ! isset( $db->t['items'][4] ) && ! isset( $db->t['reservations'][3] ), 'campaign, items and reservations (personal data) are gone' );
wpel_check( isset( $db->t['events'][1] ) && 3 === count( $db->t['items'] ) && 2 === count( $db->t['reservations'] ), 'the other campaign is untouched' );
$log = wpel_audit_entries();
$log = end( $log );
wpel_check( 'event_purge' === $log[0] && false === strpos( $log[3], '@' ) && false === strpos( $log[3], 'Person' ), 'audit records the delete without personal data' );
$db->fail_insert = array();
WPEL_Data::set_archived( 1, true );
$db2 = $db;
$GLOBALS['wpdb'] = new class() extends WPEL_Test_WPDB {
	public function delete( $table, array $where, $formats = null ) {
		return 'wp_wpel_events' === $table ? false : parent::delete( $table, $where, $formats );
	}
};
$GLOBALS['wpdb']->t = $db2->t;
$r = WPEL_Data::purge_event( 1, true, 'DELETE' );
wpel_check( is_wp_error( $r ) && isset( $GLOBALS['wpdb']->t['events'][1] ) && 2 === count( $GLOBALS['wpdb']->t['reservations'] ) && 3 === count( $GLOBALS['wpdb']->t['items'] ), 'a failed delete rolls back: nothing removed' );

/* -------------------------------------------------------------- Reorder. */
$db = wpel_world( 1 );
wpel_as( 5, $author );
wpel_check( true === WPEL_Data::reorder_items( 1, array( '3', '1', '2' ) ) && array( 2, 3, 1 ) === wpel_sorts( $db, array( 1, 2, 3 ) ), 'reorder saves the new order in one request' );
$bad_orders = array(
	'missing item'              => array( '3', '1' ),
	'another campaign\'s item'  => array( '3', '1', '2', '4' ),
	'swap in a foreign item'    => array( '3', '1', '4' ),
	'repeated id'               => array( '3', '3', '1' ),
	'text id'                   => array( '3abc', '1', '2' ),
	'negative id'               => array( '-3', '1', '2' ),
	'decimal id'                => array( '3.0', '1', '2' ),
	'nested array'              => array( array( '3' ), '1', '2' ),
	'empty'                     => array(),
	'unknown id'                => array( '3', '1', '99' ),
);
foreach ( $bad_orders as $what => $order ) {
	$r = WPEL_Data::reorder_items( 1, $order );
	wpel_check( is_wp_error( $r ) && array( 2, 3, 1 ) === wpel_sorts( $db, array( 1, 2, 3 ) ) && 4 === (int) $db->t['items'][4]->sort_order, 'reorder refused: ' . $what );
}
$r = WPEL_Data::reorder_items( 1, 'not an array' );
wpel_check( is_wp_error( $r ), 'reorder refused: not an array' );
$r = WPEL_Data::reorder_items( 1, array_fill( 0, WPEL_Data::REORDER_MAX + 1, '1' ) );
wpel_check( is_wp_error( $r ), 'reorder refused: more ids than allowed' );
$r = WPEL_Data::reorder_items( 2, array( '4' ) );
wpel_check( is_wp_error( $r ) && 4 === (int) $db->t['items'][4]->sort_order, 'restricted author cannot reorder another owner\'s campaign' );
$r = WPEL_Data::reorder_items( '1abc', array( '1', '2', '3' ) );
wpel_check( is_wp_error( $r ), 'reorder refuses a tampered campaign id' );
wpel_as( 7, $admin );
wpel_check( true === WPEL_Data::reorder_items( 2, array( '4' ) ) && 1 === (int) $db->t['items'][4]->sort_order, 'administrator can reorder any campaign' );

/* ------------------------------------------------------------ Duplicate. */
$db = wpel_world( 1 );
$db->t['events'][1]->signup_close = '2026-12-19 17:00:00';
$db->t['events'][1]->info_url     = 'https://example.org/angel.pdf';
wpel_as( 5, $author );
$res_before = count( $db->t['reservations'] );
$new        = WPEL_Data::duplicate_event( 1 );
$copy       = is_int( $new ) ? $db->t['events'][ $new ] : null;
wpel_check( $copy && 'Angel Tree (copy)' === $copy->title && 'closed' === $copy->status && 5 === $copy->owner_id, 'duplicate makes a Closed copy owned by the user' );
wpel_check( $copy && 'https://example.org/angel.pdf' === $copy->info_url && ! isset( $copy->signup_close ), 'duplicate keeps the details and clears the old sign-up times' );
$copied = array_values( array_filter( $db->t['items'], function ( $i ) use ( $new ) { return $i->event_id === $new; } ) );
wpel_check( 3 === count( $copied ) && array( 0, 0, 0 ) === array_map( function ( $i ) { return $i->qty_reserved; }, $copied ) && array( 10, 10, 10 ) === array_map( function ( $i ) { return $i->qty_needed; }, $copied ), 'items copied with reserved counts reset to 0' );
wpel_check( count( $db->t['reservations'] ) === $res_before && 1 === $db->t['items'][1]->qty_reserved, 'no reservations copied; the original is unchanged' );
$n = count( $db->t['events'] );
$r = WPEL_Data::duplicate_event( 2 );
wpel_check( is_wp_error( $r ) && count( $db->t['events'] ) === $n, 'restricted author cannot duplicate another owner\'s campaign' );
foreach ( array( '1abc', '-1', array( 1 ), '' ) as $bad ) {
	$n = count( $db->t['events'] );
	$r = WPEL_Data::duplicate_event( $bad );
	wpel_check( is_wp_error( $r ) && count( $db->t['events'] ) === $n, 'duplicate refuses tampered id ' . var_export( $bad, true ) );
}
$n               = count( $db->t['events'] );
$db->fail_insert = array( 'items' );
$r               = WPEL_Data::duplicate_event( 1 );
wpel_check( is_wp_error( $r ) && count( $db->t['events'] ) === $n, 'a failed item copy rolls the whole duplicate back' );

wpel_done();
