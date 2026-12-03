<?php
/**
 * Builds an installable WP Needs List zip with nothing but PHP: no git, no
 * zip command, no dependencies. Handy on Windows.
 *
 *   php tools/build-zip.php                       writes ../wp-needs-list-<version>.zip
 *   php tools/build-zip.php C:\path\to\out.zip    writes that file instead
 *
 * It packs the working tree, so uncommitted edits are included (the difference
 * from `git archive`, which packs the last commit). Both give one top-level
 * folder named wp-needs-list, which is what Plugins > Add New > Upload Plugin
 * expects and what updates use.
 *
 * Before writing anything it checks that the files to pack match
 * WPNL_Health::MANIFEST, so the installation health check stays accurate, and
 * that every folder has its index.php.
 *
 * This file is development-only: it is left out of every release zip, and
 * tools/.htaccess denies web requests for it if a repository copy is uploaded.
 *
 * @package WPNeedsList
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
function wpnl_build_fail( $msg ) {
	fwrite( STDERR, rtrim( $msg ) . "\n" );
	exit( 1 );
}

if ( ! class_exists( 'ZipArchive' ) ) {
	wpnl_build_fail( "PHP's zip extension is not enabled, so this script cannot build the archive. Enable extension=zip in php.ini, or use the git archive command in README.md." );
}

$wpnl_root = realpath( dirname( __DIR__ ) );
$wpnl_slug = 'wp-needs-list';
if ( false === $wpnl_root || ! is_file( $wpnl_root . '/' . $wpnl_slug . '.php' ) ) {
	wpnl_build_fail( 'Run this from a WP Needs List checkout: wp-needs-list.php was not found next to tools/.' );
}

/* Version from the plugin header. */
$wpnl_header = (string) file_get_contents( $wpnl_root . '/' . $wpnl_slug . '.php', false, null, 0, 8192 );
if ( ! preg_match( '/^\s*\*\s*Version:\s*([0-9][0-9A-Za-z.\-]*)\s*$/m', $wpnl_header, $wpnl_m ) ) {
	wpnl_build_fail( 'Could not read the Version: line from wp-needs-list.php.' );
}
$wpnl_version = $wpnl_m[1];

/* Output path: argument or ../wp-needs-list-<version>.zip. Never inside the plugin folder. */
$wpnl_out = ( isset( $argv[1] ) && '' !== trim( $argv[1] ) ) ? trim( $argv[1] ) : dirname( $wpnl_root ) . DIRECTORY_SEPARATOR . $wpnl_slug . '-' . $wpnl_version . '.zip';
if ( '.zip' !== strtolower( substr( $wpnl_out, -4 ) ) ) {
	wpnl_build_fail( 'The output file name must end in .zip.' );
}
$wpnl_out_dir = realpath( dirname( $wpnl_out ) );
if ( false === $wpnl_out_dir || ! is_dir( $wpnl_out_dir ) ) {
	wpnl_build_fail( 'The output folder does not exist: ' . dirname( $wpnl_out ) );
}
$wpnl_out = $wpnl_out_dir . DIRECTORY_SEPARATOR . basename( $wpnl_out );
if ( 0 === strpos( $wpnl_out_dir . DIRECTORY_SEPARATOR, $wpnl_root . DIRECTORY_SEPARATOR ) ) {
	wpnl_build_fail( 'Write the zip outside the plugin folder, or it would end up inside the next build.' );
}

/* Anything that is not part of the plugin. Mirrors export-ignore in .gitattributes. */
$wpnl_skip_dirs  = array( '.git', '.github', '.idea', '.vscode', 'node_modules', 'vendor', 'tools', 'tests' );
$wpnl_skip_files = array( '.gitignore', '.gitattributes', '.DS_Store', 'Thumbs.db', 'desktop.ini', '.editorconfig' );
$wpnl_skip_exts  = array( 'zip', 'log', 'swp', 'bak', 'orig', 'rej', 'tmp' );

$wpnl_iter = new RecursiveIteratorIterator(
	new RecursiveCallbackFilterIterator(
		new RecursiveDirectoryIterator( $wpnl_root, FilesystemIterator::SKIP_DOTS ),
		function ( $file ) use ( $wpnl_skip_dirs ) {
			return ! ( $file->isDir() && in_array( $file->getFilename(), $wpnl_skip_dirs, true ) );
		}
	),
	RecursiveIteratorIterator::SELF_FIRST
);

