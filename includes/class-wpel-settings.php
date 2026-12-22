<?php
/**
 * Plugin settings (one option, validated on save).
 *
 * @package WPEventList
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPEL_Settings {

	const OPTION = 'wpel_settings';

	/** Word an administrator must type to enable delete-on-uninstall. */
	const DELETE_PHRASE = 'DELETE';

	const EMPTY_MESSAGE_MAX = 300;

	public static function defaults() {
		return array(
			'require_login'       => 0,  // Only logged-in users (Subscriber or higher) may reserve.
			'require_email'       => 1,
			'require_phone'       => 1,
			'max_per_reservation' => 1,  // Site-wide default for new installs; each campaign can set its own (1 to 1,000,000). A saved value is never replaced.
			'rate_limit'          => 10, // Reservations per visitor per hour; 0 turns the limit off.
			'empty_message'       => __( 'All items have been accounted for at this time. Thank you!', 'wp-event-list' ),
			'none_message'        => __( 'There are no active events at this time.', 'wp-event-list' ),
			'block_duplicates'    => 1,  // 1.6.0: one active sign-up per person per campaign, and per item.
			'duplicate_match_name' => 0, // 1.6.0: also treat the same name as the same person (off: see WPEL_Duplicates).
			'restrict_own'        => 0,  // Authors, Contributors and Event List Managers see only the campaigns they own.
			'uninstall_delete'    => 0,
		);
	}

	public static function ensure_defaults() {
		$current = get_option( self::OPTION );
		if ( ! is_array( $current ) ) {
			add_option( self::OPTION, self::defaults(), '', false );
		} else {
			update_option( self::OPTION, array_merge( self::defaults(), array_intersect_key( $current, self::defaults() ) ), false );
		}
	}

	public static function all() {
		$opt = get_option( self::OPTION );
		return array_merge( self::defaults(), is_array( $opt ) ? array_intersect_key( $opt, self::defaults() ) : array() );
	}

	public static function get( $key ) {
		$all = self::all();
		return isset( $all[ $key ] ) ? $all[ $key ] : null;
	}

	/** The site-wide maximum per reservation, always within 1..HARD_MAX. */
	public static function max_per_reservation() {
		return WPEL_Qty::bound( self::get( 'max_per_reservation' ), 1 );
	}

	/** Fields refused by the last sanitize() call (for an admin notice). */
	public static $rejected = array();

	/**
	 * Sanitize a raw settings array from POST. Unknown keys are dropped; a value
	 * that is refused keeps the saved one and is reported.
	 */
	public static function sanitize( $raw ) {
		$raw            = is_array( $raw ) ? $raw : array();
		$out            = self::all();
		self::$rejected = array();

		$out['require_login'] = empty( $raw['require_login'] ) ? 0 : 1;
		$out['require_email'] = empty( $raw['require_email'] ) ? 0 : 1;
		$out['require_phone'] = empty( $raw['require_phone'] ) ? 0 : 1;
		$out['restrict_own']  = empty( $raw['restrict_own'] ) ? 0 : 1;
		$out['block_duplicates']     = empty( $raw['block_duplicates'] ) ? 0 : 1;
		$out['duplicate_match_name'] = empty( $raw['duplicate_match_name'] ) ? 0 : 1;

		$max = WPEL_Qty::admin_amount( isset( $raw['max_per_reservation'] ) ? $raw['max_per_reservation'] : null );
		if ( null === $max ) {
			self::$rejected[] = __( 'Maximum per reservation (a whole number from 1 to 1,000,000)', 'wp-event-list' );
		} else {
			$out['max_per_reservation'] = $max;
		}

		$rate = WPEL_Util::int_in( isset( $raw['rate_limit'] ) ? $raw['rate_limit'] : null, 0, 1000, -1 );
		if ( -1 === $rate ) {
			self::$rejected[] = __( 'Reservations per visitor per hour (0 to 1,000)', 'wp-event-list' );
		} else {
			$out['rate_limit'] = $rate;
		}

		$msg = WPEL_Util::text( isset( $raw['empty_message'] ) ? $raw['empty_message'] : '', self::EMPTY_MESSAGE_MAX );
		$out['empty_message'] = '' === $msg ? self::defaults()['empty_message'] : $msg;
		$msg                  = WPEL_Util::text( isset( $raw['none_message'] ) ? $raw['none_message'] : '', self::EMPTY_MESSAGE_MAX );
		$out['none_message']  = '' === $msg ? self::defaults()['none_message'] : $msg;

		// Delete-on-uninstall: turning it on needs the warning box and the typed word.
		if ( empty( $raw['uninstall_delete'] ) ) {
			$out['uninstall_delete'] = 0;
		} elseif ( ! $out['uninstall_delete'] ) {
			$ack    = ! empty( $raw['uninstall_ack'] );
			$phrase = isset( $raw['uninstall_phrase'] ) && is_string( $raw['uninstall_phrase'] ) ? trim( wp_unslash( $raw['uninstall_phrase'] ) ) : '';
			if ( $ack && self::DELETE_PHRASE === $phrase ) {
				$out['uninstall_delete'] = 1;
			} else {
				self::$rejected[] = __( 'Delete all data on uninstall (tick the warning box and type DELETE)', 'wp-event-list' );
			}
		}
		return $out;
	}

	/**
	 * Save the settings. Administrators only, checked here again as well as in
	 * the form handler.
	 *
	 * @return true|WP_Error
	 */
	public static function save( array $values ) {
		$allowed = WPEL_Access::check( 'manage_options' );
		if ( true !== $allowed ) {
			return $allowed;
		}
		$values = array_intersect_key( $values, self::defaults() );
		update_option( self::OPTION, $values, false ); // Also false when nothing changed, so read back instead.
		if ( get_option( self::OPTION ) !== $values ) {
			return new WP_Error( 'wpel_db', __( 'The settings could not be saved.', 'wp-event-list' ) );
		}
		return true;
	}
}
