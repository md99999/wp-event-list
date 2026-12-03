<?php
/**
 * Event List - Events & Items. Lists events, or edits one event and its items
 * (?edit=new | ?edit=<id>, optionally &item=<id>). Every value is escaped here.
 *
 * @package WPEventList
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$wpel_edit_raw = WPEL_Util::get( 'edit' );
$wpel_is_new   = 'new' === $wpel_edit_raw;
$wpel_edit_id  = WPEL_Util::id( $wpel_edit_raw );
$wpel_event    = $wpel_edit_id ? WPEL_Data::event( $wpel_edit_id ) : null;

/** Value for a field: kept input after a refused save, else the record, else ''. */
$wpel_pick = function ( array $kept, $key, $fallback ) {
	if ( isset( $kept[ $key ] ) && is_string( $kept[ $key ] ) ) {
		return WPEL_Util::cap( wp_unslash( $kept[ $key ] ), 2048 ); // Escaped where printed.
	}
	return (string) $fallback;
};

/* ------------------------------------------------------------------ List. */
if ( ! $wpel_is_new && ! $wpel_event ) :
	$wpel_filter = WPEL_Util::id( WPEL_Util::get( 'campaign_id' ) );
	$wpel_events = WPEL_Data::events( $wpel_filter );
	?>
	<h1 class="wp-heading-inline"><?php esc_html_e( 'Event List - Events & Items', 'wp-event-list' ); ?></h1>
	<a href="<?php echo esc_url( WPEL_Admin::url( 'wpel-events', array( 'edit' => 'new' ) ) ); ?>" class="page-title-action"><?php esc_html_e( 'Add Event', 'wp-event-list' ); ?></a>
	<hr class="wp-header-end">

	<form method="get" class="wpel-filters">
		<input type="hidden" name="page" value="wpel-events">
		<label for="wpel-f-campaign" class="screen-reader-text"><?php esc_html_e( 'Campaign', 'wp-event-list' ); ?></label>
		<select id="wpel-f-campaign" name="campaign_id">
			<option value=""><?php esc_html_e( 'All campaigns', 'wp-event-list' ); ?></option>
			<?php foreach ( WPEL_Data::campaigns() as $wpel_c ) : ?>
				<option value="<?php echo esc_attr( (int) $wpel_c->id ); ?>" <?php selected( $wpel_filter, (int) $wpel_c->id ); ?>><?php echo esc_html( $wpel_c->name ); ?></option>
			<?php endforeach; ?>
		</select>
		<?php submit_button( __( 'Filter', 'wp-event-list' ), 'secondary', '', false ); ?>
	</form>

	<p class="description"><?php esc_html_e( 'Show a list on any page or post with the shortcode [event_list] (every open event), [event_list campaign="ID"] or [event_list event="ID"].', 'wp-event-list' ); ?></p>

	<table class="widefat striped">
		<thead><tr>
			<th><?php esc_html_e( 'Event', 'wp-event-list' ); ?></th>
			<th><?php esc_html_e( 'Campaign', 'wp-event-list' ); ?></th>
			<th><?php esc_html_e( 'Date and time', 'wp-event-list' ); ?></th>
			<th><?php esc_html_e( 'Status', 'wp-event-list' ); ?></th>
			<th><?php esc_html_e( 'Items', 'wp-event-list' ); ?></th>
			<th><?php esc_html_e( 'Reserved / needed', 'wp-event-list' ); ?></th>
			<th><?php esc_html_e( 'Shortcode', 'wp-event-list' ); ?></th>
		</tr></thead>
		<tbody>
		<?php if ( ! $wpel_events ) : ?>
			<tr><td colspan="7"><?php esc_html_e( 'No events yet. Press "Add Event" to create one.', 'wp-event-list' ); ?></td></tr>
		<?php endif; ?>
		<?php foreach ( $wpel_events as $wpel_ev ) : ?>
			<tr>
				<td><strong><a href="<?php echo esc_url( WPEL_Admin::url( 'wpel-events', array( 'edit' => (int) $wpel_ev->id ) ) ); ?>"><?php echo esc_html( $wpel_ev->title ); ?></a></strong></td>
				<td><?php echo esc_html( (string) $wpel_ev->campaign_name ); ?></td>
				<td><?php echo esc_html( WPEL_Util::fmt_datetime( $wpel_ev->event_start ) ); ?></td>
				<td><span class="wpel-status wpel-status-<?php echo esc_attr( $wpel_ev->status ); ?>"><?php echo esc_html( 'open' === $wpel_ev->status ? __( 'Open', 'wp-event-list' ) : __( 'Closed', 'wp-event-list' ) ); ?></span></td>
				<td><?php echo esc_html( number_format_i18n( (int) $wpel_ev->item_count ) ); ?></td>
				<td><?php echo esc_html( number_format_i18n( (int) $wpel_ev->total_reserved ) . ' / ' . number_format_i18n( (int) $wpel_ev->total_needed ) ); ?></td>
				<td><code>[event_list event="<?php echo esc_html( (int) $wpel_ev->id ); ?>"]</code></td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>
	<?php
	return;
