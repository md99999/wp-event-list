<?php
/**
 * Needs List - Reservations Report. Holds visitors' personal details, so the
 * page and its export need the wpnl_reports capability. Every value is escaped here.
 *
 * @package WPNeedsList
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$wpnl_f    = WPNL_Reservations::filters_from(
	array(
		'campaign_id' => WPNL_Util::get( 'campaign_id' ),
		'event_id'    => WPNL_Util::get( 'event_id' ),
		'status'      => WPNL_Util::get( 'status' ),
		's'           => WPNL_Util::get( 's' ),
	)
);
$wpnl_rows = WPNL_Reservations::report( $wpnl_f );
$wpnl_sum  = 0;
foreach ( $wpnl_rows as $wpnl_r ) {
	if ( 'active' === $wpnl_r->status ) {
		$wpnl_sum += (int) $wpnl_r->qty;
	}
}
/** Hidden inputs that carry the current filters into a POST form. */
$wpnl_filter_fields = function () use ( $wpnl_f ) {
	foreach ( array( 'campaign_id', 'event_id', 'status' ) as $k ) {
		echo '<input type="hidden" name="wpnl[' . esc_attr( $k ) . ']" value="' . esc_attr( (string) $wpnl_f[ $k ] ) . '">';
	}
	echo '<input type="hidden" name="wpnl[s]" value="' . esc_attr( $wpnl_f['search'] ) . '">';
};
?>
<h1><?php esc_html_e( 'Needs List - Reservations Report', 'wp-needs-list' ); ?></h1>

<form method="get" class="wpnl-filters">
	<input type="hidden" name="page" value="wpnl-reservations">
	<label class="screen-reader-text" for="wpnl-r-campaign"><?php esc_html_e( 'Campaign', 'wp-needs-list' ); ?></label>
	<select id="wpnl-r-campaign" name="campaign_id">
		<option value=""><?php esc_html_e( 'All campaigns', 'wp-needs-list' ); ?></option>
		<?php foreach ( WPNL_Data::campaigns() as $wpnl_c ) : ?>
			<option value="<?php echo esc_attr( (int) $wpnl_c->id ); ?>" <?php selected( $wpnl_f['campaign_id'], (int) $wpnl_c->id ); ?>><?php echo esc_html( $wpnl_c->name ); ?></option>
		<?php endforeach; ?>
	</select>
	<label class="screen-reader-text" for="wpnl-r-event"><?php esc_html_e( 'Event', 'wp-needs-list' ); ?></label>
	<select id="wpnl-r-event" name="event_id">
		<option value=""><?php esc_html_e( 'All events', 'wp-needs-list' ); ?></option>
		<?php foreach ( WPNL_Data::events() as $wpnl_ev ) : ?>
			<option value="<?php echo esc_attr( (int) $wpnl_ev->id ); ?>" <?php selected( $wpnl_f['event_id'], (int) $wpnl_ev->id ); ?>><?php echo esc_html( $wpnl_ev->title . ' (' . WPNL_Util::fmt_datetime( $wpnl_ev->event_start ) . ')' ); ?></option>
		<?php endforeach; ?>
	</select>
	<label class="screen-reader-text" for="wpnl-r-status"><?php esc_html_e( 'Status', 'wp-needs-list' ); ?></label>
	<select id="wpnl-r-status" name="status">
		<option value=""><?php esc_html_e( 'Any status', 'wp-needs-list' ); ?></option>
		<option value="active" <?php selected( $wpnl_f['status'], 'active' ); ?>><?php esc_html_e( 'Active', 'wp-needs-list' ); ?></option>
		<option value="cancelled" <?php selected( $wpnl_f['status'], 'cancelled' ); ?>><?php esc_html_e( 'Cancelled', 'wp-needs-list' ); ?></option>
	</select>
	<label class="screen-reader-text" for="wpnl-r-s"><?php esc_html_e( 'Search', 'wp-needs-list' ); ?></label>
	<input type="search" id="wpnl-r-s" name="s" maxlength="100" placeholder="<?php esc_attr_e( 'Name, email, phone, item or code', 'wp-needs-list' ); ?>" value="<?php echo esc_attr( $wpnl_f['search'] ); ?>">
	<?php submit_button( __( 'Filter', 'wp-needs-list' ), 'secondary', '', false ); ?>
</form>

