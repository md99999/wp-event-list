<?php
/**
 * Shared by the tests that post the public forms (duplicates-test.php,
 * same-person-test.php): WordPress stand-ins for the form handler and
 * wpel_submit(), which posts a form the way a browser would. Load after
 * bootstrap.php.
 *
 * Development only: tools/ is never packed into a release zip.
 *
 * @package WPEventList
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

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
	return 'https://example.test/events/';
}
function home_url( $p = '/' ) {
	return 'https://example.test' . $p;
}
function nocache_headers() {}
require WPEL_DIR . 'public/class-wpel-public.php';

$db = function () {
	return $GLOBALS['wpdb'];
};

/** Deep copy of every table, to prove what did not change. */
function wpel_snapshot() {
	return unserialize( serialize( $GLOBALS['wpdb']->t ) );
}

/** Audit entries other than the duplicate log, which is expected to grow. */
function wpel_rows_equal( $a, $b ) {
	return serialize( $a ) === serialize( $b );
}

/**
 * Post a public form the way a browser would.
 *
 * @return array [ 'redirect' => url|null, 'errors' => string[] ]
 */
function wpel_submit( $kind, $id, array $fields = array() ) {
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

/** Fresh site with duplicate blocking at its real default (on). */
function wpel_fresh( array $settings = array() ) {
	wpel_reset( array_merge( array( 'rate_limit' => 100, 'block_duplicates' => 1 ), $settings ) );
	$GLOBALS['wpel_t']['user'] = 0;
	wpel_audit_clear();
}

