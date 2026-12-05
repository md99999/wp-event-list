<?php
/**
 * Campaign list: each open campaign (date, time, place, details) with its numbered items. Every value is escaped here.
 *
 * Variables: $wpel_events (rows), $wpel_page (this page's URL), $wpel_may (may reserve),
 * $wpel_back (link back to the summary list, or '' for none).
 *
 * @package WPEventList
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$wpel_empty_msg = (string) WPEL_Settings::get( 'empty_message' );

if ( ! $wpel_events ) :
	?>
	<div class="wpel-empty" role="status"><?php echo esc_html( (string) WPEL_Settings::get( 'none_message' ) ); ?></div>
	<?php
	return;
endif;

if ( ! empty( $wpel_back ) ) :
	?>
	<p class="wpel-back"><a href="<?php echo esc_url( $wpel_back ); ?>">&larr; <?php esc_html_e( 'All events', 'wp-event-list' ); ?></a></p>
	<?php
endif;

foreach ( $wpel_events as $wpel_ev ) :
	$wpel_window = WPEL_Data::window( $wpel_ev );
	$wpel_items  = 'open' === $wpel_window ? WPEL_Data::items( $wpel_ev->id ) : array();
	$wpel_rsvp   = WPEL_Attendees::enabled( $wpel_ev );
	$wpel_only   = $wpel_rsvp && 'open' === $wpel_window && ! $wpel_items; // Attend-only campaign.
	$wpel_left   = 0;
	foreach ( $wpel_items as $wpel_it ) {
		$wpel_left += WPEL_Data::remaining( $wpel_it );
	}
	?>
	<section class="wpel-event" aria-labelledby="wpel-event-<?php echo esc_attr( (int) $wpel_ev->id ); ?>">
		<?php if ( '' !== (string) $wpel_ev->image_url ) : ?>
			<p class="wpel-campaign-image">
				<a href="<?php echo esc_url( $wpel_ev->image_url, array( 'https' ) ); ?>" target="_blank" rel="noopener noreferrer" referrerpolicy="no-referrer">
					<img src="<?php echo esc_url( $wpel_ev->image_url, array( 'https' ) ); ?>" alt="<?php echo esc_attr( $wpel_ev->title ); ?>" width="160" loading="lazy" decoding="async" referrerpolicy="no-referrer">
					<span class="wpel-image-hint"><?php esc_html_e( 'View larger', 'wp-event-list' ); ?><span class="screen-reader-text"> <?php esc_html_e( '(opens in a new tab)', 'wp-event-list' ); ?></span></span>
				</a>
			</p>
		<?php endif; ?>
		<h2 id="wpel-event-<?php echo esc_attr( (int) $wpel_ev->id ); ?>" class="wpel-event-title"><?php echo esc_html( $wpel_ev->title ); ?></h2>
		<p class="wpel-when">
			<span class="wpel-when-date"><?php echo esc_html( WPEL_Util::fmt_datetime( $wpel_ev->event_start ) ); ?></span>
			<?php if ( '' !== (string) $wpel_ev->location ) : ?>
				&middot; <span class="wpel-when-place"><?php echo esc_html( $wpel_ev->location ); ?></span>
			<?php endif; ?>
		</p>
		<?php if ( '' !== (string) $wpel_ev->description ) : ?>
			<div class="wpel-desc"><?php echo wp_kses_post( wpautop( esc_html( $wpel_ev->description ) ) ); ?></div>
		<?php endif; ?>
		<?php if ( '' !== (string) $wpel_ev->info_url ) : ?>
			<p class="wpel-details">
				<a href="<?php echo esc_url( $wpel_ev->info_url, array( 'https' ) ); ?>" target="_blank" rel="noopener noreferrer" referrerpolicy="no-referrer"><?php esc_html_e( 'Event Details', 'wp-event-list' ); ?><span class="screen-reader-text"> <?php esc_html_e( '(opens in a new tab)', 'wp-event-list' ); ?></span></a>
			</p>
		<?php endif; ?>
		<?php if ( 'open' === $wpel_window && ! empty( $wpel_ev->signup_close ) ) : ?>
			<p class="wpel-close">
				<?php
				/* translators: %s: date and time */
				echo esc_html( sprintf( __( 'Sign-ups close %s.', 'wp-event-list' ), WPEL_Util::fmt_datetime( $wpel_ev->signup_close ) ) );
				?>
			</p>
		<?php endif; ?>

		<?php if ( $wpel_rsvp && 'open' === $wpel_window ) : ?>
			<?php if ( $wpel_only || $wpel_left < 1 ) : ?>
				<?php // No item to sign up for (attend-only, or every item taken): the button is the only way to attend. ?>
				<p class="wpel-attend-action">
					<a class="wpel-btn wpel-btn-attend" href="<?php echo esc_url( WPEL_Public::attend_url( (int) $wpel_ev->id, $wpel_page ) ); ?>"><?php esc_html_e( 'Sign up to Attend', 'wp-event-list' ); ?><span class="screen-reader-text"> <?php echo esc_html( $wpel_ev->title ); ?></span></a>
				</p>
			<?php else : ?>
				<?php // Items to sign up for (1.4.0): attending is a tickbox on the item form, so no button here; a quiet link for people only attending. ?>
				<p class="wpel-attend-note description">
					<?php esc_html_e( 'Coming along? Tick "I\'m also attending" when you sign up for an item.', 'wp-event-list' ); ?>
					<a href="<?php echo esc_url( WPEL_Public::attend_url( (int) $wpel_ev->id, $wpel_page ) ); ?>"><?php esc_html_e( 'Only attending, not bringing anything?', 'wp-event-list' ); ?><span class="screen-reader-text"> <?php echo esc_html( $wpel_ev->title ); ?></span></a>
				</p>
			<?php endif; ?>
		<?php endif; ?>

		<?php if ( 'open' !== $wpel_window ) : ?>
			<div class="wpel-empty wpel-window" role="status"><?php echo esc_html( WPEL_Data::closed_reason( $wpel_ev ) ); ?></div>
		<?php elseif ( $wpel_only ) : ?>
			<?php // Attend-only: nothing to reserve, so no table and no "all accounted for" message. ?>
		<?php elseif ( $wpel_left < 1 ) : ?>
			<div class="wpel-empty" role="status"><?php echo esc_html( $wpel_empty_msg ); ?></div>
		<?php else : ?>
			<?php if ( ! $wpel_may ) : ?>
				<p class="wpel-login"><?php esc_html_e( 'Please log in to reserve items.', 'wp-event-list' ); ?>
					<a href="<?php echo esc_url( wp_login_url( $wpel_page ) ); ?>"><?php esc_html_e( 'Log in', 'wp-event-list' ); ?></a></p>
			<?php endif; ?>
			<div class="wpel-scroll">
				<table class="wpel-table">
					<thead>
						<tr>
							<th scope="col">#</th>
							<th scope="col"><?php esc_html_e( 'Item', 'wp-event-list' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Description', 'wp-event-list' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Image', 'wp-event-list' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Qty needed', 'wp-event-list' ); ?></th>
							<th scope="col"><span class="screen-reader-text"><?php esc_html_e( 'Action', 'wp-event-list' ); ?></span></th>
						</tr>
					</thead>
					<tbody>
					<?php
					$wpel_n = 0;
					foreach ( $wpel_items as $wpel_it ) :
						++$wpel_n;
						$wpel_rem = WPEL_Data::remaining( $wpel_it );
						?>
						<tr class="<?php echo esc_attr( $wpel_rem < 1 ? 'wpel-full' : '' ); ?>">
							<td class="wpel-num"><?php echo esc_html( number_format_i18n( $wpel_n ) ); ?></td>
							<td class="wpel-name"><?php echo esc_html( $wpel_it->name ); ?></td>
							<td class="wpel-idesc"><?php echo esc_html( $wpel_it->description ); ?></td>
							<td class="wpel-img">
								<?php if ( '' !== (string) $wpel_it->image_url ) : ?>
									<img src="<?php echo esc_url( $wpel_it->image_url, array( 'https' ) ); ?>" alt="<?php echo esc_attr( $wpel_it->name ); ?>" width="64" height="64" loading="lazy" decoding="async" referrerpolicy="no-referrer">
								<?php endif; ?>
							</td>
							<td class="wpel-qty">
								<?php
								/* translators: 1: still needed, 2: total needed */
								echo esc_html( sprintf( __( '%1$s of %2$s', 'wp-event-list' ), number_format_i18n( $wpel_rem ), number_format_i18n( (int) $wpel_it->qty_needed ) ) );
								?>
							</td>
							<td class="wpel-action">
								<?php if ( $wpel_rem < 1 ) : ?>
									<button type="button" class="wpel-btn" disabled aria-disabled="true"><?php esc_html_e( 'All Reserved', 'wp-event-list' ); ?></button>
								<?php elseif ( $wpel_may ) : ?>
									<a class="wpel-btn wpel-btn-primary" href="<?php echo esc_url( add_query_arg( 'wpel_item', (int) $wpel_it->id, $wpel_page ) . '#wpel-reserve' ); ?>">
										<?php esc_html_e( 'Sign Up', 'wp-event-list' ); ?><span class="screen-reader-text"> <?php echo esc_html( $wpel_it->name ); ?></span>
									</a>
								<?php else : ?>
									<button type="button" class="wpel-btn" disabled aria-disabled="true"><?php esc_html_e( 'Sign Up', 'wp-event-list' ); ?></button>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			</div>
		<?php endif; ?>
	</section>
<?php endforeach; ?>
