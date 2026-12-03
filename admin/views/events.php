<?php
/**
 * Needs List - Events & Items. Lists events, or edits one event and its items
 * (?edit=new | ?edit=<id>, optionally &item=<id>). Every value is escaped here.
 *
 * @package WPNeedsList
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$wpnl_edit_raw = WPNL_Util::get( 'edit' );
$wpnl_is_new   = 'new' === $wpnl_edit_raw;
$wpnl_edit_id  = WPNL_Util::id( $wpnl_edit_raw );
$wpnl_event    = $wpnl_edit_id ? WPNL_Data::event( $wpnl_edit_id ) : null;

/** Value for a field: kept input after a refused save, else the record, else ''. */
$wpnl_pick = function ( array $kept, $key, $fallback ) {
	if ( isset( $kept[ $key ] ) && is_string( $kept[ $key ] ) ) {
		return WPNL_Util::cap( wp_unslash( $kept[ $key ] ), 2048 ); // Escaped where printed.
	}
	return (string) $fallback;
};

/* ------------------------------------------------------------------ List. */
if ( ! $wpnl_is_new && ! $wpnl_event ) :
	$wpnl_filter = WPNL_Util::id( WPNL_Util::get( 'campaign_id' ) );
	$wpnl_events = WPNL_Data::events( $wpnl_filter );
	?>
	<h1 class="wp-heading-inline"><?php esc_html_e( 'Needs List - Events & Items', 'wp-needs-list' ); ?></h1>
	<a href="<?php echo esc_url( WPNL_Admin::url( 'wpnl-events', array( 'edit' => 'new' ) ) ); ?>" class="page-title-action"><?php esc_html_e( 'Add Event', 'wp-needs-list' ); ?></a>
	<hr class="wp-header-end">

	<form method="get" class="wpnl-filters">
		<input type="hidden" name="page" value="wpnl-events">
		<label for="wpnl-f-campaign" class="screen-reader-text"><?php esc_html_e( 'Campaign', 'wp-needs-list' ); ?></label>
		<select id="wpnl-f-campaign" name="campaign_id">
			<option value=""><?php esc_html_e( 'All campaigns', 'wp-needs-list' ); ?></option>
			<?php foreach ( WPNL_Data::campaigns() as $wpnl_c ) : ?>
				<option value="<?php echo esc_attr( (int) $wpnl_c->id ); ?>" <?php selected( $wpnl_filter, (int) $wpnl_c->id ); ?>><?php echo esc_html( $wpnl_c->name ); ?></option>
			<?php endforeach; ?>
		</select>
		<?php submit_button( __( 'Filter', 'wp-needs-list' ), 'secondary', '', false ); ?>
	</form>

	<p class="description"><?php esc_html_e( 'Show a list on any page or post with the shortcode [needs_list] (every open event), [needs_list campaign="ID"] or [needs_list event="ID"].', 'wp-needs-list' ); ?></p>

	<table class="widefat striped">
		<thead><tr>
			<th><?php esc_html_e( 'Event', 'wp-needs-list' ); ?></th>
			<th><?php esc_html_e( 'Campaign', 'wp-needs-list' ); ?></th>
			<th><?php esc_html_e( 'Date and time', 'wp-needs-list' ); ?></th>
			<th><?php esc_html_e( 'Status', 'wp-needs-list' ); ?></th>
			<th><?php esc_html_e( 'Items', 'wp-needs-list' ); ?></th>
			<th><?php esc_html_e( 'Reserved / needed', 'wp-needs-list' ); ?></th>
			<th><?php esc_html_e( 'Shortcode', 'wp-needs-list' ); ?></th>
		</tr></thead>
		<tbody>
		<?php if ( ! $wpnl_events ) : ?>
			<tr><td colspan="7"><?php esc_html_e( 'No events yet. Press "Add Event" to create one.', 'wp-needs-list' ); ?></td></tr>
		<?php endif; ?>
		<?php foreach ( $wpnl_events as $wpnl_ev ) : ?>
			<tr>
				<td><strong><a href="<?php echo esc_url( WPNL_Admin::url( 'wpnl-events', array( 'edit' => (int) $wpnl_ev->id ) ) ); ?>"><?php echo esc_html( $wpnl_ev->title ); ?></a></strong></td>
				<td><?php echo esc_html( (string) $wpnl_ev->campaign_name ); ?></td>
				<td><?php echo esc_html( WPNL_Util::fmt_datetime( $wpnl_ev->event_start ) ); ?></td>
				<td><span class="wpnl-status wpnl-status-<?php echo esc_attr( $wpnl_ev->status ); ?>"><?php echo esc_html( 'open' === $wpnl_ev->status ? __( 'Open', 'wp-needs-list' ) : __( 'Closed', 'wp-needs-list' ) ); ?></span></td>
				<td><?php echo esc_html( number_format_i18n( (int) $wpnl_ev->item_count ) ); ?></td>
				<td><?php echo esc_html( number_format_i18n( (int) $wpnl_ev->total_reserved ) . ' / ' . number_format_i18n( (int) $wpnl_ev->total_needed ) ); ?></td>
				<td><code>[needs_list event="<?php echo esc_html( (int) $wpnl_ev->id ); ?>"]</code></td>
			</tr>
		<?php endforeach; ?>
		</tbody>
	</table>
	<?php
	return;
