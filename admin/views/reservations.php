<?php
/**
 * Event List - Reservations Report. Holds visitors' personal details, so the
 * page and its export need the wpel_reports capability. Every value is escaped here.
 *
 * @package WPEventList
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$wpel_f    = WPEL_Reservations::filters_from(
	array(
		'campaign_id' => WPEL_Util::get( 'campaign_id' ),
		'event_id'    => WPEL_Util::get( 'event_id' ),
		'status'      => WPEL_Util::get( 'status' ),
		's'           => WPEL_Util::get( 's' ),
	)
);
$wpel_rows = WPEL_Reservations::report( $wpel_f );
$wpel_sum  = 0;
foreach ( $wpel_rows as $wpel_r ) {
	if ( 'active' === $wpel_r->status ) {
		$wpel_sum += (int) $wpel_r->qty;
	}
}
/** Hidden inputs that carry the current filters into a POST form. */
$wpel_filter_fields = function () use ( $wpel_f ) {
	foreach ( array( 'campaign_id', 'event_id', 'status' ) as $k ) {
		echo '<input type="hidden" name="wpel[' . esc_attr( $k ) . ']" value="' . esc_attr( (string) $wpel_f[ $k ] ) . '">';
	}
	echo '<input type="hidden" name="wpel[s]" value="' . esc_attr( $wpel_f['search'] ) . '">';
};
?>
<h1><?php esc_html_e( 'Event List - Reservations Report', 'wp-event-list' ); ?></h1>

<form method="get" class="wpel-filters">
	<input type="hidden" name="page" value="wpel-reservations">
	<label class="screen-reader-text" for="wpel-r-campaign"><?php esc_html_e( 'Campaign', 'wp-event-list' ); ?></label>
	<select id="wpel-r-campaign" name="campaign_id">
		<option value=""><?php esc_html_e( 'All campaigns', 'wp-event-list' ); ?></option>
		<?php foreach ( WPEL_Data::campaigns() as $wpel_c ) : ?>
			<option value="<?php echo esc_attr( (int) $wpel_c->id ); ?>" <?php selected( $wpel_f['campaign_id'], (int) $wpel_c->id ); ?>><?php echo esc_html( $wpel_c->name ); ?></option>
		<?php endforeach; ?>
	</select>
	<label class="screen-reader-text" for="wpel-r-event"><?php esc_html_e( 'Event', 'wp-event-list' ); ?></label>
	<select id="wpel-r-event" name="event_id">
		<option value=""><?php esc_html_e( 'All events', 'wp-event-list' ); ?></option>
		<?php foreach ( WPEL_Data::events() as $wpel_ev ) : ?>
			<option value="<?php echo esc_attr( (int) $wpel_ev->id ); ?>" <?php selected( $wpel_f['event_id'], (int) $wpel_ev->id ); ?>><?php echo esc_html( $wpel_ev->title . ' (' . WPEL_Util::fmt_datetime( $wpel_ev->event_start ) . ')' ); ?></option>
		<?php endforeach; ?>
	</select>
	<label class="screen-reader-text" for="wpel-r-status"><?php esc_html_e( 'Status', 'wp-event-list' ); ?></label>
	<select id="wpel-r-status" name="status">
		<option value=""><?php esc_html_e( 'Any status', 'wp-event-list' ); ?></option>
		<option value="active" <?php selected( $wpel_f['status'], 'active' ); ?>><?php esc_html_e( 'Active', 'wp-event-list' ); ?></option>
		<option value="cancelled" <?php selected( $wpel_f['status'], 'cancelled' ); ?>><?php esc_html_e( 'Cancelled', 'wp-event-list' ); ?></option>
	</select>
	<label class="screen-reader-text" for="wpel-r-s"><?php esc_html_e( 'Search', 'wp-event-list' ); ?></label>
	<input type="search" id="wpel-r-s" name="s" maxlength="100" placeholder="<?php esc_attr_e( 'Name, email, phone, item or code', 'wp-event-list' ); ?>" value="<?php echo esc_attr( $wpel_f['search'] ); ?>">
	<?php submit_button( __( 'Filter', 'wp-event-list' ), 'secondary', '', false ); ?>
</form>

