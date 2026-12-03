<?php
/**
 * Uninstall. Removes the plugin's capabilities always; removes tables and
 * settings only when "Delete all data on uninstall" was turned on in Settings.
 *
 * @package WPNeedsList
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

require_once __DIR__ . '/includes/class-wpnl-util.php';
require_once __DIR__ . '/includes/class-wpnl-qty.php';
require_once __DIR__ . '/includes/class-wpnl-settings.php';
require_once __DIR__ . '/includes/class-wpnl-db.php';

WPNL_DB::remove_caps();

if ( WPNL_Settings::get( 'uninstall_delete' ) ) {
	WPNL_DB::drop_all();
	delete_option( WPNL_Settings::OPTION );
	delete_option( 'wpnl_db_version' );
	delete_transient( 'wpnl_health_scan' );
}
