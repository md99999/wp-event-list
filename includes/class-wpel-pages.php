<?php
/**
 * The public "Event List" page that holds the [event_list] shortcode.
 *
 * Created on activation, and re-created or repaired from Event List >
 * Settings. An existing page is reused (matched by stored id, then by slug)
 * and its content is never overwritten, so an administrator can edit the page
 * freely; the plugin only creates it when it is missing.
 *
 * Layout: the page is given the theme's full-width / no-sidebar page template
 * when the theme has one and the page still uses the default template. An
 * administrator can pick another template (or the theme default) in Settings;
 * only templates the active theme offers are accepted.
 *
 * @package WPEventList
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPEL_Pages {

	const OPTION = 'wpel_page_id';
	const TITLE  = 'Event List';
	const SLUG   = 'event-list';

	/** The page's id when it exists and is not in the trash, else 0. */
	public static function page_id() {
		$id = absint( get_option( self::OPTION, 0 ) );
		if ( $id ) {
			$post = get_post( $id );
			if ( $post && 'page' === $post->post_type && 'trash' !== $post->post_status ) {
				return $id;
			}
		}
		$by_slug = get_page_by_path( self::SLUG );
		if ( $by_slug && 'trash' !== $by_slug->post_status ) {
			return (int) $by_slug->ID;
		}
		return 0;
	}

	/** Template names that mean "no sidebar", best first. Blank-canvas templates (no header or menu) are left out on purpose. */
	const FULL_WIDTH_RE = array(
		'/no[\s_-]*sidebar|without[\s_-]*sidebar|sidebar[\s_-]*less/i',
		'/full[\s_-]*width|fullwidth|full[\s_-]*page/i',
		'/\bwide\b/i',
	);
	const NOT_CANVAS_RE = '/canvas|blank|empty|landing/i';

	/** The active theme's page templates: file => name ('default' is not listed). */
	public static function templates() {
		$theme = wp_get_theme();
		$list  = $theme ? $theme->get_page_templates( null, 'page' ) : array();
		return is_array( $list ) ? $list : array();
	}

	/** The theme's full-width / no-sidebar page template file, or '' when it has none. */
	public static function full_width_template() {
		$list = self::templates();
		foreach ( self::FULL_WIDTH_RE as $re ) {
			foreach ( $list as $file => $name ) {
				$hay = $name . ' ' . $file;
				if ( preg_match( $re, $hay ) && ! preg_match( self::NOT_CANVAS_RE, $hay ) ) {
					return (string) $file;
				}
			}
		}
		return '';
	}

	/** The page's current template file, or 'default'. */
	public static function current_template( $id ) {
		$slug = $id ? (string) get_page_template_slug( $id ) : '';
		return '' === $slug ? 'default' : $slug;
	}

	/**
	 * Set the page template. $choice null: the full-width one, only while the
	 * page still uses the default. A string: that template (or 'default'),
	 * accepted only if the active theme offers it.
	 *
	 * @return true|WP_Error
	 */
	public static function apply_template( $id, $choice = null ) {
		if ( ! $id ) {
			return new WP_Error( 'wpel_page', __( 'The Event List page is missing.', 'wp-event-list' ) );
		}
		if ( null === $choice ) {
			$file = self::full_width_template();
			if ( '' === $file || 'default' !== self::current_template( $id ) ) {
				return true; // Nothing to offer, or an administrator already chose one.
			}
		} else {
			// Picking a layout is an administrator's choice; the automatic one above runs on activation and upgrade.
			$allowed = WPEL_Access::check( 'manage_options' );
			if ( true !== $allowed ) {
				return $allowed;
			}
			$file = is_string( $choice ) ? $choice : '';
			if ( 'default' !== $file && ! array_key_exists( $file, self::templates() ) ) {
				return new WP_Error( 'wpel_template', __( 'That page layout is not offered by the active theme.', 'wp-event-list' ) );
			}
		}
		if ( self::current_template( $id ) === $file ) {
			return true;
		}
		if ( false === update_post_meta( $id, '_wp_page_template', $file ) ) {
			return new WP_Error( 'wpel_db', __( 'The page layout could not be saved.', 'wp-event-list' ) );
		}
		WPEL_Audit::log( 'page_template', 'page', (int) $id, $file );
		return true;
	}

	/** Published page URL, or '' when the page is missing or not published. */
	public static function url() {
		$id = self::page_id();
		return ( $id && 'publish' === get_post_status( $id ) ) ? (string) get_permalink( $id ) : '';
	}

	/**
	 * Create the page if it is missing. Never changes an existing page. No
	 * capability check: activation and upgrades run it too, with no user when
	 * started by WP-CLI or a visitor's request. It takes no input. The Settings
	 * button reaches it through a handler that needs manage_options.
	 *
	 * @return int|WP_Error Page id (positive when found or created).
	 */
	public static function setup() {
		$id = self::page_id();
		if ( $id ) {
			if ( absint( get_option( self::OPTION, 0 ) ) !== $id ) {
				update_option( self::OPTION, $id, false );
				WPEL_Audit::log( 'page_link', 'page', $id, 'Existing page used as the Event List page' );
			}
			self::apply_template( $id );
			return $id;
		}
		$new = wp_insert_post(
			array(
				'post_title'     => self::TITLE,
				'post_name'      => self::SLUG,
				'post_content'   => '<!-- wp:shortcode -->[' . WPEL_Public::SHORTCODE . ']<!-- /wp:shortcode -->',
				'post_status'    => 'publish',
				'post_type'      => 'page',
				'comment_status' => 'closed',
				'ping_status'    => 'closed',
			),
			true
		);
		if ( is_wp_error( $new ) ) {
			WPEL_Audit::log( 'page_create_failed', 'page', 0, self::TITLE );
			return $new;
		}
		update_option( self::OPTION, (int) $new, false );
		WPEL_Audit::log( 'page_create', 'page', (int) $new, self::TITLE );
		self::apply_template( (int) $new );
		return (int) $new;
	}
}
