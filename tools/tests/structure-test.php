<?php
/**
 * Packaging and hardening checks over the source tree: every PHP file refuses
 * direct requests, every folder has index.php (and a deny-all .htaccess where
 * it should), the health-check manifest matches the files, request
 * superglobals are only read through WPEL_Util, views never echo a raw
 * variable, and SQL is only built from whitelisted table names.
 *
 * Run from the plugin folder:  php tools/tests/structure-test.php
 *
 * @package WPEventList
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

require __DIR__ . '/bootstrap.php';
require WPEL_DIR . 'includes/class-wpel-health.php';

$root  = rtrim( WPEL_DIR, '/' );
$files = array();
$dirs  = array();
$it    = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::SELF_FIRST );
foreach ( $it as $f ) {
	$rel = substr( $f->getPathname(), strlen( $root ) + 1 );
	if ( preg_match( '#^(\.git|\.github|tools|vendor)(/|$)#', $rel ) || in_array( $rel, array( '.gitignore', '.gitattributes', 'composer.json', 'composer.lock', 'phpcs.xml.dist', 'phpcs.xml' ), true ) ) {
		continue;
	}
	if ( $f->isDir() ) {
		$dirs[] = $rel . '/';
	} else {
		$files[] = $rel;
	}
}

/* Manifest. */
$packed   = array_merge( $files, $dirs );
$manifest = WPEL_Health::MANIFEST;
wpel_check( ! array_diff( $manifest, $packed ), 'every manifest entry exists: ' . implode( ', ', array_diff( $manifest, $packed ) ) );
wpel_check( ! array_diff( $packed, $manifest ), 'every file is in the manifest: ' . implode( ', ', array_diff( $packed, $manifest ) ) );

/* index.php and .htaccess in every folder. */
foreach ( $dirs as $d ) {
	wpel_check( in_array( $d . 'index.php', $files, true ), "$d has index.php" );
	wpel_check( in_array( $d . '.htaccess', $files, true ), "$d has .htaccess" );
}
foreach ( array( 'admin/', 'includes/', 'public/', 'admin/views/', 'admin/views/partials/', 'public/views/' ) as $d ) {
	wpel_check( false !== strpos( (string) file_get_contents( $root . '/' . $d . '.htaccess' ), 'Require all denied' ), "$d .htaccess denies every request" );
}

foreach ( $files as $rel ) {
	if ( '.php' !== substr( $rel, -4 ) ) {
		continue;
	}
	$src = (string) file_get_contents( $root . '/' . $rel );

	if ( 'index.php' !== basename( $rel ) ) {
		wpel_check( 1 === preg_match( "/if\s*\(\s*!\s*defined\(\s*'(ABSPATH|WP_UNINSTALL_PLUGIN)'\s*\)\s*\)\s*\{?\s*exit/", substr( $src, 0, 4096 ) ), "$rel stops unless WordPress loaded it" );
	}

	// Superglobals only through WPEL_Util (which validates nothing itself, so every caller must).
	if ( 'includes/class-wpel-util.php' !== $rel ) {
		wpel_check( ! preg_match( '/\$_(GET|POST|REQUEST|COOKIE|FILES)\b/', $src ), "$rel reads no request superglobal directly" );
	}

	// No file uploads of its own: files come only through the WordPress Media
	// Library (wp.media), where core enforces allowed types, size limits,
	// non-executable storage and the upload_files capability.
	wpel_check( ! preg_match( '/\b(move_uploaded_file|is_uploaded_file|wp_handle_upload|wp_handle_sideload|media_handle_upload|media_handle_sideload|wp_upload_bits|wp_insert_attachment)\s*\(/', $src ), "$rel handles no uploads itself" );
	wpel_check( ! preg_match( '/[\'"](upload_mimes|wp_check_filetype_and_ext|upload_size_limit|wp_handle_upload_prefilter)[\'"]/', $src ), "$rel does not loosen WordPress upload rules" );
	wpel_check( false === stripos( $src, 'multipart/form-data' ) && ! preg_match( '/type=[\'"]file[\'"]/i', $src ), "$rel has no file upload field" );

	// No dynamic code execution or shell access anywhere.
	wpel_check( ! preg_match( '/\b(eval|assert|create_function|shell_exec|passthru|system|proc_open|popen|unserialize)\s*\(/', $src ), "$rel uses no eval / shell / unserialize" );
	wpel_check( ! in_array( '`', token_get_all( $src ), true ), "$rel has no backtick shell" );

	// Includes only from fixed paths.
	if ( preg_match_all( '/\b(include|require)(_once)?\s+([^;]+);/', $src, $m ) ) {
		foreach ( $m[3] as $path ) {
			wpel_check( ! preg_match( '/\$(?!pages\[)/', preg_replace( '/\$pages\[\s*\$page\s*\]\[2\]/', '', $path ) ) || false !== strpos( $path, "self::pages()" ), "$rel includes a fixed path: $path" );
		}
	}

	// Views: never echo a variable or call result without an escaping function.
	if ( false !== strpos( $rel, '/views/' ) ) {
		$lines = explode( "\n", $src );
		foreach ( $lines as $n => $line ) {
			if ( preg_match( '/\becho\s+(?!esc_|wp_kses|\(?\s*\'|"|\$wpel_[a-z_]+\s*\?\s*\'|number_format_i18n\()/', $line ) && ! preg_match( '/echo\s+\'\'\s*!==|echo\s+\$wpel_\w+\s*\?\s*esc_/', $line ) ) {
				wpel_check( false, "$rel:" . ( $n + 1 ) . ' echoes without escaping: ' . trim( $line ) );
			}
			if ( preg_match( '/<\?=\s*/', $line ) ) {
				wpel_check( false, "$rel:" . ( $n + 1 ) . ' uses short echo' );
			}
		}
	}

	// SQL: table names only from WPEL_DB::table(); never interpolate a request value.
	if ( preg_match_all( '/"(SELECT|UPDATE|INSERT|DELETE)[^"]*"/s', $src, $m ) ) {
		foreach ( $m[0] as $sql ) {
			preg_match_all( '/\$(\w+)/', $sql, $vars );
			foreach ( $vars[1] as $v ) {
				wpel_check( in_array( $v, array( 't', 'r', 'i', 'e', 'c', 'a', 'items', 'events', 'campaigns', 'res', 'where', 'col' ), true ), "$rel SQL interpolates only table names / prepared fragments (\$$v)" );
			}
		}
	}
}

/* Media Library picker: loaded only for users who may upload, and only through wp.media. */
$wpel_admin_src = (string) file_get_contents( $root . '/admin/class-wpel-admin.php' );
wpel_check( false !== strpos( $wpel_admin_src, "current_user_can( 'upload_files' )" ), 'media picker is gated on the upload_files capability' );
$wpel_media_js = (string) file_get_contents( $root . '/assets/media.js' );
wpel_check( false !== strpos( $wpel_media_js, 'window.wp.media(' ) && false === stripos( $wpel_media_js, 'FormData' ) && false === stripos( $wpel_media_js, 'XMLHttpRequest' ) && false === strpos( $wpel_media_js, 'fetch(' ), 'media.js only opens the WordPress media window and uploads nothing itself' );

wpel_done();
