<?php
/**
 * Bot protection on the public forms (1.5.1): the honeypot field and the
 * signed render time stamp on both the Sign Up (reserve) and Sign up to Attend
 * forms.
 *
 *  - The stamp is HMAC-SHA256 keyed with wp_salt( 'nonce' ), full length,
 *    compared with hash_equals, bound to the record id and the form kind.
 *  - It is accepted from 3 seconds to 1 hour after the form was shown.
 *  - Whichever check trips, the visitor sees one generic message, nothing is
 *    stored, and a log entry names the check without any submitted value.
 *  - Log entries are capped per visitor per hour.
 *  - The honeypot markup is off-screen (not type=hidden), tabindex=-1,
 *    autocomplete=off and aria-hidden.
 *
 * Run from the plugin folder:  php tools/tests/bot-test.php
 *
 * @package WPEventList
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

require __DIR__ . '/bootstrap.php';

/* --------------------------------------------- Stand-ins for the handler. */
class WPEL_Test_Redirect extends Exception {}
function wp_verify_nonce( $nonce, $action ) {
	return 'good-nonce:' . $action === $nonce ? 1 : false;
}
function wp_generate_password( $len ) {
	return str_repeat( 'A', $len );
}
function wp_safe_redirect( $url ) {
	throw new WPEL_Test_Redirect( $url );
}
function add_query_arg( $k, $v, $url ) {
	return $url . '?' . $k . '=' . $v;
}
function get_queried_object_id() {
	return 7;
}
function get_permalink( $id ) {
	return 'https://example.test/needs/';
}
function home_url( $p = '/' ) {
	return 'https://example.test' . $p;
}
function nocache_headers() {}
function wp_create_nonce( $a ) {
	return 'good-nonce:' . $a;
}
require WPEL_DIR . 'public/class-wpel-public.php';

$db = function () {
	return $GLOBALS['wpdb'];
};

/* ============================================== The stamp, as a function. */
$t   = 1765000000;
$tok = WPEL_Input::time_token( $t, 5 );
wpel_check( 1 === preg_match( '/\A1765000000\.[0-9a-f]{64}\z/', $tok ), 'stamp is "<time>.<64 hex>" (full SHA-256, not truncated)' );
wpel_check( $tok === $t . '.' . hash_hmac( 'sha256', 'wpel_ts|v2|reserve|' . $t . '|5', 'test-salt-nonce' ), 'stamp is HMAC-SHA256 keyed with wp_salt( nonce )' );
wpel_check( $tok !== $t . '.' . hash_hmac( 'sha256', 'wpel_ts|v2|reserve|' . $t . '|5', 'test-salt-auth' ), 'stamp is not keyed with the auth salt' );
$att = WPEL_Input::time_token( $t, 5, 'attend' );
wpel_check( $att === $t . '.' . hash_hmac( 'sha256', 'wpel_ts|v2|attend|' . $t . '|5', 'test-salt-nonce' ), 'attend stamp signs its form kind' );

// Age window: 3 seconds to 1 hour, both ends inclusive.
wpel_check( 3 === WPEL_Input::MIN_FILL_SECONDS && 3600 === WPEL_Input::MAX_FILL_SECONDS, 'window constants are 3 s and 1 hour' );
wpel_check( ! WPEL_Input::time_token_ok( $tok, 5, $t ), '0 s refused' );
wpel_check( ! WPEL_Input::time_token_ok( $tok, 5, $t + 2 ), '2 s refused' );
wpel_check( WPEL_Input::time_token_ok( $tok, 5, $t + 3 ), '3 s accepted' );
wpel_check( WPEL_Input::time_token_ok( $tok, 5, $t + 600 ), '10 minutes accepted' );
wpel_check( WPEL_Input::time_token_ok( $tok, 5, $t + 3600 ), 'exactly 1 hour accepted' );
wpel_check( ! WPEL_Input::time_token_ok( $tok, 5, $t + 3601 ), '1 hour and 1 s refused (stale)' );
wpel_check( ! WPEL_Input::time_token_ok( $tok, 5, $t - 60 ), 'stamp from the future refused' );

