<?php
/**
 * Sign up to Attend: people who say they are coming to a campaign's event,
 * with how many people are in their party. Separate from item reservations,
 * so a visitor can attend, reserve items, or both, and a campaign can be
 * attend-only (no items at all).
 *
 * Concurrency: sign_up() never checks the campaign and then inserts in two
 * steps. It runs one INSERT ... SELECT whose SELECT reads the campaign row
 * with every condition (open, Sign up to Attend on, inside the sign-up
 * window), so a campaign closed a moment earlier inserts 0 rows and the
 * visitor is told sign-ups are closed.
 *
 * @package WPEventList
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPEL_Attendees {

	const STATUSES = array( 'active', 'cancelled' );

	/** Largest party one sign-up may bring, whatever a campaign is set to. */
	const PARTY_CAP = 1000;

	/** Party size limit for a new campaign, or when the stored value is out of range. */
	const PARTY_DEFAULT = 10;

	/** Most rows the report shows or exports in one go. */
	const REPORT_LIMIT = 5000;

	/**
	 * Report orders a request may ask for, and the fixed SQL each one stands
	 * for. A request only ever picks a key, so none of its text reaches the
	 * query. '' is the default, newest first. The id settles ties, so the
	 * screen and the CSV always agree.
	 */
	const SORTS = array(
		''          => 'a.created_at DESC, a.id DESC',
		'name_asc'  => 'a.name ASC, a.id ASC',
		'name_desc' => 'a.name DESC, a.id DESC',
	);

	/** Is Sign up to Attend switched on for this campaign? Only the stored integer 1 counts. */
	public static function enabled( $event ) {
		return $event && 1 === (int) $event->rsvp_enabled;
	}

	/** Most people one sign-up may bring for this campaign: 1 to PARTY_CAP. */
	public static function party_max( $event ) {
		$n = $event ? (int) $event->rsvp_max : 0;
		return ( $n >= 1 && $n <= self::PARTY_CAP ) ? $n : self::PARTY_DEFAULT;
	}

	/**
	 * Admin "most people per sign-up": a whole number from 1 to PARTY_CAP.
	 *
	 * @return int|null Null when refused.
	 */
	public static function admin_party_max( $raw ) {
		$n = WPEL_Qty::admin_amount( $raw );
		return ( null === $n || $n > self::PARTY_CAP ) ? null : $n;
	}

	/** Why people cannot sign up to attend right now, or '' when they can. */
	public static function closed_reason( $event, $now = null ) {
		if ( ! self::enabled( $event ) ) {
			return __( 'Sign up to Attend is not available for this event.', 'wp-event-list' );
		}
		return WPEL_Data::closed_reason( $event, $now );
	}

	/**
	 * Sign someone up to attend.
	 *
	 * @param int   $event_id Campaign id.
	 * @param int   $party    Already validated by WPEL_Qty::check_reserve(); re-checked here.
	 * @param array $person   name, email, phone (already validated by WPEL_Input).
	 * @return array|WP_Error [ id, confirmation ] on success.
	 */
	public static function sign_up( $event_id, $party, array $person ) {
		global $wpdb;
		$event_id = (int) $event_id;
		$party    = (int) $party;
		$event    = $event_id > 0 ? WPEL_Data::event( $event_id ) : null;
		// Defence in depth: the caller validated, but this is the write path.
		if ( ! WPEL_Access::may_sign_up() ) {
			return new WP_Error( 'wpel_login', __( 'Please log in to sign up.', 'wp-event-list' ) );
		}
		if ( ! $event || $party < 1 || $party > self::party_max( $event ) ) {
			return new WP_Error( 'wpel_party', __( 'That number of people is not valid.', 'wp-event-list' ) );
		}
		$reason = self::closed_reason( $event );
		if ( '' !== $reason ) {
			return new WP_Error( 'wpel_closed', $reason );
		}

		// 1.6.0: lock the campaign row, then refuse a second active sign-up by the
		// same person, then insert, all in one transaction (see WPEL_Duplicates).
		$wpdb->query( 'START TRANSACTION' );
		if ( ! WPEL_Duplicates::lock_event( $event_id ) ) {
			$wpdb->query( 'ROLLBACK' );
			return new WP_Error( 'wpel_db', __( 'Your sign-up could not be saved. Please try again.', 'wp-event-list' ) );
		}
		if ( WPEL_Duplicates::attendee_exists( $event_id, $person ) ) {
			$wpdb->query( 'ROLLBACK' );
			return WPEL_Duplicates::attend_error();
		}
		$code = WPEL_Util::random_code( 10 );
		$rows = self::insert_row( $event_id, $party, $person, $code );
		if ( 1 === $rows ) {
			$id = (int) $wpdb->insert_id; // Read straight after the insert.
			WPEL_Audit::log( 'attend', 'attendee', $id, 'event ' . $event_id . ' x' . $party ); // Same transaction as the sign-up.
			$wpdb->query( 'COMMIT' );
		} else {
			$wpdb->query( 'ROLLBACK' );
		}
		if ( false === $rows ) {
			return new WP_Error( 'wpel_db', __( 'Your sign-up could not be saved. Please try again.', 'wp-event-list' ) );
		}
		if ( 1 !== (int) $rows ) {
			// The campaign changed between the check above and the insert.
			$reason = self::closed_reason( WPEL_Data::event( $event_id ) );
			return new WP_Error( 'wpel_closed', '' !== $reason ? $reason : __( 'The event changed while you were filling in the form. Please check the number of people and try again.', 'wp-event-list' ) );
		}
		return array(
			'id'           => $id,
			'confirmation' => $code,
		);
	}

	/**
	 * The one conditional INSERT ... SELECT behind every attendance sign-up.
	 * The SELECT reads the campaign row with every condition (open, Sign up to
	 * Attend on, party within the limit, inside the sign-up window), so a
	 * campaign changed a moment earlier inserts 0 rows. Also called inside the
	 * item reservation's transaction for "I'm also attending" (1.3.2).
	 *
	 * @param int    $event_id Campaign id.
	 * @param int    $party    Number of people; anything below 1 inserts nothing.
	 * @param array  $person   name, email, phone (already validated by WPEL_Input).
	 * @param string $code     Confirmation code.
	 * @return int|false Rows inserted (0 or 1), or false on a database error.
	 */
	public static function insert_row( $event_id, $party, array $person, $code ) {
		global $wpdb;
		$event_id = (int) $event_id;
		$party    = (int) $party;
		if ( $event_id < 1 || $party < 1 || $party > self::PARTY_CAP ) {
			return 0;
		}
		$a    = WPEL_DB::table( 'attendees' );
		$e    = WPEL_DB::table( 'events' );
		$now  = WPEL_Util::now();
		$user = is_user_logged_in() ? (int) get_current_user_id() : 0;

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names from the whitelist.
		$rows = $wpdb->query(
			$wpdb->prepare(
				"INSERT INTO $a ( event_id, party_size, name, email, phone, user_id, confirmation, status, consent_at, created_at )
				SELECT e.id, %d, %s, %s, %s, %d, %s, 'active', %s, %s FROM $e e
				WHERE e.id = %d
				  AND e.status = 'open'
				  AND e.rsvp_enabled = 1
				  AND %d <= e.rsvp_max
				  AND ( e.signup_open IS NULL OR e.signup_open <= %s )
				  AND COALESCE( e.signup_close, e.event_start ) > %s",
				$party,
				(string) $person['name'],
				(string) $person['email'],
				(string) $person['phone'],
				$user,
				(string) $code,
				$now,
				$now,
				$event_id,
				$party,
				$now,
				$now
			)
		);
		// phpcs:enable
		return false === $rows ? false : (int) $rows;
	}

	/**
	 * One sign-up for its confirmation page, which visitors reach with a random
	 * token. The name, email, phone and account are never read here.
	 */
	public static function get( $id ) {
		global $wpdb;
		$a = WPEL_DB::table( 'attendees' );
		$e = WPEL_DB::table( 'events' );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $wpdb->get_row( $wpdb->prepare( "SELECT a.id, a.event_id, a.party_size, a.confirmation, e.title AS event_title, e.event_start, e.location FROM $a a LEFT JOIN $e e ON e.id = a.event_id WHERE a.id = %d", (int) $id ) );
	}

	/**
	 * Cancel a sign-up. Conditional on status, so a double click or two admins
	 * at once cancel it only once. Owner rules apply.
	 *
	 * @return true|WP_Error
	 */
	public static function cancel( $id ) {
		$allowed = WPEL_Access::check( WPEL_DB::CAP_REPORTS );
		if ( true !== $allowed ) {
			return $allowed;
		}
		global $wpdb;
		$a   = WPEL_DB::table( 'attendees' );
		$id  = WPEL_Util::id( $id );
		$row = $id ? $wpdb->get_row( $wpdb->prepare( "SELECT id, event_id, party_size, status FROM $a WHERE id = %d", $id ) ) : null; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( ! $row || 'active' !== $row->status || ! WPEL_Data::own_event( (int) $row->event_id ) ) {
			return new WP_Error( 'wpel_state', __( 'That sign-up is not active.', 'wp-event-list' ) );
		}
		$ok = $wpdb->query( $wpdb->prepare( "UPDATE $a SET status = 'cancelled', cancelled_at = %s, cancelled_by = %d WHERE id = %d AND status = 'active'", WPEL_Util::now(), get_current_user_id(), $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( 1 !== (int) $ok ) {
			return new WP_Error( 'wpel_db', __( 'The sign-up could not be cancelled. Reload the report and try again.', 'wp-event-list' ) );
		}
		WPEL_Audit::log( 'attend_cancel', 'attendee', $id, 'event ' . (int) $row->event_id . ' x' . (int) $row->party_size );
		return true;
	}

	/** Sign-ups (any status) recorded for a campaign. */
	public static function count_for( $event_id ) {
		global $wpdb;
		$a = WPEL_DB::table( 'attendees' );
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $a WHERE event_id = %d", (int) $event_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/** People actively signed up to attend a campaign (sum of party sizes). */
	public static function headcount( $event_id ) {
		global $wpdb;
		$a = WPEL_DB::table( 'attendees' );
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE( SUM( party_size ), 0 ) FROM $a WHERE event_id = %d AND status = 'active'", (int) $event_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * Report rows.
	 *
	 * @param array $f event_id (campaign, int), status ('' | active | cancelled), search (string), sort (a SORTS key).
	 */
	public static function report( array $f ) {
		if ( true !== WPEL_Access::check( WPEL_DB::CAP_REPORTS ) ) {
			return array(); // Names, emails and phones: never without the reports capability.
		}
		global $wpdb;
		$a     = WPEL_DB::table( 'attendees' );
		$e     = WPEL_DB::table( 'events' );
		$where = array( '1=1' );
		$args  = array();
		$scope = WPEL_Access::scope();
		if ( 0 !== $scope ) {
			// Restricted users see only sign-ups for campaigns they own.
			$where[] = 'e.owner_id = %d';
			$args[]  = $scope;
		}
		if ( ! empty( $f['event_id'] ) ) {
			$where[] = 'a.event_id = %d';
			$args[]  = (int) $f['event_id'];
		}
		if ( ! empty( $f['status'] ) && in_array( $f['status'], self::STATUSES, true ) ) {
			$where[] = 'a.status = %s';
			$args[]  = $f['status'];
		}
		if ( isset( $f['search'] ) && '' !== $f['search'] ) {
			$like    = '%' . $wpdb->esc_like( $f['search'] ) . '%';
			$where[] = '( a.name LIKE %s OR a.email LIKE %s OR a.phone LIKE %s OR a.confirmation LIKE %s )';
			array_push( $args, $like, $like, $like, $like );
		}
		$sort   = isset( $f['sort'] ) && is_string( $f['sort'] ) && isset( self::SORTS[ $f['sort'] ] ) ? $f['sort'] : ''; // Checked here too, whatever the caller passed.
		$args[] = self::REPORT_LIMIT;
		$sql    = "SELECT a.*, e.title AS event_title, e.event_start, e.location
			FROM $a a LEFT JOIN $e e ON e.id = a.event_id
			WHERE " . implode( ' AND ', $where ) . ' ORDER BY ' . self::SORTS[ $sort ] . ' LIMIT %d';
		return $wpdb->get_results( $wpdb->prepare( $sql, $args ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- fixed fragments with placeholders.
	}

	/** Report filters from the request, validated: the reservations report's, plus the sort order. */
	public static function filters_from( array $src ) {
		$f         = WPEL_Reservations::filters_from( $src );
		$f['sort'] = WPEL_Util::enum( isset( $src['sort'] ) ? $src['sort'] : '', array_keys( self::SORTS ), '' );
		return $f;
	}

	/** Validated filters as request fields for a link, form or redirect back to the report; unset ones are left out. */
	public static function query_args( array $f ) {
		return array_filter(
			array(
				'event_id' => $f['event_id'] ? (string) $f['event_id'] : '',
				'status'   => $f['status'],
				's'        => $f['search'],
				'sort'     => $f['sort'],
			),
			'strlen'
		);
	}

	/** Stream the report as CSV. Every cell is formula-neutralised. Exits. */
	public static function export_csv( array $f ) {
		if ( true !== WPEL_Access::check( WPEL_DB::CAP_REPORTS ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'wp-event-list' ), 403 );
		}
		$rows = self::report( $f );
		// Logged first: PHP may stop as soon as the browser drops the download, after personal data was sent.
		WPEL_Audit::log( 'export', 'attendee', 0, WPEL_Reservations::export_details( $f, count( $rows ) ) );
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Content-Disposition: attachment; filename="event-list-attendees-' . gmdate( 'Y-m-d' ) . '.csv"' );
		$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		fwrite( $out, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- UTF-8 BOM so Excel reads accents.
		WPEL_Util::csv_row( $out, array( 'Signed up at', 'Campaign', 'Event date', 'Place', 'People', 'Name', 'Email', 'Phone', 'Confirmation', 'Status', 'Attended' ) );
		foreach ( $rows as $row ) {
			$cells = array( $row->created_at, $row->event_title, $row->event_start, $row->location, (int) $row->party_size, $row->name, $row->email, $row->phone, $row->confirmation, $row->status, '' ); // Attended: left blank to tick on the day.
			WPEL_Util::csv_row( $out, $cells );
		}
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		exit;
	}
}
