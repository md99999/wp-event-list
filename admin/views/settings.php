<?php
/**
 * Event List - Settings (administrators only). Every value is escaped here.
 *
 * @package WPEventList
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
if ( true !== WPEL_Access::check( 'manage_options' ) ) {
	return; // Checked here too, whatever included this file.
}

$wpel_s = WPEL_Settings::all();
?>
<h1 class="wp-heading-inline"><?php esc_html_e( 'Event List - Settings', 'wp-event-list' ); ?></h1>
<a href="<?php echo esc_url( WPEL_Admin::url( 'wpel-guide' ) ); ?>" class="page-title-action"><?php esc_html_e( 'User Guide', 'wp-event-list' ); ?></a>
<hr class="wp-header-end">

<div class="wpel-disclaimer">
	<h2><?php esc_html_e( 'Disclaimer', 'wp-event-list' ); ?></h2>
	<p><strong><?php esc_html_e( 'You run this plugin at your own risk. The author accepts no responsibility or liability for any loss, damage or compromise arising from its use.', 'wp-event-list' ); ?></strong>
		<?php esc_html_e( 'Every effort has been made to write it safely, but new vulnerabilities appear in software of every kind every day and no website can be guaranteed secure. It is provided as is, without warranty of any kind, under the GNU General Public License v3 or later.', 'wp-event-list' ); ?></p>
	<p class="description"><?php esc_html_e( 'Test on a staging site first, keep backups of your database and files, keep WordPress, PHP, your theme and plugins up to date, and serve the site over HTTPS. The plugin stores the names, email addresses and phone numbers people enter; you are responsible for handling them under the privacy laws that apply to you. Full details are in the plugin\'s README.md.', 'wp-event-list' ); ?></p>
	<p class="description"><?php esc_html_e( 'Found a security problem? Please report it privately by email to', 'wp-event-list' ); ?> <a href="mailto:sysop@maddogproductions.online">sysop@maddogproductions.online</a> <?php esc_html_e( '(not in a public GitHub issue).', 'wp-event-list' ); ?></p>
</div>

<?php require WPEL_DIR . 'admin/views/partials/health.php'; ?>

<h2 id="wpel-page"><?php esc_html_e( 'Event List page', 'wp-event-list' ); ?></h2>
<?php
$wpel_pid    = WPEL_Pages::page_id();
$wpel_pstat  = $wpel_pid ? get_post_status( $wpel_pid ) : '';
$wpel_events = WPEL_Data::events();
?>
<p class="description"><?php esc_html_e( 'Visitors see the campaigns and reserve items on this page. It holds the shortcode [event_list], which lists every open campaign. Add the page to a menu under Appearance > Menus. To show one campaign somewhere else, put its shortcode (below) on any page or post.', 'wp-event-list' ); ?></p>
<table class="widefat striped wpel-page-table">
	<thead><tr>
		<th><?php esc_html_e( 'Page', 'wp-event-list' ); ?></th>
		<th><?php esc_html_e( 'Shortcode', 'wp-event-list' ); ?></th>
		<th><?php esc_html_e( 'Status', 'wp-event-list' ); ?></th>
	</tr></thead>
	<tbody>
		<tr>
			<td>
				<?php if ( $wpel_pid ) : ?>
					<strong><?php echo esc_html( get_the_title( $wpel_pid ) ); ?></strong>
					<?php if ( 'publish' === $wpel_pstat ) : ?>
						&middot; <a href="<?php echo esc_url( get_permalink( $wpel_pid ) ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'View', 'wp-event-list' ); ?><span class="screen-reader-text"> <?php esc_html_e( '(opens in a new tab)', 'wp-event-list' ); ?></span></a>
					<?php endif; ?>
					<?php if ( current_user_can( 'edit_page', $wpel_pid ) ) : ?>
						&middot; <a href="<?php echo esc_url( get_edit_post_link( $wpel_pid, 'url' ) ); ?>"><?php esc_html_e( 'Edit', 'wp-event-list' ); ?></a>
					<?php endif; ?>
				<?php else : ?>
					<?php esc_html_e( 'Event List', 'wp-event-list' ); ?>
				<?php endif; ?>
			</td>
			<td><code>[event_list]</code></td>
			<td>
				<?php
				if ( 'publish' === $wpel_pstat ) {
					esc_html_e( 'Published', 'wp-event-list' );
				} elseif ( $wpel_pid ) {
					/* translators: %s: post status such as draft or private */
					echo esc_html( sprintf( __( 'Not published (%s)', 'wp-event-list' ), (string) $wpel_pstat ) );
				} else {
					echo '<strong>' . esc_html__( 'Missing', 'wp-event-list' ) . '</strong>';
				}
				?>
			</td>
		</tr>
		<?php foreach ( $wpel_events as $wpel_ev ) : ?>
			<tr>
				<td><?php echo esc_html( $wpel_ev->title ); ?> <span class="description">(<?php esc_html_e( 'one campaign', 'wp-event-list' ); ?>)</span></td>
				<td><code>[event_list campaign="<?php echo esc_html( (int) $wpel_ev->id ); ?>"]</code></td>
				<td><?php echo esc_html( 'open' === $wpel_ev->status ? __( 'Open', 'wp-event-list' ) : __( 'Closed', 'wp-event-list' ) ); ?></td>
			</tr>
		<?php endforeach; ?>
	</tbody>
