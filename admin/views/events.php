<?php
/**
 * Event List - Campaigns & Items. Lists campaigns, or edits one campaign and its items
 * (?edit=new | ?edit=<id>, optionally &item=<id>). Every value is escaped here.
 *
 * @package WPEventList
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
if ( true !== WPEL_Access::check( WPEL_DB::CAP ) ) {
	return; // Checked here too, whatever included this file.
}

$wpel_edit_raw = WPEL_Util::get( 'edit' );
$wpel_is_new   = 'new' === $wpel_edit_raw;
$wpel_edit_id  = WPEL_Util::id( $wpel_edit_raw );
// Only a campaign this user may change; anyone else's shows the list, as if it did not exist.
$wpel_event    = $wpel_edit_id ? WPEL_Data::own_event( $wpel_edit_id ) : null;
$wpel_reassign = WPEL_Access::can_reassign();

/** Value for a field: kept input after a refused save, else the record, else ''. */
$wpel_pick = function ( array $kept, $key, $fallback ) {
	if ( isset( $kept[ $key ] ) && is_string( $kept[ $key ] ) ) {
		return WPEL_Util::cap( wp_unslash( $kept[ $key ] ), 2048 ); // Escaped where printed.
	}
	return (string) $fallback;
};

/* ------------------------------------------------------------------ List. */
if ( ! $wpel_is_new && ! $wpel_event ) :
	$wpel_archived_view = 'archived' === WPEL_Util::get( 'view' ); // Compared to a constant only.
	$wpel_events        = WPEL_Data::events( $wpel_archived_view );
	$wpel_n_archived    = $wpel_archived_view ? count( $wpel_events ) : WPEL_Data::archived_count();
	$wpel_n_current     = $wpel_archived_view ? count( WPEL_Data::events( false ) ) : count( $wpel_events );
	?>
	<h1 class="wp-heading-inline"><?php esc_html_e( 'Event List - Campaigns & Items', 'wp-event-list' ); ?></h1>
	<a href="<?php echo esc_url( WPEL_Admin::url( 'wpel-events', array( 'edit' => 'new' ) ) ); ?>" class="page-title-action"><?php esc_html_e( 'Add Campaign', 'wp-event-list' ); ?></a>
	<?php $wpel_purl = WPEL_Pages::url(); ?>
	<?php if ( '' !== $wpel_purl ) : ?>
		<a href="<?php echo esc_url( $wpel_purl ); ?>" class="page-title-action" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'View the Event List page', 'wp-event-list' ); ?></a>
	<?php endif; ?>
	<hr class="wp-header-end">

	<p class="description"><?php esc_html_e( 'A campaign is one event, such as "Angel Tree" or "Covered Dish Supper", with its date, time, place and list of items. Show the lists on any page or post with the shortcode [event_list] (every open campaign) or [event_list campaign="ID"] (one campaign).', 'wp-event-list' ); ?></p>

	<ul class="subsubsub">
		<li><a href="<?php echo esc_url( WPEL_Admin::url( 'wpel-events' ) ); ?>"<?php echo $wpel_archived_view ? '' : ' class="current" aria-current="page"'; ?>><?php esc_html_e( 'Current', 'wp-event-list' ); ?> <span class="count">(<?php echo esc_html( number_format_i18n( $wpel_n_current ) ); ?>)</span></a> |</li>
		<li><a href="<?php echo esc_url( WPEL_Admin::url( 'wpel-events', array( 'view' => 'archived' ) ) ); ?>"<?php echo $wpel_archived_view ? ' class="current" aria-current="page"' : ''; ?>><?php esc_html_e( 'Archived', 'wp-event-list' ); ?> <span class="count">(<?php echo esc_html( number_format_i18n( $wpel_n_archived ) ); ?>)</span></a></li>
	</ul>
	<div class="clear"></div>
	<?php if ( $wpel_archived_view ) : ?>
		<p class="description"><?php esc_html_e( 'Archived campaigns are hidden from the Event List page. Their reservations stay in the report. Open one to restore it, or (Administrators) to delete it permanently with its items and reservations.', 'wp-event-list' ); ?></p>
	<?php else : ?>
		<p class="description"><?php esc_html_e( 'Good practice: when a campaign is over, archive it to tidy this list. Once you no longer need its sign-up details, download them as CSV if you want a copy and delete the campaign permanently, so people\'s names, emails and phone numbers are not kept longer than needed.', 'wp-event-list' ); ?></p>
	<?php endif; ?>

	<table class="widefat striped">
		<thead><tr>
			<th><?php esc_html_e( 'Campaign', 'wp-event-list' ); ?></th>
			<th><?php esc_html_e( 'Date and time', 'wp-event-list' ); ?></th>
			<th><?php esc_html_e( 'Place', 'wp-event-list' ); ?></th>
			<th><?php esc_html_e( 'Sign-ups', 'wp-event-list' ); ?></th>
			<th><?php esc_html_e( 'Items', 'wp-event-list' ); ?></th>
			<th><?php esc_html_e( 'Reserved / needed', 'wp-event-list' ); ?></th>
			<th><?php esc_html_e( 'Attending', 'wp-event-list' ); ?></th>
			<th><?php esc_html_e( 'Owner', 'wp-event-list' ); ?></th>
			<th><?php esc_html_e( 'Shortcode', 'wp-event-list' ); ?></th>
		</tr></thead>
		<tbody>
		<?php if ( ! $wpel_events ) : ?>
			<tr><td colspan="9"><?php echo esc_html( $wpel_archived_view ? __( 'No archived campaigns.', 'wp-event-list' ) : __( 'No campaigns yet. Press "Add Campaign" to create one.', 'wp-event-list' ) ); ?></td></tr>
		<?php endif; ?>
		<?php foreach ( $wpel_events as $wpel_ev ) : ?>
			<?php
			$wpel_w = WPEL_Data::window( $wpel_ev );
			if ( 'archived' === $wpel_ev->status ) {
				$wpel_w_text = __( 'Archived', 'wp-event-list' );
			} elseif ( 'open' === $wpel_w ) {
				$wpel_w_text = empty( $wpel_ev->signup_close ) ? __( 'Open', 'wp-event-list' ) : sprintf( /* translators: %s: date and time */ __( 'Open until %s', 'wp-event-list' ), WPEL_Util::fmt_datetime( $wpel_ev->signup_close ) );
			} elseif ( 'not_yet' === $wpel_w ) {
				$wpel_w_text = sprintf( /* translators: %s: date and time */ __( 'Opens %s', 'wp-event-list' ), WPEL_Util::fmt_datetime( $wpel_ev->signup_open ) );
			} else {
				$wpel_w_text = __( 'Closed', 'wp-event-list' );
			}
			?>
			<tr>
				<td><strong><a href="<?php echo esc_url( WPEL_Admin::url( 'wpel-events', array( 'edit' => (int) $wpel_ev->id ) ) ); ?>"><?php echo esc_html( $wpel_ev->title ); ?></a></strong></td>
				<td><?php echo esc_html( WPEL_Util::fmt_datetime( $wpel_ev->event_start ) ); ?></td>
				<td><?php echo esc_html( (string) $wpel_ev->location ); ?></td>
				<td><span class="wpel-status wpel-status-<?php echo esc_attr( 'archived' === $wpel_ev->status ? 'archived' : ( 'open' === $wpel_w ? 'open' : 'closed' ) ); ?>"><?php echo esc_html( $wpel_w_text ); ?></span></td>
				<td><?php echo esc_html( number_format_i18n( (int) $wpel_ev->item_count ) ); ?></td>
				<td><?php echo esc_html( number_format_i18n( (int) $wpel_ev->total_reserved ) . ' / ' . number_format_i18n( (int) $wpel_ev->total_needed ) ); ?></td>
				<td><?php echo esc_html( WPEL_Attendees::enabled( $wpel_ev ) ? number_format_i18n( (int) $wpel_ev->attending ) : '—' ); ?></td>
				<td><?php echo esc_html( WPEL_Access::owner_name( $wpel_ev ) ); ?></td>
				<td><code>[event_list campaign="<?php echo esc_html( (int) $wpel_ev->id ); ?>"]</code></td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>
	<?php
	return;
