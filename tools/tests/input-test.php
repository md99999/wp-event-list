<?php
/**
 * Field validation: names, emails, phones, consent, honeypot and time stamp,
 * image URLs, ids, dates and CSV formula neutralising. Covers XSS payloads,
 * over-long and appended input, arrays, control characters and invalid UTF-8.
 *
 * Run from the plugin folder:  php tools/tests/input-test.php
 *
 * @package WPEventList
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

require __DIR__ . '/bootstrap.php';

/* ------------------------------------------------------------------ Name. */
wpel_check( array( 'Pat Doe', '' ) === WPEL_Input::name( 'Pat Doe' ), 'plain name accepted' );
wpel_check( array( "Seán O'Brien-Núñez", '' ) === WPEL_Input::name( "Seán O\\'Brien-Núñez" ), 'accents, apostrophe (slashed by WordPress) and hyphen accepted' );
wpel_check( array( 'Pat Doe', '' ) === WPEL_Input::name( "  Pat\tDoe \n" ), 'whitespace normalised' );
wpel_check( 'Pat Doe' === WPEL_Input::name( "Pat\x00 Doe" )[0], 'null byte removed' );
wpel_check( WPEL_Input::REQUIRED === WPEL_Input::name( '' )[1], 'empty name required' );
wpel_check( WPEL_Input::REQUIRED === WPEL_Input::name( '   ' )[1], 'blank name required' );
wpel_check( WPEL_Input::REQUIRED === WPEL_Input::name( null )[1], 'missing name required' );
wpel_check( WPEL_Input::INVALID === WPEL_Input::name( '12345' )[1], 'name needs a letter' );
wpel_check( WPEL_Input::INVALID === WPEL_Input::name( array( 'Pat' ) )[1], 'name as array refused' );
wpel_check( array( str_repeat( 'a', 100 ), '' ) === WPEL_Input::name( str_repeat( 'a', 100 ) ), '100 characters accepted' );
wpel_check( WPEL_Input::TOO_LONG === WPEL_Input::name( str_repeat( 'a', 101 ) )[1], '101 characters refused, not truncated' );
wpel_check( WPEL_Input::TOO_LONG === WPEL_Input::name( 'Pat' . str_repeat( ' x', 60 ) )[1], 'appended padding past the limit refused' );
wpel_check( WPEL_Input::TOO_LONG === WPEL_Input::name( str_repeat( 'A', 1000000 ) )[1], '1 MB name refused before any regex' );
wpel_check( array( str_repeat( 'é', 100 ), '' ) === WPEL_Input::name( str_repeat( 'é', 100 ) ), '100 two-byte characters accepted (limit counts characters)' );

$xss = array(
	'<script>alert(1)</script>',
	'Pat<script>alert(1)</script>',
	'<img src=x onerror=alert(1)>',
	'"><svg onload=alert(1)>',
	'Pat</td><td>',
	'<<SCRIPT>alert("x");//<</SCRIPT>',
);
foreach ( $xss as $p ) {
	wpel_check( WPEL_Input::INVALID === WPEL_Input::name( $p )[1], 'markup in name refused: ' . $p );
}
// Quotes are allowed (names have them) and are escaped on output.
$q = WPEL_Input::name( 'Pat "PJ" Doe' );
wpel_check( '' === $q[1] && false === strpos( esc_html( $q[0] ), '"' ), 'quotes allowed and neutralised by escaping' );
wpel_check( WPEL_Input::INVALID === WPEL_Input::name( "Pat \xC3\x28Doe" )[1], 'malformed UTF-8 refused' );
wpel_check( WPEL_Input::INVALID === WPEL_Input::name( "Pat \xC0\xBCscript\xC0\xBE" )[1], 'overlong UTF-8 encoding of < > refused' );
wpel_check( '' === WPEL_Input::name( 'javascript:alert(1)' )[1], 'text that looks like a URL is just text (escaped on output)' );

