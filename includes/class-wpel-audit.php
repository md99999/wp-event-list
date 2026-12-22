<?php
/**
 * Audit log (the "event log"): every change to the plugin's data or settings,
 * every sign-up, cancellation and export, and refused or failed attempts.
 *
 * Append only: the plugin has no code that edits or deletes an entry (the
 * table goes only when "Delete all data on uninstall" is on). Entries hold
 * fixed text, record ids, campaign and item names and setting values; never a
 * visitor's name, email address, phone number or IP address, and never
 * database error text.
 *
 * Where a change runs in a transaction, its entry is written inside the same
 * transaction, so the change and its entry are saved together or not at all.
 *
 * @package WPEventList
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPEL_Audit {

	/** Most entries of one kind log_capped() writes per user or visitor per hour. */
	const FLOOD_LIMIT = 10;

	/** Longest value written out by changes(); anything longer is only named. */
	const VALUE_MAX = 60;

	/** @return bool False when the entry could not be written (reported in the PHP error log). */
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
			return false;
		}
		return true;
	}

	/**
	 * Log something a visitor can trigger over and over (a refused request),
	 * at most FLOOD_LIMIT times per person per hour, so it cannot fill the log.
	 */
	public static function log_capped( $action, $object_type = '', $object_id = 0, $details = '' ) {
		if ( ! WPEL_Util::rate_limited( 'log_' . $action, self::FLOOD_LIMIT, HOUR_IN_SECONDS ) ) {
			self::log( $action, $object_type, $object_id, $details );
		}
	}

	/**
	 * Log a change that was valid but that the database did not save. Other
	 * errors (a refused field, a closed campaign) are not logged here.
	 *
	 * @param mixed  $err  Result from the data layer.
	 * @param string $what Which action failed (fixed text from the caller).
	 */
	public static function log_failure( $err, $what, $object_type = '', $object_id = 0 ) {
		if ( is_wp_error( $err ) && in_array( 'wpel_db', $err->get_error_codes(), true ) ) {
			self::log_capped( 'save_failed', $object_type, $object_id, 'Database error, nothing saved: ' . $what );
		}
	}

	/**
	 * Which fields a save changed, for the details column: "status: open ->
	 * closed; description changed". Long values are named, not copied.
	 *
	 * @param object|array $before Stored row or settings.
	 * @param array        $after  New values, by field name.
	 * @return string
	 */
	public static function changes( $before, array $after ) {
		$before = (array) $before;
		$out    = array();
		foreach ( $after as $field => $new ) {
			if ( in_array( $field, array( 'updated_at', 'updated_by' ), true ) ) {
				continue;
			}
			$old = isset( $before[ $field ] ) ? (string) $before[ $field ] : '';
			$new = (string) $new;
			if ( $old === $new ) {
				continue;
			}
			if ( WPEL_Util::len( $old ) > self::VALUE_MAX || WPEL_Util::len( $new ) > self::VALUE_MAX ) {
				$out[] = $field . ' changed';
			} else {
				$out[] = $field . ': ' . ( '' === $old ? '(blank)' : $old ) . ' -> ' . ( '' === $new ? '(blank)' : $new );
			}
		}
		return $out ? implode( '; ', $out ) : 'no field changed';
	}

	/** Latest entries, newest first. Administrators only. */
	public static function recent( $limit = 100 ) {
		if ( true !== WPEL_Access::check( 'manage_options' ) ) {
			return array();
		}
		global $wpdb;
		$t = WPEL_DB::table( 'audit' );
		return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $t ORDER BY id DESC LIMIT %d", max( 1, min( 500, (int) $limit ) ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}
}
