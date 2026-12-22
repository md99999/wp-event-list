<?php
/**
 * Event List - User Guide. Shows USER.md from the plugin folder, read-only.
 *
 * WPEL_Guide escapes every piece of text before adding its own tags, and the
 * result is filtered again here through wp_kses() with a short allow-list and
 * https-only links.
 *
 * @package WPEventList
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
if ( true !== WPEL_Access::check( WPEL_DB::CAP ) ) {
	return; // Checked here too, whatever included this file.
}

$wpel_guide = WPEL_Guide::html();
?>
<div class="wpel-guide">
<?php if ( '' === $wpel_guide ) : ?>
	<h1><?php esc_html_e( 'Event List - User Guide', 'wp-event-list' ); ?></h1>
	<div class="notice notice-error inline"><p><?php esc_html_e( 'The user guide (USER.md) is missing from the plugin folder or could not be read. Reinstall the plugin from a release zip to restore it.', 'wp-event-list' ); ?></p></div>
<?php else : ?>
	<?php echo wp_kses( $wpel_guide, WPEL_Guide::allowed_html(), array( 'https' ) ); ?>
<?php endif; ?>
</div>
