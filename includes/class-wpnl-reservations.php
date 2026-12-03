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
 * @package WPNeedsList
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPNL_Reservations {

	const STATUSES = array( 'active', 'cancelled' );

	/** Most rows the report shows or exports in one go. */
	const REPORT_LIMIT = 5000;

	/**
	 * Reserve $qty of an item.
	 *
	 * @param int   $item_id Item id.
	 * @param int   $qty     Already validated by WPNL_Qty::check_reserve(); re-checked here.
	 * @param array $person  name, email, phone (already validated by WPNL_Input).
	 * @return array|WP_Error [ id, confirmation ] on success.
	 */
	public static function reserve( $item_id, $qty, array $person ) {
		global $wpdb;
		$item_id = (int) $item_id;
		$qty     = (int) $qty;
		// Defence in depth: the caller validated, but this is the write path.
		if ( $item_id < 1 || $qty < 1 || $qty > WPNL_Qty::HARD_MAX ) {
			return new WP_Error( 'wpnl_qty', __( 'That quantity is not valid.', 'wp-needs-list' ) );
		}
		$item  = WPNL_Data::item( $item_id );
		$event = $item ? WPNL_Data::event( $item->event_id ) : null;
		if ( ! $item || ! WPNL_Data::event_open( $event ) ) {
			return new WP_Error( 'wpnl_closed', __( 'Sign-ups for this item are closed.', 'wp-needs-list' ) );
		}
		if ( $qty > WPNL_Data::per_max( $event ) ) {
			return new WP_Error( 'wpnl_qty', __( 'That quantity is more than one reservation may take.', 'wp-needs-list' ) );
		}

		$items  = WPNL_DB::table( 'items' );
		$events = WPNL_DB::table( 'events' );
		$now    = WPNL_Util::now();

		$wpdb->query( 'START TRANSACTION' );
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names from the whitelist.
		$rows = $wpdb->query(
			$wpdb->prepare(
				"UPDATE $items i INNER JOIN $events e ON e.id = i.event_id
				SET i.qty_reserved = i.qty_reserved + %d, i.updated_at = %s
				WHERE i.id = %d
				  AND e.status = 'open'
				  AND ( e.signup_close IS NULL OR e.signup_close > %s )
				  AND i.qty_reserved + %d <= i.qty_needed",
				$qty,
				$now,
				$item_id,
				$now,
				$qty
			)
		);
		// phpcs:enable
		if ( 1 !== (int) $rows ) {
			$wpdb->query( 'ROLLBACK' );
			$fresh = WPNL_Data::item( $item_id );
			$left  = WPNL_Data::remaining( $fresh );
			if ( false === $rows ) {
				return new WP_Error( 'wpnl_db', __( 'Your reservation could not be saved. Please try again.', 'wp-needs-list' ) );
			}
			if ( $left < 1 ) {
				return new WP_Error( 'wpnl_taken', __( 'Sorry, someone has just reserved the last of this item.', 'wp-needs-list' ) );
			}
			return new WP_Error(
				'wpnl_taken',
				sprintf(
					/* translators: %s: number still needed */
					__( 'Someone reserved some of this item while you were filling in the form. Only %s still needed; please choose a smaller quantity.', 'wp-needs-list' ),
					number_format_i18n( $left )
				)
			);
		}

		$code = WPNL_Util::random_code( 10 );
		$ok   = $wpdb->insert(
			WPNL_DB::table( 'reservations' ),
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
			return new WP_Error( 'wpnl_db', __( 'Your reservation could not be saved. Please try again.', 'wp-needs-list' ) );
		}
		$id = (int) $wpdb->insert_id;
		$wpdb->query( 'COMMIT' );
		WPNL_Audit::log( 'reserve', 'reservation', $id, 'item ' . $item_id . ' x' . $qty );
		return array(
			'id'           => $id,
			'confirmation' => $code,
		);
	}

	public static function get( $id ) {
		global $wpdb;
		$r = WPNL_DB::table( 'reservations' );
		$i = WPNL_DB::table( 'items' );
		$e = WPNL_DB::table( 'events' );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $wpdb->get_row( $wpdb->prepare( "SELECT r.*, i.name AS item_name, e.title AS event_title, e.event_start, e.location FROM $r r LEFT JOIN $i i ON i.id = r.item_id LEFT JOIN $e e ON e.id = r.event_id WHERE r.id = %d", (int) $id ) );
	}

	/**
	 * Cancel a reservation and give its quantity back to the item. Both rows
	 * change in one transaction, and each UPDATE is conditional, so a double
	 * click or two admins cancelling at once returns the quantity only once.
	 *
	 * @return true|WP_Error
	 */
	public static function cancel( $id ) {
		global $wpdb;
		$r = WPNL_DB::table( 'reservations' );
		$i = WPNL_DB::table( 'items' );

		$wpdb->query( 'START TRANSACTION' );
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT id, item_id, qty, status FROM $r WHERE id = %d FOR UPDATE", (int) $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( ! $row || 'active' !== $row->status ) {
			$wpdb->query( 'ROLLBACK' );
			return new WP_Error( 'wpnl_state', __( 'That reservation is not active.', 'wp-needs-list' ) );
		}
		$qty = (int) $row->qty;
		$a   = $wpdb->query( $wpdb->prepare( "UPDATE $r SET status = 'cancelled', cancelled_at = %s, cancelled_by = %d WHERE id = %d AND status = 'active'", WPNL_Util::now(), get_current_user_id(), (int) $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$b   = $wpdb->query( $wpdb->prepare( "UPDATE $i SET qty_reserved = qty_reserved - %d WHERE id = %d AND qty_reserved >= %d", $qty, (int) $row->item_id, $qty ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( 1 !== (int) $a || 1 !== (int) $b ) {
			$wpdb->query( 'ROLLBACK' );
			return new WP_Error( 'wpnl_db', __( 'The reservation could not be cancelled. Reload the report and try again.', 'wp-needs-list' ) );
		}
		$wpdb->query( 'COMMIT' );
		WPNL_Audit::log( 'cancel', 'reservation', $id, 'item ' . (int) $row->item_id . ' x' . $qty );
		return true;
	}

	/**
	 * Report rows.
	 *
	 * @param array $f campaign_id, event_id (ints), status ('' | active | cancelled), search (string).
	 */
	public static function report( array $f ) {
		global $wpdb;
		$r     = WPNL_DB::table( 'reservations' );
		$i     = WPNL_DB::table( 'items' );
		$e     = WPNL_DB::table( 'events' );
		$c     = WPNL_DB::table( 'campaigns' );
		$where = array( '1=1' );
		$args  = array();
		if ( ! empty( $f['campaign_id'] ) ) {
			$where[] = 'e.campaign_id = %d';
			$args[]  = (int) $f['campaign_id'];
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
		$sql    = "SELECT r.*, i.name AS item_name, e.title AS event_title, e.event_start, c.name AS campaign_name
			FROM $r r LEFT JOIN $i i ON i.id = r.item_id LEFT JOIN $e e ON e.id = r.event_id LEFT JOIN $c c ON c.id = e.campaign_id
			WHERE " . implode( ' AND ', $where ) . ' ORDER BY r.created_at DESC, r.id DESC LIMIT %d';
		return $wpdb->get_results( $wpdb->prepare( $sql, $args ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- fixed fragments with placeholders.
	}

	/** Report filters from the request, validated. */
	public static function filters_from( array $src ) {
		return array(
			'campaign_id' => WPNL_Util::id( isset( $src['campaign_id'] ) ? $src['campaign_id'] : '' ),
			'event_id'    => WPNL_Util::id( isset( $src['event_id'] ) ? $src['event_id'] : '' ),
			'status'      => WPNL_Util::enum( isset( $src['status'] ) ? $src['status'] : '', self::STATUSES, '' ),
			'search'      => WPNL_Util::text( isset( $src['s'] ) ? $src['s'] : '', 100 ),
		);
	}

	/** Stream the report as CSV. Every cell is formula-neutralised. Exits. */
	public static function export_csv( array $f ) {
		$rows = self::report( $f );
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Content-Disposition: attachment; filename="needs-list-reservations-' . gmdate( 'Y-m-d' ) . '.csv"' );
		$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		fwrite( $out, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- UTF-8 BOM so Excel reads accents.
		fputcsv( $out, array( 'Reserved at', 'Campaign', 'Event', 'Event date', 'Item', 'Quantity', 'Name', 'Email', 'Phone', 'Confirmation', 'Status' ) );
		foreach ( $rows as $row ) {
			$cells = array( $row->created_at, $row->campaign_name, $row->event_title, $row->event_start, $row->item_name, (int) $row->qty, $row->name, $row->email, $row->phone, $row->confirmation, $row->status );
			fputcsv( $out, array_map( array( 'WPNL_Util', 'csv_safe' ), array_map( 'strval', $cells ) ) );
		}
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		WPNL_Audit::log( 'export', 'reservation', 0, count( $rows ) . ' rows' );
		exit;
	}
}
