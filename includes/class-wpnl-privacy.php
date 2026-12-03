<?php
/**
 * WordPress privacy tools (Tools > Export / Erase Personal Data): reservations
 * are found by the email address the visitor gave. Erasing keeps the row (so
 * item counts stay correct) but replaces the name, email and phone.
 *
 * @package WPNeedsList
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPNL_Privacy {

	const PAGE_SIZE = 100;

	public static function init() {
		add_filter( 'wp_privacy_personal_data_exporters', array( __CLASS__, 'register_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( __CLASS__, 'register_eraser' ) );
		add_action( 'admin_init', array( __CLASS__, 'policy_text' ) );
	}

	public static function register_exporter( $exporters ) {
		$exporters['wp-needs-list'] = array(
			'exporter_friendly_name' => __( 'Needs List reservations', 'wp-needs-list' ),
			'callback'               => array( __CLASS__, 'export' ),
		);
		return $exporters;
	}

	public static function register_eraser( $erasers ) {
		$erasers['wp-needs-list'] = array(
			'eraser_friendly_name' => __( 'Needs List reservations', 'wp-needs-list' ),
			'callback'             => array( __CLASS__, 'erase' ),
		);
		return $erasers;
	}

	private static function rows( $email, $page ) {
		global $wpdb;
		$r = WPNL_DB::table( 'reservations' );
		$i = WPNL_DB::table( 'items' );
		$e = WPNL_DB::table( 'events' );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $wpdb->get_results( $wpdb->prepare( "SELECT r.*, i.name AS item_name, e.title AS event_title FROM $r r LEFT JOIN $i i ON i.id = r.item_id LEFT JOIN $e e ON e.id = r.event_id WHERE r.email = %s ORDER BY r.id ASC LIMIT %d OFFSET %d", $email, self::PAGE_SIZE, ( max( 1, (int) $page ) - 1 ) * self::PAGE_SIZE ) );
	}

	public static function export( $email, $page = 1 ) {
		$email = strtolower( sanitize_email( (string) $email ) );
		$data  = array();
		$rows  = '' === $email ? array() : self::rows( $email, $page );
		foreach ( $rows as $row ) {
			$data[] = array(
				'group_id'    => 'wpnl-reservations',
				'group_label' => __( 'Needs List reservations', 'wp-needs-list' ),
				'item_id'     => 'wpnl-reservation-' . (int) $row->id,
				'data'        => array(
					array( 'name' => __( 'Event', 'wp-needs-list' ), 'value' => (string) $row->event_title ),
					array( 'name' => __( 'Item', 'wp-needs-list' ), 'value' => (string) $row->item_name ),
					array( 'name' => __( 'Quantity', 'wp-needs-list' ), 'value' => (string) (int) $row->qty ),
					array( 'name' => __( 'Name', 'wp-needs-list' ), 'value' => (string) $row->name ),
					array( 'name' => __( 'Email', 'wp-needs-list' ), 'value' => (string) $row->email ),
					array( 'name' => __( 'Phone', 'wp-needs-list' ), 'value' => (string) $row->phone ),
					array( 'name' => __( 'Reserved at', 'wp-needs-list' ), 'value' => (string) $row->created_at ),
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
		$r = WPNL_DB::table( 'reservations' );
		// Always page 1: erased rows no longer match the email.
		$ids     = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM $r WHERE email = %s LIMIT %d", $email, self::PAGE_SIZE ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$removed = false;
		foreach ( $ids as $id ) {
			$ok = $wpdb->update(
				$r,
				array(
					'name'  => __( '[erased]', 'wp-needs-list' ),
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
			WPNL_Audit::log( 'privacy_erase', 'reservation', 0, count( $ids ) . ' rows' );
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
			__( 'WP Needs List', 'wp-needs-list' ),
			wp_kses_post( '<p>' . __( 'When you reserve an item on a needs list, we store the name, email address and phone number you enter, the item and quantity, and the time, so the organisers can contact you about it. Only site staff can see these details. They are kept until an administrator removes them, and you can ask for a copy or for them to be erased.', 'wp-needs-list' ) . '</p>' )
		);
	}
}
