<?php
/**
 * Reservation confirmation. Reached only through a random one-time token, and
 * shows no email address or phone number. Every value is escaped here.
 *
 * Variables: $wpel_res (reservation row with item_name, event_title, event_start, location),
 * $wpel_back (list URL).
 *
 * @package WPEventList
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div id="wpel-confirm" class="wpel-confirm" role="status">
	<h2><?php esc_html_e( 'Thank you! Your reservation is confirmed.', 'wp-event-list' ); ?></h2>
	<table class="wpel-table wpel-confirm-table">
		<tbody>
			<tr><th scope="row"><?php esc_html_e( 'Name', 'wp-event-list' ); ?></th><td><?php echo esc_html( $wpel_res->name ); ?></td></tr>
			<tr><th scope="row"><?php esc_html_e( 'Campaign', 'wp-event-list' ); ?></th><td><?php echo esc_html( $wpel_res->event_title ); ?></td></tr>
			<tr><th scope="row"><?php esc_html_e( 'When', 'wp-event-list' ); ?></th><td><?php echo esc_html( WPEL_Util::fmt_datetime( $wpel_res->event_start ) ); ?><?php echo '' !== (string) $wpel_res->location ? ' &middot; ' . esc_html( $wpel_res->location ) : ''; ?></td></tr>
			<tr><th scope="row"><?php esc_html_e( 'Item', 'wp-event-list' ); ?></th><td><?php echo esc_html( $wpel_res->item_name ); ?></td></tr>
			<tr><th scope="row"><?php esc_html_e( 'Quantity', 'wp-event-list' ); ?></th><td><?php echo esc_html( number_format_i18n( (int) $wpel_res->qty ) ); ?></td></tr>
			<tr><th scope="row"><?php esc_html_e( 'Confirmation code', 'wp-event-list' ); ?></th><td><code><?php echo esc_html( $wpel_res->confirmation ); ?></code></td></tr>
		</tbody>
	</table>
	<p><?php esc_html_e( 'Please keep your confirmation code. If your plans change, contact the organisers and quote it.', 'wp-event-list' ); ?></p>
	<p><a class="wpel-btn" href="<?php echo esc_url( $wpel_back ); ?>"><?php esc_html_e( 'Back to the list', 'wp-event-list' ); ?></a></p>
</div>
