<?php
/**
 * Campaigns and items: reads and admin writes.
 *
 * A campaign ("Angel Tree", "Covered Dish Supper") is the event itself: a
 * name, date and time, place, optional image, Event Details link and sign-up
 * window, and its own list of items. It is stored in the events table, so
 * the code calls it an event. Each item has a quantity needed and a running
 * count of how many are reserved.
 *
 * Every query is prepared; table names come from WPEL_DB::table()'s whitelist.
 * Save methods take the raw POST array and validate every field themselves.
 *
 * @package WPEventList
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPEL_Data {

	const STATUSES = array( 'open', 'closed' );

	const TITLE_MAX    = 150;
	const ITEM_MAX     = 150;
	const ITEM_DESC    = 1000;
	const EVENT_DESC   = 2000;
	const LOCATION_MAX = 150;
	const SORT_MAX     = 9999;

	private static function raw( array $raw, $key ) {
		return isset( $raw[ $key ] ) ? $raw[ $key ] : '';
	}

	/* ---------------------------------------------------------------------
	 * Campaigns (stored in the events table: one row per campaign).
	 * ------------------------------------------------------------------ */

	public static function event( $id ) {
		global $wpdb;
		$e = WPEL_DB::table( 'events' );
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $e WHERE id = %d", (int) $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * Campaigns for the admin list and report filters, newest first, with item
	 * totals. Limited to the current user's own when WPEL_Access says so.
	 */
	public static function events() {
		global $wpdb;
		$e     = WPEL_DB::table( 'events' );
		$i     = WPEL_DB::table( 'items' );
		$scope = WPEL_Access::scope();
		$sql   = "SELECT e.*, COUNT(i.id) AS item_count, COALESCE(SUM(i.qty_needed),0) AS total_needed, COALESCE(SUM(i.qty_reserved),0) AS total_reserved FROM $e e LEFT JOIN $i i ON i.event_id = e.id WHERE ( %d = 0 OR e.owner_id = %d ) GROUP BY e.id ORDER BY e.event_start DESC LIMIT 500";
		return $wpdb->get_results( $wpdb->prepare( $sql, $scope, $scope ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- fixed SQL with placeholders.
	}

	/** A campaign the current user may see and change in the admin, or null. */
	public static function own_event( $id ) {
		$id = WPEL_Util::id( $id ); // Strict: "2abc", "-2", "2.0" and arrays are refused, not coerced.
		$ev = $id ? self::event( $id ) : null;
		return WPEL_Access::can_event( $ev ) ? $ev : null;
	}

	/**
	 * Campaigns a shortcode shows: status Open, soonest first, until the
	 * later of the event date and time and the sign-ups close time. So a
	 * campaign before its sign-ups open says when they open; a fully reserved
	 * one says everything is accounted for; one whose sign-ups have closed
	 * says so (no Reserve buttons); and it leaves the list once both times
	 * have passed.
	 *
	 * @param int $event_id Only this campaign (0 = any).
	 */
	public static function public_events( $event_id = 0 ) {
		global $wpdb;
		$e    = WPEL_DB::table( 'events' );
		$now  = WPEL_Util::now();
		$sql  = "SELECT * FROM $e WHERE status = 'open' AND ( event_start > %s OR signup_close > %s )";
		$args = array( $now, $now );
		if ( $event_id ) {
			$sql   .= ' AND id = %d';
			$args[] = (int) $event_id;
		}
		$sql .= ' ORDER BY event_start ASC LIMIT 50';
		return $wpdb->get_results( $wpdb->prepare( $sql, $args ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- built from fixed fragments with placeholders.
	}

	/**
	 * When sign-ups end: the sign-ups close time, or when none is set, the
	 * event's own date and time.
	 */
	public static function closes_at( $event ) {
		return ! empty( $event->signup_close ) ? (string) $event->signup_close : (string) $event->event_start;
	}

	/**
	 * Where a campaign's sign-ups stand at $now (site time zone): 'closed'
	 * (status Closed, or at/after closes_at()), 'not_yet' (before
	 * signup_open) or 'open'.
	 *
	 * @param object      $event Campaign row.
	 * @param string|null $now   MySQL date-time; defaults to now.
	 */
	public static function window( $event, $now = null ) {
		if ( ! $event || 'open' !== $event->status ) {
			return 'closed';
		}
		$now   = null === $now ? WPEL_Util::now() : (string) $now;
		$close = self::closes_at( $event );
		if ( '' === $close || $close <= $now ) {
			return 'closed';
		}
		if ( ! empty( $event->signup_open ) && (string) $event->signup_open > $now ) {
			return 'not_yet';
		}
		return 'open';
	}

	/** Why people cannot reserve for this campaign right now, or '' when they can. */
	public static function closed_reason( $event, $now = null ) {
		switch ( self::window( $event, $now ) ) {
			case 'not_yet':
				/* translators: %s: date and time */
				return sprintf( __( 'Sign-ups open %s.', 'wp-event-list' ), WPEL_Util::fmt_datetime( $event->signup_open ) );
			case 'closed':
				return __( 'Sign-ups for this campaign are closed.', 'wp-event-list' );
		}
		return '';
	}

	/** Can people reserve items for this campaign right now? */
	public static function event_open( $event ) {
		return 'open' === self::window( $event );
	}

	/** The most one reservation may take for this campaign (its own setting, else site default). */
	public static function per_max( $event ) {
		$own = $event ? (int) $event->max_per_reservation : 0;
		return $own > 0 ? WPEL_Qty::bound( $own, 1 ) : WPEL_Settings::max_per_reservation();
	}

	/**
	 * Optional date-time field: null when blank, the MySQL value when valid,
	 * false when refused (never repaired).
	 *
	 * @return string|null|false
	 */
	private static function optional_datetime( $raw ) {
		if ( null === $raw || ( is_string( $raw ) && '' === trim( $raw ) ) ) {
			return null;
		}
		$value = WPEL_Util::datetime( $raw );
		return null === $value ? false : $value;
	}

	/** @return int|WP_Error */
	public static function save_event( $id, array $raw ) {
		global $wpdb;
		$errors = new WP_Error();

		// Someone else's campaign reads as missing, so its existence is not confirmed.
		if ( $id && ! self::own_event( $id ) ) {
			return new WP_Error( 'wpel_missing', __( 'That campaign no longer exists.', 'wp-event-list' ) );
		}
		// Owner: the creator, unless an Administrator or Editor picks someone.
		$owner     = 0;
		$owner_raw = self::raw( $raw, 'owner_id' );
		if ( WPEL_Access::can_reassign() && '' !== $owner_raw ) {
			$owner = WPEL_Access::valid_owner( $owner_raw );
			if ( ! $owner ) {
				$errors->add( 'wpel_owner', __( 'Choose an owner from the list.', 'wp-event-list' ) );
			}
		} elseif ( ! $id ) {
			$owner = (int) get_current_user_id();
		}

		$title = WPEL_Util::text( self::raw( $raw, 'title' ), self::TITLE_MAX );
		if ( '' === $title ) {
			$errors->add( 'wpel_title', __( 'Enter the campaign name.', 'wp-event-list' ) );
		}
		$start = WPEL_Util::datetime( self::raw( $raw, 'event_start' ) );
		if ( null === $start ) {
			$errors->add( 'wpel_start', __( 'Enter the event date and time.', 'wp-event-list' ) );
		}
		$open = self::optional_datetime( self::raw( $raw, 'signup_open' ) );
		if ( false === $open ) {
			$errors->add( 'wpel_open', __( 'The sign-ups open date and time is not valid. Use the date picker, or leave it blank.', 'wp-event-list' ) );
		}
		$close = self::optional_datetime( self::raw( $raw, 'signup_close' ) );
		if ( false === $close ) {
			$errors->add( 'wpel_close', __( 'The sign-ups close date and time is not valid. Use the date picker, or leave it blank.', 'wp-event-list' ) );
		}
		if ( is_string( $open ) && is_string( $close ) && $open >= $close ) {
			$errors->add( 'wpel_window', __( 'Sign-ups must open before they close.', 'wp-event-list' ) );
		}
		// Both are 'Y-m-d H:i:s' in the site time zone, so string order is time order.
		if ( is_string( $start ) && is_string( $close ) && $close > $start ) {
			$errors->add( 'wpel_close_after', __( 'Sign-ups must close at or before the event date and time. Leave Sign-ups close blank to close them when the event starts.', 'wp-event-list' ) );
		}
		if ( is_string( $start ) && is_string( $open ) && $open >= $start ) {
			$errors->add( 'wpel_open_after', __( 'Sign-ups must open before the event date and time.', 'wp-event-list' ) );
		}
		$image = WPEL_Util::image_url( self::raw( $raw, 'image_url' ) );
		if ( null === $image ) {
			$errors->add( 'wpel_image', __( 'The image URL must be a complete https:// address (at most 2,048 characters), or blank.', 'wp-event-list' ) );
		}
		$info = WPEL_Util::info_url( self::raw( $raw, 'info_url' ) );
		if ( null === $info ) {
			$errors->add( 'wpel_info', __( 'The Event Details URL must be a complete https:// address (at most 2,048 characters), or blank.', 'wp-event-list' ) );
		}
		$max_raw = self::raw( $raw, 'max_per_reservation' );
		$max     = 0;
		if ( is_string( $max_raw ) && '' !== trim( $max_raw ) ) {
			$max = WPEL_Qty::admin_amount( $max_raw );
			if ( null === $max ) {
				$errors->add( 'wpel_max', __( 'Maximum per reservation must be a whole number from 1 to 1,000,000, or blank for the site default.', 'wp-event-list' ) );
			}
		}
		if ( $errors->has_errors() ) {
			return $errors;
		}

		$data = array(
			'title'               => $title,
			'description'         => WPEL_Util::textarea( self::raw( $raw, 'description' ), self::EVENT_DESC ),
			'location'            => WPEL_Util::text( self::raw( $raw, 'location' ), self::LOCATION_MAX ),
			'event_start'         => $start,
			'signup_open'         => $open,
			'signup_close'        => $close,
			'image_url'           => $image,
			'info_url'            => $info,
			'max_per_reservation' => (int) $max,
			'status'              => WPEL_Util::enum( self::raw( $raw, 'status' ), self::STATUSES, 'open' ),
			'updated_at'          => WPEL_Util::now(),
			'updated_by'          => get_current_user_id(),
		);
		$fmt = array( '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%s', '%d' );
		if ( $owner ) {
			$data['owner_id'] = $owner;
			$fmt[]            = '%d';
		}
		$t   = WPEL_DB::table( 'events' );
		// $wpdb formats would turn null into ''; write NULL explicitly after the save.
		$nulls = array_keys( array_filter( array( 'signup_open' => null === $open, 'signup_close' => null === $close ) ) );

		if ( $id ) {
			$before = self::event( $id );
			if ( ! $before ) {
				return new WP_Error( 'wpel_missing', __( 'That campaign no longer exists.', 'wp-event-list' ) );
			}
			if ( $owner && (int) $before->owner_id !== $owner ) {
				WPEL_Audit::log( 'event_owner', 'event', $id, 'owner ' . (int) $before->owner_id . ' -> ' . $owner );
			}
			if ( false === $wpdb->update( $t, $data, array( 'id' => (int) $id ), $fmt, array( '%d' ) ) ) {
				return new WP_Error( 'wpel_db', __( 'The campaign could not be saved.', 'wp-event-list' ) );
			}
			WPEL_Audit::log( 'event_update', 'event', $id, $title );
		} else {
			$data['created_at'] = $data['updated_at'];
			$data['created_by'] = $data['updated_by'];
			$fmt[]              = '%s';
			$fmt[]              = '%d';
			if ( false === $wpdb->insert( $t, $data, $fmt ) ) {
				return new WP_Error( 'wpel_db', __( 'The campaign could not be saved.', 'wp-event-list' ) );
			}
			$id = (int) $wpdb->insert_id;
			WPEL_Audit::log( 'event_create', 'event', $id, $title );
		}
		foreach ( $nulls as $col ) {
			// $col comes from the fixed list above, never from input.
			$wpdb->query( $wpdb->prepare( "UPDATE $t SET $col = NULL WHERE id = %d", (int) $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}
		return (int) $id;
	}

	/** Delete a campaign and its items. Refused once anyone has reserved for it, so the report keeps its history. */
	public static function delete_event( $id ) {
		global $wpdb;
		$ev = self::own_event( $id );
		if ( ! $ev ) {
			return new WP_Error( 'wpel_missing', __( 'That campaign no longer exists.', 'wp-event-list' ) );
		}
		$r = WPEL_DB::table( 'reservations' );
		if ( (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $r WHERE event_id = %d", (int) $id ) ) > 0 ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			return new WP_Error( 'wpel_in_use', __( 'People have reserved items for this campaign, so it cannot be deleted. Set its status to Closed instead; the reservations stay in the report.', 'wp-event-list' ) );
		}
		$wpdb->query( 'START TRANSACTION' );
		$a = $wpdb->delete( WPEL_DB::table( 'items' ), array( 'event_id' => (int) $id ), array( '%d' ) );
		$b = $wpdb->delete( WPEL_DB::table( 'events' ), array( 'id' => (int) $id ), array( '%d' ) );
		if ( false === $a || false === $b ) {
			$wpdb->query( 'ROLLBACK' );
			return new WP_Error( 'wpel_db', __( 'The campaign could not be deleted.', 'wp-event-list' ) );
		}
		$wpdb->query( 'COMMIT' );
		WPEL_Audit::log( 'event_delete', 'event', $id, $ev->title );
		return true;
	}

	/* ---------------------------------------------------------------------
	 * Items.
	 * ------------------------------------------------------------------ */

	public static function items( $event_id ) {
		global $wpdb;
		$t = WPEL_DB::table( 'items' );
		return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $t WHERE event_id = %d ORDER BY sort_order ASC, id ASC LIMIT 1000", (int) $event_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	public static function item( $id ) {
		global $wpdb;
		$t = WPEL_DB::table( 'items' );
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $t WHERE id = %d", (int) $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/** Still needed, never negative. */
	public static function remaining( $item ) {
		return $item ? max( 0, (int) $item->qty_needed - (int) $item->qty_reserved ) : 0;
	}

	/** @return int|WP_Error */
	public static function save_item( $id, array $raw ) {
		global $wpdb;
		$errors   = new WP_Error();
		$event_id = WPEL_Util::id( self::raw( $raw, 'event_id' ) );
		if ( ! $event_id || ! self::own_event( $event_id ) ) {
			return new WP_Error( 'wpel_event', __( 'That campaign no longer exists.', 'wp-event-list' ) );
		}
		$name = WPEL_Util::text( self::raw( $raw, 'name' ), self::ITEM_MAX );
		if ( '' === $name ) {
			$errors->add( 'wpel_name', __( 'Enter the item name.', 'wp-event-list' ) );
		}
		$needed = WPEL_Qty::admin_amount( self::raw( $raw, 'qty_needed' ) );
		if ( null === $needed ) {
			$errors->add( 'wpel_qty', __( 'Quantity needed must be a whole number from 1 to 1,000,000.', 'wp-event-list' ) );
		}
		$image = WPEL_Util::image_url( self::raw( $raw, 'image_url' ) );
		if ( null === $image ) {
			$errors->add( 'wpel_image', __( 'The image URL must be a complete https:// address (at most 2,048 characters), or blank.', 'wp-event-list' ) );
		}
		if ( $errors->has_errors() ) {
			return $errors;
		}
		$t    = WPEL_DB::table( 'items' );
		$now  = WPEL_Util::now();
		$desc = WPEL_Util::textarea( self::raw( $raw, 'description' ), self::ITEM_DESC );
		$sort = WPEL_Util::int_in( self::raw( $raw, 'sort_order' ), 0, self::SORT_MAX, 0 );

		if ( $id ) {
			$item = self::item( $id );
			if ( ! $item || (int) $item->event_id !== $event_id ) {
				return new WP_Error( 'wpel_missing', __( 'That item no longer exists.', 'wp-event-list' ) );
			}
			// Conditional on the live reserved count, so a reservation landing at the
			// same moment can never leave reserved > needed.
			$sql  = "UPDATE $t SET name = %s, description = %s, image_url = %s, qty_needed = %d, sort_order = %d, updated_at = %s WHERE id = %d AND qty_reserved <= %d"; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$rows = $wpdb->query( $wpdb->prepare( $sql, $name, $desc, $image, $needed, $sort, $now, (int) $id, $needed ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			if ( false === $rows ) {
				return new WP_Error( 'wpel_db', __( 'The item could not be saved.', 'wp-event-list' ) );
			}
			if ( 0 === (int) $rows ) {
				// Either nothing changed, or the new quantity is below what is already reserved.
				$fresh = self::item( $id );
				if ( $fresh && (int) $fresh->qty_reserved > $needed ) {
					return new WP_Error(
						'wpel_below',
						sprintf(
							/* translators: %s: number already reserved */
							__( 'Quantity needed cannot be lower than the %s already reserved. Cancel reservations in the report first if you need to reduce it.', 'wp-event-list' ),
							number_format_i18n( (int) $fresh->qty_reserved )
						)
					);
				}
			}
			WPEL_Audit::log( 'item_update', 'item', $id, $name . ' x' . $needed );
			return (int) $id;
		}
		$ok = $wpdb->insert(
			$t,
			array(
				'event_id'     => $event_id,
				'sort_order'   => $sort,
				'name'         => $name,
				'description'  => $desc,
				'image_url'    => $image,
				'qty_needed'   => $needed,
				'qty_reserved' => 0,
				'created_at'   => $now,
				'updated_at'   => $now,
			),
			array( '%d', '%d', '%s', '%s', '%s', '%d', '%d', '%s', '%s' )
		);
		if ( false === $ok ) {
			return new WP_Error( 'wpel_db', __( 'The item could not be saved.', 'wp-event-list' ) );
		}
		$id = (int) $wpdb->insert_id;
		WPEL_Audit::log( 'item_create', 'item', $id, $name . ' x' . $needed );
		return $id;
	}

	/** Delete an item. Refused once anyone has reserved it. */
	public static function delete_item( $id ) {
		global $wpdb;
		$item = self::item( $id );
		if ( ! $item || ! self::own_event( (int) $item->event_id ) ) {
			return new WP_Error( 'wpel_missing', __( 'That item no longer exists.', 'wp-event-list' ) );
		}
		$r = WPEL_DB::table( 'reservations' );
		if ( (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $r WHERE item_id = %d", (int) $id ) ) > 0 ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			return new WP_Error( 'wpel_in_use', __( 'This item has reservations, so it cannot be deleted. Cancel them in the report first, or close the campaign.', 'wp-event-list' ) );
		}
		$wpdb->delete( WPEL_DB::table( 'items' ), array( 'id' => (int) $id ), array( '%d' ) );
		WPEL_Audit::log( 'item_delete', 'item', $id, $item->name );
		return true;
	}
}
