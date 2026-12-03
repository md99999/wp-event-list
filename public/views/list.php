<?php
/**
 * Needs list: each open event with its numbered items. Every value is escaped here.
 *
 * Variables: $wpnl_events (rows), $wpnl_page (this page's URL), $wpnl_may (may reserve).
 *
 * @package WPNeedsList
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$wpnl_empty_msg = (string) WPNL_Settings::get( 'empty_message' );

if ( ! $wpnl_events ) :
	?>
	<div class="wpnl-empty" role="status"><?php echo esc_html( $wpnl_empty_msg ); ?></div>
	<?php
	return;
endif;

foreach ( $wpnl_events as $wpnl_ev ) :
	$wpnl_items = WPNL_Data::items( $wpnl_ev->id );
	$wpnl_left  = 0;
	foreach ( $wpnl_items as $wpnl_it ) {
		$wpnl_left += WPNL_Data::remaining( $wpnl_it );
	}
	?>
	<section class="wpnl-event" aria-labelledby="wpnl-event-<?php echo esc_attr( (int) $wpnl_ev->id ); ?>">
		<?php if ( ! empty( $wpnl_ev->campaign_name ) ) : ?>
			<p class="wpnl-campaign"><?php echo esc_html( $wpnl_ev->campaign_name ); ?></p>
		<?php endif; ?>
		<h2 id="wpnl-event-<?php echo esc_attr( (int) $wpnl_ev->id ); ?>" class="wpnl-event-title"><?php echo esc_html( $wpnl_ev->title ); ?></h2>
		<p class="wpnl-when">
			<?php echo esc_html( WPNL_Util::fmt_datetime( $wpnl_ev->event_start ) ); ?>
			<?php if ( '' !== (string) $wpnl_ev->location ) : ?>
				&middot; <?php echo esc_html( $wpnl_ev->location ); ?>
			<?php endif; ?>
		</p>
		<?php if ( ! empty( $wpnl_ev->signup_close ) ) : ?>
			<p class="wpnl-close">
				<?php
				/* translators: %s: date and time */
				echo esc_html( sprintf( __( 'Sign-ups close %s.', 'wp-needs-list' ), WPNL_Util::fmt_datetime( $wpnl_ev->signup_close ) ) );
				?>
			</p>
		<?php endif; ?>
		<?php if ( '' !== (string) $wpnl_ev->description ) : ?>
			<div class="wpnl-desc"><?php echo wp_kses_post( wpautop( esc_html( $wpnl_ev->description ) ) ); ?></div>
		<?php endif; ?>

		<?php if ( $wpnl_left < 1 ) : ?>
			<div class="wpnl-empty" role="status"><?php echo esc_html( $wpnl_empty_msg ); ?></div>
		<?php else : ?>
			<?php if ( ! $wpnl_may ) : ?>
				<p class="wpnl-login"><?php esc_html_e( 'Please log in to reserve items.', 'wp-needs-list' ); ?>
					<a href="<?php echo esc_url( wp_login_url( $wpnl_page ) ); ?>"><?php esc_html_e( 'Log in', 'wp-needs-list' ); ?></a></p>
			<?php endif; ?>
			<div class="wpnl-scroll">
				<table class="wpnl-table">
					<thead>
						<tr>
							<th scope="col">#</th>
							<th scope="col"><?php esc_html_e( 'Item', 'wp-needs-list' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Description', 'wp-needs-list' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Image', 'wp-needs-list' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Qty needed', 'wp-needs-list' ); ?></th>
							<th scope="col"><span class="screen-reader-text"><?php esc_html_e( 'Action', 'wp-needs-list' ); ?></span></th>
						</tr>
					</thead>
					<tbody>
					<?php
					$wpnl_n = 0;
					foreach ( $wpnl_items as $wpnl_it ) :
						++$wpnl_n;
						$wpnl_rem = WPNL_Data::remaining( $wpnl_it );
						?>
						<tr class="<?php echo esc_attr( $wpnl_rem < 1 ? 'wpnl-full' : '' ); ?>">
							<td class="wpnl-num"><?php echo esc_html( number_format_i18n( $wpnl_n ) ); ?></td>
							<td class="wpnl-name"><?php echo esc_html( $wpnl_it->name ); ?></td>
							<td class="wpnl-idesc"><?php echo esc_html( $wpnl_it->description ); ?></td>
							<td class="wpnl-img">
								<?php if ( '' !== (string) $wpnl_it->image_url ) : ?>
									<img src="<?php echo esc_url( $wpnl_it->image_url, array( 'https' ) ); ?>" alt="<?php echo esc_attr( $wpnl_it->name ); ?>" width="64" height="64" loading="lazy" decoding="async" referrerpolicy="no-referrer">
								<?php endif; ?>
							</td>
							<td class="wpnl-qty">
								<?php
								/* translators: 1: still needed, 2: total needed */
								echo esc_html( sprintf( __( '%1$s of %2$s', 'wp-needs-list' ), number_format_i18n( $wpnl_rem ), number_format_i18n( (int) $wpnl_it->qty_needed ) ) );
								?>
							</td>
							<td class="wpnl-action">
								<?php if ( $wpnl_rem < 1 ) : ?>
									<button type="button" class="wpnl-btn" disabled aria-disabled="true"><?php esc_html_e( 'All Reserved', 'wp-needs-list' ); ?></button>
								<?php elseif ( $wpnl_may ) : ?>
									<a class="wpnl-btn wpnl-btn-primary" href="<?php echo esc_url( add_query_arg( 'wpnl_item', (int) $wpnl_it->id, $wpnl_page ) . '#wpnl-reserve' ); ?>">
										<?php esc_html_e( 'Reserve', 'wp-needs-list' ); ?><span class="screen-reader-text"> <?php echo esc_html( $wpnl_it->name ); ?></span>
									</a>
								<?php else : ?>
									<button type="button" class="wpnl-btn" disabled aria-disabled="true"><?php esc_html_e( 'Reserve', 'wp-needs-list' ); ?></button>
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
