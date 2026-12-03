<?php
/**
 * Sign up to Attend form for one campaign. Every value is escaped here.
 *
 * Variables: $wpel_event, $wpel_state (null or [ event_id, errors, values ]),
 * $wpel_back (campaign URL), $wpel_open (sign-ups open), $wpel_reason (why not, or ''),
 * $wpel_cap (most people one sign-up may bring), $wpel_may (visitor may sign up).
 *
 * @package WPEventList
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$wpel_errors = $wpel_state ? (array) $wpel_state[1] : array();
$wpel_vals   = $wpel_state ? (array) $wpel_state[2] : array();
$wpel_user   = is_user_logged_in() ? wp_get_current_user() : null;
$wpel_val    = function ( $key, $fallback = '' ) use ( $wpel_vals ) {
	return isset( $wpel_vals[ $key ] ) && '' !== $wpel_vals[ $key ] ? (string) $wpel_vals[ $key ] : (string) $fallback;
};
$wpel_req_e  = (bool) WPEL_Settings::get( 'require_email' );
$wpel_req_p  = (bool) WPEL_Settings::get( 'require_phone' );
$wpel_action = WPEL_Public::attend_url( (int) $wpel_event->id, $wpel_back );
?>
<div id="wpel-attend" class="wpel-reserve wpel-attend">
	<p><a href="<?php echo esc_url( $wpel_back ); ?>">&larr; <?php esc_html_e( 'Back to the event', 'wp-event-list' ); ?></a></p>

	<h2><?php esc_html_e( 'Sign up to Attend', 'wp-event-list' ); ?></h2>
	<div class="wpel-panel">
		<p><strong><?php echo esc_html( $wpel_event->title ); ?></strong> &middot; <?php echo esc_html( WPEL_Util::fmt_datetime( $wpel_event->event_start ) ); ?>
			<?php if ( '' !== (string) $wpel_event->location ) : ?>
				&middot; <?php echo esc_html( $wpel_event->location ); ?>
			<?php endif; ?>
		</p>
		<p><?php esc_html_e( 'Let the organisers know you are coming and how many people are in your party.', 'wp-event-list' ); ?></p>
	</div>

	<?php if ( $wpel_errors ) : ?>
		<div class="wpel-notice wpel-notice-error" role="alert">
			<p><?php esc_html_e( 'Please correct the following:', 'wp-event-list' ); ?></p>
			<ul>
				<?php foreach ( $wpel_errors as $wpel_err ) : ?>
					<li><?php echo esc_html( (string) $wpel_err ); ?></li>
				<?php endforeach; ?>
			</ul>
		</div>
	<?php endif; ?>

	<?php if ( ! $wpel_open ) : ?>
		<div class="wpel-empty" role="status"><?php echo esc_html( $wpel_reason ); ?></div>
	<?php elseif ( ! $wpel_may ) : ?>
		<p class="wpel-login"><?php esc_html_e( 'Please log in to sign up.', 'wp-event-list' ); ?>
			<a href="<?php echo esc_url( wp_login_url( $wpel_action ) ); ?>"><?php esc_html_e( 'Log in', 'wp-event-list' ); ?></a></p>
	<?php else : ?>
		<form method="post" action="<?php echo esc_url( $wpel_action ); ?>" class="wpel-form" novalidate>
			<?php wp_nonce_field( 'wpel_attend_' . (int) $wpel_event->id, '_wpel_nonce', false ); ?>
			<input type="hidden" name="wpel_action" value="attend">
			<input type="hidden" name="wpel_event" value="<?php echo esc_attr( (int) $wpel_event->id ); ?>">

			<p class="wpel-field">
				<label for="wpel-party"><?php esc_html_e( 'Number of people', 'wp-event-list' ); ?> <span class="required" aria-hidden="true">*</span></label>
				<input type="number" id="wpel-party" name="wpel_party" required min="1" max="<?php echo esc_attr( $wpel_cap ); ?>" step="1" inputmode="numeric" pattern="[0-9]*" maxlength="4" value="<?php echo esc_attr( $wpel_val( 'party', '1' ) ); ?>">
				<span class="description">
					<?php
					/* translators: %s: largest number of people allowed */
					echo esc_html( sprintf( __( 'Including yourself. From 1 to %s.', 'wp-event-list' ), number_format_i18n( $wpel_cap ) ) );
					?>
				</span>
			</p>
			<p class="wpel-field">
				<label for="wpel-name"><?php esc_html_e( 'Name', 'wp-event-list' ); ?> <span class="required" aria-hidden="true">*</span></label>
				<input type="text" id="wpel-name" name="wpel_name" required maxlength="<?php echo esc_attr( WPEL_Input::NAME_MAX ); ?>" autocomplete="name" value="<?php echo esc_attr( $wpel_val( 'name', $wpel_user ? $wpel_user->display_name : '' ) ); ?>">
			</p>
			<p class="wpel-field">
				<label for="wpel-email"><?php esc_html_e( 'Email address', 'wp-event-list' ); ?><?php if ( $wpel_req_e ) : ?> <span class="required" aria-hidden="true">*</span><?php endif; ?></label>
				<input type="email" id="wpel-email" name="wpel_email" <?php echo $wpel_req_e ? 'required' : ''; ?> maxlength="<?php echo esc_attr( WPEL_Input::EMAIL_MAX ); ?>" autocomplete="email" value="<?php echo esc_attr( $wpel_val( 'email', $wpel_user ? $wpel_user->user_email : '' ) ); ?>">
			</p>
			<p class="wpel-field">
				<label for="wpel-phone"><?php esc_html_e( 'Phone number', 'wp-event-list' ); ?><?php if ( $wpel_req_p ) : ?> <span class="required" aria-hidden="true">*</span><?php endif; ?></label>
				<input type="tel" id="wpel-phone" name="wpel_phone" <?php echo $wpel_req_p ? 'required' : ''; ?> maxlength="<?php echo esc_attr( WPEL_Input::PHONE_MAX ); ?>" autocomplete="tel" value="<?php echo esc_attr( $wpel_val( 'phone' ) ); ?>">
			</p>
			<p class="wpel-hp" aria-hidden="true">
				<label for="wpel-website"><?php esc_html_e( 'Leave this field empty', 'wp-event-list' ); ?></label>
				<input type="text" id="wpel-website" name="wpel_website" value="" tabindex="-1" autocomplete="off">
			</p>
			<input type="hidden" name="wpel_ts" value="<?php echo esc_attr( WPEL_Input::time_token( time(), (int) $wpel_event->id, 'attend' ) ); ?>">
			<?php
			/**
			 * Print extra fields before the consent box, e.g. a CAPTCHA widget
			 * (verify it with the wpel_attend_verify filter).
			 *
			 * @param object $wpel_event Campaign.
			 */
			do_action( 'wpel_attend_form_fields', $wpel_event );
			?>
			<?php WPEL_Public::consent_field( __( 'I agree to submit this information so the organisers can contact me about this event.', 'wp-event-list' ) ); ?>
			<p><button type="submit" class="wpel-btn wpel-btn-primary"><?php esc_html_e( 'Submit', 'wp-event-list' ); ?></button></p>
		</form>
	<?php endif; ?>
</div>
