<?php
/**
 * Minimal stand-ins for the WordPress functions the tested classes call, so the
 * tests run with plain PHP: no WordPress install, no database.
 *
 * The sanitizers follow WordPress core's own code paths closely, so results
 * match a live site. $wpdb is an in-memory fake that understands exactly the
 * statements the plugin sends for reserving and cancelling, including the
 * conditional UPDATE and transactions, so the quantity rules are exercised
 * end to end.
 *
 * Development only: tools/ is never packed into a release zip.
 *
 * @package WPEventList
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

error_reporting( E_ALL );
set_error_handler(
	function ( $no, $str, $file, $line ) {
		throw new ErrorException( $str, 0, $no, $file, $line );
	}
);

define( 'ABSPATH', __DIR__ . '/' );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'WPEL_DIR', dirname( __DIR__, 2 ) . '/' );
define( 'WPEL_URL', 'https://example.test/wp-content/plugins/wp-event-list/' );
define( 'WPEL_VERSION', 'test' );

$GLOBALS['wpel_t'] = array(
	'transients' => array(),
	'user'       => 0,
	'caps'       => array(),
	'options'    => array(),
	'now'        => '2026-12-03 10:00:00',
	'filters'    => array(),
);

/* ------------------------------------------------------------- i18n etc. */
function __( $s ) {
	return $s;
}
function esc_html__( $s ) {
	return esc_html( $s );
}
function _n( $a, $b, $n ) {
	return 1 === $n ? $a : $b;
}
function number_format_i18n( $n ) {
	return number_format( (float) $n );
}
function esc_html( $s ) {
	return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' );
}
function esc_attr( $s ) {
	return htmlspecialchars( (string) $s, ENT_QUOTES, 'UTF-8' );
}
function wp_die( $msg = '' ) {
	throw new RuntimeException( 'wp_die: ' . $msg );
}

