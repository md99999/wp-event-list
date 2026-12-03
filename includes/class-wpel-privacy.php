<?php
/**
 * WordPress privacy tools (Tools > Export / Erase Personal Data): reservations
 * are found by the email address the visitor gave. Erasing keeps the row (so
 * item counts stay correct) but replaces the name, email and phone.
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
			'exporter_friendly_name' => __( 'Event List reservations', 'wp-event-list' ),
			'callback'               => array( __CLASS__, 'export' ),
		);
		return $exporters;
	}

	public static function register_eraser( $erasers ) {
		$erasers['wp-event-list'] = array(
			'eraser_friendly_name' => __( 'Event List reservations', 'wp-event-list' ),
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

	public static function export( $email, $page = 1 ) {
		$email = strtolower( sanitize_email( (string) $email ) );
		$data  = array();
		$rows  = '' === $email ? array() : self::rows( $email, $page );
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
		return array(
			'data' => $data,
			'done' => count( $rows ) < self::PAGE_SIZE,
		);
	}

	public static function erase( $email, $page = 1 ) {
		global $wpdb;
		$email = strtolower( sanitize_email( (string) $email ) );
		if ( '' === $email ) {
			return array( 'items_removed' => false, 'items_retained' => false, 'messages' => array(), 'done' => true );
		}
		$r = WPEL_DB::table( 'reservations' );
		// Always page 1: erased rows no longer match the email.
		$ids     = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM $r WHERE email = %s LIMIT %d", $email, self::PAGE_SIZE ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$removed = false;
		foreach ( $ids as $id ) {
			$ok = $wpdb->update(
				$r,
				array(
					'name'  => __( '[erased]', 'wp-event-list' ),
					'email' => '',
					'phone' => '',
				),
				array( 'id' => (int) $id ),
				array( '%s', '%s', '%s' ),
				array( '%d' )
			);
			$removed = $removed || ( false !== $ok );
		}
		if ( $ids ) {
			WPEL_Audit::log( 'privacy_erase', 'reservation', 0, count( $ids ) . ' rows' );
		}
		return array(
			'items_removed'  => $removed,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => count( $ids ) < self::PAGE_SIZE,
		);
	}

	public static function policy_text() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		wp_add_privacy_policy_content(
			__( 'WP Event List', 'wp-event-list' ),
			wp_kses_post( '<p>' . __( 'When you reserve an item on an event list, we store the name, email address and phone number you enter, the item and quantity, and the time, so the organisers can contact you about it. Only site staff can see these details. They are kept until an administrator removes them, and you can ask for a copy or for them to be erased.', 'wp-event-list' ) . '</p>' )
		);
	}
}