<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="wpel-export">
	<?php WPEL_Admin::form_fields( 'wpel_export' ); ?>
	<?php $wpel_filter_fields(); ?>
	<?php submit_button( __( 'Download CSV', 'wp-event-list' ), 'secondary', 'submit', false ); ?>
	<span class="description"><?php esc_html_e( 'Exports the rows below. The file holds personal details: store and share it carefully.', 'wp-event-list' ); ?></span>
</form>

<p class="wpel-count">
	<?php
	/* translators: 1: number of reservations, 2: total active quantity */
	echo esc_html( sprintf( __( '%1$s reservation(s); %2$s item(s) actively reserved.', 'wp-event-list' ), number_format_i18n( count( $wpel_rows ) ), number_format_i18n( $wpel_sum ) ) );
	if ( count( $wpel_rows ) >= WPEL_Reservations::REPORT_LIMIT ) {
		echo ' ' . esc_html__( 'Showing the newest 5,000 only; narrow the filters to see the rest.', 'wp-event-list' );
	}
	?>
</p>

<div class="wpel-scroll">
<table class="widefat striped">
	<thead><tr>
		<th><?php esc_html_e( 'Reserved at', 'wp-event-list' ); ?></th>
		<th><?php esc_html_e( 'Campaign', 'wp-event-list' ); ?></th>
		<th><?php esc_html_e( 'Event', 'wp-event-list' ); ?></th>
		<th><?php esc_html_e( 'Item', 'wp-event-list' ); ?></th>
		<th><?php esc_html_e( 'Qty', 'wp-event-list' ); ?></th>
		<th><?php esc_html_e( 'Name', 'wp-event-list' ); ?></th>
		<th><?php esc_html_e( 'Email', 'wp-event-list' ); ?></th>
		<th><?php esc_html_e( 'Phone', 'wp-event-list' ); ?></th>
		<th><?php esc_html_e( 'Code', 'wp-event-list' ); ?></th>
		<th><?php esc_html_e( 'Status', 'wp-event-list' ); ?></th>
		<th><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'wp-event-list' ); ?></span></th>
	</tr></thead>
	<tbody>
	<?php if ( ! $wpel_rows ) : ?>
		<tr><td colspan="11"><?php esc_html_e( 'No reservations match.', 'wp-event-list' ); ?></td></tr>
	<?php endif; ?>
	<?php foreach ( $wpel_rows as $wpel_r ) : ?>
		<tr>
			<td><?php echo esc_html( WPEL_Util::fmt_datetime( $wpel_r->created_at ) ); ?></td>
			<td><?php echo esc_html( (string) $wpel_r->campaign_name ); ?></td>
			<td><?php echo esc_html( (string) $wpel_r->event_title ); ?></td>
			<td><?php echo esc_html( (string) $wpel_r->item_name ); ?></td>
			<td><?php echo esc_html( number_format_i18n( (int) $wpel_r->qty ) ); ?></td>
			<td><?php echo esc_html( $wpel_r->name ); ?></td>
			<td><?php if ( '' !== (string) $wpel_r->email ) : ?><a href="<?php echo esc_url( 'mailto:' . $wpel_r->email, array( 'mailto' ) ); ?>"><?php echo esc_html( $wpel_r->email ); ?></a><?php endif; ?></td>
			<td><?php echo esc_html( $wpel_r->phone ); ?></td>
			<td><code><?php echo esc_html( $wpel_r->confirmation ); ?></code></td>
			<td><?php echo esc_html( 'active' === $wpel_r->status ? __( 'Active', 'wp-event-list' ) : __( 'Cancelled', 'wp-event-list' ) ); ?></td>
			<td>
				<?php if ( 'active' === $wpel_r->status ) : ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return window.confirm(this.dataset.confirm);" data-confirm="<?php echo esc_attr__( 'Cancel this reservation? Its quantity becomes available again.', 'wp-event-list' ); ?>">
						<?php WPEL_Admin::form_fields( 'wpel_cancel', (int) $wpel_r->id ); ?>
						<?php $wpel_filter_fields(); ?>
						<button type="submit" class="button button-small"><?php esc_html_e( 'Cancel', 'wp-event-list' ); ?></button>
					</form>
				<?php endif; ?>
			</td>
		</tr>
	<?php endforeach; ?>
	</tbody>
</table>
</div>
