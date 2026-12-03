<?php
/**
 * Needs List - Settings > Installation health. Read-only; every value is escaped here.
 *
 * Local checks run on page load. Web checks (requests to this site only) run only when the button is pressed, and their result is
 * kept for this user for 10 minutes.
 *
 * @package WPNeedsList
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$wpnl_h_sections = WPNL_Health::local_checks();
$wpnl_h_web      = get_transient( WPNL_Health::NET_PREFIX . get_current_user_id() );
if ( is_array( $wpnl_h_web ) && isset( $wpnl_h_web['rows'], $wpnl_h_web['time'] ) && is_array( $wpnl_h_web['rows'] ) ) {
	$wpnl_h_sections[ __( 'Web checks', 'wp-needs-list' ) ] = $wpnl_h_web['rows'];
} else {
	$wpnl_h_web = null;
}
$wpnl_h_count  = WPNL_Health::summary( $wpnl_h_sections );
$wpnl_h_labels = array(
	'ok'      => __( 'OK', 'wp-needs-list' ),
	'info'    => __( 'Note', 'wp-needs-list' ),
	'warning' => __( 'Warning', 'wp-needs-list' ),
	'error'   => __( 'Problem', 'wp-needs-list' ),
);
$wpnl_h_class = $wpnl_h_count['error'] ? 'wpnl-health-bad' : ( $wpnl_h_count['warning'] ? 'wpnl-health-warn' : 'wpnl-health-good' );
?>
<div id="wpnl-health" class="wpnl-health <?php echo esc_attr( $wpnl_h_class ); ?>">
	<h2><?php esc_html_e( 'Installation health', 'wp-needs-list' ); ?></h2>
	<p class="description">
		<?php
		/* translators: 1: plugin version, 2: folder name */
		echo esc_html( sprintf( __( 'WP Needs List %1$s, installed in wp-content/plugins/%2$s. These checks only read; nothing is changed.', 'wp-needs-list' ), WPNL_VERSION, WPNL_Health::folder() ) );
		?>
	</p>
	<p class="wpnl-health-summary">
		<?php
		if ( $wpnl_h_count['error'] || $wpnl_h_count['warning'] ) {
			/* translators: 1: number of problems, 2: number of warnings */
			echo esc_html( sprintf( __( '%1$d problem(s) and %2$d warning(s) found. Details below.', 'wp-needs-list' ), $wpnl_h_count['error'], $wpnl_h_count['warning'] ) );
		} else {
			esc_html_e( 'Nothing to fix.', 'wp-needs-list' );
		}
		?>
	</p>

	<?php foreach ( $wpnl_h_sections as $wpnl_h_title => $wpnl_h_rows ) : ?>
		<h3><?php echo esc_html( $wpnl_h_title ); ?></h3>
		<table class="widefat striped wpnl-health-table">
			<tbody>
			<?php foreach ( (array) $wpnl_h_rows as $wpnl_h_row ) : ?>
				<?php
				if ( ! is_array( $wpnl_h_row ) || ! isset( $wpnl_h_row['label'], $wpnl_h_row['status'], $wpnl_h_row['detail'] ) ) {
					continue;
				}
				$wpnl_h_status = isset( $wpnl_h_labels[ $wpnl_h_row['status'] ] ) ? $wpnl_h_row['status'] : 'info';
				?>
				<tr>
					<th scope="row"><?php echo esc_html( $wpnl_h_row['label'] ); ?></th>
					<td class="wpnl-health-col-status"><span class="wpnl-health-pill wpnl-health-<?php echo esc_attr( $wpnl_h_status ); ?>"><?php echo esc_html( $wpnl_h_labels[ $wpnl_h_status ] ); ?></span></td>
					<td>
						<?php echo esc_html( $wpnl_h_row['detail'] ); ?>
						<?php if ( ! empty( $wpnl_h_row['items'] ) && is_array( $wpnl_h_row['items'] ) ) : ?>
							<ul class="wpnl-health-items">
								<?php foreach ( $wpnl_h_row['items'] as $wpnl_h_item ) : ?>
									<li><code><?php echo esc_html( (string) $wpnl_h_item ); ?></code></li>
								<?php endforeach; ?>
							</ul>
						<?php endif; ?>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
	<?php endforeach; ?>

	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="wpnl-health-form">
		<?php WPNL_Admin::form_fields( 'wpnl_health_check' ); ?>
		<?php submit_button( __( 'Run web checks', 'wp-needs-list' ), 'secondary', 'submit', false ); ?>
		<span class="description">
			<?php
			if ( $wpnl_h_web ) {
				/* translators: %s: time */
				echo esc_html( sprintf( __( 'Last run at %s.', 'wp-needs-list' ), wp_date( get_option( 'time_format' ), (int) $wpnl_h_web['time'] ) ) ) . ' ';
			}
			esc_html_e( 'Rescans the plugin folder, asks this site whether it serves files that should be blocked (README.md, and .git when present). Nothing is sent anywhere else.', 'wp-needs-list' );
			?>
		</span>
	</form>
	<p class="description"><?php esc_html_e( 'How to build an installable zip from the GitHub repository is in README.md under "Building the install zip". Found a security problem? Please report it privately to sysop@maddogproductions.online, not in a public issue.', 'wp-needs-list' ); ?></p>
</div>