endif;

/* ------------------------------------------------------------ Event form. */
$wpnl_eid  = $wpnl_event ? (int) $wpnl_event->id : 0;
$wpnl_kept = WPNL_Admin::kept_input( 'event' );
$wpnl_e    = array(
	'title'               => $wpnl_pick( $wpnl_kept, 'title', $wpnl_event ? $wpnl_event->title : '' ),
	'campaign_id'         => (int) $wpnl_pick( $wpnl_kept, 'campaign_id', $wpnl_event ? (int) $wpnl_event->campaign_id : 0 ),
	'event_start'         => $wpnl_pick( $wpnl_kept, 'event_start', $wpnl_event ? WPNL_Util::to_input_datetime( $wpnl_event->event_start ) : '' ),
	'signup_close'        => $wpnl_pick( $wpnl_kept, 'signup_close', $wpnl_event ? WPNL_Util::to_input_datetime( $wpnl_event->signup_close ) : '' ),
	'location'            => $wpnl_pick( $wpnl_kept, 'location', $wpnl_event ? $wpnl_event->location : '' ),
	'description'         => $wpnl_pick( $wpnl_kept, 'description', $wpnl_event ? $wpnl_event->description : '' ),
	'max_per_reservation' => $wpnl_pick( $wpnl_kept, 'max_per_reservation', ( $wpnl_event && (int) $wpnl_event->max_per_reservation > 0 ) ? (string) (int) $wpnl_event->max_per_reservation : '' ),
	'status'              => $wpnl_pick( $wpnl_kept, 'status', $wpnl_event ? $wpnl_event->status : 'open' ),
);
?>
<h1><?php echo esc_html( $wpnl_event ? __( 'Edit Event', 'wp-needs-list' ) : __( 'Add Event', 'wp-needs-list' ) ); ?></h1>
<p><a href="<?php echo esc_url( WPNL_Admin::url( 'wpnl-events' ) ); ?>">&larr; <?php esc_html_e( 'All events', 'wp-needs-list' ); ?></a></p>