endif;

/* --------------------------------------------------------- Campaign form. */
$wpel_eid  = $wpel_event ? (int) $wpel_event->id : 0;
$wpel_kept = WPEL_Admin::kept_input( 'event' );
// Checkbox: after a refused save, ticked only if it was posted as "1"; otherwise the stored value (off for new).
$wpel_rsvp_on = $wpel_kept ? ( isset( $wpel_kept['rsvp_enabled'] ) && '1' === $wpel_kept['rsvp_enabled'] ) : WPEL_Attendees::enabled( $wpel_event );
$wpel_e    = array(
	'title'               => $wpel_pick( $wpel_kept, 'title', $wpel_event ? $wpel_event->title : '' ),
	'event_start'         => $wpel_pick( $wpel_kept, 'event_start', $wpel_event ? WPEL_Util::to_input_datetime( $wpel_event->event_start ) : '' ),
	'location'            => $wpel_pick( $wpel_kept, 'location', $wpel_event ? $wpel_event->location : '' ),
	'description'         => $wpel_pick( $wpel_kept, 'description', $wpel_event ? $wpel_event->description : '' ),
	'image_url'           => $wpel_pick( $wpel_kept, 'image_url', $wpel_event ? $wpel_event->image_url : '' ),
	'info_url'            => $wpel_pick( $wpel_kept, 'info_url', $wpel_event ? $wpel_event->info_url : '' ),
	'signup_open'         => $wpel_pick( $wpel_kept, 'signup_open', $wpel_event ? WPEL_Util::to_input_datetime( $wpel_event->signup_open ) : '' ),
	'signup_close'        => $wpel_pick( $wpel_kept, 'signup_close', $wpel_event ? WPEL_Util::to_input_datetime( $wpel_event->signup_close ) : '' ),
	// New campaigns start at 1; an existing one shows its own value, or blank when it uses the site default.
	'max_per_reservation' => $wpel_pick( $wpel_kept, 'max_per_reservation', $wpel_event ? ( (int) $wpel_event->max_per_reservation > 0 ? (string) (int) $wpel_event->max_per_reservation : '' ) : '1' ),
	'status'              => $wpel_pick( $wpel_kept, 'status', $wpel_event ? $wpel_event->status : 'open' ),
	'rsvp_max'            => $wpel_pick( $wpel_kept, 'rsvp_max', $wpel_event ? (string) WPEL_Attendees::party_max( $wpel_event ) : (string) WPEL_Attendees::PARTY_DEFAULT ),
	'owner_id'            => $wpel_pick( $wpel_kept, 'owner_id', $wpel_event ? (string) (int) $wpel_event->owner_id : (string) get_current_user_id() ),
);
?>
<h1><?php echo esc_html( $wpel_event ? __( 'Edit Campaign', 'wp-event-list' ) : __( 'Add a Campaign', 'wp-event-list' ) ); ?></h1>
<p><a href="<?php echo esc_url( WPEL_Admin::url( 'wpel-events' ) ); ?>">&larr; <?php esc_html_e( 'All campaigns', 'wp-event-list' ); ?></a></p>

