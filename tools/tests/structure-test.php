<?php
/**
 * Packaging and hardening checks over the source tree: every PHP file refuses
 * direct requests, every folder has index.php (and a deny-all .htaccess where
 * it should), the health-check manifest matches the files, request
 * superglobals are only read through WPNL_Util, views never echo a raw
 * variable, and SQL is only built from whitelisted table names.
 *
 * Run from the plugin folder:  php tools/tests/structure-test.php
 *
 * @package WPNeedsList
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

require __DIR__ . '/bootstrap.php';
require WPNL_DIR . 'includes/class-wpnl-health.php';

$root  = rtrim( WPNL_DIR, '/' );
$files = array();
$dirs  = array();
$it    = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::SELF_FIRST );
foreach ( $it as $f ) {
	$rel = substr( $f->getPathname(), strlen( $root ) + 1 );
	if ( preg_match( '#^(\.git|tools)(/|$)#', $rel ) || in_array( $rel, array( '.gitignore', '.gitattributes' ), true ) ) {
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
$manifest = WPNL_Health::MANIFEST;
wpnl_check( ! array_diff( $manifest, $packed ), 'every manifest entry exists: ' . implode( ', ', array_diff( $manifest, $packed ) ) );
wpnl_check( ! array_diff( $packed, $manifest ), 'every file is in the manifest: ' . implode( ', ', array_diff( $packed, $manifest ) ) );

/* index.php and .htaccess in every folder. */
foreach ( $dirs as $d ) {
	wpnl_check( in_array( $d . 'index.php', $files, true ), "$d has index.php" );
	wpnl_check( in_array( $d . '.htaccess', $files, true ), "$d has .htaccess" );
}
foreach ( array( 'admin/', 'includes/', 'public/', 'admin/views/', 'admin/views/partials/', 'public/views/' ) as $d ) {
	wpnl_check( false !== strpos( (string) file_get_contents( $root . '/' . $d . '.htaccess' ), 'Require all denied' ), "$d .htaccess denies every request" );
}

foreach ( $files as $rel ) {
	if ( '.php' !== substr( $rel, -4 ) ) {
		continue;
	}
	$src = (string) file_get_contents( $root . '/' . $rel );

	if ( 'index.php' !== basename( $rel ) ) {
		wpnl_check( 1 === preg_match( "/if\s*\(\s*!\s*defined\(\s*'(ABSPATH|WP_UNINSTALL_PLUGIN)'\s*\)\s*\)\s*\{?\s*exit/", substr( $src, 0, 4096 ) ), "$rel stops unless WordPress loaded it" );
	}

	// Superglobals only through WPNL_Util (which validates nothing itself, so every caller must).
	if ( 'includes/class-wpnl-util.php' !== $rel ) {
		wpnl_check( ! preg_match( '/\$_(GET|POST|REQUEST|COOKIE|FILES)\b/', $src ), "$rel reads no request superglobal directly" );
	}

	// No dynamic code execution or shell access anywhere.
	wpnl_check( ! preg_match( '/\b(eval|assert|create_function|shell_exec|passthru|system|proc_open|popen|unserialize)\s*\(/', $src ), "$rel uses no eval / shell / unserialize" );
	wpnl_check( ! in_array( '`', token_get_all( $src ), true ), "$rel has no backtick shell" );

	// Includes only from fixed paths.
	if ( preg_match_all( '/\b(include|require)(_once)?\s+([^;]+);/', $src, $m ) ) {
		foreach ( $m[3] as $path ) {
			wpnl_check( ! preg_match( '/\$(?!pages\[)/', preg_replace( '/\$pages\[\s*\$page\s*\]\[2\]/', '', $path ) ) || false !== strpos( $path, "self::pages()" ), "$rel includes a fixed path: $path" );
		}
	}

	// Views: never echo a variable or call result without an escaping function.
	if ( false !== strpos( $rel, '/views/' ) ) {
		$lines = explode( "\n", $src );
		foreach ( $lines as $n => $line ) {
			if ( preg_match( '/\becho\s+(?!esc_|wp_kses|\(?\s*\'|"|\$wpnl_[a-z_]+\s*\?\s*\'|number_format_i18n\()/', $line ) && ! preg_match( '/echo\s+\'\'\s*!==|echo\s+\$wpnl_\w+\s*\?\s*esc_/', $line ) ) {
				wpnl_check( false, "$rel:" . ( $n + 1 ) . ' echoes without escaping: ' . trim( $line ) );
			}
			if ( preg_match( '/<\?=\s*/', $line ) ) {
				wpnl_check( false, "$rel:" . ( $n + 1 ) . ' uses short echo' );
			}
		}
	}

	// SQL: table names only from WPNL_DB::table(); never interpolate a request value.
	if ( preg_match_all( '/"(SELECT|UPDATE|INSERT|DELETE)[^"]*"/s', $src, $m ) ) {
		foreach ( $m[0] as $sql ) {
			preg_match_all( '/\$(\w+)/', $sql, $vars );
			foreach ( $vars[1] as $v ) {
				wpnl_check( in_array( $v, array( 't', 'r', 'i', 'e', 'c', 'items', 'events', 'campaigns', 'res', 'where', 'col' ), true ), "$rel SQL interpolates only table names / prepared fragments (\$$v)" );
			}
		}
	}
}

wpnl_done();
