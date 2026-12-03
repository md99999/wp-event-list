<?php
/**
 * Front end: the [event_list] shortcode, the reservation form and its handler.
 *
 *   [event_list]                a summary of every active campaign, soonest
 *                               first, each with a "View items" button; with
 *                               only one active campaign, its items directly
 *   [event_list campaign="3"]   just campaign 3 (event="3" is accepted too)
 *
 * "View items" links back to the same page with ?wpel_campaign=ID. The id is
 * validated strictly (digits only, refused rather than coerced) and must name a
 * campaign that is currently listed; anything else gets a friendly message.
 *
 * The form posts back to the same page. The handler runs on template_redirect,
 * before any output: it checks the nonce, the login setting, a honeypot and a
 * per-visitor rate limit, validates every field, then reserves atomically. On
 * success it redirects (Post/Redirect/Get) to a confirmation addressed by a
 * random one-time token, so a reload never submits twice and no personal data
 * travels in the URL. On failure the form is shown again with the errors.
 *
 * @package WPEventList
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPEL_Public {

	const SHORTCODE = 'event_list';

	/** Query argument that opens one campaign's items from the summary list. */
	const CAMPAIGN_ARG = 'wpel_campaign';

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
		if ( ! WPEL_Settings::get( 'require_login' ) ) {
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

	/** Link to one campaign's items on this page. */
	private static function campaign_url( $event_id ) {
		return add_query_arg( self::CAMPAIGN_ARG, (int) $event_id, self::page_url() );
	}

	/* ---------------------------------------------------------------------
	 * POST handler.
	 * ------------------------------------------------------------------ */

	public static function handle() {
		if ( '' !== WPEL_Util::get( 'wpel_done' ) || '' !== WPEL_Util::get( 'wpel_item' ) ) {
			// Pages that show a form or someone's confirmation: never cache them, and
			// never send the confirmation token on to other sites in a Referer header.
			nocache_headers();
			if ( ! headers_sent() ) {
				header( 'Referrer-Policy: no-referrer' );
			}
		}
		if ( ! WPEL_Util::is_post() || 'reserve' !== WPEL_Util::post( 'wpel_action' ) ) {
			return;
		}
		$item_id = WPEL_Util::id( WPEL_Util::post( 'wpel_item' ) );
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

		$nonce = WPEL_Util::post( '_wpel_nonce' );
		if ( ! $item_id || ! is_string( $nonce ) || ! wp_verify_nonce( $nonce, 'wpel_reserve_' . $item_id ) ) {
			$fail( array( __( 'This form has expired. Please reload the page and try again.', 'wp-event-list' ) ) );
			return;
		}
		if ( ! self::may_reserve() ) {
			$fail( array( __( 'Please log in to reserve items.', 'wp-event-list' ) ) );
			return;
		}
		// Bot checks: hidden honeypot field, and a signed time stamp proving the form
		// was shown by this site at least a few seconds ago.
		if ( ! WPEL_Input::honeypot_ok( WPEL_Util::post( 'wpel_website', null ) ) ) {
			$fail( array( __( 'Your reservation could not be submitted.', 'wp-event-list' ) ) );
			return;
		}
		if ( ! WPEL_Input::time_token_ok( WPEL_Util::post( 'wpel_ts' ), $item_id, time() ) ) {
			$fail( array( __( 'That was quicker than we expected, or the form is too old. Please check your details and press Submit again.', 'wp-event-list' ) ) );
			return;
		}
		/**
		 * Lets a CAPTCHA plugin (reCAPTCHA, Turnstile, hCaptcha ...) veto a reservation.
		 * Return true to allow, or a WP_Error whose message is shown to the visitor.
		 * Pair it with the wpel_reserve_form_fields action, which prints the widget.
		 *
		 * @param true|WP_Error $ok      Result so far.
		 * @param int           $item_id Item being reserved.
		 */
		$captcha = apply_filters( 'wpel_reserve_verify', true, $item_id );
		if ( true !== $captcha ) {
			$fail( is_wp_error( $captcha ) ? $captcha->get_error_messages() : array( __( 'Your reservation could not be submitted.', 'wp-event-list' ) ) );
			return;
		}

		$item  = WPEL_Data::item( $item_id );
		$event = $item ? WPEL_Data::event( $item->event_id ) : null;
		$reason = $item ? WPEL_Data::closed_reason( $event ) : __( 'Sign-ups for this item are closed.', 'wp-event-list' );
		if ( '' !== $reason ) {
			$fail( array( $reason ) );
			return;
		}

		// Fields. Each validator refuses arrays, oversized input and markup.
		$req_email = (bool) WPEL_Settings::get( 'require_email' );
		$req_phone = (bool) WPEL_Settings::get( 'require_phone' );
		list( $name, $e_name )   = WPEL_Input::name( WPEL_Util::post( 'wpel_name' ) );
		list( $email, $e_email ) = WPEL_Input::email( WPEL_Util::post( 'wpel_email' ), $req_email );
		list( $phone, $e_phone ) = WPEL_Input::phone( WPEL_Util::post( 'wpel_phone' ), $req_phone );
		$qty_raw                 = WPEL_Util::post( 'wpel_qty' );
		$check                   = WPEL_Qty::check_reserve( $qty_raw, WPEL_Data::remaining( $item ), WPEL_Data::per_max( $event ) );

		$values = array(
			'qty'   => $check['qty'] ? (string) $check['qty'] : '',
			'name'  => $name,
			'email' => $email,
			'phone' => $phone,
		);

		$labels = array(
			'name'  => __( 'Name', 'wp-event-list' ),
			'email' => __( 'Email address', 'wp-event-list' ),
			'phone' => __( 'Phone number', 'wp-event-list' ),
		);
		foreach ( array( 'name' => $e_name, 'email' => $e_email, 'phone' => $e_phone ) as $field => $err ) {
			if ( WPEL_Input::OK !== $err ) {
				$errors[] = self::field_error( $labels[ $field ], $err, $field );
			}
		}
		if ( WPEL_Qty::OK !== $check['error'] ) {
			$errors[] = self::qty_error( $check['error'], WPEL_Qty::limit( WPEL_Data::remaining( $item ), WPEL_Data::per_max( $event ) ) );
		}
		if ( ! WPEL_Input::consent( WPEL_Util::post( 'wpel_consent' ) ) ) {
			$errors[] = __( 'Please tick the box to agree to submit your details.', 'wp-event-list' );
		}
		if ( $errors ) {
			$fail( $errors );
			return;
		}

		// Counted only for well-formed submissions, so typos do not lock people out.
		if ( WPEL_Util::rate_limited( 'reserve', (int) WPEL_Settings::get( 'rate_limit' ), HOUR_IN_SECONDS ) ) {
			$fail( array( __( 'Too many reservations from this connection. Please try again later or contact the organisers.', 'wp-event-list' ) ) );
			return;
		}

		$result = WPEL_Reservations::reserve(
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
		set_transient( 'wpel_conf_' . $token, (int) $result['id'], self::TOKEN_TTL );
		wp_safe_redirect( add_query_arg( 'wpel_done', $token, self::page_url() ) . '#wpel-confirm' );
		exit;
	}

	private static function field_error( $label, $code, $field ) {
		switch ( $code ) {
			case WPEL_Input::REQUIRED:
				/* translators: %s: field name */
				return sprintf( __( '%s is required.', 'wp-event-list' ), $label );
			case WPEL_Input::TOO_LONG:
				$max = array(
					'name'  => WPEL_Input::NAME_MAX,
					'email' => WPEL_Input::EMAIL_MAX,
					'phone' => WPEL_Input::PHONE_MAX,
				);
				/* translators: 1: field name, 2: maximum characters */
				return sprintf( __( '%1$s is too long (at most %2$d characters).', 'wp-event-list' ), $label, $max[ $field ] );
			default:
				$hint = array(
					'name'  => __( 'Enter your name without < or > characters.', 'wp-event-list' ),
					'email' => __( 'Enter an address like name@example.com.', 'wp-event-list' ),
					'phone' => __( 'Use 7 to 15 digits; spaces, ( ) - . + and an extension like x123 are fine.', 'wp-event-list' ),
				);
				/* translators: 1: field name, 2: hint */
				return sprintf( __( '%1$s is not valid. %2$s', 'wp-event-list' ), $label, $hint[ $field ] );
		}
	}

	private static function qty_error( $code, $limit ) {
		if ( WPEL_Qty::NONE_LEFT === $code || $limit < 1 ) {
			return __( 'Sorry, this item is now fully reserved.', 'wp-event-list' );
		}
		/* translators: %s: largest quantity allowed */
		return sprintf( __( 'Quantity must be a whole number from 1 to %s.', 'wp-event-list' ), number_format_i18n( $limit ) );
	}

	/* ---------------------------------------------------------------------
	 * Rendering.
	 * ------------------------------------------------------------------ */

	public static function shortcode( $atts ) {
		// Block editor previews / REST: keep it cheap and reveal nothing.
		if ( is_admin() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return '<p>[' . esc_html__( 'Event list', 'wp-event-list' ) . ']</p>';
		}
		$atts        = shortcode_atts(
			array(
				'event'    => '',
				'campaign' => '',
			),
			$atts,
			self::SHORTCODE
		);
		// A campaign is stored as an event, so both attributes name the same id.
		$event_id = WPEL_Util::id( (string) $atts['campaign'] );
		if ( ! $event_id ) {
			$event_id = WPEL_Util::id( (string) $atts['event'] );
		}

		wp_enqueue_style( 'wpel-public', WPEL_URL . 'assets/public.css', array(), WPEL_VERSION );

		ob_start();
		echo '<div class="wpel">';

		$token = WPEL_Util::get( 'wpel_done' );
		if ( is_string( $token ) && preg_match( self::TOKEN_RE, $token ) ) {
			$rid = get_transient( 'wpel_conf_' . $token );
			$res = $rid ? WPEL_Reservations::get( (int) $rid ) : null;
			if ( $res ) {
				$wpel_res  = $res;
				$wpel_back = $event_id ? self::page_url() : self::campaign_url( (int) $res->event_id );
				include WPEL_DIR . 'public/views/confirm.php';
				echo '</div>';
				return ob_get_clean();
			}
		}

		$item_id = self::$state ? (int) self::$state[0] : WPEL_Util::id( WPEL_Util::get( 'wpel_item' ) );
		if ( $item_id ) {
			$item   = WPEL_Data::item( $item_id );
			$event  = $item ? WPEL_Data::event( $item->event_id ) : null;
			$inside = $event && ( ! $event_id || (int) $event->id === $event_id );
			if ( $inside ) {
				$wpel_item   = $item;
				$wpel_event  = $event;
				$wpel_state  = self::$state;
				$wpel_back   = $event_id ? self::page_url() : self::campaign_url( (int) $event->id );
				$wpel_reason = WPEL_Data::closed_reason( $event );
				$wpel_open   = '' === $wpel_reason;
				$wpel_limit  = WPEL_Qty::limit( WPEL_Data::remaining( $item ), WPEL_Data::per_max( $event ) );
				$wpel_may    = self::may_reserve();
				include WPEL_DIR . 'public/views/reserve.php';
				echo '</div>';
				return ob_get_clean();
			}
		}

		$wpel_page   = self::page_url();
		$wpel_may    = self::may_reserve();
		$wpel_back   = '';
		$wpel_notice = '';

		if ( $event_id ) {
			// The shortcode names one campaign: show its items, as before.
			$wpel_events = WPEL_Data::public_events( $event_id );
			include WPEL_DIR . 'public/views/list.php';
			echo '</div>';
			return ob_get_clean();
		}

		$events = WPEL_Data::public_events();
		$raw    = WPEL_Util::get( self::CAMPAIGN_ARG );
		if ( '' !== $raw && null !== $raw ) {
			$pick = WPEL_Util::id( $raw );
			$hit  = null;
			foreach ( $events as $ev ) {
				if ( $pick && (int) $ev->id === $pick ) {
					$hit = $ev;
					break;
				}
			}
			if ( $hit ) {
				$wpel_events = array( $hit );
				$wpel_back   = count( $events ) > 1 ? $wpel_page : '';
				include WPEL_DIR . 'public/views/list.php';
				echo '</div>';
				return ob_get_clean();
			}
			// Unknown, malformed, closed or finished: say so kindly, then list what is on.
			$wpel_notice = __( 'That event is not available. It may have finished or been closed.', 'wp-event-list' );
		}

		if ( 1 === count( $events ) && '' === $wpel_notice ) {
			// Only one campaign: go straight to its items.
			$wpel_events = $events;
			include WPEL_DIR . 'public/views/list.php';
			echo '</div>';
			return ob_get_clean();
		}

		$wpel_events = $events;
		include WPEL_DIR . 'public/views/summary.php';
		echo '</div>';
		return ob_get_clean();
	}
}