/* ----------------------------------------------------------------- Email. */
wpel_check( array( 'pat@example.com', '' ) === WPEL_Input::email( 'Pat@Example.com', true ), 'email accepted and lower-cased' );
wpel_check( WPEL_Input::REQUIRED === WPEL_Input::email( '', true )[1], 'email required when set' );
wpel_check( array( '', '' ) === WPEL_Input::email( '', false ), 'email optional when not required' );
foreach ( array( 'not-an-email', 'a@', '@b.com', 'a b@c.com', 'a@b.com<script>', "a@b.com\r\nBcc: x@y.com", 'a@b.com,c@d.com' ) as $bad ) {
	wpel_check( '' !== WPEL_Input::email( $bad, true )[1], 'bad email refused: ' . addcslashes( $bad, "\r\n" ) );
}
wpel_check( WPEL_Input::TOO_LONG === WPEL_Input::email( str_repeat( 'a', 95 ) . '@b.com', true )[1], 'email over 100 characters refused' );
wpel_check( WPEL_Input::INVALID === WPEL_Input::email( array( 'a@b.com' ), true )[1], 'email as array refused' );

/* ----------------------------------------------------------------- Phone. */
foreach ( array( '555-123-4567', '(555) 123-4567', '+1 555 123 4567', '555.123.4567', '5551234567', '555-123-4567 x123', '555-123-4567 ext. 12', '+44 20 7946 0958' ) as $ok ) {
	wpel_check( array( $ok, '' ) === WPEL_Input::phone( $ok, true ), 'phone accepted: ' . $ok );
}
foreach ( array( '12', '123456', '1234567890123456', 'call me', '555-123-4567; DROP TABLE', '555<b>1234567', '=1+2', '++15551234567', '555-1234567 x' ) as $bad ) {
	wpel_check( '' !== WPEL_Input::phone( $bad, true )[1], 'bad phone refused: ' . $bad );
}
wpel_check( WPEL_Input::REQUIRED === WPEL_Input::phone( '', true )[1], 'phone required when set' );
wpel_check( array( '', '' ) === WPEL_Input::phone( '', false ), 'phone optional when not required' );
wpel_check( WPEL_Input::TOO_LONG === WPEL_Input::phone( str_repeat( '5', 31 ), true )[1], 'phone over 30 characters refused' );

/* ------------------------------------------- Consent, honeypot, time stamp. */
wpel_check( WPEL_Input::consent( '1' ), 'consent "1" accepted' );
foreach ( array( '', '0', 'on', 'true', '1 ', null ) as $bad ) {
	wpel_check( ! WPEL_Input::consent( $bad ), 'consent refused: ' . var_export( $bad, true ) );
}
wpel_check( ! WPEL_Input::consent( array( '1' ) ), 'consent as array refused' );
wpel_check( WPEL_Input::honeypot_ok( '' ), 'empty honeypot accepted' );
wpel_check( ! WPEL_Input::honeypot_ok( 'x' ) && ! WPEL_Input::honeypot_ok( null ) && ! WPEL_Input::honeypot_ok( array() ), 'filled, missing or array honeypot refused' );

$now = 1800000000;
$tok = WPEL_Input::time_token( $now - 10, 5 );
wpel_check( WPEL_Input::time_token_ok( $tok, 5, $now ), 'time stamp 10 s old accepted' );
wpel_check( ! WPEL_Input::time_token_ok( WPEL_Input::time_token( $now - 1, 5 ), 5, $now ), 'time stamp 1 s old refused (bot speed)' );
wpel_check( ! WPEL_Input::time_token_ok( WPEL_Input::time_token( $now - 90000, 5 ), 5, $now ), 'time stamp over an hour old refused' );
wpel_check( ! WPEL_Input::time_token_ok( WPEL_Input::time_token( $now + 60, 5 ), 5, $now ), 'time stamp from the future refused' );
wpel_check( ! WPEL_Input::time_token_ok( $tok, 6, $now ), 'time stamp for another item refused' );
wpel_check( ! WPEL_Input::time_token_ok( ( $now - 100 ) . substr( $tok, strpos( $tok, '.' ) ), 5, $now ), 'time stamp with an edited time refused (signature)' );
wpel_check( ! WPEL_Input::time_token_ok( array( $tok ), 5, $now ) && ! WPEL_Input::time_token_ok( '', 5, $now ), 'array or empty time stamp refused' );

/* --------------------------------------------------------- Image URLs. */
wpel_check( 'https://example.org/img/pie.jpg' === WPEL_Util::image_url( 'https://example.org/img/pie.jpg' ), 'https image accepted' );
wpel_check( '' === WPEL_Util::image_url( '' ), 'blank image allowed' );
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
	wpel_check( null === WPEL_Util::image_url( $bad ), 'image URL refused: ' . substr( $bad, 0, 60 ) );
}
wpel_check( null === WPEL_Util::image_url( array( 'https://example.org/a.jpg' ) ), 'image URL as array refused' );

