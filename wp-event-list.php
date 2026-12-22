<?php
/**
 * Plugin Name:       WP Event List
 * Plugin URI:        https://github.com/md99999/wp-event-list
 * Description:       Event sign-up lists (Angel Tree, covered dish supper ...): admins list the items and quantities an event needs, and visitors reserve what they will bring or sign up to attend.
 * Version:           1.10.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Bill Mantz
 * License:           GPL-3.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-3.0.html
 * Text Domain:       wp-event-list
 *
 * This program is distributed in the hope that it will be useful, but WITHOUT ANY WARRANTY;
 * without even the implied warranty of MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
 * See the GNU General Public License for more details. A copy is included in LICENSE.
 *
 * DISCLAIMER: you install and run this plugin at your own risk, and the author accepts no
 * responsibility or liability for any loss, damage or compromise arising from its use. Every
 * effort has been made to write it safely, but new vulnerabilities appear in software of every
 * kind every day and no website can be guaranteed secure. Test on a staging site, keep backups,
 * and keep WordPress, PHP, your theme and your plugins up to date. See README.md.
 *
 * @package WPEventList
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // No direct access.
}

define( 'WPEL_VERSION', '1.10.0' );
define( 'WPEL_DB_VERSION', '6' );
define( 'WPEL_FILE', __FILE__ );
define( 'WPEL_DIR', plugin_dir_path( __FILE__ ) );
define( 'WPEL_URL', plugin_dir_url( __FILE__ ) );

require_once WPEL_DIR . 'includes/class-wpel-util.php';
require_once WPEL_DIR . 'includes/class-wpel-qty.php';
require_once WPEL_DIR . 'includes/class-wpel-input.php';
require_once WPEL_DIR . 'includes/class-wpel-db.php';
require_once WPEL_DIR . 'includes/class-wpel-settings.php';
require_once WPEL_DIR . 'includes/class-wpel-audit.php';
require_once WPEL_DIR . 'includes/class-wpel-data.php';
require_once WPEL_DIR . 'includes/class-wpel-duplicates.php';
require_once WPEL_DIR . 'includes/class-wpel-reservations.php';
require_once WPEL_DIR . 'includes/class-wpel-attendees.php';
require_once WPEL_DIR . 'includes/class-wpel-privacy.php';
require_once WPEL_DIR . 'includes/class-wpel-health.php';
require_once WPEL_DIR . 'includes/class-wpel-pages.php';
require_once WPEL_DIR . 'includes/class-wpel-access.php';
require_once WPEL_DIR . 'includes/class-wpel-role.php';
require_once WPEL_DIR . 'public/class-wpel-public.php';

if ( is_admin() ) {
	require_once WPEL_DIR . 'includes/class-wpel-guide.php';
	require_once WPEL_DIR . 'admin/class-wpel-admin.php';
}

register_activation_hook( __FILE__, array( 'WPEL_DB', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'WPEL_DB', 'deactivate' ) );

add_action( 'init', array( 'WPEL_DB', 'maybe_upgrade' ), 5 ); // At init, so translated defaults load without a notice.
add_action( 'init', array( 'WPEL_Public', 'init' ) );
WPEL_Privacy::init();
WPEL_Role::init();

if ( is_admin() ) {
	add_action( 'init', array( 'WPEL_Admin', 'init' ) );
}
