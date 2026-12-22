<?php
/**
 * The "Event List Manager" role: people who run sign-up lists but must not
 * post or edit anything else on the website.
 *
 * The role holds only `read` (log in, open their own profile) plus the two
 * plugin capabilities wpel_manage and wpel_reports. It has no edit_posts,
 * edit_pages, upload_files, moderate_comments or any other core capability,
 * so Posts, Pages, Media and Comments are not available to it, not even as
 * drafts. It does not hold wpel_manage_all: with "Own campaigns only" on in
 * Settings, a manager sees and changes only the campaigns they own.
 *
 * The role is created once (option wpel_role_v1). If an administrator later
 * deletes it or changes its capabilities with a role editor, the plugin does
 * not put it back or overwrite the change. On uninstall the role is removed
 * and its users are moved to Subscriber, so no account is left without a role.
 *
 * @package WPEventList
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPEL_Role {

	/** Role slug (prefixed, so it cannot clash with another plugin's role). */
	const ROLE = 'wpel_list_manager';

	/** Option recording that the role was created once. */
	const OPTION = 'wpel_role_v1';

	/**
	 * The role's complete capability list. Nothing else is granted; every
	 * core capability not listed here is simply absent (denied).
	 */
	public static function caps() {
		return array(
			'read'               => true,
			WPEL_DB::CAP         => true,
			WPEL_DB::CAP_REPORTS => true,
		);
	}

	/** Create the role once, on activation or upgrade. */
	public static function install() {
		if ( get_option( self::OPTION ) ) {
			return;
		}
		if ( ! get_role( self::ROLE ) ) {
			// Stored untranslated, as WordPress stores its own role names.
			add_role( self::ROLE, 'Event List Manager', self::caps() );
			WPEL_Audit::log( 'role_create', 'role', 0, self::ROLE . ': ' . implode( ', ', array_keys( self::caps() ) ) );
		}
		update_option( self::OPTION, 1, false );
	}

	/**
	 * Remove the role (uninstall). Users who held it are moved to Subscriber
	 * when it was their only role; users with other roles just lose this one.
	 */
	public static function remove() {
		if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
			return; // Only WordPress's own uninstall, after its delete_plugins check, defines this.
		}
		if ( get_role( self::ROLE ) ) {
			foreach ( get_users( array( 'role' => self::ROLE, 'fields' => 'all' ) ) as $user ) {
				if ( ! ( $user instanceof WP_User ) ) {
					continue;
				}
				$user->remove_role( self::ROLE );
				if ( empty( $user->roles ) ) {
					$user->add_role( 'subscriber' );
				}
			}
			remove_role( self::ROLE );
		}
		delete_option( self::OPTION );
	}

	/** Hooks that apply on every request (wp-login.php is not an admin page). */
	public static function init() {
		add_filter( 'login_redirect', array( __CLASS__, 'login_redirect' ), 10, 3 );
	}

	/** Is this user one who manages lists but cannot write site content? */
	public static function is_list_only( $user ) {
		return ( $user instanceof WP_User ) && $user->exists()
			&& user_can( $user, WPEL_DB::CAP )
			&& ! user_can( $user, 'edit_posts' );
	}

	/**
	 * Send list-only users to Event List after login instead of an empty
	 * Dashboard. Only the default destination (the Dashboard) is replaced; an
	 * explicit redirect_to the user asked for is kept. The returned URL is
	 * built by admin_url(), never taken from the request.
	 *
	 * @param string           $redirect_to Destination WordPress chose.
	 * @param string           $requested   Destination the request asked for.
	 * @param WP_User|WP_Error $user        User who logged in, or an error.
	 * @return string
	 */
	public static function login_redirect( $redirect_to, $requested, $user ) {
		if ( ! self::is_list_only( $user ) ) {
			return $redirect_to;
		}
		$requested = is_string( $requested ) ? $requested : '';
		$dashboard = admin_url();
		if ( '' === $requested || untrailingslashit( $requested ) === untrailingslashit( $dashboard ) ) {
			return admin_url( 'admin.php?page=wpel-events' );
		}
		return $redirect_to;
	}
}
