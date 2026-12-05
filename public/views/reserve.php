<?php
/**
 * Reservation form for one item. Every value is escaped here.
 *
 * Variables: $wpel_item, $wpel_event, $wpel_state (null or [ item_id, errors, values ]),
 * $wpel_back (list URL), $wpel_open (sign-ups open), $wpel_reason (why not, or ''),
 * $wpel_limit (most one reservation may take now), $wpel_may (visitor may reserve),
 * $wpel_attend (the campaign offers Sign up to Attend now), $wpel_cap (most people per sign-up).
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
?>
<div id="wpel-reserve" class="wpel-reserve">
	<p><a href="<?php echo esc_url( $wpel_back ); ?>">&larr; <?php esc_html_e( 'Back to the list', 'wp-event-list' ); ?></a></p>

	<h2><?php esc_html_e( 'Sign up to bring an item', 'wp-event-list' ); ?></h2>
	<div class="wpel-panel">
		<p><strong><?php echo esc_html( $wpel_event->title ); ?></strong> &middot; <?php echo esc_html( WPEL_Util::fmt_datetime( $wpel_event->event_start ) ); ?>
			<?php if ( '' !== (string) $wpel_event->location ) : ?>
				&middot; <?php echo esc_html( $wpel_event->location ); ?>
			<?php endif; ?>
		</p>
		<div class="wpel-reserve-item">
			<?php if ( '' !== (string) $wpel_item->image_url ) : ?>
				<img src="<?php echo esc_url( $wpel_item->image_url, array( 'https' ) ); ?>" alt="" width="96" height="96" loading="lazy" decoding="async" referrerpolicy="no-referrer">
			<?php endif; ?>
			<div>
				<p class="wpel-name"><strong><?php echo esc_html( $wpel_item->name ); ?></strong></p>
				<?php if ( '' !== (string) $wpel_item->description ) : ?>
					<p><?php echo esc_html( $wpel_item->description ); ?></p>
				<?php endif; ?>
				<p>
					<?php
					/* translators: 1: still needed, 2: total needed */
					echo esc_html( sprintf( __( 'Still needed: %1$s of %2$s', 'wp-event-list' ), number_format_i18n( WPEL_Data::remaining( $wpel_item ) ), number_format_i18n( (int) $wpel_item->qty_needed ) ) );
					?>
				</p>
			</div>
		</div>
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
	<?php elseif ( $wpel_limit < 1 ) : ?>
		<div class="wpel-empty" role="status"><?php esc_html_e( 'This item is All Reserved. Thank you!', 'wp-event-list' ); ?></div>
	<?php elseif ( ! $wpel_may ) : ?>
		<p class="wpel-login"><?php esc_html_e( 'Please log in to reserve items.', 'wp-event-list' ); ?>
			<a href="<?php echo esc_url( wp_login_url( add_query_arg( 'wpel_item', (int) $wpel_item->id, $wpel_back ) ) ); ?>"><?php esc_html_e( 'Log in', 'wp-event-list' ); ?></a></p>
	<?php else : ?>
		<form method="post" action="<?php echo esc_url( add_query_arg( 'wpel_item', (int) $wpel_item->id, $wpel_back ) . '#wpel-reserve' ); ?>" class="wpel-form" novalidate>
			<?php wp_nonce_field( 'wpel_reserve_' . (int) $wpel_item->id, '_wpel_nonce', false ); ?>
			<input type="hidden" name="wpel_action" value="reserve">
			<input type="hidden" name="wpel_item" value="<?php echo esc_attr( (int) $wpel_item->id ); ?>">

			<p class="wpel-field">
				<label for="wpel-qty"><?php esc_html_e( 'Quantity', 'wp-event-list' ); ?> <span class="required" aria-hidden="true">*</span></label>
				<input type="number" id="wpel-qty" name="wpel_qty" required min="1" max="<?php echo esc_attr( $wpel_limit ); ?>" step="1" inputmode="numeric" pattern="[0-9]*" maxlength="7" value="<?php echo esc_attr( $wpel_val( 'qty', '1' ) ); ?>">
				<span class="description">
					<?php
					/* translators: %s: largest quantity allowed */
					echo esc_html( sprintf( __( 'From 1 to %s.', 'wp-event-list' ), number_format_i18n( $wpel_limit ) ) );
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
			<?php if ( $wpel_attend ) : ?>
				<fieldset class="wpel-also-attend">
					<legend class="screen-reader-text"><?php esc_html_e( 'Attending the event', 'wp-event-list' ); ?></legend>
					<p class="wpel-field wpel-check">
						<label><input type="checkbox" id="wpel-also-attend" name="wpel_also_attend" value="1" <?php checked( '1', $wpel_val( 'also_attend' ) ); ?>> <?php esc_html_e( "I'm also attending this event", 'wp-event-list' ); ?></label>
					</p>
					<p class="wpel-field wpel-party">
						<label for="wpel-party"><?php esc_html_e( 'Number of people attending', 'wp-event-list' ); ?></label>
						<?php if ( $wpel_cap <= 50 ) : ?>
							<?php $wpel_psel = (int) $wpel_val( 'party', '1' ); ?>
							<select id="wpel-party" name="wpel_party">
								<?php for ( $wpel_n = 1; $wpel_n <= $wpel_cap; $wpel_n++ ) : ?>
									<option value="<?php echo esc_attr( $wpel_n ); ?>" <?php selected( $wpel_psel, $wpel_n ); ?>><?php echo esc_html( number_format_i18n( $wpel_n ) ); ?></option>
								<?php endfor; ?>
							</select>
						<?php else : ?>
							<input type="number" id="wpel-party" name="wpel_party" min="1" max="<?php echo esc_attr( $wpel_cap ); ?>" step="1" inputmode="numeric" pattern="[0-9]*" maxlength="4" value="<?php echo esc_attr( $wpel_val( 'party', '1' ) ); ?>">
						<?php endif; ?>
						<span class="description">
							<?php
							/* translators: %s: largest number of people allowed */
							echo esc_html( sprintf( __( 'Including yourself, up to %s. Counted only when the box above is ticked.', 'wp-event-list' ), number_format_i18n( $wpel_cap ) ) );
							?>
						</span>
					</p>
				</fieldset>
			<?php endif; ?>
			<p class="wpel-hp" aria-hidden="true">
				<label for="wpel-website"><?php esc_html_e( 'Leave this field empty', 'wp-event-list' ); ?></label>
				<input type="text" id="wpel-website" name="wpel_website" value="" tabindex="-1" autocomplete="off">
			</p>
			<input type="hidden" name="wpel_ts" value="<?php echo esc_attr( WPEL_Input::time_token( time(), (int) $wpel_item->id ) ); ?>">
			<?php
			/**
			 * Print extra fields before the consent box, e.g. a CAPTCHA widget
			 * (verify it with the wpel_reserve_verify filter).
			 *
			 * @param object $wpel_item Item being reserved.
			 */
			do_action( 'wpel_reserve_form_fields', $wpel_item );
			?>
			<?php WPEL_Public::consent_field( __( 'I agree to submit this information so the organisers can contact me about this reservation.', 'wp-event-list' ) ); ?>
			<p><button type="submit" class="wpel-btn wpel-btn-primary"><?php esc_html_e( 'Submit', 'wp-event-list' ); ?></button></p>
		</form>
	<?php endif; ?>
</div>
