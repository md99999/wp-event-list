<?php
/**
 * The Event List Manager role: exactly read + wpel_manage + wpel_reports and
 * no core content capability; created once and never re-granted over an
 * administrator's change; removed on uninstall with its users moved to
 * Subscriber; login redirect only replaces the default Dashboard destination
 * and never echoes a request value.
 *
 * Run from the plugin folder:  php tools/tests/role-test.php
 *
 * @package WPEventList
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

require __DIR__ . '/bootstrap.php';
require WPEL_DIR . 'includes/class-wpel-role.php';

/* ------------------------------------------------ Fake roles and users. */
class WPEL_Fake_Role {
	public $name;
	public $capabilities;
	public function __construct( $name, array $caps ) {
		$this->name         = $name;
		$this->capabilities = $caps;
	}
	public function has_cap( $cap ) {
		return ! empty( $this->capabilities[ $cap ] );
	}
	public function add_cap( $cap ) {
		$this->capabilities[ $cap ] = true;
	}
	public function remove_cap( $cap ) {
		unset( $this->capabilities[ $cap ] );
	}
}

class WP_User {
	public $ID;
	public $roles;
	public function __construct( $id, array $roles ) {
		$this->ID    = $id;
		$this->roles = $roles;
	}
	public function exists() {
		return $this->ID > 0;
	}
	public function remove_role( $role ) {
		$this->roles = array_values( array_diff( $this->roles, array( $role ) ) );
	}
	public function add_role( $role ) {
		$this->roles[] = $role;
	}
}

$GLOBALS['wpel_roles'] = array();
$GLOBALS['wpel_users'] = array();
$GLOBALS['wpel_add_role_calls'] = 0;

function get_role( $name ) {
	return isset( $GLOBALS['wpel_roles'][ $name ] ) ? $GLOBALS['wpel_roles'][ $name ] : null;
}
function add_role( $name, $display, array $caps ) {
	++$GLOBALS['wpel_add_role_calls'];
	$GLOBALS['wpel_roles'][ $name ] = new WPEL_Fake_Role( $name, $caps );
	return $GLOBALS['wpel_roles'][ $name ];
}
function remove_role( $name ) {
	unset( $GLOBALS['wpel_roles'][ $name ] );
}
function delete_option( $key ) {
	unset( $GLOBALS['wpel_t']['options'][ $key ] );
	return true;
}
function get_users( array $args ) {
	$out = array();
	foreach ( $GLOBALS['wpel_users'] as $u ) {
		if ( in_array( $args['role'], $u->roles, true ) ) {
			$out[] = $u;
		}
	}
	return $out;
}
function user_can( $user, $cap ) {
	foreach ( $user->roles as $r ) {
		$role = get_role( $r );
		if ( $role && $role->has_cap( $cap ) ) {
			return true;
		}
	}
	return false;
}
function admin_url( $path = '' ) {
	return 'https://example.test/wp-admin/' . ltrim( $path, '/' );
}
function untrailingslashit( $s ) {
	return rtrim( (string) $s, '/\\' );
}

/* -------------------------------------------------------- Capabilities. */
$caps = WPEL_Role::caps();
wpel_check( array( 'read' => true, 'wpel_manage' => true, 'wpel_reports' => true ) === $caps, 'role holds exactly read, wpel_manage, wpel_reports' );
foreach ( array( 'edit_posts', 'edit_pages', 'publish_posts', 'delete_posts', 'upload_files', 'moderate_comments', 'manage_options', 'edit_others_posts', 'wpel_manage_all', 'unfiltered_html', 'list_users', 'edit_theme_options' ) as $cap ) {
	wpel_check( ! isset( $caps[ $cap ] ), "role lacks $cap" );
}

/* ----------------------------------------------------------- Install. */
$GLOBALS['wpel_t']['options'] = array();
WPEL_Role::install();
$role = get_role( WPEL_Role::ROLE );
wpel_check( null !== $role, 'install creates the role' );
wpel_check( 1 === $GLOBALS['wpel_add_role_calls'], 'add_role called once' );
wpel_check( 1 === get_option( WPEL_Role::OPTION ), 'install records the option' );
WPEL_Role::install();
wpel_check( 1 === $GLOBALS['wpel_add_role_calls'], 'second install does nothing' );

// An administrator's change with a role editor is kept.
$role->remove_cap( 'wpel_reports' );
WPEL_Role::install();
wpel_check( ! get_role( WPEL_Role::ROLE )->has_cap( 'wpel_reports' ), 'a removed capability is not re-granted' );
// A deleted role is not recreated.
remove_role( WPEL_Role::ROLE );
WPEL_Role::install();
wpel_check( null === get_role( WPEL_Role::ROLE ), 'a deleted role is not recreated' );

// An existing role of the same slug is never overwritten.
$GLOBALS['wpel_t']['options'] = array();
$GLOBALS['wpel_roles'][ WPEL_Role::ROLE ] = new WPEL_Fake_Role( WPEL_Role::ROLE, array( 'read' => true ) );
$calls = $GLOBALS['wpel_add_role_calls'];
WPEL_Role::install();
wpel_check( $calls === $GLOBALS['wpel_add_role_calls'], 'an existing role is left as it is' );

