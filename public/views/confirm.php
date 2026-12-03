<?php
/**
 * Reservation confirmation. Reached only through a random one-time token, and
 * shows no email address or phone number. Every value is escaped here.
 *
 * Variables: $wpnl_res (reservation row with item_name, event_title, event_start, location),
 * $wpnl_back (list URL).
 *
 * @package WPNeedsList
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div id="wpnl-confirm" class="wpnl-confirm" role="status">
	<h2><?php esc_html_e( 'Thank you! Your reservation is confirmed.', 'wp-needs-list' ); ?></h2>
	<table class="wpnl-table wpnl-confirm-table">
		<tbody>
			<tr><th scope="row"><?php esc_html_e( 'Name', 'wp-needs-list' ); ?></th><td><?php echo esc_html( $wpnl_res->name ); ?></td></tr>
			<tr><th scope="row"><?php esc_html_e( 'Event', 'wp-needs-list' ); ?></th><td><?php echo esc_html( $wpnl_res->event_title ); ?></td></tr>
			<tr><th scope="row"><?php esc_html_e( 'When', 'wp-needs-list' ); ?></th><td><?php echo esc_html( WPNL_Util::fmt_datetime( $wpnl_res->event_start ) ); ?><?php echo '' !== (string) $wpnl_res->location ? ' &middot; ' . esc_html( $wpnl_res->location ) : ''; ?></td></tr>
			<tr><th scope="row"><?php esc_html_e( 'Item', 'wp-needs-list' ); ?></th><td><?php echo esc_html( $wpnl_res->item_name ); ?></td></tr>
			<tr><th scope="row"><?php esc_html_e( 'Quantity', 'wp-needs-list' ); ?></th><td><?php echo esc_html( number_format_i18n( (int) $wpnl_res->qty ) ); ?></td></tr>
			<tr><th scope="row"><?php esc_html_e( 'Confirmation code', 'wp-needs-list' ); ?></th><td><code><?php echo esc_html( $wpnl_res->confirmation ); ?></code></td></tr>
		</tbody>
	</table>
	<p><?php esc_html_e( 'Please keep your confirmation code. If your plans change, contact the organisers and quote it.', 'wp-needs-list' ); ?></p>
	<p><a class="wpnl-btn" href="<?php echo esc_url( $wpnl_back ); ?>"><?php esc_html_e( 'Back to the list', 'wp-needs-list' ); ?></a></p>
</div>
