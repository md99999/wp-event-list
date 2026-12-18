<?php
/**
 * Builds an installable WP Event List zip with nothing but PHP: no git, no
 * zip command, no dependencies. Handy on Windows.
 *
 *   php tools/build-zip.php                       writes ../wp-event-list-<version>.zip
 *   php tools/build-zip.php C:\path\to\out.zip    writes that file instead
 *
 * It packs the working tree, so uncommitted edits are included (the difference
 * from `git archive`, which packs the last commit). Both give one top-level
 * folder named wp-event-list, which is what Plugins > Add New > Upload Plugin
 * expects and what updates use.
 *
 * Before writing anything it checks that the files to pack match
 * WPEL_Health::MANIFEST, so the installation health check stays accurate, and
 * that every folder has its index.php.
 *
 * This file is development-only: it is left out of every release zip, and
 * tools/.htaccess denies web requests for it if a repository copy is uploaded.
 *
 * @package WPEventList
 */

if ( 'cli' !== PHP_SAPI ) {
	if ( ! headers_sent() ) {
		header( 'HTTP/1.1 403 Forbidden' );
	}
	exit( 'CLI only.' );
}

/**
 * Print to stderr and stop.
 *
 * @param string $msg Message.
 */
function wpel_build_fail( $msg ) {
	fwrite( STDERR, rtrim( $msg ) . "\n" );
	exit( 1 );
}

if ( ! class_exists( 'ZipArchive' ) ) {
	wpel_build_fail( "PHP's zip extension is not enabled, so this script cannot build the archive. Enable extension=zip in php.ini, or use the git archive command in README.md." );
}

$wpel_root = realpath( dirname( __DIR__ ) );
$wpel_slug = 'wp-event-list';
if ( false === $wpel_root || ! is_file( $wpel_root . '/' . $wpel_slug . '.php' ) ) {
	wpel_build_fail( 'Run this from a WP Event List checkout: wp-event-list.php was not found next to tools/.' );
}

/* Version from the plugin header. */
$wpel_header = (string) file_get_contents( $wpel_root . '/' . $wpel_slug . '.php', false, null, 0, 8192 );
if ( ! preg_match( '/^\s*\*\s*Version:\s*([0-9][0-9A-Za-z.\-]*)\s*$/m', $wpel_header, $wpel_m ) ) {
	wpel_build_fail( 'Could not read the Version: line from wp-event-list.php.' );
}
$wpel_version = $wpel_m[1];

/* Output path: argument or ../wp-event-list-<version>.zip. Never inside the plugin folder. */
$wpel_out = ( isset( $argv[1] ) && '' !== trim( $argv[1] ) ) ? trim( $argv[1] ) : dirname( $wpel_root ) . DIRECTORY_SEPARATOR . $wpel_slug . '-' . $wpel_version . '.zip';
if ( '.zip' !== strtolower( substr( $wpel_out, -4 ) ) ) {
	wpel_build_fail( 'The output file name must end in .zip.' );
}
$wpel_out_dir = realpath( dirname( $wpel_out ) );
if ( false === $wpel_out_dir || ! is_dir( $wpel_out_dir ) ) {
	wpel_build_fail( 'The output folder does not exist: ' . dirname( $wpel_out ) );
}
$wpel_out = $wpel_out_dir . DIRECTORY_SEPARATOR . basename( $wpel_out );
if ( 0 === strpos( $wpel_out_dir . DIRECTORY_SEPARATOR, $wpel_root . DIRECTORY_SEPARATOR ) ) {
	wpel_build_fail( 'Write the zip outside the plugin folder, or it would end up inside the next build.' );
}

/* Anything that is not part of the plugin. Mirrors export-ignore in .gitattributes. */
$wpel_skip_dirs  = array( '.git', '.github', '.idea', '.vscode', 'node_modules', 'vendor', 'tools', 'tests' );
$wpel_skip_files = array( '.gitignore', '.gitattributes', '.DS_Store', 'Thumbs.db', 'desktop.ini', '.editorconfig', 'composer.json', 'composer.lock', 'phpcs.xml.dist', 'phpcs.xml' );
$wpel_skip_exts  = array( 'zip', 'log', 'swp', 'bak', 'orig', 'rej', 'tmp' );

$wpel_iter = new RecursiveIteratorIterator(
	new RecursiveCallbackFilterIterator(
		new RecursiveDirectoryIterator( $wpel_root, FilesystemIterator::SKIP_DOTS ),
		function ( $file ) use ( $wpel_skip_dirs ) {
			return ! ( $file->isDir() && in_array( $file->getFilename(), $wpel_skip_dirs, true ) );
		}
	),
	RecursiveIteratorIterator::SELF_FIRST
);