endif;

/* ------------------------------------------------------------ Event form. */
$wpel_eid  = $wpel_event ? (int) $wpel_event->id : 0;
$wpel_kept = WPEL_Admin::kept_input( 'event' );
$wpel_e    = array(
	'title'               => $wpel_pick( $wpel_kept, 'title', $wpel_event ? $wpel_event->title : '' ),
	'campaign_id'         => (int) $wpel_pick( $wpel_kept, 'campaign_id', $wpel_event ? (int) $wpel_event->campaign_id : 0 ),
	'event_start'         => $wpel_pick( $wpel_kept, 'event_start', $wpel_event ? WPEL_Util::to_input_datetime( $wpel_event->event_start ) : '' ),
	'signup_close'        => $wpel_pick( $wpel_kept, 'signup_close', $wpel_event ? WPEL_Util::to_input_datetime( $wpel_event->signup_close ) : '' ),
	'location'            => $wpel_pick( $wpel_kept, 'location', $wpel_event ? $wpel_event->location : '' ),
	'description'         => $wpel_pick( $wpel_kept, 'description', $wpel_event ? $wpel_event->description : '' ),
	'max_per_reservation' => $wpel_pick( $wpel_kept, 'max_per_reservation', ( $wpel_event && (int) $wpel_event->max_per_reservation > 0 ) ? (string) (int) $wpel_event->max_per_reservation : '' ),
	'status'              => $wpel_pick( $wpel_kept, 'status', $wpel_event ? $wpel_event->status : 'open' ),
);
?>
<h1><?php echo esc_html( $wpel_event ? __( 'Edit Event', 'wp-event-list' ) : __( 'Add Event', 'wp-event-list' ) ); ?></h1>
<p><a href="<?php echo esc_url( WPEL_Admin::url( 'wpel-events' ) ); ?>">&larr; <?php esc_html_e( 'All events', 'wp-event-list' ); ?></a></p>

