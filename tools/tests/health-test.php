<?php
/**
 * Installation health: development files (GitHub Actions workflows, Composer,
 * PHPCS, tools) left in the plugin folder are reported, only fixed paths are
 * ever probed over the web, PHP is never requested, links are not followed,
 * and the web verdict needs the real file's content, not just HTTP 200.
 *
 * Run from the plugin folder:  php tools/tests/health-test.php
 *
 * @package WPEventList
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

require __DIR__ . '/bootstrap.php';
if ( ! function_exists( 'trailingslashit' ) ) {
	function trailingslashit( $s ) {
		return rtrim( $s, '/\\' ) . '/';
	}
}
if ( ! function_exists( 'untrailingslashit' ) ) {
	function untrailingslashit( $s ) {
		return rtrim( $s, '/\\' );
	}
}
require WPEL_DIR . 'includes/class-wpel-health.php';

/* A throwaway plugin folder. */
$tmp = sys_get_temp_dir() . '/wpel-health-' . bin2hex( random_bytes( 6 ) );
if ( ! mkdir( $tmp, 0700 ) ) {
	fwrite( STDERR, "Could not create $tmp\n" );
	exit( 1 );
}
$rm = function ( $dir ) use ( &$rm ) {
	foreach ( (array) scandir( $dir ) as $e ) {
		if ( '.' === $e || '..' === $e ) {
			continue;
		}
		$p = $dir . '/' . $e;
		if ( is_link( $p ) || ! is_dir( $p ) ) {
			unlink( $p );
		} else {
			$rm( $p );
		}
	}
	rmdir( $dir );
};
register_shutdown_function( $rm, $tmp );

/* Clean release folder: nothing found, nothing probed. */
file_put_contents( $tmp . '/wp-event-list.php', "<?php\n" );
file_put_contents( $tmp . '/README.md', "# WP Event List\n" );
wpel_check( array() === WPEL_Health::dev_files( $tmp ), 'a release folder has no development files' );
wpel_check( array() === WPEL_Health::dev_probes( $tmp ), 'a release folder gets no web probes' );

/* Every DEV_FILES entry is detected, files and folders. */
mkdir( $tmp . '/.github/workflows', 0700, true );
file_put_contents( $tmp . '/.github/workflows/checks.yml', "# x\nname: Checks\n" );
file_put_contents( $tmp . '/composer.json', '{"require-dev":{}}' );
file_put_contents( $tmp . '/composer.lock', '{"content-hash":"x"}' );
file_put_contents( $tmp . '/phpcs.xml.dist', '<ruleset/>' );
mkdir( $tmp . '/vendor/composer', 0700, true );
file_put_contents( $tmp . '/vendor/composer/installed.json', '{"packages":[]}' );
mkdir( $tmp . '/tools', 0700 );
file_put_contents( $tmp . '/tools/build-zip.php', "<?php\n" );
mkdir( $tmp . '/node_modules', 0700 );
file_put_contents( $tmp . '/.gitignore', "/vendor/\n" );
file_put_contents( $tmp . '/.gitattributes', "/tools export-ignore\n" );
$found = WPEL_Health::dev_files( $tmp );
foreach ( array( '.github/', 'composer.json', 'composer.lock', 'phpcs.xml.dist', 'vendor/', 'node_modules/', 'tools/', '.gitignore', '.gitattributes' ) as $want ) {
	wpel_check( in_array( $want, $found, true ), "detects $want" );
}
wpel_check( ! in_array( 'phpcs.xml', $found, true ), 'does not report a file that is not there (phpcs.xml)' );
wpel_check( ! in_array( 'README.md', $found, true ) && ! in_array( 'wp-event-list.php', $found, true ), 'release files are never reported as development files' );

/* A file named like a folder entry is not the folder, and vice versa. */
$tmp2 = $tmp . '/sub';
mkdir( $tmp2, 0700 );
file_put_contents( $tmp2 . '/.github', 'not a folder' );
mkdir( $tmp2 . '/composer.json', 0700 );
$f2 = WPEL_Health::dev_files( $tmp2 );
wpel_check( ! in_array( '.github/', $f2, true ), 'a plain file named .github is not the workflows folder' );
wpel_check( in_array( 'composer.json', $f2, true ), 'a folder named composer.json is still reported (anything at that path is unexpected)' );
wpel_check( array() === WPEL_Health::dev_probes( $tmp2 ), 'nothing is probed when the probe file itself does not exist' );

/* Probes: fixed list, never PHP, only existing regular files. */
$probes = WPEL_Health::dev_probes( $tmp );
$paths  = array_map(
	function ( $p ) {
		return $p[0];
	},
	$probes
);
wpel_check( in_array( '.github/workflows/checks.yml', $paths, true ), 'probes the GitHub workflow file' );
wpel_check( in_array( 'composer.json', $paths, true ) && in_array( 'composer.lock', $paths, true ) && in_array( 'vendor/composer/installed.json', $paths, true ), 'probes the Composer files' );
foreach ( $paths as $p ) {
	wpel_check( '.php' !== strtolower( substr( $p, -4 ) ), "never requests a PHP file ($p)" );
	wpel_check( false === strpos( $p, '..' ) && '/' !== $p[0], "probe path is relative and stays in the folder ($p)" );
}
foreach ( WPEL_Health::DEV_FILES as $rel => $probe ) {
	if ( is_array( $probe ) ) {
		wpel_check( 0 === strpos( $probe[0], rtrim( $rel, '/' ) ) && '' !== $probe[1], "DEV_FILES probe for $rel lies inside it and has a marker" );
		wpel_check( '.php' !== substr( $probe[0], -4 ), "DEV_FILES probe for $rel is not PHP" );
	}
}
wpel_check( null === WPEL_Health::DEV_FILES['tools/'], 'tools/ is never requested (it holds only PHP)' );

