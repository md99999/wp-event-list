<?php
/**
 * Field validation: names, emails, phones, consent, honeypot and time stamp,
 * image URLs, ids, dates and CSV formula neutralising. Covers XSS payloads,
 * over-long and appended input, arrays, control characters and invalid UTF-8.
 *
 * Run from the plugin folder:  php tools/tests/input-test.php
 *
 * @package WPNeedsList
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

require __DIR__ . '/bootstrap.php';

/* ------------------------------------------------------------------ Name. */
wpnl_check( array( 'Pat Doe', '' ) === WPNL_Input::name( 'Pat Doe' ), 'plain name accepted' );
wpnl_check( array( "Seán O'Brien-Núñez", '' ) === WPNL_Input::name( "Seán O\\'Brien-Núñez" ), 'accents, apostrophe (slashed by WordPress) and hyphen accepted' );
wpnl_check( array( 'Pat Doe', '' ) === WPNL_Input::name( "  Pat\tDoe \n" ), 'whitespace normalised' );
wpnl_check( 'Pat Doe' === WPNL_Input::name( "Pat\x00 Doe" )[0], 'null byte removed' );
wpnl_check( WPNL_Input::REQUIRED === WPNL_Input::name( '' )[1], 'empty name required' );
wpnl_check( WPNL_Input::REQUIRED === WPNL_Input::name( '   ' )[1], 'blank name required' );
wpnl_check( WPNL_Input::REQUIRED === WPNL_Input::name( null )[1], 'missing name required' );
wpnl_check( WPNL_Input::INVALID === WPNL_Input::name( '12345' )[1], 'name needs a letter' );
wpnl_check( WPNL_Input::INVALID === WPNL_Input::name( array( 'Pat' ) )[1], 'name as array refused' );
wpnl_check( array( str_repeat( 'a', 100 ), '' ) === WPNL_Input::name( str_repeat( 'a', 100 ) ), '100 characters accepted' );
wpnl_check( WPNL_Input::TOO_LONG === WPNL_Input::name( str_repeat( 'a', 101 ) )[1], '101 characters refused, not truncated' );
wpnl_check( WPNL_Input::TOO_LONG === WPNL_Input::name( 'Pat' . str_repeat( ' x', 60 ) )[1], 'appended padding past the limit refused' );
wpnl_check( WPNL_Input::TOO_LONG === WPNL_Input::name( str_repeat( 'A', 1000000 ) )[1], '1 MB name refused before any regex' );
wpnl_check( array( str_repeat( 'é', 100 ), '' ) === WPNL_Input::name( str_repeat( 'é', 100 ) ), '100 two-byte characters accepted (limit counts characters)' );

$xss = array(
	'<script>alert(1)</script>',
	'Pat<script>alert(1)</script>',
	'<img src=x onerror=alert(1)>',
	'"><svg onload=alert(1)>',
	'Pat</td><td>',
	'<<SCRIPT>alert("x");//<</SCRIPT>',
);
foreach ( $xss as $p ) {
	wpnl_check( WPNL_Input::INVALID === WPNL_Input::name( $p )[1], 'markup in name refused: ' . $p );
}
// Quotes are allowed (names have them) and are escaped on output.
$q = WPNL_Input::name( 'Pat "PJ" Doe' );
wpnl_check( '' === $q[1] && false === strpos( esc_html( $q[0] ), '"' ), 'quotes allowed and neutralised by escaping' );
wpnl_check( WPNL_Input::INVALID === WPNL_Input::name( "Pat \xC3\x28Doe" )[1], 'malformed UTF-8 refused' );
wpnl_check( WPNL_Input::INVALID === WPNL_Input::name( "Pat \xC0\xBCscript\xC0\xBE" )[1], 'overlong UTF-8 encoding of < > refused' );
wpnl_check( '' === WPNL_Input::name( 'javascript:alert(1)' )[1], 'text that looks like a URL is just text (escaped on output)' );

/* ----------------------------------------------------------------- Email. */
wpnl_check( array( 'pat@example.com', '' ) === WPNL_Input::email( 'Pat@Example.com', true ), 'email accepted and lower-cased' );
wpnl_check( WPNL_Input::REQUIRED === WPNL_Input::email( '', true )[1], 'email required when set' );
wpnl_check( array( '', '' ) === WPNL_Input::email( '', false ), 'email optional when not required' );
foreach ( array( 'not-an-email', 'a@', '@b.com', 'a b@c.com', 'a@b.com<script>', "a@b.com\r\nBcc: x@y.com", 'a@b.com,c@d.com' ) as $bad ) {
	wpnl_check( '' !== WPNL_Input::email( $bad, true )[1], 'bad email refused: ' . addcslashes( $bad, "\r\n" ) );
}
wpnl_check( WPNL_Input::TOO_LONG === WPNL_Input::email( str_repeat( 'a', 95 ) . '@b.com', true )[1], 'email over 100 characters refused' );
wpnl_check( WPNL_Input::INVALID === WPNL_Input::email( array( 'a@b.com' ), true )[1], 'email as array refused' );

/* ----------------------------------------------------------------- Phone. */
foreach ( array( '555-123-4567', '(555) 123-4567', '+1 555 123 4567', '555.123.4567', '5551234567', '555-123-4567 x123', '555-123-4567 ext. 12', '+44 20 7946 0958' ) as $ok ) {
	wpnl_check( array( $ok, '' ) === WPNL_Input::phone( $ok, true ), 'phone accepted: ' . $ok );
}
foreach ( array( '12', '123456', '1234567890123456', 'call me', '555-123-4567; DROP TABLE', '555<b>1234567', '=1+2', '++15551234567', '555-1234567 x' ) as $bad ) {
	wpnl_check( '' !== WPNL_Input::phone( $bad, true )[1], 'bad phone refused: ' . $bad );
}
wpnl_check( WPNL_Input::REQUIRED === WPNL_Input::phone( '', true )[1], 'phone required when set' );
wpnl_check( array( '', '' ) === WPNL_Input::phone( '', false ), 'phone optional when not required' );
wpnl_check( WPNL_Input::TOO_LONG === WPNL_Input::phone( str_repeat( '5', 31 ), true )[1], 'phone over 30 characters refused' );