<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="wpnl-section">
	<?php WPNL_Admin::form_fields( 'wpnl_save_event', $wpnl_eid ); ?>
	<table class="form-table" role="presentation">
		<tr>
			<th scope="row"><label for="wpnl-title"><?php esc_html_e( 'Event name', 'wp-needs-list' ); ?> <span class="required">*</span></label></th>
			<td><input type="text" id="wpnl-title" name="wpnl[title]" class="regular-text" required maxlength="<?php echo esc_attr( WPNL_Data::TITLE_MAX ); ?>" value="<?php echo esc_attr( $wpnl_e['title'] ); ?>"></td>
		</tr>
		<tr>
			<th scope="row"><label for="wpnl-campaign"><?php esc_html_e( 'Campaign', 'wp-needs-list' ); ?></label></th>
			<td>
				<select id="wpnl-campaign" name="wpnl[campaign_id]">
					<option value=""><?php esc_html_e( '(none)', 'wp-needs-list' ); ?></option>
					<?php foreach ( WPNL_Data::campaigns() as $wpnl_c ) : ?>
						<option value="<?php echo esc_attr( (int) $wpnl_c->id ); ?>" <?php selected( $wpnl_e['campaign_id'], (int) $wpnl_c->id ); ?>><?php echo esc_html( $wpnl_c->name . ( $wpnl_c->is_active ? '' : ' ' . __( '(inactive)', 'wp-needs-list' ) ) ); ?></option>
					<?php endforeach; ?>
				</select>
				<p class="description"><a href="<?php echo esc_url( WPNL_Admin::url( 'wpnl-campaigns' ) ); ?>"><?php esc_html_e( 'Manage campaigns', 'wp-needs-list' ); ?></a></p>
			</td>
		</tr>
		<tr>
			<th scope="row"><label for="wpnl-start"><?php esc_html_e( 'Date and time', 'wp-needs-list' ); ?> <span class="required">*</span></label></th>
			<td><input type="datetime-local" id="wpnl-start" name="wpnl[event_start]" required value="<?php echo esc_attr( $wpnl_e['event_start'] ); ?>"></td>
		</tr>
		<tr>
			<th scope="row"><label for="wpnl-close"><?php esc_html_e( 'Sign-ups close', 'wp-needs-list' ); ?></label></th>
			<td><input type="datetime-local" id="wpnl-close" name="wpnl[signup_close]" value="<?php echo esc_attr( $wpnl_e['signup_close'] ); ?>">
				<p class="description"><?php esc_html_e( 'Optional. After this time the list is hidden and no more reservations are taken.', 'wp-needs-list' ); ?></p></td>
		</tr>
		<tr>
			<th scope="row"><label for="wpnl-location"><?php esc_html_e( 'Location', 'wp-needs-list' ); ?></label></th>
			<td><input type="text" id="wpnl-location" name="wpnl[location]" class="regular-text" maxlength="<?php echo esc_attr( WPNL_Data::LOCATION_MAX ); ?>" value="<?php echo esc_attr( $wpnl_e['location'] ); ?>"></td>
		</tr>
		<tr>
			<th scope="row"><label for="wpnl-desc"><?php esc_html_e( 'Description', 'wp-needs-list' ); ?></label></th>
			<td><textarea id="wpnl-desc" name="wpnl[description]" rows="4" class="large-text" maxlength="<?php echo esc_attr( WPNL_Data::EVENT_DESC ); ?>"><?php echo esc_textarea( $wpnl_e['description'] ); ?></textarea></td>
		</tr>
		<tr>
			<th scope="row"><label for="wpnl-max"><?php esc_html_e( 'Maximum per reservation', 'wp-needs-list' ); ?></label></th>
			<td><input type="number" id="wpnl-max" name="wpnl[max_per_reservation]" min="1" max="<?php echo esc_attr( WPNL_Qty::HARD_MAX ); ?>" step="1" class="small-text" value="<?php echo esc_attr( $wpnl_e['max_per_reservation'] ); ?>">
				<p class="description">
					<?php
					/* translators: %s: site-wide default */
					echo esc_html( sprintf( __( 'The most one person may reserve of an item at a time, 1 to 1,000,000. Blank uses the site default (%s).', 'wp-needs-list' ), number_format_i18n( WPNL_Settings::max_per_reservation() ) ) );
					?>
				</p></td>
		</tr>
		<tr>
			<th scope="row"><label for="wpnl-status"><?php esc_html_e( 'Status', 'wp-needs-list' ); ?></label></th>
			<td><select id="wpnl-status" name="wpnl[status]">
				<option value="open" <?php selected( $wpnl_e['status'], 'open' ); ?>><?php esc_html_e( 'Open: shown and taking reservations', 'wp-needs-list' ); ?></option>
				<option value="closed" <?php selected( $wpnl_e['status'], 'closed' ); ?>><?php esc_html_e( 'Closed: hidden', 'wp-needs-list' ); ?></option>
			</select></td>
		</tr>
	</table>
	<?php submit_button( $wpnl_event ? __( 'Save Event', 'wp-needs-list' ) : __( 'Create Event', 'wp-needs-list' ) ); ?>
</form>

<?php
if ( ! $wpnl_event ) {
	return; // Items are added once the event exists.
}

