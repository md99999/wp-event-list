<?php
/**
 * Summary of the active campaigns: one card each, with a "View items" button
 * that opens that campaign's list on the same page, and a "Sign up to Attend"
 * button when the campaign takes attendance sign-ups. An attend-only campaign
 * (no items) shows only the Sign up to Attend button. Every value is escaped here.
 *
 * Variables: $wpel_events (rows), $wpel_page (this page's URL),
 * $wpel_notice (a message to show first, or '').
 *
 * @package WPEventList
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( '' !== $wpel_notice ) :
	?>
	<div class="wpel-notice" role="status"><?php echo esc_html( $wpel_notice ); ?></div>
	<?php
endif;

if ( ! $wpel_events ) :
	?>
	<div class="wpel-empty" role="status"><?php echo esc_html( (string) WPEL_Settings::get( 'none_message' ) ); ?></div>
	<?php
	return;
endif;
?>
<ul class="wpel-summary">
<?php
foreach ( $wpel_events as $wpel_ev ) :
	$wpel_window = WPEL_Data::window( $wpel_ev );
	$wpel_open   = 0;
	$wpel_qty    = 0;
	$wpel_all    = WPEL_Data::items( $wpel_ev->id );
	$wpel_rsvp   = WPEL_Attendees::enabled( $wpel_ev );
	// Attend-only: no items to reserve, so no "View items" button and no "all accounted for" message.
	$wpel_only   = $wpel_rsvp && ! $wpel_all;
	if ( 'open' === $wpel_window ) {
		foreach ( $wpel_all as $wpel_it ) {
			$wpel_rem = WPEL_Data::remaining( $wpel_it );
			if ( $wpel_rem > 0 ) {
				++$wpel_open;
				$wpel_qty += $wpel_rem;
			}
		}
	}
	$wpel_link  = add_query_arg( WPEL_Public::CAMPAIGN_ARG, (int) $wpel_ev->id, $wpel_page );
	$wpel_hid   = 'wpel-sum-' . (int) $wpel_ev->id;
	?>
	<li class="wpel-card" aria-labelledby="<?php echo esc_attr( $wpel_hid ); ?>">
		<?php if ( '' !== (string) $wpel_ev->image_url ) : ?>
			<a class="wpel-card-thumb" href="<?php echo esc_url( $wpel_ev->image_url, array( 'https' ) ); ?>" target="_blank" rel="noopener noreferrer" referrerpolicy="no-referrer">
				<img src="<?php echo esc_url( $wpel_ev->image_url, array( 'https' ) ); ?>" alt="<?php echo esc_attr( $wpel_ev->title ); ?>" width="96" loading="lazy" decoding="async" referrerpolicy="no-referrer">
				<span class="screen-reader-text"><?php esc_html_e( '(opens the full image in a new tab)', 'wp-event-list' ); ?></span>
			</a>
		<?php endif; ?>
		<div class="wpel-card-body">
			<h2 id="<?php echo esc_attr( $wpel_hid ); ?>" class="wpel-event-title"><a href="<?php echo esc_url( $wpel_link ); ?>"><?php echo esc_html( $wpel_ev->title ); ?></a></h2>
			<p class="wpel-when">
				<span class="wpel-when-date"><?php echo esc_html( WPEL_Util::fmt_datetime( $wpel_ev->event_start ) ); ?></span>
				<?php if ( '' !== (string) $wpel_ev->location ) : ?>
					&middot; <span class="wpel-when-place"><?php echo esc_html( $wpel_ev->location ); ?></span>
				<?php endif; ?>
			</p>
			<?php if ( '' !== (string) $wpel_ev->info_url ) : ?>
				<p class="wpel-details">
					<a href="<?php echo esc_url( $wpel_ev->info_url, array( 'https' ) ); ?>" target="_blank" rel="noopener noreferrer" referrerpolicy="no-referrer"><?php esc_html_e( 'Event Details', 'wp-event-list' ); ?><span class="screen-reader-text"> <?php esc_html_e( '(opens in a new tab)', 'wp-event-list' ); ?></span></a>
				</p>
			<?php endif; ?>
			<p class="wpel-card-status">
				<?php
				if ( 'open' !== $wpel_window ) {
					echo esc_html( WPEL_Data::closed_reason( $wpel_ev ) );
				} elseif ( $wpel_only ) {
					esc_html_e( 'Sign up to let the organisers know you are coming.', 'wp-event-list' );
				} elseif ( $wpel_open < 1 ) {
					echo esc_html( (string) WPEL_Settings::get( 'empty_message' ) );
				} else {
					/* translators: 1: number of items still needed, 2: total quantity still needed */
					echo esc_html( sprintf( _n( '%1$s item still needed (%2$s in all)', '%1$s items still needed (%2$s in all)', $wpel_open, 'wp-event-list' ), number_format_i18n( $wpel_open ), number_format_i18n( $wpel_qty ) ) );
				}
				?>
			</p>
		</div>
		<p class="wpel-card-action">
			<?php if ( ! $wpel_only ) : ?>
				<a class="wpel-btn wpel-btn-primary" href="<?php echo esc_url( $wpel_link ); ?>"><?php esc_html_e( 'View items', 'wp-event-list' ); ?><span class="screen-reader-text"> <?php echo esc_html( $wpel_ev->title ); ?></span></a>
			<?php endif; ?>
			<?php if ( $wpel_rsvp && 'open' === $wpel_window ) : ?>
				<a class="wpel-btn wpel-btn-attend" href="<?php echo esc_url( WPEL_Public::attend_url( (int) $wpel_ev->id, $wpel_page ) ); ?>"><?php esc_html_e( 'Sign up to Attend', 'wp-event-list' ); ?><span class="screen-reader-text"> <?php echo esc_html( $wpel_ev->title ); ?></span></a>
			<?php elseif ( $wpel_only ) : ?>
				<a class="wpel-btn" href="<?php echo esc_url( $wpel_link ); ?>"><?php esc_html_e( 'Details', 'wp-event-list' ); ?><span class="screen-reader-text"> <?php echo esc_html( $wpel_ev->title ); ?></span></a>
			<?php endif; ?>
		</p>
	</li>
<?php endforeach; ?>
</ul>
