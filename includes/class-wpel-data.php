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

	/** Campaign statuses. Archived: hidden from the public page and the main admin list, reservations kept. */
	const STATUSES = array( 'open', 'closed', 'archived' );

	/** Word an Administrator types to delete a campaign permanently. */
	const PURGE_PHRASE = 'DELETE';

	/** Most items one reorder request may carry (same as the items() limit). */
	const REORDER_MAX = 1000;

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
	public static function events( $archived = null ) {
		if ( ! WPEL_Access::is_staff() ) {
			return array(); // Includes closed and archived campaigns, which visitors never see.
		}
		global $wpdb;
		$e     = WPEL_DB::table( 'events' );
		$i     = WPEL_DB::table( 'items' );
		$a     = WPEL_DB::table( 'attendees' );
		$scope = WPEL_Access::scope();
		// null: every campaign (report filter); false: not archived (main list); true: archived only.
		$where = null === $archived ? '' : ( $archived ? " AND e.status = 'archived'" : " AND e.status <> 'archived'" ); // Fixed fragments only.
		$sql   = "SELECT e.*, COUNT(i.id) AS item_count, COALESCE(SUM(i.qty_needed),0) AS total_needed, COALESCE(SUM(i.qty_reserved),0) AS total_reserved, ( SELECT COALESCE(SUM(a.party_size),0) FROM $a a WHERE a.event_id = e.id AND a.status = 'active' ) AS attending FROM $e e LEFT JOIN $i i ON i.event_id = e.id WHERE ( %d = 0 OR e.owner_id = %d )$where GROUP BY e.id ORDER BY e.event_start DESC LIMIT 500";
		return $wpdb->get_results( $wpdb->prepare( $sql, $scope, $scope ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- fixed SQL fragments with placeholders.
	}

	/** A campaign the current user may see and change in the admin, or null. */
	public static function own_event( $id ) {
		$id = WPEL_Util::id( $id ); // Strict: "2abc", "-2", "2.0" and arrays are refused, not coerced.
		$ev = $id ? self::event( $id ) : null;
		if ( WPEL_Access::can_event( $ev ) ) {
			return $ev;
		}
		if ( WPEL_Access::is_staff() ) {
			WPEL_Access::log_denied( $ev );
		}
		return null;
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
		$allowed = WPEL_Access::check( WPEL_DB::CAP );
		if ( true !== $allowed ) {
			return $allowed;
		}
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
		// Sign up to Attend: on only for exactly "1"; the party limit is always stored valid.
		$rsvp_on   = '1' === self::raw( $raw, 'rsvp_enabled' ) ? 1 : 0;
		$rsvp_raw  = self::raw( $raw, 'rsvp_max' );
		$rsvp_max  = WPEL_Attendees::PARTY_DEFAULT;
		if ( is_string( $rsvp_raw ) && '' !== trim( $rsvp_raw ) ) {
			$rsvp_max = WPEL_Attendees::admin_party_max( $rsvp_raw );
			if ( null === $rsvp_max ) {
				/* translators: %s: largest party size allowed */
				$errors->add( 'wpel_rsvp_max', sprintf( __( 'Most people per sign-up must be a whole number from 1 to %s.', 'wp-event-list' ), number_format_i18n( WPEL_Attendees::PARTY_CAP ) ) );
			}
		} elseif ( ! is_string( $rsvp_raw ) ) {
			$errors->add( 'wpel_rsvp_max', __( 'Most people per sign-up is not valid.', 'wp-event-list' ) );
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
			'rsvp_enabled'        => $rsvp_on,
			'rsvp_max'            => (int) $rsvp_max,
		);
		$fmt = array( '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%s', '%d', '%d', '%d' );
		if ( $owner ) {
			$data['owner_id'] = $owner;
			$fmt[]            = '%d';
		}
		$t   = WPEL_DB::table( 'events' ); // $wpdb->insert() and update() write a null value as SQL NULL.

		if ( $id ) {
			$before = self::event( $id );
			if ( ! $before ) {
				return new WP_Error( 'wpel_missing', __( 'That campaign no longer exists.', 'wp-event-list' ) );
			}
			if ( false === $wpdb->update( $t, $data, array( 'id' => (int) $id ), $fmt, array( '%d' ) ) ) {
				return new WP_Error( 'wpel_db', __( 'The campaign could not be saved.', 'wp-event-list' ) );
			}
			// Logged only once the change is saved, so the log never reports one that failed.
			if ( $owner && (int) $before->owner_id !== $owner ) {
				WPEL_Audit::log( 'event_owner', 'event', $id, 'owner ' . (int) $before->owner_id . ' -> ' . $owner );
			}
			WPEL_Audit::log( 'event_update', 'event', $id, $title . ' (' . WPEL_Audit::changes( $before, $data ) . ')' );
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
		return (int) $id;
	}

	/** Delete a campaign and its items. Refused once anyone has reserved or signed up to attend, so the reports keep their history. */
	public static function delete_event( $id ) {
		$allowed = WPEL_Access::check( WPEL_DB::CAP );
		if ( true !== $allowed ) {
			return $allowed;
		}
		global $wpdb;
		$ev = self::own_event( $id );
		if ( ! $ev ) {
			return new WP_Error( 'wpel_missing', __( 'That campaign no longer exists.', 'wp-event-list' ) );
		}
		// Every sign-up locks the campaign row first, so with the lock held the counts
		// below cannot change before the delete: no sign-up can be left without its campaign.
		$wpdb->query( 'START TRANSACTION' );
		if ( ! WPEL_Duplicates::lock_event( (int) $id ) ) {
			$wpdb->query( 'ROLLBACK' );
			return new WP_Error( 'wpel_db', __( 'The campaign could not be deleted.', 'wp-event-list' ) );
		}
		if ( self::reservation_count( (int) $id ) > 0 || WPEL_Attendees::count_for( (int) $id ) > 0 ) {
			$wpdb->query( 'ROLLBACK' );
			return new WP_Error( 'wpel_in_use', __( 'People have reserved items or signed up to attend this campaign, so it cannot be deleted here. Archive it instead: it leaves the list and the sign-ups stay in the reports. An Administrator can then delete it permanently, with its sign-ups, from the Archived campaigns.', 'wp-event-list' ) );
		}
		$a = $wpdb->delete( WPEL_DB::table( 'items' ), array( 'event_id' => (int) $id ), array( '%d' ) );
		$b = $wpdb->delete( WPEL_DB::table( 'events' ), array( 'id' => (int) $id ), array( '%d' ) );
		if ( false === $a || 1 !== (int) $b ) {
			$wpdb->query( 'ROLLBACK' );
			return new WP_Error( 'wpel_db', __( 'The campaign could not be deleted.', 'wp-event-list' ) );
		}
		WPEL_Audit::log( 'event_delete', 'event', $id, $ev->title . ' (' . (int) $a . ' items)' );
		$wpdb->query( 'COMMIT' );
		return true;
	}

	/**
	 * Archive a campaign (status archived) or restore it (status closed, so it
	 * is not published again by accident). Owner rules apply.
	 *
	 * @return true|WP_Error
	 */
	public static function set_archived( $id, $archive ) {
		$allowed = WPEL_Access::check( WPEL_DB::CAP );
		if ( true !== $allowed ) {
			return $allowed;
		}
		global $wpdb;
		$ev = self::own_event( $id );
		if ( ! $ev ) {
			return new WP_Error( 'wpel_missing', __( 'That campaign no longer exists.', 'wp-event-list' ) );
		}
		$status = $archive ? 'archived' : 'closed';
		if ( $archive === ( 'archived' === $ev->status ) ) {
			return true; // Already there.
		}
		$ok = $wpdb->update(
			WPEL_DB::table( 'events' ),
			array(
				'status'     => $status,
				'updated_at' => WPEL_Util::now(),
				'updated_by' => get_current_user_id(),
			),
			array( 'id' => (int) $ev->id ),
			array( '%s', '%s', '%d' ),
			array( '%d' )
		);
		if ( false === $ok ) {
			return new WP_Error( 'wpel_db', __( 'The campaign could not be updated.', 'wp-event-list' ) );
		}
		WPEL_Audit::log( $archive ? 'event_archive' : 'event_restore', 'event', (int) $ev->id, $ev->title );
		return true;
	}

	/**
	 * Delete an archived campaign for good, with its items, every reservation
	 * and every attendance sign-up (names, emails, phones). Administrators only; the caller
	 * also checks the nonce. Needs the warning tick and the typed word.
	 *
	 * @return array|WP_Error Counts deleted: items, reservations, attendees.
	 */
	public static function purge_event( $id, $ack, $phrase ) {
		global $wpdb;
		if ( ! current_user_can( 'manage_options' ) ) {
			return new WP_Error( 'wpel_cap', __( 'Only Administrators can delete a campaign permanently.', 'wp-event-list' ) );
		}
		$ev = self::own_event( $id );
		if ( ! $ev ) {
			return new WP_Error( 'wpel_missing', __( 'That campaign no longer exists.', 'wp-event-list' ) );
		}
		if ( 'archived' !== $ev->status ) {
			return new WP_Error( 'wpel_not_archived', __( 'Archive the campaign before deleting it permanently.', 'wp-event-list' ) );
		}
		$phrase = is_string( $phrase ) ? trim( wp_unslash( $phrase ) ) : '';
		if ( empty( $ack ) || self::PURGE_PHRASE !== $phrase ) {
			return new WP_Error( 'wpel_confirm', __( 'To delete permanently, tick the box and type DELETE.', 'wp-event-list' ) );
		}
		$r  = WPEL_DB::table( 'reservations' );
		$id = (int) $ev->id;
		$wpdb->query( 'START TRANSACTION' );
		$res   = $wpdb->delete( $r, array( 'event_id' => $id ), array( '%d' ) );
		$att   = $wpdb->delete( WPEL_DB::table( 'attendees' ), array( 'event_id' => $id ), array( '%d' ) );
		$items = $wpdb->delete( WPEL_DB::table( 'items' ), array( 'event_id' => $id ), array( '%d' ) );
		$evs   = $wpdb->delete( WPEL_DB::table( 'events' ), array( 'id' => $id ), array( '%d' ) );
		if ( false === $res || false === $att || false === $items || 1 !== (int) $evs ) {
			$wpdb->query( 'ROLLBACK' );
			return new WP_Error( 'wpel_db', __( 'The campaign could not be deleted. Nothing was changed.', 'wp-event-list' ) );
		}
		// The log keeps the title and counts only, never anyone's details.
		WPEL_Audit::log( 'event_purge', 'event', $id, $ev->title . ' (' . (int) $items . ' items, ' . (int) $res . ' reservations, ' . (int) $att . ' attendance sign-ups)' );
		$wpdb->query( 'COMMIT' );
		return array(
			'items'        => (int) $items,
			'reservations' => (int) $res,
			'attendees'    => (int) $att,
		);
	}

	/** Reservations (any status) recorded for a campaign. */
	public static function reservation_count( $event_id ) {
		global $wpdb;
		$r = WPEL_DB::table( 'reservations' );
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $r WHERE event_id = %d", (int) $event_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * Copy a campaign and its items as a new, Closed campaign, ready for a new
	 * date: every reserved count starts at 0, no reservations or attendance
	 * sign-ups are copied (the Sign up to Attend settings are), and
	 * the sign-up open and close times are cleared. The copy belongs to the
	 * current user. Owner rules apply to the original.
	 *
	 * @return int|WP_Error The new campaign's id.
	 */
	public static function duplicate_event( $id ) {
		$allowed = WPEL_Access::check( WPEL_DB::CAP );
		if ( true !== $allowed ) {
			return $allowed;
		}
		global $wpdb;
		$ev = self::own_event( $id );
		if ( ! $ev ) {
			return new WP_Error( 'wpel_missing', __( 'That campaign no longer exists.', 'wp-event-list' ) );
		}
		$now   = WPEL_Util::now();
		$user  = (int) get_current_user_id();
		/* translators: %s: campaign name */
		$title = WPEL_Util::cap( sprintf( __( '%s (copy)', 'wp-event-list' ), $ev->title ), self::TITLE_MAX );
		$items = self::items( (int) $ev->id );
		$wpdb->query( 'START TRANSACTION' );
		$ok = $wpdb->insert(
			WPEL_DB::table( 'events' ),
			array(
				'title'               => $title,
				'description'         => (string) $ev->description,
				'location'            => (string) $ev->location,
				'event_start'         => (string) $ev->event_start,
				'image_url'           => (string) $ev->image_url,
				'info_url'            => (string) $ev->info_url,
				'max_per_reservation' => (int) $ev->max_per_reservation,
				'status'              => 'closed',
				'created_at'          => $now,
				'updated_at'          => $now,
				'created_by'          => $user,
				'updated_by'          => $user,
				'owner_id'            => $user,
				'rsvp_enabled'        => WPEL_Attendees::enabled( $ev ) ? 1 : 0,
				'rsvp_max'            => WPEL_Attendees::party_max( $ev ),
			),
			array( '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%s', '%s', '%d', '%d', '%d', '%d', '%d' )
		);
		$new = $ok ? (int) $wpdb->insert_id : 0;
		if ( ! $new ) {
			$wpdb->query( 'ROLLBACK' );
			return new WP_Error( 'wpel_db', __( 'The campaign could not be copied.', 'wp-event-list' ) );
		}
		foreach ( $items as $it ) {
			$ok = $wpdb->insert(
				WPEL_DB::table( 'items' ),
				array(
					'event_id'     => $new,
					'sort_order'   => (int) $it->sort_order,
					'name'         => (string) $it->name,
					'description'  => (string) $it->description,
					'image_url'    => (string) $it->image_url,
					'qty_needed'   => (int) $it->qty_needed,
					'qty_reserved' => 0,
					'created_at'   => $now,
					'updated_at'   => $now,
				),
				array( '%d', '%d', '%s', '%s', '%s', '%d', '%d', '%s', '%s' )
			);
			if ( false === $ok ) {
				$wpdb->query( 'ROLLBACK' );
				return new WP_Error( 'wpel_db', __( 'The campaign could not be copied.', 'wp-event-list' ) );
			}
		}
		WPEL_Audit::log( 'event_duplicate', 'event', $new, 'copy of ' . (int) $ev->id . ': ' . $title . ' (' . count( $items ) . ' items)' );
		$wpdb->query( 'COMMIT' );
		return $new;
	}

	/** How many archived campaigns the current user may see. */
	public static function archived_count() {
		return count( self::events( true ) );
	}

	/* ---------------------------------------------------------------------
	 * Items.
	 * ------------------------------------------------------------------ */

	/**
	 * Save a new item order for one campaign in one request. $order must list
	 * every item of the campaign exactly once, as strict ids; anything else
	 * (a missing, extra, repeated or foreign id) refuses the whole request.
	 *
	 * @return true|WP_Error
	 */
	public static function reorder_items( $event_id, $order ) {
		$allowed = WPEL_Access::check( WPEL_DB::CAP );
		if ( true !== $allowed ) {
			return $allowed;
		}
		global $wpdb;
		$ev = self::own_event( $event_id );
		if ( ! $ev ) {
			return new WP_Error( 'wpel_missing', __( 'That campaign no longer exists.', 'wp-event-list' ) );
		}
		if ( ! is_array( $order ) || ! $order || count( $order ) > self::REORDER_MAX ) {
			return new WP_Error( 'wpel_order', __( 'The new order could not be read. Reload the page and try again.', 'wp-event-list' ) );
		}
		$ids = array();
		foreach ( array_values( $order ) as $raw ) {
			$item_id = WPEL_Util::id( $raw );
			if ( ! $item_id || isset( $ids[ $item_id ] ) ) {
				return new WP_Error( 'wpel_order', __( 'The new order could not be read. Reload the page and try again.', 'wp-event-list' ) );
			}
			$ids[ $item_id ] = true;
		}
		$have = array();
		foreach ( self::items( (int) $ev->id ) as $it ) {
			$have[ (int) $it->id ] = true;
		}
		if ( count( $have ) !== count( $ids ) || array_diff_key( $ids, $have ) ) {
			return new WP_Error( 'wpel_order', __( 'The list of items has changed since the page was loaded. Reload the page and try again.', 'wp-event-list' ) );
		}
		$t   = WPEL_DB::table( 'items' );
		$now = WPEL_Util::now();
		$pos = 0;
		$wpdb->query( 'START TRANSACTION' );
		foreach ( array_keys( $ids ) as $item_id ) {
			++$pos;
			// Bound to the campaign too, so even a race cannot touch another campaign's item.
			$ok = $wpdb->update( $t, array( 'sort_order' => $pos, 'updated_at' => $now ), array( 'id' => $item_id, 'event_id' => (int) $ev->id ), array( '%d', '%s' ), array( '%d', '%d' ) );
			if ( false === $ok ) {
				$wpdb->query( 'ROLLBACK' );
				return new WP_Error( 'wpel_db', __( 'The new order could not be saved.', 'wp-event-list' ) );
			}
		}
		WPEL_Audit::log( 'item_reorder', 'event', (int) $ev->id, $pos . ' items' );
		$wpdb->query( 'COMMIT' );
		return true;
	}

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
		$allowed = WPEL_Access::check( WPEL_DB::CAP );
		if ( true !== $allowed ) {
			return $allowed;
		}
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
				if ( ! $fresh ) {
					return new WP_Error( 'wpel_missing', __( 'That item no longer exists.', 'wp-event-list' ) ); // Deleted meanwhile.
				}
				if ( (int) $fresh->qty_reserved > $needed ) {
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
			$changes = WPEL_Audit::changes(
				$item,
				array(
					'name'        => $name,
					'description' => $desc,
					'image_url'   => $image,
					'qty_needed'  => $needed,
					'sort_order'  => $sort,
				)
			);
			WPEL_Audit::log( 'item_update', 'item', $id, $name . ' x' . $needed . ' (' . $changes . ')' );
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
		$allowed = WPEL_Access::check( WPEL_DB::CAP );
		if ( true !== $allowed ) {
			return $allowed;
		}
		global $wpdb;
		$item = self::item( $id );
		if ( ! $item || ! self::own_event( (int) $item->event_id ) ) {
			return new WP_Error( 'wpel_missing', __( 'That item no longer exists.', 'wp-event-list' ) );
		}
		$r = WPEL_DB::table( 'reservations' );
		// Locked as in delete_event(), so nobody can reserve the item between the count and the delete.
		$wpdb->query( 'START TRANSACTION' );
		if ( ! WPEL_Duplicates::lock_event( (int) $item->event_id ) ) {
			$wpdb->query( 'ROLLBACK' );
			return new WP_Error( 'wpel_db', __( 'The item could not be deleted.', 'wp-event-list' ) );
		}
		if ( (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $r WHERE item_id = %d", (int) $id ) ) > 0 ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( 'ROLLBACK' );
			return new WP_Error( 'wpel_in_use', __( 'This item has reservations, so it cannot be deleted. Cancel them in the report first, or close the campaign.', 'wp-event-list' ) );
		}
		if ( 1 !== (int) $wpdb->delete( WPEL_DB::table( 'items' ), array( 'id' => (int) $id ), array( '%d' ) ) ) {
			$wpdb->query( 'ROLLBACK' );
			return new WP_Error( 'wpel_db', __( 'The item could not be deleted.', 'wp-event-list' ) );
		}
		WPEL_Audit::log( 'item_delete', 'item', $id, $item->name . ' (campaign ' . (int) $item->event_id . ')' );
		$wpdb->query( 'COMMIT' );
		return true;
	}
}