<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="wpel-section">
	<?php WPEL_Admin::form_fields( 'wpel_save_event', $wpel_eid ); ?>
	<h2><?php esc_html_e( 'Event details', 'wp-event-list' ); ?></h2>
	<table class="form-table" role="presentation">
		<tr>
			<th scope="row"><label for="wpel-title"><?php esc_html_e( 'Campaign name', 'wp-event-list' ); ?> <span class="required">*</span></label></th>
			<td><input type="text" id="wpel-title" name="wpel[title]" class="regular-text" required maxlength="<?php echo esc_attr( WPEL_Data::TITLE_MAX ); ?>" placeholder="<?php esc_attr_e( 'e.g. Angel Tree', 'wp-event-list' ); ?>" value="<?php echo esc_attr( $wpel_e['title'] ); ?>"></td>
		</tr>
		<tr>
			<th scope="row"><label for="wpel-start"><?php esc_html_e( 'Date and time', 'wp-event-list' ); ?> <span class="required">*</span></label></th>
			<td><input type="datetime-local" id="wpel-start" name="wpel[event_start]" required value="<?php echo esc_attr( $wpel_e['event_start'] ); ?>"></td>
		</tr>
		<tr>
			<th scope="row"><label for="wpel-location"><?php esc_html_e( 'Place', 'wp-event-list' ); ?></label></th>
			<td><input type="text" id="wpel-location" name="wpel[location]" class="regular-text" maxlength="<?php echo esc_attr( WPEL_Data::LOCATION_MAX ); ?>" placeholder="<?php esc_attr_e( 'e.g. Fellowship Hall', 'wp-event-list' ); ?>" value="<?php echo esc_attr( $wpel_e['location'] ); ?>"></td>
		</tr>
		<tr>
			<th scope="row"><label for="wpel-desc"><?php esc_html_e( 'Description', 'wp-event-list' ); ?></label></th>
			<td><textarea id="wpel-desc" name="wpel[description]" rows="4" class="large-text" maxlength="<?php echo esc_attr( WPEL_Data::EVENT_DESC ); ?>"><?php echo esc_textarea( $wpel_e['description'] ); ?></textarea></td>
		</tr>
		<tr>
			<th scope="row"><label for="wpel-cimg"><?php esc_html_e( 'Image URL (optional)', 'wp-event-list' ); ?></label></th>
			<td><input type="url" id="wpel-cimg" name="wpel[image_url]" class="large-text" maxlength="2048" pattern="https://.+" placeholder="https://" value="<?php echo esc_attr( $wpel_e['image_url'] ); ?>">
				<?php WPEL_Admin::media_button( 'wpel-cimg' ); ?>
				<p class="description"><?php esc_html_e( 'For example a picture of the brochure or flyer. Shown above the campaign name, and opens full size when clicked. Must start with https://. Paste an address, or press Browse Media Library to pick an image already uploaded to this site.', 'wp-event-list' ); ?></p></td>
		</tr>
		<tr>
			<th scope="row"><label for="wpel-cinfo"><?php esc_html_e( 'Event Details URL (optional)', 'wp-event-list' ); ?></label></th>
			<td><input type="url" id="wpel-cinfo" name="wpel[info_url]" class="large-text" maxlength="2048" pattern="https://.+" placeholder="https://" value="<?php echo esc_attr( $wpel_e['info_url'] ); ?>">
				<?php WPEL_Admin::media_button( 'wpel-cinfo' ); ?>
				<p class="description"><?php esc_html_e( 'A page or PDF with more information. Shown as an "Event Details" link that opens in a new tab. Must start with https://. Paste an address, or press Browse Media Library to pick a file (such as a PDF) already uploaded to this site.', 'wp-event-list' ); ?></p></td>
		</tr>
	</table>

	<h2><?php esc_html_e( 'Sign-ups', 'wp-event-list' ); ?></h2>
	<p class="description">
		<?php
		/* translators: %s: the site's time zone, e.g. America/New_York */
		echo esc_html( sprintf( __( 'Times are in the site time zone (%s), set under Settings > General.', 'wp-event-list' ), wp_timezone_string() ) );
		?>
	</p>
	<table class="form-table" role="presentation">
		<tr>
			<th scope="row"><label for="wpel-open"><?php esc_html_e( 'Sign-ups open', 'wp-event-list' ); ?></label></th>
			<td><input type="datetime-local" id="wpel-open" name="wpel[signup_open]" value="<?php echo esc_attr( $wpel_e['signup_open'] ); ?>">
				<p class="description"><?php esc_html_e( 'Optional, to delay the start. Must be before Sign-ups close and before the event date and time. Before this time the list shows when sign-ups open, and reservations are refused. Blank opens them straight away.', 'wp-event-list' ); ?></p></td>
		</tr>
		<tr>
			<th scope="row"><label for="wpel-close"><?php esc_html_e( 'Sign-ups close', 'wp-event-list' ); ?></label></th>
			<td><input type="datetime-local" id="wpel-close" name="wpel[signup_close]" value="<?php echo esc_attr( $wpel_e['signup_close'] ); ?>">
				<p class="description"><?php esc_html_e( 'Optional, and at or before the event date and time above. From this time reservations are refused and the list says sign-ups are closed. Blank closes sign-ups at the event date and time. The campaign leaves the list once both times have passed.', 'wp-event-list' ); ?></p></td>
		</tr>
		<tr>
			<th scope="row"><label for="wpel-max"><?php esc_html_e( 'Maximum per reservation', 'wp-event-list' ); ?></label></th>
			<td><input type="number" id="wpel-max" name="wpel[max_per_reservation]" min="1" max="<?php echo esc_attr( WPEL_Qty::HARD_MAX ); ?>" step="1" class="small-text" value="<?php echo esc_attr( $wpel_e['max_per_reservation'] ); ?>">
				<p class="description">
					<?php
					/* translators: %s: site-wide default */
					echo esc_html( sprintf( __( 'The most one person may reserve of an item at a time, 1 to 1,000,000. Blank uses the site default (%s).', 'wp-event-list' ), number_format_i18n( WPEL_Settings::max_per_reservation() ) ) );
					?>
				</p></td>
		</tr>
		<tr>
			<th scope="row"><label for="wpel-status"><?php esc_html_e( 'Status', 'wp-event-list' ); ?></label></th>
			<td><select id="wpel-status" name="wpel[status]">
				<option value="open" <?php selected( $wpel_e['status'], 'open' ); ?>><?php esc_html_e( 'Open: shown, and taking reservations between the times above', 'wp-event-list' ); ?></option>
				<option value="closed" <?php selected( $wpel_e['status'], 'closed' ); ?>><?php esc_html_e( 'Closed: hidden', 'wp-event-list' ); ?></option>
				<?php if ( 'archived' === $wpel_e['status'] ) : ?>
					<option value="archived" selected><?php esc_html_e( 'Archived: hidden, listed under Archived', 'wp-event-list' ); ?></option>
				<?php endif; ?>
			</select></td>
		</tr>
		<tr>
			<th scope="row"><label for="wpel-owner"><?php esc_html_e( 'Owner', 'wp-event-list' ); ?></label></th>
			<td>
				<?php if ( $wpel_reassign ) : ?>
					<select id="wpel-owner" name="wpel[owner_id]">
						<?php
						$wpel_owners = WPEL_Access::owners();
						if ( '' !== $wpel_e['owner_id'] && ! isset( $wpel_owners[ (int) $wpel_e['owner_id'] ] ) ) :
							// Current owner no longer allowed to manage campaigns: show it, but it cannot be saved again.
							?>
							<option value="" selected><?php esc_html_e( '(choose an owner)', 'wp-event-list' ); ?></option>
						<?php endif; ?>
						<?php foreach ( $wpel_owners as $wpel_uid => $wpel_uname ) : ?>
							<option value="<?php echo esc_attr( (int) $wpel_uid ); ?>" <?php selected( (int) $wpel_e['owner_id'], (int) $wpel_uid ); ?>><?php echo esc_html( $wpel_uname ); ?></option>
						<?php endforeach; ?>
					</select>
					<p class="description"><?php esc_html_e( 'Who runs this campaign. With "Own campaigns only" on in Settings, Authors, Contributors and Event List Managers see only the campaigns they own.', 'wp-event-list' ); ?></p>
				<?php else : ?>
					<?php echo esc_html( $wpel_event ? WPEL_Access::owner_name( $wpel_event ) : wp_get_current_user()->display_name ); ?>
					<p class="description"><?php esc_html_e( 'An Administrator or Editor can give this campaign to someone else.', 'wp-event-list' ); ?></p>
				<?php endif; ?>
			</td>
		</tr>
	</table>

	<h2 id="wpel-rsvp"><?php esc_html_e( 'Sign up to Attend', 'wp-event-list' ); ?></h2>
	<p class="description"><?php esc_html_e( 'Optional. Lets people say they are coming, and how many, without bringing anything. A campaign with this on and no items is an attend-only event. Sign-ups follow the same open and close times as above.', 'wp-event-list' ); ?></p>
	<table class="form-table" role="presentation">
		<tr>
			<th scope="row"><?php esc_html_e( 'Enable Sign up to Attend', 'wp-event-list' ); ?></th>
			<td><label for="wpel-rsvp-on"><input type="checkbox" id="wpel-rsvp-on" name="wpel[rsvp_enabled]" value="1" <?php checked( $wpel_rsvp_on ); ?>> <?php esc_html_e( 'Show a "Sign up to Attend" button for this campaign', 'wp-event-list' ); ?></label></td>
		</tr>
		<tr>
			<th scope="row"><label for="wpel-rsvp-max"><?php esc_html_e( 'Most people per sign-up', 'wp-event-list' ); ?></label></th>
			<td><input type="number" id="wpel-rsvp-max" name="wpel[rsvp_max]" min="1" max="<?php echo esc_attr( WPEL_Attendees::PARTY_CAP ); ?>" step="1" class="small-text" value="<?php echo esc_attr( $wpel_e['rsvp_max'] ); ?>">
				<p class="description">
					<?php
					/* translators: 1: largest value allowed, 2: default */
					echo esc_html( sprintf( __( 'The largest party one person may sign up, 1 to %1$s. Blank uses %2$s.', 'wp-event-list' ), number_format_i18n( WPEL_Attendees::PARTY_CAP ), number_format_i18n( WPEL_Attendees::PARTY_DEFAULT ) ) );
					?>
				</p></td>
		</tr>
	</table>
	<?php submit_button( $wpel_event ? __( 'Save Campaign', 'wp-event-list' ) : __( 'Create Campaign', 'wp-event-list' ) ); ?>
