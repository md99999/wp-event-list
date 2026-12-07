<?php
/**
 * Uninstall. Removes the plugin's capabilities and its Event List Manager
 * role always; removes tables and settings only when "Delete all data on uninstall" was turned on in Settings.
 *
 * @package WPEventList
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

require_once __DIR__ . '/includes/class-wpel-util.php';
require_once __DIR__ . '/includes/class-wpel-qty.php';
require_once __DIR__ . '/includes/class-wpel-settings.php';
require_once __DIR__ . '/includes/class-wpel-db.php';
require_once __DIR__ . '/includes/class-wpel-role.php';

WPEL_DB::remove_caps();
WPEL_Role::remove(); // Its users become Subscribers, so no account is left without a role.

if ( WPEL_Settings::get( 'uninstall_delete' ) ) {
	WPEL_DB::drop_all();
	delete_option( WPEL_Settings::OPTION );
	delete_option( 'wpel_db_version' );
	delete_option( 'wpel_page_id' ); // The page itself is left for the administrator to delete.
	delete_transient( 'wpel_health_scan' );
}