<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="wpel-section">
	<?php WPEL_Admin::form_fields( 'wpel_save_event', $wpel_eid ); ?>
	<table class="form-table" role="presentation">
		<tr>
			<th scope="row"><label for="wpel-title"><?php esc_html_e( 'Event name', 'wp-event-list' ); ?> <span class="required">*</span></label></th>
			<td><input type="text" id="wpel-title" name="wpel[title]" class="regular-text" required maxlength="<?php echo esc_attr( WPEL_Data::TITLE_MAX ); ?>" value="<?php echo esc_attr( $wpel_e['title'] ); ?>"></td>
		</tr>
		<tr>
			<th scope="row"><label for="wpel-campaign"><?php esc_html_e( 'Campaign', 'wp-event-list' ); ?></label></th>
			<td>
				<select id="wpel-campaign" name="wpel[campaign_id]">
					<option value=""><?php esc_html_e( '(none)', 'wp-event-list' ); ?></option>
					<?php foreach ( WPEL_Data::campaigns() as $wpel_c ) : ?>
						<option value="<?php echo esc_attr( (int) $wpel_c->id ); ?>" <?php selected( $wpel_e['campaign_id'], (int) $wpel_c->id ); ?>><?php echo esc_html( $wpel_c->name . ( $wpel_c->is_active ? '' : ' ' . __( '(inactive)', 'wp-event-list' ) ) ); ?></option>
					<?php endforeach; ?>
				</select>
				<p class="description"><a href="<?php echo esc_url( WPEL_Admin::url( 'wpel-campaigns' ) ); ?>"><?php esc_html_e( 'Manage campaigns', 'wp-event-list' ); ?></a></p>
			</td>
		</tr>
		<tr>
			<th scope="row"><label for="wpel-start"><?php esc_html_e( 'Date and time', 'wp-event-list' ); ?> <span class="required">*</span></label></th>
			<td><input type="datetime-local" id="wpel-start" name="wpel[event_start]" required value="<?php echo esc_attr( $wpel_e['event_start'] ); ?>"></td>
		</tr>
		<tr>
			<th scope="row"><label for="wpel-close"><?php esc_html_e( 'Sign-ups close', 'wp-event-list' ); ?></label></th>
			<td><input type="datetime-local" id="wpel-close" name="wpel[signup_close]" value="<?php echo esc_attr( $wpel_e['signup_close'] ); ?>">
				<p class="description"><?php esc_html_e( 'Optional. After this time the list is hidden and no more reservations are taken.', 'wp-event-list' ); ?></p></td>
		</tr>
		<tr>
			<th scope="row"><label for="wpel-location"><?php esc_html_e( 'Location', 'wp-event-list' ); ?></label></th>
			<td><input type="text" id="wpel-location" name="wpel[location]" class="regular-text" maxlength="<?php echo esc_attr( WPEL_Data::LOCATION_MAX ); ?>" value="<?php echo esc_attr( $wpel_e['location'] ); ?>"></td>
		</tr>
		<tr>
			<th scope="row"><label for="wpel-desc"><?php esc_html_e( 'Description', 'wp-event-list' ); ?></label></th>
			<td><textarea id="wpel-desc" name="wpel[description]" rows="4" class="large-text" maxlength="<?php echo esc_attr( WPEL_Data::EVENT_DESC ); ?>"><?php echo esc_textarea( $wpel_e['description'] ); ?></textarea></td>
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
				<option value="open" <?php selected( $wpel_e['status'], 'open' ); ?>><?php esc_html_e( 'Open: shown and taking reservations', 'wp-event-list' ); ?></option>
				<option value="closed" <?php selected( $wpel_e['status'], 'closed' ); ?>><?php esc_html_e( 'Closed: hidden', 'wp-event-list' ); ?></option>
			</select></td>
		</tr>
	</table>
	<?php submit_button( $wpel_event ? __( 'Save Event', 'wp-event-list' ) : __( 'Create Event', 'wp-event-list' ) ); ?>
</form>