</form>

<?php
if ( ! $wpel_event ) {
	return; // Items are added once the campaign exists.
}

/* ----------------------------------------------------------------- Items. */
$wpel_items     = WPEL_Data::items( $wpel_eid );
$wpel_item_id   = WPEL_Util::id( WPEL_Util::get( 'item' ) );
$wpel_item      = $wpel_item_id ? WPEL_Data::item( $wpel_item_id ) : null;
$wpel_item      = ( $wpel_item && (int) $wpel_item->event_id === $wpel_eid ) ? $wpel_item : null;
$wpel_ikept     = WPEL_Admin::kept_input( 'item' );
$wpel_i         = array(
	'name'        => $wpel_pick( $wpel_ikept, 'name', $wpel_item ? $wpel_item->name : '' ),
	'description' => $wpel_pick( $wpel_ikept, 'description', $wpel_item ? $wpel_item->description : '' ),
	'image_url'   => $wpel_pick( $wpel_ikept, 'image_url', $wpel_item ? $wpel_item->image_url : '' ),
	'qty_needed'  => $wpel_pick( $wpel_ikept, 'qty_needed', $wpel_item ? (string) (int) $wpel_item->qty_needed : '1' ),
	'sort_order'  => $wpel_pick( $wpel_ikept, 'sort_order', $wpel_item ? (string) (int) $wpel_item->sort_order : (string) ( count( $wpel_items ) + 1 ) ),
);
?>
<h2 id="wpel-items"><?php esc_html_e( 'Items needed', 'wp-event-list' ); ?></h2>
<p class="description">
	<?php esc_html_e( 'Shortcode for this campaign:', 'wp-event-list' ); ?> <code>[event_list campaign="<?php echo esc_html( $wpel_eid ); ?>"]</code>
