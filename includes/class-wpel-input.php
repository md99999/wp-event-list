<?php
/**
 * Validation of the public reservation form's personal fields.
 *
 * Each validator returns array( value, error ) where error is '' when the value
 * is accepted. Over-long input is refused, never silently cut, so what is
 * stored is exactly what the visitor typed (minus tags and control
 * characters). Raw values are cut to a small byte budget before any regular
 * expression runs, and arrays (name[]=x) are refused.
 *
 * Values are stored with prepared statements and escaped on every output, so
 * these rules are about data quality and abuse; they are not the XSS or SQL
 * defence on their own.
 *
 * @package WPEventList
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPEL_Input {

	const NAME_MAX  = 100;
	const EMAIL_MAX = 100;
	const PHONE_MAX = 30;

	/** Error codes. */
	const OK       = '';
	const REQUIRED = 'required';
	const TOO_LONG = 'too_long';
	const INVALID  = 'invalid';

	/**
	 * One line of plain text.
	 *
	 * @param mixed $raw Raw value (missing fields arrive as '').
	 * @param int   $max Maximum characters.
	 * @return array{0:string,1:string}
	 */
	public static function line( $raw, $max ) {
		if ( null === $raw ) {
			$raw = '';
		}
		if ( ! is_string( $raw ) ) {
			return array( '', self::INVALID );
		}
		if ( strlen( $raw ) > $max * 4 + 16 ) {
			return array( '', self::TOO_LONG ); // Bigger than any $max-character UTF-8 value could be.
		}
		$raw = wp_unslash( $raw );
		if ( '' !== $raw && '' === wp_check_invalid_utf8( $raw ) ) {
			return array( '', self::INVALID ); // Malformed UTF-8: refused, not guessed at.
		}
		if ( false !== strpbrk( $raw, '<>' ) ) {
			return array( '', self::INVALID ); // No markup in a name, email or phone number.
		}
		$value = WPEL_Util::strip_controls( sanitize_text_field( $raw ) );
		$value = trim( $value );
		if ( WPEL_Util::len( $value ) > $max ) {
			return array( '', self::TOO_LONG );
		}
		return array( $value, self::OK );
	}

	/** Person's name: required, at least one letter. */
	public static function name( $raw ) {
		list( $v, $err ) = self::line( $raw, self::NAME_MAX );
		if ( $err ) {
			return array( '', $err );
		}
		if ( '' === $v ) {
			return array( '', self::REQUIRED );
		}
		if ( 1 !== preg_match( '/\p{L}/u', $v ) ) {
			return array( '', self::INVALID );
		}
		return array( $v, self::OK );
	}

	/** Email address. */
	public static function email( $raw, $required ) {
		list( $v, $err ) = self::line( $raw, self::EMAIL_MAX );
		if ( $err ) {
			return array( '', $err );
		}
		if ( '' === $v ) {
			return array( '', $required ? self::REQUIRED : self::OK );
		}
		if ( ! is_email( $v ) || sanitize_email( $v ) !== $v ) {
			return array( '', self::INVALID );
		}
		return array( strtolower( $v ), self::OK );
	}

	/**
	 * Phone number: digits with the usual separators ( ) - . space, an optional
	 * leading +, and an optional extension ("x123" / "ext 123"). 7 to 15 digits
	 * before the extension (the E.164 maximum is 15).
	 */
	public static function phone( $raw, $required ) {
		list( $v, $err ) = self::line( $raw, self::PHONE_MAX );
		if ( $err ) {
			return array( '', $err );
		}
		if ( '' === $v ) {
			return array( '', $required ? self::REQUIRED : self::OK );
		}
		if ( 1 !== preg_match( '/\A(\+?[0-9 ().\-]+?)(?:\s*(?:x|ext\.?)\s*[0-9]{1,6})?\z/i', $v, $m ) ) {
			return array( '', self::INVALID );
		}
		$digits = strlen( preg_replace( '/[^0-9]/', '', $m[1] ) );
		if ( $digits < 7 || $digits > 15 ) {
			return array( '', self::INVALID );
		}
		return array( $v, self::OK );
	}

	/** The consent box must be ticked: exactly the value "1". */
	public static function consent( $raw ) {
		return is_string( $raw ) && '1' === $raw;
	}

	/** The honeypot field must be present and empty (people never see it). */
	public static function honeypot_ok( $raw ) {
		return is_string( $raw ) && '' === $raw;
	}

	/** Fastest a person can fill in the form, and how long a rendered form stays valid. */
	const MIN_FILL_SECONDS = 3;
	const MAX_FILL_SECONDS = 86400;

	/** Form kinds a time stamp can be bound to: '' (reserve an item) or 'attend' (Sign up to Attend). */
	const TOKEN_SCOPES = array( '', 'attend' );

	/**
	 * Signed "form shown at" stamp: "<unix time>.<keyed hash>". The hash uses the
	 * site's secret salt (wp_hash), so a bot cannot forge an older time. It is
	 * bound to the record id and the form kind, so a stamp from an item's form
	 * is refused on a campaign's attend form with the same id, and the other
	 * way round. Item stamps hash exactly as before 1.3.
	 */
	public static function time_token( $time, $id, $scope = '' ) {
		$time  = (int) $time;
		$scope = in_array( $scope, self::TOKEN_SCOPES, true ) ? $scope : 'invalid';
		$data  = '' === $scope ? 'wpel_ts|' . $time . '|' . (int) $id : 'wpel_ts_' . $scope . '|' . $time . '|' . (int) $id;
		return $time . '.' . substr( wp_hash( $data ), 0, 20 );
	}

	/**
	 * Was this form shown by this site, for this record and form kind, at least
	 * MIN_FILL_SECONDS and at most MAX_FILL_SECONDS ago?
	 */
	public static function time_token_ok( $raw, $id, $now, $scope = '' ) {
		if ( ! in_array( $scope, self::TOKEN_SCOPES, true ) ) {
			return false;
		}
		if ( ! is_string( $raw ) || strlen( $raw ) > 40 || 1 !== preg_match( '/\A([0-9]{9,11})\.[0-9a-f]{20}\z/', $raw, $m ) ) {
			return false;
		}
		if ( ! hash_equals( self::time_token( (int) $m[1], $id, $scope ), $raw ) ) {
			return false;
		}
		$age = (int) $now - (int) $m[1];
		return $age >= self::MIN_FILL_SECONDS && $age <= self::MAX_FILL_SECONDS;
	}
}