<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="wpnl-export">
	<?php WPNL_Admin::form_fields( 'wpnl_export' ); ?>
	<?php $wpnl_filter_fields(); ?>
	<?php submit_button( __( 'Download CSV', 'wp-needs-list' ), 'secondary', 'submit', false ); ?>
	<span class="description"><?php esc_html_e( 'Exports the rows below. The file holds personal details: store and share it carefully.', 'wp-needs-list' ); ?></span>
</form>

<p class="wpnl-count">
	<?php
	/* translators: 1: number of reservations, 2: total active quantity */
	echo esc_html( sprintf( __( '%1$s reservation(s); %2$s item(s) actively reserved.', 'wp-needs-list' ), number_format_i18n( count( $wpnl_rows ) ), number_format_i18n( $wpnl_sum ) ) );
	if ( count( $wpnl_rows ) >= WPNL_Reservations::REPORT_LIMIT ) {
		echo ' ' . esc_html__( 'Showing the newest 5,000 only; narrow the filters to see the rest.', 'wp-needs-list' );
	}
	?>
</p>

<div class="wpnl-scroll">
<table class="widefat striped">
	<thead><tr>
		<th><?php esc_html_e( 'Reserved at', 'wp-needs-list' ); ?></th>
		<th><?php esc_html_e( 'Campaign', 'wp-needs-list' ); ?></th>
		<th><?php esc_html_e( 'Event', 'wp-needs-list' ); ?></th>
		<th><?php esc_html_e( 'Item', 'wp-needs-list' ); ?></th>
		<th><?php esc_html_e( 'Qty', 'wp-needs-list' ); ?></th>
		<th><?php esc_html_e( 'Name', 'wp-needs-list' ); ?></th>
		<th><?php esc_html_e( 'Email', 'wp-needs-list' ); ?></th>
		<th><?php esc_html_e( 'Phone', 'wp-needs-list' ); ?></th>
		<th><?php esc_html_e( 'Code', 'wp-needs-list' ); ?></th>
		<th><?php esc_html_e( 'Status', 'wp-needs-list' ); ?></th>
		<th><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'wp-needs-list' ); ?></span></th>
	</tr></thead>
	<tbody>
	<?php if ( ! $wpnl_rows ) : ?>
		<tr><td colspan="11"><?php esc_html_e( 'No reservations match.', 'wp-needs-list' ); ?></td></tr>
	<?php endif; ?>
	<?php foreach ( $wpnl_rows as $wpnl_r ) : ?>
		<tr>
			<td><?php echo esc_html( WPNL_Util::fmt_datetime( $wpnl_r->created_at ) ); ?></td>
			<td><?php echo esc_html( (string) $wpnl_r->campaign_name ); ?></td>
			<td><?php echo esc_html( (string) $wpnl_r->event_title ); ?></td>
			<td><?php echo esc_html( (string) $wpnl_r->item_name ); ?></td>
			<td><?php echo esc_html( number_format_i18n( (int) $wpnl_r->qty ) ); ?></td>
			<td><?php echo esc_html( $wpnl_r->name ); ?></td>
			<td><?php if ( '' !== (string) $wpnl_r->email ) : ?><a href="<?php echo esc_url( 'mailto:' . $wpnl_r->email, array( 'mailto' ) ); ?>"><?php echo esc_html( $wpnl_r->email ); ?></a><?php endif; ?></td>
			<td><?php echo esc_html( $wpnl_r->phone ); ?></td>
			<td><code><?php echo esc_html( $wpnl_r->confirmation ); ?></code></td>
			<td><?php echo esc_html( 'active' === $wpnl_r->status ? __( 'Active', 'wp-needs-list' ) : __( 'Cancelled', 'wp-needs-list' ) ); ?></td>
			<td>
				<?php if ( 'active' === $wpnl_r->status ) : ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return window.confirm(this.dataset.confirm);" data-confirm="<?php echo esc_attr__( 'Cancel this reservation? Its quantity becomes available again.', 'wp-needs-list' ); ?>">
						<?php WPNL_Admin::form_fields( 'wpnl_cancel', (int) $wpnl_r->id ); ?>
						<?php $wpnl_filter_fields(); ?>
						<button type="submit" class="button button-small"><?php esc_html_e( 'Cancel', 'wp-needs-list' ); ?></button>
					</form>
				<?php endif; ?>
			</td>
		</tr>
	<?php endforeach; ?>
	</tbody>
</table>
</div>
