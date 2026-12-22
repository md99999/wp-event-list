<?php
/**
 * Event List - Attendees Report: people who signed up to attend, with the
 * total headcount. Holds visitors' personal details, so the page and its
 * export need the wpel_reports capability; owner rules apply. Every value is escaped here.
 *
 * @package WPEventList
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
if ( true !== WPEL_Access::check( WPEL_DB::CAP_REPORTS ) ) {
	return; // Checked here too, whatever included this file.
}

$wpel_f      = WPEL_Attendees::filters_from(
	array(
		'event_id' => WPEL_Util::get( 'event_id' ),
		'status'   => WPEL_Util::get( 'status' ),
		's'        => WPEL_Util::get( 's' ),
		'sort'     => WPEL_Util::get( 'sort' ),
	)
);
$wpel_rows   = WPEL_Attendees::report( $wpel_f );
$wpel_people = 0;
$wpel_active = 0;
foreach ( $wpel_rows as $wpel_r ) {
	if ( 'active' === $wpel_r->status ) {
		$wpel_people += (int) $wpel_r->party_size;
		++$wpel_active;
	}
}
/** Hidden inputs that carry the current filters and sort into a POST form. */
$wpel_filter_fields = function () use ( $wpel_f ) {
	foreach ( WPEL_Attendees::query_args( $wpel_f ) as $k => $v ) {
		echo '<input type="hidden" name="wpel[' . esc_attr( $k ) . ']" value="' . esc_attr( $v ) . '">';
	}
};
/** This report's address with the same filters in another order. */
$wpel_sort_url = function ( $sort ) use ( $wpel_f ) {
	return WPEL_Admin::url( 'wpel-attendees', WPEL_Attendees::query_args( array_merge( $wpel_f, array( 'sort' => $sort ) ) ) );
};
$wpel_by_name  = '' !== $wpel_f['sort'];
$wpel_name_az  = 'name_asc' === $wpel_f['sort'];
$wpel_name_dir = $wpel_by_name ? ( $wpel_name_az ? 'ascending' : 'descending' ) : 'none';
$wpel_arrows   = array(
	'ascending'  => '▲',
	'descending' => '▼',
	'none'       => '↕',
);
$wpel_date_dir = $wpel_by_name ? 'none' : 'descending';
?>
<h1><?php esc_html_e( 'Event List - Attendees Report', 'wp-event-list' ); ?></h1>
<p class="description"><?php esc_html_e( 'People who used "Sign up to Attend". Turn it on for a campaign under Campaigns & Items.', 'wp-event-list' ); ?></p>

<form method="get" class="wpel-filters">
	<input type="hidden" name="page" value="wpel-attendees">
	<?php if ( $wpel_by_name ) : ?>
		<input type="hidden" name="sort" value="<?php echo esc_attr( $wpel_f['sort'] ); ?>">
	<?php endif; ?>
	<label class="screen-reader-text" for="wpel-a-event"><?php esc_html_e( 'Campaign', 'wp-event-list' ); ?></label>
	<select id="wpel-a-event" name="event_id">
		<option value=""><?php esc_html_e( 'All campaigns', 'wp-event-list' ); ?></option>
		<?php foreach ( WPEL_Data::events() as $wpel_ev ) : ?>
			<option value="<?php echo esc_attr( (int) $wpel_ev->id ); ?>" <?php selected( $wpel_f['event_id'], (int) $wpel_ev->id ); ?>><?php echo esc_html( $wpel_ev->title . ' (' . WPEL_Util::fmt_datetime( $wpel_ev->event_start ) . ')' ); ?></option>
		<?php endforeach; ?>
	</select>
	<label class="screen-reader-text" for="wpel-a-status"><?php esc_html_e( 'Status', 'wp-event-list' ); ?></label>
	<select id="wpel-a-status" name="status">
		<option value=""><?php esc_html_e( 'Any status', 'wp-event-list' ); ?></option>
		<option value="active" <?php selected( $wpel_f['status'], 'active' ); ?>><?php esc_html_e( 'Active', 'wp-event-list' ); ?></option>
		<option value="cancelled" <?php selected( $wpel_f['status'], 'cancelled' ); ?>><?php esc_html_e( 'Cancelled', 'wp-event-list' ); ?></option>
	</select>
	<label class="screen-reader-text" for="wpel-a-s"><?php esc_html_e( 'Search', 'wp-event-list' ); ?></label>
	<input type="search" id="wpel-a-s" name="s" maxlength="100" placeholder="<?php esc_attr_e( 'Name, email, phone or code', 'wp-event-list' ); ?>" value="<?php echo esc_attr( $wpel_f['search'] ); ?>">
	<?php submit_button( __( 'Filter', 'wp-event-list' ), 'secondary', '', false ); ?>
</form>

