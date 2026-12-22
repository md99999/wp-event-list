<?php
/**
 * Event List - Check-in Sheet: a print-friendly list of one campaign's active
 * attendance sign-ups and item reservations, sorted by name, with a blank
 * "Attended" box to tick at the door. Shows names, phones and counts only (no
 * email addresses). Needs wpel_reports; owner rules apply. Every value is escaped here.
 *
 * @package WPEventList
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
if ( true !== WPEL_Access::check( WPEL_DB::CAP_REPORTS ) ) {
	return; // Checked here too, whatever included this file.
}

/** Blank rows at the end of each list, for people who turn up without signing up. */
$wpel_blank_rows = 5;

// Only a campaign this user may see; anyone else's reads as missing.
$wpel_event = WPEL_Data::own_event( WPEL_Util::get( 'event_id' ) );
?>
<div class="wpel-checkin">
<?php if ( ! $wpel_event ) : ?>
	<h1><?php esc_html_e( 'Event List - Check-in Sheet', 'wp-event-list' ); ?></h1>
	<?php if ( '' !== WPEL_Util::get( 'event_id' ) ) : ?>
		<div class="notice notice-error"><p><?php esc_html_e( 'That campaign is not available.', 'wp-event-list' ); ?></p></div>
	<?php endif; ?>
	<p class="description"><?php esc_html_e( 'Choose a campaign to print a sheet of everyone who signed up to attend or reserved an item, with a box to tick as they arrive.', 'wp-event-list' ); ?></p>
	<form method="get" class="wpel-filters">
		<input type="hidden" name="page" value="wpel-checkin">
		<label for="wpel-c-event"><?php esc_html_e( 'Campaign', 'wp-event-list' ); ?></label>
		<select id="wpel-c-event" name="event_id" required>
			<option value=""><?php esc_html_e( 'Choose a campaign', 'wp-event-list' ); ?></option>
			<?php foreach ( WPEL_Data::events() as $wpel_ev ) : ?>
				<option value="<?php echo esc_attr( (int) $wpel_ev->id ); ?>"><?php echo esc_html( $wpel_ev->title . ' (' . WPEL_Util::fmt_datetime( $wpel_ev->event_start ) . ')' ); ?></option>
			<?php endforeach; ?>
		</select>
		<?php submit_button( __( 'Show sheet', 'wp-event-list' ), 'primary', '', false ); ?>
	</form>
	</div>
	<?php
	return;
endif;

