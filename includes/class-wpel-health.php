<?php
/**
 * Installation health check (Event List - Settings > Installation health).
 *
 * Plenty of people will take GitHub's "Download ZIP", or copy a working clone,
 * and upload that instead of a release zip. The plugin runs, but the folder is
 * named after the branch (so the next proper install becomes a second copy),
 * development files land in the web root, and a clone carries a .git folder
 * that some servers will serve to anyone. Documentation only helps the people
 * who read it, so the plugin checks itself and says so in wp-admin.
 *
 * Every check only reads. The local checks run when the settings page loads
 * (the file scan is cached for an hour); the checks that make web requests run
 * only when an administrator presses the button, behind a nonce and
 * manage_options (see WPEL_Admin::handle_health_check()). Results are plain
 * text and escaped where they are printed.
 *
 * @package WPEventList
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPEL_Health {

	/** The folder name a release zip unpacks to, and the one updates use. */
	const SLUG = 'wp-event-list';

	/** The plugin's main file, used to recognise other copies. */
	const MAIN_FILE = 'wp-event-list.php';

	const MIN_PHP   = '7.4';
	const MIN_WP    = '6.0';
	const MIN_MYSQL = '5.7';
	const MIN_MARIA = '10.3';

	/** Transient names. */
	const SCAN_CACHE = 'wpel_health_scan';
	const NET_PREFIX = 'wpel_health_net_';

	/** Limits on the file scan, so a stray node_modules cannot make it slow. */
	const SCAN_MAX_DEPTH   = 8;
	const SCAN_MAX_ENTRIES = 200;

	/**
	 * Every path a release of this plugin contains, directories with a trailing
	 * slash. tools/build-zip.php compares what it packs against this list and
	 * refuses to build if they disagree, so adding a file to the plugin means
	 * adding it here.
	 */
	const MANIFEST = array(
		'.htaccess', 'CHANGELOG.md', 'LICENSE', 'README.md', 'SECURITY.md', 'USER.md', 'admin/', 'admin/.htaccess',
		'admin/class-wpel-admin.php', 'admin/index.php', 'admin/views/', 'admin/views/.htaccess',
		'admin/views/events.php', 'admin/views/index.php',
		'admin/views/partials/', 'admin/views/partials/.htaccess', 'admin/views/partials/health.php',
		'admin/views/partials/index.php', 'admin/views/reservations.php', 'admin/views/attendees.php', 'admin/views/checkin.php', 'admin/views/settings.php', 'admin/views/guide.php',
		'assets/', 'assets/.htaccess', 'assets/admin.css', 'assets/admin.js', 'assets/index.php', 'assets/media.js', 'assets/public.css', 'assets/public.js',
		'includes/', 'includes/.htaccess', 'includes/class-wpel-access.php', 'includes/class-wpel-role.php', 'includes/class-wpel-audit.php',
		'includes/class-wpel-data.php', 'includes/class-wpel-db.php', 'includes/class-wpel-duplicates.php', 'includes/class-wpel-health.php',
		'includes/class-wpel-input.php', 'includes/class-wpel-pages.php', 'includes/class-wpel-privacy.php',
		'includes/class-wpel-qty.php', 'includes/class-wpel-reservations.php', 'includes/class-wpel-attendees.php', 'includes/class-wpel-guide.php',
		'includes/class-wpel-settings.php', 'includes/class-wpel-util.php', 'includes/index.php',
		'index.php', 'public/', 'public/.htaccess', 'public/class-wpel-public.php', 'public/index.php',
		'public/views/', 'public/views/.htaccess', 'public/views/attend.php', 'public/views/attend-confirm.php', 'public/views/confirm.php',
		'public/views/index.php', 'public/views/list.php', 'public/views/reserve.php', 'public/views/summary.php', 'readme.txt', 'uninstall.php',
		'wp-event-list.php',
	);

	/**
	 * Development-only files and folders in the repository that a release never
	 * contains: the GitHub Actions workflows, Composer and PHPCS tooling, the
	 * build script and tests. Each maps to a file the web check may request to
	 * see whether it is served, and text that file is known to start with, or
	 * null where nothing safe can be requested (PHP is never requested, so no
	 * development script is ever run by this check).
	 */
	const DEV_FILES = array(
		'.github/'       => array( '.github/workflows/checks.yml', 'name: Checks' ),
		'composer.json'  => array( 'composer.json', '"require-dev"' ),
		'composer.lock'  => array( 'composer.lock', '"content-hash"' ),
		'phpcs.xml.dist' => array( 'phpcs.xml.dist', '<ruleset' ),
		'phpcs.xml'      => array( 'phpcs.xml', '<ruleset' ),
		'vendor/'        => array( 'vendor/composer/installed.json', '"packages"' ),
		'node_modules/'  => null,
		'tools/'         => null,
		'.gitignore'     => array( '.gitignore', '/vendor/' ),
		'.gitattributes' => array( '.gitattributes', 'export-ignore' ),
	);

	/** Release folders whose files the browser loads directly, so they do not get a deny-all .htaccess. */
	const PUBLIC_DIRS = array( 'assets/' );

	/* ---------------------------------------------------------------------
	 * Results.
	 * ------------------------------------------------------------------ */

	/**
	 * Build one result row. Every string is plain text; the view escapes it.
	 *
	 * @param string $label  What was checked.
	 * @param string $status ok | info | warning | error.
	 * @param string $detail What was found and what to do about it.
	 * @param array  $items  Optional list of paths or values, shown as code.
	 * @return array
	 */
	private static function row( $label, $status, $detail, array $items = array() ) {
		if ( ! in_array( $status, array( 'ok', 'info', 'warning', 'error' ), true ) ) {
			$status = 'info';
		}
		return array(
			'label'  => (string) $label,
			'status' => $status,
			'detail' => (string) $detail,
			'items'  => array_map( 'strval', array_values( $items ) ),
		);
	}

	/**
	 * All local checks, grouped for display. Reads only.
	 *
	 * @return array section title => list of rows.
	 */
	public static function local_checks() {
		if ( true !== WPEL_Access::check( 'manage_options' ) ) {
			return array(); // File paths and server versions: administrators only.
		}
		return array(
			__( 'How the plugin is installed', 'wp-event-list' ) => array(
				self::check_folder(),
				self::check_duplicates(),
				self::check_git(),
				self::check_dev_files(),
				self::check_unexpected(),
				self::check_guards(),
			),
			__( 'Server and WordPress', 'wp-event-list' ) => array(
				self::check_php(),
				self::check_wp(),
				self::check_db_server(),
				self::check_https(),
				self::check_debug_display(),
			),
			__( 'Event list data', 'wp-event-list' ) => array(
				self::check_tables(),
				self::check_db_version(),
			),
		);
	}

	/**
	 * Count rows by status, for the summary line.
	 *
	 * @param array $sections section => rows, as from local_checks().
	 * @return array status => count.
	 */
	public static function summary( array $sections ) {
		$count = array(
			'ok'      => 0,
			'info'    => 0,
			'warning' => 0,
			'error'   => 0,
		);
		foreach ( $sections as $rows ) {
			foreach ( (array) $rows as $r ) {
				if ( isset( $r['status'], $count[ $r['status'] ] ) ) {
					$count[ $r['status'] ]++;
				}
			}
		}
		return $count;
	}

	/** The folder this copy lives in, e.g. "wp-event-list-main". */
	public static function folder() {
		return basename( untrailingslashit( WPEL_DIR ) );
	}

	/* ---------------------------------------------------------------------
	 * How the plugin is installed.
	 * ------------------------------------------------------------------ */

	private static function check_folder() {
		$label  = __( 'Plugin folder name', 'wp-event-list' );
		$folder = self::folder();
		if ( self::SLUG === $folder ) {
			/* translators: %s: folder name */
			return self::row( $label, 'ok', sprintf( __( 'Installed in wp-content/plugins/%s, the folder updates expect.', 'wp-event-list' ), $folder ) );
		}
		return self::row(
			$label,
			'warning',
			sprintf(
				/* translators: 1: folder name, 2: expected folder name */
				__( 'Installed as wp-content/plugins/%1$s, which is what GitHub\'s "Download ZIP" produces (it names the folder after the branch). It works, but WordPress identifies a plugin by its folder, so installing a release zip later adds a second copy instead of updating this one. Deactivate the plugin, rename the folder to %2$s over SFTP or your host\'s file manager, then activate it again. Event list data is in the database and is not affected.', 'wp-event-list' ),
				$folder,
				self::SLUG
			)
		);
	}

	private static function check_duplicates() {
		$label  = __( 'Other copies of the plugin', 'wp-event-list' );
		$others = self::other_copies();
		if ( ! $others ) {
			return self::row( $label, 'ok', __( 'This is the only copy in wp-content/plugins.', 'wp-event-list' ) );
		}
		return self::row(
			$label,
			'error',
			sprintf(
				/* translators: %s: folder name */
				__( 'Other folders in wp-content/plugins also hold WP Event List. Every copy shares the same database tables, and WordPress treats them as separate plugins, so an update or deactivation can land on the wrong one. Keep the copy in %s and delete the others from the Plugins screen (deleting a copy does not touch event list data unless "Delete all data on uninstall" is ticked, so check that setting first).', 'wp-event-list' ),
				self::SLUG
			),
			$others
		);
	}

	private static function check_git() {
		$label = __( 'Repository files (.git)', 'wp-event-list' );
		if ( ! self::has_git() ) {
			return self::row( $label, 'ok', __( 'No .git folder in the plugin folder.', 'wp-event-list' ) );
		}
		return self::row(
			$label,
			'warning',
			__( 'This copy was installed from a git clone, so the plugin folder contains .git, the project\'s entire history. The plugin\'s .htaccess blocks it on Apache, but nginx and some hosts ignore .htaccess. Press "Run web checks" below to test whether it can be downloaded from this site. The fix is to install a release zip, or build one as README.md describes, instead of a clone. Deleting the .git folder by hand also works and does not affect the plugin\'s data.', 'wp-event-list' )
		);
	}

	private static function check_dev_files() {
		$label = __( 'Development files (GitHub workflows, Composer, PHPCS, tests)', 'wp-event-list' );
		$found = self::dev_files( WPEL_DIR );
		if ( ! $found ) {
			return self::row( $label, 'ok', __( 'None of the repository\'s development files are in the plugin folder.', 'wp-event-list' ) );
		}
		return self::row(
			$label,
			'warning',
			__( 'These development files are in the plugin folder, so the repository was uploaded instead of a release zip. They are never loaded by the plugin, but they describe how the project is built and tested (.github holds the GitHub Actions workflows) and do not belong on a live site. The plugin\'s .htaccess blocks them on Apache; press "Run web checks" below to test whether they can be downloaded. The fix is to install a release zip, or delete these over SFTP or your host\'s file manager. Event list data is not affected.', 'wp-event-list' ),
			$found
		);
	}

	private static function check_unexpected() {
		$label = __( 'Files that are not part of this version', 'wp-event-list' );
		$scan  = self::scan();
		if ( ! empty( $scan['failed'] ) ) {
			return self::row( $label, 'info', __( 'The plugin folder could not be read, so this was not checked.', 'wp-event-list' ) );
		}
		if ( ! $scan['unexpected'] ) {
			return self::row( $label, 'ok', __( 'The plugin folder holds exactly the files this version ships.', 'wp-event-list' ) );
		}
		$shown = array_slice( $scan['unexpected'], 0, 25 );
		$more  = count( $scan['unexpected'] ) - count( $shown );
		if ( $more > 0 ) {
			/* translators: %d: number of further entries */
			$shown[] = sprintf( __( '...and %d more', 'wp-event-list' ), $more );
		}
		return self::row(
			$label,
			'warning',
			sprintf(
				/* translators: %s: plugin version */
				__( 'These are in the plugin folder but are not part of WP Event List %s. Usually the repository was uploaded instead of a built zip, or an older version was copied over rather than replaced. It can also mean something was put there that should not be, which is worth a look either way. The plugin never loads them; remove them over SFTP or your host\'s file manager.', 'wp-event-list' ),
				WPEL_VERSION
			),
			$shown
		);
	}

	private static function check_guards() {
		$label = __( 'Direct-access protection files', 'wp-event-list' );
		$scan  = self::scan();
		if ( ! empty( $scan['failed'] ) ) {
			return self::row( $label, 'info', __( 'The plugin folder could not be read, so this was not checked.', 'wp-event-list' ) );
		}
		$problems = array_merge( $scan['missing_index'], $scan['missing_htaccess'], $scan['unguarded'], $scan['missing'] );
		if ( ! $problems ) {
			return self::row( $label, 'ok', __( 'Every folder has its index.php (and .htaccess where it should have one), and every PHP file stops unless WordPress loaded it.', 'wp-event-list' ) );
		}
		return self::row(
			$label,
			'error',
			__( 'Some protection files are missing or changed: folders without index.php can be listed, folders without .htaccess are not blocked on Apache, and a PHP file without its ABSPATH check can be run directly. Reinstall the plugin from a release zip to restore them.', 'wp-event-list' ),
			array_slice( $problems, 0, 40 )
		);
	}

	/* ---------------------------------------------------------------------
	 * Server and WordPress.
	 * ------------------------------------------------------------------ */

	private static function check_php() {
		$label = __( 'PHP version', 'wp-event-list' );
		if ( version_compare( PHP_VERSION, self::MIN_PHP, '<' ) ) {
			/* translators: 1: running version, 2: minimum version */
			return self::row( $label, 'error', sprintf( __( 'PHP %1$s is older than the %2$s this plugin needs. Ask your host to upgrade.', 'wp-event-list' ), PHP_VERSION, self::MIN_PHP ) );
		}
		if ( version_compare( PHP_VERSION, '8.1', '<' ) ) {
			/* translators: %s: running version */
			return self::row( $label, 'warning', sprintf( __( 'PHP %s works, but it no longer receives security fixes. Ask your host for PHP 8.2 or newer.', 'wp-event-list' ), PHP_VERSION ) );
		}
		/* translators: %s: running version */
		return self::row( $label, 'ok', sprintf( __( 'PHP %s.', 'wp-event-list' ), PHP_VERSION ) );
	}

	private static function check_wp() {
		$label = __( 'WordPress version', 'wp-event-list' );
		$wp    = get_bloginfo( 'version' );
		if ( version_compare( $wp, self::MIN_WP, '<' ) ) {
			/* translators: 1: running version, 2: minimum version */
			return self::row( $label, 'error', sprintf( __( 'WordPress %1$s is older than the %2$s this plugin needs.', 'wp-event-list' ), $wp, self::MIN_WP ) );
		}
		/* translators: %s: running version */
		return self::row( $label, 'ok', sprintf( __( 'WordPress %s. Keep it updated.', 'wp-event-list' ), $wp ) );
	}

	private static function check_db_server() {
		global $wpdb;
		$label = __( 'Database server', 'wp-event-list' );
		$raw   = (string) $wpdb->get_var( 'SELECT VERSION()' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- read-only, no input.
		if ( '' === $raw ) {
			return self::row( $label, 'info', __( 'The database version could not be read.', 'wp-event-list' ) );
		}
		$is_maria = false !== stripos( $raw, 'mariadb' );
		$version  = preg_match( '/^(\d+\.\d+(?:\.\d+)?)/', $raw, $m ) ? $m[1] : '0';
		$min      = $is_maria ? self::MIN_MARIA : self::MIN_MYSQL;
		$name     = $is_maria ? 'MariaDB' : 'MySQL';
		if ( version_compare( $version, $min, '<' ) ) {
			/* translators: 1: server name, 2: version, 3: minimum version */
			return self::row( $label, 'warning', sprintf( __( '%1$s %2$s is older than the %3$s this plugin is tested with.', 'wp-event-list' ), $name, $version, $min ) );
		}
		/* translators: 1: server name, 2: version */
		return self::row( $label, 'ok', sprintf( __( '%1$s %2$s.', 'wp-event-list' ), $name, $version ) );
	}

	private static function check_https() {
		$label = __( 'HTTPS', 'wp-event-list' );
		$home  = wp_parse_url( home_url( '/' ), PHP_URL_SCHEME );
		$admin = wp_parse_url( admin_url( '/' ), PHP_URL_SCHEME );
		if ( 'https' === $home && 'https' === $admin ) {
			return self::row( $label, 'ok', __( 'The site and the dashboard use https.', 'wp-event-list' ) );
		}
		return self::row( $label, 'warning', __( 'The site address or dashboard does not use https, so logins and the names, emails and phone numbers people enter can be read in transit. Ask your host for a certificate (most offer a free one) and change both addresses under Settings > General to https.', 'wp-event-list' ) );
	}

	private static function check_debug_display() {
		$label = __( 'PHP error display', 'wp-event-list' );
		$debug = defined( 'WP_DEBUG' ) && WP_DEBUG;
		$shown = $debug && ( ! defined( 'WP_DEBUG_DISPLAY' ) || WP_DEBUG_DISPLAY );
		if ( $shown ) {
			return self::row( $label, 'warning', __( 'WP_DEBUG is on and errors are shown on the page, which can reveal file paths and other details to visitors. On a live site set WP_DEBUG_DISPLAY to false in wp-config.php (or turn WP_DEBUG off).', 'wp-event-list' ) );
		}
		return self::row( $label, 'ok', __( 'PHP errors are not shown to visitors.', 'wp-event-list' ) );
	}

	/* ---------------------------------------------------------------------
	 * Event list data.
	 * ------------------------------------------------------------------ */

	private static function check_tables() {
		global $wpdb;
		$label   = __( 'Database tables', 'wp-event-list' );
		$missing = array();
		$engines = array();
		foreach ( WPEL_DB::TABLES as $t ) {
			$table = WPEL_DB::table( $t ); // Fixed whitelist inside WPEL_DB::table().
			$found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			if ( $found !== $table ) {
				$missing[] = $table;
				continue;
			}
			$engine = $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$wpdb->prepare(
					'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s',
					$table
				)
			);
			if ( is_string( $engine ) && '' !== $engine && 'innodb' !== strtolower( $engine ) ) {
				$engines[] = $table . ' (' . $engine . ')';
			}
		}
		if ( $missing ) {
			return self::row( $label, 'error', __( 'These tables are missing. Deactivate and activate the plugin to create them; existing data is kept.', 'wp-event-list' ), $missing );
		}
		if ( $engines ) {
			return self::row( $label, 'warning', __( 'These tables do not use InnoDB, so reservations cannot run in transactions or lock rows, and two people could take the last item at the same moment. Ask your host to convert them to InnoDB.', 'wp-event-list' ), $engines );
		}
		return self::row( $label, 'ok', __( 'All five plugin tables exist and use InnoDB.', 'wp-event-list' ) );
	}

	private static function check_db_version() {
		$label = __( 'Database schema version', 'wp-event-list' );
		$have  = (string) get_option( 'wpel_db_version', '' );
		if ( WPEL_DB_VERSION === $have ) {
			/* translators: %s: schema version */
			return self::row( $label, 'ok', sprintf( __( 'Version %s, current.', 'wp-event-list' ), $have ) );
		}
		return self::row(
			$label,
			'warning',
			sprintf(
				/* translators: 1: stored version, 2: expected version */
				__( 'The database is at version %1$s but this release expects %2$s. The upgrade runs on the next page load; if this stays, deactivate and activate the plugin.', 'wp-event-list' ),
				'' === $have ? '-' : $have,
				WPEL_DB_VERSION
			)
		);
	}



	/* ---------------------------------------------------------------------
	 * Web checks (only when the administrator presses the button).
	 * ------------------------------------------------------------------ */

	/**
	 * Requests that leave the server. Called only from the nonce- and
	 * capability-checked admin-post handler; every URL is built here, none
	 * comes from the request.
	 *
	 * @return array list of rows.
	 */
	public static function web_checks() {
		if ( true !== WPEL_Access::check( 'manage_options' ) ) {
			return array(); // Makes requests from the server: administrators only.
		}
		$rows = array( self::check_direct_access() );
		if ( self::has_git() ) {
			$rows[] = self::check_git_served();
		}
		if ( self::dev_files( WPEL_DIR ) ) {
			$rows[] = self::check_dev_served();
		}
		return $rows;
	}

	/** Is README.md in the plugin folder served? It should be refused by the .htaccess (or nginx rules). */
	private static function check_direct_access() {
		$label = __( 'Direct-access rules applied by the web server', 'wp-event-list' );
		$res   = self::self_request( plugins_url( 'README.md', WPEL_FILE ) );
		if ( null === $res ) {
			return self::row( $label, 'info', __( 'This site could not be reached from the server itself (some hosts block that), so this could not be tested.', 'wp-event-list' ) );
		}
		if ( 200 === $res['code'] && 0 === strpos( ltrim( $res['body'] ), '# WP Event List' ) ) {
			return self::row( $label, 'warning', __( 'The plugin\'s README.md can be downloaded from this site, so the plugin\'s .htaccess rules are not being applied (nginx ignores .htaccess, and some Apache hosts disable it). Every PHP file still refuses to run on its own, but other files in the folder can be read. Add the nginx rules from README.md, or ask your host to allow .htaccess overrides.', 'wp-event-list' ) );
		}
		if ( in_array( $res['code'], array( 401, 403, 404, 410 ), true ) ) {
			return self::row( $label, 'ok', __( 'Requests for non-asset files in the plugin folder are refused.', 'wp-event-list' ) );
		}
		/* translators: %d: HTTP status code */
		return self::row( $label, 'info', sprintf( __( 'The test request got an unexpected answer (HTTP %d), so the result is unclear.', 'wp-event-list' ), $res['code'] ) );
	}

	/** Is .git/HEAD served? Only asked when a .git folder exists. */
	private static function check_git_served() {
		$label = __( 'Repository history (.git) readable from the web', 'wp-event-list' );
		$res   = self::self_request( plugins_url( '.git/HEAD', WPEL_FILE ) );
		if ( null === $res ) {
			return self::row( $label, 'info', __( 'This site could not be reached from the server itself, so this could not be tested. Remove the .git folder to be safe.', 'wp-event-list' ) );
		}
		if ( 200 === $res['code'] && 0 === strpos( $res['body'], 'ref:' ) ) {
			return self::row(
				$label,
				'error',
				sprintf(
					/* translators: %s: plugin folder name */
					__( 'The .git folder can be downloaded from this site right now, which exposes the project history and anything ever committed to it. Delete the .git folder from wp-content/plugins/%s now, then install from a release zip.', 'wp-event-list' ),
					self::folder()
				)
			);
		}
		if ( in_array( $res['code'], array( 401, 403, 404, 410 ), true ) ) {
			return self::row( $label, 'warning', __( 'A request for .git was refused, so it is not served today. A server change could undo that, so removing the .git folder is still recommended.', 'wp-event-list' ) );
		}
		/* translators: %d: HTTP status code */
		return self::row( $label, 'info', sprintf( __( 'The test request got an unexpected answer (HTTP %d). Remove the .git folder to be safe.', 'wp-event-list' ), $res['code'] ) );
	}


	/** Are development files that exist in the plugin folder readable from the web? Only asked when some exist. */
	private static function check_dev_served() {
		$label   = __( 'Development files readable from the web', 'wp-event-list' );
		$served  = array();
		$refused = 0;
		$unknown = 0;
		foreach ( self::dev_probes( WPEL_DIR ) as $probe ) {
			$res     = self::self_request( plugins_url( $probe[0], WPEL_FILE ) );
			$verdict = self::dev_verdict( $res, $probe[1] );
			if ( 'served' === $verdict ) {
				$served[] = $probe[0];
			} elseif ( 'refused' === $verdict ) {
				$refused++;
			} else {
				$unknown++;
			}
		}
		if ( $served ) {
			return self::row(
				$label,
				'error',
				sprintf(
					/* translators: %s: plugin folder name */
					__( 'These development files can be downloaded from this site right now. Delete them from wp-content/plugins/%s, install from a release zip, and add the nginx rules from README.md if your server ignores .htaccess.', 'wp-event-list' ),
					self::folder()
				),
				$served
			);
		}
		if ( $unknown > 0 || 0 === $refused ) {
			return self::row( $label, 'info', __( 'This could not be tested for every file (the site could not be reached from the server itself, or the answer was unclear). Remove the development files to be safe.', 'wp-event-list' ) );
		}
		return self::row( $label, 'warning', __( 'Requests for the development files were refused, so they are not served today. A server change could undo that, so removing them is still recommended.', 'wp-event-list' ) );
	}

	/**
	 * Judge the answer to a request for a development file.
	 *
	 * @param array|null $res    As from self_request().
	 * @param string     $marker Text the real file starts with or contains near the top.
	 * @return string served, refused or unknown.
	 */
	public static function dev_verdict( $res, $marker ) {
		if ( ! is_array( $res ) || ! isset( $res['code'], $res['body'] ) ) {
			return 'unknown';
		}
		$code = (int) $res['code'];
		if ( 200 === $code && '' !== (string) $marker && false !== strpos( (string) $res['body'], (string) $marker ) ) {
			return 'served';
		}
		if ( in_array( $code, array( 401, 403, 404, 410 ), true ) ) {
			return 'refused';
		}
		return 'unknown';
	}

	/**
	 * GET a URL on this site. The URL is always built by this class from
	 * plugins_url(), never taken from input. Small response, short timeout.
	 *
	 * @param string $url URL on this site.
	 * @return array|null [ code => int, body => string ] or null when unreachable.
	 */
	private static function self_request( $url ) {
		$res = wp_remote_get(
			$url,
			array(
				'timeout'             => 5,
				'redirection'         => 3, // Follow http -> https so a redirect does not look like a refusal.
				'limit_response_size' => 2048,
				'sslverify'           => apply_filters( 'https_local_ssl_verify', false ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress core's own filter for loopback requests.
				'user-agent'          => 'WPEventList/' . WPEL_VERSION . ' health-check',
				'headers'             => array( 'Cache-Control' => 'no-cache' ),
			)
		);
		if ( is_wp_error( $res ) ) {
			return null;
		}
		return array(
			'code' => (int) wp_remote_retrieve_response_code( $res ),
			'body' => (string) wp_remote_retrieve_body( $res ),
		);
	}

	/* ---------------------------------------------------------------------
	 * File system.
	 * ------------------------------------------------------------------ */

	private static function has_git() {
		return file_exists( WPEL_DIR . '.git' );
	}

	/**
	 * Development files and folders present at the top of a plugin folder.
	 * Names come only from DEV_FILES; nothing from a request reaches the path.
	 *
	 * @param string $root Plugin folder, with or without a trailing slash.
	 * @return string[] Entries from DEV_FILES that exist, in DEV_FILES order.
	 */
	public static function dev_files( $root ) {
		$root  = trailingslashit( (string) $root );
		$found = array();
		foreach ( array_keys( self::DEV_FILES ) as $rel ) {
			$path = $root . rtrim( $rel, '/' );
			if ( '/' === substr( $rel, -1 ) ? ( is_dir( $path ) || is_link( $path ) ) : ( file_exists( $path ) || is_link( $path ) ) ) {
				$found[] = $rel;
			}
		}
		return $found;
	}

	/**
	 * Files the web check may request: one per development entry that exists,
	 * only when that exact file exists, is a regular file and not a link.
	 *
	 * @param string $root Plugin folder.
	 * @return array list of [ relative path, marker ].
	 */
	public static function dev_probes( $root ) {
		$root   = trailingslashit( (string) $root );
		$probes = array();
		foreach ( self::dev_files( $root ) as $rel ) {
			$probe = self::DEV_FILES[ $rel ];
			if ( ! is_array( $probe ) ) {
				continue;
			}
			$path = $root . $probe[0];
			if ( is_file( $path ) && ! is_link( $path ) ) {
				$probes[] = $probe;
			}
		}
		return $probes;
	}

	/** Other folders in wp-content/plugins holding this plugin's main file. */
	private static function other_copies() {
		$dir     = defined( 'WP_PLUGIN_DIR' ) ? WP_PLUGIN_DIR : WP_CONTENT_DIR . '/plugins';
		$here    = self::folder();
		$found   = array();
		$entries = is_dir( $dir ) ? scandir( $dir ) : false;
		if ( ! is_array( $entries ) ) {
			return $found;
		}
		foreach ( $entries as $entry ) {
			if ( '.' === $entry || '..' === $entry || $entry === $here ) {
				continue;
			}
			$main = $dir . '/' . $entry . '/' . self::MAIN_FILE;
			if ( is_dir( $dir . '/' . $entry ) && is_file( $main ) ) {
				$head = (string) file_get_contents( $main, false, null, 0, 2048 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file, first 2 KB only.
				if ( preg_match( '/^\s*\*\s*Plugin Name:\s*WP Event List\s*$/mi', $head ) ) {
					$found[] = $entry;
				}
			}
		}
		return $found;
	}

	/**
	 * Compare the plugin folder with MANIFEST. Cached for an hour against this
	 * version because the settings page and admin notice use it.
	 *
	 * @param bool $fresh Skip the cache.
	 * @return array unexpected, missing, missing_index, missing_htaccess, unguarded, failed.
	 */
	public static function scan( $fresh = false ) {
		$out  = array(
			'version'          => WPEL_VERSION,
			'unexpected'       => array(),
			'missing'          => array(),
			'missing_index'    => array(),
			'missing_htaccess' => array(),
			'unguarded'        => array(),
			'failed'           => false,
		);
		if ( true !== WPEL_Access::check( 'manage_options' ) ) {
			$out['failed'] = true;
			return $out; // Not cached.
		}
		if ( ! $fresh ) {
			$cached = get_transient( self::SCAN_CACHE );
			if ( is_array( $cached ) && isset( $cached['version'] ) && WPEL_VERSION === $cached['version'] ) {
				return $cached;
			}
		}
		$root = realpath( untrailingslashit( WPEL_DIR ) );
		if ( false === $root || ! is_dir( $root ) ) {
			$out['failed'] = true;
			return $out;
		}
		$expected = array_flip( self::MANIFEST );
		self::walk( $root, '', $expected, $out['unexpected'], 0 );
		sort( $out['unexpected'] );

		foreach ( self::MANIFEST as $rel ) {
			$path = $root . '/' . rtrim( $rel, '/' );
			if ( '/' === substr( $rel, -1 ) ) {
				if ( ! is_dir( $path ) ) {
					/* translators: %s: folder path */
					$out['missing'][] = sprintf( __( '%s (folder missing)', 'wp-event-list' ), $rel );
					continue;
				}
				if ( ! is_file( $path . '/index.php' ) ) {
					/* translators: %s: folder path */
					$out['missing_index'][] = sprintf( __( '%s (no index.php)', 'wp-event-list' ), $rel );
				}
				if ( ! in_array( $rel, self::PUBLIC_DIRS, true ) && ! is_file( $path . '/.htaccess' ) ) {
					/* translators: %s: folder path */
					$out['missing_htaccess'][] = sprintf( __( '%s (no .htaccess)', 'wp-event-list' ), $rel );
				}
				continue;
			}
			if ( ! is_file( $path ) ) {
				/* translators: %s: file path */
				$out['missing'][] = sprintf( __( '%s (file missing)', 'wp-event-list' ), $rel );
				continue;
			}
			if ( '.php' === substr( $rel, -4 ) && 'index.php' !== basename( $rel ) && ! self::php_is_guarded( $path ) ) {
				/* translators: %s: file path */
				$out['unguarded'][] = sprintf( __( '%s (no direct-access check)', 'wp-event-list' ), $rel );
			}
		}
		if ( ! is_file( $root . '/.htaccess' ) ) {
			array_unshift( $out['missing_htaccess'], __( '.htaccess in the plugin folder (missing)', 'wp-event-list' ) );
		}
		set_transient( self::SCAN_CACHE, $out, HOUR_IN_SECONDS );
		return $out;
	}

	/**
	 * Collect paths not in the manifest. An unexpected folder is reported once,
	 * not walked. Links (symlinks and Windows junctions) are reported and never
	 * followed, so the scan cannot leave the plugin folder or loop.
	 */
	private static function walk( $dir, $prefix, array $expected, array &$found, $depth ) {
		if ( $depth > self::SCAN_MAX_DEPTH || count( $found ) >= self::SCAN_MAX_ENTRIES ) {
			return;
		}
		$entries = scandir( $dir );
		if ( ! is_array( $entries ) ) {
			return;
		}
		foreach ( $entries as $entry ) {
			if ( '.' === $entry || '..' === $entry ) {
				continue;
			}
			if ( count( $found ) >= self::SCAN_MAX_ENTRIES ) {
				return;
			}
			if ( '' === $prefix && '.git' === $entry ) {
				continue; // check_git() reports it, with more to say.
			}
			if ( '' === $prefix && ( array_key_exists( $entry, self::DEV_FILES ) || array_key_exists( $entry . '/', self::DEV_FILES ) ) ) {
				continue; // check_dev_files() reports it, with more to say. (array_key_exists: some entries map to null.)
			}
			$path = $dir . DIRECTORY_SEPARATOR . $entry;
			$rel  = $prefix . $entry;
			$real = realpath( $path );
			if ( is_link( $path ) || false === $real || $real !== $path ) {
				$found[] = $rel . ( is_dir( $path ) ? '/' : '' ) . ' (link)';
				continue;
			}
			if ( is_dir( $real ) ) {
				if ( ! isset( $expected[ $rel . '/' ] ) ) {
					$found[] = $rel . '/';
					continue;
				}
				self::walk( $real, $rel . '/', $expected, $found, $depth + 1 );
			} elseif ( ! isset( $expected[ $rel ] ) ) {
				$found[] = $rel;
			}
		}
	}

	/** Does a PHP file stop unless WordPress loaded it? Reads the first 4 KB only. */
	private static function php_is_guarded( $path ) {
		$head = file_get_contents( $path, false, null, 0, 4096 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local plugin file.
		if ( ! is_string( $head ) ) {
			return false;
		}
		return (bool) preg_match( "/if\s*\(\s*!\s*defined\(\s*'(ABSPATH|WP_UNINSTALL_PLUGIN)'\s*\)\s*\)\s*\{?\s*exit/", $head );
	}

	/* ---------------------------------------------------------------------
	 * Admin notice.
	 * ------------------------------------------------------------------ */

	/**
	 * Warn administrators on the Plugins screen and plugin screens when the
	 * install itself is wrong (branch-named folder, second copy, .git folder),
	 * since those cause trouble at the next update.
	 */
	public static function notice() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$id     = $screen ? (string) $screen->id : '';
		if ( 'plugins' !== $id && false === strpos( $id, 'wpel-' ) ) {
			return;
		}
		if ( false !== strpos( $id, 'wpel-settings' ) ) {
			return; // The settings page shows the full health check.
		}
		$issues = array();
		foreach ( array( self::check_folder(), self::check_duplicates(), self::check_git() ) as $r ) {
			if ( in_array( $r['status'], array( 'warning', 'error' ), true ) ) {
				$issues[] = $r;
			}
		}
		if ( ! $issues ) {
			return;
		}
		$level = 'warning';
		foreach ( $issues as $r ) {
			if ( 'error' === $r['status'] ) {
				$level = 'error';
			}
		}
		echo '<div class="notice notice-' . esc_attr( $level ) . '"><p><strong>' . esc_html__( 'WP Event List: this copy was not installed from a release zip.', 'wp-event-list' ) . '</strong></p><ul style="list-style:disc;padding-left:20px">';
		foreach ( $issues as $r ) {
			echo '<li><strong>' . esc_html( $r['label'] ) . ':</strong> ' . esc_html( $r['detail'] ) . '</li>';
		}
		echo '</ul><p><a href="' . esc_url( admin_url( 'admin.php?page=wpel-settings#wpel-health' ) ) . '">' . esc_html__( 'See the installation health check', 'wp-event-list' ) . '</a></p></div>';
	}
}