</p>
<?php if ( count( $wpel_items ) > 1 ) : ?>
	<p class="description wpel-order-help"><?php esc_html_e( 'To change the order, drag a row by its handle, or use the up and down buttons, then press Save order.', 'wp-event-list' ); ?></p>
<?php endif; ?>
<table class="widefat striped wpel-items-table" id="wpel-items-table">
	<thead><tr>
		<th class="wpel-col-move"><span class="screen-reader-text"><?php esc_html_e( 'Move', 'wp-event-list' ); ?></span></th>
		<th>#</th>
		<th><?php esc_html_e( 'Item', 'wp-event-list' ); ?></th>
		<th><?php esc_html_e( 'Description', 'wp-event-list' ); ?></th>
		<th><?php esc_html_e( 'Image', 'wp-event-list' ); ?></th>
		<th><?php esc_html_e( 'Needed', 'wp-event-list' ); ?></th>
		<th><?php esc_html_e( 'Reserved', 'wp-event-list' ); ?></th>
		<th><?php esc_html_e( 'Remaining', 'wp-event-list' ); ?></th>
		<th><?php esc_html_e( 'Actions', 'wp-event-list' ); ?></th>
	</tr></thead>
	<tbody>
	<?php if ( ! $wpel_items ) : ?>
		<tr><td colspan="9"><?php esc_html_e( 'No items yet. Add the first one below.', 'wp-event-list' ); ?></td></tr>
	<?php endif; ?>
	<?php
	$wpel_n = 0;
	foreach ( $wpel_items as $wpel_it ) :
		++$wpel_n;
		?>
		<tr class="wpel-item-row" data-item-id="<?php echo esc_attr( (int) $wpel_it->id ); ?>">
			<td class="wpel-col-move">
				<span class="wpel-handle" aria-hidden="true" title="<?php esc_attr_e( 'Drag to reorder', 'wp-event-list' ); ?>">&#x2630;</span>
				<button type="button" class="button-link wpel-move" data-dir="up"><span aria-hidden="true">&#9650;</span><span class="screen-reader-text"><?php /* translators: %s: item name */ echo esc_html( sprintf( __( 'Move %s up', 'wp-event-list' ), $wpel_it->name ) ); ?></span></button>
				<button type="button" class="button-link wpel-move" data-dir="down"><span aria-hidden="true">&#9660;</span><span class="screen-reader-text"><?php /* translators: %s: item name */ echo esc_html( sprintf( __( 'Move %s down', 'wp-event-list' ), $wpel_it->name ) ); ?></span></button>
			</td>
			<td class="wpel-pos"><?php echo esc_html( number_format_i18n( $wpel_n ) ); ?></td>
			<td><strong><?php echo esc_html( $wpel_it->name ); ?></strong></td>
			<td><?php echo esc_html( $wpel_it->description ); ?></td>
			<td class="wpel-col-img"><?php if ( '' !== (string) $wpel_it->image_url ) : ?><img src="<?php echo esc_url( $wpel_it->image_url, array( 'https' ) ); ?>" alt="" width="40" height="40" loading="lazy" referrerpolicy="no-referrer"><?php endif; ?></td>
			<td><?php echo esc_html( number_format_i18n( (int) $wpel_it->qty_needed ) ); ?></td>
			<td><?php echo esc_html( number_format_i18n( (int) $wpel_it->qty_reserved ) ); ?></td>
			<td><?php echo esc_html( number_format_i18n( WPEL_Data::remaining( $wpel_it ) ) ); ?></td>
			<td class="wpel-actions">
				<a class="button button-small" href="<?php echo esc_url( WPEL_Admin::url( 'wpel-events', array( 'edit' => $wpel_eid, 'item' => (int) $wpel_it->id ) ) . '#wpel-item-form' ); ?>"><?php esc_html_e( 'Edit', 'wp-event-list' ); ?></a>
				<?php if ( 0 === (int) $wpel_it->qty_reserved ) : ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return window.confirm(this.dataset.confirm);" data-confirm="<?php echo esc_attr__( 'Delete this item?', 'wp-event-list' ); ?>">
						<?php WPEL_Admin::form_fields( 'wpel_delete_item', (int) $wpel_it->id ); ?>
						<button type="submit" class="button button-small button-link-delete"><?php esc_html_e( 'Delete', 'wp-event-list' ); ?></button>
					</form>
				<?php endif; ?>
			</td>
		</tr>
	<?php endforeach; ?>
	</tbody>
