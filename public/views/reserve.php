<?php
/**
 * Reservation form for one item. Every value is escaped here.
 *
 * Variables: $wpnl_item, $wpnl_event, $wpnl_state (null or [ item_id, errors, values ]),
 * $wpnl_back (list URL), $wpnl_open (sign-ups open), $wpnl_limit (most one reservation
 * may take now), $wpnl_may (visitor may reserve).
 *
 * @package WPNeedsList
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$wpnl_errors = $wpnl_state ? (array) $wpnl_state[1] : array();
$wpnl_vals   = $wpnl_state ? (array) $wpnl_state[2] : array();
$wpnl_user   = is_user_logged_in() ? wp_get_current_user() : null;
$wpnl_val    = function ( $key, $fallback = '' ) use ( $wpnl_vals ) {
	return isset( $wpnl_vals[ $key ] ) && '' !== $wpnl_vals[ $key ] ? (string) $wpnl_vals[ $key ] : (string) $fallback;
};
$wpnl_req_e  = (bool) WPNL_Settings::get( 'require_email' );
$wpnl_req_p  = (bool) WPNL_Settings::get( 'require_phone' );
?>
<div id="wpnl-reserve" class="wpnl-reserve">
	<p><a href="<?php echo esc_url( $wpnl_back ); ?>">&larr; <?php esc_html_e( 'Back to the list', 'wp-needs-list' ); ?></a></p>

	<h2><?php esc_html_e( 'Reserve an item', 'wp-needs-list' ); ?></h2>
	<div class="wpnl-panel">
		<?php if ( ! empty( $wpnl_event->campaign_name ) ) : ?>
			<p class="wpnl-campaign"><?php echo esc_html( $wpnl_event->campaign_name ); ?></p>
		<?php endif; ?>
		<p><strong><?php echo esc_html( $wpnl_event->title ); ?></strong> &middot; <?php echo esc_html( WPNL_Util::fmt_datetime( $wpnl_event->event_start ) ); ?></p>
		<div class="wpnl-reserve-item">
			<?php if ( '' !== (string) $wpnl_item->image_url ) : ?>
				<img src="<?php echo esc_url( $wpnl_item->image_url, array( 'https' ) ); ?>" alt="" width="96" height="96" loading="lazy" decoding="async" referrerpolicy="no-referrer">
			<?php endif; ?>
			<div>
				<p class="wpnl-name"><strong><?php echo esc_html( $wpnl_item->name ); ?></strong></p>
				<?php if ( '' !== (string) $wpnl_item->description ) : ?>
					<p><?php echo esc_html( $wpnl_item->description ); ?></p>
				<?php endif; ?>
				<p>
					<?php
					/* translators: 1: still needed, 2: total needed */
					echo esc_html( sprintf( __( 'Still needed: %1$s of %2$s', 'wp-needs-list' ), number_format_i18n( WPNL_Data::remaining( $wpnl_item ) ), number_format_i18n( (int) $wpnl_item->qty_needed ) ) );
					?>
				</p>
			</div>
		</div>
	</div>

	<?php if ( $wpnl_errors ) : ?>
		<div class="wpnl-notice wpnl-notice-error" role="alert">
			<p><?php esc_html_e( 'Please correct the following:', 'wp-needs-list' ); ?></p>
			<ul>
				<?php foreach ( $wpnl_errors as $wpnl_err ) : ?>
					<li><?php echo esc_html( (string) $wpnl_err ); ?></li>
				<?php endforeach; ?>
			</ul>
		</div>
	<?php endif; ?>

	<?php if ( ! $wpnl_open ) : ?>
		<div class="wpnl-empty" role="status"><?php esc_html_e( 'Sign-ups for this event are closed.', 'wp-needs-list' ); ?></div>
	<?php elseif ( $wpnl_limit < 1 ) : ?>
		<div class="wpnl-empty" role="status"><?php esc_html_e( 'This item is All Reserved. Thank you!', 'wp-needs-list' ); ?></div>
	<?php elseif ( ! $wpnl_may ) : ?>
		<p class="wpnl-login"><?php esc_html_e( 'Please log in to reserve items.', 'wp-needs-list' ); ?>
			<a href="<?php echo esc_url( wp_login_url( add_query_arg( 'wpnl_item', (int) $wpnl_item->id, $wpnl_back ) ) ); ?>"><?php esc_html_e( 'Log in', 'wp-needs-list' ); ?></a></p>
	<?php else : ?>
		<form method="post" action="<?php echo esc_url( add_query_arg( 'wpnl_item', (int) $wpnl_item->id, $wpnl_back ) . '#wpnl-reserve' ); ?>" class="wpnl-form" novalidate>
			<?php wp_nonce_field( 'wpnl_reserve_' . (int) $wpnl_item->id, '_wpnl_nonce', false ); ?>
			<input type="hidden" name="wpnl_action" value="reserve">
			<input type="hidden" name="wpnl_item" value="<?php echo esc_attr( (int) $wpnl_item->id ); ?>">

			<p class="wpnl-field">
				<label for="wpnl-qty"><?php esc_html_e( 'Quantity', 'wp-needs-list' ); ?> <span class="required" aria-hidden="true">*</span></label>
				<input type="number" id="wpnl-qty" name="wpnl_qty" required min="1" max="<?php echo esc_attr( $wpnl_limit ); ?>" step="1" inputmode="numeric" pattern="[0-9]*" maxlength="7" value="<?php echo esc_attr( $wpnl_val( 'qty', '1' ) ); ?>">
				<span class="description">
					<?php
					/* translators: %s: largest quantity allowed */
					echo esc_html( sprintf( __( 'From 1 to %s.', 'wp-needs-list' ), number_format_i18n( $wpnl_limit ) ) );
					?>
				</span>
			</p>
			<p class="wpnl-field">
				<label for="wpnl-name"><?php esc_html_e( 'Name', 'wp-needs-list' ); ?> <span class="required" aria-hidden="true">*</span></label>
				<input type="text" id="wpnl-name" name="wpnl_name" required maxlength="<?php echo esc_attr( WPNL_Input::NAME_MAX ); ?>" autocomplete="name" value="<?php echo esc_attr( $wpnl_val( 'name', $wpnl_user ? $wpnl_user->display_name : '' ) ); ?>">
			</p>
			<p class="wpnl-field">
				<label for="wpnl-email"><?php esc_html_e( 'Email address', 'wp-needs-list' ); ?><?php if ( $wpnl_req_e ) : ?> <span class="required" aria-hidden="true">*</span><?php endif; ?></label>
				<input type="email" id="wpnl-email" name="wpnl_email" <?php echo $wpnl_req_e ? 'required' : ''; ?> maxlength="<?php echo esc_attr( WPNL_Input::EMAIL_MAX ); ?>" autocomplete="email" value="<?php echo esc_attr( $wpnl_val( 'email', $wpnl_user ? $wpnl_user->user_email : '' ) ); ?>">
			</p>
			<p class="wpnl-field">
				<label for="wpnl-phone"><?php esc_html_e( 'Phone number', 'wp-needs-list' ); ?><?php if ( $wpnl_req_p ) : ?> <span class="required" aria-hidden="true">*</span><?php endif; ?></label>
				<input type="tel" id="wpnl-phone" name="wpnl_phone" <?php echo $wpnl_req_p ? 'required' : ''; ?> maxlength="<?php echo esc_attr( WPNL_Input::PHONE_MAX ); ?>" autocomplete="tel" value="<?php echo esc_attr( $wpnl_val( 'phone' ) ); ?>">
			</p>
			<p class="wpnl-hp" aria-hidden="true">
				<label for="wpnl-website"><?php esc_html_e( 'Leave this field empty', 'wp-needs-list' ); ?></label>
				<input type="text" id="wpnl-website" name="wpnl_website" value="" tabindex="-1" autocomplete="off">
			</p>
			<input type="hidden" name="wpnl_ts" value="<?php echo esc_attr( WPNL_Input::time_token( time(), (int) $wpnl_item->id ) ); ?>">
			<?php
			/**
			 * Print extra fields before the consent box, e.g. a CAPTCHA widget
			 * (verify it with the wpnl_reserve_verify filter).
			 *
			 * @param object $wpnl_item Item being reserved.
			 */
			do_action( 'wpnl_reserve_form_fields', $wpnl_item );
			?>
			<p class="wpnl-field wpnl-consent">
				<label><input type="checkbox" name="wpnl_consent" value="1" required>
					<?php esc_html_e( 'I agree to submit this information so the organisers can contact me about this reservation.', 'wp-needs-list' ); ?></label>
			</p>
			<p><button type="submit" class="wpnl-btn wpnl-btn-primary"><?php esc_html_e( 'Submit', 'wp-needs-list' ); ?></button></p>
		</form>
	<?php endif; ?>
</div>