/* -------------------------------------------------------- Uninstall. */
$GLOBALS['wpel_roles'] = array(
	'subscriber' => new WPEL_Fake_Role( 'subscriber', array( 'read' => true ) ),
	'author'     => new WPEL_Fake_Role( 'author', array( 'read' => true, 'edit_posts' => true, 'wpel_manage' => true ) ),
);
$GLOBALS['wpel_t']['options'] = array();
WPEL_Role::install();
$only = new WP_User( 11, array( WPEL_Role::ROLE ) );
$both = new WP_User( 12, array( 'author', WPEL_Role::ROLE ) );
$none = new WP_User( 13, array( 'author' ) );
$GLOBALS['wpel_users'] = array( $only, $both, $none );
$wpel_before = serialize( array( $GLOBALS['wpel_roles'], $GLOBALS['wpel_users'] ) );
WPEL_Role::remove();
wpel_check( serialize( array( $GLOBALS['wpel_roles'], $GLOBALS['wpel_users'] ) ) === $wpel_before, 'outside a WordPress uninstall, remove() does nothing' );
define( 'WP_UNINSTALL_PLUGIN', 'wp-event-list/wp-event-list.php' );
WPEL_Role::remove();
wpel_check( null === get_role( WPEL_Role::ROLE ), 'uninstall removes the role' );
wpel_check( array( 'subscriber' ) === $only->roles, 'a manager-only user becomes Subscriber' );
wpel_check( array( 'author' ) === $both->roles, 'a user with another role keeps it and is not made Subscriber' );
wpel_check( array( 'author' ) === $none->roles, 'other users are untouched' );
wpel_check( false === get_option( WPEL_Role::OPTION ), 'uninstall deletes the option' );
WPEL_Role::remove(); // Again, with no role: must not fail.
wpel_check( true, 'remove with no role is safe' );

/* ---------------------------------------------------- Login redirect. */
$GLOBALS['wpel_t']['options'] = array();
WPEL_Role::install();
$mgr    = new WP_User( 21, array( WPEL_Role::ROLE ) );
$author = new WP_User( 22, array( 'author' ) );
$sub    = new WP_User( 23, array( 'subscriber' ) );
$dash   = admin_url();
$list   = admin_url( 'admin.php?page=wpel-events' );

wpel_check( WPEL_Role::is_list_only( $mgr ), 'manager is list-only' );
wpel_check( ! WPEL_Role::is_list_only( $author ), 'author (edit_posts) is not list-only' );
wpel_check( ! WPEL_Role::is_list_only( $sub ), 'subscriber is not list-only' );
wpel_check( ! WPEL_Role::is_list_only( new WP_Error() ), 'a login error is not list-only' );
wpel_check( ! WPEL_Role::is_list_only( null ), 'null is not list-only' );

wpel_check( $list === WPEL_Role::login_redirect( $dash, '', $mgr ), 'manager with no destination goes to Event List' );
wpel_check( $list === WPEL_Role::login_redirect( $dash, $dash, $mgr ), 'manager sent to Dashboard goes to Event List' );
wpel_check( $list === WPEL_Role::login_redirect( $dash, rtrim( $dash, '/' ), $mgr ), 'Dashboard without trailing slash too' );
$own = admin_url( 'profile.php' );
wpel_check( $own === WPEL_Role::login_redirect( $own, $own, $mgr ), 'an explicit destination is kept' );
wpel_check( $dash === WPEL_Role::login_redirect( $dash, '', $author ), 'other roles are untouched' );
wpel_check( $dash === WPEL_Role::login_redirect( $dash, '', new WP_Error() ), 'a failed login is untouched' );
$evil = 'https://evil.test/';
wpel_check( $evil === WPEL_Role::login_redirect( $evil, $evil, $mgr ), 'the plugin never builds a URL from the request (WordPress validates it)' );
wpel_check( $list === WPEL_Role::login_redirect( $dash, array( 'x' ), $mgr ), 'a non-string request value is treated as none' );

/* ---------------- 1.6.0: wpel_reports only for Administrators and Event List Managers. */
$GLOBALS['wpel_t']['options'] = array();
$GLOBALS['wpel_roles']        = array(
	'administrator'  => new WPEL_Fake_Role( 'administrator', array( 'wpel_manage' => true, 'wpel_reports' => true, 'wpel_manage_all' => true ) ),
	'editor'         => new WPEL_Fake_Role( 'editor', array( 'edit_posts' => true, 'wpel_manage' => true, 'wpel_reports' => true, 'wpel_manage_all' => true ) ),
	'author'         => new WPEL_Fake_Role( 'author', array( 'edit_posts' => true, 'wpel_manage' => true, 'wpel_reports' => true ) ),
	'contributor'    => new WPEL_Fake_Role( 'contributor', array( 'edit_posts' => true, 'wpel_manage' => true, 'wpel_reports' => true ) ),
	WPEL_Role::ROLE  => new WPEL_Fake_Role( WPEL_Role::ROLE, WPEL_Role::caps() ),
);
WPEL_DB::install_caps_v3();
foreach ( array( 'editor', 'author', 'contributor' ) as $r ) {
	wpel_check( ! get_role( $r )->has_cap( 'wpel_reports' ), "upgrade: $r loses wpel_reports" );
	wpel_check( get_role( $r )->has_cap( 'wpel_manage' ), "upgrade: $r keeps wpel_manage" );
}
wpel_check( get_role( 'editor' )->has_cap( 'wpel_manage_all' ), 'upgrade: editor keeps wpel_manage_all' );
wpel_check( get_role( 'administrator' )->has_cap( 'wpel_reports' ), 'upgrade: administrator keeps wpel_reports' );
wpel_check( get_role( WPEL_Role::ROLE )->has_cap( 'wpel_reports' ), 'upgrade: Event List Manager keeps wpel_reports' );
wpel_check( 1 === get_option( 'wpel_caps_v3' ), 'upgrade: runs once (option recorded)' );
get_role( 'editor' )->add_cap( 'wpel_reports' ); // An administrator grants it back with a role editor.
WPEL_DB::install_caps_v3();
wpel_check( get_role( 'editor' )->has_cap( 'wpel_reports' ), 'upgrade: a later grant by an administrator is not undone' );

wpel_done();
