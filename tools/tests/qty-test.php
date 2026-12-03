<?php
/**
 * Quantity bounds: the minimum (1), the admin maximum (capped at 1,000,000),
 * "no more than is left", and every tampered value we could think of for the
 * Reserve quantity field.
 *
 * Run from the plugin folder:  php tools/tests/qty-test.php
 * Exit code 0 means every check passed.
 *
 * @package WPEventList
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

require __DIR__ . '/bootstrap.php';

$hard = WPEL_Qty::HARD_MAX;
wpel_check( 1000000 === $hard, 'hard maximum is exactly 1,000,000' );

/* ------------------------------------------------------- parse(): accepted. */
foreach ( array( '1' => 1, '7' => 7, '0007' => 7, ' 12 ' => 12, '1000000' => 1000000, '9999999' => 9999999 ) as $raw => $want ) {
	wpel_check( $want === WPEL_Qty::parse( (string) $raw ), "parse accepts '$raw' as $want" );
}
wpel_check( 5 === WPEL_Qty::parse( 5 ), 'parse accepts an int' );

/* ------------------------------------- parse(): tampered values are refused. */
$refused = array(
	'-1'                   => 'negative',
	'-5'                   => 'negative',
	'-0'                   => 'negative zero',
	'-1000000'             => 'large negative',
	'+5'                   => 'explicit plus sign',
	'1e3'                  => 'exponent (PHP (int) gives 1000)',
	'1E3'                  => 'upper-case exponent',
	'0x1A'                 => 'hex (PHP (int) gives 0)',
	'0b11'                 => 'binary',
	'2.5'                  => 'decimal (PHP (int) gives 2)',
	'2.0'                  => 'decimal zero',
	'.5'                   => 'leading decimal point',
	'3abc'                 => 'trailing junk (PHP (int) gives 3)',
	'abc'                  => 'letters',
	''                     => 'empty',
	' '                    => 'blank',
	'1 2'                  => 'inner space',
	"5\n"                  => 'trailing newline',
	"5\0"                  => 'null byte',
	'5;DROP TABLE x'       => 'SQL appended',
	'5<script>'            => 'markup appended',
	'10000000'             => '8 digits (over the 7-digit limit)',
	'99999999999999999999' => 'beyond 64-bit integer',
	'9223372036854775808'  => 'PHP_INT_MAX + 1',
	'１'                   => 'full-width digit',
	'٣'                    => 'Arabic-Indic digit',
	'1,000'                => 'thousands separator',
	'NaN'                  => 'NaN',
	'INF'                  => 'infinity',
	str_repeat( '1', 5000 ) => 'oversized string',
);
foreach ( $refused as $raw => $why ) {
	wpel_check( null === WPEL_Qty::parse( (string) $raw ), "parse refuses $why" );
}
wpel_check( null === WPEL_Qty::parse( array( '5' ) ), 'parse refuses an array (qty[]=5)' );
wpel_check( null === WPEL_Qty::parse( array() ), 'parse refuses an empty array' );
wpel_check( null === WPEL_Qty::parse( null ), 'parse refuses null (field missing)' );
wpel_check( null === WPEL_Qty::parse( 2.5 ), 'parse refuses a float' );
wpel_check( null === WPEL_Qty::parse( true ), 'parse refuses a boolean' );
wpel_check( null === WPEL_Qty::parse( -3 ), 'parse refuses a negative int' );
wpel_check( null === WPEL_Qty::parse( new stdClass() ), 'parse refuses an object' );

/* ------------------------------------------------ check_reserve(): minimum. */
$r = WPEL_Qty::check_reserve( '0', 10, 10 );
wpel_check( WPEL_Qty::TOO_SMALL === $r['error'] && 0 === $r['qty'], 'zero is below the minimum' );
$r = WPEL_Qty::check_reserve( '1', 10, 10 );
wpel_check( WPEL_Qty::OK === $r['error'] && 1 === $r['qty'], 'one is the minimum and is accepted' );

/* --------------------------------- check_reserve(): negative / tampered. */
foreach ( array( '-1', '-5', '-999999', '-0', '1e2', '0x10', '2.5', '3abc', '', array( '1' ) ) as $raw ) {
	$r     = WPEL_Qty::check_reserve( $raw, 10, 10 );
	$label = is_array( $raw ) ? 'array' : "'$raw'";
	wpel_check( WPEL_Qty::INVALID === $r['error'] && 0 === $r['qty'], "reserve refuses tampered quantity $label" );
}

