<?php
/**
 * Needs List - Campaigns. Every value is escaped here.
 *
 * @package WPNeedsList
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$wpnl_campaigns = WPNL_Data::campaigns();
$wpnl_cedit_id  = WPNL_Util::id( WPNL_Util::get( 'edit' ) );
$wpnl_cedit     = $wpnl_cedit_id ? WPNL_Data::campaign( $wpnl_cedit_id ) : null;
?>
<h1><?php esc_html_e( 'Needs List - Campaigns', 'wp-needs-list' ); ?></h1>
<p class="description"><?php esc_html_e( 'A campaign groups events under one label, such as "Angel Tree" or "Covered Dish Supper". Unticking Active hides every event in it from the public lists.', 'wp-needs-list' ); ?></p>

<table class="widefat striped">
	<thead><tr>
		<th><?php esc_html_e( 'Campaign', 'wp-needs-list' ); ?></th>
		<th><?php esc_html_e( 'Description', 'wp-needs-list' ); ?></th>
		<th><?php esc_html_e( 'Active', 'wp-needs-list' ); ?></th>
		<th><?php esc_html_e( 'Order', 'wp-needs-list' ); ?></th>
		<th><?php esc_html_e( 'Shortcode', 'wp-needs-list' ); ?></th>
		<th><?php esc_html_e( 'Actions', 'wp-needs-list' ); ?></th>
	</tr></thead>
	<tbody>
	<?php if ( ! $wpnl_campaigns ) : ?>
		<tr><td colspan="6"><?php esc_html_e( 'No campaigns yet.', 'wp-needs-list' ); ?></td></tr>
	<?php endif; ?>
	<?php foreach ( $wpnl_campaigns as $wpnl_c ) : ?>
		<tr>
			<td><strong><?php echo esc_html( $wpnl_c->name ); ?></strong></td>
			<td><?php echo esc_html( $wpnl_c->description ); ?></td>
			<td><?php echo esc_html( $wpnl_c->is_active ? __( 'Yes', 'wp-needs-list' ) : __( 'No', 'wp-needs-list' ) ); ?></td>
			<td><?php echo esc_html( (int) $wpnl_c->sort_order ); ?></td>
			<td><code>[needs_list campaign="<?php echo esc_html( (int) $wpnl_c->id ); ?>"]</code></td>
			<td class="wpnl-actions">
				<a class="button button-small" href="<?php echo esc_url( WPNL_Admin::url( 'wpnl-campaigns', array( 'edit' => (int) $wpnl_c->id ) ) ); ?>"><?php esc_html_e( 'Edit', 'wp-needs-list' ); ?></a>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return window.confirm(this.dataset.confirm);" data-confirm="<?php echo esc_attr__( 'Delete this campaign?', 'wp-needs-list' ); ?>">
					<?php WPNL_Admin::form_fields( 'wpnl_delete_campaign', (int) $wpnl_c->id ); ?>
					<button type="submit" class="button button-small button-link-delete"><?php esc_html_e( 'Delete', 'wp-needs-list' ); ?></button>
				</form>
			</td>
		</tr>
	<?php endforeach; ?>
	</tbody>
</table>

<h2><?php echo esc_html( $wpnl_cedit ? __( 'Edit campaign', 'wp-needs-list' ) : __( 'Add a campaign', 'wp-needs-list' ) ); ?></h2>
<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="wpnl-section">
	<?php WPNL_Admin::form_fields( 'wpnl_save_campaign', $wpnl_cedit ? (int) $wpnl_cedit->id : 0 ); ?>
	<table class="form-table" role="presentation">
		<tr>
			<th scope="row"><label for="wpnl-cname"><?php esc_html_e( 'Name', 'wp-needs-list' ); ?> <span class="required">*</span></label></th>
			<td><input type="text" id="wpnl-cname" name="wpnl[name]" class="regular-text" required maxlength="<?php echo esc_attr( WPNL_Data::CAMPAIGN_MAX ); ?>" value="<?php echo esc_attr( $wpnl_cedit ? $wpnl_cedit->name : '' ); ?>"></td>
		</tr>
		<tr>
			<th scope="row"><label for="wpnl-cdesc"><?php esc_html_e( 'Description', 'wp-needs-list' ); ?></label></th>
			<td><input type="text" id="wpnl-cdesc" name="wpnl[description]" class="large-text" maxlength="<?php echo esc_attr( WPNL_Data::CAMP_DESC ); ?>" value="<?php echo esc_attr( $wpnl_cedit ? $wpnl_cedit->description : '' ); ?>"></td>
		</tr>
		<tr>
			<th scope="row"><?php esc_html_e( 'Active', 'wp-needs-list' ); ?></th>
			<td><label><input type="checkbox" name="wpnl[is_active]" value="1" <?php checked( $wpnl_cedit ? (int) $wpnl_cedit->is_active : 1, 1 ); ?>> <?php esc_html_e( 'Show this campaign\'s open events on the site', 'wp-needs-list' ); ?></label></td>
		</tr>
		<tr>
			<th scope="row"><label for="wpnl-csort"><?php esc_html_e( 'Order', 'wp-needs-list' ); ?></label></th>
			<td><input type="number" id="wpnl-csort" name="wpnl[sort_order]" class="small-text" min="0" max="<?php echo esc_attr( WPNL_Data::SORT_MAX ); ?>" step="1" value="<?php echo esc_attr( $wpnl_cedit ? (int) $wpnl_cedit->sort_order : 0 ); ?>"></td>
		</tr>
	</table>
	<?php submit_button( $wpnl_cedit ? __( 'Save Campaign', 'wp-needs-list' ) : __( 'Add Campaign', 'wp-needs-list' ), 'primary', 'submit', false ); ?>
	<?php if ( $wpnl_cedit ) : ?>
		<a class="button" href="<?php echo esc_url( WPNL_Admin::url( 'wpnl-campaigns' ) ); ?>"><?php esc_html_e( 'Cancel', 'wp-needs-list' ); ?></a>
	<?php endif; ?>
</form>