$wpel_files = array();
$wpel_dirs  = array();
foreach ( $wpel_iter as $wpel_file ) {
	$wpel_rel = str_replace( DIRECTORY_SEPARATOR, '/', substr( $wpel_file->getPathname(), strlen( $wpel_root ) + 1 ) );
	if ( $wpel_file->isLink() ) {
		wpel_build_fail( "Refusing to pack a link: $wpel_rel" );
	}
	if ( $wpel_file->isDir() ) {
		$wpel_dirs[] = $wpel_rel . '/';
		continue;
	}
	if ( in_array( $wpel_file->getFilename(), $wpel_skip_files, true ) ) {
		continue;
	}
	if ( in_array( strtolower( $wpel_file->getExtension() ), $wpel_skip_exts, true ) ) {
		continue;
	}
	$wpel_files[ $wpel_rel ] = $wpel_file->getPathname();
}
ksort( $wpel_files );
sort( $wpel_dirs );

/* Every folder needs its silence file. */
$wpel_problems = array();
foreach ( $wpel_dirs as $wpel_d ) {
	if ( ! isset( $wpel_files[ $wpel_d . 'index.php' ] ) ) {
		$wpel_problems[] = "folder without index.php: $wpel_d";
	}
}

/* Compare with WPEL_Health::MANIFEST (read as text; the class needs WordPress to load). */
$wpel_health = (string) file_get_contents( $wpel_root . '/includes/class-wpel-health.php' );
if ( ! preg_match( '/const MANIFEST = array\((.*?)\);/s', $wpel_health, $wpel_mm ) || ! preg_match_all( "/'([^']+)'/", $wpel_mm[1], $wpel_entries ) ) {
	wpel_build_fail( 'Could not read WPEL_Health::MANIFEST from includes/class-wpel-health.php.' );
}
$wpel_expected = $wpel_entries[1];
$wpel_packed   = array_merge( array_keys( $wpel_files ), $wpel_dirs );
foreach ( array_diff( $wpel_expected, $wpel_packed ) as $wpel_p ) {
	$wpel_problems[] = "in the manifest but not packed: $wpel_p";
}
foreach ( array_diff( $wpel_packed, $wpel_expected ) as $wpel_p ) {
	$wpel_problems[] = "packed but not in the manifest: $wpel_p";
}
if ( $wpel_problems ) {
	wpel_build_fail( "Not building: the zip would not match WPEL_Health::MANIFEST, so the installation health check would be wrong.\n  " . implode( "\n  ", $wpel_problems ) . "\nUpdate const MANIFEST in includes/class-wpel-health.php (or add the missing index.php) and build again." );
}

/* Write to a temporary file first, then move it into place, so a failed build never leaves a half zip. */
$wpel_tmp = $wpel_out . '.tmp-' . getmypid();
$wpel_zip = new ZipArchive();
if ( true !== $wpel_zip->open( $wpel_tmp, ZipArchive::CREATE | ZipArchive::OVERWRITE ) ) {
	wpel_build_fail( "Could not create $wpel_tmp" );
}
$wpel_zip->addEmptyDir( $wpel_slug );
foreach ( $wpel_dirs as $wpel_d ) {
	$wpel_zip->addEmptyDir( $wpel_slug . '/' . rtrim( $wpel_d, '/' ) );
}
foreach ( $wpel_files as $wpel_rel => $wpel_path ) {
	if ( ! $wpel_zip->addFile( $wpel_path, $wpel_slug . '/' . $wpel_rel ) ) {
		$wpel_zip->close();
		@unlink( $wpel_tmp ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		wpel_build_fail( "Could not add $wpel_rel" );
	}
}
if ( ! $wpel_zip->close() ) {
	@unlink( $wpel_tmp ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
	wpel_build_fail( "Could not write $wpel_tmp" );
}
if ( file_exists( $wpel_out ) && ! unlink( $wpel_out ) ) {
	@unlink( $wpel_tmp ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
	wpel_build_fail( "Could not replace $wpel_out" );
}
if ( ! rename( $wpel_tmp, $wpel_out ) ) {
	@unlink( $wpel_tmp ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
	wpel_build_fail( "Could not move the zip to $wpel_out" );
}

printf( "%s\n%d files, %.1f KB, version %s\n", $wpel_out, count( $wpel_files ), filesize( $wpel_out ) / 1024, $wpel_version );
