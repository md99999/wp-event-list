<?php
/**
 * Needs List - Settings (administrators only). Every value is escaped here.
 *
 * @package WPNeedsList
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$wpnl_s = WPNL_Settings::all();
?>
<h1><?php esc_html_e( 'Needs List - Settings', 'wp-needs-list' ); ?></h1>

<div class="wpnl-disclaimer">
	<h2><?php esc_html_e( 'Disclaimer', 'wp-needs-list' ); ?></h2>
	<p><strong><?php esc_html_e( 'You run this plugin at your own risk. The author accepts no responsibility or liability for any loss, damage or compromise arising from its use.', 'wp-needs-list' ); ?></strong>
		<?php esc_html_e( 'Every effort has been made to write it safely, but new vulnerabilities appear in software of every kind every day and no website can be guaranteed secure. It is provided as is, without warranty of any kind, under the GNU General Public License v3 or later.', 'wp-needs-list' ); ?></p>
	<p class="description"><?php esc_html_e( 'Test on a staging site first, keep backups of your database and files, keep WordPress, PHP, your theme and plugins up to date, and serve the site over HTTPS. The plugin stores the names, email addresses and phone numbers people enter; you are responsible for handling them under the privacy laws that apply to you. Full details are in the plugin\'s README.md.', 'wp-needs-list' ); ?></p>
	<p class="description"><?php esc_html_e( 'Found a security problem? Please report it privately by email to', 'wp-needs-list' ); ?> <a href="mailto:sysop@maddogproductions.online">sysop@maddogproductions.online</a> <?php esc_html_e( '(not in a public GitHub issue).', 'wp-needs-list' ); ?></p>
</div>

<?php require WPNL_DIR . 'admin/views/partials/health.php'; ?>

<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
	<?php WPNL_Admin::form_fields( 'wpnl_save_settings' ); ?>

	<h2><?php esc_html_e( 'Who can reserve', 'wp-needs-list' ); ?></h2>
	<table class="form-table" role="presentation">
		<tr>
			<th scope="row"><?php esc_html_e( 'Require login', 'wp-needs-list' ); ?></th>
			<td><label><input type="checkbox" name="wpnl[require_login]" value="1" <?php checked( $wpnl_s['require_login'], 1 ); ?>> <?php esc_html_e( 'Only logged-in users (Subscriber or higher) may reserve items', 'wp-needs-list' ); ?></label>
				<p class="description"><?php esc_html_e( 'Off by default: visitors only need to enter their name and contact details. Everyone can still see the list.', 'wp-needs-list' ); ?></p></td>
		</tr>
		<tr>
			<th scope="row"><?php esc_html_e( 'Required details', 'wp-needs-list' ); ?></th>
			<td>
				<p><?php esc_html_e( 'Name is always required.', 'wp-needs-list' ); ?></p>
				<label><input type="checkbox" name="wpnl[require_email]" value="1" <?php checked( $wpnl_s['require_email'], 1 ); ?>> <?php esc_html_e( 'Require an email address', 'wp-needs-list' ); ?></label><br>
				<label><input type="checkbox" name="wpnl[require_phone]" value="1" <?php checked( $wpnl_s['require_phone'], 1 ); ?>> <?php esc_html_e( 'Require a phone number', 'wp-needs-list' ); ?></label>
				<p class="description"><?php esc_html_e( 'Fields that are not required are still shown, as optional.', 'wp-needs-list' ); ?></p>
			</td>
		</tr>
	</table>

	<h2><?php esc_html_e( 'Quantities and limits', 'wp-needs-list' ); ?></h2>
	<table class="form-table" role="presentation">
		<tr>
			<th scope="row"><label for="wpnl-max"><?php esc_html_e( 'Maximum per reservation', 'wp-needs-list' ); ?></label></th>
			<td><input type="number" id="wpnl-max" name="wpnl[max_per_reservation]" min="1" max="<?php echo esc_attr( WPNL_Qty::HARD_MAX ); ?>" step="1" required class="small-text" value="<?php echo esc_attr( (int) $wpnl_s['max_per_reservation'] ); ?>">
				<p class="description"><?php esc_html_e( 'The most one person may reserve of an item in one go, 1 to 1,000,000. Each event can set its own. A reservation can never exceed what is still needed.', 'wp-needs-list' ); ?></p></td>
		</tr>
		<tr>
			<th scope="row"><label for="wpnl-rate"><?php esc_html_e( 'Reservations per visitor per hour', 'wp-needs-list' ); ?></label></th>
			<td><input type="number" id="wpnl-rate" name="wpnl[rate_limit]" min="0" max="1000" step="1" required class="small-text" value="<?php echo esc_attr( (int) $wpnl_s['rate_limit'] ); ?>">
				<p class="description"><?php esc_html_e( 'Counted per logged-in user, or per IP address for visitors (stored only as a keyed hash). 0 turns the limit off. Visitors sharing one connection, such as a church Wi-Fi, share the limit.', 'wp-needs-list' ); ?></p></td>
		</tr>
	</table>

	<h2><?php esc_html_e( 'Messages', 'wp-needs-list' ); ?></h2>
	<table class="form-table" role="presentation">
		<tr>
			<th scope="row"><label for="wpnl-empty"><?php esc_html_e( 'When everything is reserved', 'wp-needs-list' ); ?></label></th>
			<td><input type="text" id="wpnl-empty" name="wpnl[empty_message]" class="large-text" maxlength="<?php echo esc_attr( WPNL_Settings::EMPTY_MESSAGE_MAX ); ?>" value="<?php echo esc_attr( $wpnl_s['empty_message'] ); ?>">
				<p class="description"><?php esc_html_e( 'Shown instead of a list when every item is reserved, or when there are no open events. Plain text.', 'wp-needs-list' ); ?></p></td>
		</tr>
	</table>

	<h2><?php esc_html_e( 'Uninstall', 'wp-needs-list' ); ?></h2>
	<table class="form-table" role="presentation">
		<tr>
			<th scope="row"><?php esc_html_e( 'Delete data', 'wp-needs-list' ); ?></th>
			<td>
				<label><input type="checkbox" name="wpnl[uninstall_delete]" value="1" <?php checked( $wpnl_s['uninstall_delete'], 1 ); ?>> <?php esc_html_e( 'Delete all needs list tables and settings when the plugin is deleted (cannot be undone)', 'wp-needs-list' ); ?></label>
				<?php if ( $wpnl_s['uninstall_delete'] ) : ?>
					<div class="wpnl-danger"><strong><?php esc_html_e( 'This is ON.', 'wp-needs-list' ); ?></strong>
						<?php esc_html_e( 'Deleting the plugin from the Plugins screen will permanently erase every campaign, event, item, reservation and the audit log. Untick and save to keep your data if you uninstall.', 'wp-needs-list' ); ?></div>
				<?php else : ?>
					<div class="wpnl-danger">
						<p><strong><?php esc_html_e( 'Warning:', 'wp-needs-list' ); ?></strong> <?php esc_html_e( 'with this on, deleting the plugin permanently erases all campaigns, events, items, reservations and the audit log. There is no undo: take a database backup first.', 'wp-needs-list' ); ?></p>
						<p><label><input type="checkbox" name="wpnl[uninstall_ack]" value="1"> <?php esc_html_e( 'I understand this erases all needs list data when the plugin is deleted.', 'wp-needs-list' ); ?></label></p>
						<p><label>
							<?php
							/* translators: %s: confirmation word */
							printf( esc_html__( 'Type %s to confirm:', 'wp-needs-list' ), '<code>' . esc_html( WPNL_Settings::DELETE_PHRASE ) . '</code>' );
							?>
							<input type="text" name="wpnl[uninstall_phrase]" maxlength="20" autocomplete="off" spellcheck="false"></label></p>
					</div>
				<?php endif; ?>
			</td>
		</tr>
	</table>

	<?php submit_button( __( 'Save Settings', 'wp-needs-list' ) ); ?>
