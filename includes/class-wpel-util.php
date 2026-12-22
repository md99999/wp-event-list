<?php
/**
 * Low-level request and output helpers.
 *
 * Every value that comes from a request goes through one of these helpers (or
 * WPEL_Input / WPEL_Qty for the public form): unslash -> sanitize -> strip
 * control characters -> enforce a hard length limit.
 *
 * @package WPEventList
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPEL_Util {

	/** Remove control characters (keeping tab/newline for textareas) and invalid UTF-8. */
	public static function strip_controls( $value, $allow_newlines = false ) {
		$value = wp_check_invalid_utf8( (string) $value, true );
		$re    = $allow_newlines ? '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u' : '/[\x00-\x1F\x7F]/u';
		$clean = preg_replace( $re, '', $value );
		return null === $clean ? '' : $clean;
	}

	/** Character length (multibyte safe). */
	public static function len( $value ) {
		return function_exists( 'mb_strlen' ) ? mb_strlen( (string) $value, 'UTF-8' ) : strlen( (string) $value );
	}

	/** Hard length cap (multibyte safe). */
	public static function cap( $value, $max ) {
		$value = (string) $value;
		if ( function_exists( 'mb_substr' ) ) {
			return mb_substr( $value, 0, (int) $max, 'UTF-8' );
		}
		return substr( $value, 0, (int) $max );
	}

	/**
	 * Single-line text for admin forms: sanitized and capped. Oversized raw
	 * input is cut to a fixed byte budget before any regular expression runs.
	 */
	public static function text( $value, $max = 255 ) {
		if ( ! is_string( $value ) ) {
			return '';
		}
		$value = substr( $value, 0, (int) $max * 8 );
		$value = sanitize_text_field( wp_unslash( $value ) );
		return trim( self::cap( self::strip_controls( $value ), $max ) );
	}

	/** Multi-line plain text for admin forms. */
	public static function textarea( $value, $max = 2000 ) {
		if ( ! is_string( $value ) ) {
			return '';
		}
		$value = substr( $value, 0, (int) $max * 8 );
		$value = sanitize_textarea_field( wp_unslash( $value ) );
		return trim( self::cap( self::strip_controls( $value, true ), $max ) );
	}

	/**
	 * Strict non-negative ID: digits only, at most 19 of them, no sign, space,
	 * decimal point or exponent. Anything else is 0 (never a valid row id).
	 */
	public static function id( $value ) {
		if ( is_int( $value ) ) {
			return $value > 0 ? $value : 0;
		}
		if ( ! is_string( $value ) || ! preg_match( '/\A[0-9]{1,18}\z/', $value ) ) {
			return 0;
		}
		return (int) $value;
	}

	/** Strict whole number in [min, max] or $default. Same rules as id(). */
	public static function int_in( $value, $min, $max, $default ) {
		if ( is_int( $value ) ) {
			$n = $value;
		} elseif ( is_string( $value ) && preg_match( '/\A[0-9]{1,9}\z/', trim( $value ) ) ) {
			$n = (int) trim( $value );
		} else {
			return $default;
		}
		return ( $n < $min || $n > $max ) ? $default : $n;
	}

	/** Whitelisted enum value. */
	public static function enum( $value, array $allowed, $default = '' ) {
		if ( ! is_string( $value ) ) {
			return $default;
		}
		$value = sanitize_key( wp_unslash( $value ) );
		return in_array( $value, $allowed, true ) ? $value : $default;
	}

	/**
	 * Local date-time from an <input type="datetime-local"> ("Y-m-d\TH:i", seconds
	 * optional) to MySQL format, or null. Strict: the parsed value must print back
	 * exactly as received, so 2026-02-30 or 25:00 are refused.
	 */
	public static function datetime( $value ) {
		if ( ! is_string( $value ) ) {
			return null;
		}
		$value = trim( wp_unslash( $value ), ' ' ); // A trailing CR, LF or NUL is refused by the pattern.
		if ( strlen( $value ) > 19 || ! preg_match( '/\A\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}(:\d{2})?\z/', $value ) ) {
			return null;
		}
		$value  = str_replace( ' ', 'T', $value );
		$format = 19 === strlen( $value ) ? '!Y-m-d\TH:i:s' : '!Y-m-d\TH:i';
		$d      = DateTime::createFromFormat( $format, $value );
		if ( ! $d || $d->format( substr( $format, 1 ) ) !== $value ) {
			return null;
		}
		$year = (int) $d->format( 'Y' );
		if ( $year < 2000 || $year > 2999 ) {
			return null;
		}
		return $d->format( 'Y-m-d H:i:s' );
	}

	/** MySQL date-time to the value an <input type="datetime-local"> expects. */
	public static function to_input_datetime( $mysql ) {
		if ( empty( $mysql ) || '0000-00-00' === substr( (string) $mysql, 0, 10 ) ) {
			return '';
		}
		$d = DateTime::createFromFormat( 'Y-m-d H:i:s', (string) $mysql );
		return $d ? $d->format( 'Y-m-d\TH:i' ) : '';
	}

	/** Optional thumbnail image URL. See https_url() for the rules. */
	public static function image_url( $value ) {
		return self::https_url( $value );
	}

	/** Optional "Event Details" link to a page or PDF. See https_url() for the rules. */
	public static function info_url( $value ) {
		return self::https_url( $value );
	}

	/**
	 * Optional https URL: https only, with a host, no credentials, no
	 * whitespace, quotes, angle brackets, backslashes, backticks or control
	 * characters, at most 2048 characters, and unchanged by esc_url_raw().
	 * Refused rather than repaired. Returns '' for blank, null when refused.
	 */
	public static function https_url( $value ) {
		if ( ! is_string( $value ) ) {
			return null;
		}
		// Only spaces and tabs are trimmed; a NUL, CR or LF anywhere is refused below.
		$value = trim( wp_unslash( $value ), " \t" );
		if ( '' === $value ) {
			return '';
		}
		if ( strlen( $value ) > 2048 || preg_match( '/[\s"\'<>\\\\`\x00-\x1F\x7F]/', $value ) ) {
			return null;
		}
		$parts = wp_parse_url( $value );
		if ( ! is_array( $parts ) || empty( $parts['scheme'] ) || 'https' !== strtolower( $parts['scheme'] ) || empty( $parts['host'] ) || isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
			return null;
		}
		$clean = esc_url_raw( $value, array( 'https' ) );
		return ( '' === $clean || $clean !== $value ) ? null : $clean;
	}

	/** Characters that make a spreadsheet treat a cell as a formula (OWASP CSV injection list). */
	const CSV_TRIGGERS = array( '=', '+', '-', '@', "\t", "\r", "\n" );

	/** Neutralise spreadsheet formula injection for CSV export. */
	public static function csv_safe( $value ) {
		$value = (string) $value;
		if ( '' === $value ) {
			return $value;
		}
		$trimmed = ltrim( $value, ' ' );
		if ( in_array( $value[0], self::CSV_TRIGGERS, true ) || ( '' !== $trimmed && in_array( $trimmed[0], self::CSV_TRIGGERS, true ) ) ) {
			return "'" . $value;
		}
		return $value;
	}

	/**
	 * Write one CSV row, every cell formula-neutralised.
	 *
	 * The empty escape argument matters. With PHP's default (a backslash), a
	 * quote after a backslash is not doubled, so a visitor's name such as
	 * Pat\",=1+1 would close its cell early in a spreadsheet and put a live
	 * formula in the next one.
	 *
	 * @param resource $out   Open stream.
	 * @param array    $cells Values.
	 */
	public static function csv_row( $out, array $cells ) {
		fputcsv( $out, array_map( array( __CLASS__, 'csv_safe' ), array_map( 'strval', $cells ) ), ',', '"', '' );
	}

	/**
	 * Fixed-window rate limit. Counts hits per client in a transient keyed by a
	 * keyed hash of the bucket and REMOTE_ADDR (or user id), so raw IP addresses
	 * are never stored. Forwarded headers are ignored: the client controls them.
	 *
	 * @return bool True when this hit is over the limit (refuse it).
	 */
	/**
	 * Who is making this request, for per-visitor keys: "u<user id>" when
	 * logged in, otherwise "ip<validated IP address>". Callers only ever store
	 * a keyed hash of it (wp_hash), never the value itself.
	 */
	public static function visitor_id() {
		if ( is_user_logged_in() ) {
			return 'u' . (int) get_current_user_id();
		}
		$ip = '';
		if ( isset( $_SERVER['REMOTE_ADDR'] ) && is_string( $_SERVER['REMOTE_ADDR'] ) ) {
			$ip = filter_var( wp_unslash( $_SERVER['REMOTE_ADDR'] ), FILTER_VALIDATE_IP ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- validated as an IP.
		}
		return 'ip' . ( $ip ? $ip : '' );
	}

	public static function rate_limited( $bucket, $limit, $window = 3600 ) {
		$limit  = (int) $limit;
		$window = max( 1, (int) $window );
		if ( $limit <= 0 ) {
			return false;
		}
		$key   = 'wpel_rl_' . substr( wp_hash( sanitize_key( $bucket ) . '|' . self::visitor_id() ), 0, 32 );
		$now   = time();
		$state = get_transient( $key );
		if ( ! is_array( $state ) || ! isset( $state[0], $state[1] ) || (int) $state[0] + $window <= $now ) {
			$state = array( $now, 0 );
		}
		if ( (int) $state[1] >= $limit ) {
			return true;
		}
		$state = array( (int) $state[0], (int) $state[1] + 1 );
		set_transient( $key, $state, max( 1, (int) $state[0] + $window - $now ) );
		return false;
	}

	/** Read a POST field (callers verify the nonce first). */
	public static function post( $key, $default = '' ) {
		return isset( $_POST[ $key ] ) ? $_POST[ $key ] : $default; // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- raw; every caller validates, and the sanitizers (WPEL_Util::text/textarea, WPEL_Input::line) unslash once.
	}

	/** Read a GET field. */
	public static function get( $key, $default = '' ) {
		return isset( $_GET[ $key ] ) ? $_GET[ $key ] : $default; // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- raw; every caller validates, and the sanitizers (WPEL_Util::text/textarea, WPEL_Input::line) unslash once.
	}

	/** Is this a POST request? */
	public static function is_post() {
		return isset( $_SERVER['REQUEST_METHOD'] ) && 'POST' === $_SERVER['REQUEST_METHOD']; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
	}

	/** Current time in MySQL format (site timezone). */
	public static function now() {
		return current_time( 'mysql' );
	}

	/** Date and time for display, in the site's formats. */
	public static function fmt_datetime( $mysql ) {
		if ( empty( $mysql ) || '0000-00-00' === substr( (string) $mysql, 0, 10 ) ) {
			return '';
		}
		$ts = strtotime( (string) $mysql );
		return $ts ? date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $ts ) : '';
	}

	/** Random code from an alphabet without look-alike characters (0/O, 1/I/L). */
	public static function random_code( $length = 10 ) {
		$alphabet = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';
		$out      = '';
		$max      = strlen( $alphabet ) - 1;
		for ( $i = 0; $i < $length; $i++ ) {
			$out .= $alphabet[ random_int( 0, $max ) ];
		}
		return $out;
	}

	/** Per-user flash notice (stored server-side, never read from the URL). */
	public static function notice( $message, $type = 'success' ) {
		$key    = 'wpel_notice_' . get_current_user_id();
		$list   = get_transient( $key );
		$list   = is_array( $list ) ? $list : array();
		$list[] = array(
			'type' => in_array( $type, array( 'success', 'error', 'warning', 'info' ), true ) ? $type : 'info',
			'msg'  => (string) $message,
		);
		set_transient( $key, array_slice( $list, -10 ), 5 * MINUTE_IN_SECONDS );
	}

	/** Pull and clear this user's notices. */
	public static function take_notices() {
		$key  = 'wpel_notice_' . get_current_user_id();
		$list = get_transient( $key );
		if ( ! is_array( $list ) ) {
			return array();
		}
		delete_transient( $key );
		return $list;
	}
}
