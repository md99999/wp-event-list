<?php
/**
 * Reservations: taking items (public form), cancelling them (report), and
 * listing / exporting them for the report.
 *
 * Concurrency: reserve() never reads a count, adds to it in PHP and writes it
 * back. It runs one conditional UPDATE,
 *
 *   SET qty_reserved = qty_reserved + q  WHERE ... AND qty_reserved + q <= qty_needed
 *
 * which InnoDB executes atomically under a row lock. Two people reserving the
 * last item at the same instant both send that statement; the second one
 * re-evaluates the WHERE after the first commits, matches 0 rows, and is told
 * the item is taken. The reservation row is inserted in the same transaction,
 * so a failed insert rolls the count back.
 *
 * @package WPEventList
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPEL_Reservations {

	const STATUSES = array( 'active', 'cancelled' );

	/** Most rows the report shows or exports in one go. */
	const REPORT_LIMIT = 5000;

	/**
	 * Reserve $qty of an item.
	 *
	 * @param int   $item_id Item id.
	 * @param int   $qty     Already validated by WPEL_Qty::check_reserve(); re-checked here.
	 * @param array $person  name, email, phone (already validated by WPEL_Input).
	 * @param int   $party   "I'm also attending" (1.3.2): number of people to sign
	 *                       up to attend in the same transaction, or 0 for none.
	 *                       Both rows are saved, or neither.
	 * @return array|WP_Error [ id, confirmation, attendee_id, attendee_confirmation ]
	 *                        on success; the attendee values are 0 and '' when $party is 0.
	 */
	public static function reserve( $item_id, $qty, array $person, $party = 0 ) {
		global $wpdb;
		$item_id = (int) $item_id;
		$qty     = (int) $qty;
		$party   = (int) $party;
		// Defence in depth: the caller validated, but this is the write path.
		if ( ! WPEL_Access::may_sign_up() ) {
			return new WP_Error( 'wpel_login', __( 'Please log in to reserve items.', 'wp-event-list' ) );
		}
		if ( $item_id < 1 || $qty < 1 || $qty > WPEL_Qty::HARD_MAX ) {
			return new WP_Error( 'wpel_qty', __( 'That quantity is not valid.', 'wp-event-list' ) );
		}
		$item  = WPEL_Data::item( $item_id );
		$event = $item ? WPEL_Data::event( $item->event_id ) : null;
		$reason = $item ? WPEL_Data::closed_reason( $event ) : __( 'Sign-ups for this item are closed.', 'wp-event-list' );
		if ( '' !== $reason ) {
			return new WP_Error( 'wpel_closed', $reason );
		}
		if ( $qty > WPEL_Data::per_max( $event ) ) {
			return new WP_Error( 'wpel_qty', __( 'That quantity is more than one reservation may take.', 'wp-event-list' ) );
		}
		if ( 0 !== $party ) {
			if ( $party < 1 || $party > WPEL_Attendees::party_max( $event ) ) {
				return new WP_Error( 'wpel_party', __( 'That number of people is not valid.', 'wp-event-list' ) );
			}
			$reason = WPEL_Attendees::closed_reason( $event );
			if ( '' !== $reason ) {
				return new WP_Error( 'wpel_closed', $reason );
			}
		}

		$items  = WPEL_DB::table( 'items' );
		$events = WPEL_DB::table( 'events' );
		$now    = WPEL_Util::now();

		$wpdb->query( 'START TRANSACTION' );
		// 1.6.0: lock the campaign row first (always before the item row, so two
		// sign-ups can never wait on each other), then refuse a duplicate.
		if ( ! WPEL_Duplicates::lock_event( (int) $item->event_id ) ) {
			$wpdb->query( 'ROLLBACK' );
			return new WP_Error( 'wpel_db', __( 'Your reservation could not be saved. Please try again.', 'wp-event-list' ) );
		}
		if ( WPEL_Duplicates::reservation_exists( $item_id, $person ) ) {
			$wpdb->query( 'ROLLBACK' );
			return WPEL_Duplicates::reserve_error();
		}
		if ( $party > 0 && WPEL_Duplicates::attendee_exists( (int) $item->event_id, $person ) ) {
			$wpdb->query( 'ROLLBACK' );
			return WPEL_Duplicates::also_attend_error();
		}
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names from the whitelist.
		$rows = $wpdb->query(
			$wpdb->prepare(
				"UPDATE $items i INNER JOIN $events e ON e.id = i.event_id
				SET i.qty_reserved = i.qty_reserved + %d, i.updated_at = %s
				WHERE i.id = %d
				  AND e.status = 'open'
				  AND ( e.signup_open IS NULL OR e.signup_open <= %s )
				  AND COALESCE( e.signup_close, e.event_start ) > %s
				  AND i.qty_reserved + %d <= i.qty_needed",
				$qty,
				$now,
				$item_id,
				$now,
				$now,
				$qty
			)
		);
		// phpcs:enable
		if ( 1 !== (int) $rows ) {
			$wpdb->query( 'ROLLBACK' );
			$fresh = WPEL_Data::item( $item_id );
			$left  = WPEL_Data::remaining( $fresh );
			if ( false === $rows ) {
				return new WP_Error( 'wpel_db', __( 'Your reservation could not be saved. Please try again.', 'wp-event-list' ) );
			}
			// Sign-ups may have closed between the check above and the update.
			$reason = WPEL_Data::closed_reason( WPEL_Data::event( $item->event_id ) );
			if ( '' !== $reason ) {
				return new WP_Error( 'wpel_closed', $reason );
			}
			if ( $left < 1 ) {
				return new WP_Error( 'wpel_taken', __( 'Sorry, someone has just reserved the last of this item.', 'wp-event-list' ) );
			}
			return new WP_Error(
				'wpel_taken',
				sprintf(
					/* translators: %s: number still needed */
					__( 'Someone reserved some of this item while you were filling in the form. Only %s still needed; please choose a smaller quantity.', 'wp-event-list' ),
					number_format_i18n( $left )
				)
			);
		}

		$code = WPEL_Util::random_code( 10 );
		$ok   = $wpdb->insert(
			WPEL_DB::table( 'reservations' ),
			array(
				'item_id'      => $item_id,
				'event_id'     => (int) $item->event_id,
				'qty'          => $qty,
				'name'         => (string) $person['name'],
				'email'        => (string) $person['email'],
				'phone'        => (string) $person['phone'],
				'user_id'      => is_user_logged_in() ? get_current_user_id() : 0,
				'confirmation' => $code,
				'status'       => 'active',
				'consent_at'   => $now,
				'created_at'   => $now,
			),
			array( '%d', '%d', '%d', '%s', '%s', '%s', '%d', '%s', '%s', '%s', '%s' )
		);
		if ( false === $ok ) {
			$wpdb->query( 'ROLLBACK' );
			return new WP_Error( 'wpel_db', __( 'Your reservation could not be saved. Please try again.', 'wp-event-list' ) );
		}
		$id = (int) $wpdb->insert_id;

		$att_id   = 0;
		$att_code = '';
		if ( $party > 0 ) {
			// Same conditional insert as Sign up to Attend, inside this transaction:
			// if the campaign changed (attend switched off, limit lowered) nothing is kept.
			$att_code = WPEL_Util::random_code( 10 );
			$att_rows = WPEL_Attendees::insert_row( (int) $item->event_id, $party, $person, $att_code );
			if ( 1 !== $att_rows ) {
				$wpdb->query( 'ROLLBACK' );
				if ( false === $att_rows ) {
					return new WP_Error( 'wpel_db', __( 'Your reservation could not be saved. Please try again.', 'wp-event-list' ) );
				}
				$reason = WPEL_Attendees::closed_reason( WPEL_Data::event( $item->event_id ) );
				return new WP_Error( 'wpel_closed', '' !== $reason ? $reason : __( 'The event changed while you were filling in the form. Please check the number of people and try again.', 'wp-event-list' ) );
			}
			$att_id = (int) $wpdb->insert_id;
		}

		// Inside the transaction: the sign-up and its log entries are saved together.
		WPEL_Audit::log( 'reserve', 'reservation', $id, 'item ' . $item_id . ' x' . $qty );
		if ( $att_id ) {
			WPEL_Audit::log( 'attend', 'attendee', $att_id, 'event ' . (int) $item->event_id . ' x' . $party . ' with reservation ' . $id );
		}
		$wpdb->query( 'COMMIT' );
		return array(
			'id'                    => $id,
			'confirmation'          => $code,
			'attendee_id'           => $att_id,
			'attendee_confirmation' => $att_code,
		);
	}

	/**
	 * One sign-up for its confirmation page, which visitors reach with a random
	 * token. The name, email, phone and account are never read here.
	 */
	public static function get( $id ) {
		global $wpdb;
		$r = WPEL_DB::table( 'reservations' );
		$i = WPEL_DB::table( 'items' );
		$e = WPEL_DB::table( 'events' );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $wpdb->get_row( $wpdb->prepare( "SELECT r.id, r.item_id, r.event_id, r.qty, r.confirmation, i.name AS item_name, e.title AS event_title, e.event_start, e.location FROM $r r LEFT JOIN $i i ON i.id = r.item_id LEFT JOIN $e e ON e.id = r.event_id WHERE r.id = %d", (int) $id ) );
	}

	/**
	 * Cancel a reservation and give its quantity back to the item. Both rows
	 * change in one transaction, and each UPDATE is conditional, so a double
	 * click or two admins cancelling at once returns the quantity only once.
	 *
	 * @return true|WP_Error
	 */
	public static function cancel( $id ) {
		$allowed = WPEL_Access::check( WPEL_DB::CAP_REPORTS );
		if ( true !== $allowed ) {
			return $allowed;
		}
		global $wpdb;
		$r = WPEL_DB::table( 'reservations' );
		$i = WPEL_DB::table( 'items' );

		$wpdb->query( 'START TRANSACTION' );
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT id, item_id, event_id, qty, status FROM $r WHERE id = %d FOR UPDATE", (int) $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$event = $row ? WPEL_Data::event( (int) $row->event_id ) : null;
		$mine  = WPEL_Access::can_event( $event );
		if ( ! $row || 'active' !== $row->status || ! $mine ) {
			$wpdb->query( 'ROLLBACK' );
			if ( $event && ! $mine ) {
				WPEL_Access::log_denied( $event ); // After the rollback, which would undo it.
			}
			return new WP_Error( 'wpel_state', __( 'That reservation is not active.', 'wp-event-list' ) );
		}
		$qty = (int) $row->qty;
		$a   = $wpdb->query( $wpdb->prepare( "UPDATE $r SET status = 'cancelled', cancelled_at = %s, cancelled_by = %d WHERE id = %d AND status = 'active'", WPEL_Util::now(), get_current_user_id(), (int) $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$b   = $wpdb->query( $wpdb->prepare( "UPDATE $i SET qty_reserved = qty_reserved - %d WHERE id = %d AND qty_reserved >= %d", $qty, (int) $row->item_id, $qty ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( 1 !== (int) $a || 1 !== (int) $b ) {
			$wpdb->query( 'ROLLBACK' );
			return new WP_Error( 'wpel_db', __( 'The reservation could not be cancelled. Reload the report and try again.', 'wp-event-list' ) );
		}
		WPEL_Audit::log( 'cancel', 'reservation', $id, 'item ' . (int) $row->item_id . ' x' . $qty );
		$wpdb->query( 'COMMIT' );
		return true;
	}

	/**
	 * Report rows.
	 *
	 * @param array $f event_id (campaign, int), status ('' | active | cancelled), search (string).
	 */
	public static function report( array $f ) {
		if ( true !== WPEL_Access::check( WPEL_DB::CAP_REPORTS ) ) {
			return array(); // Names, emails and phones: never without the reports capability.
		}
		global $wpdb;
		$r     = WPEL_DB::table( 'reservations' );
		$i     = WPEL_DB::table( 'items' );
		$e     = WPEL_DB::table( 'events' );
		$where = array( '1=1' );
		$args  = array();
		$scope = WPEL_Access::scope();
		if ( 0 !== $scope ) {
			// Restricted users see only reservations for campaigns they own.
			$where[] = 'e.owner_id = %d';
			$args[]  = $scope;
		}
		if ( ! empty( $f['event_id'] ) ) {
			$where[] = 'r.event_id = %d';
			$args[]  = (int) $f['event_id'];
		}
		if ( ! empty( $f['status'] ) && in_array( $f['status'], self::STATUSES, true ) ) {
			$where[] = 'r.status = %s';
			$args[]  = $f['status'];
		}
		if ( isset( $f['search'] ) && '' !== $f['search'] ) {
			$like    = '%' . $wpdb->esc_like( $f['search'] ) . '%';
			$where[] = '( r.name LIKE %s OR r.email LIKE %s OR r.phone LIKE %s OR r.confirmation LIKE %s OR i.name LIKE %s )';
			array_push( $args, $like, $like, $like, $like, $like );
		}
		$args[] = self::REPORT_LIMIT;
		$sql    = "SELECT r.*, i.name AS item_name, e.title AS event_title, e.event_start, e.location
			FROM $r r LEFT JOIN $i i ON i.id = r.item_id LEFT JOIN $e e ON e.id = r.event_id
			WHERE " . implode( ' AND ', $where ) . ' ORDER BY r.created_at DESC, r.id DESC LIMIT %d';
		return $wpdb->get_results( $wpdb->prepare( $sql, $args ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- fixed fragments with placeholders.
	}

	/** Report filters from the request, validated. */
	public static function filters_from( array $src ) {
		return array(
			'event_id' => WPEL_Util::id( isset( $src['event_id'] ) ? $src['event_id'] : '' ),
			'status'   => WPEL_Util::enum( isset( $src['status'] ) ? $src['status'] : '', self::STATUSES, '' ),
			'search'   => WPEL_Util::text( isset( $src['s'] ) ? $src['s'] : '', 100 ),
		);
	}

	/** Log text for an export: row count and filters. The search text may be someone's name, so it is not copied. */
	public static function export_details( array $f, $count ) {
		return (int) $count . ' rows; campaign: ' . ( empty( $f['event_id'] ) ? 'all' : (int) $f['event_id'] )
			. '; status: ' . ( empty( $f['status'] ) ? 'all' : $f['status'] )
			. ( isset( $f['search'] ) && '' !== $f['search'] ? '; with a search' : '' );
	}

	/** Stream the report as CSV. Every cell is formula-neutralised. Exits. */
	public static function export_csv( array $f ) {
		if ( true !== WPEL_Access::check( WPEL_DB::CAP_REPORTS ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'wp-event-list' ), 403 );
		}
		$rows = self::report( $f );
		// Logged first: PHP may stop as soon as the browser drops the download, after personal data was sent.
		WPEL_Audit::log( 'export', 'reservation', 0, self::export_details( $f, count( $rows ) ) );
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Content-Disposition: attachment; filename="event-list-reservations-' . gmdate( 'Y-m-d' ) . '.csv"' );
		$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		fwrite( $out, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- UTF-8 BOM so Excel reads accents.
		WPEL_Util::csv_row( $out, array( 'Reserved at', 'Campaign', 'Event date', 'Place', 'Item', 'Quantity', 'Name', 'Email', 'Phone', 'Confirmation', 'Status', 'Attended' ) );
		foreach ( $rows as $row ) {
			$cells = array( $row->created_at, $row->event_title, $row->event_start, $row->location, $row->item_name, (int) $row->qty, $row->name, $row->email, $row->phone, $row->confirmation, $row->status, '' ); // Attended: left blank to tick on the day.
			WPEL_Util::csv_row( $out, $cells );
		}
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		exit;
	}
}