<?php
if ( ! $wpel_event ) {
	return; // Items are added once the event exists.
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
	<?php esc_html_e( 'Shortcode for this event:', 'wp-event-list' ); ?> <code>[event_list event="<?php echo esc_html( $wpel_eid ); ?>"]</code>
</p>
<table class="widefat striped">
	<thead><tr>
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
		<tr><td colspan="8"><?php esc_html_e( 'No items yet. Add the first one below.', 'wp-event-list' ); ?></td></tr>
	<?php endif; ?>
	<?php
	$wpel_n = 0;
	foreach ( $wpel_items as $wpel_it ) :
		++$wpel_n;
		?>
		<tr>
			<td><?php echo esc_html( number_format_i18n( $wpel_n ) ); ?></td>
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

<h3 id="wpel-item-form"><?php echo esc_html( $wpel_item ? __( 'Edit item', 'wp-event-list' ) : __( 'Add an item', 'wp-event-list' ) ); ?></h3>
<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="wpel-section">
	<?php WPEL_Admin::form_fields( 'wpel_save_item', $wpel_item ? (int) $wpel_item->id : 0 ); ?>
	<input type="hidden" name="wpel[event_id]" value="<?php echo esc_attr( $wpel_eid ); ?>">
	<table class="form-table" role="presentation">
		<tr>
			<th scope="row"><label for="wpel-iname"><?php esc_html_e( 'Item', 'wp-event-list' ); ?> <span class="required">*</span></label></th>
			<td><input type="text" id="wpel-iname" name="wpel[name]" class="regular-text" required maxlength="<?php echo esc_attr( WPEL_Data::ITEM_MAX ); ?>" value="<?php echo esc_attr( $wpel_i['name'] ); ?>"></td>
		</tr>
		<tr>
			<th scope="row"><label for="wpel-idesc"><?php esc_html_e( 'Description', 'wp-event-list' ); ?></label></th>
			<td><textarea id="wpel-idesc" name="wpel[description]" rows="2" class="large-text" maxlength="<?php echo esc_attr( WPEL_Data::ITEM_DESC ); ?>"><?php echo esc_textarea( $wpel_i['description'] ); ?></textarea></td>
		</tr>
		<tr>
			<th scope="row"><label for="wpel-iimg"><?php esc_html_e( 'Image URL (optional)', 'wp-event-list' ); ?></label></th>
			<td><input type="url" id="wpel-iimg" name="wpel[image_url]" class="large-text" maxlength="2048" pattern="https://.+" placeholder="https://" value="<?php echo esc_attr( $wpel_i['image_url'] ); ?>">
				<p class="description"><?php esc_html_e( 'A thumbnail shown next to the item. Must start with https://. Copy the address of an image in your Media Library, or any https image you have permission to use.', 'wp-event-list' ); ?></p></td>
		</tr>
		<tr>
			<th scope="row"><label for="wpel-iqty"><?php esc_html_e( 'Quantity needed', 'wp-event-list' ); ?> <span class="required">*</span></label></th>
			<td><input type="number" id="wpel-iqty" name="wpel[qty_needed]" class="small-text" required min="<?php echo esc_attr( $wpel_item ? max( 1, (int) $wpel_item->qty_reserved ) : 1 ); ?>" max="<?php echo esc_attr( WPEL_Qty::HARD_MAX ); ?>" step="1" value="<?php echo esc_attr( $wpel_i['qty_needed'] ); ?>">
				<p class="description"><?php esc_html_e( '1 to 1,000,000, and never less than what is already reserved.', 'wp-event-list' ); ?></p></td>
		</tr>
		<tr>
			<th scope="row"><label for="wpel-isort"><?php esc_html_e( 'Order', 'wp-event-list' ); ?></label></th>
			<td><input type="number" id="wpel-isort" name="wpel[sort_order]" class="small-text" min="0" max="<?php echo esc_attr( WPEL_Data::SORT_MAX ); ?>" step="1" value="<?php echo esc_attr( $wpel_i['sort_order'] ); ?>"></td>
		</tr>
	</table>
	<?php submit_button( $wpel_item ? __( 'Save Item', 'wp-event-list' ) : __( 'Add Item', 'wp-event-list' ), 'primary', 'submit', false ); ?>
	<?php if ( $wpel_item ) : ?>
		<a class="button" href="<?php echo esc_url( WPEL_Admin::url( 'wpel-events', array( 'edit' => $wpel_eid ) ) . '#wpel-items' ); ?>"><?php esc_html_e( 'Cancel', 'wp-event-list' ); ?></a>
	<?php endif; ?>
</form>

<h2><?php esc_html_e( 'Delete event', 'wp-event-list' ); ?></h2>
<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return window.confirm(this.dataset.confirm);" data-confirm="<?php echo esc_attr__( 'Delete this event and all its items? This cannot be undone.', 'wp-event-list' ); ?>">
	<?php WPEL_Admin::form_fields( 'wpel_delete_event', $wpel_eid ); ?>
	<p class="description"><?php esc_html_e( 'Only possible while nobody has reserved anything for it. Otherwise set the status to Closed; its reservations stay in the report.', 'wp-event-list' ); ?></p>
	<?php submit_button( __( 'Delete Event', 'wp-event-list' ), 'delete', 'submit', false ); ?>
</form>
