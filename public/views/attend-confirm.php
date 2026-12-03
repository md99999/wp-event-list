<?php
/**
 * Sign up to Attend confirmation. Reached only through a random one-time
 * token, and shows no email address or phone number. Every value is escaped here.
 *
 * Variables: $wpel_att (attendee row with event_title, event_start, location),
 * $wpel_back (campaign URL).
 *
 * @package WPEventList
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div id="wpel-confirm" class="wpel-confirm" role="status">
	<h2><?php esc_html_e( 'Thank you! You are signed up to attend.', 'wp-event-list' ); ?></h2>
	<table class="wpel-table wpel-confirm-table">
		<tbody>
			<tr><th scope="row"><?php esc_html_e( 'Name', 'wp-event-list' ); ?></th><td><?php echo esc_html( $wpel_att->name ); ?></td></tr>
			<tr><th scope="row"><?php esc_html_e( 'Event', 'wp-event-list' ); ?></th><td><?php echo esc_html( (string) $wpel_att->event_title ); ?></td></tr>
			<tr><th scope="row"><?php esc_html_e( 'When', 'wp-event-list' ); ?></th><td><?php echo esc_html( WPEL_Util::fmt_datetime( $wpel_att->event_start ) ); ?><?php echo '' !== (string) $wpel_att->location ? ' &middot; ' . esc_html( $wpel_att->location ) : ''; ?></td></tr>
			<tr><th scope="row"><?php esc_html_e( 'Number of people', 'wp-event-list' ); ?></th><td><?php echo esc_html( number_format_i18n( (int) $wpel_att->party_size ) ); ?></td></tr>
			<tr><th scope="row"><?php esc_html_e( 'Confirmation code', 'wp-event-list' ); ?></th><td><code><?php echo esc_html( $wpel_att->confirmation ); ?></code></td></tr>
		</tbody>
	</table>
	<p><?php esc_html_e( 'Please keep your confirmation code. If your plans change, contact the organisers and quote it.', 'wp-event-list' ); ?></p>
	<p><a class="wpel-btn" href="<?php echo esc_url( $wpel_back ); ?>"><?php esc_html_e( 'Back to the event', 'wp-event-list' ); ?></a></p>
</div>
