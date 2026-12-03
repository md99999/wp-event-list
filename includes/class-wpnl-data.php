<?php
/**
 * Campaigns, events and items: reads and admin writes.
 *
 * A campaign is a label that groups events ("Angel Tree", "Covered Dish
 * Supper"). An event has a date and time and its own list of items; each item
 * has a quantity needed and a running count of how many are reserved.
 *
 * Every query is prepared; table names come from WPNL_DB::table()'s whitelist.
 * Save methods take the raw POST array and validate every field themselves.
 *
 * @package WPNeedsList
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPNL_Data {

	const STATUSES = array( 'open', 'closed' );

	const TITLE_MAX    = 150;
	const ITEM_MAX     = 150;
	const ITEM_DESC    = 1000;
	const EVENT_DESC   = 2000;
	const LOCATION_MAX = 150;
	const CAMPAIGN_MAX = 100;
	const CAMP_DESC    = 500;
	const SORT_MAX     = 9999;

	private static function raw( array $raw, $key ) {
		return isset( $raw[ $key ] ) ? $raw[ $key ] : '';
	}

	/* ---------------------------------------------------------------------
	 * Campaigns.
	 * ------------------------------------------------------------------ */

	public static function campaigns( $active_only = false ) {
		global $wpdb;
		$t   = WPNL_DB::table( 'campaigns' );
		$sql = "SELECT * FROM $t" . ( $active_only ? ' WHERE is_active = 1' : '' ) . ' ORDER BY sort_order ASC, name ASC';
		return $wpdb->get_results( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- no input; fixed SQL.
	}

	public static function campaign( $id ) {
		global $wpdb;
		$t = WPNL_DB::table( 'campaigns' );
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $t WHERE id = %d", (int) $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/** @return int|WP_Error */
	public static function save_campaign( $id, array $raw ) {
		global $wpdb;
		$name = WPNL_Util::text( self::raw( $raw, 'name' ), self::CAMPAIGN_MAX );
		if ( '' === $name ) {
			return new WP_Error( 'wpnl_name', __( 'Enter a campaign name.', 'wp-needs-list' ) );
		}
		$data = array(
			'name'        => $name,
			'description' => WPNL_Util::text( self::raw( $raw, 'description' ), self::CAMP_DESC ),
			'is_active'   => empty( $raw['is_active'] ) ? 0 : 1,
			'sort_order'  => WPNL_Util::int_in( self::raw( $raw, 'sort_order' ), 0, self::SORT_MAX, 0 ),
			'updated_at'  => WPNL_Util::now(),
		);
		$fmt  = array( '%s', '%s', '%d', '%d', '%s' );
		$t    = WPNL_DB::table( 'campaigns' );
		if ( $id ) {
			if ( ! self::campaign( $id ) ) {
				return new WP_Error( 'wpnl_missing', __( 'That campaign no longer exists.', 'wp-needs-list' ) );
			}
			if ( false === $wpdb->update( $t, $data, array( 'id' => (int) $id ), $fmt, array( '%d' ) ) ) {
				return new WP_Error( 'wpnl_db', __( 'The campaign could not be saved.', 'wp-needs-list' ) );
			}
			WPNL_Audit::log( 'campaign_update', 'campaign', $id, $name );
			return (int) $id;
		}
		$data['created_at'] = $data['updated_at'];
		$fmt[]              = '%s';
		if ( false === $wpdb->insert( $t, $data, $fmt ) ) {
			return new WP_Error( 'wpnl_db', __( 'The campaign could not be saved.', 'wp-needs-list' ) );
		}
		$id = (int) $wpdb->insert_id;
		WPNL_Audit::log( 'campaign_create', 'campaign', $id, $name );
		return $id;
	}

	/** @return true|WP_Error */
	public static function delete_campaign( $id ) {
		global $wpdb;
		$c = self::campaign( $id );
		if ( ! $c ) {
			return new WP_Error( 'wpnl_missing', __( 'That campaign no longer exists.', 'wp-needs-list' ) );
		}
		$e = WPNL_DB::table( 'events' );
		if ( (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $e WHERE campaign_id = %d", (int) $id ) ) > 0 ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			return new WP_Error( 'wpnl_in_use', __( 'This campaign still has events. Move or delete them first, or untick "Active" to hide it.', 'wp-needs-list' ) );
		}
		$wpdb->delete( WPNL_DB::table( 'campaigns' ), array( 'id' => (int) $id ), array( '%d' ) );
		WPNL_Audit::log( 'campaign_delete', 'campaign', $id, $c->name );
		return true;
	}

	/* ---------------------------------------------------------------------
	 * Events.
	 * ------------------------------------------------------------------ */

	public static function event( $id ) {
		global $wpdb;
		$e = WPNL_DB::table( 'events' );
		$c = WPNL_DB::table( 'campaigns' );
		return $wpdb->get_row( $wpdb->prepare( "SELECT e.*, c.name AS campaign_name FROM $e e LEFT JOIN $c c ON c.id = e.campaign_id WHERE e.id = %d", (int) $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * Events for the admin list, newest first, with item totals.
	 *
	 * @param int $campaign_id 0 for all.
	 */
	public static function events( $campaign_id = 0 ) {
		global $wpdb;
		$e     = WPNL_DB::table( 'events' );
		$c     = WPNL_DB::table( 'campaigns' );
		$i     = WPNL_DB::table( 'items' );
		$where = $campaign_id ? $wpdb->prepare( 'WHERE e.campaign_id = %d', (int) $campaign_id ) : '';
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- $where is prepared above.
		return $wpdb->get_results( "SELECT e.*, c.name AS campaign_name, COUNT(i.id) AS item_count, COALESCE(SUM(i.qty_needed),0) AS total_needed, COALESCE(SUM(i.qty_reserved),0) AS total_reserved FROM $e e LEFT JOIN $c c ON c.id = e.campaign_id LEFT JOIN $i i ON i.event_id = e.id $where GROUP BY e.id ORDER BY e.event_start DESC LIMIT 500" );
	}

	/**
	 * Events a needs-list shortcode shows: open, sign-ups not closed, active
	 * campaign (or none), soonest first.
	 *
	 * @param int $event_id    Only this event (0 = any).
	 * @param int $campaign_id Only this campaign (0 = any).
	 */
	public static function public_events( $event_id = 0, $campaign_id = 0 ) {
		global $wpdb;
		$e    = WPNL_DB::table( 'events' );
		$c    = WPNL_DB::table( 'campaigns' );
		$sql  = "SELECT e.*, c.name AS campaign_name FROM $e e LEFT JOIN $c c ON c.id = e.campaign_id WHERE e.status = 'open' AND ( e.signup_close IS NULL OR e.signup_close > %s ) AND ( e.campaign_id IS NULL OR c.is_active = 1 )";
		$args = array( WPNL_Util::now() );
		if ( $event_id ) {
			$sql   .= ' AND e.id = %d';
			$args[] = (int) $event_id;
		}
		if ( $campaign_id ) {
			$sql   .= ' AND e.campaign_id = %d';
			$args[] = (int) $campaign_id;
		}
		$sql .= ' ORDER BY e.event_start ASC LIMIT 50';
		return $wpdb->get_results( $wpdb->prepare( $sql, $args ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- built from fixed fragments with placeholders.
	}

	/** Can people reserve items for this event right now? */
	public static function event_open( $event ) {
		if ( ! $event || 'open' !== $event->status ) {
			return false;
		}
		if ( ! empty( $event->signup_close ) && $event->signup_close <= WPNL_Util::now() ) {
			return false;
		}
		if ( ! empty( $event->campaign_id ) ) {
			$c = self::campaign( $event->campaign_id );
			if ( $c && ! $c->is_active ) {
				return false;
			}
		}
		return true;
	}

	/** The most one reservation may take for this event (event setting, else site default). */
	public static function per_max( $event ) {
		$own = $event ? (int) $event->max_per_reservation : 0;
		return $own > 0 ? WPNL_Qty::bound( $own, 1 ) : WPNL_Settings::max_per_reservation();
	}

	/** @return int|WP_Error */
	public static function save_event( $id, array $raw ) {
		global $wpdb;
		$errors = new WP_Error();

		$title = WPNL_Util::text( self::raw( $raw, 'title' ), self::TITLE_MAX );
		if ( '' === $title ) {
			$errors->add( 'wpnl_title', __( 'Enter an event name.', 'wp-needs-list' ) );
		}
		$campaign_id = WPNL_Util::id( self::raw( $raw, 'campaign_id' ) );
		if ( $campaign_id && ! self::campaign( $campaign_id ) ) {
			$errors->add( 'wpnl_campaign', __( 'Choose a campaign from the list.', 'wp-needs-list' ) );
		}
		$start = WPNL_Util::datetime( self::raw( $raw, 'event_start' ) );
		if ( null === $start ) {
			$errors->add( 'wpnl_start', __( 'Enter the event date and time.', 'wp-needs-list' ) );
		}
		$close_raw = self::raw( $raw, 'signup_close' );
		$close     = null;
		if ( is_string( $close_raw ) && '' !== trim( $close_raw ) ) {
			$close = WPNL_Util::datetime( $close_raw );
			if ( null === $close ) {
				$errors->add( 'wpnl_close', __( 'The sign-up closing date and time is not valid.', 'wp-needs-list' ) );
			}
		}
		$max_raw = self::raw( $raw, 'max_per_reservation' );
		$max     = 0;
		if ( is_string( $max_raw ) && '' !== trim( $max_raw ) ) {
			$max = WPNL_Qty::admin_amount( $max_raw );
			if ( null === $max ) {
				$errors->add( 'wpnl_max', __( 'Maximum per reservation must be a whole number from 1 to 1,000,000, or blank for the site default.', 'wp-needs-list' ) );
			}
		}
		if ( $errors->has_errors() ) {
			return $errors;
		}

		$data = array(
			'campaign_id'         => $campaign_id ? $campaign_id : null,
			'title'               => $title,
			'description'         => WPNL_Util::textarea( self::raw( $raw, 'description' ), self::EVENT_DESC ),
			'location'            => WPNL_Util::text( self::raw( $raw, 'location' ), self::LOCATION_MAX ),
			'event_start'         => $start,
			'signup_close'        => $close,
			'max_per_reservation' => (int) $max,
			'status'              => WPNL_Util::enum( self::raw( $raw, 'status' ), self::STATUSES, 'open' ),
			'updated_at'          => WPNL_Util::now(),
			'updated_by'          => get_current_user_id(),
		);
		$fmt  = array( '%d', '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%s', '%d' );
		$t    = WPNL_DB::table( 'events' );
		if ( null === $data['campaign_id'] || null === $data['signup_close'] ) {
			// $wpdb formats would turn null into 0 / ''; write NULL explicitly after the save.
			$nulls = array_keys( array_filter( array( 'campaign_id' => null === $data['campaign_id'], 'signup_close' => null === $data['signup_close'] ) ) );
		} else {
			$nulls = array();
		}

		if ( $id ) {
			if ( ! self::event( $id ) ) {
				return new WP_Error( 'wpnl_missing', __( 'That event no longer exists.', 'wp-needs-list' ) );
			}
			if ( false === $wpdb->update( $t, $data, array( 'id' => (int) $id ), $fmt, array( '%d' ) ) ) {
				return new WP_Error( 'wpnl_db', __( 'The event could not be saved.', 'wp-needs-list' ) );
			}
			WPNL_Audit::log( 'event_update', 'event', $id, $title );
		} else {
			$data['created_at'] = $data['updated_at'];
			$data['created_by'] = $data['updated_by'];
			$fmt[]              = '%s';
			$fmt[]              = '%d';
			if ( false === $wpdb->insert( $t, $data, $fmt ) ) {
				return new WP_Error( 'wpnl_db', __( 'The event could not be saved.', 'wp-needs-list' ) );
			}
			$id = (int) $wpdb->insert_id;
			WPNL_Audit::log( 'event_create', 'event', $id, $title );
		}
		foreach ( $nulls as $col ) {
			// $col comes from the fixed list above, never from input.
			$wpdb->query( $wpdb->prepare( "UPDATE $t SET $col = NULL WHERE id = %d", (int) $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}
		return (int) $id;
	}

	/** Delete an event and its items. Refused once anyone has reserved for it, so the report keeps its history. */
	public static function delete_event( $id ) {
		global $wpdb;
		$ev = self::event( $id );
		if ( ! $ev ) {
			return new WP_Error( 'wpnl_missing', __( 'That event no longer exists.', 'wp-needs-list' ) );
		}
		$r = WPNL_DB::table( 'reservations' );
		if ( (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $r WHERE event_id = %d", (int) $id ) ) > 0 ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			return new WP_Error( 'wpnl_in_use', __( 'People have reserved items for this event, so it cannot be deleted. Set its status to Closed instead; the reservations stay in the report.', 'wp-needs-list' ) );
		}
		$wpdb->query( 'START TRANSACTION' );
		$a = $wpdb->delete( WPNL_DB::table( 'items' ), array( 'event_id' => (int) $id ), array( '%d' ) );
		$b = $wpdb->delete( WPNL_DB::table( 'events' ), array( 'id' => (int) $id ), array( '%d' ) );
		if ( false === $a || false === $b ) {
			$wpdb->query( 'ROLLBACK' );
			return new WP_Error( 'wpnl_db', __( 'The event could not be deleted.', 'wp-needs-list' ) );
		}
		$wpdb->query( 'COMMIT' );
		WPNL_Audit::log( 'event_delete', 'event', $id, $ev->title );
		return true;
	}

	/* ---------------------------------------------------------------------
	 * Items.
	 * ------------------------------------------------------------------ */

	public static function items( $event_id ) {
		global $wpdb;
		$t = WPNL_DB::table( 'items' );
		return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $t WHERE event_id = %d ORDER BY sort_order ASC, id ASC LIMIT 1000", (int) $event_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	public static function item( $id ) {
		global $wpdb;
		$t = WPNL_DB::table( 'items' );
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
		$event_id = WPNL_Util::id( self::raw( $raw, 'event_id' ) );
		if ( ! $event_id || ! self::event( $event_id ) ) {
			return new WP_Error( 'wpnl_event', __( 'That event no longer exists.', 'wp-needs-list' ) );
		}
		$name = WPNL_Util::text( self::raw( $raw, 'name' ), self::ITEM_MAX );
		if ( '' === $name ) {
			$errors->add( 'wpnl_name', __( 'Enter the item name.', 'wp-needs-list' ) );
		}
		$needed = WPNL_Qty::admin_amount( self::raw( $raw, 'qty_needed' ) );
		if ( null === $needed ) {
			$errors->add( 'wpnl_qty', __( 'Quantity needed must be a whole number from 1 to 1,000,000.', 'wp-needs-list' ) );
		}
		$image = WPNL_Util::image_url( self::raw( $raw, 'image_url' ) );
		if ( null === $image ) {
			$errors->add( 'wpnl_image', __( 'The image URL must be a complete https:// address (at most 2,048 characters), or blank.', 'wp-needs-list' ) );
		}
		if ( $errors->has_errors() ) {
			return $errors;
		}
		$t    = WPNL_DB::table( 'items' );
		$now  = WPNL_Util::now();
		$desc = WPNL_Util::textarea( self::raw( $raw, 'description' ), self::ITEM_DESC );
		$sort = WPNL_Util::int_in( self::raw( $raw, 'sort_order' ), 0, self::SORT_MAX, 0 );

		if ( $id ) {
			$item = self::item( $id );
			if ( ! $item || (int) $item->event_id !== $event_id ) {
				return new WP_Error( 'wpnl_missing', __( 'That item no longer exists.', 'wp-needs-list' ) );
			}
			// Conditional on the live reserved count, so a reservation landing at the
			// same moment can never leave reserved > needed.
			$sql  = "UPDATE $t SET name = %s, description = %s, image_url = %s, qty_needed = %d, sort_order = %d, updated_at = %s WHERE id = %d AND qty_reserved <= %d"; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$rows = $wpdb->query( $wpdb->prepare( $sql, $name, $desc, $image, $needed, $sort, $now, (int) $id, $needed ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			if ( false === $rows ) {
				return new WP_Error( 'wpnl_db', __( 'The item could not be saved.', 'wp-needs-list' ) );
			}
			if ( 0 === (int) $rows ) {
				// Either nothing changed, or the new quantity is below what is already reserved.
				$fresh = self::item( $id );
				if ( $fresh && (int) $fresh->qty_reserved > $needed ) {
					return new WP_Error(
						'wpnl_below',
						sprintf(
							/* translators: %s: number already reserved */
							__( 'Quantity needed cannot be lower than the %s already reserved. Cancel reservations in the report first if you need to reduce it.', 'wp-needs-list' ),
							number_format_i18n( (int) $fresh->qty_reserved )
						)
					);
				}
			}
			WPNL_Audit::log( 'item_update', 'item', $id, $name . ' x' . $needed );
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
			return new WP_Error( 'wpnl_db', __( 'The item could not be saved.', 'wp-needs-list' ) );
		}
		$id = (int) $wpdb->insert_id;
		WPNL_Audit::log( 'item_create', 'item', $id, $name . ' x' . $needed );
		return $id;
	}

	/** Delete an item. Refused once anyone has reserved it. */
	public static function delete_item( $id ) {
		global $wpdb;
		$item = self::item( $id );
		if ( ! $item ) {
			return new WP_Error( 'wpnl_missing', __( 'That item no longer exists.', 'wp-needs-list' ) );
		}
		$r = WPNL_DB::table( 'reservations' );
		if ( (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $r WHERE item_id = %d", (int) $id ) ) > 0 ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			return new WP_Error( 'wpnl_in_use', __( 'This item has reservations, so it cannot be deleted. Cancel them in the report first, or close the event.', 'wp-needs-list' ) );
		}
		$wpdb->delete( WPNL_DB::table( 'items' ), array( 'id' => (int) $id ), array( '%d' ) );
		WPNL_Audit::log( 'item_delete', 'item', $id, $item->name );
		return true;
	}
}
