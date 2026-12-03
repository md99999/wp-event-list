<?php
/**
 * The public "Event List" page that holds the [event_list] shortcode.
 *
 * Created on activation, and re-created or repaired from Event List >
 * Settings. An existing page is reused (matched by stored id, then by slug)
 * and its content is never overwritten, so an administrator can edit the page
 * freely; the plugin only creates it when it is missing.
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

	/** Published page URL, or '' when the page is missing or not published. */
	public static function url() {
		$id = self::page_id();
		return ( $id && 'publish' === get_post_status( $id ) ) ? (string) get_permalink( $id ) : '';
	}

	/**
	 * Create the page if it is missing. Never changes an existing page.
	 *
	 * @return int|WP_Error Page id (positive when found or created).
	 */
	public static function setup() {
		$id = self::page_id();
		if ( $id ) {
			update_option( self::OPTION, $id, false );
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
			return $new;
		}
		update_option( self::OPTION, (int) $new, false );
		WPEL_Audit::log( 'page_create', 'page', (int) $new, self::TITLE );
		return (int) $new;
	}
}