</table>
<?php if ( count( $wpel_items ) > 1 ) : ?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="wpel-order-form" class="wpel-order-form">
		<?php WPEL_Admin::form_fields( 'wpel_reorder_items', $wpel_eid ); ?>
		<span id="wpel-order-inputs">
			<?php foreach ( $wpel_items as $wpel_it ) : ?>
				<input type="hidden" name="wpel_order[]" value="<?php echo esc_attr( (int) $wpel_it->id ); ?>">
			<?php endforeach; ?>
		</span>
		<button type="submit" class="button button-primary" id="wpel-order-save" disabled><?php esc_html_e( 'Save order', 'wp-event-list' ); ?></button>
		<span class="wpel-order-status" id="wpel-order-status" role="status" aria-live="polite" data-changed="<?php esc_attr_e( 'Order changed. Press Save order to keep it.', 'wp-event-list' ); ?>"></span>
	</form>
<?php endif; ?>

<?php
// After an item save, or when an item is opened to edit, the page opens at this
// form; focus its first field. Compared to a constant / a validated item only.
$wpel_jump = 'item' === WPEL_Util::get( 'jump' ) || null !== $wpel_item;
?>
<h3 id="wpel-item-form"><?php echo esc_html( $wpel_item ? __( 'Edit item', 'wp-event-list' ) : __( 'Add an item', 'wp-event-list' ) ); ?></h3>
<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="wpel-section">
	<?php WPEL_Admin::form_fields( 'wpel_save_item', $wpel_item ? (int) $wpel_item->id : 0 ); ?>
	<input type="hidden" name="wpel[event_id]" value="<?php echo esc_attr( $wpel_eid ); ?>">
	<table class="form-table" role="presentation">
		<tr>
			<th scope="row"><label for="wpel-iname"><?php esc_html_e( 'Item', 'wp-event-list' ); ?> <span class="required">*</span></label></th>
			<td><input type="text" id="wpel-iname" name="wpel[name]" class="regular-text" required maxlength="<?php echo esc_attr( WPEL_Data::ITEM_MAX ); ?>" value="<?php echo esc_attr( $wpel_i['name'] ); ?>"<?php echo $wpel_jump ? ' autofocus' : ''; ?>></td>
		</tr>
		<tr>
			<th scope="row"><label for="wpel-idesc"><?php esc_html_e( 'Description', 'wp-event-list' ); ?></label></th>
			<td><textarea id="wpel-idesc" name="wpel[description]" rows="2" class="large-text" maxlength="<?php echo esc_attr( WPEL_Data::ITEM_DESC ); ?>"><?php echo esc_textarea( $wpel_i['description'] ); ?></textarea></td>
		</tr>
		<tr>
			<th scope="row"><label for="wpel-iimg"><?php esc_html_e( 'Image URL (optional)', 'wp-event-list' ); ?></label></th>
			<td><input type="url" id="wpel-iimg" name="wpel[image_url]" class="large-text" maxlength="2048" pattern="https://.+" placeholder="https://" value="<?php echo esc_attr( $wpel_i['image_url'] ); ?>">
				<?php WPEL_Admin::media_button( 'wpel-iimg' ); ?>
				<p class="description"><?php esc_html_e( 'A thumbnail shown next to the item. Must start with https://. Press Browse Media Library to pick an image already on this site, or paste the address of any https image you have permission to use.', 'wp-event-list' ); ?></p></td>
		</tr>
		<tr>
			<th scope="row"><label for="wpel-iqty"><?php esc_html_e( 'Quantity needed', 'wp-event-list' ); ?> <span class="required">*</span></label></th>
			<td><input type="number" id="wpel-iqty" name="wpel[qty_needed]" class="small-text" required min="<?php echo esc_attr( $wpel_item ? max( 1, (int) $wpel_item->qty_reserved ) : 1 ); ?>" max="<?php echo esc_attr( WPEL_Qty::HARD_MAX ); ?>" step="1" value="<?php echo esc_attr( $wpel_i['qty_needed'] ); ?>">
				<p class="description"><?php esc_html_e( '1 to 1,000,000, and never less than what is already reserved.', 'wp-event-list' ); ?></p></td>
		</tr>
		<tr>
			<th scope="row"><label for="wpel-isort"><?php esc_html_e( 'Sort order', 'wp-event-list' ); ?></label></th>
			<td><input type="number" id="wpel-isort" name="wpel[sort_order]" class="small-text" min="0" max="<?php echo esc_attr( WPEL_Data::SORT_MAX ); ?>" step="1" aria-describedby="wpel-isort-help" value="<?php echo esc_attr( $wpel_i['sort_order'] ); ?>">
				<p class="description" id="wpel-isort-help"><?php esc_html_e( 'Where this item appears in the list: lower numbers show first (0 to 9,999). The # column on the public list is just the position, not this number.', 'wp-event-list' ); ?></p></td>
		</tr>
	</table>
	<?php submit_button( $wpel_item ? __( 'Save Item', 'wp-event-list' ) : __( 'Add Item', 'wp-event-list' ), 'primary', 'submit', false ); ?>
	<?php if ( $wpel_item ) : ?>
		<a class="button" href="<?php echo esc_url( WPEL_Admin::url( 'wpel-events', array( 'edit' => $wpel_eid ) ) . '#wpel-items' ); ?>"><?php esc_html_e( 'Cancel', 'wp-event-list' ); ?></a>
	<?php endif; ?>