</table>
<?php
$wpel_templates = WPEL_Pages::templates();
$wpel_wide      = WPEL_Pages::full_width_template();
$wpel_cur_tpl   = $wpel_pid ? WPEL_Pages::current_template( $wpel_pid ) : ( '' !== $wpel_wide ? $wpel_wide : 'default' );
?>
<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
	<?php WPEL_Admin::form_fields( 'wpel_setup_page' ); ?>
	<p>
		<label for="wpel-page-template"><strong><?php esc_html_e( 'Page layout', 'wp-event-list' ); ?></strong></label>
		<select id="wpel-page-template" name="wpel[page_template]">
			<option value="default" <?php selected( $wpel_cur_tpl, 'default' ); ?>><?php esc_html_e( 'Theme default', 'wp-event-list' ); ?></option>
			<?php foreach ( $wpel_templates as $wpel_file => $wpel_name ) : ?>
				<option value="<?php echo esc_attr( $wpel_file ); ?>" <?php selected( $wpel_cur_tpl, $wpel_file ); ?>><?php echo esc_html( $wpel_name . ( $wpel_file === $wpel_wide ? ' ' . __( '(full width, recommended)', 'wp-event-list' ) : '' ) ); ?></option>
			<?php endforeach; ?>
		</select>
	</p>
	<p class="description">
		<?php
		if ( '' !== $wpel_wide ) {
			esc_html_e( 'Your theme has a full-width page layout, marked "recommended". The plugin uses it for the Event List page unless you choose another one.', 'wp-event-list' );
		} else {
			esc_html_e( 'Your theme does not offer a full-width or no-sidebar page layout here. Some themes set this in Appearance > Customize (look for Layout or Sidebar settings for pages) or in the page editor\'s settings panel; page builders such as Colibri have their own full-width option.', 'wp-event-list' );
		}
		?>
	</p>
	<?php submit_button( $wpel_pid ? __( 'Save layout and check / repair the Event List page', 'wp-event-list' ) : __( 'Create the Event List page', 'wp-event-list' ), 'secondary' ); ?>
</form>

