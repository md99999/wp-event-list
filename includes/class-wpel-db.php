<?php
/**
 * Schema install / upgrade and activation.
 *
 * Tables are created as {$wpdb->prefix}wpel_* (for example wp_wpel_items).
 * All schema SQL lives here; the plugin ships no .sql files.
 *
 * @package WPEventList
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPEL_DB {

	/** Table names (fixed whitelist: no request value ever reaches a table name). */
	const TABLES = array( 'campaigns', 'events', 'items', 'reservations', 'audit' );

	/** Capability for maintaining campaigns, events and items. */
	const CAP = 'wpel_manage';

	/** Capability for the reservations report (names, emails, phones), cancelling and CSV export. */
	const CAP_REPORTS = 'wpel_reports';

	/**
	 * Roles granted each capability. Every staff role (Administrator, Editor,
	 * Author, Contributor) can maintain the lists and see the reservations
	 * report; Subscribers can do neither. Plugin settings always need
	 * manage_options. Grant or revoke with any role editor plugin.
	 */
	const ROLE_CAPS = array(
		'administrator' => array( 'wpel_manage', 'wpel_reports' ),
		'editor'        => array( 'wpel_manage', 'wpel_reports' ),
		'author'        => array( 'wpel_manage', 'wpel_reports' ),
		'contributor'   => array( 'wpel_manage', 'wpel_reports' ),
	);

	public static function table( $name ) {
		global $wpdb;
		if ( ! in_array( $name, self::TABLES, true ) ) {
			wp_die( esc_html__( 'Invalid table.', 'wp-event-list' ) );
		}
		return $wpdb->prefix . 'wpel_' . $name;
	}

	public static function activate() {
		self::install();
		self::install_caps();
	}

	public static function maybe_upgrade() {
		if ( get_option( 'wpel_db_version' ) !== WPEL_DB_VERSION ) {
			self::install();
			self::install_caps();
		}
	}

	/**
	 * Grant the default role capabilities once (first activation). Later
	 * changes an admin makes with a role editor are not overwritten.
	 */
	public static function install_caps() {
		self::ensure_caps();
		if ( get_option( 'wpel_caps_installed' ) ) {
			return;
		}
		foreach ( self::ROLE_CAPS as $role_name => $caps ) {
			$role = get_role( $role_name );
			if ( ! $role ) {
				continue;
			}
			foreach ( $caps as $cap ) {
				$role->add_cap( $cap );
			}
		}
		update_option( 'wpel_caps_installed', 1, false );
	}

	/** Administrators always hold every plugin capability, including after updates. */
	public static function ensure_caps() {
		$role = get_role( 'administrator' );
		if ( ! $role ) {
			return;
		}
		foreach ( array( self::CAP, self::CAP_REPORTS ) as $cap ) {
			if ( ! $role->has_cap( $cap ) ) {
				$role->add_cap( $cap );
			}
		}
	}

	/** Remove the capabilities from every role (uninstall). */
	public static function remove_caps() {
		foreach ( wp_roles()->role_objects as $role ) {
			foreach ( array( self::CAP, self::CAP_REPORTS ) as $cap ) {
				if ( $role->has_cap( $cap ) ) {
					$role->remove_cap( $cap );
				}
			}
		}
		delete_option( 'wpel_caps_installed' );
	}

	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset   = $wpdb->get_charset_collate();
		$campaigns = self::table( 'campaigns' );
		$events    = self::table( 'events' );
		$items     = self::table( 'items' );
		$res       = self::table( 'reservations' );
		$audit     = self::table( 'audit' );

		$sql   = array();
		$sql[] = "CREATE TABLE $campaigns (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  name varchar(100) NOT NULL,
  description varchar(500) NOT NULL DEFAULT '',
  image_url varchar(2048) NOT NULL DEFAULT '',
  is_active tinyint(1) NOT NULL DEFAULT 1,
  sort_order int(11) NOT NULL DEFAULT 0,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY is_active (is_active)
) $charset;";

		$sql[] = "CREATE TABLE $events (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  campaign_id bigint(20) unsigned NULL,
  title varchar(150) NOT NULL,
  description text NULL,
  location varchar(150) NOT NULL DEFAULT '',
  event_start datetime NOT NULL,
  signup_close datetime NULL,
  max_per_reservation int(10) unsigned NOT NULL DEFAULT 0,
  status varchar(10) NOT NULL DEFAULT 'open',
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  created_by bigint(20) unsigned NOT NULL DEFAULT 0,
  updated_by bigint(20) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (id),
  KEY campaign_id (campaign_id),
  KEY status (status),
  KEY event_start (event_start)
) $charset;";

		$sql[] = "CREATE TABLE $items (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  event_id bigint(20) unsigned NOT NULL,
  sort_order int(11) NOT NULL DEFAULT 0,
  name varchar(150) NOT NULL,
  description varchar(1000) NOT NULL DEFAULT '',
  image_url varchar(2048) NOT NULL DEFAULT '',
  qty_needed int(10) unsigned NOT NULL DEFAULT 1,
  qty_reserved int(10) unsigned NOT NULL DEFAULT 0,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY event_id (event_id)
) $charset;";

		$sql[] = "CREATE TABLE $res (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  item_id bigint(20) unsigned NOT NULL,
  event_id bigint(20) unsigned NOT NULL,
  qty int(10) unsigned NOT NULL,
  name varchar(100) NOT NULL,
  email varchar(100) NOT NULL DEFAULT '',
  phone varchar(30) NOT NULL DEFAULT '',
  user_id bigint(20) unsigned NULL,
  confirmation varchar(16) NOT NULL,
  status varchar(10) NOT NULL DEFAULT 'active',
  consent_at datetime NOT NULL,
  created_at datetime NOT NULL,
  cancelled_at datetime NULL,
  cancelled_by bigint(20) unsigned NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY confirmation (confirmation),
  KEY item_id (item_id),
  KEY event_id (event_id),
  KEY email (email),
  KEY status (status)
) $charset;";

		$sql[] = "CREATE TABLE $audit (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  created_at datetime NOT NULL,
  user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  action varchar(32) NOT NULL,
  object_type varchar(20) NOT NULL DEFAULT '',
  object_id bigint(20) unsigned NOT NULL DEFAULT 0,
  details varchar(1000) NOT NULL DEFAULT '',
  PRIMARY KEY  (id),
  KEY created_at (created_at),
  KEY object (object_type, object_id)
) $charset;";

		foreach ( $sql as $statement ) {
			dbDelta( $statement );
		}

		WPEL_Settings::ensure_defaults();
		update_option( 'wpel_db_version', WPEL_DB_VERSION, false );
	}

	/** Drop every plugin table (uninstall with "delete data" ticked). */
	public static function drop_all() {
		global $wpdb;
		foreach ( array_reverse( self::TABLES ) as $t ) {
			$table = self::table( $t ); // Fixed whitelist.
			$wpdb->query( "DROP TABLE IF EXISTS $table" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.SchemaChange
		}
	}
}
