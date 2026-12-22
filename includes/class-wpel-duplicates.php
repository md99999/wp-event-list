<?php
/**
 * Duplicate sign-up protection (1.6.0).
 *
 * One person may hold one active Sign up to Attend per campaign, and one
 * active reservation per item (they may still sign up for different items).
 * "The same person" means any one of these matches an active row:
 *
 *   - the same email address (case-insensitive; a "+tag" and, for Gmail,
 *     dots in the local part are ignored, so aliases do not slip through)
 *   - the same phone number (digits only, extension ignored, last 10 digits,
 *     so "+1 (555) 123-4567" and "555.123.4567" match)
 *   - the same name (case and spacing ignored), only when the "Match on name"
 *     setting is on. Off by default: matching on name alone would let anyone
 *     find out whether a named person signed up, by trying to sign up as them.
 *
 * The logged-in account is deliberately not a match (1.8.1). One login may
 * sign up several people (an organiser, a parent, an administrator testing
 * the form), each with their own email and phone; matching the account
 * refused all but the first with "already signed up".
 *
 * Blank details never match. Cancelled rows never block.
 *
 * Concurrency: the caller holds the campaign row locked (lock_event(), SELECT
 * ... FOR UPDATE inside its transaction) before calling the *_exists checks and
 * inserting, so two identical submissions at the same instant are serialised:
 * the second waits for the first to commit, then sees its row.
 *
 * Nothing here returns or logs personal data: the checks answer yes or no,
 * and the visitor's message never says which detail matched.
 *
 * @package WPEventList
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPEL_Duplicates {

	/** Most active rows read for one check (same ceiling as the reports). */
	const SCAN_LIMIT = 5000;

	/** WP_Error code for a refused duplicate. */
	const ERROR_CODE = 'wpel_duplicate';

	/** Is duplicate protection on? (Setting, default on.) */
	public static function enabled() {
		return 1 === (int) WPEL_Settings::get( 'block_duplicates' );
	}

	/** Does a matching name alone count as the same person? (Setting, default off.) */
	public static function match_name() {
		return 1 === (int) WPEL_Settings::get( 'duplicate_match_name' );
	}

	/* ------------------------------------------------------------------
	 * Normalisers. Each takes a value already validated by WPEL_Input and
	 * returns '' for anything it cannot use, which then never matches.
	 * ---------------------------------------------------------------- */

	public static function norm_email( $email ) {
		if ( ! is_string( $email ) ) {
			return '';
		}
		$email = strtolower( trim( $email ) );
		$at    = strrpos( $email, '@' );
		if ( false === $at || 0 === $at || strlen( $email ) - 1 === $at ) {
			return '';
		}
		$local  = substr( $email, 0, $at );
		$domain = substr( $email, $at + 1 );
		$plus   = strpos( $local, '+' );
		if ( false !== $plus && $plus > 0 ) {
			$local = substr( $local, 0, $plus );
		}
		if ( 'gmail.com' === $domain || 'googlemail.com' === $domain ) {
			$local  = str_replace( '.', '', $local );
			$domain = 'gmail.com';
		}
		return '' === $local ? '' : $local . '@' . $domain;
	}

	public static function norm_phone( $phone ) {
		if ( ! is_string( $phone ) ) {
			return '';
		}
		// Drop an extension ("x123", "ext. 123"), then keep digits only.
		$main   = preg_replace( '/\s*(?:x|ext\.?)\s*[0-9]{1,6}\s*\z/i', '', $phone );
		$digits = preg_replace( '/[^0-9]/', '', (string) $main );
		if ( strlen( $digits ) < 7 ) {
			return '';
		}
		return strlen( $digits ) > 10 ? substr( $digits, -10 ) : $digits;
	}

	public static function norm_name( $name ) {
		if ( ! is_string( $name ) ) {
			return '';
		}
		$name = preg_replace( '/\s+/u', ' ', trim( $name ) );
		if ( ! is_string( $name ) ) {
			return ''; // Invalid UTF-8: never matches.
		}
		return function_exists( 'mb_strtolower' ) ? mb_strtolower( $name, 'UTF-8' ) : strtolower( $name );
	}

	/**
	 * Does any row belong to the same person?
	 *
	 * @param array $rows   Rows with name, email, phone.
	 * @param array $person name, email, phone of the new sign-up.
	 * @param bool  $names  Whether a matching name alone counts.
	 * @return bool
	 */
	public static function matches( array $rows, array $person, $names ) {
		$email = self::norm_email( isset( $person['email'] ) ? $person['email'] : '' );
		$phone = self::norm_phone( isset( $person['phone'] ) ? $person['phone'] : '' );
		$name  = $names ? self::norm_name( isset( $person['name'] ) ? $person['name'] : '' ) : '';
		foreach ( $rows as $row ) {
			if ( ! is_object( $row ) ) {
				continue;
			}
			if ( '' !== $email && isset( $row->email ) && self::norm_email( (string) $row->email ) === $email ) {
				return true;
			}
			if ( '' !== $phone && isset( $row->phone ) && self::norm_phone( (string) $row->phone ) === $phone ) {
				return true;
			}
			if ( '' !== $name && isset( $row->name ) && self::norm_name( (string) $row->name ) === $name ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Lock a campaign row until the current transaction ends, so duplicate
	 * checks and inserts for that campaign run one at a time. Call only
	 * inside START TRANSACTION.
	 *
	 * @return bool False when the row is missing or the query failed.
	 */
	public static function lock_event( $event_id ) {
		global $wpdb;
		$e = WPEL_DB::table( 'events' );
		$id = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $e WHERE id = %d FOR UPDATE", (int) $event_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from the whitelist.
		return null !== $id && (int) $id === (int) $event_id;
	}

	/** Has this person an active Sign up to Attend for the campaign? */
	public static function attendee_exists( $event_id, array $person ) {
		if ( ! self::enabled() ) {
			return false;
		}
		global $wpdb;
		$a    = WPEL_DB::table( 'attendees' );
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT name, email, phone FROM $a WHERE event_id = %d AND status = 'active' LIMIT %d", (int) $event_id, self::SCAN_LIMIT ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return self::matches( is_array( $rows ) ? $rows : array(), $person, self::match_name() );
	}

	/** Has this person an active reservation for the item? */
	public static function reservation_exists( $item_id, array $person ) {
		if ( ! self::enabled() ) {
			return false;
		}
		global $wpdb;
		$r    = WPEL_DB::table( 'reservations' );
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT name, email, phone FROM $r WHERE item_id = %d AND status = 'active' LIMIT %d", (int) $item_id, self::SCAN_LIMIT ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return self::matches( is_array( $rows ) ? $rows : array(), $person, self::match_name() );
	}

	/* ------------------------------------------------------------------
	 * Possible repeat sign-ups (1.8.2): flag, never block.
	 *
	 * A sign-up that passes the duplicate check has an email and phone not
	 * on file for that event (or item). If the same visitor (same login, or
	 * same connection when not logged in) already signed up for it in the
	 * last REPEAT_WINDOW seconds, it may be one person using new details,
	 * or a family or office sharing a connection. The sign-up goes through
	 * and a "possible_repeat" entry is written to the event log with record
	 * ids only, for staff to judge. Nothing about the visitor is stored but
	 * a transient named by a keyed hash (wp_hash) of the visitor and the
	 * event or item, holding the earlier record id, for REPEAT_WINDOW.
	 * ---------------------------------------------------------------- */

	/** How long a visitor's sign-up is remembered for the flag: 24 hours. */
	const REPEAT_WINDOW = 86400;

	/**
	 * Note a saved sign-up; log a possible repeat if this visitor signed up
	 * for the same event (attend) or item (reserve) within the window.
	 *
	 * @param string $kind      'attend' or 'reserve' (fixed by the caller).
	 * @param int    $target_id Campaign id (attend) or item id (reserve).
	 * @param int    $row_id    The attendee or reservation row just saved.
	 * @return bool True when a possible repeat was logged.
	 */
	public static function note_signup( $kind, $target_id, $row_id ) {
		$kind      = 'attend' === $kind ? 'attend' : 'reserve';
		$target_id = (int) $target_id;
		$row_id    = (int) $row_id;
		if ( $target_id < 1 || $row_id < 1 || ! self::enabled() ) {
			return false;
		}
		$key  = 'wpel_rpt_' . substr( wp_hash( 'repeat|' . $kind . '|' . $target_id . '|' . WPEL_Util::visitor_id() ), 0, 32 );
		$prev = get_transient( $key );
		set_transient( $key, $row_id, self::REPEAT_WINDOW );
		$prev = is_int( $prev ) || ( is_string( $prev ) && ctype_digit( $prev ) ) ? (int) $prev : 0;
		if ( $prev < 1 || $prev === $row_id ) {
			return false;
		}
		$type = 'attend' === $kind ? 'attendee' : 'reservation';
		WPEL_Audit::log_capped(
			'possible_repeat',
			$type,
			$row_id,
			sprintf(
				'Possible repeat sign-up: the same visitor (same login, or same connection) already signed up for this %1$s %2$d as %3$s %4$d within 24 hours, then again with a different email and phone. Allowed; check both if needed.',
				'attend' === $kind ? 'event' : 'item',
				$target_id,
				$type,
				$prev
			)
		);
		return true;
	}

	/* ------------------------------------------------------------------
	 * Visitor messages. None names the detail that matched or echoes a value.
	 * ---------------------------------------------------------------- */

	public static function attend_error() {
		return new WP_Error( self::ERROR_CODE, __( 'Our records show you are already signed up to attend this event, so a second sign-up was not added. If your plans have changed, please contact the organisers and quote your confirmation code.', 'wp-event-list' ) );
	}

	public static function reserve_error() {
		return new WP_Error( self::ERROR_CODE, __( 'Our records show you have already signed up for this item, so a second reservation was not added. If you need to change it, please contact the organisers and quote your confirmation code.', 'wp-event-list' ) );
	}

	public static function also_attend_error() {
		return new WP_Error( self::ERROR_CODE, __( 'Our records show you are already signed up to attend this event. Untick "I\'m also attending" and submit again to sign up for the item only.', 'wp-event-list' ) );
	}
}
