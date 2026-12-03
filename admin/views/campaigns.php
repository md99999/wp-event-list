<?php
/**
 * Event List - Campaigns. Every value is escaped here.
 *
 * @package WPEventList
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$wpel_campaigns = WPEL_Data::campaigns();
$wpel_cedit_id  = WPEL_Util::id( WPEL_Util::get( 'edit' ) );
$wpel_cedit     = $wpel_cedit_id ? WPEL_Data::campaign( $wpel_cedit_id ) : null;
?>
<h1><?php esc_html_e( 'Event List - Campaigns', 'wp-event-list' ); ?></h1>
<p class="description"><?php esc_html_e( 'A campaign groups events under one label, such as "Angel Tree" or "Covered Dish Supper". Unticking Active hides every event in it from the public lists.', 'wp-event-list' ); ?></p>

<table class="widefat striped">
	<thead><tr>
		<th><?php esc_html_e( 'Campaign', 'wp-event-list' ); ?></th>
		<th><?php esc_html_e( 'Description', 'wp-event-list' ); ?></th>
		<th><?php esc_html_e( 'Image', 'wp-event-list' ); ?></th>
		<th><?php esc_html_e( 'Active', 'wp-event-list' ); ?></th>
		<th><?php esc_html_e( 'Order', 'wp-event-list' ); ?></th>
		<th><?php esc_html_e( 'Shortcode', 'wp-event-list' ); ?></th>
		<th><?php esc_html_e( 'Actions', 'wp-event-list' ); ?></th>
	</tr></thead>
	<tbody>
	<?php if ( ! $wpel_campaigns ) : ?>
		<tr><td colspan="7"><?php esc_html_e( 'No campaigns yet.', 'wp-event-list' ); ?></td></tr>
	<?php endif; ?>
	<?php foreach ( $wpel_campaigns as $wpel_c ) : ?>
		<tr>
			<td><strong><?php echo esc_html( $wpel_c->name ); ?></strong></td>
			<td><?php echo esc_html( $wpel_c->description ); ?></td>
			<td class="wpel-col-img"><?php if ( '' !== (string) $wpel_c->image_url ) : ?><a href="<?php echo esc_url( $wpel_c->image_url, array( 'https' ) ); ?>" target="_blank" rel="noopener noreferrer"><img src="<?php echo esc_url( $wpel_c->image_url, array( 'https' ) ); ?>" alt="" width="40" height="40" loading="lazy" referrerpolicy="no-referrer"></a><?php endif; ?></td>
			<td><?php echo esc_html( $wpel_c->is_active ? __( 'Yes', 'wp-event-list' ) : __( 'No', 'wp-event-list' ) ); ?></td>
			<td><?php echo esc_html( (int) $wpel_c->sort_order ); ?></td>
			<td><code>[event_list campaign="<?php echo esc_html( (int) $wpel_c->id ); ?>"]</code></td>
			<td class="wpel-actions">
				<a class="button button-small" href="<?php echo esc_url( WPEL_Admin::url( 'wpel-campaigns', array( 'edit' => (int) $wpel_c->id ) ) ); ?>"><?php esc_html_e( 'Edit', 'wp-event-list' ); ?></a>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return window.confirm(this.dataset.confirm);" data-confirm="<?php echo esc_attr__( 'Delete this campaign?', 'wp-event-list' ); ?>">
					<?php WPEL_Admin::form_fields( 'wpel_delete_campaign', (int) $wpel_c->id ); ?>
					<button type="submit" class="button button-small button-link-delete"><?php esc_html_e( 'Delete', 'wp-event-list' ); ?></button>
				</form>
			</td>
		</tr>
	<?php endforeach; ?>
	</tbody>
</table>

<h2><?php echo esc_html( $wpel_cedit ? __( 'Edit campaign', 'wp-event-list' ) : __( 'Add a campaign', 'wp-event-list' ) ); ?></h2>
<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="wpel-section">
	<?php WPEL_Admin::form_fields( 'wpel_save_campaign', $wpel_cedit ? (int) $wpel_cedit->id : 0 ); ?>
	<table class="form-table" role="presentation">
		<tr>
			<th scope="row"><label for="wpel-cname"><?php esc_html_e( 'Name', 'wp-event-list' ); ?> <span class="required">*</span></label></th>
			<td><input type="text" id="wpel-cname" name="wpel[name]" class="regular-text" required maxlength="<?php echo esc_attr( WPEL_Data::CAMPAIGN_MAX ); ?>" value="<?php echo esc_attr( $wpel_cedit ? $wpel_cedit->name : '' ); ?>"></td>
		</tr>
		<tr>
			<th scope="row"><label for="wpel-cdesc"><?php esc_html_e( 'Description', 'wp-event-list' ); ?></label></th>
			<td><input type="text" id="wpel-cdesc" name="wpel[description]" class="large-text" maxlength="<?php echo esc_attr( WPEL_Data::CAMP_DESC ); ?>" value="<?php echo esc_attr( $wpel_cedit ? $wpel_cedit->description : '' ); ?>"></td>
		</tr>
		<tr>
			<th scope="row"><label for="wpel-cimg"><?php esc_html_e( 'Image URL (optional)', 'wp-event-list' ); ?></label></th>
			<td><input type="url" id="wpel-cimg" name="wpel[image_url]" class="large-text" maxlength="2048" pattern="https://.+" placeholder="https://" value="<?php echo esc_attr( $wpel_cedit ? $wpel_cedit->image_url : '' ); ?>">
				<p class="description"><?php esc_html_e( 'For example a picture of the campaign brochure or flyer. Shown with the campaign name above its events, and opens full size when clicked. Must start with https://; copy the file URL from your Media Library.', 'wp-event-list' ); ?></p></td>
		</tr>
		<tr>
			<th scope="row"><?php esc_html_e( 'Active', 'wp-event-list' ); ?></th>
			<td><label><input type="checkbox" name="wpel[is_active]" value="1" <?php checked( $wpel_cedit ? (int) $wpel_cedit->is_active : 1, 1 ); ?>> <?php esc_html_e( 'Show this campaign\'s open events on the site', 'wp-event-list' ); ?></label></td>
		</tr>
		<tr>
			<th scope="row"><label for="wpel-csort"><?php esc_html_e( 'Order', 'wp-event-list' ); ?></label></th>
			<td><input type="number" id="wpel-csort" name="wpel[sort_order]" class="small-text" min="0" max="<?php echo esc_attr( WPEL_Data::SORT_MAX ); ?>" step="1" value="<?php echo esc_attr( $wpel_cedit ? (int) $wpel_cedit->sort_order : 0 ); ?>"></td>
		</tr>
	</table>
	<?php submit_button( $wpel_cedit ? __( 'Save Campaign', 'wp-event-list' ) : __( 'Add Campaign', 'wp-event-list' ), 'primary', 'submit', false ); ?>
	<?php if ( $wpel_cedit ) : ?>
		<a class="button" href="<?php echo esc_url( WPEL_Admin::url( 'wpel-campaigns' ) ); ?>"><?php esc_html_e( 'Cancel', 'wp-event-list' ); ?></a>
	<?php endif; ?>
</form>