/* ------------------------------------------- Consent, honeypot, time stamp. */
wpnl_check( WPNL_Input::consent( '1' ), 'consent "1" accepted' );
foreach ( array( '', '0', 'on', 'true', '1 ', null ) as $bad ) {
	wpnl_check( ! WPNL_Input::consent( $bad ), 'consent refused: ' . var_export( $bad, true ) );
}
wpnl_check( ! WPNL_Input::consent( array( '1' ) ), 'consent as array refused' );
wpnl_check( WPNL_Input::honeypot_ok( '' ), 'empty honeypot accepted' );
wpnl_check( ! WPNL_Input::honeypot_ok( 'x' ) && ! WPNL_Input::honeypot_ok( null ) && ! WPNL_Input::honeypot_ok( array() ), 'filled, missing or array honeypot refused' );

$now = 1800000000;
$tok = WPNL_Input::time_token( $now - 10, 5 );
wpnl_check( WPNL_Input::time_token_ok( $tok, 5, $now ), 'time stamp 10 s old accepted' );
wpnl_check( ! WPNL_Input::time_token_ok( WPNL_Input::time_token( $now - 1, 5 ), 5, $now ), 'time stamp 1 s old refused (bot speed)' );
wpnl_check( ! WPNL_Input::time_token_ok( WPNL_Input::time_token( $now - 90000, 5 ), 5, $now ), 'time stamp over a day old refused' );
wpnl_check( ! WPNL_Input::time_token_ok( WPNL_Input::time_token( $now + 60, 5 ), 5, $now ), 'time stamp from the future refused' );
wpnl_check( ! WPNL_Input::time_token_ok( $tok, 6, $now ), 'time stamp for another item refused' );
wpnl_check( ! WPNL_Input::time_token_ok( ( $now - 100 ) . substr( $tok, strpos( $tok, '.' ) ), 5, $now ), 'time stamp with an edited time refused (signature)' );
wpnl_check( ! WPNL_Input::time_token_ok( array( $tok ), 5, $now ) && ! WPNL_Input::time_token_ok( '', 5, $now ), 'array or empty time stamp refused' );

/* --------------------------------------------------------- Image URLs. */
wpnl_check( 'https://example.org/img/pie.jpg' === WPNL_Util::image_url( 'https://example.org/img/pie.jpg' ), 'https image accepted' );
wpnl_check( '' === WPNL_Util::image_url( '' ), 'blank image allowed' );
foreach (
	array(
		'http://example.org/a.jpg',
		'javascript:alert(1)',
		'data:image/svg+xml;base64,PHN2Zz4=',
		'//example.org/a.jpg',
		'https://user:pass@example.org/a.jpg',
		'https://example.org/a.jpg" onerror="alert(1)',
		"https://example.org/a.jpg'><script>",
		'https://example.org/a b.jpg',
		'https:///a.jpg',
		'file:///etc/passwd',
		'../../wp-config.php',
		'https://example.org/' . str_repeat( 'a', 2100 ),
	) as $bad
) {
	wpnl_check( null === WPNL_Util::image_url( $bad ), 'image URL refused: ' . substr( $bad, 0, 60 ) );
}
wpnl_check( null === WPNL_Util::image_url( array( 'https://example.org/a.jpg' ) ), 'image URL as array refused' );

/* ---------------------------------------------------------- Ids, dates. */
wpnl_check( 12 === WPNL_Util::id( '12' ), 'id accepted' );
foreach ( array( '-1', '0x1', '1e3', '12abc', ' 12', '1.0', '', '99999999999999999999' ) as $bad ) {
	wpnl_check( 0 === WPNL_Util::id( $bad ), "id refused: '$bad'" );
}
wpnl_check( 0 === WPNL_Util::id( array( 1 ) ), 'id as array refused' );
wpnl_check( '2026-12-24 18:30:00' === WPNL_Util::datetime( '2026-12-24T18:30' ), 'datetime-local accepted' );
foreach ( array( '2026-02-30T10:00', '2026-12-24T25:00', '2026-12-24', '24/12/2026 18:30', '2026-12-24T18:30; DROP', '1999-01-01T00:00' ) as $bad ) {
	wpnl_check( null === WPNL_Util::datetime( $bad ), "datetime refused: '$bad'" );
}

/* ------------------------------------------------------------- Admin text. */
wpnl_check( 'Pie' === WPNL_Util::text( '<b>Pie</b>', 150 ), 'admin text strips tags' );
wpnl_check( 150 === WPNL_Util::len( WPNL_Util::text( str_repeat( 'x', 5000 ), 150 ) ), 'admin text capped to its column size' );
wpnl_check( '' === WPNL_Util::text( array( 'x' ), 150 ), 'admin text as array becomes empty' );

/* ----------------------------------------------------------- CSV export. */
foreach ( array( '=HYPERLINK("http://x","y")', '+1 555 123 4567', '-2+3', '@SUM(A1)', "\t=1", ' =1' ) as $f ) {
	wpnl_check( "'" === WPNL_Util::csv_safe( $f )[0], 'CSV formula neutralised: ' . addcslashes( $f, "\t" ) );
}
wpnl_check( 'Pat Doe' === WPNL_Util::csv_safe( 'Pat Doe' ), 'plain CSV value unchanged' );

wpnl_done();
