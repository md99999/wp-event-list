<?php
/**
 * Quantity rules: the one place that turns a raw request value into a number
 * of items, for the public "Reserve" field and the admin quantity fields.
 *
 * The rule is "reject, never repair": a value is accepted only when it is a
 * plain string of 1 to 7 ASCII digits (optionally with surrounding spaces).
 * Everything else is refused outright rather than coerced, because PHP's own
 * conversions would quietly turn tampered input into a number:
 *
 *   "-5"     (int) gives -5            negative          -> refused
 *   "1e3"    (int) gives 1000          exponent          -> refused
 *   "0x1A"   (int) gives 0             hex               -> refused
 *   "2.9"    (int) gives 2             decimal           -> refused
 *   "3abc"   (int) gives 3             trailing junk     -> refused
 *   "99999999999999999999"  overflow  -> refused by the 7-digit limit
 *   array / object (qty[]=1)          -> refused
 *   "١٢" (non-ASCII digits)           -> refused
 *
 * A parsed value then has to fall inside [1, the smallest of: HARD_MAX, the
 * admin's per-reservation maximum, what is still needed]. That check here is
 * for the error message; the decisive check that stops two people taking the
 * last item at the same moment is the conditional UPDATE in
 * WPNL_Reservations::reserve(), which the database runs atomically.
 *
 * This class has no WordPress dependencies so it can be tested on its own.
 *
 * @package WPNeedsList
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPNL_Qty {

	/** Absolute ceiling for any quantity anywhere in the plugin. */
	const HARD_MAX = 1000000;

	/** Digits accepted: enough for HARD_MAX, far below PHP_INT_MAX on 32-bit builds. */
	const MAX_DIGITS = 7;

	/** Longest raw value even looked at, so a huge string never reaches the regex. */
	const RAW_MAX_BYTES = 32;

	/** Error codes returned by check_reserve(). */
	const OK             = '';
	const INVALID        = 'invalid';
	const TOO_SMALL      = 'too_small';
	const OVER_MAX       = 'over_max';
	const OVER_REMAINING = 'over_remaining';
	const NONE_LEFT      = 'none_left';

	/**
	 * Parse a raw value as a whole number of items.
	 *
	 * @param mixed $raw Raw request value.
	 * @return int|null The number, or null when the value is not a plain whole number.
	 */
	public static function parse( $raw ) {
		if ( is_int( $raw ) ) {
			return ( $raw >= 0 && $raw <= 9999999 ) ? $raw : null;
		}
		if ( ! is_string( $raw ) || strlen( $raw ) > self::RAW_MAX_BYTES ) {
			return null;
		}
		$s = trim( $raw, ' ' );
		if ( 1 !== preg_match( '/\A[0-9]{1,' . self::MAX_DIGITS . '}\z/', $s ) ) {
			return null;
		}
		return (int) $s;
	}

	/** Clamp a stored or configured number into [min, HARD_MAX]. */
	public static function bound( $n, $min = 0 ) {
		$n = is_numeric( $n ) ? (int) $n : $min;
		return max( (int) $min, min( self::HARD_MAX, $n ) );
	}

	/**
	 * Admin "quantity needed" or "maximum per reservation": 1 to HARD_MAX.
	 *
	 * @param mixed $raw Raw request value.
	 * @return int|null Null when refused.
	 */
	public static function admin_amount( $raw ) {
		$n = self::parse( $raw );
		return ( null === $n || $n < 1 || $n > self::HARD_MAX ) ? null : $n;
	}

	/**
	 * The most one reservation may take right now.
	 *
	 * @param int $remaining Still needed (needed - reserved).
	 * @param int $per_max   Admin's per-reservation maximum.
	 * @return int 0 when nothing is left.
	 */
	public static function limit( $remaining, $per_max ) {
		$remaining = self::bound( $remaining, 0 );
		$per_max   = self::bound( $per_max, 1 );
		return min( $remaining, $per_max );
	}

	/**
	 * Validate a reservation quantity.
	 *
	 * @param mixed $raw       Raw request value.
	 * @param int   $remaining Still needed (needed - reserved), as last read.
	 * @param int   $per_max   Admin's per-reservation maximum.
	 * @return array{qty:int,error:string} qty is 0 whenever error is not OK.
	 */
	public static function check_reserve( $raw, $remaining, $per_max ) {
		$fail = function ( $code ) {
			return array(
				'qty'   => 0,
				'error' => $code,
			);
		};
		$n = self::parse( $raw );
		if ( null === $n ) {
			return $fail( self::INVALID );
		}
		if ( $n < 1 ) {
			return $fail( self::TOO_SMALL );
		}
		if ( $n > self::HARD_MAX || $n > self::bound( $per_max, 1 ) ) {
			return $fail( self::OVER_MAX );
		}
		$remaining = self::bound( $remaining, 0 );
		if ( $remaining < 1 ) {
			return $fail( self::NONE_LEFT );
		}
		if ( $n > $remaining ) {
			return $fail( self::OVER_REMAINING );
		}
		return array(
			'qty'   => $n,
			'error' => self::OK,
		);
	}
}