<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
	<?php WPEL_Admin::form_fields( 'wpel_save_settings' ); ?>

	<h2><?php esc_html_e( 'Who can reserve', 'wp-event-list' ); ?></h2>
	<table class="form-table" role="presentation">
		<tr>
			<th scope="row"><?php esc_html_e( 'Require login', 'wp-event-list' ); ?></th>
			<td><label><input type="checkbox" name="wpel[require_login]" value="1" <?php checked( $wpel_s['require_login'], 1 ); ?>> <?php esc_html_e( 'Only logged-in users (Subscriber or higher) may reserve items', 'wp-event-list' ); ?></label>
				<p class="description"><?php esc_html_e( 'Off by default: visitors only need to enter their name and contact details. Everyone can still see the list.', 'wp-event-list' ); ?></p></td>
		</tr>
		<tr>
			<th scope="row"><?php esc_html_e( 'Required details', 'wp-event-list' ); ?></th>
			<td>
				<p><?php esc_html_e( 'Name is always required.', 'wp-event-list' ); ?></p>
				<label><input type="checkbox" name="wpel[require_email]" value="1" <?php checked( $wpel_s['require_email'], 1 ); ?>> <?php esc_html_e( 'Require an email address', 'wp-event-list' ); ?></label><br>
				<label><input type="checkbox" name="wpel[require_phone]" value="1" <?php checked( $wpel_s['require_phone'], 1 ); ?>> <?php esc_html_e( 'Require a phone number', 'wp-event-list' ); ?></label>
				<p class="description"><?php esc_html_e( 'Fields that are not required are still shown, as optional.', 'wp-event-list' ); ?></p>
			</td>
		</tr>
		<tr>
			<th scope="row"><?php esc_html_e( 'Duplicate sign-ups', 'wp-event-list' ); ?></th>
			<td>
				<label><input type="checkbox" name="wpel[block_duplicates]" value="1" <?php checked( $wpel_s['block_duplicates'], 1 ); ?>> <?php esc_html_e( 'Block duplicate sign-ups (recommended)', 'wp-event-list' ); ?></label>
				<p class="description"><?php esc_html_e( 'One person may sign up to attend an event once, and sign up for each item once (they can still sign up for different items). The same email address or the same phone number counts as the same person; the logged-in account does not, so one login can sign up several people with their own details. Cancelled sign-ups do not count. The visitor is told they are already signed up, without saying which detail matched; each attempt counts towards the per-visitor limit below and is noted in Recent activity without any personal details. If the same login or connection signs up again for the same event or item with a different email and phone, it is allowed and noted in Recent activity as a possible repeat.', 'wp-event-list' ); ?></p>
				<label><input type="checkbox" name="wpel[duplicate_match_name]" value="1" <?php checked( $wpel_s['duplicate_match_name'], 1 ); ?>> <?php esc_html_e( 'Also treat the same name as the same person', 'wp-event-list' ); ?></label>
				<p class="description"><?php esc_html_e( 'Off by default. Catches people who change their email or phone to sign up again, but two different people with the same name will be blocked, and anyone could find out whether a named person has signed up by trying to sign up as them. Requiring an email address or phone number above is the better way to catch repeats.', 'wp-event-list' ); ?></p>
			</td>
		</tr>
	</table>

	<h2><?php esc_html_e( 'Who manages which campaign', 'wp-event-list' ); ?></h2>
	<table class="form-table" role="presentation">
		<tr>
			<th scope="row"><?php esc_html_e( 'Own campaigns only', 'wp-event-list' ); ?></th>
			<td><label><input type="checkbox" name="wpel[restrict_own]" value="1" <?php checked( $wpel_s['restrict_own'], 1 ); ?>> <?php esc_html_e( 'Restrict Authors, Contributors and Event List Managers to their own campaigns', 'wp-event-list' ); ?></label>
				<p class="description"><?php esc_html_e( 'Off by default. When on, an Author, Contributor or Event List Manager sees and changes only the campaigns they own, with their items and reservations, in the report and the CSV export too. A campaign belongs to whoever created it; Administrators and Editors always see every campaign and can change its owner on the campaign screen. Use this when different groups run different campaigns.', 'wp-event-list' ); ?></p></td>
		</tr>
	</table>

	<h2><?php esc_html_e( 'Quantities and limits', 'wp-event-list' ); ?></h2>
	<table class="form-table" role="presentation">
		<tr>
			<th scope="row"><label for="wpel-max"><?php esc_html_e( 'Maximum per reservation', 'wp-event-list' ); ?></label></th>
			<td><input type="number" id="wpel-max" name="wpel[max_per_reservation]" min="1" max="<?php echo esc_attr( WPEL_Qty::HARD_MAX ); ?>" step="1" required class="small-text" value="<?php echo esc_attr( (int) $wpel_s['max_per_reservation'] ); ?>">
				<p class="description"><?php esc_html_e( 'The most one person may reserve of an item in one go, 1 to 1,000,000. Each campaign can set its own. A reservation can never exceed what is still needed.', 'wp-event-list' ); ?></p></td>
		</tr>
		<tr>
			<th scope="row"><label for="wpel-rate"><?php esc_html_e( 'Reservations per visitor per hour', 'wp-event-list' ); ?></label></th>
			<td><input type="number" id="wpel-rate" name="wpel[rate_limit]" min="0" max="1000" step="1" required class="small-text" value="<?php echo esc_attr( (int) $wpel_s['rate_limit'] ); ?>">
				<p class="description"><?php esc_html_e( 'Counted per logged-in user, or per IP address for visitors (stored only as a keyed hash). 0 turns the limit off. Visitors sharing one connection, such as a church Wi-Fi, share the limit.', 'wp-event-list' ); ?></p></td>
		</tr>
	</table>

	<h2><?php esc_html_e( 'Messages', 'wp-event-list' ); ?></h2>
	<table class="form-table" role="presentation">
		<tr>
			<th scope="row"><label for="wpel-empty"><?php esc_html_e( 'When everything is reserved', 'wp-event-list' ); ?></label></th>
			<td><input type="text" id="wpel-empty" name="wpel[empty_message]" class="large-text" maxlength="<?php echo esc_attr( WPEL_Settings::EMPTY_MESSAGE_MAX ); ?>" value="<?php echo esc_attr( $wpel_s['empty_message'] ); ?>">
				<p class="description"><?php esc_html_e( 'Shown under a campaign instead of its items once every item is reserved. The campaign stays listed until its sign-ups close (or, with no close time, until its date and time). Plain text.', 'wp-event-list' ); ?></p></td>
		</tr>
		<tr>
			<th scope="row"><label for="wpel-none"><?php esc_html_e( 'When there are no active events', 'wp-event-list' ); ?></label></th>
			<td><input type="text" id="wpel-none" name="wpel[none_message]" class="large-text" maxlength="<?php echo esc_attr( WPEL_Settings::EMPTY_MESSAGE_MAX ); ?>" value="<?php echo esc_attr( $wpel_s['none_message'] ); ?>">
				<p class="description"><?php esc_html_e( 'Shown on the Event List page when no campaign is listed. Plain text.', 'wp-event-list' ); ?></p></td>
		</tr>
	</table>

	<h2><?php esc_html_e( 'Uninstall', 'wp-event-list' ); ?></h2>
	<table class="form-table" role="presentation">
		<tr>
			<th scope="row"><?php esc_html_e( 'Delete data', 'wp-event-list' ); ?></th>
			<td>
				<label><input type="checkbox" name="wpel[uninstall_delete]" value="1" <?php checked( $wpel_s['uninstall_delete'], 1 ); ?>> <?php esc_html_e( 'Delete all event list tables and settings when the plugin is deleted (cannot be undone)', 'wp-event-list' ); ?></label>
				<?php if ( $wpel_s['uninstall_delete'] ) : ?>
					<div class="wpel-danger"><strong><?php esc_html_e( 'This is ON.', 'wp-event-list' ); ?></strong>
						<?php esc_html_e( 'Deleting the plugin from the Plugins screen will permanently erase every campaign, item, reservation and the audit log. The Event List page itself is kept. Untick and save to keep your data if you uninstall.', 'wp-event-list' ); ?></div>
				<?php else : ?>
					<div class="wpel-danger">
						<p><strong><?php esc_html_e( 'Warning:', 'wp-event-list' ); ?></strong> <?php esc_html_e( 'with this on, deleting the plugin permanently erases all campaigns, items, reservations and the audit log. There is no undo: take a database backup first.', 'wp-event-list' ); ?></p>
						<p><label><input type="checkbox" name="wpel[uninstall_ack]" value="1"> <?php esc_html_e( 'I understand this erases all event list data when the plugin is deleted.', 'wp-event-list' ); ?></label></p>
						<p><label>
							<?php
							/* translators: %s: confirmation word */
							printf( esc_html__( 'Type %s to confirm:', 'wp-event-list' ), '<code>' . esc_html( WPEL_Settings::DELETE_PHRASE ) . '</code>' );
							?>
							<input type="text" name="wpel[uninstall_phrase]" maxlength="20" autocomplete="off" spellcheck="false"></label></p>
					</div>
				<?php endif; ?>
			</td>
		</tr>
	</table>

	<?php submit_button( __( 'Save Settings', 'wp-event-list' ) ); ?>
