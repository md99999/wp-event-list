<?php
/**
 * Event List page layout: picking the theme's full-width / no-sidebar page
 * template, never overriding an administrator's choice, and refusing any
 * template the active theme does not offer (tampered values).
 *
 * Run from the plugin folder:  php tools/tests/pages-test.php
 *
 * @package WPEventList
 */

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

require __DIR__ . '/bootstrap.php';
require WPEL_DIR . 'includes/class-wpel-pages.php';

$GLOBALS['wpel_tpls'] = array();
$GLOBALS['wpel_meta'] = array();
class WPEL_Test_Theme {
	public function get_page_templates( $post = null, $type = 'page' ) {
		return $GLOBALS['wpel_tpls'];
	}
}
function wp_get_theme() {
	return new WPEL_Test_Theme();
}
function get_page_template_slug( $id ) {
	return isset( $GLOBALS['wpel_meta'][ $id ] ) ? $GLOBALS['wpel_meta'][ $id ] : '';
}
function update_post_meta( $id, $key, $value ) {
	if ( '_wp_page_template' === $key ) {
		$GLOBALS['wpel_meta'][ $id ] = 'default' === $value ? '' : $value;
	}
	return true;
}

wpel_as_caps( array( 'manage_options' ) ); // Choosing a layout is for administrators.

$themes = array(
	'Colibri'      => array( array( 'page-templates/full-width-page.php' => 'Full Width Page', 'page-templates/homepage.php' => 'Front Page' ), 'page-templates/full-width-page.php' ),
	'No sidebar'   => array( array( 'tpl-wide.php' => 'Wide', 'tpl-nosb.php' => 'No Sidebar' ), 'tpl-nosb.php' ),
	'Fullwidth'    => array( array( 'fullwidth.php' => 'Fullwidth' ), 'fullwidth.php' ),
	'Block wide'   => array( array( 'page-wide' => 'Page wide' ), 'page-wide' ),
	'Canvas only'  => array( array( 'elementor_canvas' => 'Elementor Canvas', 'blank.php' => 'Blank Full Width' ), '' ),
	'None'         => array( array(), '' ),
	'Other only'   => array( array( 'contact.php' => 'Contact' ), '' ),
);
foreach ( $themes as $name => $case ) {
	$GLOBALS['wpel_tpls'] = $case[0];
	wpel_check( $case[1] === WPEL_Pages::full_width_template(), "detects the full-width layout: $name" );
}

// Automatic: only while the page uses the default template.
$GLOBALS['wpel_tpls'] = $themes['Colibri'][0];
$GLOBALS['wpel_meta'] = array();
WPEL_Pages::apply_template( 7 );
wpel_check( 'page-templates/full-width-page.php' === WPEL_Pages::current_template( 7 ), 'default page gets the full-width layout' );
$GLOBALS['wpel_meta'][7] = 'page-templates/homepage.php';
WPEL_Pages::apply_template( 7 );
wpel_check( 'page-templates/homepage.php' === WPEL_Pages::current_template( 7 ), 'a layout the admin chose is never replaced automatically' );

// Explicit choice from Settings.
wpel_check( true === WPEL_Pages::apply_template( 7, 'default' ) && 'default' === WPEL_Pages::current_template( 7 ), 'admin can choose the theme default' );
wpel_check( true === WPEL_Pages::apply_template( 7, 'page-templates/full-width-page.php' ) && 'page-templates/full-width-page.php' === WPEL_Pages::current_template( 7 ), 'admin can choose the full-width layout' );
foreach ( array( '../../../wp-config.php', 'page-templates/full-width-page.php ', 'evil.php', "full-width-page.php\0", '', array( 'default' ), 1 ) as $bad ) {
	$r = WPEL_Pages::apply_template( 7, $bad );
	wpel_check( is_wp_error( $r ) && 'page-templates/full-width-page.php' === WPEL_Pages::current_template( 7 ), 'refuses a layout the theme does not offer: ' . addcslashes( var_export( $bad, true ), "\0" ) );
}
wpel_check( is_wp_error( WPEL_Pages::apply_template( 0, 'default' ) ), 'no page: refused' );
$GLOBALS['wpel_tpls'] = array();
$GLOBALS['wpel_meta'] = array();
wpel_check( true === WPEL_Pages::apply_template( 8 ) && 'default' === WPEL_Pages::current_template( 8 ), 'theme without a full-width layout: page left alone' );

wpel_done();