<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="wpel-export">
	<?php WPEL_Admin::form_fields( 'wpel_export_attendees' ); ?>
	<?php $wpel_filter_fields(); ?>
	<?php submit_button( __( 'Download CSV', 'wp-event-list' ), 'secondary', 'submit', false ); ?>
	<?php if ( $wpel_f['event_id'] ) : ?>
		<a class="button" href="<?php echo esc_url( WPEL_Admin::url( 'wpel-checkin', array( 'event_id' => (int) $wpel_f['event_id'] ) ) ); ?>"><?php esc_html_e( 'Printable check-in sheet', 'wp-event-list' ); ?></a>
	<?php endif; ?>
	<span class="description"><?php esc_html_e( 'Exports the rows below, with a blank Attended column to tick on the day. The file holds personal details: store and share it carefully.', 'wp-event-list' ); ?></span>
</form>

<p class="wpel-count">
	<?php
	/* translators: 1: number of sign-ups, 2: number of active sign-ups, 3: total people attending */
	echo esc_html( sprintf( __( '%1$s sign-up(s), %2$s active; %3$s people attending in all.', 'wp-event-list' ), number_format_i18n( count( $wpel_rows ) ), number_format_i18n( $wpel_active ), number_format_i18n( $wpel_people ) ) );
	if ( count( $wpel_rows ) >= WPEL_Attendees::REPORT_LIMIT ) {
		echo ' ' . ( $wpel_by_name
			? esc_html__( 'Showing the first 5,000 in this name order only; narrow the filters to see the rest.', 'wp-event-list' )
			: esc_html__( 'Showing the newest 5,000 only; narrow the filters to see the rest.', 'wp-event-list' ) );
	}
	?>
</p>

<div class="wpel-scroll">
<table class="widefat striped">
	<thead><tr>
		<th aria-sort="<?php echo esc_attr( $wpel_date_dir ); ?>">
			<a class="wpel-sort" href="<?php echo esc_url( $wpel_sort_url( '' ) ); ?>" title="<?php esc_attr_e( 'Sort by newest sign-up first', 'wp-event-list' ); ?>"><?php esc_html_e( 'Signed up at', 'wp-event-list' ); ?> <span aria-hidden="true"><?php echo esc_html( $wpel_arrows[ $wpel_date_dir ] ); ?></span></a>
		</th>
		<th><?php esc_html_e( 'Campaign', 'wp-event-list' ); ?></th>
		<th><?php esc_html_e( 'People', 'wp-event-list' ); ?></th>
		<th aria-sort="<?php echo esc_attr( $wpel_name_dir ); ?>">
			<a class="wpel-sort" href="<?php echo esc_url( $wpel_sort_url( $wpel_name_az ? 'name_desc' : 'name_asc' ) ); ?>" title="<?php echo esc_attr( $wpel_name_az ? __( 'Sort by name, Z to A', 'wp-event-list' ) : __( 'Sort by name, A to Z', 'wp-event-list' ) ); ?>"><?php esc_html_e( 'Name', 'wp-event-list' ); ?> <span aria-hidden="true"><?php echo esc_html( $wpel_arrows[ $wpel_name_dir ] ); ?></span></a>
		</th>
		<th><?php esc_html_e( 'Email', 'wp-event-list' ); ?></th>
		<th><?php esc_html_e( 'Phone', 'wp-event-list' ); ?></th>
		<th><?php esc_html_e( 'Code', 'wp-event-list' ); ?></th>
		<th><?php esc_html_e( 'Status', 'wp-event-list' ); ?></th>
		<th><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'wp-event-list' ); ?></span></th>
	</tr></thead>
	<tbody>
	<?php if ( ! $wpel_rows ) : ?>
		<tr><td colspan="9"><?php esc_html_e( 'No sign-ups match.', 'wp-event-list' ); ?></td></tr>
	<?php endif; ?>
	<?php foreach ( $wpel_rows as $wpel_r ) : ?>
		<tr>
			<td><?php echo esc_html( WPEL_Util::fmt_datetime( $wpel_r->created_at ) ); ?></td>
			<td><?php echo esc_html( (string) $wpel_r->event_title ); ?></td>
			<td><?php echo esc_html( number_format_i18n( (int) $wpel_r->party_size ) ); ?></td>
			<td><?php echo esc_html( $wpel_r->name ); ?></td>
			<td><?php if ( '' !== (string) $wpel_r->email ) : ?><a href="<?php echo esc_url( 'mailto:' . $wpel_r->email, array( 'mailto' ) ); ?>"><?php echo esc_html( $wpel_r->email ); ?></a><?php endif; ?></td>
			<td><?php echo esc_html( $wpel_r->phone ); ?></td>
			<td><code><?php echo esc_html( $wpel_r->confirmation ); ?></code></td>
			<td><?php echo esc_html( 'active' === $wpel_r->status ? __( 'Active', 'wp-event-list' ) : __( 'Cancelled', 'wp-event-list' ) ); ?></td>
			<td>
				<?php if ( 'active' === $wpel_r->status ) : ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return window.confirm(this.dataset.confirm);" data-confirm="<?php echo esc_attr__( 'Cancel this attendance sign-up?', 'wp-event-list' ); ?>">
						<?php WPEL_Admin::form_fields( 'wpel_cancel_attendee', (int) $wpel_r->id ); ?>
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