$wpnl_files = array();
$wpnl_dirs  = array();
foreach ( $wpnl_iter as $wpnl_file ) {
	$wpnl_rel = str_replace( DIRECTORY_SEPARATOR, '/', substr( $wpnl_file->getPathname(), strlen( $wpnl_root ) + 1 ) );
	if ( $wpnl_file->isLink() ) {
		wpnl_build_fail( "Refusing to pack a link: $wpnl_rel" );
	}
	if ( $wpnl_file->isDir() ) {
		$wpnl_dirs[] = $wpnl_rel . '/';
		continue;
	}
	if ( in_array( $wpnl_file->getFilename(), $wpnl_skip_files, true ) ) {
		continue;
	}
	if ( in_array( strtolower( $wpnl_file->getExtension() ), $wpnl_skip_exts, true ) ) {
		continue;
	}
	$wpnl_files[ $wpnl_rel ] = $wpnl_file->getPathname();
}
ksort( $wpnl_files );
sort( $wpnl_dirs );

/* Every folder needs its silence file. */
$wpnl_problems = array();
foreach ( $wpnl_dirs as $wpnl_d ) {
	if ( ! isset( $wpnl_files[ $wpnl_d . 'index.php' ] ) ) {
		$wpnl_problems[] = "folder without index.php: $wpnl_d";
	}
}

/* Compare with WPNL_Health::MANIFEST (read as text; the class needs WordPress to load). */
$wpnl_health = (string) file_get_contents( $wpnl_root . '/includes/class-wpnl-health.php' );
if ( ! preg_match( '/const MANIFEST = array\((.*?)\);/s', $wpnl_health, $wpnl_mm ) || ! preg_match_all( "/'([^']+)'/", $wpnl_mm[1], $wpnl_entries ) ) {
	wpnl_build_fail( 'Could not read WPNL_Health::MANIFEST from includes/class-wpnl-health.php.' );
}
$wpnl_expected = $wpnl_entries[1];
$wpnl_packed   = array_merge( array_keys( $wpnl_files ), $wpnl_dirs );
foreach ( array_diff( $wpnl_expected, $wpnl_packed ) as $wpnl_p ) {
	$wpnl_problems[] = "in the manifest but not packed: $wpnl_p";
}
foreach ( array_diff( $wpnl_packed, $wpnl_expected ) as $wpnl_p ) {
	$wpnl_problems[] = "packed but not in the manifest: $wpnl_p";
}
if ( $wpnl_problems ) {
	wpnl_build_fail( "Not building: the zip would not match WPNL_Health::MANIFEST, so the installation health check would be wrong.\n  " . implode( "\n  ", $wpnl_problems ) . "\nUpdate const MANIFEST in includes/class-wpnl-health.php (or add the missing index.php) and build again." );
}

/* Write to a temporary file first, then move it into place, so a failed build never leaves a half zip. */
$wpnl_tmp = $wpnl_out . '.tmp-' . getmypid();
$wpnl_zip = new ZipArchive();
if ( true !== $wpnl_zip->open( $wpnl_tmp, ZipArchive::CREATE | ZipArchive::OVERWRITE ) ) {
	wpnl_build_fail( "Could not create $wpnl_tmp" );
}
$wpnl_zip->addEmptyDir( $wpnl_slug );
foreach ( $wpnl_dirs as $wpnl_d ) {
	$wpnl_zip->addEmptyDir( $wpnl_slug . '/' . rtrim( $wpnl_d, '/' ) );
}
foreach ( $wpnl_files as $wpnl_rel => $wpnl_path ) {
	if ( ! $wpnl_zip->addFile( $wpnl_path, $wpnl_slug . '/' . $wpnl_rel ) ) {
		$wpnl_zip->close();
		@unlink( $wpnl_tmp ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		wpnl_build_fail( "Could not add $wpnl_rel" );
	}
}
if ( ! $wpnl_zip->close() ) {
	@unlink( $wpnl_tmp ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
	wpnl_build_fail( "Could not write $wpnl_tmp" );
}
if ( file_exists( $wpnl_out ) && ! unlink( $wpnl_out ) ) {
	@unlink( $wpnl_tmp ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
	wpnl_build_fail( "Could not replace $wpnl_out" );
}
if ( ! rename( $wpnl_tmp, $wpnl_out ) ) {
	@unlink( $wpnl_tmp ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
	wpnl_build_fail( "Could not move the zip to $wpnl_out" );
}

printf( "%s\n%d files, %.1f KB, version %s\n", $wpnl_out, count( $wpnl_files ), filesize( $wpnl_out ) / 1024, $wpnl_version );
