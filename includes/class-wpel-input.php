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

	/** Fastest a person can fill in the form, and how long a rendered form stays valid (1 hour). */
	const MIN_FILL_SECONDS = 3;
	const MAX_FILL_SECONDS = 3600;

	/** Form kinds a time stamp can be bound to: '' (reserve an item) or 'attend' (Sign up to Attend). */
	const TOKEN_SCOPES = array( '', 'attend' );

	/** Exact shape of a stamp: 9 to 11 digit unix time, a dot, a full lowercase HMAC-SHA256. */
	const TOKEN_RE  = '/\A([0-9]{9,11})\.([0-9a-f]{64})\z/';
	const TOKEN_MAX = 76;

	/**
	 * Signed "form shown at" stamp: "<unix time>.<HMAC-SHA256>".
	 *
	 * The signature is hash_hmac( 'sha256', data, wp_salt( 'nonce' ) ), keyed with
	 * the site's secret NONCE_KEY and NONCE_SALT from wp-config.php, so a bot
	 * cannot forge an older time without the site's secrets. The full 256-bit
	 * value is kept (no truncation). The signed data names the purpose, the
	 * form kind, the time and the record id, so a stamp from an item's form is
	 * refused on a campaign's attend form with the same id, and the other way
	 * round. Returns '' (never verifies) for an unknown form kind or when no
	 * secret key is available: the check fails closed.
	 *
	 * @param int    $time  Unix time the form was shown.
	 * @param int    $id    Item id (reserve) or campaign id (attend).
	 * @param string $scope Form kind, one of TOKEN_SCOPES.
	 * @return string
	 */
	public static function time_token( $time, $id, $scope = '' ) {
		if ( ! is_string( $scope ) || ! in_array( $scope, self::TOKEN_SCOPES, true ) ) {
			return '';
		}
		$time = (int) $time;
		$id   = (int) $id;
		if ( $time <= 0 || $id <= 0 ) {
			return '';
		}
		$key = function_exists( 'wp_salt' ) ? (string) wp_salt( 'nonce' ) : '';
		if ( '' === $key ) {
			return ''; // No secret: refuse every stamp rather than accept a forgeable one.
		}
		$kind = '' === $scope ? 'reserve' : $scope;
		$data = 'wpel_ts|v2|' . $kind . '|' . $time . '|' . $id;
		return $time . '.' . hash_hmac( 'sha256', $data, $key );
	}

	/**
	 * Was this form shown by this site, for this record and form kind, at least
	 * MIN_FILL_SECONDS and at most MAX_FILL_SECONDS ago? The signature is
	 * compared with hash_equals (constant time) before the age is looked at.
	 *
	 * @param mixed  $raw   Submitted stamp (untrusted).
	 * @param int    $id    Record id the form is for.
	 * @param int    $now   Current unix time.
	 * @param string $scope Form kind, one of TOKEN_SCOPES.
	 * @return bool
	 */
	public static function time_token_ok( $raw, $id, $now, $scope = '' ) {
		if ( ! is_string( $scope ) || ! in_array( $scope, self::TOKEN_SCOPES, true ) ) {
			return false;
		}
		if ( ! is_string( $raw ) || strlen( $raw ) > self::TOKEN_MAX || 1 !== preg_match( self::TOKEN_RE, $raw, $m ) ) {
			return false;
		}
		$expected = self::time_token( (int) $m[1], $id, $scope );
		if ( '' === $expected || ! hash_equals( $expected, $raw ) ) {
			return false;
		}
		$age = (int) $now - (int) $m[1];
		return $age >= self::MIN_FILL_SECONDS && $age <= self::MAX_FILL_SECONDS;
	}

	/**
	 * Which bot check, if any, a submission fails. The name is for the log only;
	 * visitors always get the same generic message whichever check tripped.
	 *
	 * @param mixed  $honeypot Raw honeypot field (null when missing).
	 * @param mixed  $stamp    Raw time stamp field.
	 * @param int    $id       Record id the form is for.
	 * @param int    $now      Current unix time.
	 * @param string $scope    Form kind.
	 * @return string '' when both checks pass, else 'honeypot' or 'time'.
	 */
	public static function bot_check( $honeypot, $stamp, $id, $now, $scope = '' ) {
		if ( ! self::honeypot_ok( $honeypot ) ) {
			return 'honeypot';
		}
		if ( ! self::time_token_ok( $stamp, $id, $now, $scope ) ) {
			return 'time';
		}
		return '';
	}
}