$wpel_eid   = (int) $wpel_event->id;
$wpel_by_nm = function ( $x, $y ) {
	$c = strcasecmp( (string) $x->name, (string) $y->name );
	return 0 !== $c ? $c : ( (int) $x->id <=> (int) $y->id );
};
$wpel_att = WPEL_Attendees::report(
	array(
		'event_id' => $wpel_eid,
		'status'   => 'active',
	)
);
$wpel_res = WPEL_Reservations::report(
	array(
		'event_id' => $wpel_eid,
		'status'   => 'active',
	)
);
usort( $wpel_att, $wpel_by_nm );
usort( $wpel_res, $wpel_by_nm );
$wpel_people = 0;
foreach ( $wpel_att as $wpel_r ) {
	$wpel_people += (int) $wpel_r->party_size;
}
?>
	<p class="wpel-noprint">
		<a href="<?php echo esc_url( WPEL_Admin::url( 'wpel-events', array( 'edit' => $wpel_eid ) ) ); ?>">&larr; <?php esc_html_e( 'Back to the campaign', 'wp-event-list' ); ?></a>
		&nbsp;
		<button type="button" class="button button-primary" onclick="window.print();"><?php esc_html_e( 'Print', 'wp-event-list' ); ?></button>
		<span class="description"><?php esc_html_e( 'Prints this sheet only, without the admin menus. It holds names and phone numbers: dispose of it securely after the event.', 'wp-event-list' ); ?></span>
	</p>

	<h1><?php echo esc_html( $wpel_event->title ); ?> &mdash; <?php esc_html_e( 'Check-in', 'wp-event-list' ); ?></h1>
	<p class="wpel-checkin-when">
		<?php echo esc_html( WPEL_Util::fmt_datetime( $wpel_event->event_start ) ); ?>
		<?php if ( '' !== (string) $wpel_event->location ) : ?>
			&middot; <?php echo esc_html( $wpel_event->location ); ?>
		<?php endif; ?>
	</p>

	<h2><?php esc_html_e( 'Signed up to attend', 'wp-event-list' ); ?></h2>
	<p>
		<?php
		/* translators: 1: number of sign-ups, 2: number of people */
		echo esc_html( sprintf( __( '%1$s sign-up(s), %2$s people expected.', 'wp-event-list' ), number_format_i18n( count( $wpel_att ) ), number_format_i18n( $wpel_people ) ) );
		?>
	</p>
	<table class="widefat wpel-checkin-table">
		<thead><tr>
			<th class="wpel-c-num">#</th>
			<th><?php esc_html_e( 'Name', 'wp-event-list' ); ?></th>
			<th><?php esc_html_e( 'Phone', 'wp-event-list' ); ?></th>
			<th class="wpel-c-qty"><?php esc_html_e( 'People', 'wp-event-list' ); ?></th>
			<th><?php esc_html_e( 'Code', 'wp-event-list' ); ?></th>
			<th class="wpel-c-box"><?php esc_html_e( 'Attended', 'wp-event-list' ); ?></th>
		</tr></thead>
		<tbody>
		<?php
		$wpel_n = 0;
		foreach ( $wpel_att as $wpel_r ) :
			++$wpel_n;
			?>
			<tr>
				<td class="wpel-c-num"><?php echo esc_html( number_format_i18n( $wpel_n ) ); ?></td>
				<td><?php echo esc_html( $wpel_r->name ); ?></td>
				<td><?php echo esc_html( $wpel_r->phone ); ?></td>
				<td class="wpel-c-qty"><?php echo esc_html( number_format_i18n( (int) $wpel_r->party_size ) ); ?></td>
				<td><code><?php echo esc_html( $wpel_r->confirmation ); ?></code></td>
				<td class="wpel-c-box"><span class="wpel-box" role="img" aria-label="<?php esc_attr_e( 'Attended (tick box)', 'wp-event-list' ); ?>"></span></td>
			</tr>
		<?php endforeach; ?>
		<?php for ( $wpel_b = 0; $wpel_b < $wpel_blank_rows; $wpel_b++ ) : ?>
			<tr class="wpel-c-blank"><td class="wpel-c-num">&nbsp;</td><td></td><td></td><td></td><td></td><td class="wpel-c-box"><span class="wpel-box"></span></td></tr>
		<?php endfor; ?>
		</tbody>
	</table>

	<?php if ( $wpel_res ) : ?>
		<h2><?php esc_html_e( 'Bringing items', 'wp-event-list' ); ?></h2>
		<table class="widefat wpel-checkin-table">
			<thead><tr>
				<th class="wpel-c-num">#</th>
				<th><?php esc_html_e( 'Name', 'wp-event-list' ); ?></th>
				<th><?php esc_html_e( 'Phone', 'wp-event-list' ); ?></th>
				<th><?php esc_html_e( 'Item', 'wp-event-list' ); ?></th>
				<th class="wpel-c-qty"><?php esc_html_e( 'Qty', 'wp-event-list' ); ?></th>
				<th><?php esc_html_e( 'Code', 'wp-event-list' ); ?></th>
				<th class="wpel-c-box"><?php esc_html_e( 'Attended', 'wp-event-list' ); ?></th>
			</tr></thead>
			<tbody>
			<?php
			$wpel_n = 0;
			foreach ( $wpel_res as $wpel_r ) :
				++$wpel_n;
				?>
				<tr>
					<td class="wpel-c-num"><?php echo esc_html( number_format_i18n( $wpel_n ) ); ?></td>
					<td><?php echo esc_html( $wpel_r->name ); ?></td>
					<td><?php echo esc_html( $wpel_r->phone ); ?></td>
					<td><?php echo esc_html( (string) $wpel_r->item_name ); ?></td>
					<td class="wpel-c-qty"><?php echo esc_html( number_format_i18n( (int) $wpel_r->qty ) ); ?></td>
					<td><code><?php echo esc_html( $wpel_r->confirmation ); ?></code></td>
					<td class="wpel-c-box"><span class="wpel-box" role="img" aria-label="<?php esc_attr_e( 'Attended (tick box)', 'wp-event-list' ); ?>"></span></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
	<?php endif; ?>
	<p class="wpel-checkin-foot">
		<?php
		/* translators: %s: date and time the sheet was printed */
		echo esc_html( sprintf( __( 'Printed %s. Active sign-ups only; cancelled ones are left out.', 'wp-event-list' ), WPEL_Util::fmt_datetime( WPEL_Util::now() ) ) );
		?>
	</p>
</div>
