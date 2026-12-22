<?php
/**
 * Who may see and change which campaign.
 *
 * Each campaign has an owner (the user who created it; Administrators and
 * Editors can reassign it). With the "Own campaigns only" setting on, a user
 * without wpel_manage_all sees and changes only the campaigns they own,
 * with their items and reservations.
 * The checks live in the data layer (every read for the admin screens, every
 * write, delete, cancel and CSV export), so a tampered id cannot get around
 * them. Off by default: every staff role then sees every campaign, as in 1.0.
 *
 * @package WPEventList
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPEL_Access {

	/** See and change every campaign, and reassign owners (Administrators and Editors). */
	const CAP_ALL = 'wpel_manage_all';

	/** Never matches a real owner: used when a restricted request has no user. */
	const NOBODY = -1;

	/** Is the current user limited to their own campaigns? */
	public static function restricted() {
		return (bool) WPEL_Settings::get( 'restrict_own' ) && ! current_user_can( self::CAP_ALL );
	}

	/**
	 * Owner the current user is limited to: 0 for no limit, otherwise their
	 * user id (or NOBODY, which matches no campaign).
	 */
	public static function scope() {
		if ( ! self::restricted() ) {
			return 0;
		}
		$user = (int) get_current_user_id();
		return $user > 0 ? $user : self::NOBODY;
	}

	/** Does the current user hold either capability that opens an Event List admin screen? */
	public static function is_staff() {
		return current_user_can( WPEL_DB::CAP ) || current_user_can( WPEL_DB::CAP_REPORTS );
	}

	/**
	 * May the current visitor sign up (the "require login" setting)? Checked by
	 * the forms and again where the sign-up is saved.
	 */
	public static function may_sign_up() {
		if ( ! WPEL_Settings::get( 'require_login' ) ) {
			return true;
		}
		return is_user_logged_in() && current_user_can( 'read' );
	}

	/** May the current user see and change this campaign (a row, or null)? */
	public static function can_event( $event ) {
		if ( ! self::is_staff() || ! is_object( $event ) || ! isset( $event->id ) ) {
			return false;
		}
		$scope = self::scope();
		return 0 === $scope || ( isset( $event->owner_id ) && (int) $event->owner_id === $scope );
	}

	/**
	 * Log an attempt to open or change another owner's campaign while limited
	 * to one's own. The visitor is only told the campaign does not exist.
	 */
	public static function log_denied( $event ) {
		if ( is_object( $event ) && isset( $event->id ) ) {
			WPEL_Audit::log_capped( 'access_denied', 'event', (int) $event->id, 'Refused: another owner\'s campaign' );
		}
	}

	/**
	 * Defence in depth: the data layer checks the capability again, so a
	 * write or a read of personal data is refused even if a future caller
	 * forgets the check the admin-post dispatcher already makes. Never a
	 * substitute for that check, and never satisfied by a nonce.
	 *
	 * @param string $cap Capability the action needs.
	 * @return true|WP_Error
	 */
	public static function check( $cap ) {
		if ( is_string( $cap ) && '' !== $cap && current_user_can( $cap ) ) {
			return true;
		}
		// Reached only when a caller forgot its own check, so worth a log entry.
		WPEL_Audit::log_capped( 'access_denied', 'capability', 0, 'Refused inside the plugin: needs ' . ( is_string( $cap ) && '' !== $cap ? $cap : '(none given)' ) );
		return new WP_Error( 'wpel_cap', __( 'You do not have permission to do that.', 'wp-event-list' ) );
	}

	/** May the current user give a campaign to someone else? */
	public static function can_reassign() {
		return current_user_can( self::CAP_ALL );
	}

	/**
	 * A user id that may own campaigns (holds wpel_manage), or 0. Refuses
	 * anything that is not a strict positive id of such a user.
	 */
	public static function valid_owner( $raw ) {
		$id = WPEL_Util::id( $raw );
		if ( ! $id ) {
			return 0;
		}
		$user = get_userdata( $id );
		return ( $user && user_can( $user, WPEL_DB::CAP ) ) ? $id : 0;
	}

	/** Users who may own campaigns, for the owner drop-down (id => display name). */
	public static function owners() {
		$out = array();
		if ( ! self::can_reassign() ) {
			return $out; // The list of user names is only for those who may pick an owner.
		}
		foreach ( get_users( array( 'capability' => WPEL_DB::CAP, 'orderby' => 'display_name', 'number' => 500, 'fields' => array( 'ID', 'display_name' ) ) ) as $u ) {
			$out[ (int) $u->ID ] = (string) $u->display_name;
		}
		return $out;
	}

	/** Display name of a campaign's owner, or a dash. */
	public static function owner_name( $event ) {
		$user = ( $event && ! empty( $event->owner_id ) ) ? get_userdata( (int) $event->owner_id ) : false;
		return $user ? (string) $user->display_name : '-';
	}
}