</form>

<h2><?php esc_html_e( 'Who can do what', 'wp-needs-list' ); ?></h2>
<p class="description"><?php esc_html_e( 'Administrators, Editors, Authors and Contributors can maintain campaigns, events and items (capability wpnl_manage). The reservations report, which shows names, emails and phone numbers, is limited to Administrators and Editors (wpnl_reports). These settings are for Administrators only. Subscribers can only reserve. Change who holds a capability with any role editor plugin.', 'wp-needs-list' ); ?></p>

<h2><?php esc_html_e( 'Recent activity', 'wp-needs-list' ); ?></h2>
<table class="widefat striped">
	<thead><tr>
		<th><?php esc_html_e( 'When', 'wp-needs-list' ); ?></th>
		<th><?php esc_html_e( 'User', 'wp-needs-list' ); ?></th>
		<th><?php esc_html_e( 'Action', 'wp-needs-list' ); ?></th>
		<th><?php esc_html_e( 'Details', 'wp-needs-list' ); ?></th>
	</tr></thead>
	<tbody>
	<?php foreach ( WPNL_Audit::recent( 50 ) as $wpnl_a ) : ?>
		<?php $wpnl_au = $wpnl_a->user_id ? get_userdata( (int) $wpnl_a->user_id ) : null; ?>
		<tr>
			<td><?php echo esc_html( WPNL_Util::fmt_datetime( $wpnl_a->created_at ) ); ?></td>
			<td><?php echo esc_html( $wpnl_au ? $wpnl_au->user_login : __( 'visitor', 'wp-needs-list' ) ); ?></td>
			<td><?php echo esc_html( $wpnl_a->action . ( $wpnl_a->object_id ? ' #' . (int) $wpnl_a->object_id : '' ) ); ?></td>
			<td><?php echo esc_html( $wpnl_a->details ); ?></td>
		</tr>
	<?php endforeach; ?>
	</tbody>
</table>
