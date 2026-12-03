<?php
/**
 * Front end: the [needs_list] shortcode, the reservation form and its handler.
 *
 *   [needs_list]                every open event, soonest first
 *   [needs_list campaign="3"]   open events of campaign 3
 *   [needs_list event="12"]     just event 12
 *
 * The form posts back to the same page. The handler runs on template_redirect,
 * before any output: it checks the nonce, the login setting, a honeypot and a
 * per-visitor rate limit, validates every field, then reserves atomically. On
 * success it redirects (Post/Redirect/Get) to a confirmation addressed by a
 * random one-time token, so a reload never submits twice and no personal data
 * travels in the URL. On failure the form is shown again with the errors.
 *
 * @package WPNeedsList
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPNL_Public {

	const SHORTCODE = 'needs_list';

	/** Confirmation tokens: 32 letters and digits, kept for 30 minutes. */
	const TOKEN_RE  = '/\A[A-Za-z0-9]{32}\z/';
	const TOKEN_TTL = 1800;

	/** Result of a failed POST in this request: [ item_id, errors[], values[] ]. */
	private static $state = null;

	public static function init() {
		add_shortcode( self::SHORTCODE, array( __CLASS__, 'shortcode' ) );
		add_action( 'template_redirect', array( __CLASS__, 'handle' ) );
	}

	/** Can the current visitor reserve (the "require login" setting)? */
	public static function may_reserve() {
		if ( ! WPNL_Settings::get( 'require_login' ) ) {
			return true;
		}
		return is_user_logged_in() && current_user_can( 'read' );
	}

	/** This page's address, built by WordPress; never taken from the request. */
	private static function page_url() {
		$id  = get_queried_object_id();
		$url = $id ? get_permalink( $id ) : '';
		return $url ? $url : home_url( '/' );
	}

	/* ---------------------------------------------------------------------
	 * POST handler.
	 * ------------------------------------------------------------------ */

	public static function handle() {
		if ( '' !== WPNL_Util::get( 'wpnl_done' ) || '' !== WPNL_Util::get( 'wpnl_item' ) ) {
			// Pages that show a form or someone's confirmation: never cache them, and
			// never send the confirmation token on to other sites in a Referer header.
			nocache_headers();
			if ( ! headers_sent() ) {
				header( 'Referrer-Policy: no-referrer' );
			}
		}
		if ( ! WPNL_Util::is_post() || 'reserve' !== WPNL_Util::post( 'wpnl_action' ) ) {
			return;
		}
		$item_id = WPNL_Util::id( WPNL_Util::post( 'wpnl_item' ) );
		$errors  = array();
		$values  = array(
			'qty'   => '',
			'name'  => '',
			'email' => '',
			'phone' => '',
		);
		$fail    = function ( array $errs ) use ( &$item_id, &$values ) {
			self::$state = array( $item_id, $errs, $values );
		};

		$nonce = WPNL_Util::post( '_wpnl_nonce' );
		if ( ! $item_id || ! is_string( $nonce ) || ! wp_verify_nonce( $nonce, 'wpnl_reserve_' . $item_id ) ) {
			$fail( array( __( 'This form has expired. Please reload the page and try again.', 'wp-needs-list' ) ) );
			return;
		}
		if ( ! self::may_reserve() ) {
			$fail( array( __( 'Please log in to reserve items.', 'wp-needs-list' ) ) );
			return;
		}
		// Bot checks: hidden honeypot field, and a signed time stamp proving the form
		// was shown by this site at least a few seconds ago.
		if ( ! WPNL_Input::honeypot_ok( WPNL_Util::post( 'wpnl_website', null ) ) ) {
			$fail( array( __( 'Your reservation could not be submitted.', 'wp-needs-list' ) ) );
			return;
		}
		if ( ! WPNL_Input::time_token_ok( WPNL_Util::post( 'wpnl_ts' ), $item_id, time() ) ) {
			$fail( array( __( 'That was quicker than we expected, or the form is too old. Please check your details and press Submit again.', 'wp-needs-list' ) ) );
			return;
		}
		/**
		 * Lets a CAPTCHA plugin (reCAPTCHA, Turnstile, hCaptcha ...) veto a reservation.
		 * Return true to allow, or a WP_Error whose message is shown to the visitor.
		 * Pair it with the wpnl_reserve_form_fields action, which prints the widget.
		 *
		 * @param true|WP_Error $ok      Result so far.
		 * @param int           $item_id Item being reserved.
		 */
		$captcha = apply_filters( 'wpnl_reserve_verify', true, $item_id );
		if ( true !== $captcha ) {
			$fail( is_wp_error( $captcha ) ? $captcha->get_error_messages() : array( __( 'Your reservation could not be submitted.', 'wp-needs-list' ) ) );
			return;
		}

		$item  = WPNL_Data::item( $item_id );
		$event = $item ? WPNL_Data::event( $item->event_id ) : null;
		if ( ! $item || ! WPNL_Data::event_open( $event ) ) {
			$fail( array( __( 'Sign-ups for this item are closed.', 'wp-needs-list' ) ) );
			return;
		}

		// Fields. Each validator refuses arrays, oversized input and markup.
		$req_email = (bool) WPNL_Settings::get( 'require_email' );
		$req_phone = (bool) WPNL_Settings::get( 'require_phone' );
		list( $name, $e_name )   = WPNL_Input::name( WPNL_Util::post( 'wpnl_name' ) );
		list( $email, $e_email ) = WPNL_Input::email( WPNL_Util::post( 'wpnl_email' ), $req_email );
		list( $phone, $e_phone ) = WPNL_Input::phone( WPNL_Util::post( 'wpnl_phone' ), $req_phone );
		$qty_raw                 = WPNL_Util::post( 'wpnl_qty' );
		$check                   = WPNL_Qty::check_reserve( $qty_raw, WPNL_Data::remaining( $item ), WPNL_Data::per_max( $event ) );

		$values = array(
			'qty'   => $check['qty'] ? (string) $check['qty'] : '',
			'name'  => $name,
			'email' => $email,
			'phone' => $phone,
		);

		$labels = array(
			'name'  => __( 'Name', 'wp-needs-list' ),
			'email' => __( 'Email address', 'wp-needs-list' ),
			'phone' => __( 'Phone number', 'wp-needs-list' ),
		);
		foreach ( array( 'name' => $e_name, 'email' => $e_email, 'phone' => $e_phone ) as $field => $err ) {
			if ( WPNL_Input::OK !== $err ) {
				$errors[] = self::field_error( $labels[ $field ], $err, $field );
			}
		}
		if ( WPNL_Qty::OK !== $check['error'] ) {
			$errors[] = self::qty_error( $check['error'], WPNL_Qty::limit( WPNL_Data::remaining( $item ), WPNL_Data::per_max( $event ) ) );
		}
		if ( ! WPNL_Input::consent( WPNL_Util::post( 'wpnl_consent' ) ) ) {
			$errors[] = __( 'Please tick the box to agree to submit your details.', 'wp-needs-list' );
		}
		if ( $errors ) {
			$fail( $errors );
			return;
		}

		// Counted only for well-formed submissions, so typos do not lock people out.
		if ( WPNL_Util::rate_limited( 'reserve', (int) WPNL_Settings::get( 'rate_limit' ), HOUR_IN_SECONDS ) ) {
			$fail( array( __( 'Too many reservations from this connection. Please try again later or contact the organisers.', 'wp-needs-list' ) ) );
			return;
		}

		$result = WPNL_Reservations::reserve(
			$item_id,
			$check['qty'],
			array(
				'name'  => $name,
				'email' => $email,
				'phone' => $phone,
			)
		);
		if ( is_wp_error( $result ) ) {
			$values['qty'] = '';
			$fail( $result->get_error_messages() );
			return;
		}

		$token = wp_generate_password( 32, false, false );
		set_transient( 'wpnl_conf_' . $token, (int) $result['id'], self::TOKEN_TTL );
		wp_safe_redirect( add_query_arg( 'wpnl_done', $token, self::page_url() ) . '#wpnl-confirm' );
		exit;
	}

	private static function field_error( $label, $code, $field ) {
		switch ( $code ) {
			case WPNL_Input::REQUIRED:
				/* translators: %s: field name */
				return sprintf( __( '%s is required.', 'wp-needs-list' ), $label );
			case WPNL_Input::TOO_LONG:
				$max = array(
					'name'  => WPNL_Input::NAME_MAX,
					'email' => WPNL_Input::EMAIL_MAX,
					'phone' => WPNL_Input::PHONE_MAX,
				);
				/* translators: 1: field name, 2: maximum characters */
				return sprintf( __( '%1$s is too long (at most %2$d characters).', 'wp-needs-list' ), $label, $max[ $field ] );
			default:
				$hint = array(
					'name'  => __( 'Enter your name without < or > characters.', 'wp-needs-list' ),
					'email' => __( 'Enter an address like name@example.com.', 'wp-needs-list' ),
					'phone' => __( 'Use 7 to 15 digits; spaces, ( ) - . + and an extension like x123 are fine.', 'wp-needs-list' ),
				);
				/* translators: 1: field name, 2: hint */
				return sprintf( __( '%1$s is not valid. %2$s', 'wp-needs-list' ), $label, $hint[ $field ] );
		}
	}

	private static function qty_error( $code, $limit ) {
		if ( WPNL_Qty::NONE_LEFT === $code || $limit < 1 ) {
			return __( 'Sorry, this item is now fully reserved.', 'wp-needs-list' );
		}
		/* translators: %s: largest quantity allowed */
		return sprintf( __( 'Quantity must be a whole number from 1 to %s.', 'wp-needs-list' ), number_format_i18n( $limit ) );
	}

	/* ---------------------------------------------------------------------
	 * Rendering.
	 * ------------------------------------------------------------------ */

	public static function shortcode( $atts ) {
		// Block editor previews / REST: keep it cheap and reveal nothing.
		if ( is_admin() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return '<p>[' . esc_html__( 'Needs list', 'wp-needs-list' ) . ']</p>';
		}
		$atts        = shortcode_atts(
			array(
				'event'    => '',
				'campaign' => '',
			),
			$atts,
			self::SHORTCODE
		);
		$event_id    = WPNL_Util::id( (string) $atts['event'] );
		$campaign_id = WPNL_Util::id( (string) $atts['campaign'] );

		wp_enqueue_style( 'wpnl-public', WPNL_URL . 'assets/public.css', array(), WPNL_VERSION );

		ob_start();
		echo '<div class="wpnl">';

		$token = WPNL_Util::get( 'wpnl_done' );
		if ( is_string( $token ) && preg_match( self::TOKEN_RE, $token ) ) {
			$rid = get_transient( 'wpnl_conf_' . $token );
			$res = $rid ? WPNL_Reservations::get( (int) $rid ) : null;
			if ( $res ) {
				$wpnl_res  = $res;
				$wpnl_back = self::page_url();
				include WPNL_DIR . 'public/views/confirm.php';
				echo '</div>';
				return ob_get_clean();
			}
		}

		$item_id = self::$state ? (int) self::$state[0] : WPNL_Util::id( WPNL_Util::get( 'wpnl_item' ) );
		if ( $item_id ) {
			$item   = WPNL_Data::item( $item_id );
			$event  = $item ? WPNL_Data::event( $item->event_id ) : null;
			$inside = $event && ( ! $event_id || (int) $event->id === $event_id ) && ( ! $campaign_id || (int) $event->campaign_id === $campaign_id );
			if ( $inside ) {
				$wpnl_item   = $item;
				$wpnl_event  = $event;
				$wpnl_state  = self::$state;
				$wpnl_back   = self::page_url();
				$wpnl_open   = WPNL_Data::event_open( $event );
				$wpnl_limit  = WPNL_Qty::limit( WPNL_Data::remaining( $item ), WPNL_Data::per_max( $event ) );
				$wpnl_may    = self::may_reserve();
				include WPNL_DIR . 'public/views/reserve.php';
				echo '</div>';
				return ob_get_clean();
			}
		}

		$wpnl_events = WPNL_Data::public_events( $event_id, $campaign_id );
		$wpnl_page   = self::page_url();
		$wpnl_may    = self::may_reserve();
		include WPNL_DIR . 'public/views/list.php';
		echo '</div>';
		return ob_get_clean();
	}
}