/* -------------------------- check_reserve(): more than is left is refused. */
$r = WPEL_Qty::check_reserve( '4', 3, 10 );
wpel_check( WPEL_Qty::OVER_REMAINING === $r['error'] && 0 === $r['qty'], 'one more than is left is refused' );
$r = WPEL_Qty::check_reserve( '3', 3, 10 );
wpel_check( WPEL_Qty::OK === $r['error'] && 3 === $r['qty'], 'exactly what is left is accepted' );
$r = WPEL_Qty::check_reserve( '1000000', 3, 1000000 );
wpel_check( WPEL_Qty::OVER_REMAINING === $r['error'], 'the hard maximum is still refused when only 3 are left' );
$r = WPEL_Qty::check_reserve( '1', 0, 10 );
wpel_check( WPEL_Qty::NONE_LEFT === $r['error'], 'nothing left: even 1 is refused' );
$r = WPEL_Qty::check_reserve( '1', -5, 10 );
wpel_check( WPEL_Qty::NONE_LEFT === $r['error'], 'a corrupt negative remaining is treated as none left' );

/* ------------------------------ check_reserve(): admin per-reservation max. */
$r = WPEL_Qty::check_reserve( '6', 100, 5 );
wpel_check( WPEL_Qty::OVER_MAX === $r['error'], 'one more than the admin maximum is refused' );
$r = WPEL_Qty::check_reserve( '5', 100, 5 );
wpel_check( WPEL_Qty::OK === $r['error'] && 5 === $r['qty'], 'exactly the admin maximum is accepted' );
$r = WPEL_Qty::check_reserve( '2', 100, 0 );
wpel_check( WPEL_Qty::OVER_MAX === $r['error'], 'a corrupt admin maximum of 0 is treated as 1' );
$r = WPEL_Qty::check_reserve( '1000000', 1000000, 1000000 );
wpel_check( WPEL_Qty::OK === $r['error'] && 1000000 === $r['qty'], '1,000,000 is accepted when both limits allow it' );
$r = WPEL_Qty::check_reserve( '1000001', 5000000, 5000000 );
wpel_check( WPEL_Qty::OVER_MAX === $r['error'], '1,000,001 is refused even if a corrupt setting says 5,000,000' );
$r = WPEL_Qty::check_reserve( '9999999', 9999999, 9999999 );
wpel_check( WPEL_Qty::OVER_MAX === $r['error'], '7-digit values above the hard max are refused' );

/* ------------------------------------------------------------- limit(). */
wpel_check( 3 === WPEL_Qty::limit( 3, 10 ), 'limit is what is left when that is smaller' );
wpel_check( 10 === WPEL_Qty::limit( 50, 10 ), 'limit is the admin maximum when that is smaller' );
wpel_check( 0 === WPEL_Qty::limit( 0, 10 ), 'limit is 0 when nothing is left' );
wpel_check( 1000000 === WPEL_Qty::limit( 5000000, 5000000 ), 'limit never exceeds the hard maximum' );

/* -------------------------------- admin_amount(): quantity needed / max. */
foreach ( array( '1' => 1, '500' => 500, '1000000' => 1000000 ) as $raw => $want ) {
	wpel_check( $want === WPEL_Qty::admin_amount( (string) $raw ), "admin amount accepts $raw" );
}
foreach ( array( '0', '-1', '1000001', '9999999', '1e6', '5.5', '', 'x' ) as $raw ) {
	wpel_check( null === WPEL_Qty::admin_amount( $raw ), "admin amount refuses '$raw'" );
}

/* ----------------------------------------- Settings: the admin maximum. */
wpel_check( 1 === WPEL_Settings::defaults()['max_per_reservation'], 'a new install defaults the maximum per reservation to 1' );
wpel_reset();
wpel_check( 10 === WPEL_Settings::max_per_reservation(), 'a maximum the admin already saved (10) is kept, not replaced by the new default' );
$GLOBALS['wpel_t']['options'] = array();
wpel_check( 1 === WPEL_Settings::max_per_reservation(), 'with nothing saved, the maximum per reservation is 1' );
wpel_reset();
$s = WPEL_Settings::sanitize( array( 'max_per_reservation' => '1000001', 'rate_limit' => '10' ) );
wpel_check( 10 === $s['max_per_reservation'] && WPEL_Settings::$rejected, 'settings refuse a maximum above 1,000,000 and keep the old value' );
$s = WPEL_Settings::sanitize( array( 'max_per_reservation' => '-5', 'rate_limit' => '10' ) );
wpel_check( 10 === $s['max_per_reservation'] && WPEL_Settings::$rejected, 'settings refuse a negative maximum' );
$s = WPEL_Settings::sanitize( array( 'max_per_reservation' => '1000000', 'rate_limit' => '10' ) );
wpel_check( 1000000 === $s['max_per_reservation'] && ! WPEL_Settings::$rejected, 'settings accept exactly 1,000,000' );
$GLOBALS['wpel_t']['options']['wpel_settings'] = array( 'max_per_reservation' => 50000000 );
wpel_check( 1000000 === WPEL_Settings::max_per_reservation(), 'a tampered stored maximum is clamped to 1,000,000 when read' );

wpel_done();
