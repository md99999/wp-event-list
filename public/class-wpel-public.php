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
 * before any output: it checks the nonce, the login setting, a honeypot, a
 * signed time stamp (3 seconds to 1 hour old) and a per-visitor rate limit,
 * validates every field, then reserves atomically. On success it redirects
 * (Post/Redirect/Get) to a confirmation addressed by a random one-time token,
 * so a reload never submits twice and no personal data travels in the URL. On failure the form is shown again with the errors.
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

	/** Query argument that opens a campaign's Sign up to Attend form. */
	const ATTEND_ARG = 'wpel_attend';

	/** Query argument that carries an attendance confirmation token. */
	const ATTEND_DONE_ARG = 'wpel_attended';

	/** Confirmation tokens: 32 letters and digits, kept for 30 minutes. */
	const TOKEN_RE  = '/\A[A-Za-z0-9]{32}\z/';
	const TOKEN_TTL = 1800;

	/** Result of a failed reserve POST in this request: [ item_id, errors[], values[] ]. */
	private static $state = null;

	/** Result of a failed attend POST in this request: [ event_id, errors[], values[] ]. */
	private static $attend_state = null;

	public static function init() {
		add_shortcode( self::SHORTCODE, array( __CLASS__, 'shortcode' ) );
		add_action( 'template_redirect', array( __CLASS__, 'handle' ) );
	}

	/** Can the current visitor reserve (the "require login" setting)? */
	public static function may_reserve() {
		return WPEL_Access::may_sign_up();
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

	/** Link to a campaign's Sign up to Attend form on this page. */
	public static function attend_url( $event_id, $page = '' ) {
		$page = '' !== (string) $page ? (string) $page : self::page_url();
		return add_query_arg( self::ATTEND_ARG, (int) $event_id, $page ) . '#wpel-attend';
	}

	/**
	 * Print the consent checkbox. Two sentences: what the details are for, and
	 * that the visitor has read and agreed to the privacy policy, linked to the
	 * site's Privacy Policy page (Settings > Privacy) when one is published.
	 *
	 * @param string $purpose First sentence (plain text, escaped here).
	 */
	public static function consent_field( $purpose ) {
		$url    = function_exists( 'get_privacy_policy_url' ) ? (string) get_privacy_policy_url() : '';
		$policy = esc_html__( 'privacy policy', 'wp-event-list' );
		if ( '' !== $url ) {
			$policy = '<a href="' . esc_url( $url ) . '" target="_blank" rel="noopener noreferrer">' . $policy . '<span class="screen-reader-text"> ' . esc_html__( '(opens in a new tab)', 'wp-event-list' ) . '</span></a>';
		}
		echo '<p class="wpel-field wpel-consent"><label><input type="checkbox" name="wpel_consent" value="1" required> ';
		echo esc_html( (string) $purpose ) . ' ';
		/* translators: %s: the words "privacy policy", linked to the site's Privacy Policy page when there is one */
		echo wp_kses( sprintf( __( 'I have read and agreed to the %s.', 'wp-event-list' ), $policy ), array( 'a' => array( 'href' => true, 'target' => true, 'rel' => true ), 'span' => array( 'class' => true ) ) );
		echo '</label></p>';
	}

	/* ---------------------------------------------------------------------
	 * POST handler.
	 * ------------------------------------------------------------------ */

	public static function handle() {
		if ( '' !== WPEL_Util::get( 'wpel_done' ) || '' !== WPEL_Util::get( 'wpel_item' ) || '' !== WPEL_Util::get( self::ATTEND_ARG ) || '' !== WPEL_Util::get( self::ATTEND_DONE_ARG ) ) {
			// Pages that show a form or someone's confirmation: never cache them, and
			// never send the confirmation token on to other sites in a Referer header.
			nocache_headers();
			if ( ! headers_sent() ) {
				header( 'Referrer-Policy: no-referrer' );
			}
		}
		if ( ! WPEL_Util::is_post() ) {
			return;
		}
		$action = WPEL_Util::post( 'wpel_action' );
		if ( 'attend' === $action ) {
			self::handle_attend();
			return;
		}
		if ( 'reserve' !== $action ) {
			return;
		}
		$item_id = WPEL_Util::id( WPEL_Util::post( 'wpel_item' ) );
		$errors  = array();
		$values  = array(
			'qty'         => '',
			'name'        => '',
			'email'       => '',
			'phone'       => '',
			'also_attend' => '',
			'party'       => '',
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
		// was shown by this site 3 seconds to 1 hour ago. One generic message for
		// both, so a bot is not told which check it tripped; the check is logged.
		if ( ! self::bot_checks_pass( 'reserve', $item_id ) ) {
			$fail( array( self::bot_message( 'reserve' ) ) );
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
			WPEL_Audit::log_capped( 'captcha_refused', 'item', $item_id, 'Refused a reserve submission: CAPTCHA check failed' );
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

		// "I'm also attending" (1.3.2). Only the exact string "1" ticks it; the
		// number of people is read only when it is ticked, with the same hardened
		// parser as Sign up to Attend, and only if the campaign offers attending.
		$also  = WPEL_Input::consent( WPEL_Util::post( 'wpel_also_attend' ) );
		$party = 0;
		$pcheck = null;
		if ( $also ) {
			$a_reason = WPEL_Attendees::closed_reason( $event );
			if ( '' !== $a_reason ) {
				$errors[] = $a_reason;
			} else {
				$cap    = WPEL_Attendees::party_max( $event );
				$pcheck = WPEL_Qty::check_reserve( WPEL_Util::post( 'wpel_party' ), $cap, $cap );
				if ( WPEL_Qty::OK === $pcheck['error'] ) {
					$party = (int) $pcheck['qty'];
				} else {
					/* translators: %s: largest number of people allowed */
					$errors[] = sprintf( __( 'Number of people attending must be a whole number from 1 to %s.', 'wp-event-list' ), number_format_i18n( $cap ) );
				}
			}
		}

		$values = array(
			'qty'         => $check['qty'] ? (string) $check['qty'] : '',
			'name'        => $name,
			'email'       => $email,
			'phone'       => $phone,
			'also_attend' => $also ? '1' : '',
			'party'       => ( $pcheck && $pcheck['qty'] ) ? (string) $pcheck['qty'] : '',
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
			WPEL_Audit::log_capped( 'rate_limited', 'item', $item_id, 'Refused a reserve submission: hourly limit reached' );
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
			),
			$party
		);
		if ( is_wp_error( $result ) ) {
			self::log_duplicate( $result, 'reserve', $item_id );
			WPEL_Audit::log_failure( $result, 'reserve', 'item', $item_id );
			$values['qty'] = '';
			$fail( $result->get_error_messages() );
			return;
		}

		// 1.8.2: same visitor, same item (or event), new details: flag it, never block.
		WPEL_Duplicates::note_signup( 'reserve', $item_id, (int) $result['id'] );
		if ( ! empty( $result['attendee_id'] ) ) {
			WPEL_Duplicates::note_signup( 'attend', (int) $item->event_id, (int) $result['attendee_id'] );
		}

		$token = wp_generate_password( 32, false, false );
		set_transient( 'wpel_conf_' . $token, (int) $result['id'], self::TOKEN_TTL );
		if ( ! empty( $result['attendee_id'] ) ) {
			set_transient( 'wpel_conf_att_' . $token, (int) $result['attendee_id'], self::TOKEN_TTL );
		}
		wp_safe_redirect( add_query_arg( 'wpel_done', $token, self::page_url() ) . '#wpel-confirm' );
		exit;
	}

	/**
	 * Sign up to Attend POST. The same checks as a reservation, in the same
	 * order: nonce bound to the campaign, login setting, honeypot, signed time
	 * stamp bound to the campaign and the form kind, CAPTCHA filter, sign-up
	 * window, field validation, rate limit, then one conditional insert.
	 */
	private static function handle_attend() {
		$event_id = WPEL_Util::id( WPEL_Util::post( 'wpel_event' ) );
		$values   = array(
			'party' => '',
			'name'  => '',
			'email' => '',
			'phone' => '',
		);
		$fail     = function ( array $errs ) use ( &$event_id, &$values ) {
			self::$attend_state = array( $event_id, $errs, $values );
		};

		$nonce = WPEL_Util::post( '_wpel_nonce' );
		if ( ! $event_id || ! is_string( $nonce ) || ! wp_verify_nonce( $nonce, 'wpel_attend_' . $event_id ) ) {
			$fail( array( __( 'This form has expired. Please reload the page and try again.', 'wp-event-list' ) ) );
			return;
		}
		if ( ! self::may_reserve() ) {
			$fail( array( __( 'Please log in to sign up.', 'wp-event-list' ) ) );
			return;
		}
		if ( ! self::bot_checks_pass( 'attend', $event_id ) ) {
			$fail( array( self::bot_message( 'attend' ) ) );
			return;
		}
		/**
		 * Lets a CAPTCHA plugin veto a Sign up to Attend. Return true to allow, or a
		 * WP_Error whose message is shown. Pair it with wpel_attend_form_fields.
		 *
		 * @param true|WP_Error $ok       Result so far.
		 * @param int           $event_id Campaign.
		 */
		$captcha = apply_filters( 'wpel_attend_verify', true, $event_id );
		if ( true !== $captcha ) {
			WPEL_Audit::log_capped( 'captcha_refused', 'event', $event_id, 'Refused a attend submission: CAPTCHA check failed' );
			$fail( is_wp_error( $captcha ) ? $captcha->get_error_messages() : array( __( 'Your sign-up could not be submitted.', 'wp-event-list' ) ) );
			return;
		}

		$event  = WPEL_Data::event( $event_id );
		$reason = WPEL_Attendees::closed_reason( $event );
		if ( '' !== $reason ) {
			$fail( array( $reason ) );
			return;
		}

		$errors    = array();
		$cap       = WPEL_Attendees::party_max( $event );
		$req_email = (bool) WPEL_Settings::get( 'require_email' );
		$req_phone = (bool) WPEL_Settings::get( 'require_phone' );
		list( $name, $e_name )   = WPEL_Input::name( WPEL_Util::post( 'wpel_name' ) );
		list( $email, $e_email ) = WPEL_Input::email( WPEL_Util::post( 'wpel_email' ), $req_email );
		list( $phone, $e_phone ) = WPEL_Input::phone( WPEL_Util::post( 'wpel_phone' ), $req_phone );
		// Same hardened parser as a reservation quantity: 1-7 ASCII digits, then 1..cap.
		$check = WPEL_Qty::check_reserve( WPEL_Util::post( 'wpel_party' ), $cap, $cap );

		$values = array(
			'party' => $check['qty'] ? (string) $check['qty'] : '',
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
			/* translators: %s: largest number of people allowed */
			$errors[] = sprintf( __( 'Number of people must be a whole number from 1 to %s.', 'wp-event-list' ), number_format_i18n( $cap ) );
		}
		if ( ! WPEL_Input::consent( WPEL_Util::post( 'wpel_consent' ) ) ) {
			$errors[] = __( 'Please tick the box to agree to submit your details.', 'wp-event-list' );
		}
		if ( $errors ) {
			$fail( $errors );
			return;
		}

		if ( WPEL_Util::rate_limited( 'attend', (int) WPEL_Settings::get( 'rate_limit' ), HOUR_IN_SECONDS ) ) {
			WPEL_Audit::log_capped( 'rate_limited', 'event', $event_id, 'Refused a attend submission: hourly limit reached' );
			$fail( array( __( 'Too many sign-ups from this connection. Please try again later or contact the organisers.', 'wp-event-list' ) ) );
			return;
		}

		$result = WPEL_Attendees::sign_up(
			$event_id,
			$check['qty'],
			array(
				'name'  => $name,
				'email' => $email,
				'phone' => $phone,
			)
		);
		if ( is_wp_error( $result ) ) {
			self::log_duplicate( $result, 'attend', $event_id );
			WPEL_Audit::log_failure( $result, 'attend', 'event', $event_id );
			$fail( $result->get_error_messages() );
			return;
		}

		WPEL_Duplicates::note_signup( 'attend', $event_id, (int) $result['id'] ); // 1.8.2: flag, never block.

		$token = wp_generate_password( 32, false, false );
		set_transient( 'wpel_aconf_' . $token, (int) $result['id'], self::TOKEN_TTL );
		wp_safe_redirect( add_query_arg( self::ATTEND_DONE_ARG, $token, self::page_url() ) . '#wpel-confirm' );
		exit;
	}

	/** Most bot-check log entries written per visitor per hour, so a flood cannot fill the log. */
	const BOT_LOG_LIMIT = 10;

	/**
	 * Run the honeypot and time stamp checks for one public form, and log a
	 * failure. The log entry holds only fixed text (form kind and check name)
	 * and the record id: never the submitted values, the IP address or any
	 * personal data.
	 *
	 * @param string $form 'reserve' or 'attend' (fixed by the caller, never from the request).
	 * @param int    $id   Item id (reserve) or campaign id (attend), already validated.
	 * @return bool True when both checks pass.
	 */
	private static function bot_checks_pass( $form, $id ) {
		$form    = 'attend' === $form ? 'attend' : 'reserve';
		$tripped = WPEL_Input::bot_check(
			WPEL_Util::post( 'wpel_website', null ),
			WPEL_Util::post( 'wpel_ts', null ),
			(int) $id,
			time(),
			'attend' === $form ? 'attend' : ''
		);
		if ( '' === $tripped ) {
			return true;
		}
		if ( ! WPEL_Util::rate_limited( 'botlog', self::BOT_LOG_LIMIT, HOUR_IN_SECONDS ) ) {
			$check = 'honeypot' === $tripped ? 'honeypot' : 'time';
			WPEL_Audit::log( 'bot_blocked', 'attend' === $form ? 'event' : 'item', (int) $id, 'Blocked a ' . $form . ' submission: ' . $check . ' check failed.' );
		}
		return false;
	}

	/**
	 * Log a refused duplicate sign-up (1.6.0): fixed text and the record id
	 * only, never the submitted name, email, phone or IP address. Shares the
	 * per-visitor cap with the bot log, so repeated probing cannot fill the log.
	 *
	 * @param WP_Error $err  Error returned by the data layer.
	 * @param string   $form 'reserve' or 'attend' (fixed by the caller).
	 * @param int      $id   Item id (reserve) or campaign id (attend).
	 */
	private static function log_duplicate( $err, $form, $id ) {
		if ( ! is_wp_error( $err ) || WPEL_Duplicates::ERROR_CODE !== $err->get_error_code() ) {
			return;
		}
		if ( WPEL_Util::rate_limited( 'botlog', self::BOT_LOG_LIMIT, HOUR_IN_SECONDS ) ) {
			return;
		}
		$form = 'attend' === $form ? 'attend' : 'reserve';
		WPEL_Audit::log( 'duplicate_blocked', 'attend' === $form ? 'event' : 'item', (int) $id, 'Blocked a duplicate ' . $form . ' submission.' );
	}

	/** The one message a visitor sees when any bot check fails. */
	private static function bot_message( $form ) {
		return 'attend' === $form
			? __( 'Your sign-up could not be submitted. Please fill in the form again and press Submit.', 'wp-event-list' )
			: __( 'Your reservation could not be submitted. Please fill in the form again and press Submit.', 'wp-event-list' );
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
		// 1.6.0: one click sends a form once (the server still refuses duplicates on its own).
		wp_enqueue_script( 'wpel-public', WPEL_URL . 'assets/public.js', array(), WPEL_VERSION, true );

		ob_start();
		echo '<div class="wpel">';

		$token = WPEL_Util::get( 'wpel_done' );
		if ( is_string( $token ) && preg_match( self::TOKEN_RE, $token ) ) {
			$rid = get_transient( 'wpel_conf_' . $token );
			$res = $rid ? WPEL_Reservations::get( (int) $rid ) : null;
			if ( $res ) {
				$wpel_res  = $res;
				// "I'm also attending": the sign-up saved with this reservation, if any,
				// shown only when it belongs to the same campaign.
				$aid       = get_transient( 'wpel_conf_att_' . $token );
				$att       = $aid ? WPEL_Attendees::get( (int) $aid ) : null;
				$wpel_att  = ( $att && (int) $att->event_id === (int) $res->event_id ) ? $att : null;
				$wpel_back = $event_id ? self::page_url() : self::campaign_url( (int) $res->event_id );
				include WPEL_DIR . 'public/views/confirm.php';
				echo '</div>';
				return ob_get_clean();
			}
		}

		$atoken = WPEL_Util::get( self::ATTEND_DONE_ARG );
		if ( is_string( $atoken ) && preg_match( self::TOKEN_RE, $atoken ) ) {
			$aid = get_transient( 'wpel_aconf_' . $atoken );
			$att = $aid ? WPEL_Attendees::get( (int) $aid ) : null;
			if ( $att ) {
				$wpel_att  = $att;
				$wpel_back = $event_id ? self::page_url() : self::campaign_url( (int) $att->event_id );
				include WPEL_DIR . 'public/views/attend-confirm.php';
				echo '</div>';
				return ob_get_clean();
			}
		}

		$attend_raw     = WPEL_Util::get( self::ATTEND_ARG );
		$attend_id      = self::$attend_state ? (int) self::$attend_state[0] : WPEL_Util::id( $attend_raw );
		$attend_missing = ( '' !== $attend_raw && null !== $attend_raw ) || $attend_id; // Cleared below when the form is shown.
		if ( $attend_id ) {
			// Only a campaign the public list shows (open, not finished), and inside a fixed shortcode's campaign.
			$listed = WPEL_Data::public_events( $attend_id );
			$event  = $listed ? $listed[0] : null;
			if ( $event && WPEL_Attendees::enabled( $event ) && ( ! $event_id || (int) $event->id === $event_id ) ) {
				$wpel_event  = $event;
				$wpel_state  = self::$attend_state;
				$wpel_back   = $event_id ? self::page_url() : self::campaign_url( (int) $event->id );
				$wpel_reason = WPEL_Attendees::closed_reason( $event );
				$wpel_open   = '' === $wpel_reason;
				$wpel_cap    = WPEL_Attendees::party_max( $event );
				$wpel_may    = self::may_reserve();
				include WPEL_DIR . 'public/views/attend.php';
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
				$wpel_attend = '' === WPEL_Attendees::closed_reason( $event );
				$wpel_cap    = WPEL_Attendees::party_max( $event );
				include WPEL_DIR . 'public/views/reserve.php';
				echo '</div>';
				return ob_get_clean();
			}
		}

		$wpel_page   = self::page_url();
		$wpel_may    = self::may_reserve();
		$wpel_back   = '';
		$wpel_notice = $attend_missing ? __( 'Sign up to Attend is not available for that event. It may have finished or been closed.', 'wp-event-list' ) : '';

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
