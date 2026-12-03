<?php
/**
 * "Browse Media Library" buttons (1.3.1): shown only to users who can upload
 * files, only for the fixed list of URL fields, with every attribute escaped;
 * the script accepts only the same fields, builds no HTML, and the server
 * still validates every address however it was entered.
 *
 * Run from the plugin folder:  php tools/tests/media-test.php
 *
 * @package WPEventList
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

require __DIR__ . '/bootstrap.php';

function esc_attr__( $s ) {
	return esc_attr( $s );
}
function esc_html_e( $s ) {
	echo esc_html( $s );
}
require WPEL_DIR . 'admin/class-wpel-admin.php';

function wpel_button( $target, array $caps ) {
	$GLOBALS['wpel_t']['caps'] = $caps;
	ob_start();
	WPEL_Admin::media_button( $target );
	return ob_get_clean();
}

/* ------------------------------------------------------------ Who sees it. */
foreach ( array_keys( WPEL_Admin::MEDIA_TARGETS ) as $t ) {
	wpel_check( '' === wpel_button( $t, array( 'wpel_manage' ) ), "no button without upload_files (Contributor): $t" );
}
$b = wpel_button( 'wpel-cimg', array( 'wpel_manage', 'upload_files' ) );
wpel_check( false !== strpos( $b, 'class="button wpel-media"' ) && false !== strpos( $b, 'data-target="wpel-cimg"' ) && false !== strpos( $b, 'data-kind="image"' ), 'campaign image: button offers images' );
wpel_check( false !== strpos( $b, 'type="button"' ), 'button never submits the form' );
wpel_check( false !== strpos( $b, 'aria-describedby="wpel-cimg-media-note"' ) && false !== strpos( $b, 'id="wpel-cimg-media-note"' ), 'button has a status line for messages' );
wpel_check( false !== strpos( $b, 'That file&#039;s address does not start with https://' ), 'apostrophe in the message is escaped in the attribute' );
$b = wpel_button( 'wpel-cinfo', array( 'upload_files' ) );
wpel_check( false !== strpos( $b, 'data-kind="any"' ), 'Event Details: button offers any file (PDFs)' );
$b = wpel_button( 'wpel-iimg', array( 'upload_files' ) );
wpel_check( false !== strpos( $b, 'data-kind="image"' ), 'item image: button offers images' );

/* --------------------------------------------------- Only the fixed fields. */
foreach ( array( 'wpel-title', '"><script>alert(1)</script>', 'wpel-cimg ', 'WPEL-CIMG', '', 'wpel-cimg"' ) as $bad ) {
	wpel_check( '' === wpel_button( $bad, array( 'upload_files' ) ), 'no button for field ' . var_export( $bad, true ) );
}
wpel_check( array( 'wpel-cimg', 'wpel-cinfo', 'wpel-iimg' ) === array_keys( WPEL_Admin::MEDIA_TARGETS ), 'button fields are the three URL fields' );
wpel_check( array( 'image', 'any', 'image' ) === array_values( WPEL_Admin::MEDIA_TARGETS ), 'only Event Details accepts any file' );

/* -------------------------------------------------------------- The script. */
$js = file_get_contents( WPEL_DIR . 'assets/media.js' );
wpel_check( false !== strpos( $js, "var TARGETS = [ 'wpel-cimg', 'wpel-cinfo', 'wpel-iimg' ];" ), 'script accepts the same fixed fields' );
wpel_check( false !== strpos( $js, "var KINDS = [ 'image', 'any' ];" ), 'script accepts only the two kinds' );
foreach ( array( 'innerHTML', 'outerHTML', 'insertAdjacentHTML', 'document.write', 'eval(', 'new Function', '.html(' ) as $bad ) {
	wpel_check( false === strpos( $js, $bad ), "script never uses $bad" );
}
wpel_check( false !== strpos( $js, 'textContent' ), 'messages are written as text' );
wpel_check( false !== strpos( $js, "u.protocol === 'https:' ? u.href : ''" ), 'script fills only https addresses' );
wpel_check( false !== strpos( $js, 'u.username || u.password' ), 'script refuses addresses with credentials' );

/* -------------------------------- Server rules are unchanged by the button. */
foreach ( array( 'http://example.test/wp-content/uploads/a.jpg', 'javascript:alert(1)', 'https://user:pw@example.test/a.pdf', 'https://example.test/a b.pdf', '//example.test/a.png' ) as $bad ) {
	wpel_check( null === WPEL_Util::image_url( $bad ) && null === WPEL_Util::info_url( $bad ), 'server still refuses ' . $bad );
}
wpel_check( 'https://example.test/wp-content/uploads/2026/12/flyer.pdf' === WPEL_Util::info_url( 'https://example.test/wp-content/uploads/2026/12/flyer.pdf' ), 'server accepts an https Media Library PDF' );

wpel_done();