/* ----------------------------------------------------------------- Items. */
$wpnl_items     = WPNL_Data::items( $wpnl_eid );
$wpnl_item_id   = WPNL_Util::id( WPNL_Util::get( 'item' ) );
$wpnl_item      = $wpnl_item_id ? WPNL_Data::item( $wpnl_item_id ) : null;
$wpnl_item      = ( $wpnl_item && (int) $wpnl_item->event_id === $wpnl_eid ) ? $wpnl_item : null;
$wpnl_ikept     = WPNL_Admin::kept_input( 'item' );
$wpnl_i         = array(
	'name'        => $wpnl_pick( $wpnl_ikept, 'name', $wpnl_item ? $wpnl_item->name : '' ),
	'description' => $wpnl_pick( $wpnl_ikept, 'description', $wpnl_item ? $wpnl_item->description : '' ),
	'image_url'   => $wpnl_pick( $wpnl_ikept, 'image_url', $wpnl_item ? $wpnl_item->image_url : '' ),
	'qty_needed'  => $wpnl_pick( $wpnl_ikept, 'qty_needed', $wpnl_item ? (string) (int) $wpnl_item->qty_needed : '1' ),
	'sort_order'  => $wpnl_pick( $wpnl_ikept, 'sort_order', $wpnl_item ? (string) (int) $wpnl_item->sort_order : (string) ( count( $wpnl_items ) + 1 ) ),
);
?>
<h2 id="wpnl-items"><?php esc_html_e( 'Items needed', 'wp-needs-list' ); ?></h2>
<p class="description">
	<?php esc_html_e( 'Shortcode for this event:', 'wp-needs-list' ); ?> <code>[needs_list event="<?php echo esc_html( $wpnl_eid ); ?>"]</code>
</p>
<table class="widefat striped">
	<thead><tr>
		<th>#</th>
		<th><?php esc_html_e( 'Item', 'wp-needs-list' ); ?></th>
		<th><?php esc_html_e( 'Description', 'wp-needs-list' ); ?></th>
		<th><?php esc_html_e( 'Image', 'wp-needs-list' ); ?></th>
		<th><?php esc_html_e( 'Needed', 'wp-needs-list' ); ?></th>
		<th><?php esc_html_e( 'Reserved', 'wp-needs-list' ); ?></th>
		<th><?php esc_html_e( 'Remaining', 'wp-needs-list' ); ?></th>
		<th><?php esc_html_e( 'Actions', 'wp-needs-list' ); ?></th>
	</tr></thead>
	<tbody>
	<?php if ( ! $wpnl_items ) : ?>
		<tr><td colspan="8"><?php esc_html_e( 'No items yet. Add the first one below.', 'wp-needs-list' ); ?></td></tr>
	<?php endif; ?>
	<?php
	$wpnl_n = 0;
	foreach ( $wpnl_items as $wpnl_it ) :
		++$wpnl_n;
		?>
		<tr>
			<td><?php echo esc_html( number_format_i18n( $wpnl_n ) ); ?></td>
			<td><strong><?php echo esc_html( $wpnl_it->name ); ?></strong></td>
			<td><?php echo esc_html( $wpnl_it->description ); ?></td>
			<td class="wpnl-col-img"><?php if ( '' !== (string) $wpnl_it->image_url ) : ?><img src="<?php echo esc_url( $wpnl_it->image_url, array( 'https' ) ); ?>" alt="" width="40" height="40" loading="lazy" referrerpolicy="no-referrer"><?php endif; ?></td>
			<td><?php echo esc_html( number_format_i18n( (int) $wpnl_it->qty_needed ) ); ?></td>
			<td><?php echo esc_html( number_format_i18n( (int) $wpnl_it->qty_reserved ) ); ?></td>
			<td><?php echo esc_html( number_format_i18n( WPNL_Data::remaining( $wpnl_it ) ) ); ?></td>
			<td class="wpnl-actions">
				<a class="button button-small" href="<?php echo esc_url( WPNL_Admin::url( 'wpnl-events', array( 'edit' => $wpnl_eid, 'item' => (int) $wpnl_it->id ) ) . '#wpnl-item-form' ); ?>"><?php esc_html_e( 'Edit', 'wp-needs-list' ); ?></a>
				<?php if ( 0 === (int) $wpnl_it->qty_reserved ) : ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return window.confirm(this.dataset.confirm);" data-confirm="<?php echo esc_attr__( 'Delete this item?', 'wp-needs-list' ); ?>">
						<?php WPNL_Admin::form_fields( 'wpnl_delete_item', (int) $wpnl_it->id ); ?>
						<button type="submit" class="button button-small button-link-delete"><?php esc_html_e( 'Delete', 'wp-needs-list' ); ?></button>
					</form>
				<?php endif; ?>
			</td>
		</tr>
	<?php endforeach; ?>
	</tbody>
</table>