// Binding and tampering.
wpel_check( ! WPEL_Input::time_token_ok( $tok, 6, $t + 10 ), 'stamp for another item refused' );
wpel_check( ! WPEL_Input::time_token_ok( $tok, 5, $t + 10, 'attend' ), 'reserve stamp refused on the attend form' );
wpel_check( ! WPEL_Input::time_token_ok( $att, 5, $t + 10 ), 'attend stamp refused on the reserve form' );
$sig = substr( $tok, strpos( $tok, '.' ) );
wpel_check( ! WPEL_Input::time_token_ok( ( $t - 100 ) . $sig, 5, $t + 10 ), 'edited time refused (signature no longer matches)' );
$flip = substr( $tok, 0, -1 ) . ( '0' === substr( $tok, -1 ) ? '1' : '0' );
wpel_check( ! WPEL_Input::time_token_ok( $flip, 5, $t + 10 ), 'one changed signature character refused' );
wpel_check( ! WPEL_Input::time_token_ok( strtoupper( $tok ), 5, $t + 10 ), 'upper-case hex refused (exact format only)' );
wpel_check( ! WPEL_Input::time_token_ok( $tok . '0', 5, $t + 10 ), 'over-long signature refused' );
wpel_check( ! WPEL_Input::time_token_ok( substr( $tok, 0, -1 ), 5, $t + 10 ), 'short signature refused' );
wpel_check( ! WPEL_Input::time_token_ok( ' ' . $tok, 5, $t + 10 ) && ! WPEL_Input::time_token_ok( $tok . "\n", 5, $t + 10 ), 'surrounding whitespace or newline refused' );
wpel_check( ! WPEL_Input::time_token_ok( $t . '.' . substr( wp_hash( 'wpel_ts|' . $t . '|5' ), 0, 20 ), 5, $t + 10 ), 'old 1.5.0 wp_hash stamp format refused' );
wpel_check( ! WPEL_Input::time_token_ok( $t . '.' . hash_hmac( 'sha256', 'wpel_ts|v2|reserve|' . $t . '|5', 'guessed-key' ), 5, $t + 10 ), 'stamp signed with a guessed key refused' );
wpel_check( ! WPEL_Input::time_token_ok( $t . '.' . str_repeat( '0', 64 ), 5, $t + 10 ), 'all-zero signature refused' );
foreach ( array( null, '', array( $tok ), 123, true, str_repeat( '1', 5000 ), $t . '.' . str_repeat( 'g', 64 ), '-1.' . substr( $sig, 1 ) ) as $bad ) {
	wpel_check( ! WPEL_Input::time_token_ok( $bad, 5, $t + 10 ), 'malformed stamp refused: ' . substr( var_export( $bad, true ), 0, 30 ) );
}
foreach ( array( 'evil', array( 'attend' ), null, 0 ) as $bad_scope ) {
	wpel_check( '' === WPEL_Input::time_token( $t, 5, $bad_scope ) && ! WPEL_Input::time_token_ok( $tok, 5, $t + 10, $bad_scope ), 'unknown form kind gives no stamp and verifies nothing: ' . var_export( $bad_scope, true ) );
}
wpel_check( '' === WPEL_Input::time_token( $t, 0 ) && '' === WPEL_Input::time_token( 0, 5 ) && '' === WPEL_Input::time_token( $t, -5 ), 'no stamp for a zero or negative id or time' );

// Fail closed without a secret.
$GLOBALS['wpel_t']['salt_override'] = '';
wpel_check( '' === WPEL_Input::time_token( $t, 5 ), 'no secret key: no stamp is issued' );
wpel_check( ! WPEL_Input::time_token_ok( $t . '.' . hash_hmac( 'sha256', 'wpel_ts|v2|reserve|' . $t . '|5', '' ), 5, $t + 10 ), 'no secret key: an empty-key stamp is refused' );
unset( $GLOBALS['wpel_t']['salt_override'] );

// bot_check names the check (for the log only).
wpel_check( '' === WPEL_Input::bot_check( '', $tok, 5, $t + 10 ), 'bot_check: both pass' );
wpel_check( 'honeypot' === WPEL_Input::bot_check( 'x', $tok, 5, $t + 10 ), 'bot_check: filled honeypot' );
wpel_check( 'honeypot' === WPEL_Input::bot_check( null, $tok, 5, $t + 10 ), 'bot_check: missing honeypot' );
wpel_check( 'honeypot' === WPEL_Input::bot_check( array( '' ), $tok, 5, $t + 10 ), 'bot_check: honeypot sent as an array' );
wpel_check( 'time' === WPEL_Input::bot_check( '', $tok, 5, $t + 1 ), 'bot_check: too fast' );
wpel_check( 'time' === WPEL_Input::bot_check( '', $tok, 5, $t + 7200 ), 'bot_check: stale' );

/* ===================================================== Through the forms. */

/**
 * Post a form the way a browser (or a bot) would.
 *
 * @param string $kind   'reserve' or 'attend'.
 * @param int    $id     Item id or campaign id.
 * @param array  $fields Overrides; null removes a field.
 * @return array [ 'redirect' => url|null, 'errors' => string[] ]
 */
