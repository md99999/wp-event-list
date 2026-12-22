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
require_once __DIR__ . '/includes/class-wpel-audit.php';
require_once __DIR__ . '/includes/class-wpel-role.php';

// Recorded before anything is removed. The log goes with the data when that was
// asked for, so then the PHP error log keeps the one line that says so.
if ( WPEL_Settings::get( 'uninstall_delete' ) ) {
	error_log( 'WP Event List: uninstalled by user ' . (int) get_current_user_id() . '; all event list data deleted, as set in Settings.' ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
} else {
	WPEL_Audit::log( 'plugin_uninstall', 'plugin', 0, 'Capabilities and the Event List Manager role removed; data kept' );
}

WPEL_DB::remove_caps();
WPEL_Role::remove(); // Its users become Subscribers, so no account is left without a role.

if ( WPEL_Settings::get( 'uninstall_delete' ) ) {
	WPEL_DB::drop_all();
	delete_option( WPEL_Settings::OPTION );
	delete_option( 'wpel_db_version' );
	delete_option( 'wpel_page_id' ); // The page itself is left for the administrator to delete.
	delete_transient( 'wpel_health_scan' );
}
