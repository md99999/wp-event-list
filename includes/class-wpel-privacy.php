<?php
/**
 * WordPress privacy tools (Tools > Export / Erase Personal Data): reservations
 * and attendance sign-ups are found by the email address the visitor gave.
 * Erasing keeps the row (so item counts and headcounts stay correct) but
 * replaces the name, email and phone.
 *
 * @package WPEventList
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPEL_Privacy {

	const PAGE_SIZE = 100;

	public static function init() {
		add_filter( 'wp_privacy_personal_data_exporters', array( __CLASS__, 'register_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( __CLASS__, 'register_eraser' ) );
		add_action( 'admin_init', array( __CLASS__, 'policy_text' ) );
	}

	public static function register_exporter( $exporters ) {
		$exporters['wp-event-list'] = array(
			'exporter_friendly_name' => __( 'Event List reservations and attendance sign-ups', 'wp-event-list' ),
			'callback'               => array( __CLASS__, 'export' ),
		);
		return $exporters;
	}

	public static function register_eraser( $erasers ) {
		$erasers['wp-event-list'] = array(
			'eraser_friendly_name' => __( 'Event List reservations and attendance sign-ups', 'wp-event-list' ),
			'callback'             => array( __CLASS__, 'erase' ),
		);
		return $erasers;
	}

	private static function rows( $email, $page ) {
		global $wpdb;
		$r = WPEL_DB::table( 'reservations' );
		$i = WPEL_DB::table( 'items' );
		$e = WPEL_DB::table( 'events' );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $wpdb->get_results( $wpdb->prepare( "SELECT r.*, i.name AS item_name, e.title AS event_title FROM $r r LEFT JOIN $i i ON i.id = r.item_id LEFT JOIN $e e ON e.id = r.event_id WHERE r.email = %s ORDER BY r.id ASC LIMIT %d OFFSET %d", $email, self::PAGE_SIZE, ( max( 1, (int) $page ) - 1 ) * self::PAGE_SIZE ) );
	}

	private static function attendee_rows( $email, $page ) {
		global $wpdb;
		$a = WPEL_DB::table( 'attendees' );
		$e = WPEL_DB::table( 'events' );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $wpdb->get_results( $wpdb->prepare( "SELECT a.*, e.title AS event_title FROM $a a LEFT JOIN $e e ON e.id = a.event_id WHERE a.email = %s ORDER BY a.id ASC LIMIT %d OFFSET %d", $email, self::PAGE_SIZE, ( max( 1, (int) $page ) - 1 ) * self::PAGE_SIZE ) );
	}

	public static function export( $email, $page = 1 ) {
		// WordPress checks this too before it runs the tool. An error, not an empty
		// result, so nobody takes a refusal for "nothing found".
		$allowed = WPEL_Access::check( 'export_others_personal_data' );
		if ( true !== $allowed ) {
			return $allowed;
		}
		$email = strtolower( sanitize_email( (string) $email ) );
		$data  = array();
		$rows  = '' === $email ? array() : self::rows( $email, $page );
		$atts  = '' === $email ? array() : self::attendee_rows( $email, $page );
		foreach ( $atts as $row ) {
			$data[] = array(
				'group_id'    => 'wpel-attendees',
				'group_label' => __( 'Event List attendance sign-ups', 'wp-event-list' ),
				'item_id'     => 'wpel-attendee-' . (int) $row->id,
				'data'        => array(
					array( 'name' => __( 'Campaign', 'wp-event-list' ), 'value' => (string) $row->event_title ),
					array( 'name' => __( 'Number of people', 'wp-event-list' ), 'value' => (string) (int) $row->party_size ),
					array( 'name' => __( 'Name', 'wp-event-list' ), 'value' => (string) $row->name ),
					array( 'name' => __( 'Email', 'wp-event-list' ), 'value' => (string) $row->email ),
					array( 'name' => __( 'Phone', 'wp-event-list' ), 'value' => (string) $row->phone ),
					array( 'name' => __( 'Signed up at', 'wp-event-list' ), 'value' => (string) $row->created_at ),
				),
			);
		}
		foreach ( $rows as $row ) {
			$data[] = array(
				'group_id'    => 'wpel-reservations',
				'group_label' => __( 'Event List reservations', 'wp-event-list' ),
				'item_id'     => 'wpel-reservation-' . (int) $row->id,
				'data'        => array(
					array( 'name' => __( 'Campaign', 'wp-event-list' ), 'value' => (string) $row->event_title ),
					array( 'name' => __( 'Item', 'wp-event-list' ), 'value' => (string) $row->item_name ),
					array( 'name' => __( 'Quantity', 'wp-event-list' ), 'value' => (string) (int) $row->qty ),
					array( 'name' => __( 'Name', 'wp-event-list' ), 'value' => (string) $row->name ),
					array( 'name' => __( 'Email', 'wp-event-list' ), 'value' => (string) $row->email ),
					array( 'name' => __( 'Phone', 'wp-event-list' ), 'value' => (string) $row->phone ),
					array( 'name' => __( 'Reserved at', 'wp-event-list' ), 'value' => (string) $row->created_at ),
				),
			);
		}
		if ( $data ) {
			// Counts only: naming the person would put personal data in the log.
			WPEL_Audit::log( 'privacy_export', 'privacy', 0, count( $rows ) . ' reservations, ' . count( $atts ) . ' attendance sign-ups' );
		}
		return array(
			'data' => $data,
			'done' => count( $rows ) < self::PAGE_SIZE && count( $atts ) < self::PAGE_SIZE,
		);
	}

	public static function erase( $email, $page = 1 ) {
		$allowed = WPEL_Access::check( 'erase_others_personal_data' );
		if ( true !== $allowed ) {
			return $allowed;
		}
		global $wpdb;
		$email = strtolower( sanitize_email( (string) $email ) );
		if ( '' === $email ) {
			return array( 'items_removed' => false, 'items_retained' => false, 'messages' => array(), 'done' => true );
		}
		$removed = false;
		$failed  = false;
		$done    = true;
		// Fixed list of tables; always page 1, since erased rows no longer match the email.
		foreach ( array( 'reservations' => 'reservation', 'attendees' => 'attendee' ) as $table => $type ) {
			$t   = WPEL_DB::table( $table );
			$ids = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM $t WHERE email = %s LIMIT %d", $email, self::PAGE_SIZE ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$erased = 0;
			foreach ( $ids as $id ) {
				$ok = $wpdb->update(
					$t,
					array(
						'name'    => __( '[erased]', 'wp-event-list' ),
						'email'   => '',
						'phone'   => '',
						'user_id' => 0, // The account would still identify the person.
					),
					array( 'id' => (int) $id ),
					array( '%s', '%s', '%s', '%d' ),
					array( '%d' )
				);
				if ( false === $ok ) {
					$failed = true;
				} else {
					$removed = true;
					++$erased;
				}
			}
			if ( $ids ) {
				WPEL_Audit::log( 'privacy_erase', $type, 0, $erased . ' of ' . count( $ids ) . ' rows' );
			}
			$done = $done && count( $ids ) < self::PAGE_SIZE;
		}
		return array(
			'items_removed'  => $removed,
			'items_retained' => $failed,
			'messages'       => $failed ? array( __( 'Some Event List sign-ups could not be erased because of a database error. Please run the erasure again.', 'wp-event-list' ) ) : array(),
			'done'           => $done || $failed, // Rows that fail would match again on every page: stop and report instead.
		);
	}

	public static function policy_text() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		wp_add_privacy_policy_content(
			__( 'WP Event List', 'wp-event-list' ),
			wp_kses_post( '<p>' . __( 'When you reserve an item on an event list, or sign up to attend an event, we store the name, email address and phone number you enter, the item and quantity or the number of people coming, and the time, so the organisers can contact you about the event. Only site staff can see these details. They are kept until an administrator removes them, and you can ask for a copy or for them to be erased.', 'wp-event-list' ) . '</p>' )
		);
	}
}