function wpel_bot_submit( $kind, $id, array $fields ) {
	$_SERVER['REQUEST_METHOD'] = 'POST';
	$_SERVER['REMOTE_ADDR']    = '203.0.113.9';
	$base                      = array(
		'wpel_website' => '',
		'wpel_name'    => 'Pat Doe',
		'wpel_email'   => 'pat@example.com',
		'wpel_phone'   => '(555) 123-4567',
		'wpel_consent' => '1',
	);
	if ( 'attend' === $kind ) {
		$base += array(
			'wpel_action' => 'attend',
			'wpel_event'  => (string) $id,
			'_wpel_nonce' => 'good-nonce:wpel_attend_' . $id,
			'wpel_ts'     => WPEL_Input::time_token( time() - 10, $id, 'attend' ),
			'wpel_party'  => '2',
		);
	} else {
		$base += array(
			'wpel_action' => 'reserve',
			'wpel_item'   => (string) $id,
			'_wpel_nonce' => 'good-nonce:wpel_reserve_' . $id,
			'wpel_ts'     => WPEL_Input::time_token( time() - 10, $id ),
			'wpel_qty'    => '1',
		);
	}
	$_POST = array_merge( $base, $fields );
	foreach ( $fields as $k => $v ) {
		if ( null === $v ) {
			unset( $_POST[ $k ] );
		}
	}
	$prop = new ReflectionProperty( 'WPEL_Public', 'attend' === $kind ? 'attend_state' : 'state' );
	$prop->setAccessible( true );
	$prop->setValue( null, null );
	$out = array(
		'redirect' => null,
		'errors'   => array(),
	);
	try {
		WPEL_Public::handle();
	} catch ( WPEL_Test_Redirect $e ) {
		$out['redirect'] = $e->getMessage();
	}
	$state = $prop->getValue();
	if ( $state ) {
		$out['errors'] = $state[1];
	}
	return $out;
}

$generic = array(
	'reserve' => 'Your reservation could not be submitted. Please fill in the form again and press Submit.',
	'attend'  => 'Your sign-up could not be submitted. Please fill in the form again and press Submit.',
);
$secret_values = array( 'http://spam.example', 'Pat Doe', 'pat@example.com', '555', '203.0.113.9' );

foreach ( array( 'reserve', 'attend' ) as $kind ) {
	wpel_reset( array( 'rate_limit' => 100 ) );
	WPEL_Audit::$entries = array();
	$ev   = $db()->add_event( array( 'rsvp_enabled' => 1, 'rsvp_max' => 4 ) );
	$item = $db()->add_item( $ev, 50, 0 );
	$id   = 'attend' === $kind ? $ev : $item;
	$sc   = 'attend' === $kind ? 'attend' : '';
	$rows = function () use ( $db, $kind ) {
		return 'attend' === $kind ? count( $db()->t['attendees'] ) : $db()->reservation_count();
	};

	$o = wpel_bot_submit( $kind, $id, array() );
	wpel_check( null !== $o['redirect'] && 1 === $rows(), "$kind: a person's submission (10 s, empty honeypot) goes through" );
	$o = wpel_bot_submit( $kind, $id, array( 'wpel_ts' => WPEL_Input::time_token( time() - 3540, $id, $sc ) ) );
	wpel_check( null !== $o['redirect'] && 2 === $rows(), "$kind: a form left open 59 minutes goes through" );

	$trips = array(
		'filled honeypot'      => array( array( 'wpel_website' => 'http://spam.example' ), 'honeypot' ),
		'missing honeypot'     => array( array( 'wpel_website' => null ), 'honeypot' ),
		'honeypot array'       => array( array( 'wpel_website' => array( '' ) ), 'honeypot' ),
		'under 3 seconds'      => array( array( 'wpel_ts' => WPEL_Input::time_token( time() - 1, $id, $sc ) ), 'time' ),
		'over 1 hour'          => array( array( 'wpel_ts' => WPEL_Input::time_token( time() - 3700, $id, $sc ) ), 'time' ),
		'forged stamp'         => array( array( 'wpel_ts' => ( time() - 60 ) . '.' . str_repeat( 'a', 64 ) ), 'time' ),
		'missing stamp'        => array( array( 'wpel_ts' => null ), 'time' ),
		'stamp as an array'    => array( array( 'wpel_ts' => array( 'x' ) ), 'time' ),
		'other form kind'      => array( array( 'wpel_ts' => WPEL_Input::time_token( time() - 10, $id, 'attend' === $kind ? '' : 'attend' ) ), 'time' ),
		'old 1.5.0 stamp'      => array( array( 'wpel_ts' => ( time() - 10 ) . '.' . substr( wp_hash( 'wpel_ts|' . ( time() - 10 ) . '|' . $id ), 0, 20 ) ), 'time' ),
	);
	foreach ( $trips as $why => $case ) {
		WPEL_Audit::$entries = array();
		$o = wpel_bot_submit( $kind, $id, $case[0] );
		wpel_check( null === $o['redirect'] && 2 === $rows(), "$kind: $why refused, nothing stored" );
		wpel_check( array( $generic[ $kind ] ) === $o['errors'], "$kind: $why shows only the generic message" );
		$e = WPEL_Audit::$entries;
		wpel_check( 1 === count( $e ) && 'bot_blocked' === $e[0][0] && (int) $id === (int) $e[0][2] && ( 'attend' === $kind ? 'event' : 'item' ) === $e[0][1], "$kind: $why is logged once against the record" );
		wpel_check( $e && false !== strpos( $e[0][3], $case[1] . ' check failed' ), "$kind: $why log names the {$case[1]} check" );
		$leak = false;
		foreach ( $secret_values as $sv ) {
			$leak = $leak || ( $e && false !== stripos( $e[0][3], $sv ) );
		}
		wpel_check( ! $leak, "$kind: $why log holds no submitted value or IP address" );
	}

	// The message is the same whichever check tripped.
	$a = wpel_bot_submit( $kind, $id, array( 'wpel_website' => 'x' ) );
	$b = wpel_bot_submit( $kind, $id, array( 'wpel_ts' => WPEL_Input::time_token( time(), $id, $sc ) ) );
	wpel_check( $a['errors'] === $b['errors'], "$kind: honeypot and time failures are indistinguishable to the visitor" );
	wpel_check( false === stripos( implode( ' ', $a['errors'] ), 'quick' ) && false === stripos( implode( ' ', $a['errors'] ), 'honeypot' ), "$kind: message names no check" );

	// Bot checks run before the fields: invalid fields plus a bot trip give only the generic message.
	$o = wpel_bot_submit( $kind, $id, array( 'wpel_website' => 'x', 'wpel_name' => '<script>', 'wpel_consent' => null ) );
	wpel_check( array( $generic[ $kind ] ) === $o['errors'], "$kind: no field errors are shown to a bot" );

	// The nonce is still checked first.
	WPEL_Audit::$entries = array();
	$o = wpel_bot_submit( $kind, $id, array( '_wpel_nonce' => 'forged', 'wpel_website' => 'x' ) );
	wpel_check( null === $o['redirect'] && 2 === $rows() && ! WPEL_Audit::$entries, "$kind: forged nonce refused before the bot checks" );
}