/* ------------------------------------------------------------ Sanitizers. */
function wp_unslash( $v ) {
	return is_string( $v ) ? stripslashes( $v ) : $v;
}
function wp_check_invalid_utf8( $string, $strip = false ) {
	$string = (string) $string;
	if ( '' === $string ) {
		return '';
	}
	if ( 1 === @preg_match( '/^./us', $string ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors
		return $string;
	}
	if ( $strip ) {
		$prev = mb_substitute_character();
		mb_substitute_character( 'none' );
		$out = mb_convert_encoding( $string, 'UTF-8', 'UTF-8' );
		mb_substitute_character( $prev );
		return $out;
	}
	return '';
}
function wp_pre_kses_less_than( $content ) {
	return preg_replace_callback(
		'%<[^>]*?((?=<)|>|$)%',
		function ( $m ) {
			return false === strpos( $m[0], '>' ) ? esc_html( $m[0] ) : $m[0];
		},
		$content
	);
}
function wp_strip_all_tags( $text, $remove_breaks = false ) {
	$text = preg_replace( '@<(script|style)[^>]*?>.*?</\\1>@si', '', (string) $text );
	$text = strip_tags( $text );
	if ( $remove_breaks ) {
		$text = preg_replace( '/[\r\n\t ]+/', ' ', $text );
	}
	return trim( $text );
}
function sanitize_text_field( $str ) {
	$filtered = wp_check_invalid_utf8( $str );
	if ( false !== strpos( $filtered, '<' ) ) {
		$filtered = wp_pre_kses_less_than( $filtered );
		$filtered = wp_strip_all_tags( $filtered, false );
		$filtered = str_replace( "<\n", "&lt;\n", $filtered );
	}
	$filtered = preg_replace( '/[\r\n\t ]+/', ' ', $filtered );
	$filtered = trim( $filtered );
	$found    = false;
	while ( preg_match( '/%[a-f0-9]{2}/i', $filtered, $match ) ) {
		$filtered = str_replace( $match[0], '', $filtered );
		$found    = true;
	}
	if ( $found ) {
		$filtered = trim( preg_replace( '/ +/', ' ', $filtered ) );
	}
	return $filtered;
}
function sanitize_textarea_field( $s ) {
	return sanitize_text_field( $s );
}
function sanitize_key( $key ) {
	return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $key ) );
}
function is_email( $email ) {
	return false !== filter_var( $email, FILTER_VALIDATE_EMAIL ) ? $email : false;
}
function sanitize_email( $email ) {
	return preg_replace( '/[^a-z0-9+_.@-]/i', '', (string) $email );
}
function wp_parse_url( $url, $component = -1 ) {
	return parse_url( $url, $component ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url
}
function esc_url_raw( $url, $protocols = null ) {
	$p = parse_url( $url, PHP_URL_SCHEME ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url
	return ( $protocols && ! in_array( strtolower( (string) $p ), $protocols, true ) ) ? '' : $url;
}
/** Stand-in for wp_salt(): a distinct secret per scheme, overridable to test a missing key. */
function wp_salt( $scheme = 'auth' ) {
	if ( isset( $GLOBALS['wpel_t']['salt_override'] ) ) {
		return $GLOBALS['wpel_t']['salt_override'];
	}
	return 'test-salt-' . $scheme;
}
function wp_hash( $data ) {
	return hash_hmac( 'md5', (string) $data, 'test-salt' );
}

/* ---------------------------------------------------- Users and options. */
function is_user_logged_in() {
	return $GLOBALS['wpel_t']['user'] > 0;
}
function get_current_user_id() {
	return (int) $GLOBALS['wpel_t']['user'];
}
function current_user_can( $cap ) {
	return in_array( $cap, $GLOBALS['wpel_t']['caps'], true );
}
function get_option( $key, $default = false ) {
	return isset( $GLOBALS['wpel_t']['options'][ $key ] ) ? $GLOBALS['wpel_t']['options'][ $key ] : $default;
}
function update_option( $key, $value ) {
	$GLOBALS['wpel_t']['options'][ $key ] = $value;
	return true;
}
function date_i18n( $format, $ts ) {
	return gmdate( '' !== trim( (string) $format ) ? $format : 'Y-m-d H:i', $ts );
}
function current_time( $type ) {
	return $GLOBALS['wpel_t']['now'];
}
function get_transient( $key ) {
	return isset( $GLOBALS['wpel_t']['transients'][ $key ] ) ? $GLOBALS['wpel_t']['transients'][ $key ] : false;
}
function set_transient( $key, $value, $ttl = 0 ) {
	$GLOBALS['wpel_t']['transients'][ $key ] = $value;
	return true;
}
function delete_transient( $key ) {
	unset( $GLOBALS['wpel_t']['transients'][ $key ] );
	return true;
}
function apply_filters( $hook, $value, ...$args ) {
	if ( isset( $GLOBALS['wpel_t']['filters'][ $hook ] ) ) {
		return call_user_func( $GLOBALS['wpel_t']['filters'][ $hook ], $value, ...$args );
	}
	return $value;
}
function add_action() {}
function add_filter() {}
function add_shortcode() {}
function error_log_stub() {}

/** Minimal WP_Error. */
class WP_Error {
	private $errors = array();
	public function __construct( $code = '', $message = '' ) {
		if ( $code ) {
			$this->errors[ $code ][] = $message;
		}
	}
	public function add( $code, $message ) {
		$this->errors[ $code ][] = $message;
	}
	public function has_errors() {
		return ! empty( $this->errors );
	}
	public function get_error_messages() {
		$out = array();
		foreach ( $this->errors as $list ) {
			$out = array_merge( $out, $list );
		}
		return $out;
	}
	public function get_error_codes() {
		return array_keys( $this->errors );
	}
	public function get_error_code() {
		$k = array_keys( $this->errors );
		return $k ? $k[0] : '';
	}
}
function is_wp_error( $v ) {
	return $v instanceof WP_Error;
}

/* ---------------------------------------------------------- In-memory DB. */

/**
 * Fake $wpdb. Holds events (campaigns), items and reservations as arrays and
 * runs the plugin's statements by matching their SQL templates, applying the
 * same WHERE conditions MySQL would. A template it does not recognise throws,
 * so a changed query cannot pass silently.
 */
class WPEL_Test_WPDB {
	public $prefix    = 'wp_';
	public $insert_id = 0;
	public $last_error = '';
	public $t          = array(
		'events'       => array(),
		'items'        => array(),
		'reservations' => array(),
		'attendees'    => array(),
		'audit'        => array(),
	);
	public $fail_insert = array(); // Table names whose next insert fails.
	public $log         = array(); // Every statement run, for assertions.
	public $locks       = array(); // Campaign ids locked FOR UPDATE (1.6.0).
	public $fail_lock   = false;   // Next FOR UPDATE fails like a lost connection or lock wait timeout (1.6.0).
	public $fail_attend_insert = false; // Next attendee INSERT ... SELECT fails (1.6.0).
	public $dup_scans   = array(); // Tables scanned for duplicates (1.6.0).
	public $fail_write  = array(); // Tables whose update() and delete() fail (1.8.0).
	public function in_transaction() {
		return null !== $this->snapshot;
	}
	private $snapshot   = null;

	private function name( $table ) {
		return substr( $table, strlen( 'wp_wpel_' ) );
	}
	public function esc_like( $text ) {
		return addcslashes( $text, '_%\\' );
	}
	public function prepare( $query, ...$args ) {
		if ( 1 === count( $args ) && is_array( $args[0] ) ) {
			$args = $args[0];
		}
		return array( $query, $args );
	}
	public function query( $q ) {
		if ( is_string( $q ) ) {
			$this->log[] = $q;
			if ( 'START TRANSACTION' === $q ) {
				$this->snapshot = unserialize( serialize( $this->t ) ); // Deep copy: rows are objects.
				return 0;
			}
			if ( 'COMMIT' === $q ) {
				$this->snapshot = null;
				return 0;
			}
			if ( 'ROLLBACK' === $q ) {
				if ( null !== $this->snapshot ) {
					$this->t = $this->snapshot;
				}
				$this->snapshot = null;
				return 0;
			}
			throw new LogicException( 'Unprepared query: ' . $q );
		}
		list( $sql, $a ) = $q;
		$this->log[]     = $sql;
		$sql             = preg_replace( '/\s+/', ' ', $sql );

		// Reserve: the conditional increment.
		if ( false !== strpos( $sql, 'SET i.qty_reserved = i.qty_reserved + %d' ) ) {
			list( $qty, $now, $id, $now_open, $now_close, $qty2 ) = $a;
			$i = isset( $this->t['items'][ $id ] ) ? $this->t['items'][ $id ] : null;
			$e = $i && isset( $this->t['events'][ $i->event_id ] ) ? $this->t['events'][ $i->event_id ] : null;
			// MySQL: a comparison with NULL is never true, hence the explicit IS NULL arms.
			if ( ! $i || ! $e || 'open' !== $e->status
				|| ( null !== $e->signup_open && ! ( $e->signup_open <= $now_open ) )
				|| ! ( ( null !== $e->signup_close ? $e->signup_close : $e->event_start ) > $now_close ) ) { // COALESCE( signup_close, event_start ) > now
				return 0;
			}
			// MySQL evaluates qty_reserved + %d <= qty_needed on unsigned ints.
			if ( $i->qty_reserved + $qty2 > $i->qty_needed ) {
				return 0;
			}
			$i->qty_reserved += $qty;
			$i->updated_at    = $now;
			return 1;
		}
		// Sign up to Attend: INSERT ... SELECT, conditional on the campaign row.
		if ( 0 === strpos( $sql, 'INSERT INTO wp_wpel_attendees' ) ) {
			if ( $this->fail_attend_insert ) {
				$this->fail_attend_insert = false;
				return false;
			}
			list( $party, $name, $email, $phone, $user, $code, $consent, $created, $eid, $party2, $now_open, $now_close ) = $a;
			$e = isset( $this->t['events'][ $eid ] ) ? $this->t['events'][ $eid ] : null;
			if ( ! $e || 'open' !== $e->status || 1 !== (int) $e->rsvp_enabled || ! ( $party2 <= (int) $e->rsvp_max )
				|| ( null !== $e->signup_open && ! ( $e->signup_open <= $now_open ) )
				|| ! ( ( null !== $e->signup_close ? $e->signup_close : $e->event_start ) > $now_close ) ) {
				return 0;
			}
			foreach ( $this->t['attendees'] as $r ) {
				if ( $r->confirmation === $code ) {
					return false; // UNIQUE KEY confirmation.
				}
			}
			$id                            = count( $this->t['attendees'] ) + 1;
			$this->t['attendees'][ $id ]   = (object) array(
				'id'           => $id,
				'event_id'     => (int) $eid,
				'party_size'   => (int) $party,
				'name'         => $name,
				'email'        => $email,
				'phone'        => $phone,
				'user_id'      => $user,
				'confirmation' => $code,
				'status'       => 'active',
				'consent_at'   => $consent,
				'created_at'   => $created,
			);
			$this->insert_id = $id;
			return 1;
		}
		// Cancel an attendance sign-up.
		if ( 0 === strpos( $sql, "UPDATE wp_wpel_attendees SET status = 'cancelled'" ) ) {
			list( $now, $by, $id ) = $a;
			$r = isset( $this->t['attendees'][ $id ] ) ? $this->t['attendees'][ $id ] : null;
			if ( ! $r || 'active' !== $r->status ) {
				return 0;
			}
			$r->status       = 'cancelled';
			$r->cancelled_at = $now;
			$r->cancelled_by = $by;
			return 1;
		}
		// Cancel: reservation status.
		if ( false !== strpos( $sql, "SET status = 'cancelled'" ) ) {
			list( $now, $by, $id ) = $a;
			$r = isset( $this->t['reservations'][ $id ] ) ? $this->t['reservations'][ $id ] : null;
			if ( ! $r || 'active' !== $r->status ) {
				return 0;
			}
			$r->status       = 'cancelled';
			$r->cancelled_at = $now;
			$r->cancelled_by = $by;
			return 1;
		}
		// Cancel: give the quantity back.
		if ( false !== strpos( $sql, 'SET qty_reserved = qty_reserved - %d' ) ) {
			list( $qty, $id, $qty2 ) = $a;
			$i = isset( $this->t['items'][ $id ] ) ? $this->t['items'][ $id ] : null;
			if ( ! $i || $i->qty_reserved < $qty2 ) {
				return 0;
			}
			$i->qty_reserved -= $qty;
			return 1;
		}
		// Admin item save: conditional on the live reserved count.
		if ( false !== strpos( $sql, 'qty_needed = %d, sort_order = %d' ) ) {
			list( $name, $desc, $img, $needed, $sort, $now, $id, $needed2 ) = $a;
			$i = isset( $this->t['items'][ $id ] ) ? $this->t['items'][ $id ] : null;
			if ( ! $i || $i->qty_reserved > $needed2 ) {
				return 0;
			}
			$i->name        = $name;
			$i->description = $desc;
			$i->image_url   = $img;
			$i->qty_needed  = $needed;
			$i->sort_order  = $sort;
			return 1;
		}
		throw new LogicException( 'Unknown statement: ' . $sql );
	}
	public function get_row( $q ) {
		list( $sql, $a ) = $q;
		$sql             = preg_replace( '/\s+/', ' ', $sql );
		if ( preg_match( '/^SELECT \* FROM wp_wpel_items WHERE id = %d$/', $sql ) ) {
			return isset( $this->t['items'][ $a[0] ] ) ? clone $this->t['items'][ $a[0] ] : null;
		}
		if ( preg_match( '/^SELECT \* FROM wp_wpel_events WHERE id = %d$/', $sql ) ) {
			return isset( $this->t['events'][ $a[0] ] ) ? clone $this->t['events'][ $a[0] ] : null;
		}
		if ( 0 === strpos( $sql, 'SELECT id, item_id, event_id, qty, status FROM wp_wpel_reservations WHERE id = %d FOR UPDATE' ) ) {
			return isset( $this->t['reservations'][ $a[0] ] ) ? clone $this->t['reservations'][ $a[0] ] : null;
		}
		if ( 'SELECT id, event_id, party_size, status FROM wp_wpel_attendees WHERE id = %d' === $sql ) {
			return isset( $this->t['attendees'][ $a[0] ] ) ? clone $this->t['attendees'][ $a[0] ] : null;
		}
		if ( 0 === strpos( $sql, 'SELECT a.id, a.event_id, a.party_size, a.confirmation, e.title AS event_title, e.event_start, e.location FROM wp_wpel_attendees a LEFT JOIN wp_wpel_events e ON e.id = a.event_id WHERE a.id = %d' ) ) {
			$r = isset( $this->t['attendees'][ $a[0] ] ) ? clone $this->t['attendees'][ $a[0] ] : null;
			if ( $r ) {
				unset( $r->name, $r->email, $r->phone, $r->user_id ); // Not in the column list.
				$e              = $this->t['events'][ $r->event_id ];
				$r->event_title = $e->title;
				$r->event_start = $e->event_start;
				$r->location    = $e->location;
			}
			return $r;
		}
		if ( 0 === strpos( $sql, 'SELECT r.id, r.item_id, r.event_id, r.qty, r.confirmation, i.name AS item_name, e.title AS event_title, e.event_start, e.location FROM wp_wpel_reservations r' ) ) {
			$r = isset( $this->t['reservations'][ $a[0] ] ) ? clone $this->t['reservations'][ $a[0] ] : null;
			if ( $r ) {
				unset( $r->name, $r->email, $r->phone, $r->user_id ); // Not in the column list.
				$e              = $this->t['events'][ $r->event_id ];
				$r->item_name   = $this->t['items'][ $r->item_id ]->name;
				$r->event_title = $e->title;
				$r->event_start = $e->event_start;
				$r->location    = $e->location;
			}
			return $r;
		}
		throw new LogicException( 'Unknown get_row: ' . $sql );
	}
	public function insert( $table, array $data, $formats = null ) {
		$name = $this->name( $table );
		if ( in_array( $name, $this->fail_insert, true ) ) {
			$this->fail_insert = array_diff( $this->fail_insert, array( $name ) );
			return false;
		}
		if ( 'reservations' === $name ) {
			foreach ( $this->t['reservations'] as $r ) {
				if ( $r->confirmation === $data['confirmation'] ) {
					return false; // UNIQUE KEY confirmation.
				}
			}
		}
		$id                       = $this->t[ $name ] ? max( array_keys( $this->t[ $name ] ) ) + 1 : 1;
		$row                      = (object) array_merge( array( 'id' => $id ), $data );
		$this->t[ $name ][ $id ]  = $row;
		$this->insert_id          = $id;
		return 1;
	}

	public function update( $table, array $data, array $where, $formats = null, $where_formats = null ) {
		$name = $this->name( $table );
		if ( ! isset( $where['id'] ) || array_diff( array_keys( $where ), array( 'id', 'event_id' ) ) ) {
			throw new LogicException( 'Unknown update: ' . $table );
		}
		if ( in_array( $name, $this->fail_write, true ) ) {
			return false;
		}
		$id = (int) $where['id'];
		if ( ! isset( $this->t[ $name ][ $id ] ) ) {
			return 0;
		}
		if ( isset( $where['event_id'] ) && (int) $this->t[ $name ][ $id ]->event_id !== (int) $where['event_id'] ) {
			return 0; // WHERE id = .. AND event_id = .. matches nothing.
		}
		foreach ( $data as $k => $v ) {
			$this->t[ $name ][ $id ]->$k = $v;
		}
		return 1;
	}
	public function get_results( $q ) {
		list( $sql, $a ) = $q;
		$this->log[]     = $sql;
		$sql             = preg_replace( '/\s+/', ' ', $sql );
		if ( preg_match( '/^SELECT \* FROM wp_wpel_items WHERE event_id = %d ORDER BY sort_order ASC, id ASC LIMIT 1000$/', $sql ) ) {
			$rows = array_values(
				array_filter(
					$this->t['items'],
					function ( $i ) use ( $a ) {
						return (int) $i->event_id === (int) $a[0];
					}
				)
			);
			usort(
				$rows,
				function ( $x, $y ) {
					return array( (int) $x->sort_order, (int) $x->id ) <=> array( (int) $y->sort_order, (int) $y->id );
				}
			);
			return array_map(
				function ( $r ) {
					return clone $r;
				},
				$rows
			);
		}
		// 1.6.0 duplicate checks: active rows for one campaign (attendees) or item (reservations).
		if ( preg_match( "/^SELECT name, email, phone FROM wp_wpel_(attendees|reservations) WHERE (event_id|item_id) = %d AND status = 'active' LIMIT %d$/", $sql, $m ) ) {
			$this->dup_scans[] = $m[1];
			$out = array();
			foreach ( $this->t[ $m[1] ] as $r ) {
				if ( (int) $r->{$m[2]} === (int) $a[0] && 'active' === $r->status ) {
					$out[] = (object) array( 'name' => $r->name, 'email' => $r->email, 'phone' => $r->phone );
				}
			}
			return array_slice( $out, 0, (int) $a[1] );
		}
		// The two reports, unfiltered (access and filter rules are covered elsewhere).
		if ( preg_match( '/^SELECT (r|a)\.\*, .* FROM wp_wpel_(reservations|attendees) \1 .* WHERE 1=1 ORDER BY/', $sql, $m ) ) {
			$out = array();
			foreach ( $this->t[ $m[2] ] as $r ) {
				$r              = clone $r;
				$e              = $this->t['events'][ $r->event_id ];
				$r->event_title = $e->title;
				$r->event_start = $e->event_start;
				$r->location    = $e->location;
				if ( 'r' === $m[1] ) {
					$r->item_name = $this->t['items'][ $r->item_id ]->name;
				}
				$out[] = $r;
			}
			// Attendees by name (1.10.0): case-insensitive, like the table's collation, then id.
			if ( preg_match( '/ ORDER BY a\.name (ASC|DESC), a\.id \1 LIMIT %d$/', $sql, $o ) ) {
				usort(
					$out,
					function ( $x, $y ) use ( $o ) {
						$c = strcasecmp( $x->name, $y->name );
						$c = 0 !== $c ? $c : (int) $x->id <=> (int) $y->id;
						return 'ASC' === $o[1] ? $c : -$c;
					}
				);
			}
			return $out;
		}
		throw new LogicException( 'Unknown get_results: ' . $sql );
	}
	public function get_var( $q ) {
		list( $sql, $a ) = $q;
		$this->log[]     = $sql;
		$sql             = preg_replace( '/\s+/', ' ', $sql );
		if ( preg_match( '/^SELECT COUNT\(\*\) FROM wp_wpel_(reservations|attendees) WHERE (event_id|item_id) = %d$/', $sql, $m ) ) {
			$n = 0;
			foreach ( $this->t[ $m[1] ] as $r ) {
				$n += (int) $r->{$m[2]} === (int) $a[0] ? 1 : 0;
			}
			return (string) $n;
		}
		if ( "SELECT COALESCE( SUM( party_size ), 0 ) FROM wp_wpel_attendees WHERE event_id = %d AND status = 'active'" === $sql ) {
			$n = 0;
			foreach ( $this->t['attendees'] as $r ) {
				$n += ( (int) $r->event_id === (int) $a[0] && 'active' === $r->status ) ? (int) $r->party_size : 0;
			}
			return (string) $n;
		}
		// 1.6.0: campaign row lock taken before a duplicate check. Must run inside a transaction.
		if ( 'SELECT id FROM wp_wpel_events WHERE id = %d FOR UPDATE' === $sql ) {
			if ( null === $this->snapshot ) {
				throw new LogicException( 'FOR UPDATE outside a transaction' );
			}
			if ( $this->fail_lock ) {
				$this->fail_lock = false;
				return null; // $wpdb->get_var() gives null on a database error.
			}
			$this->locks[] = (int) $a[0];
			return isset( $this->t['events'][ $a[0] ] ) ? (string) $a[0] : null;
		}
		throw new LogicException( 'Unknown get_var: ' . $sql );
	}
	/** Privacy tools: ids of the rows holding one email address. */
	public function get_col( $q ) {
		list( $sql, $a ) = $q;
		if ( ! preg_match( '/^SELECT id FROM wp_wpel_(reservations|attendees) WHERE email = %s LIMIT %d$/', $sql, $m ) ) {
			throw new LogicException( 'Unknown get_col: ' . $sql );
		}
		$ids = array();
		foreach ( $this->t[ $m[1] ] as $id => $r ) {
			if ( $r->email === $a[0] ) {
				$ids[] = (string) $id;
			}
		}
		return array_slice( $ids, 0, (int) $a[1] );
	}
	public function delete( $table, array $where, $formats = null ) {
		$name = $this->name( $table );
		if ( in_array( $name, $this->fail_write, true ) ) {
			return false;
		}
		$n    = 0;
		foreach ( $this->t[ $name ] as $id => $row ) {
			$hit = true;
			foreach ( $where as $k => $v ) {
				$hit = $hit && (int) $row->$k === (int) $v;
			}
			if ( $hit ) {
				unset( $this->t[ $name ][ $id ] );
				++$n;
			}
		}
		return $n;
	}

	/* Fixtures. */
	public function add_event( array $over = array() ) {
		$id                        = count( $this->t['events'] ) + 1;
		$this->t['events'][ $id ] = (object) array_merge(
			array(
				'id'                  => $id,
				'title'               => 'Covered Dish Supper',
				'description'         => '',
				'location'            => '',
				'event_start'         => '2026-12-20 17:00:00',
				'signup_open'         => null,
				'signup_close'        => null,
				'image_url'           => '',
				'info_url'            => '',
				'max_per_reservation' => 0,
				'status'              => 'open',
				'owner_id'            => 0,
				'rsvp_enabled'        => 0,
				'rsvp_max'            => 10,
			),
			$over
		);
		return $id;
	}
	public function add_item( $event_id, $needed, $reserved = 0 ) {
		$id                       = count( $this->t['items'] ) + 1;
		$this->t['items'][ $id ] = (object) array(
			'id'           => $id,
			'event_id'     => $event_id,
			'sort_order'   => 0,
			'name'         => 'Item ' . $id,
			'description'  => '',
			'image_url'    => '',
			'qty_needed'   => $needed,
			'qty_reserved' => $reserved,
		);
		return $id;
	}
	public function reserved( $item_id ) {
		return (int) $this->t['items'][ $item_id ]->qty_reserved;
	}
	public function reservation_count() {
		return count( $this->t['reservations'] );
	}
}
$GLOBALS['wpdb'] = new WPEL_Test_WPDB();

/** Fresh database and settings for each scenario. */
function wpel_reset( array $settings = array() ) {
	$GLOBALS['wpdb']                    = new WPEL_Test_WPDB();
	$GLOBALS['wpel_t']['transients']    = array();
	$GLOBALS['wpel_t']['filters']       = array();
	// The scenarios use a saved site maximum of 10 unless they say otherwise (a fresh install defaults to 1).
	// Duplicate blocking (1.6.0, on by default on a real site) is off here unless a scenario turns it on:
	// the older scenarios sign the same fixture person up many times on purpose. duplicates-test.php covers it.
	$GLOBALS['wpel_t']['options']       = array( 'wpel_settings' => array_merge( array( 'max_per_reservation' => 10, 'block_duplicates' => 0 ), $settings ) );
}

foreach ( array( 'util', 'qty', 'input', 'settings', 'audit', 'access', 'db', 'data', 'duplicates', 'reservations', 'attendees' ) as $wpel_f ) {
	require WPEL_DIR . 'includes/class-wpel-' . $wpel_f . '.php';
}

/**
 * Act as a signed-in user holding exactly these capabilities (an empty list
 * is an anonymous visitor). The data layer re-checks capabilities, so admin
 * actions in the tests run as a staff user, as they do on a real site.
 */
function wpel_as_caps( array $caps, $user = 1 ) {
	$GLOBALS['wpel_t']['user'] = $caps ? (int) $user : 0;
	$GLOBALS['wpel_t']['caps'] = $caps;
}

/** Event log entries written so far by the real WPEL_Audit: list of [ action, type, id, details ]. */
function wpel_audit_entries() {
	$out = array();
	foreach ( $GLOBALS['wpdb']->t['audit'] as $r ) {
		$out[] = array( $r->action, $r->object_type, $r->object_id, $r->details );
	}
	return $out;
}
function wpel_audit_clear() {
	$GLOBALS['wpdb']->t['audit'] = array();
}
/** The tables' content without the event log, to compare before and after. */
function wpel_data_tables() {
	return array_diff_key( $GLOBALS['wpdb']->t, array( 'audit' => 1 ) );
}

/* ------------------------------------------------------------ Tiny runner. */
$GLOBALS['wpel_pass'] = 0;
$GLOBALS['wpel_fail'] = array();

function wpel_check( $cond, $name ) {
	if ( $cond ) {
		++$GLOBALS['wpel_pass'];
	} else {
		$GLOBALS['wpel_fail'][] = $name;
		fwrite( STDERR, "FAIL: $name\n" );
	}
}

function wpel_done() {
	$p = $GLOBALS['wpel_pass'];
	$f = count( $GLOBALS['wpel_fail'] );
	echo basename( $_SERVER['SCRIPT_NAME'] ) . ": $p passed, $f failed\n";
	exit( $f ? 1 : 0 );
}