</form>

<h2><?php esc_html_e( 'Who can do what', 'wp-event-list' ); ?></h2>
<p class="description"><?php esc_html_e( 'Administrators, Editors, Authors, Contributors and Event List Managers can maintain campaigns and their items (capability wpel_manage). Only Administrators and Event List Managers can open the Reservations and Attendees reports and the check-in sheet, which show names, emails and phone numbers (wpel_reports). The public Event List page never shows who signed up: only each item and the quantity left. Event List Manager is this plugin\'s own role for people who run lists but must not post or edit anything else on the website: it has no access to Posts, Pages, Media or Comments, not even drafts. Give it under Users. Administrators and Editors also hold wpel_manage_all: they always see every campaign and can change the owner of a campaign. With "Own campaigns only" on, everyone else sees only the campaigns they own. These settings are for Administrators only. Subscribers can only reserve. Change who holds a capability with any role editor plugin.', 'wp-event-list' ); ?></p>

<h2><?php esc_html_e( 'Recommended: two-factor login', 'wp-event-list' ); ?></h2>
<p class="description"><?php esc_html_e( 'Turn on two-factor login (a code or passkey as well as the password) for every Administrator and Event List Manager account. These accounts can see names, emails and phone numbers, and this plugin\'s permission checks cannot stop someone who signs in with a stolen password. WordPress has no two-factor login of its own: use a well-maintained security plugin or your host\'s login protection. This is advice only; Event List does not check or change it.', 'wp-event-list' ); ?></p>