// Log flood cap: at most BOT_LOG_LIMIT entries per visitor per hour; refusals continue.
wpel_reset();
WPEL_Audit::$entries = array();
$ev   = $db()->add_event();
$item = $db()->add_item( $ev, 50, 0 );
for ( $i = 0; $i < 25; $i++ ) {
	$o = wpel_bot_submit( 'reserve', $item, array( 'wpel_website' => 'spam' ) );
}
wpel_check( WPEL_Public::BOT_LOG_LIMIT === count( WPEL_Audit::$entries ), 'log entries capped at ' . WPEL_Public::BOT_LOG_LIMIT . ' per visitor per hour' );
wpel_check( null === $o['redirect'] && 0 === $db()->reservation_count(), 'bots are still refused after the log cap' );
// The log cap uses its own bucket: a person on the same connection can still reserve.
$o = wpel_bot_submit( 'reserve', $item, array() );
wpel_check( null !== $o['redirect'] && 1 === $db()->reservation_count(), 'log cap does not use up the reservation rate limit' );

/* ===================================================== Honeypot markup. */
foreach ( array( 'public/views/reserve.php', 'public/views/attend.php' ) as $view ) {
	$src = file_get_contents( WPEL_DIR . $view );
	wpel_check( 1 === preg_match( '/<p class="wpel-hp" aria-hidden="true">/', $src ), "$view: honeypot wrapper is aria-hidden" );
	wpel_check( 1 === preg_match( '/<input type="text"[^>]*name="wpel_website"[^>]*tabindex="-1"[^>]*autocomplete="off"/', $src ), "$view: honeypot is a text input with tabindex=-1 and autocomplete=off" );
	wpel_check( 0 === preg_match( '/type="hidden"[^>]*name="wpel_website"/', $src ), "$view: honeypot is not type=hidden" );
	wpel_check( 1 === preg_match( '/name="wpel_ts"/', $src ), "$view: carries the signed time stamp" );
}
$css = file_get_contents( WPEL_DIR . 'assets/public.css' );
wpel_check( 1 === preg_match( '/\.wpel-hp\s*\{[^}]*position:\s*absolute[^}]*left:\s*-10000px/', $css ), 'honeypot is moved off-screen with CSS' );

wpel_done();
