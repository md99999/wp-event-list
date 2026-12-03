<?php
/**
 * Plugin Name:       WP Needs List
 * Plugin URI:        https://github.com/md99999/wp-needs-list
 * Description:       Event sign-up "needs lists" (Angel Tree, covered dish supper ...): admins list the items and quantities an event needs, and visitors reserve what they will bring.
 * Version:           1.0.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Bill Mantz
 * License:           GPL-3.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-3.0.html
 * Text Domain:       wp-needs-list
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
 * @package WPNeedsList
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // No direct access.
}

define( 'WPNL_VERSION', '1.0.0' );
define( 'WPNL_DB_VERSION', '1' );
define( 'WPNL_FILE', __FILE__ );
define( 'WPNL_DIR', plugin_dir_path( __FILE__ ) );
define( 'WPNL_URL', plugin_dir_url( __FILE__ ) );

require_once WPNL_DIR . 'includes/class-wpnl-util.php';
require_once WPNL_DIR . 'includes/class-wpnl-qty.php';
require_once WPNL_DIR . 'includes/class-wpnl-input.php';
require_once WPNL_DIR . 'includes/class-wpnl-db.php';
require_once WPNL_DIR . 'includes/class-wpnl-settings.php';
require_once WPNL_DIR . 'includes/class-wpnl-audit.php';
require_once WPNL_DIR . 'includes/class-wpnl-data.php';
require_once WPNL_DIR . 'includes/class-wpnl-reservations.php';
require_once WPNL_DIR . 'includes/class-wpnl-privacy.php';
require_once WPNL_DIR . 'includes/class-wpnl-health.php';
require_once WPNL_DIR . 'public/class-wpnl-public.php';

if ( is_admin() ) {
	require_once WPNL_DIR . 'admin/class-wpnl-admin.php';
}

register_activation_hook( __FILE__, array( 'WPNL_DB', 'activate' ) );

add_action( 'plugins_loaded', array( 'WPNL_DB', 'maybe_upgrade' ) );
add_action( 'init', array( 'WPNL_Public', 'init' ) );
WPNL_Privacy::init();

if ( is_admin() ) {
	add_action( 'init', array( 'WPNL_Admin', 'init' ) );
}