<h2><?php esc_html_e( 'Recommended: reCAPTCHA on the public forms', 'wp-event-list' ); ?></h2>
<p class="description"><?php esc_html_e( 'We recommend using a reCAPTCHA plugin on the Sign Up and Sign up to Attend forms. It adds to the bot checks they already have: a hidden trap field, a timing check and a limit on sign-ups per visitor. Installing the plugin is not enough by itself, because most reCAPTCHA plugins cover only the forms they know, such as login and comments. It also has to be connected to these forms, which takes a few lines of code: ask your developer to follow "Bot protection and CAPTCHA" in the README.md file that comes with Event List. This is advice only; Event List does not check or change it.', 'wp-event-list' ); ?></p>

<h2><?php esc_html_e( 'Recent activity', 'wp-event-list' ); ?></h2>
<table class="widefat striped">
	<thead><tr>
		<th><?php esc_html_e( 'When', 'wp-event-list' ); ?></th>
		<th><?php esc_html_e( 'User', 'wp-event-list' ); ?></th>
		<th><?php esc_html_e( 'Action', 'wp-event-list' ); ?></th>
		<th><?php esc_html_e( 'Details', 'wp-event-list' ); ?></th>
	</tr></thead>
	<tbody>
	<?php foreach ( WPEL_Audit::recent( 50 ) as $wpel_a ) : ?>
		<?php $wpel_au = $wpel_a->user_id ? get_userdata( (int) $wpel_a->user_id ) : null; ?>
		<tr>
			<td><?php echo esc_html( WPEL_Util::fmt_datetime( $wpel_a->created_at ) ); ?></td>
			<td><?php echo esc_html( $wpel_au ? $wpel_au->user_login : __( 'visitor', 'wp-event-list' ) ); ?></td>
			<td><?php echo esc_html( $wpel_a->action . ( $wpel_a->object_id ? ' #' . (int) $wpel_a->object_id : '' ) ); ?></td>
			<td><?php echo esc_html( $wpel_a->details ); ?></td>
		</tr>
	<?php endforeach; ?>
	</tbody>
</table>