/* A link where a probe file should be is not requested. */
if ( function_exists( 'symlink' ) && @symlink( $tmp . '/README.md', $tmp . '/phpcs.xml' ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors
	wpel_check( in_array( 'phpcs.xml', WPEL_Health::dev_files( $tmp ), true ), 'a link named like a development file is reported' );
	$paths = array_map(
		function ( $p ) {
			return $p[0];
		},
		WPEL_Health::dev_probes( $tmp )
	);
	wpel_check( ! in_array( 'phpcs.xml', $paths, true ), 'a link is never requested over the web' );
}

/* Web verdicts. */
$v = array( 'WPEL_Health', 'dev_verdict' );
wpel_check( 'served' === call_user_func( $v, array( 'code' => 200, 'body' => "# Automated\nname: Checks\n" ), 'name: Checks' ), '200 with the real content: served' );
wpel_check( 'unknown' === call_user_func( $v, array( 'code' => 200, 'body' => '<html>Not found page</html>' ), 'name: Checks' ), '200 without the real content (a theme 404 page): not called served' );
wpel_check( 'unknown' === call_user_func( $v, array( 'code' => 200, 'body' => 'anything' ), '' ), 'an empty marker never counts as served' );
foreach ( array( 401, 403, 404, 410 ) as $c ) {
	wpel_check( 'refused' === call_user_func( $v, array( 'code' => $c, 'body' => 'name: Checks' ), 'name: Checks' ), "HTTP $c: refused" );
}
wpel_check( 'unknown' === call_user_func( $v, array( 'code' => 500, 'body' => '' ), 'x' ), 'HTTP 500: unknown' );
wpel_check( 'unknown' === call_user_func( $v, null, 'x' ), 'unreachable: unknown' );
wpel_check( 'unknown' === call_user_func( $v, array( 'code' => 200 ), 'x' ), 'malformed answer: unknown' );

/* The live row, on this repository checkout (which holds .github and composer.json). */
$m = new ReflectionMethod( 'WPEL_Health', 'check_dev_files' );
$m->setAccessible( true );
$row = $m->invoke( null );
wpel_check( 'warning' === $row['status'] && in_array( '.github/', $row['items'], true ), 'a repository checkout gets a warning that lists .github/' );
wpel_check( false !== strpos( $row['detail'], 'release zip' ), 'the warning says how to fix it' );

foreach ( array( 'scan', 'local_checks', 'web_checks' ) as $wpel_fn ) {
	$r = WPEL_Health::$wpel_fn();
	wpel_check( 'scan' === $wpel_fn ? ( $r['failed'] && ! $r['unexpected'] ) : array() === $r, "$wpel_fn() tells nothing without manage_options" );
}
wpel_check( array() === preg_grep( '/^wpel_health/', array_keys( $GLOBALS['wpel_t']['transients'] ) ), 'a refused scan is not cached' );
wpel_as_caps( array( 'manage_options' ) );
$scan = WPEL_Health::scan( true );
wpel_check( ! $scan['failed'], 'an administrator gets the scan' );
foreach ( array_keys( WPEL_Health::DEV_FILES ) as $rel ) {
	wpel_check( ! in_array( $rel, $scan['unexpected'], true ), "$rel is reported once, by the development-files row, not again as unexpected" );
}

/* Registered in the local checks, and every DEV_FILES name is kept out of the release. */
$src = (string) file_get_contents( WPEL_DIR . 'includes/class-wpel-health.php' );
wpel_check( false !== strpos( $src, 'self::check_dev_files(),' ), 'check_dev_files() runs with the local checks' );
wpel_check( false !== strpos( $src, 'self::check_dev_served();' ), 'check_dev_served() runs with the web checks' );
foreach ( array_keys( WPEL_Health::DEV_FILES ) as $rel ) {
	wpel_check( ! in_array( $rel, WPEL_Health::MANIFEST, true ), "$rel is not in the release manifest" );
}
$zip_src = (string) file_get_contents( WPEL_DIR . 'tools/build-zip.php' );
foreach ( array( '.github', 'vendor', 'tools', 'node_modules', 'composer.json', 'composer.lock', 'phpcs.xml.dist', 'phpcs.xml', '.gitignore', '.gitattributes' ) as $name ) {
	wpel_check( false !== strpos( $zip_src, "'$name'" ), "build-zip.php leaves out $name" );
}
$ht = (string) file_get_contents( WPEL_DIR . '.htaccess' );
foreach ( array( 'json', 'lock', 'dist', 'yml', 'xml' ) as $ext ) {
	wpel_check( false !== strpos( $ht, "|$ext|" ), ".htaccess denies .$ext" );
}

wpel_done();