<h3 id="wpnl-item-form"><?php echo esc_html( $wpnl_item ? __( 'Edit item', 'wp-needs-list' ) : __( 'Add an item', 'wp-needs-list' ) ); ?></h3>
<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="wpnl-section">
	<?php WPNL_Admin::form_fields( 'wpnl_save_item', $wpnl_item ? (int) $wpnl_item->id : 0 ); ?>
	<input type="hidden" name="wpnl[event_id]" value="<?php echo esc_attr( $wpnl_eid ); ?>">
	<table class="form-table" role="presentation">
		<tr>
			<th scope="row"><label for="wpnl-iname"><?php esc_html_e( 'Item', 'wp-needs-list' ); ?> <span class="required">*</span></label></th>
			<td><input type="text" id="wpnl-iname" name="wpnl[name]" class="regular-text" required maxlength="<?php echo esc_attr( WPNL_Data::ITEM_MAX ); ?>" value="<?php echo esc_attr( $wpnl_i['name'] ); ?>"></td>
		</tr>
		<tr>
			<th scope="row"><label for="wpnl-idesc"><?php esc_html_e( 'Description', 'wp-needs-list' ); ?></label></th>
			<td><textarea id="wpnl-idesc" name="wpnl[description]" rows="2" class="large-text" maxlength="<?php echo esc_attr( WPNL_Data::ITEM_DESC ); ?>"><?php echo esc_textarea( $wpnl_i['description'] ); ?></textarea></td>
		</tr>
		<tr>
			<th scope="row"><label for="wpnl-iimg"><?php esc_html_e( 'Image URL (optional)', 'wp-needs-list' ); ?></label></th>
			<td><input type="url" id="wpnl-iimg" name="wpnl[image_url]" class="large-text" maxlength="2048" pattern="https://.+" placeholder="https://" value="<?php echo esc_attr( $wpnl_i['image_url'] ); ?>">
				<p class="description"><?php esc_html_e( 'A thumbnail shown next to the item. Must start with https://. Copy the address of an image in your Media Library, or any https image you have permission to use.', 'wp-needs-list' ); ?></p></td>
		</tr>
		<tr>
			<th scope="row"><label for="wpnl-iqty"><?php esc_html_e( 'Quantity needed', 'wp-needs-list' ); ?> <span class="required">*</span></label></th>
			<td><input type="number" id="wpnl-iqty" name="wpnl[qty_needed]" class="small-text" required min="<?php echo esc_attr( $wpnl_item ? max( 1, (int) $wpnl_item->qty_reserved ) : 1 ); ?>" max="<?php echo esc_attr( WPNL_Qty::HARD_MAX ); ?>" step="1" value="<?php echo esc_attr( $wpnl_i['qty_needed'] ); ?>">
				<p class="description"><?php esc_html_e( '1 to 1,000,000, and never less than what is already reserved.', 'wp-needs-list' ); ?></p></td>
		</tr>
		<tr>
			<th scope="row"><label for="wpnl-isort"><?php esc_html_e( 'Order', 'wp-needs-list' ); ?></label></th>
			<td><input type="number" id="wpnl-isort" name="wpnl[sort_order]" class="small-text" min="0" max="<?php echo esc_attr( WPNL_Data::SORT_MAX ); ?>" step="1" value="<?php echo esc_attr( $wpnl_i['sort_order'] ); ?>"></td>
		</tr>
	</table>
	<?php submit_button( $wpnl_item ? __( 'Save Item', 'wp-needs-list' ) : __( 'Add Item', 'wp-needs-list' ), 'primary', 'submit', false ); ?>
	<?php if ( $wpnl_item ) : ?>
		<a class="button" href="<?php echo esc_url( WPNL_Admin::url( 'wpnl-events', array( 'edit' => $wpnl_eid ) ) . '#wpnl-items' ); ?>"><?php esc_html_e( 'Cancel', 'wp-needs-list' ); ?></a>
	<?php endif; ?>
</form>

<h2><?php esc_html_e( 'Delete event', 'wp-needs-list' ); ?></h2>
<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return window.confirm(this.dataset.confirm);" data-confirm="<?php echo esc_attr__( 'Delete this event and all its items? This cannot be undone.', 'wp-needs-list' ); ?>">
	<?php WPNL_Admin::form_fields( 'wpnl_delete_event', $wpnl_eid ); ?>
	<p class="description"><?php esc_html_e( 'Only possible while nobody has reserved anything for it. Otherwise set the status to Closed; its reservations stay in the report.', 'wp-needs-list' ); ?></p>
	<?php submit_button( __( 'Delete Event', 'wp-needs-list' ), 'delete', 'submit', false ); ?>
</form>
