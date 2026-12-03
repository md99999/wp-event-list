<?php
/**
 * Audit log of admin changes and reservations. No IP addresses are stored.
 *
 * @package WPEventList
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPEL_Audit {

	public static function log( $action, $object_type = '', $object_id = 0, $details = '' ) {
		global $wpdb;
		$ok = $wpdb->insert(
			WPEL_DB::table( 'audit' ),
			array(
				'created_at'  => WPEL_Util::now(),
				'user_id'     => get_current_user_id(),
				'action'      => substr( sanitize_key( $action ), 0, 32 ),
				'object_type' => substr( sanitize_key( $object_type ), 0, 20 ),
				'object_id'   => (int) $object_id,
				'details'     => WPEL_Util::cap( sanitize_text_field( (string) $details ), 1000 ),
			),
			array( '%s', '%d', '%s', '%s', '%d', '%s' )
		);
		if ( false === $ok ) {
			// Never silent, never leaking: the action name only, no details or database error text.
			error_log( 'WP Event List: could not write an audit log entry (action: ' . substr( sanitize_key( $action ), 0, 32 ) . ').' ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
		}
	}

	public static function recent( $limit = 100 ) {
		global $wpdb;
		$t = WPEL_DB::table( 'audit' );
		return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $t ORDER BY id DESC LIMIT %d", max( 1, min( 500, (int) $limit ) ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}
}