</form>

<?php
$wpel_is_archived = 'archived' === $wpel_event->status;
$wpel_res_count   = WPEL_Data::reservation_count( $wpel_eid );
$wpel_att_count   = WPEL_Attendees::count_for( $wpel_eid );
$wpel_reports     = current_user_can( WPEL_DB::CAP_REPORTS );
?>
<h2 id="wpel-attendance"><?php esc_html_e( 'Attendance and check-in', 'wp-event-list' ); ?></h2>
<p>
	<?php
	/* translators: 1: number of people attending, 2: number of sign-ups */
	echo esc_html( sprintf( __( 'Signed up to attend: %1$s people (%2$s sign-ups, including cancelled).', 'wp-event-list' ), number_format_i18n( WPEL_Attendees::headcount( $wpel_eid ) ), number_format_i18n( $wpel_att_count ) ) );
	?>
</p>
<?php if ( $wpel_reports ) : ?>
	<p>
		<a class="button" href="<?php echo esc_url( WPEL_Admin::url( 'wpel-attendees', array( 'event_id' => $wpel_eid ) ) ); ?>"><?php esc_html_e( 'Attendees report', 'wp-event-list' ); ?></a>
		<a class="button" href="<?php echo esc_url( WPEL_Admin::url( 'wpel-checkin', array( 'event_id' => $wpel_eid ) ) ); ?>"><?php esc_html_e( 'Printable check-in sheet', 'wp-event-list' ); ?></a>
	</p>
<?php endif; ?>

<h2 id="wpel-duplicate"><?php esc_html_e( 'Duplicate', 'wp-event-list' ); ?></h2>
<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
	<?php WPEL_Admin::form_fields( 'wpel_duplicate_event', $wpel_eid ); ?>
	<p class="description"><?php esc_html_e( 'Run this event again: makes a copy of the campaign and its items with nothing reserved, set to Closed, and opens it so you can enter the new date. Reservations are not copied.', 'wp-event-list' ); ?></p>
	<?php submit_button( __( 'Duplicate Campaign', 'wp-event-list' ), 'secondary', 'submit', false ); ?>
</form>

