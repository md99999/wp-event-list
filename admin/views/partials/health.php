<?php
/**
 * Event List - Settings > Installation health. Read-only; every value is escaped here.
 *
 * Local checks run on page load. Web checks (requests to this site only) run only when the button is pressed, and their result is
 * kept for this user for 10 minutes.
 *
 * @package WPEventList
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
if ( true !== WPEL_Access::check( 'manage_options' ) ) {
	return; // Checked here too, whatever included this file.
}

$wpel_h_sections = WPEL_Health::local_checks();
$wpel_h_web      = get_transient( WPEL_Health::NET_PREFIX . get_current_user_id() );
if ( is_array( $wpel_h_web ) && isset( $wpel_h_web['rows'], $wpel_h_web['time'] ) && is_array( $wpel_h_web['rows'] ) ) {
	$wpel_h_sections[ __( 'Web checks', 'wp-event-list' ) ] = $wpel_h_web['rows'];
} else {
	$wpel_h_web = null;
}
$wpel_h_count  = WPEL_Health::summary( $wpel_h_sections );
$wpel_h_labels = array(
	'ok'      => __( 'OK', 'wp-event-list' ),
	'info'    => __( 'Note', 'wp-event-list' ),
	'warning' => __( 'Warning', 'wp-event-list' ),
	'error'   => __( 'Problem', 'wp-event-list' ),
);
$wpel_h_class = $wpel_h_count['error'] ? 'wpel-health-bad' : ( $wpel_h_count['warning'] ? 'wpel-health-warn' : 'wpel-health-good' );
?>
<div id="wpel-health" class="wpel-health <?php echo esc_attr( $wpel_h_class ); ?>">
	<h2><?php esc_html_e( 'Installation health', 'wp-event-list' ); ?></h2>
	<p class="description">
		<?php
		/* translators: 1: plugin version, 2: folder name */
		echo esc_html( sprintf( __( 'WP Event List %1$s, installed in wp-content/plugins/%2$s. These checks only read; nothing is changed.', 'wp-event-list' ), WPEL_VERSION, WPEL_Health::folder() ) );
		?>
	</p>
	<p class="wpel-health-summary">
		<?php
		if ( $wpel_h_count['error'] || $wpel_h_count['warning'] ) {
			/* translators: 1: number of problems, 2: number of warnings */
			echo esc_html( sprintf( __( '%1$d problem(s) and %2$d warning(s) found. Details below.', 'wp-event-list' ), $wpel_h_count['error'], $wpel_h_count['warning'] ) );
		} else {
			esc_html_e( 'Nothing to fix.', 'wp-event-list' );
		}
		?>
	</p>

	<?php foreach ( $wpel_h_sections as $wpel_h_title => $wpel_h_rows ) : ?>
		<h3><?php echo esc_html( $wpel_h_title ); ?></h3>
		<table class="widefat striped wpel-health-table">
			<tbody>
			<?php foreach ( (array) $wpel_h_rows as $wpel_h_row ) : ?>
				<?php
				if ( ! is_array( $wpel_h_row ) || ! isset( $wpel_h_row['label'], $wpel_h_row['status'], $wpel_h_row['detail'] ) ) {
					continue;
				}
				$wpel_h_status = isset( $wpel_h_labels[ $wpel_h_row['status'] ] ) ? $wpel_h_row['status'] : 'info';
				?>
				<tr>
					<th scope="row"><?php echo esc_html( $wpel_h_row['label'] ); ?></th>
					<td class="wpel-health-col-status"><span class="wpel-health-pill wpel-health-<?php echo esc_attr( $wpel_h_status ); ?>"><?php echo esc_html( $wpel_h_labels[ $wpel_h_status ] ); ?></span></td>
					<td>
						<?php echo esc_html( $wpel_h_row['detail'] ); ?>
						<?php if ( ! empty( $wpel_h_row['items'] ) && is_array( $wpel_h_row['items'] ) ) : ?>
							<ul class="wpel-health-items">
								<?php foreach ( $wpel_h_row['items'] as $wpel_h_item ) : ?>
									<li><code><?php echo esc_html( (string) $wpel_h_item ); ?></code></li>
								<?php endforeach; ?>
							</ul>
						<?php endif; ?>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
	<?php endforeach; ?>

	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="wpel-health-form">
		<?php WPEL_Admin::form_fields( 'wpel_health_check' ); ?>
		<?php submit_button( __( 'Run web checks', 'wp-event-list' ), 'secondary', 'submit', false ); ?>
		<span class="description">
			<?php
			if ( $wpel_h_web ) {
				/* translators: %s: time */
				echo esc_html( sprintf( __( 'Last run at %s.', 'wp-event-list' ), wp_date( get_option( 'time_format' ), (int) $wpel_h_web['time'] ) ) ) . ' ';
			}
			esc_html_e( 'Rescans the plugin folder, asks this site whether it serves files that should be blocked (README.md, and .git when present). Nothing is sent anywhere else.', 'wp-event-list' );
			?>
		</span>
	</form>
	<p class="description"><?php esc_html_e( 'How to build an installable zip from the GitHub repository is in README.md under "Building the install zip". Found a security problem? Please report it privately to sysop@maddogproductions.online, not in a public issue.', 'wp-event-list' ); ?></p>
</div>
