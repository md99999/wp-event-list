<?php
/**
 * Quantity bounds: the minimum (1), the admin maximum (capped at 1,000,000),
 * "no more than is left", and every tampered value we could think of for the
 * Reserve quantity field.
 *
 * Run from the plugin folder:  php tools/tests/qty-test.php
 * Exit code 0 means every check passed.
 *
 * @package WPNeedsList
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

require __DIR__ . '/bootstrap.php';

$hard = WPNL_Qty::HARD_MAX;
wpnl_check( 1000000 === $hard, 'hard maximum is exactly 1,000,000' );

/* ------------------------------------------------------- parse(): accepted. */
foreach ( array( '1' => 1, '7' => 7, '0007' => 7, ' 12 ' => 12, '1000000' => 1000000, '9999999' => 9999999 ) as $raw => $want ) {
	wpnl_check( $want === WPNL_Qty::parse( (string) $raw ), "parse accepts '$raw' as $want" );
}
wpnl_check( 5 === WPNL_Qty::parse( 5 ), 'parse accepts an int' );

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
	wpnl_check( null === WPNL_Qty::parse( (string) $raw ), "parse refuses $why" );
}
wpnl_check( null === WPNL_Qty::parse( array( '5' ) ), 'parse refuses an array (qty[]=5)' );
wpnl_check( null === WPNL_Qty::parse( array() ), 'parse refuses an empty array' );
wpnl_check( null === WPNL_Qty::parse( null ), 'parse refuses null (field missing)' );
wpnl_check( null === WPNL_Qty::parse( 2.5 ), 'parse refuses a float' );
wpnl_check( null === WPNL_Qty::parse( true ), 'parse refuses a boolean' );
wpnl_check( null === WPNL_Qty::parse( -3 ), 'parse refuses a negative int' );
wpnl_check( null === WPNL_Qty::parse( new stdClass() ), 'parse refuses an object' );

/* ------------------------------------------------ check_reserve(): minimum. */
$r = WPNL_Qty::check_reserve( '0', 10, 10 );
wpnl_check( WPNL_Qty::TOO_SMALL === $r['error'] && 0 === $r['qty'], 'zero is below the minimum' );
$r = WPNL_Qty::check_reserve( '1', 10, 10 );
wpnl_check( WPNL_Qty::OK === $r['error'] && 1 === $r['qty'], 'one is the minimum and is accepted' );

/* --------------------------------- check_reserve(): negative / tampered. */
foreach ( array( '-1', '-5', '-999999', '-0', '1e2', '0x10', '2.5', '3abc', '', array( '1' ) ) as $raw ) {
	$r     = WPNL_Qty::check_reserve( $raw, 10, 10 );
	$label = is_array( $raw ) ? 'array' : "'$raw'";
	wpnl_check( WPNL_Qty::INVALID === $r['error'] && 0 === $r['qty'], "reserve refuses tampered quantity $label" );
}

/* -------------------------- check_reserve(): more than is left is refused. */
$r = WPNL_Qty::check_reserve( '4', 3, 10 );
wpnl_check( WPNL_Qty::OVER_REMAINING === $r['error'] && 0 === $r['qty'], 'one more than is left is refused' );
$r = WPNL_Qty::check_reserve( '3', 3, 10 );
wpnl_check( WPNL_Qty::OK === $r['error'] && 3 === $r['qty'], 'exactly what is left is accepted' );
$r = WPNL_Qty::check_reserve( '1000000', 3, 1000000 );
wpnl_check( WPNL_Qty::OVER_REMAINING === $r['error'], 'the hard maximum is still refused when only 3 are left' );
$r = WPNL_Qty::check_reserve( '1', 0, 10 );
wpnl_check( WPNL_Qty::NONE_LEFT === $r['error'], 'nothing left: even 1 is refused' );
$r = WPNL_Qty::check_reserve( '1', -5, 10 );
wpnl_check( WPNL_Qty::NONE_LEFT === $r['error'], 'a corrupt negative remaining is treated as none left' );

/* ------------------------------ check_reserve(): admin per-reservation max. */
$r = WPNL_Qty::check_reserve( '6', 100, 5 );
wpnl_check( WPNL_Qty::OVER_MAX === $r['error'], 'one more than the admin maximum is refused' );
$r = WPNL_Qty::check_reserve( '5', 100, 5 );
wpnl_check( WPNL_Qty::OK === $r['error'] && 5 === $r['qty'], 'exactly the admin maximum is accepted' );
$r = WPNL_Qty::check_reserve( '2', 100, 0 );
wpnl_check( WPNL_Qty::OVER_MAX === $r['error'], 'a corrupt admin maximum of 0 is treated as 1' );
$r = WPNL_Qty::check_reserve( '1000000', 1000000, 1000000 );
wpnl_check( WPNL_Qty::OK === $r['error'] && 1000000 === $r['qty'], '1,000,000 is accepted when both limits allow it' );
$r = WPNL_Qty::check_reserve( '1000001', 5000000, 5000000 );
wpnl_check( WPNL_Qty::OVER_MAX === $r['error'], '1,000,001 is refused even if a corrupt setting says 5,000,000' );
$r = WPNL_Qty::check_reserve( '9999999', 9999999, 9999999 );
wpnl_check( WPNL_Qty::OVER_MAX === $r['error'], '7-digit values above the hard max are refused' );

/* ------------------------------------------------------------- limit(). */
wpnl_check( 3 === WPNL_Qty::limit( 3, 10 ), 'limit is what is left when that is smaller' );
wpnl_check( 10 === WPNL_Qty::limit( 50, 10 ), 'limit is the admin maximum when that is smaller' );
wpnl_check( 0 === WPNL_Qty::limit( 0, 10 ), 'limit is 0 when nothing is left' );
wpnl_check( 1000000 === WPNL_Qty::limit( 5000000, 5000000 ), 'limit never exceeds the hard maximum' );

/* -------------------------------- admin_amount(): quantity needed / max. */
foreach ( array( '1' => 1, '500' => 500, '1000000' => 1000000 ) as $raw => $want ) {
	wpnl_check( $want === WPNL_Qty::admin_amount( (string) $raw ), "admin amount accepts $raw" );
}
foreach ( array( '0', '-1', '1000001', '9999999', '1e6', '5.5', '', 'x' ) as $raw ) {
	wpnl_check( null === WPNL_Qty::admin_amount( $raw ), "admin amount refuses '$raw'" );
}

/* ----------------------------------------- Settings: the admin maximum. */
wpnl_reset();
$s = WPNL_Settings::sanitize( array( 'max_per_reservation' => '1000001', 'rate_limit' => '10' ) );
wpnl_check( 10 === $s['max_per_reservation'] && WPNL_Settings::$rejected, 'settings refuse a maximum above 1,000,000 and keep the old value' );
$s = WPNL_Settings::sanitize( array( 'max_per_reservation' => '-5', 'rate_limit' => '10' ) );
wpnl_check( 10 === $s['max_per_reservation'] && WPNL_Settings::$rejected, 'settings refuse a negative maximum' );
$s = WPNL_Settings::sanitize( array( 'max_per_reservation' => '1000000', 'rate_limit' => '10' ) );
wpnl_check( 1000000 === $s['max_per_reservation'] && ! WPNL_Settings::$rejected, 'settings accept exactly 1,000,000' );
$GLOBALS['wpnl_t']['options']['wpnl_settings'] = array( 'max_per_reservation' => 50000000 );
wpnl_check( 1000000 === WPNL_Settings::max_per_reservation(), 'a tampered stored maximum is clamped to 1,000,000 when read' );

wpnl_done();