/* ------------------------------------------ Event Details (info) URLs. */
wpel_check( 'https://example.org/files/angel-tree.pdf' === WPEL_Util::info_url( 'https://example.org/files/angel-tree.pdf' ), 'https PDF Event Details link accepted' );
wpel_check( 'https://example.org/events/supper?year=2026#map' === WPEL_Util::info_url( 'https://example.org/events/supper?year=2026#map' ), 'https page with query and fragment accepted' );
wpel_check( '' === WPEL_Util::info_url( '' ) && '' === WPEL_Util::info_url( '   ' ), 'blank Event Details link allowed' );
foreach (
	array(
		'http://example.org/a.pdf',
		'javascript:alert(1)',
		'JaVaScRiPt:alert(1)',
		' javascript:alert(1)',
		'data:text/html;base64,PHNjcmlwdD4=',
		'vbscript:msgbox(1)',
		'//evil.example/a.pdf',
		'https://user:pass@example.org/a.pdf',
		'https://example.org/a.pdf" onclick="alert(1)',
		"https://example.org/a.pdf'><script>alert(1)</script>",
		'https://example.org/a.pdf`',
		'https://example.org/a\\\\b.pdf', // Arrives slashed, as WordPress delivers POST data.
		"https://example.org/a.pdf\nSet-Cookie: x=1",
		"https://example.org/a.pdf\0",
		'https://example.org/a b.pdf',
		'https:///a.pdf',
		'file:///etc/passwd',
		'../../wp-config.php',
		'/wp-admin/',
		'https://example.org/' . str_repeat( 'a', 2100 ),
	) as $bad
) {
	wpel_check( null === WPEL_Util::info_url( $bad ), 'Event Details URL refused: ' . addcslashes( substr( $bad, 0, 60 ), "\0..\37" ) );
}
wpel_check( null === WPEL_Util::info_url( array( 'https://example.org/a.pdf' ) ), 'Event Details URL as array refused' );
wpel_check( null === WPEL_Util::info_url( null ) && null === WPEL_Util::info_url( 5 ), 'Event Details URL as null or number refused' );

/* ---------------------------------------------------------- Ids, dates. */
wpel_check( 12 === WPEL_Util::id( '12' ), 'id accepted' );
foreach ( array( '-1', '0x1', '1e3', '12abc', ' 12', '1.0', '', '99999999999999999999' ) as $bad ) {
	wpel_check( 0 === WPEL_Util::id( $bad ), "id refused: '$bad'" );
}
wpel_check( 0 === WPEL_Util::id( array( 1 ) ), 'id as array refused' );
wpel_check( '2026-12-24 18:30:00' === WPEL_Util::datetime( '2026-12-24T18:30' ), 'datetime-local accepted' );
foreach ( array( '2026-02-30T10:00', '2026-12-24T25:00', '2026-12-24', '24/12/2026 18:30', '2026-12-24T18:30; DROP', '1999-01-01T00:00' ) as $bad ) {
	wpel_check( null === WPEL_Util::datetime( $bad ), "datetime refused: '$bad'" );
}

/* ------------------------------------------------------------- Admin text. */
wpel_check( 'Pie' === WPEL_Util::text( '<b>Pie</b>', 150 ), 'admin text strips tags' );
wpel_check( 150 === WPEL_Util::len( WPEL_Util::text( str_repeat( 'x', 5000 ), 150 ) ), 'admin text capped to its column size' );
wpel_check( '' === WPEL_Util::text( array( 'x' ), 150 ), 'admin text as array becomes empty' );

/* ----------------------------------------------------------- CSV export. */
foreach ( array( '=HYPERLINK("http://x","y")', '+1 555 123 4567', '-2+3', '@SUM(A1)', "\t=1", ' =1' ) as $f ) {
	wpel_check( "'" === WPEL_Util::csv_safe( $f )[0], 'CSV formula neutralised: ' . addcslashes( $f, "\t" ) );
}
wpel_check( 'Pat Doe' === WPEL_Util::csv_safe( 'Pat Doe' ), 'plain CSV value unchanged' );

wpel_done();