<h2 id="wpel-archive"><?php esc_html_e( 'Archive or delete', 'wp-event-list' ); ?></h2>
<?php if ( ! $wpel_is_archived ) : ?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<?php WPEL_Admin::form_fields( 'wpel_archive_event', $wpel_eid ); ?>
		<p class="description"><?php esc_html_e( 'Archive a campaign once it is over: it disappears from the Event List page and moves to the Archived list. Its items and reservations are kept, and you can restore it at any time.', 'wp-event-list' ); ?></p>
		<?php submit_button( __( 'Archive Campaign', 'wp-event-list' ), 'secondary', 'submit', false ); ?>
	</form>
	<?php if ( 0 === $wpel_res_count && 0 === $wpel_att_count ) : ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return window.confirm(this.dataset.confirm);" data-confirm="<?php echo esc_attr__( 'Delete this campaign and all its items? This cannot be undone.', 'wp-event-list' ); ?>">
			<?php WPEL_Admin::form_fields( 'wpel_delete_event', $wpel_eid ); ?>
			<p class="description"><?php esc_html_e( 'Nobody has reserved anything or signed up to attend yet, so this campaign can be deleted straight away.', 'wp-event-list' ); ?></p>
			<?php submit_button( __( 'Delete Campaign', 'wp-event-list' ), 'delete', 'submit', false ); ?>
		</form>
	<?php endif; ?>
<?php else : ?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<?php WPEL_Admin::form_fields( 'wpel_restore_event', $wpel_eid ); ?>
		<p class="description"><?php esc_html_e( 'This campaign is archived. Restoring it brings it back to the main list with status Closed.', 'wp-event-list' ); ?></p>
		<?php submit_button( __( 'Restore Campaign', 'wp-event-list' ), 'secondary', 'submit', false ); ?>
	</form>
	<?php if ( current_user_can( 'manage_options' ) ) : ?>
		<div class="wpel-danger" id="wpel-purge">
			<h3><?php esc_html_e( 'Delete permanently', 'wp-event-list' ); ?></h3>
			<p>
				<?php
				/* translators: 1: number of items, 2: number of reservations, 3: number of attendance sign-ups */
				echo esc_html( sprintf( __( 'This deletes the campaign, its %1$s items, its %2$s reservations and its %3$s attendance sign-ups, including the names, emails and phone numbers people gave. It cannot be undone.', 'wp-event-list' ), number_format_i18n( count( $wpel_items ) ), number_format_i18n( $wpel_res_count ), number_format_i18n( $wpel_att_count ) ) );
				?>
			</p>
			<?php if ( $wpel_reports && $wpel_res_count > 0 ) : // Same capability the export handler checks. ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<?php WPEL_Admin::form_fields( 'wpel_export' ); ?>
					<input type="hidden" name="wpel[event_id]" value="<?php echo esc_attr( $wpel_eid ); ?>">
					<p><strong><?php esc_html_e( 'Step 1 (recommended):', 'wp-event-list' ); ?></strong> <?php esc_html_e( 'keep a copy of the reservations.', 'wp-event-list' ); ?>
						<button type="submit" class="button"><?php esc_html_e( 'Download CSV', 'wp-event-list' ); ?></button></p>
				</form>
			<?php endif; ?>
			<?php if ( $wpel_reports && $wpel_att_count > 0 ) : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<?php WPEL_Admin::form_fields( 'wpel_export_attendees' ); ?>
					<input type="hidden" name="wpel[event_id]" value="<?php echo esc_attr( $wpel_eid ); ?>">
					<p><strong><?php esc_html_e( 'Step 1 (recommended):', 'wp-event-list' ); ?></strong> <?php esc_html_e( 'keep a copy of the attendance sign-ups.', 'wp-event-list' ); ?>
						<button type="submit" class="button"><?php esc_html_e( 'Download attendees CSV', 'wp-event-list' ); ?></button></p>
				</form>
			<?php endif; ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return window.confirm(this.dataset.confirm);" data-confirm="<?php echo esc_attr__( 'Delete this campaign, its items and all its reservations permanently?', 'wp-event-list' ); ?>">
				<?php WPEL_Admin::form_fields( 'wpel_purge_event', $wpel_eid ); ?>
				<?php if ( $wpel_reports && ( $wpel_res_count > 0 || $wpel_att_count > 0 ) ) : ?>
					<p><strong><?php esc_html_e( 'Step 2:', 'wp-event-list' ); ?></strong></p>
				<?php endif; ?>
				<p><label><input type="checkbox" name="wpel[purge_ack]" value="1" required> <?php esc_html_e( 'I understand this permanently deletes this campaign, its items, its reservations and its attendance sign-ups.', 'wp-event-list' ); ?></label></p>
				<p><label for="wpel-purge-phrase"><?php esc_html_e( 'Type DELETE to confirm:', 'wp-event-list' ); ?></label>
					<input type="text" id="wpel-purge-phrase" name="wpel[purge_phrase]" class="regular-text" autocomplete="off" required maxlength="20" pattern="DELETE"></p>
				<?php submit_button( __( 'Delete Permanently', 'wp-event-list' ), 'delete', 'submit', false ); ?>
			</form>
		</div>
	<?php else : ?>
		<p class="description"><?php esc_html_e( 'An Administrator can delete this campaign permanently, with its items and reservations.', 'wp-event-list' ); ?></p>
	<?php endif; ?>
<?php endif; ?>
