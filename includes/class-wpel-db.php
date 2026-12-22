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
	const TABLES = array( 'events', 'items', 'reservations', 'attendees', 'audit' );

	/**
	 * Table used only by the pre-release schema (version 1), where campaigns
	 * were a separate label over events. Read once by the upgrade, then dropped.
	 */
	const LEGACY_CAMPAIGNS = 'wpel_campaigns';

	/**
	 * Capability for maintaining campaigns and their items. (Each campaign is
	 * one row of the events table: name, date and time, place and its list.)
	 */
	const CAP = 'wpel_manage';

	/** Capability for the reservations report (names, emails, phones), cancelling and CSV export. */
	const CAP_REPORTS = 'wpel_reports';

	/**
	 * Roles granted each capability. Every staff role (Administrator, Editor,
	 * Author, Contributor) can maintain the lists; Subscribers cannot. Since
	 * 1.6.0 only Administrators and the plugin's own Event List Manager role
	 * (WPEL_Role) hold wpel_reports, the capability that shows names, emails
	 * and phone numbers. Plugin settings always need manage_options. Grant or
	 * revoke with any role editor plugin.
	 */
	const ROLE_CAPS = array(
		'administrator' => array( 'wpel_manage', 'wpel_reports', 'wpel_manage_all' ),
		'editor'        => array( 'wpel_manage', 'wpel_manage_all' ),
		'author'        => array( 'wpel_manage' ),
		'contributor'   => array( 'wpel_manage' ),
	);

	/** 1.6.0: roles that held wpel_reports by default before, and lose it once on upgrade. */
	const REPORTS_REVOKED = array( 'editor', 'author', 'contributor' );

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
		self::install_caps_v2();
		self::install_caps_v3();
		WPEL_Role::install();
		WPEL_Pages::setup(); // Creates the public "Event List" page if it is missing.
		WPEL_Audit::log( 'plugin_activate', 'plugin', 0, 'version ' . WPEL_VERSION );
	}

	/** Deactivating changes no data; it is only recorded. */
	public static function deactivate() {
		WPEL_Audit::log( 'plugin_deactivate', 'plugin', 0, 'version ' . WPEL_VERSION );
	}

	public static function maybe_upgrade() {
		$from = get_option( 'wpel_db_version' );
		if ( $from !== WPEL_DB_VERSION ) {
			self::install();
			$steps = 'schema ' . ( is_scalar( $from ) && '' !== (string) $from ? (string) $from : '(none)' ) . ' -> ' . WPEL_DB_VERSION;
			if ( get_option( 'wpel_db_version' ) === WPEL_DB_VERSION ) {
				WPEL_Audit::log( 'db_upgrade', 'plugin', 0, $steps );
			} elseif ( ! get_transient( 'wpel_upgrade_failed' ) ) {
				// The upgrade is tried again on every request until it works: one entry an hour is enough.
				set_transient( 'wpel_upgrade_failed', 1, HOUR_IN_SECONDS );
				WPEL_Audit::log( 'db_upgrade_failed', 'plugin', 0, $steps );
			}
			self::install_caps();
			self::install_caps_v2();
			self::install_caps_v3(); // 1.6: personal data for Administrators and Event List Managers only.
			WPEL_Role::install(); // 1.5: Event List Manager role, once.
			// Sites upgraded without re-activating get the Event List page too (after post types exist).
			add_action( 'init', array( 'WPEL_Pages', 'setup' ), 20 );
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
			$added = array();
			foreach ( $caps as $cap ) {
				if ( ! $role->has_cap( $cap ) ) {
					$role->add_cap( $cap );
					$added[] = $cap;
				}
			}
			if ( $added ) {
				WPEL_Audit::log( 'caps_grant', 'role', 0, $role_name . ': ' . implode( ', ', $added ) );
			}
		}
		update_option( 'wpel_caps_installed', 1, false );
	}

	/**
	 * 1.1: give Editors wpel_manage_all once (Administrators get it from
	 * ensure_caps()), on new installs and upgrades alike. Later role-editor
	 * changes are not overwritten.
	 */
	public static function install_caps_v2() {
		if ( get_option( 'wpel_caps_v2' ) ) {
			return;
		}
		$role = get_role( 'editor' );
		if ( $role && $role->has_cap( self::CAP ) ) {
			$role->add_cap( WPEL_Access::CAP_ALL );
			WPEL_Audit::log( 'caps_grant', 'role', 0, 'editor: ' . WPEL_Access::CAP_ALL );
		}
		update_option( 'wpel_caps_v2', 1, false );
	}

	/**
	 * 1.6.0: names, emails and phone numbers are for Administrators and Event
	 * List Managers only. Once (option wpel_caps_v3), take wpel_reports away
	 * from the core roles that held it by default: Editor, Author and
	 * Contributor. They keep wpel_manage, so they can still run the lists.
	 * Administrators keep it (ensure_caps()), and the Event List Manager role
	 * is not touched. An administrator who wants another role to see the
	 * reports can grant wpel_reports again with a role editor; it is not
	 * taken away a second time.
	 */
	public static function install_caps_v3() {
		if ( get_option( 'wpel_caps_v3' ) ) {
			return;
		}
		foreach ( self::REPORTS_REVOKED as $role_name ) {
			$role = get_role( $role_name );
			if ( $role && $role->has_cap( self::CAP_REPORTS ) ) {
				$role->remove_cap( self::CAP_REPORTS );
				WPEL_Audit::log( 'caps_revoke', 'role', 0, $role_name . ': ' . self::CAP_REPORTS );
			}
		}
		update_option( 'wpel_caps_v3', 1, false );
	}

	/** Administrators always hold every plugin capability, including after updates. */
	public static function ensure_caps() {
		$role = get_role( 'administrator' );
		if ( ! $role ) {
			return;
		}
		$added = array();
		foreach ( array( self::CAP, self::CAP_REPORTS, WPEL_Access::CAP_ALL ) as $cap ) {
			if ( ! $role->has_cap( $cap ) ) {
				$role->add_cap( $cap );
				$added[] = $cap;
			}
		}
		if ( $added ) {
			WPEL_Audit::log( 'caps_grant', 'role', 0, 'administrator: ' . implode( ', ', $added ) );
		}
	}

	/** Remove the capabilities from every role (uninstall). */
	public static function remove_caps() {
		if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
			return; // Only WordPress's own uninstall, after its delete_plugins check, defines this.
		}
		foreach ( wp_roles()->role_objects as $role ) {
			foreach ( array( self::CAP, self::CAP_REPORTS, WPEL_Access::CAP_ALL ) as $cap ) {
				if ( $role->has_cap( $cap ) ) {
					$role->remove_cap( $cap );
				}
			}
		}
		delete_option( 'wpel_caps_installed' );
		delete_option( 'wpel_caps_v2' );
		delete_option( 'wpel_caps_v3' );
	}

	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset = $wpdb->get_charset_collate();
		$events  = self::table( 'events' );
		$items   = self::table( 'items' );
		$res     = self::table( 'reservations' );
		$att     = self::table( 'attendees' );
		$audit   = self::table( 'audit' );

		$sql   = array();
		$sql[] = "CREATE TABLE $events (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  title varchar(150) NOT NULL,
  description text NULL,
  location varchar(150) NOT NULL DEFAULT '',
  event_start datetime NOT NULL,
  signup_open datetime NULL,
  signup_close datetime NULL,
  image_url varchar(2048) NOT NULL DEFAULT '',
  info_url varchar(2048) NOT NULL DEFAULT '',
  max_per_reservation int(10) unsigned NOT NULL DEFAULT 0,
  status varchar(10) NOT NULL DEFAULT 'open',
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  created_by bigint(20) unsigned NOT NULL DEFAULT 0,
  updated_by bigint(20) unsigned NOT NULL DEFAULT 0,
  owner_id bigint(20) unsigned NOT NULL DEFAULT 0,
  rsvp_enabled tinyint(1) unsigned NOT NULL DEFAULT 0,
  rsvp_max int(10) unsigned NOT NULL DEFAULT 10,
  PRIMARY KEY  (id),
  KEY status (status),
  KEY event_start (event_start),
  KEY owner_id (owner_id)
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

		// 1.3: people signing up to attend (no item). party_size is how many people are coming.
		$sql[] = "CREATE TABLE $att (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  event_id bigint(20) unsigned NOT NULL,
  party_size int(10) unsigned NOT NULL DEFAULT 1,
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
		// 1.1: campaigns made before owners existed belong to whoever created them.
		$owned = $wpdb->query( "UPDATE $events SET owner_id = created_by WHERE owner_id = 0 AND created_by > 0" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery -- fixed SQL, no input.
		if ( $owned ) {
			WPEL_Audit::log( 'event_owner', 'event', 0, 'Upgrade: owner set to the creator of ' . (int) $owned . ' campaigns' );
		}
		if ( ! self::merge_legacy_campaigns() ) {
			// Leave the version alone so the upgrade runs again; Installation health shows the warning.
			return;
		}
		update_option( 'wpel_db_version', WPEL_DB_VERSION, false );
	}

	/**
	 * Upgrade from the pre-release schema, where a campaign was a label over
	 * one or more events. Each event becomes a campaign in its own right: it
	 * takes the old campaign's image (when it had none), is prefixed with the
	 * old campaign name (when its title does not already contain it), and is
	 * closed if the old campaign was inactive. Items and reservations already
	 * point at the event, so they need no change. Then the campaign_id column
	 * and the old table are dropped. Nothing is dropped if the copy fails.
	 *
	 * @return bool True when there is nothing (more) to do.
	 */
	private static function merge_legacy_campaigns() {
		global $wpdb;
		$campaigns = $wpdb->prefix . self::LEGACY_CAMPAIGNS; // Constant, never input.
		$events = self::table( 'events' );

		if ( $campaigns !== $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $campaigns ) ) ) ) {
			return true;
		}
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.SchemaChange -- fixed table names, no input.
		if ( $wpdb->get_var( $wpdb->prepare( "SHOW COLUMNS FROM $events LIKE %s", 'campaign_id' ) ) ) {
			$copied = $wpdb->query(
				"UPDATE $events e INNER JOIN $campaigns c ON c.id = e.campaign_id
				SET e.image_url = IF( e.image_url = '', c.image_url, e.image_url ),
				    e.title = IF( LOCATE( c.name, e.title ) > 0, e.title, LEFT( CONCAT( c.name, ' - ', e.title ), 150 ) ),
				    e.status = IF( c.is_active = 1, e.status, 'closed' )"
			);
			if ( false === $copied ) {
				return false;
			}
			if ( false === $wpdb->query( "ALTER TABLE $events DROP COLUMN campaign_id" ) ) {
				return false;
			}
		}
		$wpdb->query( "DROP TABLE IF EXISTS $campaigns" );
		// phpcs:enable
		WPEL_Audit::log( 'legacy_merge', 'plugin', 0, 'Upgrade: old campaign labels merged into campaigns, old table dropped' );
		return true;
	}

	/** Drop every plugin table (uninstall with "delete data" ticked). */
	public static function drop_all() {
		if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
			return; // Only WordPress's own uninstall, after its delete_plugins check, defines this.
		}
		global $wpdb;
		foreach ( array_reverse( self::TABLES ) as $t ) {
			$table = self::table( $t ); // Fixed whitelist.
			$wpdb->query( "DROP TABLE IF EXISTS $table" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.SchemaChange
		}
		$campaigns = $wpdb->prefix . self::LEGACY_CAMPAIGNS; // Pre-release table, if an upgrade never ran.
		$wpdb->query( "DROP TABLE IF EXISTS $campaigns" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.SchemaChange
	}
}
